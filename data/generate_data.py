"""Synthetic 5-year dataset (2021-01-01 .. 2025-12-31) for the Qatra Dam Platform ERD.

The data is produced by a day-by-day simulation of the blood flow so that the tables stay
consistent with each other and contain realistic patterns for forecasting:
trend (platform adoption), weekly cycle (Friday weekend), Ramadan and summer dips,
Eid and summer demand peaks, World Blood Donor Day, university terms and the
February 2023 earthquake.
"""
import csv, json, math, os, random, sys, base64, bisect, hashlib
from collections import defaultdict, deque
from datetime import date, datetime, timedelta, time

import numpy as np

SEED = 2025
random.seed(SEED); rng = np.random.default_rng(SEED)
resp_rng = np.random.default_rng(SEED + 7)   # donor responsiveness to emergency calls
OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)

START = date(2021, 1, 1); END = date(2025, 12, 31)
NDAYS = (END - START).days + 1
def D(i): return START + timedelta(days=i)
def DI(d): return (d - START).days
def ts(dt): return dt.strftime("%Y-%m-%d %H:%M:%S") if dt else ""
def ds(d): return d.strftime("%Y-%m-%d") if d else ""
def at(day_i, h, m=0, s=0): return datetime.combine(D(day_i), time(h, m, s))
def rmin(dt, lo, hi): return dt + timedelta(minutes=int(rng.integers(lo, hi + 1)))

BT = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"]
BT_P = np.array([0.335, 0.040, 0.160, 0.020, 0.060, 0.010, 0.340, 0.035]); BT_P /= BT_P.sum()

# ------------------------------------------------------------------ calendar effects
RAMADAN = [(date(2021, 4, 13), date(2021, 5, 12)), (date(2022, 4, 2), date(2022, 5, 1)),
           (date(2023, 3, 23), date(2023, 4, 20)), (date(2024, 3, 11), date(2024, 4, 9)),
           (date(2025, 3, 1), date(2025, 3, 29))]
EID_FITR = [date(2021, 5, 13), date(2022, 5, 2), date(2023, 4, 21), date(2024, 4, 10), date(2025, 3, 30)]
EID_ADHA = [date(2021, 7, 20), date(2022, 7, 9), date(2023, 6, 28), date(2024, 6, 16), date(2025, 6, 6)]
QUAKE = date(2023, 2, 6)

def in_ramadan(d): return any(a <= d <= b for a, b in RAMADAN)
def near(d, days, lo, hi): return any(lo <= (d - x).days <= hi for x in days)

def supply_factor(d):
    """Multiplier on donations for the day."""
    f = 1.0
    wd = d.weekday()                       # Mon=0 .. Fri=4, Sat=5
    f *= {4: 0.12, 5: 0.75, 3: 0.95}.get(wd, 1.05)
    if in_ramadan(d): f *= 0.55
    if near(d, EID_FITR, 0, 3) or near(d, EID_ADHA, 0, 3): f *= 0.35
    if d.month in (7, 8): f *= 0.82        # heat and holidays
    if d.month in (10, 11, 3): f *= 1.10   # university terms
    if d.month == 12 and d.day > 20: f *= 0.85
    if d.month == 6 and 10 <= d.day <= 16: f *= 1.45   # World Blood Donor Day week (14 June)
    if 0 <= (d - QUAKE).days <= 10: f *= 3.2 - 0.2 * (d - QUAKE).days
    return f

def demand_factor(d):
    """Multiplier on hospital demand for the day."""
    f = 1.0
    wd = d.weekday()
    f *= {4: 0.55, 5: 0.85}.get(wd, 1.07)
    if d.month in (6, 7, 8): f *= 1.12     # road accidents in summer
    if near(d, EID_FITR, -1, 4) or near(d, EID_ADHA, -1, 4): f *= 1.30
    if 0 <= (d - QUAKE).days <= 14: f *= 2.6 - 0.11 * (d - QUAKE).days
    return f

def adoption(i):
    """Platform growth: share of the final volume reached on day i (logistic)."""
    t = i / NDAYS
    return 0.22 + 0.78 / (1 + math.exp(-7 * (t - 0.42)))

# ------------------------------------------------------------------ writers
def write(name, header, rows):
    with open(os.path.join(OUT, name + ".csv"), "w", newline="", encoding="utf-8-sig") as f:
        w = csv.writer(f); w.writerow(header); w.writerows(rows)
    print(f"{name:24s} {len(rows):>8,d}")

def jdump(o): return json.dumps(o, ensure_ascii=False, separators=(",", ":"))
def bcrypt_like(): return "$2y$10$" + base64.b64encode(rng.bytes(40)).decode()[:53].replace("+", ".")
def laravel_encrypted(v):
    iv = base64.b64encode(rng.bytes(16)).decode()
    val = base64.b64encode(hashlib.sha256((v + iv).encode()).digest() * 2).decode()
    return base64.b64encode(jdump({"iv": iv, "value": val[:24], "mac": hashlib.sha256(val.encode()).hexdigest()[:64], "tag": ""}).encode()).decode()

# ------------------------------------------------------------------ names
MALE = ["Mohammad", "Ahmad", "Ali", "Omar", "Khaled", "Hasan", "Hussein", "Mahmoud", "Yousef", "Ibrahim", "Abdullah",
        "Samer", "Rami", "Fadi", "Bassel", "Majd", "Tarek", "Ammar", "Wael", "Hani", "Nour", "Firas", "Anas", "Moaz",
        "Hamza", "Bilal", "Ghaith", "Laith", "Qusai", "Jamil", "Ziad", "Raed", "Sami", "Karam", "Elias", "George",
        "Adnan", "Fawwaz", "Mazen", "Nizar", "Osama", "Yamen", "Kinan", "Mouhannad", "Saleh", "Jaber", "Iyad", "Ayham"]
FEMALE = ["Fatima", "Aisha", "Maryam", "Zainab", "Rania", "Lina", "Hiba", "Rasha", "Dima", "Reem", "Sara", "Noura",
          "Layla", "Hala", "Ruba", "Yara", "Maya", "Joud", "Batoul", "Raghad", "Aya", "Ghina", "Rahaf", "Lama", "Nada",
          "Salma", "Shahd", "Tala", "Bayan", "Sawsan", "Mais", "Nisreen", "Hanan", "Amal", "Lubna", "Kinda", "Rouba"]
LAST = ["Al-Ahmad", "Al-Hasan", "Al-Khatib", "Al-Halabi", "Al-Shami", "Al-Homsi", "Haddad", "Najjar", "Al-Masri",
        "Al-Ali", "Al-Saleh", "Al-Omar", "Darwish", "Kassab", "Al-Hamwi", "Al-Sayed", "Mansour", "Khoury", "Ibrahim",
        "Al-Zoubi", "Al-Hariri", "Al-Atassi", "Al-Jundi", "Qabbani", "Al-Tahhan", "Sabbagh", "Hamdan", "Barakat",
        "Shaheen", "Al-Abdullah", "Al-Hussein", "Yassin", "Othman", "Nasser", "Al-Rifai", "Kurdi", "Al-Bitar",
        "Al-Assaf", "Ghanem", "Suleiman", "Al-Kurdi", "Hajj Ali", "Al-Nouri", "Al-Muhammad", "Issa", "Saad", "Fares"]
def person(g): return f"{random.choice(MALE if g == 'Male' else FEMALE)} {random.choice(LAST)}"
used_phone = set()
def phone():
    while True:
        p = "+9639" + str(rng.integers(3, 10)) + "".join(str(x) for x in rng.integers(0, 10, 7))
        if p not in used_phone: used_phone.add(p); return p
used_nid = set()
def nid(gov_code):
    while True:
        n = f"{gov_code:02d}" + "".join(str(x) for x in rng.integers(0, 10, 9))
        if n not in used_nid: used_nid.add(n); return n

# ------------------------------------------------------------------ ROLE
ROLES = ["Nurse", "Lab Technician", "Inventory Supervisor", "Blood Bank Manager", "Ministry Official",
         "Institution Admin", "System Admin"]
RID = {r: i + 1 for i, r in enumerate(ROLES)}
write("role", ["Role_ID", "Role_Name"], [[i + 1, r] for i, r in enumerate(ROLES)])

# ------------------------------------------------------------------ LOCATION  (governorate, lat, lon, weight, cities)
GOVS = [("Damascus", 33.5138, 36.2765, 0.21, ["Al-Mazzeh", "Kafr Sousa", "Al-Midan", "Rukn al-Din"]),
        ("Rif Dimashq", 33.5700, 36.4000, 0.14, ["Jaramana", "Douma", "Qudsaya", "Al-Tall"]),
        ("Aleppo", 36.2021, 37.1343, 0.17, ["Aleppo City", "Manbij Road", "Al-Safira"]),
        ("Homs", 34.7324, 36.7137, 0.11, ["Homs City", "Al-Rastan", "Talkalakh"]),
        ("Hama", 35.1318, 36.7578, 0.09, ["Hama City", "Salamiyah", "Masyaf"]),
        ("Latakia", 35.5317, 35.7915, 0.10, ["Latakia City", "Jableh", "Al-Haffah"]),
        ("Tartus", 34.8890, 35.8866, 0.07, ["Tartus City", "Baniyas", "Safita"]),
        ("Daraa", 32.6189, 36.1021, 0.05, ["Daraa City", "Izra", "Al-Sanamayn"]),
        ("As-Suwayda", 32.7090, 36.5695, 0.04, ["Suwayda City", "Shahba", "Salkhad"]),
        ("Deir ez-Zor", 35.3359, 40.1408, 0.02, ["Deir ez-Zor City", "Al-Mayadin"])]
