import { useCallback, useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import QrScanner from "../../components/QrScanner";
import { useLanguage } from "../../i18n/useLanguage";

const BLOOD_TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];
const MARKERS = ["hiv", "hbv", "hcv", "syphilis"];
const EMPTY = { blood_type: "", hiv: "Negative", hbv: "Negative", hcv: "Negative", syphilis: "Negative", inconclusive: false };

/** Laboratory: the blind test queue, results signed with the technician's account, disposal (Table 3-4). */
export default function LabHome() {
  const { t } = useLanguage();
  const [queue, setQueue] = useState([]);
  const [unit, setUnit] = useState(null);
  const [code, setCode] = useState("");
  const [scanning, setScanning] = useState(false);
  const [form, setForm] = useState(EMPTY);
  const [result, setResult] = useState(null);
  const [dispose, setDispose] = useState("");
  const [error, setError] = useState("");

  const load = useCallback(() => api.get("/lab/queue").then((res) => setQueue(res.data)), []);
  useEffect(() => {
    load();
  }, [load]);

  async function open(barcode) {
    setScanning(false);
    setError("");
    setResult(null);
    setForm(EMPTY);
    try {
      setUnit((await api.get(`/lab/units/${encodeURIComponent(barcode.trim())}`)).data);
      setCode("");
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  const onScan = useCallback((value) => open(value), []);   // eslint-disable-line react-hooks/exhaustive-deps

  async function submit(e) {
    e.preventDefault();
    setError("");
    try {
      setResult((await api.post(`/lab/units/${unit.barcode}/results`, form)).data);
      setUnit(null);
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function discard(e) {
    e.preventDefault();
    setError("");
    try {
      await api.post(`/lab/units/${unit.barcode}/dispose`, { reason: dispose });
      setResult({ disposed: unit.barcode });
      setUnit(null);
      setDispose("");
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  return (
    <>
      <section className="card">
        <h3>{t("lab.openBag")}</h3>
        <div className="row">
          <button onClick={() => setScanning(true)}>{t("lab.scan")}</button>
          <form className="row inline" onSubmit={(e) => { e.preventDefault(); open(code); }}>
            <input value={code} onChange={(e) => setCode(e.target.value)} placeholder={t("lab.barcode")} dir="ltr" />
            <button className="secondary">{t("lab.open")}</button>
          </form>
        </div>
        <p className="hint">{t("lab.blindHint")}</p>
        {error && <p className="error">{error}</p>}
        {result?.bags && (
          <p className={result.passed ? "success" : "warn-text"}>
            {result.passed ? t("lab.passed", { bags: result.bags.join(", ") }) : t("lab.discarded", { bags: result.bags.join(", ") })}
          </p>
        )}
        {result?.disposed && <p className="warn-text">{t("lab.disposed", { bag: result.disposed })}</p>}
      </section>

      {scanning && <QrScanner onResult={onScan} onClose={() => setScanning(false)} />}

      {unit && (
        <section className="card wide">
          <div className="card-top">
            <h3 dir="ltr">{unit.barcode}</h3>
            <button className="secondary" onClick={() => setUnit(null)}>{t("common.close")}</button>
          </div>
          <ul className="facts grid">
            <li>{t("lab.product")}: {t(`product.${unit.product}`)}</li>
            <li>{t("lab.collected")}: <span dir="ltr">{unit.collected_at}</span></li>
            <li>{t("lab.donationBags")}: <span dir="ltr">{unit.donation_bags.join(", ")}</span></li>
            <li>{t("donor.status")}: {t(`status.${unit.status}`)}</li>
          </ul>

          {unit.status === "Under Testing" && (
            <form onSubmit={submit}>
              <h4>{t("lab.results")}</h4>
              <label>{t("lab.confirmedType")}
                <select value={form.blood_type} onChange={(e) => setForm({ ...form, blood_type: e.target.value })} required dir="ltr">
                  <option value="" />
                  {BLOOD_TYPES.map((b) => <option key={b}>{b}</option>)}
                </select>
              </label>
              <div className="grid4">
                {MARKERS.map((m) => (
                  <fieldset key={m}>
                    <legend>{t(`marker.${m}`)}</legend>
                    {["Negative", "Positive"].map((v) => (
                      <label key={v} className="check">
                        <input type="radio" name={m} checked={form[m] === v} onChange={() => setForm({ ...form, [m]: v })} />
                        {t(`result.${v}`)}
                      </label>
                    ))}
                  </fieldset>
                ))}
              </div>
              <label className="check"><input type="checkbox" checked={form.inconclusive} onChange={(e) => setForm({ ...form, inconclusive: e.target.checked })} />{t("lab.inconclusive")}</label>
              <p className="hint">{t("lab.signHint")}</p>
              <button>{t("lab.saveResults")}</button>
            </form>
          )}

          {["Collected", "Under Testing", "Available"].includes(unit.status) && (
            <form onSubmit={discard} className="row inline">
              <input value={dispose} onChange={(e) => setDispose(e.target.value)} placeholder={t("lab.disposeReason")} required />
              <button className="danger">{t("lab.dispose")}</button>
            </form>
          )}
        </section>
      )}

      <section className="card">
        <h3>{t("lab.queue", { n: queue.length })}</h3>
        {queue.length === 0 ? <p className="hint">{t("lab.empty")}</p> : (
          <table className="table clickable">
            <thead><tr><th>{t("lab.barcode")}</th><th>{t("lab.product")}</th><th>{t("lab.collected")}</th><th>{t("lab.waiting")}</th><th>{t("donor.status")}</th></tr></thead>
            <tbody>
              {queue.map((u) => (
                <tr key={u.barcode} className="link-row" onClick={() => open(u.barcode)}>
                  <td dir="ltr">{u.barcode}</td>
                  <td>{t(`product.${u.product}`)}</td>
                  <td dir="ltr">{u.collected_at}</td>
                  <td>{t("lab.hours", { n: u.waiting_hours })}</td>
                  <td>{t(`status.${u.status}`)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>
    </>
  );
}
