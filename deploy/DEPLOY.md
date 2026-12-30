# Deploying MedAlbumin to medalbumin.com

The domain is hosted on a LiteSpeed shared-hosting account (yegara.com, nameservers hostns.io) — a cPanel setup. The Laravel backend serves everything on one domain:

- `https://medalbumin.com/` — public site (pricing, account, checkout)
- `https://medalbumin.com/api/v1/...` — the API the mobile app uses
- `https://medalbumin.com/admin` — admin console

## One-time server setup

1. **PHP version**: in cPanel → *Select PHP Version* (or *MultiPHP Manager*), pick **PHP 8.2+** and enable the extensions `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `intl`, `bcmath`.
2. **Database**: cPanel → *MySQL Databases* → create database `..._medalbumin`, a user with the same name, a strong password, and add the user to the database with ALL PRIVILEGES.
3. **SSL**: cPanel → *SSL/TLS Status* → Run AutoSSL for `medalbumin.com` and `www.medalbumin.com` (Let's Encrypt). The current page on the domain is the host's placeholder; it goes away when we upload.
4. **Email**: cPanel → *Email Accounts* → create `contact@medalbumin.com` (login codes, payment links and support; settings in `deploy/STORE-SETUP.md` §1b).
5. **SSH access**: cPanel → *SSH Access* → import/authorize your public key. Note the username, host and port (yegara commonly uses port 22; some resellers use 2222).

## Directory layout on the server

Laravel's app code must live OUTSIDE the web root; only `public/` is served:

```
~/app/                   ← the git checkout; the backend is ~/app/backend (app, vendor, routes, …)
~/public_html/           ← contents of backend/public (index.php edited to point at ~/app/backend)
```

`deploy.sh` uploads exactly that and rewrites `index.php` paths for you.

## Deploying with git (the normal way)

The code lives at `https://github.com/Hafizz2/medalbumin.git`; Vite assets are committed, so the server never needs Node. If the repo is private, clone with a GitHub token (`https://<token>@github.com/Hafizz2/medalbumin.git`) or use cPanel → *Git Version Control*.

### First deploy — on the server (cPanel Terminal or SSH)

```bash
cd ~
git clone https://github.com/Hafizz2/medalbumin.git app

# PHP dependencies (cPanel ships composer; otherwise: curl -sS https://getcomposer.org/installer | php)
cd ~/app/backend
composer install --no-dev --optimize-autoloader

# Environment
cp .env.production .env
nano .env                      # fill every <...>: DB, mail password, Chapa/Telegram keys
php artisan key:generate
php artisan migrate --force --seed   # --seed only if you want the demo/admin seed data

# Wire the web root (public_html is the docroot of medalbumin.com)
cp -a ~/app/backend/public/. ~/public_html/
sed -i "s|__DIR__.'/../|'$HOME/app/backend/'.'|g" ~/public_html/index.php
ln -sfn ~/app/backend/storage/app/public ~/public_html/storage

# Caches
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Updating after a new push (every deploy)

From this computer, once your work is committed on `main`:

```bash
bash deploy/deploy.sh            # checks, pushes, then runs the server update over SSH
```

It stops before touching anything if the tree has uncommitted changes, the Vite build isn't committed, tests fail or the mobile typecheck fails. Options: `--skip-tests`, `--seed` (re-run ReferenceDataSeeder), `--server-only`. SSH details go in `deploy/deploy.config.sh` (copy `deploy.config.example.sh`; it is gitignored).

No SSH from this PC? Push, then in cPanel → *Terminal* run the server half yourself:

```bash
bash ~/app/deploy/server-update.sh
```

`server-update.sh` does, in order: **database backup** to `~/backups` (last 10 kept) → maintenance mode → `git pull --ff-only` → `composer install --no-dev` → `migrate --force` → `AudienceSeeder` → **past-exam imports** (`medalbumin:import-exams`) → app text (`medalbumin:ui-import en … --prune`) → copy `public/` into `public_html` and point `index.php` at the checkout → caches → back online → health check of /api/v1/config, /, /privacy, /terms, /delete-account and /app/login. If a step fails the site comes back online and it prints the backup to restore. It finds PHP 8.2+ itself (cPanel's default `php` can be older); override with `PHP_BIN=/opt/cpanel/ea-php83/root/usr/bin/php`.

### Adding past exam questions to the live site

1. Put the file (.docx or .txt export) in `backend/database/content/exams/`.
2. Add a line for it in `backend/database/content/exams/exams.json` (name, year, part, category, audience, free questions).
3. Try it locally: `php artisan medalbumin:import-exams --dry-run`, then without `--dry-run`.
4. Commit and deploy. The server imports only questions it doesn't already have.

Staff can also upload one file at a time in Admin → Question bank → Import questions.

Add two cron jobs in cPanel → *Cron Jobs*. Use the PHP 8.2+ path that `server-update.sh` prints ("PHP: … (/path)"); `ls /opt/cpanel | grep php` lists them:

```
* * * * *  cd ~/app/backend && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

The second one sends the queued email and push (payment links, approvals, rejections, admin alerts). It needs `QUEUE_CONNECTION=database` in `.env`:

```
* * * * *  cd ~/app/backend && /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --tries=3 --max-time=50 >> /dev/null 2>&1
```

## After the API is live

- The mobile app already points at `https://medalbumin.com` (`mobile/.env`, `eas.json` preview/production).
- Update Chapa's webhook/return URL to `https://medalbumin.com/...` in the Chapa dashboard.
- In @BotFather, set the login widget domain to `medalbumin.com`.
- Verify: `curl https://medalbumin.com/api/v1/config` returns JSON.
