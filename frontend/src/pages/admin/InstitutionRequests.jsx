import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";
import { formatNumber } from "../../format";

/** System admin: institution registrations. Approving creates the institution and its admin account (temporary password shown once). */
export default function InstitutionRequests() {
  const { t } = useLanguage();
  const [rows, setRows] = useState(null);
  const [done, setDone] = useState(null);
  const [rejecting, setRejecting] = useState(null);
  const [note, setNote] = useState("");
  const [error, setError] = useState("");

  const load = () => api.get("/admin/institution-requests").then((res) => setRows(res.data));
  useEffect(() => {
    load();
  }, []);

  async function approve(r) {
    setError("");
    try {
      setDone((await api.post(`/admin/institution-requests/${r.id}/approve`)).data);
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function reject(e) {
    e.preventDefault();
    setError("");
    try {
      await api.post(`/admin/institution-requests/${rejecting.id}/reject`, { note });
      setRejecting(null);
      setNote("");
      load();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  if (!rows) return <Loading />;

  return (
    <>
      {done && (
        <section className="card">
          <p className="success">{t("institutionRequests.approved", { name: done.institution })}</p>
          <ul className="facts">
            <li>{t("accounts.username")}: <span dir="ltr">{done.username}</span></li>
            <li>{t("institutionRequests.joinCode")}: <span dir="ltr">{done.join_code}</span></li>
          </ul>
          <p className="hint">{t("accounts.tempPassword")}</p>
          <code className="secret" dir="ltr">{done.temporary_password}</code>
          <p className="warn-text">{t("accounts.onceWarning")}</p>
          <button className="secondary" onClick={() => setDone(null)}>{t("common.close")}</button>
        </section>
      )}
      {rejecting && (
        <section className="card">
          <h3>{t("institutionRequests.rejectTitle", { name: rejecting.name })}</h3>
          <form onSubmit={reject}>
            <label>{t("accounts.reason")}<input value={note} onChange={(e) => setNote(e.target.value)} required maxLength={255} /></label>
            <div className="row">
              <button className="danger">{t("institutionRequests.reject")}</button>
              <button type="button" className="secondary" onClick={() => setRejecting(null)}>{t("common.cancel")}</button>
            </div>
          </form>
        </section>
      )}
      <section className="card">
        <h3>{t("institutionRequests.title", { n: rows.filter((r) => r.status === "Pending").length })}</h3>
        {error && <p className="error">{error}</p>}
        {rows.length === 0 ? <p className="hint">{t("institutionRequests.empty")}</p> : (
          <div className="table-scroll">
            <table className="table">
              <thead><tr><th>{t("admin.name")}</th><th>{t("admin.city")}</th><th>{t("institutionRegister.size")}</th><th>{t("institutionRegister.contact")}</th><th>{t("donor.status")}</th><th /></tr></thead>
              <tbody>
                {rows.map((r) => (
                  <tr key={r.id} className={r.status === "Pending" ? "" : "muted-row"}>
                    <td>{r.name}<span className="hint range">{t(`institutionType.${r.type}`)} · <span dir="ltr">{r.created_at}</span></span></td>
                    <td>{r.city}</td>
                    <td>{formatNumber(r.member_size)}</td>
                    <td>{r.contact_name}<span className="hint range" dir="ltr">{r.contact_email}</span></td>
                    <td><span className={`badge ${r.status === "Approved" ? "green" : r.status === "Rejected" ? "red" : "amber"}`}>{t(`institutionRequests.status.${r.status}`)}</span>
                      {r.note && <span className="hint range">{r.note}</span>}</td>
                    <td className="row">
                      {r.status === "Pending" && (
                        <>
                          <button onClick={() => approve(r)}>{t("institutionRequests.approve")}</button>
                          <button className="secondary danger" onClick={() => { setRejecting(r); setDone(null); }}>{t("institutionRequests.reject")}</button>
                        </>
                      )}
                    </td>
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
