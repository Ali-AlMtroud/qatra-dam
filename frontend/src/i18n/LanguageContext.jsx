import { useEffect, useState } from "react";
import translations from "./translations";
import { LanguageContext, useLanguage } from "./useLanguage";

function initialLanguage() {
  try {
    return localStorage.getItem("qd_lang") ?? "ar";
  } catch {
    return "ar";
  }
}

/** Current language (ar / en): sets <html lang dir> and gives t() to every screen. */
export function LanguageProvider({ children }) {
  const [lang, setLang] = useState(initialLanguage);

  useEffect(() => {
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === "ar" ? "rtl" : "ltr";
    document.title = translations[lang]["app.name"];
    try {
      localStorage.setItem("qd_lang", lang);
    } catch {
      // private mode: the choice just isn't remembered
    }
  }, [lang]);

  /**
   * t("home.welcome", { name: "Sara" }) -> "Welcome, Sara". In Arabic, a value without Arabic letters (a date, a code,
   * a blood type) is wrapped in Unicode isolates so it keeps its own order: "2024-05-01" never turns into "01-05-2024".
   */
  function t(key, params = {}) {
    const text = translations[lang][key] ?? translations.en[key] ?? key;
    return text.replace(/\{(\w+)\}/g, (_, name) => {
      const value = params[name] ?? "";
      const plain = String(value);
      return lang === "ar" && /[0-9A-Za-z]/.test(plain) && !/[؀-ۿ⁦-⁩]/.test(plain) ? `⁦${plain}⁩` : value;
    });
  }

  const toggle = () => setLang(lang === "ar" ? "en" : "ar");
  return <LanguageContext.Provider value={{ lang, t, toggle }}>{children}</LanguageContext.Provider>;
}

/** The button shown on every screen. */
export function LanguageToggle({ className = "lang-toggle" }) {
  const { t, toggle } = useLanguage();
  return (
    <button type="button" className={className} onClick={toggle}>
      {t("lang.switch")}
    </button>
  );
}
