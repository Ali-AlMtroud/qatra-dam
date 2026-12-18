import { useState } from "react";
import { Link } from "react-router-dom";
import api, { errorMessage } from "../api";
import AuthLayout from "../components/AuthLayout";
import PasswordInput from "../components/PasswordInput";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";

/**
 * Forgot password, for staff, institution admins and system admins: a one-time reset link is sent to the account's
 * email (see ResetPassword). Donors have no password: they always sign in with a one-time code.
 */
export default function ForgotPassword() {
  const { t } = useLanguage();
  return (
    <AuthLayout>
      <div className="card-top">
        <div>
          <h1>{t("forgot.title")}</h1>
          <p className="hint">{t("forgot.staffIntro")}</p>
        </div>
        <LanguageToggle />
      </div>
      <StaffForgot />
      <p className="switch-link"><Link to="/login">{t("forgot.back")}</Link></p>
    </AuthLayout>
  );
}

function StaffForgot() {
  const { t } = useLanguage();
  const [email, setEmail] = useState("");
  const [sent, setSent] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      setSent((await api.post("/auth/staff/password/forgot", { email })).data.message);
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    } finally {
      setBusy(false);
    }
  }

  if (sent) {
    return (
      <div className="stack">
        <p className="success">{sent}</p>
        <p className="hint">{t("forgot.checkMail")}</p>
      </div>
    );
  }
  return (
    <form onSubmit={submit}>
      <label>{t("login.email")}<input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus dir="ltr" /></label>
      <p className="hint">{t("forgot.lostPhone")}</p>
      {error && <p className="error">{error}</p>}
      <button disabled={busy}>{t("forgot.sendLink")}</button>
    </form>
  );
}

/** New password + confirmation, shared by the donor reset and the staff reset page. */
export function NewPasswordFields({ form, set, rule }) {
  const { t } = useLanguage();
  return (
    <>
      <label>{t("forgot.newPassword")}<PasswordInput value={form.password} onChange={set("password")} required autoComplete="new-password" /></label>
      <label>{t("forgot.confirmPassword")}<PasswordInput value={form.password_confirmation} onChange={set("password_confirmation")} required autoComplete="new-password" /></label>
      <p className="hint">{t(rule)}</p>
    </>
  );
}
