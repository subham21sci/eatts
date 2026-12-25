# Deployment Runbook (`DEPLOYMENT.md`)

*(Planned for Phase M8 — Docker + Nginx + VPS)*

## Target Production Stack
- **PHP:** `8.4-fpm` (with `pdo_mysql`, `intl`, `bcmath`, `pcntl`, `mbstring`, `openssl`, `zip`, `gd`, `redis`)
- **Database:** MySQL `8.4` (`InnoDB`, `utf8mb4`, `utf8mb4_0900_ai_ci`, default UTC)
- **Cache / Queue:** Redis (migrating off local `database` drivers during Dockerization)
- **Web Server:** Nginx with TLS termination and security headers

## Pre-Deployment Checklist
1. Verify `APP_DEBUG=false`, strong `APP_KEY`, `SESSION_SECURE_COOKIE=true`, `APP_DISPLAY_TIMEZONE=Asia/Kolkata`, `DB_TIMEZONE=+00:00`.
2. Confirm MySQL server and session timezone both report UTC (`+00:00`).
3. Run `php artisan migrate --force` and `php artisan db:seed --class=RolesAndPermissionsSeeder --force` (never run `migrate:fresh` or dev seeders in production).
4. Run `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`, and `npm run build`.
5. Configure automated encrypted daily MySQL backups and periodically test restoration into an isolated database.
6. Verify restricted MySQL application credentials and log rotation.
