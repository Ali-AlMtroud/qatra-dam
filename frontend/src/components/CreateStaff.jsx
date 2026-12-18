import { useState } from "react";
import api, { errorMessage } from "../api";
import { useLanguage } from "../i18n/useLanguage";

const EMPTY = { full_name: "", email: "", username: "", role: "", facility_id: "" };
const FACILITY_ROLES = ["manager", "nurse", "lab", "inventory"];

/**
 * New staff account with a temporary password shown once. The manager creates the staff of their own facility
 * (no facility field); the system admin chooses the facility for the facility roles.
 */
export default function CreateStaff({ roles, facilities = null, onCreated }) {
  const { t } = useLanguage();
  const [form, setForm] = useState(null);
  const [created, setCreated] = useState(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  const needsFacility = facilities && FACILITY_ROLES.includes(form?.role);

  async function save(e) {
    e.preventDefault();
    setError("");
    setBusy(true);
    try {
      const body = { full_name: form.full_name, email: form.email, username: form.username, role: form.role };
      if (needsFacility) body.facility_id = Number(form.facility_id);
      const { data } = await api.post("/accounts/staff", body);
      setCreated(data);
      setForm(null);
      onCreated?.();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    } finally {
      setBusy(false);
    }
  }

  if (created) {
    return (
      <section className="card">
        <p className="success">{t("accounts.created", { name: created.name, role: t(`roleName.${created.role}`) })}</p>
        <ul className="facts">
          <li>{t("accounts.username")}: <span dir="ltr">{created.username}</span></li>
          {created.facility && <li>{created.facility}</li>}
        </ul>
        <p className="hint">{t("accounts.tempPassword")}</p>
        <code className="secret" dir="ltr">{created.temporary_password}</code>
        <p className="warn-text">{t("accounts.onceWarning")}</p>
        <button className="secondary" onClick={() => setCreated(null)}>{t("common.close")}</button>
      </section>
    );
  }

  if (!form) {
    return <button className="add-staff" onClick={() => setForm({ ...EMPTY, role: roles[0] })}>{t("accounts.create")}</button>;
  }

  return (
    <section className="card">
      <h3>{t("accounts.create")}</h3>
      <form onSubmit={save}>
        <div className="grid4">
          <label>{t("accounts.name")}<input value={form.full_name} onChange={set("full_name")} required maxLength={150} /></label>
          <label>{t("accounts.email")}<input type="email" value={form.email} onChange={set("email")} required dir="ltr" /></label>
          <label>{t("accounts.username")}<input value={form.username} onChange={set("username")} required minLength={4} maxLength={50} pattern="[A-Za-z0-9._\-]+" dir="ltr" /></label>
          <label>{t("accounts.role")}
            <select value={form.role} onChange={set("role")}>
              {roles.map((r) => <option key={r} value={r}>{t(`roleName.${r}`)}</option>)}
            </select>
          </label>
          {needsFacility && (
            <label>{t("accounts.facility")}
              <select value={form.facility_id} onChange={set("facility_id")} required>
                <option value="" />
                {facilities.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
              </select>
            </label>
          )}
        </div>
        <p className="hint">{t("accounts.createHint")}</p>
        {error && <p className="error">{error}</p>}
        <div className="row">
          <button disabled={busy}>{t("accounts.createButton")}</button>
          <button type="button" className="secondary" onClick={() => { setForm(null); setError(""); }}>{t("common.cancel")}</button>
        </div>
      </form>
    </section>
  );
}
