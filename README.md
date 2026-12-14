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
- **Search and filters** by name or tracking number, municipality, FVT team, position, period and status.
- **Compliance dashboard**: totals, submissions per municipality, completion per FVT team,
  list of non-submitters for the current period, recent encoding activity.
- **Exports**: Excel (.xlsx) of any filtered list, and a print-ready report (summary per municipality
  and team, personnel list, "Prepared by / Noted by" lines) that saves as PDF from the browser.
- **User roles**: Administrator (everything), Encoder (encode, edit, maintain personnel),
  Viewer (look and export).
- **Activity log** of every sign-in, encoding, edit, deletion and export, with user and time.

## Requirements

PHP 8.1 or newer with `pdo_sqlite` (default) or `pdo_mysql`. No Composer packages and no internet
access needed. Works with XAMPP/WAMP/Laragon on Windows or any Linux server with Apache or Nginx.

## Install on XAMPP (Windows)

1. Copy this folder to `C:\xampp\htdocs\ipcr`.
2. Start Apache in the XAMPP Control Panel.
3. Open `http://localhost/ipcr` and sign in with **admin / admin123**. You will be asked to change the
   password right away.
4. Go to **Periods** and check the deadlines (the two 2026 periods are seeded with placeholder
   deadlines of July 15 and January 15). Then **Lists** for your municipalities, FVT teams and positions,
   then **Personnel** to load the master list, then **Users** to create encoder accounts.

Other computers on the office network can then use `http://<this-pc's-IP>/ipcr`.

By default data is stored in `data/ipcr.sqlite` (back up that one file). To use MySQL/MariaDB instead,
create an empty database, copy `config.local.sample.php` to `config.local.php` and fill in the
connection details; tables are created on first visit.

### Settings

Put overrides in `config.local.php` (see `config.local.sample.php`): office name shown on reports,
time zone (default Asia/Manila), database, page size.

## Try it with sample data

```
php tools/seed_demo.php      # adds 60 sample personnel and submissions to an empty database
php -S 127.0.0.1:8080        # then open http://127.0.0.1:8080
```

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
- `data/`, `includes/` and `tools/` are blocked by the included `.htaccess` files on Apache. On Nginx,
  deny those paths in the server config.
- Passwords are hashed; forms are protected against CSRF; five failed sign-ins lock the session for 5 minutes.
