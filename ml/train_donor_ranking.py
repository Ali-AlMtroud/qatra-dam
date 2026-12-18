"""Trains the donor ranking model (probability that a donor accepts an emergency call).

Usage:
    python train_donor_ranking.py <csv_folder> <output_json>

Reads emergency_call, emergency_response, donor, location, facility and appointment CSV files,
builds features as they were at notification time, trains Logistic Regression and Gradient
Boosting, prints ROC-AUC on the last six months and exports the logistic model as JSON so
Laravel can score donors without a Python server.
"""
import json, sys
from datetime import datetime

import numpy as np
import pandas as pd
from sklearn.ensemble import HistGradientBoostingClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import roc_auc_score
from sklearn.preprocessing import StandardScaler

DATA, OUT = sys.argv[1], sys.argv[2]
SPLIT = "2025-07-01"


def read(name, **kw):
    return pd.read_csv(f"{DATA}/{name}.csv", encoding="utf-8-sig", low_memory=False, **kw)


def haversine(lat1, lon1, lat2, lon2):
    lat1, lon1, lat2, lon2 = map(np.radians, (lat1, lon1, lat2, lon2))
    a = np.sin((lat2 - lat1) / 2) ** 2 + np.cos(lat1) * np.cos(lat2) * np.sin((lon2 - lon1) / 2) ** 2
    return 6371 * 2 * np.arcsin(np.sqrt(a))


# ------------------------------------------------------------------ load
resp = read("emergency_response")
calls = read("emergency_call")
donor = read("donor", usecols=["Donor_ID", "Location_ID", "Is_Ambassador", "Institution_ID"])
loc = read("location", usecols=["Location_ID", "Latitude", "Longitude"])
fac = read("facility", usecols=["Facility_ID", "Location_ID", "Latitude", "Longitude"])
appt = read("appointment", usecols=["Donor_ID", "Scheduled_Time", "Outcome"])

df = resp.merge(calls[["Emergency_ID", "Scope", "Facility_ID", "Location_ID", "Urgency_Level"]],
                on="Emergency_ID", suffixes=("", "_call"))
df = df[df.Response != "Pending"].copy()
df["y"] = (df.Response == "Accepted").astype(int)
df["Notified_At"] = pd.to_datetime(df.Notified_At)
df = df.sort_values(["Notified_At", "Response_ID"]).reset_index(drop=True)

# ------------------------------------------------------------------ history features (only the past)
g = df.groupby("Donor_ID")
df["prior_notified"] = g.cumcount()
df["prior_accepted"] = g.y.cumsum() - df.y
global_rate = 0.12
df["accept_rate"] = (df.prior_accepted + 2 * global_rate) / (df.prior_notified + 2)   # smoothed for new donors

# ------------------------------------------------------------------ distance donor -> call target
df = df.merge(donor.rename(columns={"Location_ID": "Donor_Location_ID"}), on="Donor_ID", how="left")
df = df.merge(loc.rename(columns={"Location_ID": "Donor_Location_ID", "Latitude": "d_lat", "Longitude": "d_lon"}),
              on="Donor_Location_ID", how="left")
df = df.merge(fac[["Facility_ID", "Latitude", "Longitude"]].rename(columns={"Latitude": "f_lat", "Longitude": "f_lon"}),
              on="Facility_ID", how="left")
df = df.merge(loc.rename(columns={"Location_ID": "Location_ID", "Latitude": "r_lat", "Longitude": "r_lon"}),
              on="Location_ID", how="left")
tlat = df.f_lat.fillna(df.r_lat).fillna(df.d_lat)
tlon = df.f_lon.fillna(df.r_lon).fillna(df.d_lon)
df["distance_km"] = haversine(df.d_lat, df.d_lon, tlat, tlon).fillna(0)

# ------------------------------------------------------------------ donation history at notification time
done = appt[appt.Outcome.isin(["Completed", "Complication"])].copy()
done["t"] = pd.to_datetime(done.Scheduled_Time)
done = done.sort_values("t")
done["n_don"] = done.groupby("Donor_ID").cumcount() + 1
df = pd.merge_asof(df.sort_values("Notified_At"), done[["Donor_ID", "t", "n_don"]].rename(columns={"t": "last_don"}),
                   left_on="Notified_At", right_on="last_don", by="Donor_ID", direction="backward")
df["days_since_donation"] = ((df.Notified_At - df.last_don).dt.days).fillna(730).clip(upper=730)
df["total_donations"] = df.n_don.fillna(0)

