import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api, { errorMessage } from "../api";
import { useAuth } from "../auth/useAuth";
import BackHome from "../components/BackHome";
import Loading from "../components/Loading";
import Logo from "../components/Logo";
import { firebaseEnabled, onForegroundMessage, requestPushToken } from "../firebase";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";
import AdminHome from "./admin/AdminHome";
import AccountSettings from "./donor/AccountSettings";
import BookAppointment from "./donor/BookAppointment";
import DonorHome from "./donor/DonorHome";
import HealthTracking from "./donor/HealthTracking";
import Rewards from "./donor/Rewards";
import InstitutionHome from "./institution/InstitutionHome";
import InventoryHome from "./inventory/InventoryHome";
import LabHome from "./lab/LabHome";
import ManagerHome from "./manager/ManagerHome";
import MinistryHome from "./ministry/MinistryHome";
import NurseHome from "./nurse/NurseHome";

/** Shell of every signed-in screen: header, the role's own screen, notifications. `page` selects a sub-page. */
export default function Home({ page = "home" }) {
  const { t } = useLanguage();
  const { user, logout } = useAuth();
  const [me, setMe] = useState(null);

  const load = useCallback(
    () => api.get(user.type === "donor" ? "/donor/me" : "/staff/me").then((res) => setMe(res.data)),
    [user.type],
  );
  useEffect(() => {
    load();
  }, [load]);

  return (
    <div className="page">
      <header>
        <Link to="/" className="brand"><Logo size={34} />{t("app.name")}</Link>
        <span>{t(`role.${user.role}`)}</span>
        <span className="user-chip" title={user.name}>
          <span className="avatar" aria-hidden="true">{initials(user.name)}</span>
          <span className="user-name">{user.name}</span>
        </span>
        <LanguageToggle />
        <button onClick={logout}>{t("common.logout")}</button>
      </header>
      <main>
        {page === "home" ? <Hero name={user.name} role={user.role} /> : <div className="page-head"><BackHome /><h2 className="page-title">{t(`donor.${page}`)}</h2></div>}
        {me ? <RoleScreen role={user.role} page={page} me={me} reload={load} /> : <Loading />}
        <NotificationsCard visible={page === "home"} />
      </main>
      <footer className="site-footer">
        <Logo size={20} />
        <span>{t("footer.text", { year: new Date().getFullYear() })}</span>
      </footer>
    </div>
  );
}

/** First letters of the first two words of a name (the header avatar). */
function initials(name = "") {
  return name.trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join("").toUpperCase();
}

/** Welcome banner of the home page: the beating logo and red waves moving along the bottom. */
function Hero({ name, role }) {
  const { t } = useLanguage();
  const wave = "M0 30 Q 150 0 300 30 T 600 30 T 900 30 T 1200 30 V 60 H 0 Z";   // two identical halves, so the loop is seamless

  return (
    <section className="hero">
      <Logo size={88} beat className="hero-logo" />
      <div className="hero-text">
        <h2>{t("home.welcome", { name })}</h2>
        <p>{t(role === "donor" ? "hero.donor" : "hero.staff")}</p>
      </div>
      <svg className="waves" viewBox="0 0 1200 60" preserveAspectRatio="none" aria-hidden="true">
        <path className="wave wave-back" d={wave} />
        <path className="wave wave-front" d={wave} />
      </svg>
    </section>
  );
}

function RoleScreen({ role, page, me, reload }) {
  const { t } = useLanguage();
  if (role === "donor") {
    if (page === "book") return <BookAppointment me={me} />;
    if (page === "health") return <HealthTracking />;
    if (page === "rewards") return <Rewards />;
    if (page === "settings") return <AccountSettings />;
    return <DonorHome me={me} reload={reload} />;
  }
  if (role === "nurse") return <NurseHome />;
  if (role === "lab") return <LabHome />;
  if (role === "inventory") return <InventoryHome />;
  if (role === "manager") return <ManagerHome />;
  if (role === "ministry") return <MinistryHome />;
  if (role === "admin") return <AdminHome />;
  if (role === "institution") return <InstitutionHome />;
  return (
    <ul className="facts">
      <li>{t("home.role", { value: t(`role.${me.role}`) })}</li>
      <li>{t("home.facility", { value: me.facility ?? t("home.allFacilities") })}</li>
    </ul>
  );
}

/**
 * Registers this browser for push notifications (FCM) and lets the user send a test notification. Shown as a slim bar
 * on the home page only; on the other pages it only shows the notifications that arrive while the page is open.
 */
function NotificationsCard({ visible }) {
  const { t } = useLanguage();
  const [status, setStatus] = useState(() => (localStorage.getItem("qd_push_token") ? "on" : "off"));
  const [message, setMessage] = useState("");
  const [toast, setToast] = useState(null);

  // notifications that arrive while the page is open are shown inside the page
  useEffect(() => onForegroundMessage((payload) => setToast(payload.notification)), []);

  async function enable() {
    setMessage("");
    const result = await requestPushToken();
    if (result.unavailable) return setStatus("unavailable");
    if (result.blocked) return setStatus("blocked");
    try {
      await api.post("/devices", { token: result.token, platform: "Web" });
      localStorage.setItem("qd_push_token", result.token);
      setStatus("on");
    } catch (err) {
      setMessage(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function test() {
    setMessage("");
    try {
      await api.post("/notifications/test");
    } catch (err) {
      setMessage(errorMessage(err) ?? t("error.connection"));
    }
  }

  const text = {
    on: t("home.notificationsOn"),
    off: t("home.notificationsOff"),
    blocked: t("home.notificationsBlocked"),
    unavailable: t("home.notificationsUnavailable"),
  }[status];

  const bell = <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22Zm7-6V11a7 7 0 0 0-5-6.71V3.5a2 2 0 0 0-4 0v.79A7 7 0 0 0 5 11v5l-2 2v1h18v-1Z" fill="currentColor" /></svg>;

  return (
    <>
      {visible && (
        <section className={`notify-bar ${status === "on" ? "on" : ""}`}>
          <span className="notify-icon">{bell}</span>
          <div className="notify-text">
            <strong>{t("home.notifications")}</strong>
            <span>{firebaseEnabled ? text : t("home.notificationsUnavailable")}</span>
          </div>
          {firebaseEnabled && status !== "on" && <button onClick={enable}>{t("home.enableNotifications")}</button>}
          {status === "on" && <button className="secondary" onClick={test}>{t("home.testNotification")}</button>}
          {message && <p className="error">{message}</p>}
        </section>
      )}
      {toast && (
        <div className="toast" onClick={() => setToast(null)}>
          <strong>{toast.title}</strong>
          <span>{toast.body}</span>
        </div>
      )}
    </>
  );
}
