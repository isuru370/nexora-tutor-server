# Nexora Tutor: putting it live (Ubuntu VPS)

For Ubuntu 24.04 with one domain (example: `tutor.nexorait.lk`).
Everything is kept in MySQL (photos, sessions, cache). The server keeps
no student files, so you only need to back up the database.

---

## 1. Point the domain

In your DNS, add an **A record**: `tutor` → the VPS IP address.

## 2. Install the software (once)

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server git unzip curl \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath
# Composer
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
# Node 22 (only to build CSS / JS)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
# HTTPS
sudo apt install -y certbot python3-certbot-nginx
# Google Chrome: makes the report PDFs for the phone app (runs without a window)
wget -q https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb
sudo apt install -y ./google-chrome-stable_current_amd64.deb && rm google-chrome-stable_current_amd64.deb
```

(Use the Chrome .deb, not the Ubuntu `chromium` snap: the snap cannot read
the server's files.)

Firewall:

```bash
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

## 3. Database

```bash
sudo mysql
```

```sql
CREATE DATABASE nexora_tutor CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'nexora'@'localhost' IDENTIFIED BY 'A-LONG-PASSWORD';
GRANT ALL PRIVILEGES ON nexora_tutor.* TO 'nexora'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

## 4. Get the code

```bash
sudo mkdir -p /var/www && sudo chown $USER:www-data /var/www
cd /var/www
git clone https://github.com/isuru370/nexora-tutor-server.git
cd nexora-tutor-server

cp .env.production.example .env
nano .env          # DB_PASSWORD, APP_URL, SMS_..., MAIL_...
composer install --no-dev --optimize-autoloader
php artisan key:generate
npm ci && npm run build
php artisan migrate --force
php artisan optimize

# The web server writes only to storage/ and bootstrap/cache/
sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

## 5. Nginx + HTTPS

```bash
sudo cp deploy/nginx.conf /etc/nginx/sites-available/nexora-tutor
sudo nano /etc/nginx/sites-available/nexora-tutor     # your domain name
sudo ln -s /etc/nginx/sites-available/nexora-tutor /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx

sudo certbot --nginx -d tutor.nexorait.lk     # free certificate, renews by itself
```

Open `https://tutor.nexorait.lk/up`. It should say the app is up.

## 6. Scheduler (class days close by themselves)

```bash
sudo crontab -u www-data -e
```

Add the line from `deploy/crontab.txt`:

```
* * * * * cd /var/www/nexora-tutor-server && php artisan schedule:run >> /dev/null 2>&1
```

## 7. Daily database backup

```bash
sudo nano /root/.my.cnf
```

```
[mysqldump]
user=nexora
password=A-LONG-PASSWORD
```

```bash
sudo chmod 600 /root/.my.cnf
sudo crontab -e
# add:
30 2 * * * /var/www/nexora-tutor-server/deploy/backup.sh
```

Backups go to `/var/backups/nexora-tutor` (14 days). Copy them off the
server too (for example with `rclone` to Google Drive). A backup that is
only on the same VPS is lost with the VPS.

## 8. The first super admin

Log in once on the website with 0768971213, then:

```bash
php artisan nexora:super-admin 0768971213
```

## 9. The phone app

Build the app with the live address:

```
flutter build apk --release --dart-define=API_BASE_URL=https://tutor.nexorait.lk
```

---

## Check that everything is ready

```bash
php artisan nexora_tutor:deploy --check
```

It checks `.env` (debug off, HTTPS, key), the database and migrations,
folders, the CSS build, Chrome (report PDFs), SMS, email and the cron, then
opens the public pages over the internet and every tutor page as a real
tutor. ✘ lines must be fixed; ⚠ lines are worth a look. Without `--check`
it also runs `migrate` and `optimize`.

## Updating later

```bash
cd /var/www/nexora-tutor-server
bash deploy/deploy.sh
```

This turns on maintenance mode, pulls, installs, builds, migrates, caches
and turns the site back on.

## Check before going live

- [ ] `php artisan nexora_tutor:deploy --check` shows no ✘
- [ ] `.env` has `APP_ENV=production` and `APP_DEBUG=false`
- [ ] `SMS_DRIVER` is `chatbiz` or `sendlk` (not `log`)
- [ ] `OTP_TEST_NUMBERS` and `OTP_TEST_CODE` are empty
- [ ] `MAIL_MAILER=smtp` and an admin login email arrives
- [ ] `https://` works and `http://` goes to `https://`
- [ ] the cron line is added (`sudo crontab -u www-data -l`)
- [ ] the backup runs (`sudo /var/www/nexora-tutor-server/deploy/backup.sh` then `ls /var/backups/nexora-tutor`)
- [ ] Report PDFs work in the app (Reports → a report → Share PDF). If not, set `CHROME_PATH=/usr/bin/google-chrome` in `.env`
- [ ] `nexora:demo` is never run here (it is blocked when `APP_ENV=production`)

## If something breaks

- Errors: `storage/logs/laravel-YYYY-MM-DD.log`
- Nginx: `/var/log/nginx/error.log`
- After changing `.env`: `php artisan optimize`
