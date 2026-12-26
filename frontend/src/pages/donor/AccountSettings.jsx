import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";
import { formatNumber } from "../../format";

/** Account settings: the institution (university, company...) whose leaderboard gets the donor's future points. */
export default function AccountSettings() {
  const { t } = useLanguage();
  const [institution, setInstitution] = useState(undefined);   // undefined = loading, null = none
  const [code, setCode] = useState("");
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/donor/institution").then((res) => setInstitution(res.data.institution)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  async function save(joinCode) {
    setError("");
    setMessage("");
    try {
      const { data } = await api.put("/donor/institution", { join_code: joinCode });
      setInstitution(data.institution);
      setCode("");
      setMessage(data.institution ? t("settings.joined", { name: data.institution.name }) : t("settings.left"));
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  function leave() {
    if (confirm(t("settings.leaveConfirm", { name: institution.name }))) save(null);
  }

  return (
    <>
      <section className="card">
        <h3>{t("settings.institution")}</h3>
        {institution === undefined && <Loading />}
        {institution === null && <p className="hint">{t("settings.none")}</p>}
        {institution && (
          <div className="institution-card">
            <strong>{institution.name}</strong>
            <span className="badge blue">{t(`institutionType.${institution.type}`)}</span>
            <ul className="facts">
              <li>{t("settings.myPoints", { n: institution.my_points })}</li>
              <li>{t("settings.total", { n: formatNumber(institution.total_points) })}</li>
              {institution.rank && <li>{t("settings.rank", { n: institution.rank })}</li>}
            </ul>
          </div>
        )}

        <form className="row inline" onSubmit={(e) => { e.preventDefault(); save(code); }}>
          <input value={code} onChange={(e) => setCode(e.target.value)} placeholder={t("settings.codePlaceholder")} required maxLength={20} dir="ltr" />
          <button>{institution ? t("settings.switch") : t("settings.join")}</button>
          {institution && <button type="button" className="secondary danger" onClick={leave}>{t("settings.leave")}</button>}
        </form>
        {message && <p className="success">{message}</p>}
        {error && <p className="error">{error}</p>}
        <p className="hint">{t("settings.keepPoints")}</p>
      </section>

      <NotificationPreferences />
    </>
  );
}

/** Emergency calls on or off, and quiet hours in which no call is sent (privacy and sleep). */
function NotificationPreferences() {
  const { t } = useLanguage();
  const [pref, setPref] = useState(null);
  const [quiet, setQuiet] = useState(false);
  const [saved, setSaved] = useState("");
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/donor/notification-preferences").then((res) => {
      setPref(res.data);
      setQuiet(Boolean(res.data.quiet_start));
    });
  }, []);

  async function save(e) {
    e.preventDefault();
    setSaved("");
    setError("");
    try {
      const body = { emergency_enabled: pref.emergency_enabled, quiet_start: quiet ? pref.quiet_start || "23:00" : null, quiet_end: quiet ? pref.quiet_end || "07:00" : null };
      setPref((await api.put("/donor/notification-preferences", body)).data);
      setSaved(t("settings.prefsSaved"));
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  if (!pref) return null;
  return (
    <section className="card">
      <h3>{t("settings.notifications")}</h3>
      <form onSubmit={save}>
        <label className="check switch">
          <input type="checkbox" checked={pref.emergency_enabled} onChange={(e) => setPref({ ...pref, emergency_enabled: e.target.checked })} />
          {t("settings.emergencyCalls")}
        </label>
        <label className="check switch">
          <input type="checkbox" checked={quiet} disabled={!pref.emergency_enabled} onChange={(e) => setQuiet(e.target.checked)} />
          {t("settings.quietHours")}
        </label>
        {quiet && pref.emergency_enabled && (
          <div className="grid4">
            <label>{t("settings.quietFrom")}<input type="time" value={pref.quiet_start ?? "23:00"} onChange={(e) => setPref({ ...pref, quiet_start: e.target.value })} required /></label>
            <label>{t("settings.quietTo")}<input type="time" value={pref.quiet_end ?? "07:00"} onChange={(e) => setPref({ ...pref, quiet_end: e.target.value })} required /></label>
          </div>
        )}
        <p className="hint">{t("settings.notificationsHint")}</p>
        {saved && <p className="success">{saved}</p>}
        {error && <p className="error">{error}</p>}
        <button>{t("settings.save")}</button>
      </form>
    </section>
  );
}