loc_rows = [[1, "Syria", "Country", "", "34.802075", "38.996815"]]
GOV_ID, CITIES, CITY_XY = {}, {}, {}   # gov name -> id ; gov name -> [(city_id, lat, lon)]
lid = 2
for gi, (g, la, lo, w, cities) in enumerate(GOVS):
    GOV_ID[g] = lid; loc_rows.append([lid, g, "Region", 1, f"{la:.6f}", f"{lo:.6f}"]); gid = lid; lid += 1
    CITIES[g] = []
    for c in cities:
        cla, clo = la + rng.normal(0, 0.08), lo + rng.normal(0, 0.08)
        loc_rows.append([lid, c, "City", gid, f"{cla:.6f}", f"{clo:.6f}"]); CITIES[g].append((lid, cla, clo)); CITY_XY[lid] = (cla, clo); lid += 1
write("location", ["Location_ID", "Name", "Level", "Parent_ID", "Latitude", "Longitude"], loc_rows)
GOV_W = np.array([g[3] for g in GOVS]); GOV_W /= GOV_W.sum()
GOV_NAMES = [g[0] for g in GOVS]

# ------------------------------------------------------------------ FACILITY
FAC_SPEC = [  # name, type, gov, beds, onboard day (platform adoption)
    ("National Blood Transfusion Center - Damascus", "Blood Bank", "Damascus", 40, 0),
    ("Damascus Central Hospital", "Hospital", "Damascus", 650, 0),
    ("Al-Mazzeh University Hospital", "Hospital", "Damascus", 480, 0),
    ("Children's Hospital - Damascus", "Hospital", "Damascus", 300, 120),
    ("Damascus Donation Center - Abu Rummaneh", "Collection Center", "Damascus", 12, 60),
    ("Mobile Unit - Damascus 1", "Mobile Unit", "Damascus", 6, 200),
    ("Rif Dimashq General Hospital", "Hospital", "Rif Dimashq", 350, 90),
    ("Jaramana Donation Center", "Collection Center", "Rif Dimashq", 8, 300),
    ("Aleppo Regional Blood Bank", "Blood Bank", "Aleppo", 30, 0),
    ("Aleppo University Teaching Hospital", "Hospital", "Aleppo", 600, 30),
    ("Aleppo Al-Razi Hospital", "Hospital", "Aleppo", 320, 150),
    ("Mobile Unit - Aleppo", "Mobile Unit", "Aleppo", 6, 380),
    ("Homs Regional Blood Bank", "Blood Bank", "Homs", 24, 60),
    ("Homs National Hospital", "Hospital", "Homs", 420, 60),
    ("Hama National Hospital", "Hospital", "Hama", 380, 180),
    ("Hama Blood Bank", "Blood Bank", "Hama", 16, 180),
    ("Latakia Regional Blood Bank", "Blood Bank", "Latakia", 20, 100),
    ("Latakia University Hospital", "Hospital", "Latakia", 520, 100),
    ("Jableh National Hospital", "Hospital", "Latakia", 220, 420),
    ("Tartus National Hospital", "Hospital", "Tartus", 300, 240),
    ("Tartus Blood Bank", "Blood Bank", "Tartus", 14, 240),
    ("Daraa National Hospital", "Hospital", "Daraa", 260, 520),
    ("Suwayda National Hospital", "Hospital", "As-Suwayda", 240, 600),
    ("Deir ez-Zor Hospital", "Hospital", "Deir ez-Zor", 180, 760),
    ("Mobile Unit - Latakia", "Mobile Unit", "Latakia", 5, 700),
    ("Salamiyah Hospital", "Hospital", "Hama", 120, 820),
]
FAC = []
fac_rows = []
for i, (n, t, g, beds, ob) in enumerate(FAC_SPEC):
    cid, cla, clo = random.choice(CITIES[g])
    la, lo = cla + rng.normal(0, 0.01), clo + rng.normal(0, 0.01)
    cfg = {"slot_minutes": 15, "open": "08:00", "close": "14:00" if t != "Blood Bank" else "20:00",
           "fefo_override_requires_reason": True, "emergency_batch_size": 40}
    status = "Frozen" if n == "Jableh National Hospital" and False else "Active"
    created = at(ob, 9) + timedelta(minutes=random.randint(0, 300))
    FAC.append(dict(id=i + 1, name=n, type=t, gov=g, beds=beds, ob=ob, loc=cid, lat=la, lon=lo))
    fac_rows.append([i + 1, n, t, cid, f"{la:.6f}", f"{lo:.6f}", beds, status, jdump(cfg), ts(created)])
# one mobile unit was frozen after a vehicle breakdown (still has history)
for r in fac_rows:
    if r[1] == "Mobile Unit - Aleppo": r[7] = "Frozen"
write("facility", ["Facility_ID", "Name", "Type", "Location_ID", "Latitude", "Longitude", "Bed_Count", "Status",
                   "Config_Settings", "Created_At"], fac_rows)
FROZEN_FROM = {12: DI(date(2025, 9, 1))}   # Mobile Unit - Aleppo stops collecting
COLLECT = [f for f in FAC]                                       # all facilities collect blood
STOCK = [f for f in FAC if f["type"] in ("Hospital", "Blood Bank")]   # keep inventory
HOSP = [f for f in FAC if f["type"] == "Hospital"]
BANK_OF = {}   # gov -> blood bank id (else nearest by list order)
for f in FAC:
    if f["type"] == "Blood Bank": BANK_OF[f["gov"]] = f["id"]
def bank_for(f):
    if f["gov"] in BANK_OF: return BANK_OF[f["gov"]]
    near_map = {"Rif Dimashq": "Damascus", "Daraa": "Damascus", "As-Suwayda": "Damascus", "Deir ez-Zor": "Homs"}
    return BANK_OF[near_map.get(f["gov"], "Damascus")]
FBY = {f["id"]: f for f in FAC}

# ------------------------------------------------------------------ STAFF
staff_rows = []; STAFF_BY = defaultdict(lambda: defaultdict(list))   # fac -> role -> [ids]
sid = 1
used_user = set()
def mk_staff(fac, role, created):
    global sid
    g = "Male" if rng.random() < (0.35 if role in ("Nurse",) else 0.6) else "Female"
    name = person(g); first, last = name.split(" ", 1)
    base = (first[0] + last.replace("Al-", "").replace(" ", "")).lower()
    u = base; k = 1
    while u in used_user: k += 1; u = f"{base}{k}"
    used_user.add(u)
    shift = {"Nurse": ("08:00:00", "14:00:00"), "Lab Technician": ("08:00:00", "16:00:00")}.get(role, ("08:00:00", "15:00:00"))
    if role in ("Ministry Official", "System Admin", "Institution Admin"): shift = ("", "")
    two_fa = 1 if role in ("Blood Bank Manager", "Ministry Official", "System Admin") or rng.random() < 0.2 else 0
    row = [sid, fac or "", name, f"{u}@{'moh.gov.sy' if role == 'Ministry Official' else 'qatradam.sy'}", u, bcrypt_like(),
           RID[role], 0, 1, two_fa, base64.b32encode(rng.bytes(10)).decode() if two_fa else "", "", shift[0], shift[1],
           ts(created)]
    staff_rows.append(row)
    if fac: STAFF_BY[fac][role].append(sid)
    sid += 1
    return sid - 1
SYS_ADMINS = [mk_staff(None, "System Admin", at(0, 8) - timedelta(days=30)) for _ in range(2)]
MINISTRY = [mk_staff(None, "Ministry Official", at(0, 9) + timedelta(days=int(rng.integers(0, 60)))) for _ in range(4)]
for f in FAC:
    c = at(f["ob"], 10)
    big = f["beds"] >= 400 or f["type"] == "Blood Bank"
    n_nurse = {"Hospital": 6 if big else 4, "Blood Bank": 8, "Collection Center": 4, "Mobile Unit": 3}[f["type"]]
    mk_staff(f["id"], "Blood Bank Manager", c)
    for _ in range(n_nurse): mk_staff(f["id"], "Nurse", c + timedelta(days=int(rng.integers(0, 30))))
    if f["type"] in ("Hospital", "Blood Bank"):
        for _ in range(3 if big else 2): mk_staff(f["id"], "Lab Technician", c + timedelta(days=int(rng.integers(0, 30))))
        for _ in range(2 if big else 1): mk_staff(f["id"], "Inventory Supervisor", c + timedelta(days=int(rng.integers(0, 30))))
# staff turnover: some later hires with default password still set / inactive leavers
STAFF_TURNOVER = []
for f in FAC:
    for _ in range(int(rng.integers(0, 3))):
        d0 = int(rng.integers(max(f["ob"], 200), NDAYS - 5))
        s = mk_staff(f["id"], "Nurse", at(d0, 11))
        if d0 > NDAYS - 25: staff_rows[s - 1][7] = 1           # has not changed the default password yet
    if rng.random() < 0.4:
        leaver = random.choice(STAFF_BY[f["id"]]["Nurse"])
        staff_rows[leaver - 1][8] = 0
        STAFF_TURNOVER.append(leaver)
LEFT = set(STAFF_TURNOVER)

def pick(fac, role, day=None):
    lst = [s for s in STAFF_BY[fac][role] if s not in LEFT or (day is not None and day < NDAYS * 0.6)]
    if not lst: lst = STAFF_BY[fac][role] or STAFF_BY[fac]["Blood Bank Manager"]
    return random.choice(lst)
def staff_created_day(s): return DI(datetime.strptime(staff_rows[s - 1][14], "%Y-%m-%d %H:%M:%S").date())

