import { useEffect, useState } from "react";
import { Link, useLocation, useNavigate } from "react-router-dom";
import api, { errorMessage } from "../api";
import { useAuth } from "../auth/useAuth";
import AuthLayout from "../components/AuthLayout";
import PasswordInput from "../components/PasswordInput";
import PhoneVerify from "../components/PhoneVerify";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";

const BLOOD_TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];

/**
 * Donor registration (Table 3-1): personal data and a password, then the phone is verified by OTP and the account is
 * created. Afterwards the donor signs in with phone + password.
 */
export default function Register() {
  const { t } = useLanguage();
  const { saveSession } = useAuth();
  const navigate = useNavigate();
  const verifiedToken = useLocation().state?.idToken;   // phone already verified elsewhere
  const [cities, setCities] = useState([]);
  const [form, setForm] = useState({
    full_name: "", national_id: "", gender: "Male", dob: "", blood_type: "Unknown", location_id: "", join_code: "",
    password: "", password_confirmation: "",
  });
  const [step, setStep] = useState("details");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api.get("/locations").then((res) => setCities(res.data));
  }, []);

  async function create(idToken) {
    setBusy(true);
    setError("");
    try {
      const { data } = await api.post("/auth/donor/register", { ...form, join_code: form.join_code || undefined, id_token: idToken });
      saveSession(data);
      navigate("/");
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
      if (err.response?.data?.errors && !err.response.data.errors.id_token) setStep("details");
    } finally {
      setBusy(false);
    }
  }

  function next(e) {
    e.preventDefault();
    if (form.password !== form.password_confirmation) {
      setError(t("register.passwordMismatch"));
      return;
    }
    setError("");
    if (verifiedToken) create(verifiedToken);
    else setStep("phone");
  }

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  return (
    <AuthLayout>
      <div className="card-top">
        <h1>{t("register.title")}</h1>
        <LanguageToggle />
      </div>
      {step === "details" ? (
        <form onSubmit={next}>
          <label>{t("register.fullName")}<input value={form.full_name} onChange={set("full_name")} required maxLength={150} /></label>
          <label>{t("register.nationalId")}<input value={form.national_id} onChange={set("national_id")} required inputMode="numeric" dir="ltr" /></label>
          <div className="form-pair">
          <label>{t("register.gender")}
            <select value={form.gender} onChange={set("gender")}>
              <option value="Male">{t("register.male")}</option>
              <option value="Female">{t("register.female")}</option>
            </select>
          </label>
          <label>{t("register.dob")}<input type="date" value={form.dob} onChange={set("dob")} required /></label>
          </div>
          <div className="form-pair">
          <label>{t("register.bloodType")}
            <select value={form.blood_type} onChange={set("blood_type")} dir="ltr">
              <option value="Unknown">{t("register.unknown")}</option>
              {BLOOD_TYPES.map((b) => <option key={b}>{b}</option>)}
            </select>
          </label>
          <label>{t("register.city")}
            <select value={form.location_id} onChange={set("location_id")} required>
              <option value="" />
              {cities.map((c) => <option key={c.id} value={c.id}>{c.name} – {c.region}</option>)}
            </select>
          </label>
          </div>
          <label>{t("register.joinCode")}<input value={form.join_code} onChange={set("join_code")} dir="ltr" /></label>
          <div className="form-pair">
            <label>{t("login.password")}<PasswordInput value={form.password} onChange={set("password")} required minLength={8} autoComplete="new-password" /></label>
            <label>{t("forgot.confirmPassword")}<PasswordInput value={form.password_confirmation} onChange={set("password_confirmation")} required autoComplete="new-password" /></label>
          </div>
          <p className="hint">{t("register.passwordRule")}</p>
          {error && <p className="error">{error}</p>}
          <button disabled={busy}>{verifiedToken ? t("register.submit") : t("common.continue")}</button>
        </form>
      ) : (
        <PhoneVerify onVerified={create} submitLabel={t("register.submit")} busy={busy} error={error} />
      )}
      <p className="switch-link"><Link to="/login">{t("register.haveAccount")}</Link></p>
    </AuthLayout>
  );
}
