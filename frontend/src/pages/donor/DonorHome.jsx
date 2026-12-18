import { QRCodeSVG } from "qrcode.react";
import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api, { errorMessage } from "../../api";
import Icon from "../../components/Icon";
import { useLanguage } from "../../i18n/useLanguage";
import EmergencyAlerts from "./EmergencyAlerts";
import SlotPicker from "./SlotPicker";

/** Donor home: eligibility, points, booking button and the appointments with their QR code. */
export default function DonorHome({ me, reload }) {
  const { t } = useLanguage();
  const [appointments, setAppointments] = useState([]);

  const load = () => api.get("/donor/appointments").then((res) => setAppointments(res.data));
  useEffect(() => {
    load();
  }, []);

  const active = appointments.find((a) => ["Scheduled", "Checked In", "In Progress"].includes(a.status));
  const bloodType = me.blood_type === "Unknown" ? t("home.bloodTypeUnknown") : me.blood_type;

  return (
    <>
      <div className="donor-stats">
        <div className="donor-stat">
          <span className="blood-drop" dir="ltr"><span>{me.blood_type === "Unknown" ? "?" : me.blood_type}</span></span>
          <div><span>{t("donor.stat.bloodType")}</span><strong><bdi dir={me.blood_type === "Unknown" ? undefined : "ltr"}>{bloodType}</bdi></strong></div>
        </div>
        <div className={`donor-stat ${me.eligible ? "ok" : "wait"}`}>
          <span className="stat-icon"><Icon name={me.eligible ? "check" : "clock"} /></span>
          <div><span>{t("donor.stat.status")}</span><strong>{me.eligible ? t("home.canDonate") : t("home.waitDays", { days: me.remaining_days })}</strong></div>
        </div>
        <div className="donor-stat points">
          <span className="stat-icon"><Icon name="star" /></span>
          <div><span>{t("donor.stat.points")}</span><strong>{me.points} <small>{t(`level.${me.level}`)}</small></strong></div>
        </div>
      </div>

      <EmergencyAlerts me={me} onBooked={() => { load(); reload(); }} />

      <nav className="action-grid">
        {me.eligible && !active && <ActionTile to="/book" icon="calendar" name="book" primary />}
        <ActionTile to="/health" icon="pulse" name="health" />
        <ActionTile to="/rewards" icon="award" name="rewards" />
        <ActionTile to="/settings" icon="settings" name="settings" />
      </nav>

      {active && <ActiveAppointment appointment={active} onChange={() => { load(); reload(); }} />}

      {appointments.filter((a) => a !== active).length > 0 && (
        <section className="card">
          <h3>{t("donor.history")}</h3>
          <table className="table">
            <thead><tr><th>{t("donor.date")}</th><th>{t("donor.facility")}</th><th>{t("donor.type")}</th><th>{t("donor.status")}</th></tr></thead>
            <tbody>
              {appointments.filter((a) => a !== active).map((a) => (
                <tr key={a.id}>
                  <td dir="ltr">{a.scheduled_time}</td>
                  <td>{a.facility}</td>
                  <td>{t(`donationType.${a.donation_type}`)}</td>
                  <td>{t(`status.${a.outcome ?? a.status}`)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      )}
    </>
  );
}

/** One big link of the donor home (icon, title, one-line hint). */
function ActionTile({ to, icon, name, primary = false }) {
  const { t } = useLanguage();

  return (
    <Link to={to} className={`action-tile ${primary ? "primary" : ""}`}>
      <span className="action-icon"><Icon name={icon} /></span>
      <strong>{t(`donor.${name}`)}</strong>
      <small>{t(`donor.tile.${name}`)}</small>
    </Link>
  );
}

/** The upcoming appointment: QR to show at the hospital, modify time, cancel. */
function ActiveAppointment({ appointment: a, onChange }) {
  const { t } = useLanguage();
  const [editing, setEditing] = useState(false);
  const [error, setError] = useState("");

  async function cancel() {
    if (!confirm(t("donor.cancelConfirm"))) return;
    try {
      await api.post(`/donor/appointments/${a.id}/cancel`);
      onChange();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function reschedule(date, time) {
    setError("");
    try {
      await api.patch(`/donor/appointments/${a.id}`, { scheduled_time: `${date} ${time}` });
      setEditing(false);
      onChange();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  return (
    <section className="card appointment-card">
      <h3>{t("donor.nextAppointment")}</h3>
      <div className="appointment-body">
        {a.qr_token && (
          <div className="qr">
            <QRCodeSVG value={a.qr_token} size={180} />
            <span className="hint">{t("donor.showQr")}</span>
          </div>
        )}
        <ul className="facts plain">
          <li><strong>{a.facility}</strong></li>
          <li dir="ltr" className="align-start">{a.scheduled_time}</li>
          <li>{t(`donationType.${a.donation_type}`)} – {t("donor.minutes", { n: a.duration })}</li>
          <li>{t(`status.${a.status}`)}</li>
        </ul>
      </div>
      {a.status === "Scheduled" && (a.changeable ? (
        <>
          <div className="row">
            <button className="secondary" onClick={() => setEditing(!editing)}>{t("donor.modify")}</button>
            <button className="secondary danger" onClick={cancel}>{t("donor.cancel")}</button>
          </div>
          <p className="hint">{t("donor.changeRule", { hours: a.change_hours })}</p>
        </>
      ) : (
        <p className="hint">{t("donor.tooLateToChange", { hours: a.change_hours })}</p>
      ))}
      {editing && <SlotPicker facilityId={a.facility_id} donationType={a.donation_type} onPick={reschedule} />}
      {error && <p className="error">{error}</p>}
    </section>
  );
}
