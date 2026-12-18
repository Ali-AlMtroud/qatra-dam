/* Service worker for Firebase Cloud Messaging: shows notifications while the site is closed or in the background.
   The web config comes in the registration URL (see src/firebase.js), because service workers cannot read Vite variables.
   Keep the version equal to the "firebase" package in package.json. */
importScripts("https://www.gstatic.com/firebasejs/13.2.0/firebase-app-compat.js");
importScripts("https://www.gstatic.com/firebasejs/13.2.0/firebase-messaging-compat.js");

const config = Object.fromEntries(new URL(self.location.href).searchParams);

if (config.apiKey) {
  firebase.initializeApp(config);
  // messages with a "notification" part are displayed by the SDK itself
  firebase.messaging();
}

// open (or focus) the platform when the user taps a notification
self.addEventListener("notificationclick", (event) => {
  event.notification.close();
  event.waitUntil(
    clients.matchAll({ type: "window", includeUncontrolled: true }).then((windows) => {
      const open = windows.find((w) => w.url.startsWith(self.location.origin));
      return open ? open.focus() : clients.openWindow("/");
    }),
  );
});