# ------------------------------------------------------------------ INSTITUTION
INST_SPEC = [("Damascus University", "University", "Damascus", 9000), ("Aleppo University", "University", "Aleppo", 7000),
             ("Tishreen University", "University", "Latakia", 5000), ("Al-Baath University", "University", "Homs", 4500),
             ("Hama University", "University", "Hama", 2500), ("Tartus University", "University", "Tartus", 1800),
             ("Syrian Virtual University", "University", "Damascus", 1500), ("Arab International University", "University", "Rif Dimashq", 1800),
             ("Syrian Private University", "University", "Rif Dimashq", 1600), ("Al-Andalus University", "University", "Tartus", 900),
             ("Syriatel", "Company", "Damascus", 1400), ("MTN Syria", "Company", "Damascus", 1100),
             ("Syrian Commercial Bank", "Company", "Damascus", 1600), ("Al-Baraka Bank Syria", "Company", "Damascus", 600),
             ("Aleppo Textile Company", "Company", "Aleppo", 800), ("Latakia Port Company", "Company", "Latakia", 900),
             ("Homs Oil Refinery", "Company", "Homs", 1300), ("Syrian Railways", "Government", "Aleppo", 900),
             ("Ministry of Education - Damascus", "Government", "Damascus", 2000), ("Damascus Governorate", "Government", "Damascus", 1200),
             ("Syrian Arab Red Crescent", "NGO", "Damascus", 3000), ("Al-Birr Charity", "NGO", "Homs", 300),
             ("Sanad Youth Team", "NGO", "Aleppo", 250), ("Basmet Amal Volunteers", "NGO", "Latakia", 200),
             ("Ibn Khaldoun High School", "School", "Damascus", 400), ("Al-Mutanabbi Secondary School", "School", "Aleppo", 350),
             ("Jawdat al-Hashimi School", "School", "Damascus", 380), ("Homs Technical Institute", "School", "Homs", 500),
             ("Latakia Nursing Institute", "School", "Latakia", 300), ("Tartus Engineers Syndicate", "NGO", "Tartus", 700),
             ("Damascus Doctors Syndicate", "NGO", "Damascus", 1500), ("Aleppo Chamber of Industry", "Company", "Aleppo", 500)]
INST = []
for i, (n, t, g, size) in enumerate(INST_SPEC):
    ob = int(rng.integers(0, 900)) if i > 3 else int(rng.integers(0, 60))
    admin = mk_staff(None, "Institution Admin", at(ob, 10))
    code = "".join(random.choice("ABCDEFGHJKLMNPQRSTUVWXYZ23456789") for _ in range(6))
    INST.append(dict(id=i + 1, name=n, type=t, gov=g, size=size, ob=ob, admin=admin, code=code))
GOV_INST = defaultdict(list)
for x in INST: GOV_INST[x["gov"]].append(x)

# ------------------------------------------------------------------ DONOR registry
GOV_CODE = {g: i + 1 for i, g in enumerate(GOV_NAMES)}
donors = []   # dict per donor
def new_donor(day, gov=None, ambassador=False, ph=None, gender=None, bt=None):
    gov = gov or GOV_NAMES[rng.choice(len(GOV_NAMES), p=GOV_W)]
    g = gender or ("Male" if rng.random() < 0.74 else "Female")
    age = float(np.clip(rng.gamma(4.5, 6.0) + 17, 18, 64))
    dob = D(day) - timedelta(days=int(age * 365.25 + rng.integers(0, 365)))
    inst = None
    if not ambassador and rng.random() < 0.33:
        cand = [x for x in GOV_INST.get(gov, []) if x["ob"] <= day]
        if not cand: cand = [x for x in INST if x["ob"] <= day and x["gov"] in ("Damascus", "Rif Dimashq")]
        if cand:
            w = np.array([x["size"] for x in cand], float); inst = cand[rng.choice(len(cand), p=w / w.sum())]["id"]
    r = rng.random()   # donor engagement: many one-time donors, a core of regular donors
    rate = 0.35 if r < 0.45 else (1.2 if r < 0.80 else (2.4 if r < 0.95 else 3.4))   # donations per year wish
    known_bt = bt or BT[rng.choice(8, p=BT_P)]
    d = dict(id=len(donors) + 1, gov=gov, city=random.choice(CITIES[gov])[0], gender=g, dob=dob, inst=inst,
             reg=day, rate=rate * (0.85 if g == "Female" else 1.0), bt=known_bt,
             bt_known=ambassador or rng.random() < 0.82, next_ok=day + 1, perm=False, temp_until=None,
             last=None, ndon=0, amb=ambassador, phone=ph or phone(), nid=nid(GOV_CODE[gov]), consent=1,
             points=0, created=at(day, 8) + timedelta(minutes=int(rng.integers(0, 840))), active=True,
             churn=day + int(rng.exponential(900 if rate > 1 else 420)),
             resp=float(resp_rng.lognormal(-0.5, 1.0)))   # some donors answer most calls, others almost never
    if rng.random() < 0.06: d["consent"] = 0      # chose to hide from leaderboard / no data sharing
    donors.append(d)
    return d

# ------------------------------------------------------------------ static tables
RULES = [("Whole Blood", "Male", 90), ("Whole Blood", "Female", 120), ("Whole Blood", "Other", 120),
         ("Plasma", "Male", 14), ("Plasma", "Female", 14), ("Plasma", "Other", 14),
         ("Platelets", "Male", 7), ("Platelets", "Female", 7), ("Platelets", "Other", 7),
         ("Double Red Cells", "Male", 112), ("Double Red Cells", "Female", 168), ("Double Red Cells", "Other", 168)]
write("recovery_period_rule", ["Rule_ID", "Donation_Type", "Gender", "Days_Required"],
      [[i + 1, a, b, c] for i, (a, b, c) in enumerate(RULES)])
REC = {(a, b): c for a, b, c in RULES}

BADGES = [("FIRST_DROP", "First Drop", "Complete the first donation"),
          ("LIFE_SAVER", "Life Saver", "One of your blood units was transfused to a patient"),
          ("HERO_5", "Hero 5", "Complete 5 donations"), ("HERO_10", "Hero 10", "Complete 10 donations"),
          ("HERO_20", "Hero 20", "Complete 20 donations"),
          ("EMERGENCY_RESPONDER", "Emergency Responder", "Donate in response to an emergency call"),
          ("REGULAR_DONOR", "Regular Donor", "Donate 3 times within 12 months"),
          ("PLATELET_DONOR", "Platelet Donor", "Complete a platelet apheresis donation"),
          ("WORLD_DONOR_DAY", "World Donor Day", "Donate during World Blood Donor Day week"),
          ("AMBASSADOR", "Ambassador", "Join the platform as a recovered patient and donate"),
          ("RARE_BLOOD", "Rare Blood", "Donate with a negative blood type")]
BID = {b[0]: i + 1 for i, b in enumerate(BADGES)}
write("badge", ["Badge_ID", "Code", "Name", "Criteria"], [[i + 1, *b] for i, b in enumerate(BADGES)])

PRODUCTS = ["Whole Blood", "RBC", "Plasma", "Platelets", "Cryoprecipitate"]
SHELF = {"Whole Blood": 35, "RBC": 42, "Plasma": 365, "Platelets": 5, "Cryoprecipitate": 365}

# safety thresholds per stocking facility
thr_rows = []; THR = {}
tid = 1
for f in STOCK:
    scale = (f["beds"] / 400) if f["type"] == "Hospital" else 2.2
    for b, p in zip(BT, BT_P):
        for prod, base in [("Whole Blood", 1), ("RBC", 40), ("Plasma", 25), ("Platelets", 3), ("Cryoprecipitate", 6)]:
            v = max(1, int(round(base * p * scale + (1 if p > 0.1 and base > 3 else 0))))
            if prod == "Whole Blood" and p < 0.05: v = 1
            thr_rows.append([tid, f["id"], b, prod, v]); THR[(f["id"], b, prod)] = v; tid += 1
write("safety_threshold", ["Threshold_ID", "Facility_ID", "Blood_Type", "Product_Type", "Min_Units"], thr_rows)

# ------------------------------------------------------------------ simulation state
appt_rows, unit_rows, transfer_rows, alloc_rows = [], [], [], []
reward_rows, dbadge_rows, defer_rows, log_rows = [], [], [], []
em_rows, resp_rows, notif_rows = [], [], []
shift_rows = []
units = []          # dict per unit (mutable until written)
inv = defaultdict(list)    # (fac, bt, prod) -> sorted list of (exp_day, uid)
testing = defaultdict(list)   # day -> [uid] becoming tested that day
pending_em_appts = defaultdict(list)   # day -> [(donor, fac, emergency_id)]
donor_badges = defaultdict(set)
donor_don_days = defaultdict(list)
patients = []       # consenting patients for ambassador invitations
last_em = {}
DBG = defaultdict(int)        # (fac, bt) -> day of last emergency call
QR = set()

def log(day_dt, action, entity, eid, staff=None, donor=None, fac=None, details=None):
    log_rows.append([len(log_rows) + 1, staff or "", donor or "", fac or "", action, entity, eid if eid is not None else "",
                     ts(day_dt), jdump(details) if details else ""])

def notify(dt, ntype, title, msg, donor=None, staff=None, ph="", channel="Push", read_p=0.6):
    if dt > at(NDAYS - 1, 23, 59):   # not sent yet at the end of the data
        notif_rows.append([len(notif_rows) + 1, donor or "", staff or "", ph, channel, ntype, title, msg, "Queued", "", ""]); return
    st = "Sent" if rng.random() > 0.015 else "Failed"
    sent = rmin(dt, 0, 2) if st == "Sent" else None
    read = None
    if st == "Sent" and channel == "Push" and rng.random() < read_p:
        read = sent + timedelta(minutes=int(rng.exponential(180)) + 1)
        if read > at(NDAYS - 1, 23, 59): read = None
    notif_rows.append([len(notif_rows) + 1, donor or "", staff or "", ph, channel, ntype, title, msg, st, ts(sent), ts(read)])

