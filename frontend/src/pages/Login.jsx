import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import api, { errorMessage } from "../api";
import { useAuth } from "../auth/useAuth";
import AuthLayout from "../components/AuthLayout";
import PasswordInput from "../components/PasswordInput";
import PhoneInput from "../components/PhoneInput";
import { fullPhone } from "../phone";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";

/**
 * Login (Table 3-2): donors with phone + password; staff, institution admins and system admins with email + password,
 * then the authenticator code. Both tabs link to "Forgot password".
 */
export default function Login() {
  const { t } = useLanguage();
  const [tab, setTab] = useState("donor");
  return (
    <AuthLayout>
      <div className="card-top">
        <div>
          <h1>{t("login.title")}</h1>
          <p className="hint">{t("login.subtitle")}</p>
        </div>
        <LanguageToggle />
      </div>
      <div className="tabs">
        <button className={tab === "donor" ? "active" : ""} onClick={() => setTab("donor")}>{t("login.donor")}</button>
        <button className={tab === "staff" ? "active" : ""} onClick={() => setTab("staff")}>{t("login.staff")}</button>
      </div>
      {tab === "donor" ? <DonorLogin /> : <StaffLogin />}
      <p className="switch-link">{t("login.institution")} <Link to="/register-institution">{t("login.registerInstitution")}</Link></p>
    </AuthLayout>
  );
}

function ForgotLink({ type }) {
  const { t } = useLanguage();
  return <p className="forgot-link"><Link to={`/forgot-password?type=${type}`}>{t("login.forgot")}</Link></p>;
}

function StaffLogin() {
  const { t } = useLanguage();
  const { saveSession } = useAuth();
  const navigate = useNavigate();
  const [form, setForm] = useState({ email: "", password: "", code: "" });
  const [needsCode, setNeedsCode] = useState(false);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      const { data } = await api.post("/auth/staff/login", { ...form, code: form.code || undefined });
      if (data.requires_2fa) {
        setNeedsCode(true);
        return;
      }
      saveSession(data);
      navigate(data.setup_required ? "/setup" : "/");
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    } finally {
      setBusy(false);
    }
  }

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  return (
    <form onSubmit={submit}>
      <label>{t("login.email")}<input type="email" value={form.email} onChange={set("email")} required autoComplete="username" dir="ltr" /></label>
      <label>{t("login.password")}<PasswordInput value={form.password} onChange={set("password")} required autoComplete="current-password" /></label>
      <ForgotLink type="staff" />
      {needsCode && (
        <label>{t("login.code")}<input value={form.code} onChange={set("code")} inputMode="numeric" maxLength={6} required autoFocus dir="ltr" /></label>
      )}
      {error && <p className="error">{error}</p>}
      <button disabled={busy}>{busy ? t("login.signingIn") : t("login.signIn")}</button>
    </form>
  );
}

function DonorLogin() {
  const { t } = useLanguage();
  const { saveSession } = useAuth();
  const navigate = useNavigate();
  const [number, setNumber] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      const { data } = await api.post("/auth/donor/login", { phone: fullPhone(number), password });
      saveSession(data);
      navigate("/");
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <form onSubmit={submit}>
        <label>{t("login.phone")}<PhoneInput value={number} onChange={setNumber} /></label>
        <label>{t("login.password")}<PasswordInput value={password} onChange={(e) => setPassword(e.target.value)} required autoComplete="current-password" /></label>
        <ForgotLink type="donor" />
        {error && <p className="error">{error}</p>}
        <button disabled={busy}>{busy ? t("login.signingIn") : t("login.signIn")}</button>
      </form>
      <p className="switch-link">{t("login.noAccount")} <Link to="/register">{t("login.register")}</Link></p>
    </>
  );
}
