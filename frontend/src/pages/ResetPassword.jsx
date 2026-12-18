import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import api, { errorMessage } from "../api";
import AuthLayout from "../components/AuthLayout";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";
import { NewPasswordFields } from "./ForgotPassword";

/** Opened from the reset link in the staff email: sets the new password; 2FA is still asked at the next login. */
export default function ResetPassword() {
  const { t } = useLanguage();
  const [params] = useSearchParams();
  const email = params.get("email") ?? "";
  const token = params.get("token") ?? "";
  const [form, setForm] = useState({ password: "", password_confirmation: "" });
  const [done, setDone] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      setDone((await api.post("/auth/staff/password/reset", { email, token, ...form })).data.message);
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    } finally {
      setBusy(false);
    }
  }

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  return (
    <AuthLayout>
      <div className="card-top">
        <div>
          <h1>{t("reset.title")}</h1>
          <p className="hint" dir="ltr">{email}</p>
        </div>
        <LanguageToggle />
      </div>
      {done ? (
        <div className="stack">
          <p className="success">{done}</p>
          <Link className="button-link" to="/login">{t("reset.toLogin")}</Link>
        </div>
      ) : (
        <form onSubmit={submit}>
          <NewPasswordFields form={form} set={set} rule="reset.rule" />
          {error && <p className="error">{error}</p>}
          <button disabled={busy || !token}>{t("forgot.save")}</button>
        </form>
      )}
      <p className="switch-link"><Link to="/forgot-password?type=staff">{t("reset.newLink")}</Link></p>
    </AuthLayout>
  );
}