def give_badge(d, code, dt):
    if code in donor_badges[d["id"]]: return
    donor_badges[d["id"]].add(code)
    dbadge_rows.append([len(dbadge_rows) + 1, d["id"], BID[code], ts(dt)])
    notify(dt, "Reward", "New badge", f"Congratulations! You earned the '{BADGES[BID[code] - 1][1]}' badge.", donor=d["id"])

def reward(d, pts, mult, reason, src_type, src_id, dt):
    reward_rows.append([len(reward_rows) + 1, d["id"], d["inst"] or "", pts, mult, reason, src_type, src_id, ts(dt)])
    d["points"] += pts * mult
    if src_type == "Appointment": notify(dt, "Reward", "Points added", f"You earned {pts * mult} points: {reason}.", donor=d["id"], read_p=0.5)

def transfer(uid, src, dst, day, reason, fast=False):
    """Move a unit between facilities. Returns the arrival day (or None if cancelled/damaged)."""
    u = units[uid - 1]
    req = pick(dst, "Inventory Supervisor") if FBY[dst]["type"] != "Collection Center" else pick(dst, "Blood Bank Manager")
    sender = pick(src, "Inventory Supervisor") if FBY[src]["type"] in ("Hospital", "Blood Bank") else pick(src, "Nurse")
    recv = pick(dst, "Inventory Supervisor")
    t0 = at(day, 9) + timedelta(minutes=int(rng.integers(0, 420)))
    if u.get("avail") and t0 < u["avail"]: t0 = u["avail"] + timedelta(minutes=int(rng.integers(5, 40)))
    initiated = t0 + timedelta(minutes=int(rng.integers(5, 90)))
    travel_h = 1 + (0 if FBY[src]["gov"] == FBY[dst]["gov"] else rng.integers(2, 7))
    tid_ = len(transfer_rows) + 1
    r = rng.random()
    if r < 0.02:   # cancelled before sending
        transfer_rows.append([tid_, uid, src, dst, req, "", "", "Cancelled", "", "", ts(initiated), ""])
        log(initiated, "transfer.cancelled", "TRANSFER", tid_, staff=req, fac=dst)
        return "cancel", None
    confirmed = initiated + timedelta(hours=int(travel_h), minutes=int(rng.integers(0, 50)))
    if confirmed > at(NDAYS - 1, 23, 59):
        transfer_rows.append([tid_, uid, src, dst, req, sender, "", "In Transit", ts(initiated), "", "", ""])
        u["status"] = "In Transit"; u["intransit"] = True
        return "transit", None
    if r < 0.025:
        note = random.choice(["Cold chain broken: cooler temperature above 10 C on arrival",
                              "Bag punctured during transport", "Seal broken on arrival", "Haemolysis observed on arrival"])
        transfer_rows.append([tid_, uid, src, dst, req, sender, recv, "Damaged", ts(initiated), ts(confirmed), "", note])
        u["status"] = "Discarded"; u["reason"] = "Damaged in transfer: " + note; u["cur"] = dst
        log(confirmed, "transfer.damaged", "TRANSFER", tid_, staff=recv, fac=dst, details={"unit": u["barcode"]})
        return "damaged", None
    transfer_rows.append([tid_, uid, src, dst, req, sender, recv, "Confirmed", ts(initiated), ts(confirmed), "", ""])
    log(initiated, "transfer.initiated", "TRANSFER", tid_, staff=sender, fac=src, details={"to": dst, "reason": reason})
    log(confirmed, "transfer.confirmed", "TRANSFER", tid_, staff=recv, fac=dst)
    if reason == "near_expiry":
        notify(initiated, "Transfer Alert", "Incoming transfer", f"Unit {u['barcode']} ({u['bt']} {u['prod']}) is on its way to your facility.", staff=recv)
    u["cur"] = dst; u["avail"] = confirmed + timedelta(minutes=int(rng.integers(10, 30)))
    return "ok", DI(confirmed.date())

def stock_count(fac, bt, prod): return len(inv[(fac, bt, prod)])

def add_stock(uid, fac):
    u = units[uid - 1]; u["cur"] = fac
    bisect.insort(inv[(fac, u["bt"], u["prod"])], (u["exp"], uid))

arrivals = defaultdict(list)    # day -> [(uid, fac)]
def arrive(uid, fac, arr, day):
    if arr <= day: add_stock(uid, fac)       # same-day delivery
    else: arrivals[arr].append((uid, fac))

def make_units(appt_id, d, fac, dtype, day, coll_dt):
    """Create the blood units of a completed donation and queue them for testing."""
    f = FBY[fac]
    prods = []
    if dtype == "Whole Blood":
        if rng.random() < 0.04: prods = ["Whole Blood"]
        else:
            prods = ["RBC"]
            if rng.random() < 0.92: prods.append("Plasma")
            if f["type"] in ("Blood Bank",) and rng.random() < 0.24 or f["type"] == "Hospital" and rng.random() < 0.08:
                prods.append("Platelets")
            if "Plasma" in prods and rng.random() < 0.07: prods.append("Cryoprecipitate")
    elif dtype == "Plasma": prods = ["Plasma"]
    elif dtype == "Platelets": prods = ["Platelets"]
    else: prods = ["RBC", "RBC"]
    # infection screening result is shared by all units of the donation
    first = d["ndon"] == 0
    res = {"HIV": "Negative", "HBV": "Negative", "HCV": "Negative", "Syphilis": "Negative"}
    k = 2.2 if first else 0.35    # first-time donors carry most positives
    if rng.random() < 0.0004 * k: res["HIV"] = "Positive"
    if rng.random() < 0.012 * k: res["HBV"] = "Positive"
    if rng.random() < 0.0035 * k: res["HCV"] = "Positive"
    if rng.random() < 0.003 * k: res["Syphilis"] = "Positive"
    inconclusive = rng.random() < 0.002
    test_day = day + (1 if rng.random() < 0.75 else 2)
    lab_fac = fac if f["type"] in ("Hospital", "Blood Bank") else bank_for(f)
    out = []
    for n, prod in enumerate(prods):
        uid = len(units) + 1
        exp_dt = coll_dt + timedelta(days=SHELF[prod])
        bc = f"QD{coll_dt:%y%m%d}{fac:02d}{appt_id:06d}{n}"
        units.append(dict(id=uid, barcode=bc, appt=appt_id, cfac=fac, bt=d["bt"], prod=prod, coll=coll_dt, exp=DI(exp_dt.date()),
                          exp_dt=exp_dt, status="Collected", res=res, inconclusive=inconclusive, test_day=test_day,
                          lab=lab_fac, cur=fac, reason="", donor=d["id"], test_dt=None, tester=None, intransit=False))
        out.append(uid)
        testing[test_day].append(uid)
    return out

# ------------------------------------------------------------------ main loop
# initial registered population (people who registered in the first weeks)
for _ in range(1800): new_donor(int(rng.integers(0, 20)))
DAILY_SUPPLY = 78.0        # completed donations per day at full adoption on a normal day
DAILY_REG = 26.0           # new registrations per day at full adoption
DEMAND = {"RBC": 0.87, "Whole Blood": 0.85, "Plasma": 0.85, "Platelets": 0.90, "Cryoprecipitate": 0.80}
TOTAL_SHARE = sum(f["beds"] / 400 if f["type"] == "Hospital" else 0.9 for f in STOCK)
PROD_YIELD = {"RBC": 0.95, "Whole Blood": 0.04, "Plasma": 0.88, "Platelets": 0.17, "Cryoprecipitate": 0.06}
appt_id = 0
pid = 0

def weighted_pick(cands, n, weights):
    if n <= 0 or len(cands) == 0: return []
    w = np.asarray(weights, float); w /= w.sum()
    n = min(n, len(cands))
    return list(rng.choice(len(cands), size=n, replace=False, p=w))

def facilities_open(day):
    out = []
    for f in COLLECT:
        if f["ob"] > day: continue
        if f["id"] in FROZEN_FROM and day >= FROZEN_FROM[f["id"]]: continue
        if f["type"] == "Mobile Unit" and rng.random() > 0.35: continue    # mobile unit works on campaign days
        if D(day).weekday() == 4 and f["type"] != "Blood Bank": continue    # Friday
        out.append(f)
    return out

