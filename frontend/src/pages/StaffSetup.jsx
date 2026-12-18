import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { QRCodeSVG } from "qrcode.react";
import AuthLayout from "../components/AuthLayout";
import PasswordInput from "../components/PasswordInput";
import api, { errorMessage } from "../api";
import { useAuth } from "../auth/useAuth";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";

/** First staff login: change the temporary password, then link an authenticator app (2FA). */
export default function StaffSetup() {
  const { t } = useLanguage();
  const { user, saveSession } = useAuth();
  const navigate = useNavigate();
  // a password already changed on an earlier attempt goes straight to the 2FA step
  const [step, setStep] = useState(user?.must_change_password === false ? "2fa" : "password");
  const [pw, setPw] = useState({ current_password: "", password: "", password_confirmation: "" });
  const [secret, setSecret] = useState(null);
  const [code, setCode] = useState("");
  const [error, setError] = useState("");

  async function startTwoFactor() {
    const { data } = await api.post("/auth/staff/2fa/setup");
    setSecret(data);
    setStep("2fa");
  }

  // password already changed on an earlier attempt: ask for the 2FA secret once the page opens
  useEffect(() => {
    if (step !== "2fa" || secret) return undefined;
    let current = true;   // only the last request counts: its secret is the one saved on the server
    api.post("/auth/staff/2fa/setup")
      .then(({ data }) => current && setSecret(data))
      .catch((err) => current && setError(errorMessage(err) ?? t("error.connection")));
    return () => { current = false; };
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  async function changePassword(e) {
    e.preventDefault();
    setError("");
    try {
      await api.post("/auth/staff/password", pw);
      await startTwoFactor();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function confirm(e) {
    e.preventDefault();
    setError("");
    try {
      const { data } = await api.post("/auth/staff/2fa/confirm", { code });
      saveSession({ ...data, setup_required: false });
      navigate("/");
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  const set = (k) => (e) => setPw({ ...pw, [k]: e.target.value });
  return (
    <AuthLayout>
      <div className="card-top">
        <h1>{t("setup.title")}</h1>
        <LanguageToggle />
      </div>
      {step === "password" ? (
        <form onSubmit={changePassword}>
          <p className="hint">{t("setup.step1")}</p>
          <label>{t("setup.current")}<PasswordInput value={pw.current_password} onChange={set("current_password")} required autoComplete="current-password" /></label>
          <label>{t("setup.new")}<PasswordInput value={pw.password} onChange={set("password")} required autoComplete="new-password" /></label>
          <label>{t("setup.confirm")}<PasswordInput value={pw.password_confirmation} onChange={set("password_confirmation")} required autoComplete="new-password" /></label>
          {error && <p className="error">{error}</p>}
          <button>{t("common.continue")}</button>
        </form>
      ) : (
        <form onSubmit={confirm}>
          <p className="hint">{t("setup.step2")}</p>
          {secret && <div className="qr-box"><QRCodeSVG value={secret.otpauth_uri} size={180} /></div>}
          <code className="secret" dir="ltr">{secret?.secret}</code>
          <a className="hint" href={secret?.otpauth_uri}>{t("setup.openApp")}</a>
          <label>{t("setup.code")}<input value={code} onChange={(e) => setCode(e.target.value)} inputMode="numeric" maxLength={6} required dir="ltr" /></label>
          {error && <p className="error">{error}</p>}
          <button>{t("setup.enable")}</button>
        </form>
      )}
    </AuthLayout>
  );
}
