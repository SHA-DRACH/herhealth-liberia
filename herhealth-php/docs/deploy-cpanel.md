# Deploying HerHealth on cPanel (Namecheap shared hosting)

No SSH needed. Tested with a clean install from the package on 10 November 2026.

## 1. Build the upload package (on your PC)

```bash
php scripts/build_cpanel_zip.php C:/Users/<you>/Downloads/herhealth-cpanel.zip
```

The zip holds only the PHP app (≈200 KB) at its top level, plus a fresh `.env` with a new `APP_SECRET` and `INSTALL_KEY`. It never contains your PC's `.env`, `node_modules`, the Next.js app or `.git`.

Do **not** upload GitHub's "Download ZIP" of `main` — `main` does not contain the PHP app, and a zip of the whole project folder contains the Next.js app, `node_modules` and local settings.

## 2. Clean the subdomain folder

cPanel → File Manager → `herhealth.skillbridgeliberia.com/` (the subdomain's document root). Delete everything from earlier attempts (e.g. `herhealth-main/`, old zips). Keep `cgi-bin`.

## 3. Upload and extract

Upload `herhealth-cpanel.zip` into `herhealth.skillbridgeliberia.com/`, right-click → **Extract** into that same folder, then delete the zip. You should now see `app/`, `public/`, `database/`, `.htaccess` and `.env` directly in the subdomain folder (enable **Settings → Show Hidden Files** to see `.env` and `.htaccess`).

## 4. PHP version

cPanel → **Select PHP Version** → PHP 8.1 or newer. Extensions: `pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `dom` (and `zip` for Word uploads).

## 5. Database

cPanel → **MySQL Databases**: create a database (e.g. `herhealth`), create a user with a strong password, and **add the user to the database with ALL PRIVILEGES**. cPanel adds your account prefix (e.g. `skilbcqb_herhealth`).

## 6. Fill in `.env`

File Manager → `.env` → **Edit**: set `DB_NAME`, `DB_USER`, `DB_PASS` (full prefixed names), `ADMIN_EMAIL` and `ADMIN_INITIAL_PASSWORD` (12+ characters, letters and numbers). Leave `DB_HOST=localhost`, `DB_PORT=3306` and `APP_BASE_PATH=` empty.

## 7. Run setup

Open `https://herhealth.skillbridgeliberia.com/install.php`. Every line should show ✓. Enter the `INSTALL_KEY` from `.env` and click **Set up HerHealth**. It creates the tables, loads 28 reviewed articles, 12 draft articles awaiting review, the safety tests and the first admin, runs the safety suite, and locks itself.

## 8. Secure it

- Delete `public/install.php`.
- In `.env`, delete the `INSTALL_KEY` and `ADMIN_INITIAL_PASSWORD` lines.
- Sign in at `/admin` and choose a new password.
- cPanel → **Domains** → turn on **Force HTTPS Redirect** for the subdomain (voice input and the offline app need HTTPS). If there is no certificate yet, run cPanel → **SSL/TLS Status** → *Run AutoSSL*.
- Admin → Settings: set `live_site_url`; for the UNICEF demo set `web_search_enabled` to 0 unless a key is configured and you want it on.

## Troubleshooting

| You see | Cause |
| --- | --- |
| "Index of /" | Files are inside a sub-folder, or `.htaccess` was not extracted. `public/` and `.htaccess` must sit directly in the subdomain folder. |
| ✗ Database connection | Wrong `DB_*` values, missing account prefix, or the user is not added to the database. |
| 500 error | PHP below 8.0, or `.env` missing `APP_SECRET`. Check cPanel → Errors. |
| Pages work but no styling | `APP_BASE_PATH` is not empty. |

## Updating the live site (after the first install)

```bash
php scripts/build_cpanel_zip.php --update C:/Users/<you>/Downloads/herhealth-update.zip
```

The update package has **no `.env`, `install.php` or `reset-admin.php`**, so extracting it over the live site keeps the live settings and database. In File Manager: upload `herhealth-update.zip` to the subdomain folder → Extract → confirm overwriting files → delete the zip. Database changes are never needed for code-only updates.

## Keeping the PC copy the same as the live site

- **Code:** both run the same files from this repository (PC: `C:\xampp\htdocs\herhealth\herhealth-php`; live: the update package above).
- **Data (articles approved online, verified facilities, settings, admin accounts):**
  1. Live: cPanel → phpMyAdmin → select `skilbcqb_herhealth` → **Export** → Quick → SQL → **Go** (downloads a `.sql` file).
  2. PC: `php scripts/import_live_db.php C:/Users/<you>/Downloads/skilbcqb_herhealth.sql`
  It backs up the local database first and keeps your local `.env` (`APP_ENV=development`), so PC activity is never counted on the live Impact page. Sign in locally with your live admin e-mail and password.

## Works offline on phones

After a user opens HerHealth once with internet, the phone keeps a copy of the clinically reviewed library (~80 KB) and of every lesson page (~350 KB; only lessons the user opens when the phone is in data-saver mode — Learn → *Save all lessons for offline use* downloads them on demand).

Without internet:
- Lessons, Learn, Listen, Help (verified services already loaded), Emergency and Ask all open.
- **Ask HerHealth answers on the phone** from the saved, nurse-reviewed lessons using the same safety rules as the server (checked by `tests/offline_parity.php`: 68/68 identical decisions, including every emergency escalation). Answers are marked "answered without internet" and are read aloud by the phone's own voice.
- Voice input needs internet on most phones; newer Android Chrome versions can recognise speech on the device. When it cannot, HerHealth says so and the user types.
- Web answers, feedback sending and new content need internet. Anonymous usage events wait on the phone and are sent when the connection returns.
- Requires HTTPS on the live site (service workers and the microphone only work on secure addresses).