def book(d, f, day, dtype, emergency_id=None, forced_outcome=None):
    """Create one appointment and everything that follows it. Returns appointment id."""
    global appt_id
    appt_id += 1
    aid = appt_id
    hour = 8 + int(rng.integers(0, 6 if f["type"] != "Blood Bank" else 11))
    sched = at(day, hour, int(rng.choice([0, 15, 30, 45])))
    dur = {"Whole Blood": 30, "Plasma": 45, "Platelets": 90, "Double Red Cells": 45}[dtype]
    created = sched - timedelta(days=int(rng.integers(1, 15)), hours=int(rng.integers(0, 10)))
    if emergency_id: created = sched - timedelta(hours=int(rng.integers(2, 20)))
    if created < d["created"]: created = d["created"] + timedelta(minutes=10)
    if created > at(NDAYS - 1, 22): created = at(NDAYS - 1, 8) + timedelta(minutes=int(rng.integers(0, 800)))
    while True:
        qr = base64.urlsafe_b64encode(rng.bytes(24)).decode().rstrip("=")
        if qr not in QR: QR.add(qr); break
    sa = {"feeling_well": True, "weight_over_50kg": True, "recent_illness_14d": False, "tattoo_or_piercing_6m": False,
          "travel_malaria_area_12m": False, "pregnant_or_breastfeeding": False if d["gender"] == "Female" else None,
          "medications": bool(rng.random() < 0.08)}
    status, outcome, notes = "Completed", "Completed", ""
    nurse = pick(f["id"], "Nurse", day)
    bed = int(rng.integers(1, max(2, min(f["beds"], 12)) + 1))
    r = rng.random()
    if day > NDAYS - 1:
        status, outcome = "Scheduled", ""
    elif not emergency_id and r < 0.055: status, outcome = "Cancelled", ""
    elif not emergency_id and r < 0.055 + (0.075 if day < NDAYS / 2 else 0.055): status, outcome = "No Show", ""   # reminders lower no-shows
    bp = hb = pulse = temp = ""
    if status == "Completed":
        sys_ = int(np.clip(rng.normal(121, 12), 92, 185)); dia = int(np.clip(sys_ * 0.65 + rng.normal(0, 6), 55, 115))
        bp = f"{sys_}/{dia}"
        hbv = rng.normal(15.0 if d["gender"] == "Male" else 13.3, 1.15); hb = f"{hbv:.2f}"
        pulse = int(np.clip(rng.normal(76, 10), 48, 118)); tv = rng.normal(36.7, 0.25); temp = f"{tv:.1f}"
        low_hb = hbv < (13.0 if d["gender"] == "Male" else 12.5)
        if low_hb or sys_ > 180 or dia > 100 or tv > 37.5 or pulse > 100 or pulse < 50:
            outcome = "Clinical Deferral"
        elif rng.random() < 0.012:
            outcome = "Complication"
            notes = random.choice(["Mild vasovagal reaction (dizziness), recovered after 15 minutes of rest and fluids",
                                   "Small haematoma at the venipuncture site, cold compress applied",
                                   "Donor fainted briefly after donation, monitored for 30 minutes and discharged",
                                   "Citrate reaction (tingling lips) during apheresis, procedure slowed and calcium given",
                                   "Collection stopped early due to slow flow; incomplete bag discarded"])
    rec_by = nurse if rng.random() < 0.85 else pick(f["id"], "Nurse", day)
    row = [aid, d["id"], f["id"], dtype, ts(sched), dur, bed if status in ("Completed",) else "",
           nurse if status == "Completed" else "", qr, status, 1 if emergency_id else 0, emergency_id or "",
           jdump(sa), bp, hb, pulse, temp, outcome if status == "Completed" else "", notes,
           rec_by if status == "Completed" else "", ts(created)]
    appt_rows.append(row)
    log(created, "appointment.booked", "APPOINTMENT", aid, donor=d["id"], fac=f["id"])
    # reminder the day before
    rem = sched - timedelta(hours=18)
    if rem > created and status != "Cancelled":
        notify(rem, "Reminder", "Donation appointment tomorrow", f"Your appointment at {f['name']} is tomorrow at {sched:%H:%M}.", donor=d["id"])
    if status == "Cancelled":
        log(created + (sched - created) / 2, "appointment.cancelled", "APPOINTMENT", aid, donor=d["id"], fac=f["id"])
        return aid, None
    if status != "Completed": return aid, None
    coll = sched + timedelta(minutes=int(rng.integers(5, 25)))
    log(coll + timedelta(minutes=dur), "donation.recorded", "APPOINTMENT", aid, staff=rec_by, fac=f["id"],
        details={"outcome": outcome, "hb": hb, "bp": bp})
    if outcome == "Clinical Deferral":
        reason, days = ("Low hemoglobin", 90) if float(hb) < (13.0 if d["gender"] == "Male" else 12.5) else \
            random.choice([("High blood pressure", 14), ("Fever / raised temperature", 14), ("Abnormal pulse rate", 7)])
        end = D(day) + timedelta(days=days)
        defer_rows.append([len(defer_rows) + 1, d["id"], f["id"], rec_by, "Temporary", reason, ds(D(day)), ds(end)])
        d["temp_until"] = day + days; d["next_ok"] = max(d["next_ok"], day + days)
        log(coll, "deferral.created", "DEFERRAL_RECORD", len(defer_rows), staff=rec_by, donor=d["id"], fac=f["id"])
        notify(coll + timedelta(minutes=30), "Eligibility", "Temporary deferral",
               f"Thank you for coming. You can donate again after {ds(end)} ({reason.lower()}).", donor=d["id"])
        return aid, None
    if "incomplete bag" in notes:
        d["next_ok"] = day + REC[(dtype, d["gender"])]; return aid, None
    # successful donation
    us = make_units(aid, d, f["id"], dtype, day, coll)
    d["ndon"] += 1; d["last"] = day
    donor_don_days[d["id"]].append(day)
    d["next_ok"] = day + REC[(dtype, d["gender"])]
    d["bt_known"] = True
    return aid, us

def process_tests(day):
    for uid in testing.pop(day, []):
        u = units[uid - 1]
        if u["status"] != "Collected": continue
        lab = u["lab"]
        tester = pick(lab, "Lab Technician", day)
        tdt = at(day, 9) + timedelta(minutes=int(rng.integers(0, 480)))
        u["test_dt"], u["tester"] = tdt, tester
        u["avail"] = tdt + timedelta(minutes=int(rng.integers(20, 60)))
        d = donors[u["donor"] - 1]
        pos = [k for k, v in u["res"].items() if v == "Positive"]
        first_of_donation = units[uid - 2]["appt"] != u["appt"] if uid > 1 else True
        if pos:
            u["status"], u["result"] = "Discarded", "Failed"
            u["reason"] = "Positive screening: " + ", ".join(pos)
            if first_of_donation:
                log(tdt, "test.recorded", "BLOOD_UNIT", uid, staff=tester, fac=lab, details={"result": "Failed", "markers": pos})
                if not d["perm"]:
                    d["perm"] = True
                    defer_rows.append([len(defer_rows) + 1, d["id"], lab, tester, "Permanent",
                                       f"Positive {pos[0]} screening test", ds(D(day)), ""])
                    log(tdt, "deferral.created", "DEFERRAL_RECORD", len(defer_rows), staff=tester, donor=d["id"], fac=lab)
                    notify(tdt + timedelta(hours=2), "Eligibility", "Please contact the blood bank",
                           "Your last test needs a follow-up. Please visit the blood bank for a confidential consultation.", donor=d["id"])
            continue
        if u["inconclusive"]:
            u["status"], u["result"], u["reason"] = "Discarded", "Inconclusive", "Inconclusive screening result, unit discarded by policy"
            continue
        u["result"] = "Passed"; u["status"] = "Available"
        if first_of_donation:
            log(tdt, "test.recorded", "BLOOD_UNIT", uid, staff=tester, fac=lab, details={"result": "Passed"})
            a = appt_rows[u["appt"] - 1]
            em = a[10] == 1
            mult = 2 if em or (D(day).month == 6 and 10 <= D(day).day <= 18) else 1
            reward(d, 100, mult, "Emergency donation" if em else "Completed donation", "Appointment", u["appt"], tdt + timedelta(minutes=5))
            give_badge(d, "FIRST_DROP", tdt)
            if d["ndon"] >= 5: give_badge(d, "HERO_5", tdt)
            if d["ndon"] >= 10: give_badge(d, "HERO_10", tdt)
            if d["ndon"] >= 20: give_badge(d, "HERO_20", tdt)
            if em: give_badge(d, "EMERGENCY_RESPONDER", tdt)
            if a[3] == "Platelets": give_badge(d, "PLATELET_DONOR", tdt)
            if d["bt"].endswith("-"): give_badge(d, "RARE_BLOOD", tdt)
            if d["amb"]: give_badge(d, "AMBASSADOR", tdt)
            sd = DI(datetime.strptime(a[4], "%Y-%m-%d %H:%M:%S").date())
            if D(sd).month == 6 and 10 <= D(sd).day <= 16: give_badge(d, "WORLD_DONOR_DAY", tdt)
            dd = [x for x in donor_don_days[d["id"]] if x > day - 365]
            if len(dd) >= 3: give_badge(d, "REGULAR_DONOR", tdt)
        # move to stock: collection points send everything to their blood bank
        if u["cur"] == lab and FBY[lab]["type"] in ("Hospital", "Blood Bank"):
            add_stock(uid, lab)
        else:
            res, arr = transfer(uid, u["cur"], lab, day, "to_blood_bank")
            if res == "ok": arrive(uid, lab, arr, day)
            elif res == "cancel": add_stock(uid, lab)

