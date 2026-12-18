import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import CreateStaff from "../../components/CreateStaff";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";

/** The facility's staff: new accounts, deactivate / reactivate an account, reset two-step verification after a lost phone. */
export default function StaffTab() {
  const { t } = useLanguage();
  const [staff, setStaff] = useState(null);
  const [filter, setFilter] = useState("");
  const [temp, setTemp] = useState(null);
  const [error, setError] = useState("");

  const load = () => api.get("/manager/staff").then((res) => setStaff(res.data));
  useEffect(() => {
    load();
  }, []);

  async function toggle(s) {
    if (s.active && !confirm(t("manager.deactivateConfirm", { name: s.name }))) return;
    setError("");
    try {
      await api.post(`/manager/staff/${s.id}/active`, { active: !s.active });
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function reset(s) {
    const reason = prompt(t("manager.resetReason", { name: s.name }));
    if (!reason) return;
    setError("");
    try {
      setTemp((await api.post(`/accounts/staff/${s.id}/reset-2fa`, { reason })).data);
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  if (!staff) return <Loading />;
  const shown = staff.filter((s) => !filter || `${s.name} ${s.username}`.toLowerCase().includes(filter.toLowerCase()));

  return (
    <>
      {temp && (
        <section className="card">
          <p className="success">{t("accounts.resetDone", { user: temp.username })}</p>
          <p className="hint">{t("accounts.tempPassword")}</p>
          <code className="secret" dir="ltr">{temp.temporary_password}</code>
          <p className="warn-text">{t("accounts.onceWarning")}</p>
          <button className="secondary" onClick={() => setTemp(null)}>{t("common.close")}</button>
        </section>
      )}
      <CreateStaff roles={["nurse", "lab", "inventory"]} onCreated={load} />
      <section className="card">
        <h3>{t("manager.staffTitle", { n: staff.length })}</h3>
        <input value={filter} onChange={(e) => setFilter(e.target.value)} placeholder={t("accounts.search")} />
        <div className="table-scroll">
          <table className="table">
            <thead><tr><th>{t("accounts.name")}</th><th>{t("accounts.role")}</th><th>{t("manager.lastLogin")}</th><th>{t("donor.status")}</th><th /></tr></thead>
            <tbody>
              {shown.map((s) => (
                <tr key={s.id} className={s.active ? "" : "muted-row"}>
                  <td>{s.name} <span className="hint range" dir="ltr">{s.username}</span></td>
                  <td>{t(`roleName.${s.role}`)}</td>
                  <td dir="ltr">{s.last_login ?? "—"}</td>
                  <td><span className={`badge ${s.active ? "green" : "red"}`}>{t(s.active ? "manager.active" : "manager.inactive")}</span></td>
                  <td className="row">
                    {["nurse", "lab", "inventory"].includes(s.role) && <button className="link" onClick={() => reset(s)}>{t("accounts.reset")}</button>}
                    <button className={s.active ? "secondary danger" : "secondary"} onClick={() => toggle(s)}>{t(s.active ? "manager.deactivate" : "manager.activate")}</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {error && <p className="error">{error}</p>}
        <p className="hint">{t("manager.staffHint")}</p>
      </section>
    </>
  );
}
