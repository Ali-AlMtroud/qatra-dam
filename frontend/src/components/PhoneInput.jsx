import { useLanguage } from "../i18n/useLanguage";
import { COUNTRY_CODE } from "../phone";

/** The national part of a Syrian mobile number (9XXXXXXXX, a leading 0 is fine) shown after a fixed +963. */
export default function PhoneInput({ value, onChange, autoFocus = false }) {
  const { t } = useLanguage();
  return (
    <span className="phone-field" dir="ltr">
      <span className="phone-prefix">{COUNTRY_CODE}</span>
      <input
        value={value}
        onChange={(e) => onChange(e.target.value)}
        required
        autoFocus={autoFocus}
        inputMode="numeric"
        autoComplete="tel-national"
        placeholder="9XX XXX XXX"
        pattern="0?9[0-9]{8}"
        title={t("login.phoneFormat")}
        maxLength={10}
      />
    </span>
  );
}