def emergency(day, fac_id, bt, prod, urgency, scope="Hospital", target=None, creator=None, gov=None):
    f = FBY[fac_id] if fac_id else None
    eid = len(em_rows) + 1
    cdt = at(day, 8) + timedelta(minutes=int(rng.integers(0, 600)))
    creator = creator or (pick(fac_id, "Blood Bank Manager") if fac_id else random.choice(MINISTRY))
    target = target or int({"Low": 3, "Medium": 5, "High": 8, "Critical": 12}[urgency] * (1 + rng.random()))
    gov = gov or (f["gov"] if f else None)
    loc_id = GOV_ID[gov] if scope == "Regional" else ""
    radius = {"Hospital": 10, "Regional": 40, "National": 500}[scope]
    pool = [d for d in donors if d["reg"] <= day and d["active"] and not d["perm"] and d["next_ok"] <= day + 1
            and (scope == "National" or d["gov"] == gov)
            and (d["bt"] == bt or (bt in ("A+", "B+", "AB+", "O+") and d["bt"] in ("O-", "O+") and rng.random() < 0.15)
                 or prod in ("Plasma",) and d["bt"].startswith("AB"))]
    random.shuffle(pool)
    accepted = 0; batch = 0; bsize = 25 if scope == "Hospital" else (60 if scope == "Regional" else 300)
    log(cdt, "emergency.launched", "EMERGENCY_CALL", eid, staff=creator, fac=fac_id,
        details={"blood_type": bt, "product": prod, "urgency": urgency, "scope": scope})
    pos = 0
    acc_rate = {"Low": 0.08, "Medium": 0.11, "High": 0.15, "Critical": 0.22}[urgency] * (1.6 if scope == "National" else 1)
    while accepted < target and pos < len(pool) and batch < 3:
        batch += 1
        if batch > 1: radius = int(radius * 1.5)
        bdt = cdt + timedelta(minutes=30 * (batch - 1) + 1)
        for d in pool[pos:pos + bsize]:
            rid = len(resp_rows) + 1
            r = rng.random()
            dla, dlo = CITY_XY[d["city"]]
            tla, tlo = (f["lat"], f["lon"]) if f else next((g[1], g[2]) for g in GOVS if g[0] == (gov or d["gov"]))
            dist = 6371 * 2 * math.asin(math.sqrt(math.sin(math.radians(tla - dla) / 2) ** 2 + math.cos(math.radians(dla))
                   * math.cos(math.radians(tla)) * math.sin(math.radians(tlo - dlo) / 2) ** 2))
            p_acc = min(0.95, acc_rate * d["resp"] * 1.6 * math.exp(-dist / 25) * (1.25 if d["rate"] > 1 else 0.8))
            if r < p_acc and accepted < target:
                resp, rdt = "Accepted", bdt + timedelta(minutes=int(rng.exponential(25)) + 1); accepted += 1
                dt_ = day + (1 if rng.random() < 0.7 else 2)
                if f is None or scope != "Hospital":
                    cands = [x for x in STOCK if x["ob"] <= day and x["gov"] == d["gov"]] or [FBY[bank_for(FBY[1])]]
                    dest = random.choice(cands)
                else: dest = f
                pending_em_appts[dt_].append((d, dest, eid))
            elif r < p_acc + 0.30: resp, rdt = "Declined", bdt + timedelta(minutes=int(rng.exponential(40)) + 1)
            elif cdt.date() >= END - timedelta(days=0): resp, rdt = "Pending", None
            else: resp, rdt = "No Response", None
            resp_rows.append([rid, eid, d["id"], batch, resp, ts(bdt), ts(rdt)])
            notify(bdt, "Emergency", f"Urgent: {bt} {prod} needed",
                   f"{'A hospital near you' if scope != 'National' else 'Hospitals across Syria'} urgently need{'s' if scope != 'National' else ''} {bt} donors. Tap to respond.",
                   donor=d["id"], read_p=0.75)
        pos += bsize
    if accepted >= target: status, closed = "Fulfilled", cdt + timedelta(hours=int(rng.integers(2, 30)))
    elif day >= NDAYS - 2: status, closed = random.choice(["Open", "In Progress"]), None
    elif rng.random() < 0.06: status, closed = "Cancelled", cdt + timedelta(hours=int(rng.integers(1, 6)))
    else: status, closed = "Closed", cdt + timedelta(hours=int(rng.integers(12, 48)))
    if closed and closed > at(NDAYS - 1, 23, 59): status, closed = "In Progress", None
    em_rows.append([eid, scope, fac_id if scope == "Hospital" else "", loc_id, creator, bt, prod, urgency, target, radius,
                    accepted, batch, status, ts(cdt), ts(closed)])
    return eid

def allocate(day):
    """Hospital demand served first-expired-first-out; shortages trigger transfers and emergencies."""
    global pid
    af = adoption(day) * demand_factor(D(day))
    for f in STOCK:
        if f["ob"] > day: continue
        share = f["beds"] / 400 if f["type"] == "Hospital" else 0.9   # a blood bank serves smaller hospitals too
        for prod in PRODUCTS:
            base = DAILY_SUPPLY * PROD_YIELD[prod] * DEMAND[prod] / TOTAL_SHARE
            for bi, bt in enumerate(BT):
                lam = base * BT_P[bi] * share * af
                n = rng.poisson(lam)
                if n == 0: continue
                key = (f["id"], bt, prod)
                served = 0
                while served < n:
                    units_needed = min(n - served, int(rng.choice([1, 1, 1, 2, 2, 3])))
                    pid += 1
                    gender = "Male" if rng.random() < 0.55 else "Female"
                    pnid = nid(GOV_CODE[f["gov"]]); pph = phone()
                    consent = 1 if rng.random() < 0.28 else 0
                    adt = at(day, 7) + timedelta(minutes=int(rng.integers(0, 960)))
                    got = 0
                    for _ in range(units_needed):
                        lst = inv[key]
                        if not lst and rng.random() < 0.45 + 0.5 * day / NDAYS:
                            # urgent same-day order from the regional blood bank or a neighbour hospital
                            srcs = [bank_for(f)] + [x["id"] for x in STOCK if x["gov"] == f["gov"] and x["id"] != f["id"]]
                            if prod in ("Platelets", "Whole Blood", "Cryoprecipitate"):   # scarce products: search all banks
                                srcs += [x["id"] for x in STOCK if x["gov"] != f["gov"]]
                            for sfac in srcs:
                                if sfac != f["id"] and inv[(sfac, bt, prod)]:
                                    _, tuid = inv[(sfac, bt, prod)].pop(0)
                                    res, arr = transfer(tuid, sfac, f["id"], day, "urgent_request")
                                    if res in ("ok",): add_stock(tuid, f["id"])
                                    elif res == "cancel": add_stock(tuid, sfac)
                                    break
                            lst = inv[key]
                        if not lst: break
                        idx = 0
                        override = ""
                        if len(lst) > 2 and rng.random() < 0.025:
                            idx = 1
                            override = random.choice(["Oldest unit failed the crossmatch with the patient",
                                                      "Oldest unit reserved for a scheduled surgery",
                                                      "Physician requested fresher unit for neonatal transfusion",
                                                      "Oldest unit label damaged, pending re-verification"])
                        exp, uid = lst.pop(idx)
                        u = units[uid - 1]
                        staff = pick(f["id"], "Inventory Supervisor")
                        if u.get("avail") and adt < u["avail"]: adt = u["avail"] + timedelta(minutes=int(rng.integers(5, 60)))
                        tr = adt + timedelta(minutes=int(rng.integers(30, 360)))
                        if tr > at(NDAYS - 1, 23, 59) or (day == NDAYS - 1 and rng.random() < 0.5):
                            u["status"] = "Reserved"; tr = None
                        else: u["status"] = "Transfused"
                        alloc_rows.append([len(alloc_rows) + 1, uid, laravel_encrypted(pnid), pph, consent, staff, override,
                                           ts(adt), ts(tr)])
                        log(adt, "unit.allocated", "ALLOCATION", len(alloc_rows), staff=staff, fac=f["id"],
                            details={"unit": u["barcode"], "fefo_override": bool(override)})
                        got += 1
                        if tr:
                            d = donors[u["donor"] - 1]
                            ldt = tr + timedelta(hours=int(rng.integers(1, 30)))
                            if ldt <= at(NDAYS - 1, 23, 59):
                                notify(ldt, "Life Saved", "Your blood saved a life",
                                       f"Your {u['prod']} donation was just transfused to a patient at {f['name']}. Thank you!",
                                       donor=d["id"], read_p=0.85)
                                reward(d, 50, 1, "Your blood was transfused to a patient", "Allocation", len(alloc_rows), ldt)
                                give_badge(d, "LIFE_SAVER", ldt)
                    if got and consent and rng.random() < 0.7:
                        patients.append(dict(phone=pph, nid=pnid, gender=gender, day=day, bt=bt, gov=f["gov"]))
                    served += units_needed
                    DBG[(D(day).year, prod, "need")] += units_needed; DBG[(D(day).year, prod, "got")] += got
                    if got < units_needed:
                        short = units_needed - got
                        # emergency call if not raised for this type recently
                        if prod in ("RBC", "Platelets") and day - last_em.get((f["id"], bt), -99) >= 10                                 and stock_count(f["id"], bt, prod) == 0 and rng.random() < (0.35 if bt.endswith("-") else 0.12):
                            last_em[(f["id"], bt)] = day
                            urg = "Critical" if bt.endswith("-") or short >= 2 else random.choice(["High", "Medium", "High"])
                            emergency(day, f["id"], bt, prod if prod != "Whole Blood" else "Whole Blood", urg)
                        break

