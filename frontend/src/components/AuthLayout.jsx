import { useLanguage } from "../i18n/useLanguage";
import Logo from "./Logo";

const POINTS = ["auth.point.book", "auth.point.track", "auth.point.emergency"];

/**
 * Frame of the sign-in, registration and first-login pages: a brand panel (beating logo, what the platform does,
 * moving waves) beside the form on wide screens, a compact red band above it on phones.
 */
export default function AuthLayout({ children }) {
  const { t } = useLanguage();
  const wave = "M0 30 Q 150 0 300 30 T 600 30 T 900 30 T 1200 30 V 60 H 0 Z";

  return (
    <div className="auth-shell">
      <aside className="auth-aside">
        <div className="auth-aside-brand">
          <Logo size={72} beat className="hero-logo" />
          <div>
            <strong>{t("app.name")}</strong>
            <span>{t("auth.tagline")}</span>
          </div>
        </div>
        <ul className="auth-points">
          {POINTS.map((key) => <li key={key}>{t(key)}</li>)}
        </ul>
        <p className="auth-quote">{t("hero.donor")}</p>
        <svg className="waves" viewBox="0 0 1200 60" preserveAspectRatio="none" aria-hidden="true">
          <path className="wave wave-back" d={wave} />
          <path className="wave wave-front" d={wave} />
        </svg>
      </aside>
      <div className="auth-card">{children}</div>
    </div>
  );
}
