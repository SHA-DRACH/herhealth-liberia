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
