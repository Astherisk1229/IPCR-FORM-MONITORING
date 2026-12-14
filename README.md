# IPCR Form Monitoring System

A small web app for tracking Individual Performance Commitment and Review (IPCR) submissions
across DAR Municipal Offices (DARMO) and Field Validation Teams (FVT). It replaces the
logbook: each form received is encoded once, gets a tracking number, and is tagged
On-Time or Late against the rating period's deadline. Everyone on the master list who has
not submitted shows as Pending (before the deadline) or Overdue (after it).

## Features

- **Personnel master list** with FVT team, municipality and position; add one by one or import a CSV.
- **Encoding form**: pick the employee, rating period and date received. Team, municipality and
  position fill in from the master list. Each record gets a tracking number (`IPCR-2026-00042`).
- **Automatic status**: On-Time (on or before the deadline), Late (with days late), Pending, Overdue.
  Changing a period's deadline re-tags all of its records.
- **Duplicate prevention**: the form warns live and the server refuses a second record for the same
  person and period, with a link to the existing one. It also warns when another person with the same
  name already submitted.
- **IPCR Tracker**: one list per rating period with everyone on the master list, submitted or not,
  filtered by name or tracking number, municipality, FVT team, position and status ("Not submitted"
  covers Pending and Overdue). "All periods" lists every received form.
- **Dashboard**: totals, submissions per municipality, completion per FVT team; every "Not yet" count
  opens the Tracker filtered to those non-submitters.
- **Sidebar**: Dashboard, Encode IPCR, IPCR Tracker, Personnel, Settings (rating periods, dropdown
  lists, activity log, and users when sign-in is on).
- **Exports**: Excel (.xlsx) of any filtered list, and a print-ready report (summary per municipality
  and team, personnel list, "Prepared by / Noted by" lines) that saves as PDF from the browser.
- **No sign-in by default**: the app opens straight on the Dashboard, with a left sidebar for navigation.
  Set `REQUIRE_LOGIN=true` to turn on accounts with roles: Administrator (everything),
  Encoder (encode, edit, maintain personnel), Viewer (look and export).
- **Activity log** of every sign-in, encoding, edit, deletion and export, with user and time
  (the page searches the newest 5,000 entries).

## How it runs

- **Database: Firebase (Cloud Firestore).** The app talks to Firestore through its REST API with a
  service account, so no Firebase SDK or Composer packages are needed. Every IPCR record is stored with
  the key `<personnel>__<period>`, so Firestore itself refuses a second record for the same person and period.
- **Hosting: Render**, using the included `Dockerfile` (PHP 8.3 + Apache) and `render.yaml` blueprint.
- For offline use or testing, `DB_DRIVER=local` stores everything in one SQLite file in `data/` instead.

## Set up Firebase (once)

1. Go to <https://console.firebase.google.com>, click **Create a project**, and name it (for example
   `ipcr-monitoring`). Google Analytics is not needed.
2. In the project, open **Build → Firestore Database → Create database**. Choose **Production mode** and a
   location close to you (for example `asia-southeast1`, Singapore). The location can't be changed later.
3. Open the **Rules** tab, paste the contents of `firestore.rules` from this repository, and click **Publish**.
   That blocks direct browser access; only the web app (through its service account) can read and write.
4. Click the gear icon → **Project settings → Service accounts → Generate new private key**. A `.json` file
   downloads. Treat it like a password: don't email it or commit it to GitHub.
5. Note the **Project ID** shown under Project settings → General.

## Deploy on Render

1. Sign in at <https://render.com> with your GitHub account.
2. Click **New → Blueprint**, pick this repository, and confirm. Render reads `render.yaml` and asks for:
   - `FIREBASE_PROJECT_ID`: the project ID from step 5 above.
   - `FIREBASE_SERVICE_ACCOUNT`: open the downloaded key file in Notepad, copy everything, and paste it.
   - `ADMIN_INITIAL_PASSWORD`: a password for the first `admin` sign-in (you must change it when you sign in).
3. Click **Apply**. The first build takes a few minutes. Your site is at `https://ipcr-monitoring.onrender.com`
   (or the name Render shows).
4. Sign in as `admin` with the password from step 2, set a new password, then go to **Periods** and set the
   real deadlines, **Lists** for municipalities/teams/positions, **Personnel** for the master list, and **Users**
   for encoder accounts.

The free Render plan sleeps after 15 minutes without visitors; the next visit takes about a minute to wake it,
and everyone is signed out when it sleeps. The data is safe in Firestore either way. The paid "Starter" plan stays awake.

### Environment variables

| Variable                   | Meaning                                                               |
|----------------------------|-----------------------------------------------------------------------|
| `DB_DRIVER`                | `firestore` (default when a project ID is set) or `local`             |
| `FIREBASE_PROJECT_ID`      | Firebase project ID                                                   |
| `FIREBASE_SERVICE_ACCOUNT` | Service account key: the JSON itself, its base64, or a path to the file |
| `REQUIRE_LOGIN`            | `false` (default): no sign-in, the app opens on the Dashboard with full access. `true`: usernames, passwords and roles |
| `ADMIN_INITIAL_PASSWORD`   | Password of the first `admin` account (default `admin123`)            |
| `OFFICE_NAME`              | Office name on reports and the sign-in page                           |
| `APP_TIMEZONE`             | Default `Asia/Manila`                                                 |
| `FIRESTORE_EMULATOR_HOST`  | For development with the Firestore emulator, e.g. `127.0.0.1:8085`    |

## Run it locally

PHP 8.1+ with the `curl` and `openssl` extensions (`pdo_sqlite` for local mode):

```
php tools/seed_demo.php      # optional: 60 sample personnel and submissions in local mode
php -S 127.0.0.1:8080        # open http://127.0.0.1:8080, sign in as admin / admin123
```

To use Firebase from your own PC, set `FIREBASE_PROJECT_ID` and `FIREBASE_SERVICE_ACCOUNT` before starting
PHP, or copy `config.local.sample.php` to `config.local.php` and fill it in.

## Status rules

| Situation                                   | Status   |
|---------------------------------------------|----------|
| Date submitted is on or before the deadline | On-Time  |
| Date submitted is after the deadline        | Late     |
| No record yet, deadline not passed          | Pending  |
| No record yet, deadline passed              | Overdue  |

Only **active** personnel count toward Pending/Overdue. Mark someone inactive (retired, transferred)
instead of deleting them so their past records stay.

## Security notes

- Change the default admin password (the app forces this at first sign-in).
- `data/`, `includes/`, `tools/` and config files are blocked by the included `.htaccess` files.
- The service account key is only in Render's environment settings, never in the repository.
- Passwords are hashed; forms are protected against CSRF; five failed sign-ins lock the session for 5 minutes.