# ------------------------------------------------------------------ call context
URG = {"Low": 0, "Medium": 1, "High": 2, "Critical": 3}
df["urgency"] = df.Urgency_Level.map(URG)
df["scope_regional"] = (df.Scope == "Regional").astype(int)
df["scope_national"] = (df.Scope == "National").astype(int)
df["hour"] = df.Notified_At.dt.hour
df["is_night"] = ((df.hour >= 22) | (df.hour < 7)).astype(int)
df["is_friday"] = (df.Notified_At.dt.weekday == 4).astype(int)
df["is_ambassador"] = df.Is_Ambassador.fillna(0).astype(int)
df["has_institution"] = df.Institution_ID.notna().astype(int)
df["log_distance"] = np.log1p(df.distance_km)

FEATURES = ["accept_rate", "prior_notified", "log_distance", "days_since_donation", "total_donations",
            "urgency", "scope_regional", "scope_national", "is_night", "is_friday", "is_ambassador", "has_institution"]

train = df[df.Notified_At < SPLIT]
test = df[df.Notified_At >= SPLIT]
print(f"responses: {len(df):,}  train: {len(train):,}  test: {len(test):,}  acceptance rate: {df.y.mean():.3f}")

# ------------------------------------------------------------------ models
scaler = StandardScaler().fit(train[FEATURES])
# no class weights: the probabilities must stay calibrated because they set the batch size
lr = LogisticRegression(max_iter=1000).fit(scaler.transform(train[FEATURES]), train.y)
p_lr = lr.predict_proba(scaler.transform(test[FEATURES]))[:, 1]
gb = HistGradientBoostingClassifier(max_iter=300, learning_rate=0.05).fit(train[FEATURES], train.y)
p_gb = gb.predict_proba(test[FEATURES])[:, 1]
auc_dist = roc_auc_score(test.y, -test.distance_km)
auc_lr = roc_auc_score(test.y, p_lr)
auc_gb = roc_auc_score(test.y, p_gb)
print(f"ROC-AUC  distance only: {auc_dist:.3f}   logistic regression: {auc_lr:.3f}   gradient boosting: {auc_gb:.3f}")


# ------------------------------------------------------------------ simulated effect on calls: notifications needed
def notifications_needed(frame, score):
    frame = frame.assign(s=score)
    total, calls_n = 0, 0
    for _, c in frame.groupby("Emergency_ID"):
        target = c.y.sum()
        if target == 0:
            continue
        ranked = c.sort_values("s", ascending=False)
        total += int(np.argmax(ranked.y.cumsum().values >= target)) + 1
        calls_n += 1
    return total / max(calls_n, 1)

def top_share_rate(frame, score, share=0.2):
    """Acceptance rate among the top `share` of each call's ranking."""
    frame = frame.assign(s=score)
    hits = []
    for _, c in frame.groupby("Emergency_ID"):
        k = max(1, int(len(c) * share))
        hits.append(c.nlargest(k, "s").y.values)
    return float(np.concatenate(hits).mean())

score_model = p_lr * np.exp(-test.distance_km.values / 20)
n_dist = notifications_needed(test, -test.distance_km.values)
n_lr = notifications_needed(test, score_model)
top_dist = top_share_rate(test, -test.distance_km.values)
top_lr = top_share_rate(test, score_model)
print(f"avg notifications until all acceptors reached  distance: {n_dist:.1f}   model x distance: {n_lr:.1f}")
print(f"acceptance rate in top 20% of each call  overall: {test.y.mean():.3f}   distance: {top_dist:.3f}   model x distance: {top_lr:.3f}")

coef = dict(zip(FEATURES, (lr.coef_[0] / scaler.scale_).round(6)))
intercept = float(lr.intercept_[0] - np.sum(lr.coef_[0] * scaler.mean_ / scaler.scale_))
model = {"model": "logistic_regression", "version": datetime.now().strftime("%Y-%m-%d"),
         "features": FEATURES, "intercept": round(intercept, 6), "coefficients": coef,
         "global_accept_rate": global_rate, "distance_scale_km": 20,
         "metrics": {"roc_auc_distance_only": round(auc_dist, 3), "roc_auc_logistic": round(auc_lr, 3),
                     "roc_auc_gradient_boosting": round(auc_gb, 3),
                     "avg_notifications_distance": round(n_dist, 1), "avg_notifications_model": round(n_lr, 1),
                     "top20_accept_rate_overall": round(float(test.y.mean()), 3),
                     "top20_accept_rate_distance": round(top_dist, 3), "top20_accept_rate_model": round(top_lr, 3)}}
json.dump(model, open(OUT, "w"), indent=2)
print(json.dumps(coef, indent=2))
