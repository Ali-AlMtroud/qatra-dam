import { initializeApp } from "firebase/app";
import { getAuth, RecaptchaVerifier, signInWithPhoneNumber } from "firebase/auth";
import { getMessaging, getToken, isSupported, onMessage } from "firebase/messaging";

// Web app settings from Firebase Console > Project settings > Your apps (copied into frontend/.env).
const config = {
  apiKey: import.meta.env.VITE_FIREBASE_API_KEY,
  authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN,
  projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID,
  messagingSenderId: import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID,
  appId: import.meta.env.VITE_FIREBASE_APP_ID,
};

/** Without the keys the app runs in development mode: no SMS, no push. */
export const firebaseEnabled = Boolean(config.apiKey && config.projectId);

let app;
const firebaseApp = () => (app ??= initializeApp(config));

let verifier;

/** Sends the SMS code. `buttonId` is the button that triggers it (used by the invisible reCAPTCHA). */
export async function sendOtp(phone, buttonId, language) {
  const auth = getAuth(firebaseApp());
  auth.languageCode = language;   // the SMS text follows the interface language
  // Development and demos with Firebase test numbers only: skips the reCAPTCHA check. Real numbers stop working,
  // so production builds must leave VITE_FIREBASE_TEST_NUMBERS_ONLY empty.
  auth.settings.appVerificationDisabledForTesting = import.meta.env.VITE_FIREBASE_TEST_NUMBERS_ONLY === "true";
  verifier?.clear();
  verifier = new RecaptchaVerifier(auth, buttonId, { size: "invisible" });
  return signInWithPhoneNumber(auth, phone, verifier);   // -> confirmation, used by confirmOtp
}

/** Checks the code the user typed and returns the Firebase ID token that the backend verifies. */
export async function confirmOtp(confirmation, code) {
  const credential = await confirmation.confirm(code);
  return credential.user.getIdToken();
}

/**
 * Asks for notification permission and returns this browser's FCM token.
 * Result: { token } | { blocked: true } | { unavailable: true }
 */
export async function requestPushToken() {
  if (!firebaseEnabled || !("serviceWorker" in navigator) || !(await isSupported())) return { unavailable: true };
  const permission = await Notification.requestPermission();
  if (permission !== "granted") return { blocked: true };

  // the service worker cannot read Vite variables, so the public config goes in its URL
  const registration = await navigator.serviceWorker.register(`/firebase-messaging-sw.js?${new URLSearchParams(config)}`);
  const token = await getToken(getMessaging(firebaseApp()), {
    vapidKey: import.meta.env.VITE_FIREBASE_VAPID_KEY,
    serviceWorkerRegistration: registration,
  });
  return { token };
}

/** Messages that arrive while the page is open (background ones are shown by the service worker). */
export function onForegroundMessage(callback) {
  if (!firebaseEnabled) return () => {};
  return onMessage(getMessaging(firebaseApp()), callback);
}
