import { useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import api, { errorMessage } from "../api";
import { useAuth } from "../auth/useAuth";
import AuthLayout from "../components/AuthLayout";
import PasswordInput from "../components/PasswordInput";
import PhoneVerify from "../components/PhoneVerify";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";

/**
 * Forgot password. Donor: the phone is verified by a one-time code, then the new password is set here.
 * Staff / institution / admin: a one-time reset link is sent to the account's email (see ResetPassword).
 */
export default function ForgotPassword() {
  const { t } = useLanguage();
  const [params, setParams] = useSearchParams();
  const type = params.get("type") === "staff" ? "staff" : "donor";
  return (
    <AuthLayout>
      <div className="card-top">
        <div>
          <h1>{t("forgot.title")}</h1>
          <p className="hint">{t(type === "staff" ? "forgot.staffIntro" : "forgot.donorIntro")}</p>
        </div>
        <LanguageToggle />
      </div>
      <div className="tabs">
        <button className={type === "donor" ? "active" : ""} onClick={() => setParams({ type: "donor" })}>{t("login.donor")}</button>
        <button className={type === "staff" ? "active" : ""} onClick={() => setParams({ type: "staff" })}>{t("login.staff")}</button>
      </div>
      {type === "staff" ? <StaffForgot /> : <DonorForgot />}
      <p className="switch-link"><Link to="/login">{t("forgot.back")}</Link></p>
    </AuthLayout>
  );
}

function DonorForgot() {
  const { t } = useLanguage();
  const { saveSession } = useAuth();
  const navigate = useNavigate();
  const [idToken, setIdToken] = useState(null);
  const [form, setForm] = useState({ password: "", password_confirmation: "" });
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      const { data } = await api.post("/auth/donor/password/reset", { id_token: idToken, ...form });
      saveSession(data);
      navigate("/");
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    } finally {
      setBusy(false);
    }
  }

  if (!idToken) return <PhoneVerify onVerified={setIdToken} submitLabel={t("forgot.verifyPhone")} />;

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  return (
    <form onSubmit={submit}>
      <p className="success">{t("forgot.phoneVerified")}</p>
      <NewPasswordFields form={form} set={set} rule="register.passwordRule" />
      {error && <p className="error">{error}</p>}
      <button disabled={busy}>{t("forgot.save")}</button>
    </form>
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
