import { useCallback, useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import CreateStaff from "../../components/CreateStaff";
import { useLanguage } from "../../i18n/useLanguage";

/**
 * Staff accounts. The system admin creates managers (for example for a new hospital), Ministry officials and admins.
 * Lost phone recovery: the blood bank manager resets the staff of their own facility,
 * the system admin searches and resets any account. The temporary password is shown once.
 */
export default function StaffAccounts({ admin = false }) {
  const { t } = useLanguage();
  const [staff, setStaff] = useState([]);
  const [search, setSearch] = useState("");
  const [target, setTarget] = useState(null);
  const [reason, setReason] = useState("");
  const [done, setDone] = useState(null);
  const [error, setError] = useState("");
  const [facilities, setFacilities] = useState([]);

  const load = useCallback(
    (q = "") => api.get("/accounts/staff", { params: q ? { q } : {} }).then((res) => setStaff(res.data)),
    [],
  );
  useEffect(() => {
    load();
    if (admin) api.get("/admin/facilities").then((res) => setFacilities(res.data.filter((f) => f.status === "Active")));
  }, [load, admin]);

  async function reset(e) {
    e.preventDefault();
    setError("");
    try {
      setDone((await api.post(`/accounts/staff/${target.id}/reset-2fa`, { reason })).data);
      setTarget(null);
      setReason("");
      load(search);
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  return (
    <>
      {done && (
        <section className="card">
          <p className="success">{t("accounts.resetDone", { user: done.username })}</p>
          <p className="hint">{t("accounts.tempPassword")}</p>
          <code className="secret" dir="ltr">{done.temporary_password}</code>
          <p className="warn-text">{t("accounts.onceWarning")}</p>
          <button className="secondary" onClick={() => setDone(null)}>{t("common.close")}</button>
        </section>
      )}

      {admin && <CreateStaff roles={["manager", "ministry", "admin", "nurse", "lab", "inventory"]} facilities={facilities} onCreated={() => load(search)} />}

      {target && (
        <section className="card">
          <h3>{t("accounts.resetTitle", { name: target.name })}</h3>
          <p className="hint">{t("accounts.resetHint")}</p>
          <form onSubmit={reset}>
            <label>{t("accounts.reason")}<input value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t("accounts.reasonExample")} required maxLength={255} /></label>
            {error && <p className="error">{error}</p>}
            <div className="row">
              <button className="danger">{t("accounts.confirmReset")}</button>
              <button type="button" className="secondary" onClick={() => { setTarget(null); setError(""); }}>{t("common.cancel")}</button>
            </div>
          </form>
        </section>
      )}

      <section className="card">
        <h3>{t("accounts.title")}</h3>
        <p className="hint">{t(admin ? "accounts.adminHint" : "accounts.managerHint")}</p>
        {admin && (
          <form className="row inline" onSubmit={(e) => { e.preventDefault(); load(search); }}>
            <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t("accounts.search")} />
            <button className="secondary">{t("accounts.searchButton")}</button>
          </form>
        )}
        {staff.length === 0 ? <p className="hint">{t("accounts.empty")}</p> : (
          <table className="table">
            <thead>
              <tr>
                <th>{t("accounts.name")}</th>
                <th>{t("accounts.role")}</th>
                {admin && <th>{t("accounts.facility")}</th>}
                <th>{t("accounts.status")}</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {staff.map((s) => (
                <tr key={s.id}>
                  <td>{s.name}<span className="hint range" dir="ltr">{s.username}</span></td>
                  <td>{t(`roleName.${s.role}`)}</td>
                  {admin && <td>{s.facility ?? "-"}</td>}
                  <td>{s.pending_setup ? t("accounts.pendingSetup") : s.two_factor_enabled ? t("accounts.protected") : t("accounts.no2fa")}</td>
                  <td><button className="link" onClick={() => { setDone(null); setTarget(s); }}>{t("accounts.reset")}</button></td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>
    </>
  );
}