def replenish(day):
    """Hospitals below their safety threshold pull units from the regional blood bank (or a neighbour);
    near-expiry units are offered to hospitals with a deficit (platform feature, used more over time)."""
    use = 0.25 + 0.70 * (day / NDAYS)        # adoption of the transfer feature grows with time
    for f in HOSP:
        if f["ob"] > day: continue
        for prod in ("RBC", "Platelets", "Plasma"):
            for bt in BT:
                if prod == "Platelets" and (f["beds"] < 450 or bt not in ("A+", "O+", "B+")): continue   # ordered on demand
                thr = THR[(f["id"], bt, prod)]
                have = stock_count(f["id"], bt, prod)
                if have >= thr: continue
                need = thr * (1 if prod == "Platelets" else 2) - have
                srcs = [bank_for(f)] + [x["id"] for x in STOCK if x["id"] != f["id"] and x["gov"] == f["gov"] and x["ob"] <= day]
                for s in srcs:
                    if need <= 0: break
                    key = (s, bt, prod)
                    spare = stock_count(*key) - (THR[key] if s != bank_for(f) else int(THR[key] * 0.5))
                    k = min(need, spare)
                    for _ in range(max(0, k)):
                        exp, uid = inv[key].pop(0)
                        res, arr = transfer(uid, s, f["id"], day, "replenish")
                        if res == "ok": arrive(uid, f["id"], arr, day)
                        elif res == "cancel": add_stock(uid, s)
                        need -= 1
    # near-expiry redistribution
    for f in STOCK:
        if f["ob"] > day: continue
        for prod, window in (("RBC", 7),):
            for bt in BT:
                key = (f["id"], bt, prod)
                lst = inv[key]
                while lst and lst[0][0] - day <= window and len(lst) > THR[key] and rng.random() < use:
                    targets = [h for h in HOSP if h["ob"] <= day and h["id"] != f["id"]
                               and stock_count(h["id"], bt, prod) < THR[(h["id"], bt, prod)]]
                    if not targets: break
                    t = min(targets, key=lambda h: (h["gov"] != f["gov"], stock_count(h["id"], bt, prod)))
                    exp, uid = lst.pop(0)
                    res, arr = transfer(uid, f["id"], t["id"], day, "near_expiry")
                    if res == "ok": arrive(uid, t["id"], arr, day)
                    elif res == "cancel": add_stock(uid, f["id"]); break

def expire(day):
    for key, lst in inv.items():
        while lst and lst[0][0] <= day:
            exp, uid = lst.pop(0)
            u = units[uid - 1]; u["status"] = "Expired"; u["reason"] = "Expired before use"
            if rng.random() < 0.3:
                log(at(day, 7, 30), "unit.expired", "BLOOD_UNIT", uid, fac=key[0])

