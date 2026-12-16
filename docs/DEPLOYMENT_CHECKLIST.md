# Deployment Checklist (Hostinger)

Security items from the pre-deployment review (2026-12-08). Tick each one on deployment day.

## Web server
- [ ] The domain's document root points at the project's `public/` folder, **not** the project root.
      If Hostinger only allows `public_html`, put the project *outside* `public_html` and copy/symlink
      only the contents of `public/` into it (adjust the paths in `index.php`).
- [ ] Check from a browser: `https://<domain>/.env`, `/storage/logs/laravel.log` and `/composer.json`
      must all return 404 or 403, never the file.
- [ ] HTTPS is on (Hostinger SSL), and `http://` redirects to `https://`.

## `.env` on the server
- [ ] `APP_ENV=production`
- [ ] `APP_DEBUG=false`
- [ ] A new key: `php artisan key:generate` (never reuse the local `APP_KEY`)
- [ ] `APP_URL=https://<domain>`
- [ ] `SESSION_SECURE_COOKIE=true` (consider `SESSION_ENCRYPT=true`)
- [ ] A strong, unique database password, and real mail / SMS / ID Analyzer keys
      (including `IDANALYZER_WEBHOOK_SECRET`)

## Database
- [ ] Do **not** keep the sample accounts from `database/legacy-schema/astratrack_mysql.sql`
      (`admin@`, `staff@`, `client@astratrack.local`): delete them, or set strong passwords right after import.
- [ ] Create the real admin account with a strong password.

## After going live
- [ ] `php artisan config:cache` and `php artisan route:cache`
- [ ] `storage/` and `bootstrap/cache/` writable by PHP, and not reachable from the web
- [ ] Set up regular database and `storage/app` backups
