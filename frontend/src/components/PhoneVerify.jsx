import { useState } from "react";
import { confirmOtp, firebaseEnabled, sendOtp } from "../firebase";
import { useLanguage } from "../i18n/useLanguage";
import PhoneInput from "./PhoneInput";
import { fullPhone } from "../phone";

/** Development mode only (Firebase off): no SMS is sent and this fixed code stands in for it. */
const LOCAL_CODE = "123456";

/** Firebase error codes that have their own message; anything else shows the generic one plus the code. */
const KNOWN_ERRORS = {
  "auth/operation-not-allowed": "login.otp.regionBlocked",
  "auth/invalid-phone-number": "login.otp.invalidNumber",
  "auth/too-many-requests": "login.otp.tooMany",
  "auth/quota-exceeded": "login.otp.quota",
  "auth/captcha-check-failed": "login.otp.captcha",
  "auth/invalid-app-credential": "login.otp.captcha",
  "auth/invalid-verification-code": "login.otpError",
  "auth/code-expired": "login.otpError",
};

/**
 * Verifies a Syrian mobile number and hands the resulting ID token to onVerified(token).
 * With Firebase: number -> SMS code -> token. Development mode (Firebase off): the same two steps with the fixed
 * code LOCAL_CODE and no SMS, then "local:<phone>", which only a local backend accepts.
 * With fixedPhone (+963...) the number is not asked: the code goes to that number, shown as `masked`.
 */
export default function PhoneVerify({ onVerified, submitLabel, busy = false, error = "", fixedPhone, masked, onBack }) {
  const { t, lang } = useLanguage();
  const [number, setNumber] = useState("");   // the part after +963, e.g. 962321596
  const [code, setCode] = useState("");
  const [confirmation, setConfirmation] = useState(null);
  const [otpError, setOtpError] = useState("");
  const [sending, setSending] = useState(false);
  const [verifying, setVerifying] = useState(false);

  const phone = fixedPhone ?? fullPhone(number);
  const shown = `\u2066${fixedPhone ? masked : phone}\u2069`;   // isolated left-to-right inside Arabic text

  function describe(err, fallbackKey) {
    const key = KNOWN_ERRORS[err?.code];
    return key ? t(key) : `${t(fallbackKey)} (${err?.code ?? "unknown"})`;
  }

  async function send(e) {
    e.preventDefault();
    setOtpError("");
    if (!firebaseEnabled) {
      setConfirmation({ local: true });
      return;
    }
    setSending(true);
    try {
      setConfirmation(await sendOtp(phone, "send-code-button", lang));
    } catch (err) {
      console.error("Firebase sendOtp", err);
      setOtpError(describe(err, "login.otpSendError"));
    } finally {
      setSending(false);
    }
  }

  async function verify(e) {
    e.preventDefault();
    setOtpError("");
    setVerifying(true);
    let token;
    try {
      if (confirmation.local) {
        if (code.trim() !== LOCAL_CODE) throw { code: "auth/invalid-verification-code" };
        token = `local:${phone}`;
      } else {
        token = await confirmOtp(confirmation, code);
      }
    } catch (err) {
      console.error("Phone code", err);
      setOtpError(describe(err, "login.otpError"));
      setVerifying(false);
      return;
    }
    try {
      await onVerified(token);
    } catch (err) {
      console.error("After phone verification", err);
      setOtpError(t("error.connection"));
    } finally {
      setVerifying(false);
    }
  }

  if (confirmation) {
    return (
      <form onSubmit={verify}>
        <p className="hint">{t("login.codeSent", { phone: shown })}</p>
        {confirmation.local && <p className="hint">{t("login.devCode", { code: LOCAL_CODE })}</p>}
        <label>{t("login.smsCode")}<input value={code} onChange={(e) => setCode(e.target.value)} inputMode="numeric" maxLength={6} required autoFocus dir="ltr" /></label>
        {(otpError || error) && <p className="error">{otpError || error}</p>}
        <button disabled={busy || verifying}>{verifying || busy ? t("login.verifying") : (submitLabel ?? t("login.verify"))}</button>
        <button type="button" className="link" onClick={() => { setConfirmation(null); setCode(""); if (fixedPhone) onBack?.(); }}>{t(fixedPhone ? "login.changeIdentifier" : "login.changePhone")}</button>
      </form>
    );
  }

  return (
    <form onSubmit={send}>
      {fixedPhone
        ? <p className="hint">{t("login.codeWillGo", { phone: shown })}</p>
        : <label>{t("login.phone")}<PhoneInput value={number} onChange={setNumber} /></label>}
      {(otpError || error) && <p className="error">{otpError || error}</p>}
      <button id="send-code-button" disabled={sending || busy}>{t("login.sendCode")}</button>
      {fixedPhone && <button type="button" className="link" onClick={onBack}>{t("login.changeIdentifier")}</button>}
    </form>
  );
}