# shift capacity is written once per facility working day
def shifts(day, open_f):
    for f in open_f:
        nurses = len(STAFF_BY[f["id"]]["Nurse"])
        beds = min(f["beds"], {"Hospital": 8, "Blood Bank": 14, "Collection Center": 8, "Mobile Unit": 5}[f["type"]])
        shift_rows.append([len(shift_rows) + 1, f["id"], ds(D(day)), "08:00:00", "14:00:00", beds, max(2, nurses - int(rng.integers(0, 2)))])
        if f["type"] == "Blood Bank" and D(day).weekday() != 4:
            shift_rows.append([len(shift_rows) + 1, f["id"], ds(D(day)), "14:00:00", "20:00:00", max(4, beds // 2), max(2, nurses // 2)])

def campaign_boost(day):
    """Institution blood drives: members donate together on the same day."""
    out = []
    dd = D(day)
    p = 0.035 if dd.month in (3, 4, 10, 11, 12) else 0.015
    if dd.month == 6 and 10 <= dd.day <= 16: p = 0.25
    if in_ramadan(dd) or dd.weekday() == 4: p *= 0.2
    for x in INST:
        if x["ob"] <= day and rng.random() < p:
            out.append(x)
    return out

print("simulating", NDAYS, "days ...")
for day in range(NDAYS):
    dd = D(day)
    # registrations
    nreg = rng.poisson(DAILY_REG * adoption(day) * (0.6 if in_ramadan(dd) else 1.0) * (2.5 if 0 <= (dd - QUAKE).days <= 7 else 1.0)
                       * (1.6 if dd.month == 6 and 10 <= dd.day <= 16 else 1.0))
    for _ in range(nreg): new_donor(day)
    # churn
    if day % 7 == 0:
        for d in donors:
            if d["active"] and d["churn"] < day and rng.random() < 0.5: d["active"] = False
    # ambassadors: recovered patients invited by SMS 30 days after transfusion
    while patients and patients[0]["day"] + 30 <= day:
        p = patients.pop(0)
        idt = at(day, 10) + timedelta(minutes=int(rng.integers(0, 300)))
        notify(idt, "Ambassador Invitation", "Join Qatra Dam as an ambassador",
               "We hope you have recovered. Your recovery was possible thanks to donors - join them: qatradam.sy/join",
               ph=p["phone"], channel="SMS")
        if rng.random() < 0.085:
            jd = min(NDAYS - 1, day + int(rng.integers(3, 60)))
            if p["phone"] in {x["phone"] for x in donors[-500:]}: continue
            nd = new_donor(jd, gov=p["gov"], ambassador=True, ph=p["phone"], gender=p["gender"], bt=p["bt"])
            nd["nid"] = p["nid"]; nd["rate"] = 1.3; nd["next_ok"] = jd + 180   # waits after own transfusion
    open_f = facilities_open(day)
    if day < NDAYS: shifts(day, open_f)
    arrivals_today = arrivals.pop(day, [])
    for uid, fac in arrivals_today:
        u = units[uid - 1]
        if u["status"] == "Available" and u["exp"] > day: add_stock(uid, fac)
        elif u["status"] == "Available": u["status"] = "Expired"; u["reason"] = "Expired before use"; u["cur"] = fac
    expire(day)
    # scheduled donations
    target = DAILY_SUPPLY * adoption(day) * supply_factor(dd)
    target *= float(np.exp(rng.normal(0, 0.12)))
    n_appt = rng.poisson(target / 0.80)            # ~80% of bookings end in a usable donation
    if open_f and n_appt:
        elig = [d for d in donors if d["active"] and not d["perm"] and d["next_ok"] <= day and d["reg"] <= day]
        if elig:
            w = [d["rate"] * (3.0 if d["ndon"] == 0 and day - d["reg"] < 60 else 1.0) for d in elig]
            chosen = weighted_pick(elig, n_appt, w)
            camp = campaign_boost(day)
            for ci in chosen:
                d = elig[ci]
                # donors go to a facility in their governorate (fallback: nearest big bank)
                cands = [f for f in open_f if f["gov"] == d["gov"]] or [f for f in open_f if f["type"] == "Blood Bank"] or open_f
                fw = np.array([{"Blood Bank": 3.0, "Hospital": 1.6, "Collection Center": 1.8, "Mobile Unit": 1.0}[f["type"]]
                               * (4 if f["type"] == "Mobile Unit" and any(x["gov"] == f["gov"] for x in camp) else 1) for f in cands])
                f = cands[rng.choice(len(cands), p=fw / fw.sum())]
                r = rng.random()
                dtype = "Whole Blood" if r < 0.86 or f["type"] in ("Mobile Unit", "Collection Center") else \
                    ("Plasma" if r < 0.92 else ("Platelets" if r < 0.97 else "Double Red Cells"))
                if dtype == "Double Red Cells" and d["gender"] != "Male": dtype = "Whole Blood"
                book(d, f, day, dtype)
                d["next_ok"] = max(d["next_ok"], day + 1)
    # emergency donations booked from accepted responses
    for d, f, eid in pending_em_appts.pop(day, []):
        if d["perm"] or d["next_ok"] > day: continue
        if f["id"] in FROZEN_FROM and day >= FROZEN_FROM[f["id"]]: continue
        book(d, f, day, "Whole Blood", emergency_id=eid)
    # mass casualty / national calls
    if day == DI(QUAKE):
        for g in ("Aleppo", "Latakia", "Hama", "Homs"):
            for bt in ("O+", "O-", "A+", "B+"):
                emergency(day, None, bt, "RBC", "Critical", scope="National" if g == "Aleppo" and bt == "O-" else "Regional",
                          target=120 if g == "Aleppo" else 60, gov=g)
    if 0 < (dd - QUAKE).days <= 4:
        for g in ("Aleppo", "Latakia"):
            emergency(day, None, random.choice(["O+", "A+", "B+", "O-"]), "RBC", "High", scope="Regional", target=40, gov=g)
    if (near(dd, EID_FITR, -1, -1) or near(dd, EID_ADHA, -1, -1)):
        emergency(day, None, "O+", "RBC", "Medium", scope="Regional", target=30, gov="Damascus", creator=random.choice(MINISTRY))
    process_tests(day)
    allocate(day)
    if day % 1 == 0: replenish(day)
    # eligibility reminders (donor becomes eligible again)
    if day % 1 == 0:
        for d in donors:
            if d["last"] is not None and d["next_ok"] == day and d["active"] and not d["perm"]:
                notify(at(day, 9) + timedelta(minutes=int(rng.integers(0, 120))), "Eligibility", "You can donate again",
                       "Your recovery period has ended. Book your next donation and help save a life.", donor=d["id"], read_p=0.55)
    if day % 365 == 0: print("  year", dd.year, "donors", len(donors), "appointments", len(appt_rows), "units", len(units))

# a few appointments already booked for the first week of 2026 (status Scheduled)
for d in [d for d in donors if d["active"] and not d["perm"] and d["next_ok"] <= NDAYS + 3][:180]:
    f = random.choice([f for f in COLLECT if f["type"] != "Mobile Unit" and f["gov"] == d["gov"]] or [FBY[1]])
    book(d, f, NDAYS + int(rng.integers(0, 7)), "Whole Blood")

# ------------------------------------------------------------------ finalize units still in testing at the end
for day_k, lst in testing.items():
    for uid in lst:
        u = units[uid - 1]
        if u["status"] == "Collected" and u["coll"].date() >= END - timedelta(days=0): u["status"] = "Collected"
        elif u["status"] == "Collected": u["status"] = "Under Testing"
for (f, bt, prod), lst in inv.items():
    for exp, uid in lst:
        if units[uid - 1]["status"] == "Available" and exp <= NDAYS - 1:
            units[uid - 1]["status"] = "Expired"
for lst in arrivals.values():
    for uid, fac in lst: units[uid - 1]["status"] = "In Transit"

for u in units:
    tested = u["test_dt"] is not None
    r = u["res"]
    unit_rows.append([u["id"], u["barcode"], u["appt"], u["cfac"], u["bt"], u["prod"], ts(u["coll"]), ts(u["exp_dt"]),
                      u["status"], u["bt"] if tested else "",
                      r["HIV"] if tested else "", r["HBV"] if tested else "", r["HCV"] if tested else "", r["Syphilis"] if tested else "",
                      u.get("result", "Pending") if tested else "Pending", ts(u["test_dt"]), u["tester"] or "", u["reason"],
                      u["cur"], ts(u["coll"] + timedelta(minutes=20))])

# ------------------------------------------------------------------ write
def level(p): return "Platinum" if p >= 3000 else "Gold" if p >= 1500 else "Silver" if p >= 500 else "Bronze"
inst_pts = defaultdict(int); inst_don = defaultdict(int)
for r in reward_rows:
    if r[2]: inst_pts[r[2]] += r[3] * r[4]
    if r[2] and r[6] == "Appointment": inst_don[r[2]] += 1
ranked = sorted(INST, key=lambda x: -inst_pts[x["id"]])
rank = {x["id"]: i + 1 for i, x in enumerate(ranked) if inst_pts[x["id"]] > 0}
write("institution", ["Institution_ID", "Name", "Type", "Join_Code", "Member_Size", "Admin_ID", "Total_Points",
                      "Total_Donations", "Rank", "Updated_At"],
      [[x["id"], x["name"], x["type"], x["code"], x["size"], x["admin"], inst_pts[x["id"]], inst_don[x["id"]],
        rank.get(x["id"], ""), ts(at(NDAYS - 1, 23, 50))] for x in INST])

donor_rows = []
for d in donors:
    if d["perm"]: ms, exp = "Permanent Deferral", ""
    elif d["temp_until"] and d["temp_until"] > NDAYS - 1: ms, exp = "Temporary Deferral", ds(D(d["temp_until"]))
    else: ms, exp = "Eligible", ""
    donor_rows.append([d["id"], d["nid"], person(d["gender"]), d["phone"], d["bt"] if d["bt_known"] else "Unknown",
                       d["gender"], ds(d["dob"]), d["city"], ms, exp, d["consent"], 1 if d["amb"] else 0, d["points"],
                       level(d["points"]), d["inst"] or "", ds(D(d["last"])) if d["last"] is not None else "",
                       ds(D(d["next_ok"])) if d["last"] is not None and not d["perm"] else "", ts(d["created"])])
write("donor", ["Donor_ID", "National_ID", "Full_Name", "Phone", "Blood_Type", "Gender", "DOB", "Location_ID",
                "Medical_Status", "Deferral_Expiry_Date", "Consent_Flag", "Is_Ambassador", "Points_Balance", "Level",
                "Institution_ID", "Last_Donation_Date", "Next_Eligibility_Date", "Created_At"], donor_rows)

# staff last login
for r in staff_rows:
    if r[8]: r[11] = ts(at(NDAYS - 1 - int(rng.integers(0, 6)), 8) + timedelta(minutes=int(rng.integers(0, 600))))
    else: r[11] = ts(at(int(NDAYS * 0.6) + int(rng.integers(0, 200)), 9))
write("staff", ["Staff_ID", "Facility_ID", "Full_Name", "Email", "Username", "Password_Hash", "Role_ID", "Is_Default_Password",
                "Is_Active", "Two_Factor_Enabled", "Two_Factor_Secret", "Last_Login", "Shift_Start", "Shift_End", "Created_At"], staff_rows)

write("shift_capacity", ["Capacity_ID", "Facility_ID", "Shift_Date", "Shift_Start", "Shift_End", "Beds_Count", "Nurses_Count"], shift_rows)
write("appointment", ["Appointment_ID", "Donor_ID", "Facility_ID", "Donation_Type", "Scheduled_Time", "Duration", "Bed_Number",
                      "Nurse_ID", "QR_Token", "Status", "Is_Emergency", "Emergency_ID", "Self_Assessment", "Blood_Pressure",
                      "Hemoglobin", "Pulse", "Temperature", "Outcome", "Complication_Notes", "Recorded_By", "Created_At"], appt_rows)
write("blood_unit", ["Blood_Unit_ID", "Barcode", "Appointment_ID", "Collected_At_Facility_ID", "Blood_Type", "Product_Type",
                     "Collection_Date", "Expiration_Date", "Status", "Confirmed_Blood_Type", "HIV_Result", "HBV_Result",
                     "HCV_Result", "Syphilis_Result", "Test_Result", "Test_Date", "Tested_By", "Rejection_Reason",
                     "Current_Facility_ID", "Created_At"], unit_rows)
write("transfer", ["Transfer_ID", "Blood_Unit_ID", "From_Facility_ID", "To_Facility_ID", "Requested_By", "Sent_By", "Received_By",
                   "Status", "Initiated_At", "Confirmed_At", "Cancelled_At", "Damage_Note"], transfer_rows)
write("allocation", ["Allocation_ID", "Blood_Unit_ID", "Patient_National_ID", "Patient_Phone", "Ambassador_Consent",
                     "Allocated_By", "Override_Reason", "Allocated_At", "Transfused_At"], alloc_rows)
write("reward", ["Reward_ID", "Donor_ID", "Institution_ID", "Points", "Multiplier", "Reason", "Source_Type", "Source_ID",
                 "Created_At"], reward_rows)
write("donor_badge", ["Donor_Badge_ID", "Donor_ID", "Badge_ID", "Awarded_At"], dbadge_rows)
write("deferral_record", ["Deferral_ID", "Donor_ID", "Facility_ID", "Created_By", "Type", "Reason", "Start_Date", "End_Date"], defer_rows)

# permission delegations: managers delegating during leave
pd_rows = []
for f in FAC:
    mgr = STAFF_BY[f["id"]]["Blood Bank Manager"][0]
    to = STAFF_BY[f["id"]]["Inventory Supervisor"] or STAFF_BY[f["id"]]["Nurse"]
    for _ in range(int((NDAYS - f["ob"]) / 365 * rng.uniform(1.5, 4))):
        s = int(rng.integers(f["ob"] + 10, NDAYS - 1)); length = int(rng.integers(2, 15))
        perm = random.choice(["approve_transfers", "launch_emergency_call", "manage_shift_capacity", "manage_staff",
                              "override_fefo", "freeze_bed"])
        sdt = at(s, 8); edt = sdt + timedelta(days=length, hours=10)
        pd_rows.append([0, mgr, random.choice(to), perm, ts(sdt), ts(edt), ts(sdt - timedelta(hours=int(rng.integers(1, 48))))])
pd_rows.sort(key=lambda r: r[6])
for i, r in enumerate(pd_rows): r[0] = i + 1
write("permission_delegation", ["Delegation_ID", "From_Staff_ID", "To_Staff_ID", "Permission", "Start_At", "End_At", "Created_At"], pd_rows)

write("emergency_call", ["Emergency_ID", "Scope", "Facility_ID", "Location_ID", "Created_By", "Blood_Type", "Product_Type",
                         "Urgency_Level", "Target_Donors", "Radius_KM", "Accepted_Count", "Current_Batch", "Status",
                         "Created_At", "Closed_At"], em_rows)
write("emergency_response", ["Response_ID", "Emergency_ID", "Donor_ID", "Batch_No", "Response", "Notified_At", "Responded_At"], resp_rows)

# device tokens
tok_rows = []
for d in donors:
    if rng.random() < 0.78:
        plat = rng.choice(["Android", "iOS", "Web"], p=[0.72, 0.09, 0.19])
        topics = [f"blood_{d['bt'].replace('+', 'pos').replace('-', 'neg')}", f"region_{GOV_ID[d['gov']]}"]
        last = d["created"] + timedelta(days=int(rng.integers(0, max(1, NDAYS - d["reg"]))))
        tok_rows.append([0, d["id"], "", base64.urlsafe_b64encode(rng.bytes(22)).decode().rstrip("=") + ":APA91b" +
                         base64.urlsafe_b64encode(rng.bytes(100)).decode().rstrip("="), plat, jdump(topics), ts(last)])
for r in staff_rows:
    if r[8] and rng.random() < 0.85:
        tok_rows.append([0, "", r[0], base64.urlsafe_b64encode(rng.bytes(22)).decode().rstrip("=") + ":APA91b" +
                         base64.urlsafe_b64encode(rng.bytes(100)).decode().rstrip("="), "Web",
                         jdump([f"facility_{r[1]}"] if r[1] else ["ministry"]), r[11]])
for i, r in enumerate(tok_rows): r[0] = i + 1
write("device_token", ["Token_ID", "Donor_ID", "Staff_ID", "Token", "Platform", "Topics", "Last_Seen_At"], tok_rows)

# system notifications to staff: daily low-stock digest for blood bank managers (sampled)
for f in STOCK:
    mgr = STAFF_BY[f["id"]]["Blood Bank Manager"][0]
    for day in range(f["ob"], NDAYS, 7):
        notify(at(day, 7, 30), "System", "Weekly inventory report", "Your weekly stock and expiry report is ready on the dashboard.", staff=mgr, read_p=0.7)

notif_rows.sort(key=lambda r: (r[9] or r[10] or "9999"))
for i, r in enumerate(notif_rows): r[0] = i + 1
write("notification", ["Notification_ID", "Donor_ID", "Staff_ID", "Phone", "Channel", "Type", "Title", "Message", "Status",
                       "Sent_At", "Read_At"], notif_rows)

log_rows.sort(key=lambda r: r[7])
for i, r in enumerate(log_rows): r[0] = i + 1
write("system_log", ["Log_ID", "Staff_ID", "Donor_ID", "Facility_ID", "Action", "Entity_Affected", "Entity_ID", "Timestamp",
                     "Details"], log_rows)
print("done")
