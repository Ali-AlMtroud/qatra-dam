import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api, { errorMessage } from "../api";
import AuthLayout from "../components/AuthLayout";
import { LanguageToggle } from "../i18n/LanguageContext";
import { useLanguage } from "../i18n/useLanguage";

const TYPES = ["University", "Company", "School", "NGO", "Government"];

/** Register Institution: the request goes to the system admin, who approves it and gives the admin account. */
export default function InstitutionRegister() {
  const { t } = useLanguage();
  const [cities, setCities] = useState([]);
  const [form, setForm] = useState({ name: "", type: "University", member_size: "", location_id: "", contact_name: "", contact_email: "", username: "" });
  const [sent, setSent] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api.get("/locations").then((res) => setCities(res.data));
  }, []);

  async function send(e) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      const { data } = await api.post("/institutions/register", { ...form, member_size: Number(form.member_size), location_id: Number(form.location_id) });
      setSent(data.message);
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
        <h1>{t("institutionRegister.title")}</h1>
        <LanguageToggle />
      </div>
      {sent ? (
        <p className="success">{sent}</p>
      ) : (
        <form onSubmit={send}>
          <p className="hint">{t("institutionRegister.hint")}</p>
          <label>{t("institutionRegister.name")}<input value={form.name} onChange={set("name")} required maxLength={150} /></label>
          <div className="form-pair">
            <label>{t("institutionRegister.type")}
              <select value={form.type} onChange={set("type")}>
                {TYPES.map((x) => <option key={x} value={x}>{t(`institutionType.${x}`)}</option>)}
              </select>
            </label>
            <label>{t("institutionRegister.size")}<input type="number" min="1" value={form.member_size} onChange={set("member_size")} required dir="ltr" /></label>
          </div>
          <label>{t("institutionRegister.city")}
            <select value={form.location_id} onChange={set("location_id")} required>
              <option value="" />
              {cities.map((c) => <option key={c.id} value={c.id}>{c.region ? `${c.name} – ${c.region}` : c.name}</option>)}
            </select>
          </label>
          <label>{t("institutionRegister.contact")}<input value={form.contact_name} onChange={set("contact_name")} required maxLength={150} /></label>
          <div className="form-pair">
            <label>{t("accounts.email")}<input type="email" value={form.contact_email} onChange={set("contact_email")} required dir="ltr" /></label>
            <label>{t("accounts.username")}<input value={form.username} onChange={set("username")} required minLength={4} maxLength={50} pattern="[A-Za-z0-9._\-]+" dir="ltr" /></label>
          </div>
          {error && <p className="error">{error}</p>}
          <button disabled={busy}>{t("institutionRegister.send")}</button>
        </form>
      )}
      <p className="switch-link"><Link to="/login">{t("institutionRegister.back")}</Link></p>
    </AuthLayout>
  );
}
