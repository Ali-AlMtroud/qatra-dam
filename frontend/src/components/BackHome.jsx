import { Link } from "react-router-dom";
import { useLanguage } from "../i18n/useLanguage";

/** Clear "back to home" button at the top of the donor pages; the arrow follows the reading direction. */
export default function BackHome() {
  const { t } = useLanguage();

  return (
    <Link to="/" className="back-home">
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
        <path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
      </svg>
      {t("common.home")}
    </Link>
  );
}
