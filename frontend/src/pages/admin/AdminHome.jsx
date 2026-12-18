import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";
import StaffAccounts from "./StaffAccounts";
import InstitutionRequests from "./InstitutionRequests";
import SystemLogs from "./SystemLogs";

/** System admin: facilities (add, freeze), staff accounts (create, recover), institution registrations and the central audit trail. */
export default function AdminHome() {
  const { t } = useLanguage();
  const [tab, setTab] = useState("facilities");

  return (
    <>
      <div className="tabs">
        {["facilities", "accounts", "institutions", "logs"].map((name) => (
          <button key={name} className={tab === name ? "active" : ""} onClick={() => setTab(name)}>{t(`admin.tab.${name}`)}</button>
        ))}
      </div>
      {tab === "facilities" && <Facilities />}
      {tab === "accounts" && <StaffAccounts admin />}
      {tab === "institutions" && <InstitutionRequests />}
      {tab === "logs" && <SystemLogs />}
    </>
  );
}

const EMPTY = { name: "", type: "Hospital", location_id: "", latitude: "", longitude: "", beds: 10 };

function Facilities() {
  const { t } = useLanguage();
  const [rows, setRows] = useState(null);
  const [cities, setCities] = useState([]);
  const [form, setForm] = useState(null);
  const [error, setError] = useState("");

  const load = () => api.get("/admin/facilities").then((res) => setRows(res.data));
  useEffect(() => {
    load();
    api.get("/locations").then((res) => setCities(res.data));
  }, []);

  async function toggle(f) {
    const status = f.status === "Active" ? "Frozen" : "Active";
    if (status === "Frozen" && !confirm(t("admin.freezeConfirm", { name: f.name }))) return;
    await api.post(`/admin/facilities/${f.id}/status`, { status });
    load();
  }

  async function add(e) {
    e.preventDefault();
    setError("");
    try {
      await api.post("/admin/facilities", { ...form, beds: Number(form.beds), latitude: Number(form.latitude), longitude: Number(form.longitude) });
      setForm(null);
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  if (!rows) return <Loading />;

  return (
    <section className="card">
      <div className="card-top">
        <h3>{t("admin.facilities", { n: rows.length })}</h3>
        {!form && <button className="secondary" onClick={() => setForm(EMPTY)}>{t("admin.add")}</button>}
      </div>
      {form && (
        <form onSubmit={add} className="fefo">
          <div className="grid4">
            <label>{t("admin.name")}<input value={form.name} onChange={set("name")} required /></label>
            <label>{t("admin.type")}
              <select value={form.type} onChange={set("type")}>
                {["Hospital", "Blood Bank", "Collection Center", "Mobile Unit"].map((x) => <option key={x} value={x}>{t(`facilityType.${x}`)}</option>)}
              </select>
            </label>
            <label>{t("admin.city")}
              <select value={form.location_id} onChange={set("location_id")} required>
                <option value="" />
                {cities.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
            </label>
            <label>{t("admin.beds")}<input type="number" min="1" value={form.beds} onChange={set("beds")} required /></label>
            <label>{t("admin.lat")}<input type="number" step="0.000001" value={form.latitude} onChange={set("latitude")} required dir="ltr" /></label>
            <label>{t("admin.lng")}<input type="number" step="0.000001" value={form.longitude} onChange={set("longitude")} required dir="ltr" /></label>
          </div>
          {error && <p className="error">{error}</p>}
          <div className="row">
            <button>{t("admin.save")}</button>
            <button type="button" className="secondary" onClick={() => setForm(null)}>{t("common.cancel")}</button>
          </div>
        </form>
      )}
      <div className="table-scroll">
        <table className="table">
          <thead><tr><th>{t("admin.name")}</th><th>{t("admin.type")}</th><th>{t("admin.city")}</th><th>{t("admin.beds")}</th><th>{t("admin.staff")}</th><th>{t("donor.status")}</th><th /></tr></thead>
          <tbody>
            {rows.map((f) => (
              <tr key={f.id} className={f.status === "Frozen" ? "muted-row" : ""}>
                <td>{f.name}</td>
                <td>{t(`facilityType.${f.type}`)}</td>
                <td>{f.city}</td>
                <td>{f.beds}</td>
                <td>{f.staff}</td>
                <td><span className={`badge ${f.status === "Active" ? "green" : "red"}`}>{t(`admin.status.${f.status}`)}</span></td>
                <td><button className={f.status === "Active" ? "secondary danger" : "secondary"} onClick={() => toggle(f)}>{t(f.status === "Active" ? "admin.freeze" : "admin.unfreeze")}</button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="hint">{t("admin.freezeHint")}</p>
    </section>
  );
}
