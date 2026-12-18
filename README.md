# Qatra Dam Platform

Blood donation platform: Laravel 13 API (`backend/`), React + Vite (`frontend/`), MySQL (XAMPP MariaDB),
and the donor ranking model (`ml/`).

## Requirements

PHP 8.4 (XAMPP), Composer 2, Node.js 24, MySQL running from the XAMPP Control Panel.

## First run

```bash
# backend
cd backend
composer install
copy .env.example .env          # then set DB_DATABASE=qatra_dam
php artisan key:generate
php artisan migrate --seed      # 23 tables + five-year data from ../data (about 3 minutes)
php artisan db:seed --class=DemoAccountsSeeder
php artisan serve               # http://localhost:8000

# frontend (second terminal)
cd frontend
npm install
npm run dev                     # http://localhost:5173
```

## Demo accounts (development only)

`DemoAccountsSeeder` prints one username per role. Staff password: `Qatra2026demo`.
The first staff login asks to change the password and enable 2FA (an authenticator app).
Donors log in with their phone number; until Firebase is configured, the backend accepts `local:+9639XXXXXXXX`
as the verification token (only when `APP_ENV` is `local` or `testing`).

## Firebase (SMS code for donors + push notifications)

Without Firebase the platform runs in development mode: donors skip the SMS step and push notifications are written
to `backend/storage/logs/laravel.log`. To switch to real Firebase:

1. https://console.firebase.google.com > **Add project** (Google Analytics is not needed).
2. **Authentication > Get started > Sign-in method > Phone > Enable.**
   For demos add test numbers under *Phone numbers for testing* (no real SMS is sent to them).
   *Settings > Authorized domains* already contains `localhost`; add the production domain later.
3. **Project settings > General > Your apps > Web (</>)**, register the app and copy the config values into
   `frontend/.env` (`VITE_FIREBASE_API_KEY`, `..._AUTH_DOMAIN`, `..._PROJECT_ID`, `..._MESSAGING_SENDER_ID`, `..._APP_ID`).
4. **Project settings > Cloud Messaging > Web Push certificates > Generate key pair**, copy it into `VITE_FIREBASE_VAPID_KEY`.
5. **Project settings > Service accounts > Generate new private key**, save the file as
   `backend/storage/app/private/firebase-credentials.json` (ignored by Git, never share it) and set
   `FIREBASE_CREDENTIALS=storage/app/private/firebase-credentials.json` in `backend/.env`.
6. Restart `php artisan serve` and `npm run dev`. The donor login now sends a real SMS code, and
   *Enable notifications* on the home page registers the browser; *Send a test notification* checks it.

## Interface language

Arabic (right-to-left) is the default; the button at the top of every screen switches to English and the choice is
remembered. The API receives the language in `Accept-Language`, so validation messages come back in the same language.

## Tests

```bash
cd backend
php artisan test                # uses an in-memory SQLite database, never the real data
```

## Structure

| Path | Content |
|------|---------|
| `backend/app/Models` | One model per ERD table; staff only see their facility (`BelongsToFacility`) |
| `backend/app/Services` | Hospital recommendation (service 1), rescue source selection (service 2), stock queries |
| `backend/Modules/EmergencyNotification` | Isolated module: own tables without foreign keys to the core, donor ranking (service 3) |
| `backend/database/migrations` | The 23 tables, generated from the ERD definitions |
| `ml/train_donor_ranking.py` | Trains the donor ranking model; output goes to `backend/storage/app/models/` |
| `data/` | Five-year CSV dataset (not in Git) |
