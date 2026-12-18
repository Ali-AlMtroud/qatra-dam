import { useCallback, useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import QrScanner from "../../components/QrScanner";
import { useLanguage } from "../../i18n/useLanguage";

const TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];
const PRODUCTS = ["RBC", "Plasma", "Platelets"];

/** Shortages -> service 2 plan -> approval -> send / receive by scanning the bag (Custody Transfer). */
export default function TransfersTab() {
  const { t } = useLanguage();
  const [shortages, setShortages] = useState([]);
  const [transfers, setTransfers] = useState([]);
  const [request, setRequest] = useState({ blood_type: "", product: "RBC", quantity: 1, urgency: "Urgent" });
  const [plan, setPlan] = useState(null);
  const [scan, setScan] = useState(null);   // "send" | "receive" | null
  const [code, setCode] = useState("");
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  const load = useCallback(() => {
    api.get("/inventory/shortages").then((res) => setShortages(res.data));
    api.get("/inventory/transfers").then((res) => setTransfers(res.data));
  }, []);
  useEffect(() => {
    load();
  }, [load]);

  const fail = (err) => setError(errorMessage(err) ?? t("error.connection"));

  async function makePlan(e, r = request) {
    e?.preventDefault();
    setError("");
    setMessage("");
    setRequest(r);
    try {
      setPlan((await api.post("/inventory/rescue/plan", r)).data);
    } catch (err) {
      fail(err);
    }
  }

  async function approve() {
    setError("");
    try {
      const { data } = await api.post("/inventory/rescue/approve", { units: plan.plan.flatMap((p) => p.units) });
      setMessage(t("transfer.requested", { n: data.requested }));
      setPlan(null);
      load();
    } catch (err) {
      fail(err);
    }
  }

  async function scanned(action, barcode, note) {
    setScan(null);
    setError("");
    setMessage("");
    try {
      const url = note ? "/inventory/transfers/damaged" : `/inventory/transfers/${action}`;
      await api.post(url, { barcode: barcode.trim(), note });
      setMessage(t(note ? "transfer.damagedDone" : `transfer.${action}Done`, { bag: barcode.trim() }));
      setCode("");
      load();
    } catch (err) {
      fail(err);
    }
  }

  async function cancel(id) {
    try {
      await api.post(`/inventory/transfers/${id}/cancel`);
      load();
    } catch (err) {
      fail(err);
    }
  }

  const fromShortage = (s) => makePlan(null, { blood_type: s.blood_type, product: s.product, quantity: Math.max(1, s.missing), urgency: s.available === 0 ? "Critical" : "Urgent" });

  return (
    <>
      <section className="card">
        <h3>{t("transfer.shortages", { n: shortages.length })}</h3>
        {shortages.length === 0 ? <p className="success">{t("transfer.noShortage")}</p> : (
          <div className="table-scroll">
            <table className="table">
              <thead><tr><th>{t("inventory.type")}</th><th>{t("inventory.product")}</th><th>{t("manager.col.available")}</th><th>{t("manager.col.min")}</th><th>{t("manager.col.incoming")}</th><th /></tr></thead>
              <tbody>
                {shortages.map((s) => (
                  <tr key={`${s.blood_type}${s.product}`}>
                    <td><span className="type-pill" dir="ltr">{s.blood_type}</span></td>
                    <td>{t(`product.${s.product}`)}</td>
                    <td><strong className={s.available === 0 ? "out-of-range" : "warn-num"}>{s.available}</strong></td>
                    <td>{s.min}</td>
                    <td>{s.incoming > 0 ? `+${s.incoming}` : "—"}</td>
                    <td><button className="secondary" onClick={() => fromShortage(s)}>{t("transfer.findSource")}</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      <section className="card">
        <h3>{t("transfer.planTitle")}</h3>
        <form className="grid4" onSubmit={makePlan}>
          <label>{t("inventory.type")}
            <select value={request.blood_type} onChange={(e) => setRequest({ ...request, blood_type: e.target.value })} required dir="ltr">
              <option value="" />
              {TYPES.map((b) => <option key={b}>{b}</option>)}
            </select>
          </label>
          <label>{t("inventory.product")}
            <select value={request.product} onChange={(e) => setRequest({ ...request, product: e.target.value })}>
              {PRODUCTS.map((p) => <option key={p} value={p}>{t(`product.${p}`)}</option>)}
            </select>
          </label>
          <label>{t("transfer.quantity")}<input type="number" min="1" max="50" value={request.quantity} onChange={(e) => setRequest({ ...request, quantity: Number(e.target.value) })} /></label>
          <label>{t("transfer.urgency")}
            <select value={request.urgency} onChange={(e) => setRequest({ ...request, urgency: e.target.value })}>
              {["Routine", "Urgent", "Critical"].map((u) => <option key={u} value={u}>{t(`transfer.urgency.${u}`)}</option>)}
            </select>
          </label>
          <button>{t("transfer.plan")}</button>
        </form>

        {plan && (
          <div className="plan">
            {plan.plan.length === 0 ? <p className="warn-text">{t("transfer.noSource")}</p> : (
              <table className="table">
                <thead><tr><th>{t("transfer.source")}</th><th>{t("inventory.type")}</th><th>{t("transfer.bags")}</th><th>{t("transfer.travel")}</th><th>{t("transfer.score")}</th></tr></thead>
                <tbody>
                  {plan.plan.map((p) => (
                    <tr key={`${p.facility_id}${p.blood_type}`}>
                      <td>{p.name}{p.needs_approval && <span className="warn-text range">{t("transfer.needsApproval")}</span>}</td>
                      <td><span dir="ltr">{p.blood_type}</span>{p.substitute && <span className="hint range">{t("transfer.substitute")}</span>}</td>
                      <td>{p.units.length}</td>
                      <td>{t("transfer.minutes", { n: p.travel_minutes })}</td>
                      <td dir="ltr">{p.score}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
            <p className={plan.missing > 0 ? "warn-text" : "hint"}>
              {t("transfer.covered", { covered: plan.covered, total: plan.covered + plan.missing })}
              {plan.suggest_emergency_call && ` ${t("transfer.suggestEmergency")}`}
            </p>
            {plan.plan.length > 0 && (
              <div className="row">
                <button onClick={approve}>{t("transfer.approve")}</button>
                <button className="secondary" onClick={() => setPlan(null)}>{t("common.cancel")}</button>
              </div>
            )}
            <p className="hint">{t("transfer.holdHint")}</p>
          </div>
        )}
      </section>

      <section className="card">
        <h3>{t("transfer.scanTitle")}</h3>
        <div className="row">
          <button onClick={() => setScan("send")}>{t("transfer.scanSend")}</button>
          <button onClick={() => setScan("receive")}>{t("transfer.scanReceive")}</button>
        </div>
        <form className="row inline" onSubmit={(e) => e.preventDefault()}>
          <input value={code} onChange={(e) => setCode(e.target.value)} placeholder={t("lab.barcode")} dir="ltr" />
          <button type="button" className="secondary" disabled={!code} onClick={() => scanned("send", code)}>{t("transfer.send")}</button>
          <button type="button" className="secondary" disabled={!code} onClick={() => scanned("receive", code)}>{t("transfer.receive")}</button>
          <button type="button" className="secondary danger" disabled={!code}
            onClick={() => { const note = prompt(t("transfer.damageNote")); if (note) scanned("receive", code, note); }}>{t("transfer.damaged")}</button>
        </form>
        {message && <p className="success">{message}</p>}
        {error && <p className="error">{error}</p>}
      </section>

      {scan && <QrScanner onResult={(v) => scanned(scan, v)} onClose={() => setScan(null)} />}

      <section className="card">
        <h3>{t("transfer.list")}</h3>
        {transfers.length === 0 ? <p className="hint">{t("transfer.none")}</p> : (
          <div className="table-scroll">
            <table className="table">
              <thead><tr><th>{t("lab.barcode")}</th><th>{t("inventory.type")}</th><th>{t("transfer.direction")}</th><th>{t("donor.status")}</th><th /></tr></thead>
              <tbody>
                {transfers.map((x) => (
                  <tr key={x.id}>
                    <td dir="ltr">{x.barcode}</td>
                    <td><span dir="ltr">{x.blood_type}</span> {t(`product.${x.product}`)}</td>
                    <td>{x.direction === "incoming" ? t("transfer.from", { name: x.from }) : t("transfer.to", { name: x.to })}</td>
                    <td className={x.late ? "warn-text" : ""}>{t(`transfer.status.${x.status}`)}{x.late && ` – ${t("transfer.late")}`}</td>
                    <td>{x.status === "Requested" && <button className="link" onClick={() => cancel(x.id)}>{t("common.cancel")}</button>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </>
  );
}
