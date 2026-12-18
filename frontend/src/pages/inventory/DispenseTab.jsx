import { useCallback, useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import QrScanner from "../../components/QrScanner";
import { useLanguage } from "../../i18n/useLanguage";

const TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];
const PRODUCTS = ["RBC", "Plasma", "Platelets"];
const EMPTY = { blood_type: "", product: "RBC", patient_national_id: "", patient_phone: "+963", ambassador_consent: false, barcode: "", override_reason: "" };

/** Dispensing to a patient: FEFO picks the bag; another bag needs a reason. Then transfusion or release. */
export default function DispenseTab() {
  const { t } = useLanguage();
  const [form, setForm] = useState(EMPTY);
  const [fefoLoaded, setFefoLoaded] = useState({ key: null, units: [] });
  const [reservations, setReservations] = useState([]);
  const [scanning, setScanning] = useState(false);
  const [done, setDone] = useState(null);
  const [error, setError] = useState("");

  const loadReservations = useCallback(() => api.get("/inventory/reservations").then((res) => setReservations(res.data)), []);
  useEffect(() => {
    loadReservations();
  }, [loadReservations]);

  // FEFO bags of the chosen type and product, asked again after each reservation
  const fefoKey = form.blood_type ? `${form.blood_type}|${form.product}|${done?.id ?? ""}` : null;
  const fefo = fefoKey && fefoLoaded.key === fefoKey ? fefoLoaded.units : [];
  useEffect(() => {
    if (!fefoKey) return undefined;
    let current = true;
    api.get("/inventory/fefo", { params: { blood_type: form.blood_type, product: form.product } })
      .then((res) => current && setFefoLoaded({ key: fefoKey, units: res.data }));
    return () => { current = false; };
  }, [fefoKey]); // eslint-disable-line react-hooks/exhaustive-deps

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.type === "checkbox" ? e.target.checked : e.target.value });
  const notFefo = form.barcode && fefo[0] && form.barcode !== fefo[0].barcode;

  async function reserve(e) {
    e.preventDefault();
    setError("");
    try {
      const { data } = await api.post("/inventory/reservations", { ...form, barcode: form.barcode || null, override_reason: form.override_reason || null });
      setDone(data);
      setForm(EMPTY);
      loadReservations();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function act(r, action) {
    setError("");
    try {
      if (action === "transfuse") {
        if (!confirm(t("dispense.confirmTransfuse", { bag: r.barcode }))) return;
        await api.post(`/inventory/reservations/${r.id}/transfuse`);
      } else {
        const reason = prompt(t("dispense.releaseReason"));
        if (!reason) return;
        await api.post(`/inventory/reservations/${r.id}/release`, { reason });
      }
      setDone(null);
      loadReservations();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  return (
    <>
      <section className="card">
        <h3>{t("dispense.title")}</h3>
        <form onSubmit={reserve}>
          <div className="grid4">
            <label>{t("inventory.type")}
              <select value={form.blood_type} onChange={set("blood_type")} required dir="ltr">
                <option value="" />
                {TYPES.map((b) => <option key={b}>{b}</option>)}
              </select>
            </label>
            <label>{t("inventory.product")}
              <select value={form.product} onChange={set("product")}>
                {PRODUCTS.map((p) => <option key={p} value={p}>{t(`product.${p}`)}</option>)}
              </select>
            </label>
            <label>{t("dispense.patientId")}<input value={form.patient_national_id} onChange={set("patient_national_id")} required pattern="\d{11}" inputMode="numeric" maxLength={11} dir="ltr" /></label>
            <label>{t("dispense.patientPhone")}<input value={form.patient_phone} onChange={set("patient_phone")} required pattern="\+9639\d{8}" dir="ltr" /></label>
          </div>
          <label className="check"><input type="checkbox" checked={form.ambassador_consent} onChange={set("ambassador_consent")} />{t("dispense.ambassador")}</label>

          {form.blood_type && (
            <div className="fefo">
              {fefo.length === 0 ? <p className="warn-text">{t("dispense.noStock")}</p> : (
                <p className="hint">{t("dispense.fefoHint")} <strong dir="ltr">{fefo[0].barcode}</strong> ({t("inventory.expires")} <span dir="ltr">{fefo[0].expires}</span>)</p>
              )}
              <div className="row">
                <input value={form.barcode} onChange={set("barcode")} placeholder={t("dispense.otherBag")} dir="ltr" />
                <button type="button" className="secondary" onClick={() => setScanning(true)}>{t("lab.scan")}</button>
              </div>
              {notFefo && <label>{t("dispense.overrideReason")}<input value={form.override_reason} onChange={set("override_reason")} required /></label>}
            </div>
          )}
          {error && <p className="error">{error}</p>}
          <button disabled={!form.blood_type || fefo.length === 0}>{t("dispense.reserve")}</button>
        </form>
        {done && <p className="success">{t("dispense.reserved", { bag: done.barcode })}</p>}
      </section>

      {scanning && <QrScanner onResult={(v) => { setScanning(false); setForm((f) => ({ ...f, barcode: v.trim() })); }} onClose={() => setScanning(false)} />}

      <section className="card">
        <h3>{t("dispense.open", { n: reservations.length })}</h3>
        {reservations.length === 0 ? <p className="hint">{t("dispense.none")}</p> : (
          <div className="table-scroll">
            <table className="table">
              <thead><tr><th>{t("lab.barcode")}</th><th>{t("inventory.type")}</th><th>{t("dispense.patient")}</th><th>{t("dispense.reservedAt")}</th><th /></tr></thead>
              <tbody>
                {reservations.map((r) => (
                  <tr key={r.id}>
                    <td dir="ltr">{r.barcode}</td>
                    <td><span dir="ltr">{r.blood_type}</span> {t(`product.${r.product}`)}</td>
                    <td dir="ltr">{r.patient}</td>
                    <td dir="ltr">{r.allocated_at}</td>
                    <td className="row">
                      <button onClick={() => act(r, "transfuse")}>{t("dispense.transfuse")}</button>
                      <button className="link" onClick={() => act(r, "release")}>{t("dispense.release")}</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <p className="hint">{t("dispense.transfuseHint")}</p>
      </section>
    </>
  );
}
