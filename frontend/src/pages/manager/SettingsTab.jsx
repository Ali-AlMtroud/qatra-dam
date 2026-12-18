import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";

const TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];

/** Safety thresholds (minimum stock per type and product) and the shifts of the next two weeks. */
export default function SettingsTab() {
  return (
    <>
      <Thresholds />
      <Shifts />
    </>
  );
}

function Thresholds() {
  const { t } = useLanguage();
  const [rows, setRows] = useState(null);
  const [saved, setSaved] = useState("");
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/manager/thresholds").then((res) => setRows(res.data));
  }, []);

  const value = (type, product) => rows.find((r) => r.blood_type === type && r.product === product).min_units;
  const change = (type, product, v) => setRows(rows.map((r) => (r.blood_type === type && r.product === product ? { ...r, min_units: v } : r)));

  async function save(e) {
    e.preventDefault();
    setSaved("");
    setError("");
    try {
      setRows((await api.put("/manager/thresholds", { thresholds: rows.map((r) => ({ ...r, min_units: Number(r.min_units) })) })).data);
      setSaved(t("manager.thresholdsSaved"));
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  if (!rows) return <Loading />;
  const products = [...new Set(rows.map((r) => r.product))];

  return (
    <section className="card">
      <h3>{t("manager.thresholds")}</h3>
      <p className="hint">{t("manager.thresholdsHint")}</p>
      <form onSubmit={save}>
        <div className="table-scroll">
          <table className="table stock">
            <thead><tr><th>{t("inventory.product")}</th>{TYPES.map((x) => <th key={x} dir="ltr">{x}</th>)}</tr></thead>
            <tbody>
              {products.map((p) => (
                <tr key={p}>
                  <th>{t(`product.${p}`)}</th>
                  {TYPES.map((x) => (
                    <td key={x}>
                      <input className="cell-input" type="number" min="0" max="500" value={value(x, p)} onChange={(e) => change(x, p, e.target.value)} aria-label={`${x} ${p}`} />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {saved && <p className="success">{saved}</p>}
        {error && <p className="error">{error}</p>}
        <button>{t("settings.save")}</button>
      </form>
    </section>
  );
}

function Shifts() {
  const { t } = useLanguage();
  const [shifts, setShifts] = useState(null);
  const [editing, setEditing] = useState(null);
  const [error, setError] = useState("");

  const load = () => api.get("/manager/shifts").then((res) => setShifts(res.data));
  useEffect(() => {
    load();
  }, []);

  async function save(e) {
    e.preventDefault();
    setError("");
    try {
      await api.put(`/manager/shifts/${editing.id}`, { beds: Number(editing.beds), nurses: Number(editing.nurses), start: editing.start, end: editing.end });
      setEditing(null);
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  if (!shifts) return null;
  return (
    <section className="card">
      <h3>{t("manager.shifts")}</h3>
      <p className="hint">{t("manager.shiftsHint")}</p>
      <div className="table-scroll">
        <table className="table">
          <thead><tr><th>{t("donor.date")}</th><th>{t("manager.hours")}</th><th>{t("manager.beds")}</th><th>{t("manager.nurses")}</th><th>{t("manager.booked")}</th><th /></tr></thead>
          <tbody>
            {shifts.map((s) => (editing?.id === s.id ? (
              <tr key={s.id} className="editing">
                <td dir="ltr">{s.date}</td>
                <td colSpan={4}>
                  <form className="row inline" onSubmit={save}>
                    <input type="time" value={editing.start} onChange={(e) => setEditing({ ...editing, start: e.target.value })} required />
                    <input type="time" value={editing.end} onChange={(e) => setEditing({ ...editing, end: e.target.value })} required />
                    <input type="number" min="0" value={editing.beds} onChange={(e) => setEditing({ ...editing, beds: e.target.value })} aria-label={t("manager.beds")} required />
                    <input type="number" min="0" value={editing.nurses} onChange={(e) => setEditing({ ...editing, nurses: e.target.value })} aria-label={t("manager.nurses")} required />
                    <button>{t("settings.save")}</button>
                    <button type="button" className="secondary" onClick={() => setEditing(null)}>{t("common.cancel")}</button>
                  </form>
                </td>
                <td />
              </tr>
            ) : (
              <tr key={s.id}>
                <td dir="ltr">{s.date}</td>
                <td dir="ltr">{s.start}–{s.end}</td>
                <td>{s.beds}</td>
                <td>{s.nurses}</td>
                <td>{s.booked}</td>
                <td><button className="link" onClick={() => setEditing(s)}>{t("manager.edit")}</button></td>
              </tr>
            )))}
          </tbody>
        </table>
      </div>
      {error && <p className="error">{error}</p>}
    </section>
  );
}
