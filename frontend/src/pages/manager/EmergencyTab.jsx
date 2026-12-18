import { useCallback, useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import { useLanguage } from "../../i18n/useLanguage";

const TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];
const EMPTY = { scope: "Hospital", blood_type: "", product: "RBC", urgency: "High", target: 5 };
const EMPTY_NATIONAL = { ...EMPTY, scope: "National", facility_id: "", target: 20 };
const OPEN = ["Open", "In Progress"];

/**
 * Launch Emergency Call: the form, then a live counter of responders and batches (refreshed every 10 seconds).
 * The manager calls for their own facility; the Ministry (national) chooses the facility in need and a wider reach.
 */
export default function EmergencyTab({ national = false }) {
  const { t } = useLanguage();
  const base = national ? "/emergency/national/calls" : "/emergency/calls";
  const empty = national ? EMPTY_NATIONAL : EMPTY;
  const [form, setForm] = useState(empty);
  const [facilities, setFacilities] = useState([]);
  const [calls, setCalls] = useState([]);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => api.get(base).then((res) => setCalls(res.data)).catch(() => {}), [base]);
  useEffect(() => {
    if (national) api.get("/ministry/facilities").then((res) => setFacilities(res.data.filter((f) => f.status === "Active")));
  }, [national]);
  useEffect(() => {
    load();
    const timer = setInterval(load, 10000);
    return () => clearInterval(timer);
  }, [load]);

  async function launch(e) {
    e.preventDefault();
    if (!confirm(t("emergency.launchConfirm", { type: form.blood_type, n: form.target }))) return;
    setBusy(true);
    setError("");
    try {
      await api.post(base, { ...form, target: Number(form.target), ...(national ? { facility_id: Number(form.facility_id) } : {}) });
      setForm(empty);
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    } finally {
      setBusy(false);
    }
  }

  async function close(call) {
    if (!confirm(t("emergency.closeConfirm"))) return;
    await api.post(`${base}/${call.id}/close`);
    load();
  }

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  const open = calls.filter((c) => OPEN.includes(c.status));
  const past = calls.filter((c) => !OPEN.includes(c.status));

  return (
    <>
      <section className="card">
        <h3>{t("emergency.launch")}</h3>
        <form onSubmit={launch}>
          <div className="grid4">
            {national && (
              <label>{t("emergency.facility")}
                <select value={form.facility_id} onChange={set("facility_id")} required>
                  <option value="" />
                  {facilities.map((f) => <option key={f.id} value={f.id}>{f.name} – {f.city}</option>)}
                </select>
              </label>
            )}
            <label>{t("inventory.type")}
              <select value={form.blood_type} onChange={set("blood_type")} required dir="ltr">
                <option value="" />
                {TYPES.map((b) => <option key={b}>{b}</option>)}
              </select>
            </label>
            <label>{t("inventory.product")}
              <select value={form.product} onChange={set("product")}>
                {["RBC", "Platelets", "Plasma"].map((p) => <option key={p} value={p}>{t(`product.${p}`)}</option>)}
              </select>
            </label>
            <label>{t("emergency.scope")}
              <select value={form.scope} onChange={set("scope")}>
                {(national ? ["Regional", "National"] : ["Hospital", "Regional", "National"]).map((s) => <option key={s} value={s}>{t(`emergency.scope.${s}`)}</option>)}
              </select>
            </label>
            <label>{t("emergency.urgency")}
              <select value={form.urgency} onChange={set("urgency")}>
                {["Low", "Medium", "High", "Critical"].map((u) => <option key={u} value={u}>{t(`emergency.urgency.${u}`)}</option>)}
              </select>
            </label>
            <label>{t("emergency.target")}<input type="number" min="1" max={national ? 500 : 100} value={form.target} onChange={set("target")} required /></label>
          </div>
          <p className="hint">{t(national ? "emergency.nationalHint" : "emergency.launchHint")}</p>
          {error && <p className="error">{error}</p>}
          <button className="danger" disabled={busy}>{busy ? t("emergency.sending") : t("emergency.send")}</button>
        </form>
      </section>

      {open.map((c) => <LiveCall key={c.id} call={c} onClose={() => close(c)} />)}

      {past.length > 0 && (
        <section className="card">
          <h3>{t("emergency.history")}</h3>
          <div className="table-scroll">
            <table className="table">
              <thead><tr><th>{t("donor.date")}</th><th>{t("inventory.type")}</th><th>{t("emergency.scope")}</th><th>{t("emergency.acceptedLabel")}</th><th>{t("emergency.notified")}</th><th>{t("donor.status")}</th></tr></thead>
              <tbody>
                {past.map((c) => (
                  <tr key={c.id}>
                    <td dir="ltr">{c.created_at}</td>
                    <td><span dir="ltr">{c.blood_type}</span> {t(`product.${c.product}`)}{c.facility && <span className="hint range">{c.facility}</span>}</td>
                    <td>{t(`emergency.scope.${c.scope}`)}</td>
                    <td><strong>{c.accepted}</strong> <span className="hint">/ {c.target}</span></td>
                    <td>{c.notified}</td>
                    <td>{t(`emergency.status.${c.status}`)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}
    </>
  );
}

/** One open call: the responders counter, batch by batch. */
function LiveCall({ call: c, onClose }) {
  const { t } = useLanguage();
  const pct = Math.min(100, Math.round((c.accepted / c.target) * 100));

  return (
    <section className="card live-call">
      <div className="card-top">
        <h3><span className="live-dot" />{t("emergency.live", { type: c.blood_type, product: t(`product.${c.product}`) })}{c.facility ? ` – ${c.facility}` : ""}</h3>
        <button className="secondary danger" onClick={onClose}>{t("emergency.close")}</button>
      </div>
      <div className="counter">
        <strong>{c.accepted}</strong><span>/ {c.target}</span>
        <span className="hint">{t("emergency.acceptedLabel")}</span>
      </div>
      <div className="progress"><span style={{ width: `${pct}%` }} /></div>
      <ul className="facts">
        <li>{t("emergency.notifiedN", { n: c.notified })}</li>
        <li>{t("emergency.pendingN", { n: c.pending })}</li>
        <li>{t("emergency.declinedN", { n: c.declined })}</li>
        <li>{t("emergency.radius", { km: c.radius_km })}</li>
        <li>{t(`emergency.urgency.${c.urgency}`)}</li>
      </ul>
      {c.batches.length > 0 && (
        <table className="table">
          <thead><tr><th>{t("emergency.batch")}</th><th>{t("emergency.sentAt")}</th><th>{t("emergency.notified")}</th><th>{t("emergency.acceptedLabel")}</th></tr></thead>
          <tbody>
            {c.batches.map((b) => (
              <tr key={b.batch}><td>{b.batch}</td><td dir="ltr">{b.sent_at}</td><td>{b.notified}</td><td>{b.accepted}</td></tr>
            ))}
          </tbody>
        </table>
      )}
      <p className="hint">{t("emergency.liveHint")}</p>
    </section>
  );
}
