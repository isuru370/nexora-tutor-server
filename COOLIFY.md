# Nexora Tutor on Coolify

The repo has a `Dockerfile` and `docker-compose.yaml`. Coolify builds them from
the public Git repo. Three containers run:

| Service | What it does |
|---|---|
| `app` | The website and the app's API (Apache + PHP). On start: waits for MySQL, `migrate`, `optimize`. |
| `scheduler` | `php artisan schedule:work`: class days close, 60-day inactive students, old codes removed. |
| `mysql` | MySQL 8.4 with its data in a volume. |

Report PDFs are made with the Chromium inside the image (nothing to install).

---

## 1. Before the first deploy (on your laptop)

1. Commit the lock files, so the server builds the same versions you tested:
   ```
   git add composer.lock package-lock.json
   git commit -m "Lock files for Docker builds"
   git push
   ```
2. Make an app key and copy the line it prints (`base64:...`):
   ```
   php artisan key:generate --show
   ```

**The repo is public: never put passwords in a file in Git. They go only in
Coolify's Environment Variables.**

## 2. In Coolify

1. **+ New → Public Repository** → `https://github.com/isuru370/nexora-tutor-server`, branch `main`.
2. **Build Pack: Docker Compose**, file `/docker-compose.yaml`.
3. **Domains:** on the **app** service: `https://tutor.nexorait.lk` (port 80).
   Point the domain's DNS A record to the Coolify server first. Coolify gets the
   HTTPS certificate by itself.
4. **Environment Variables** (Coolify lists them from the compose file):

   | Name | Value |
   |---|---|
   | `APP_KEY` | the `base64:...` from step 1 |
   | `APP_URL` | `https://tutor.nexorait.lk` |
   | `DB_PASSWORD` | a long password |
   | `DB_ROOT_PASSWORD` | another long password |
   | `SMS_DRIVER` / `SMS_BASE_URL` / `SMS_USER_ID` / `SMS_API_KEY` | from your laptop `.env` |
   | `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` / `MAIL_ENCRYPTION` | your SMTP |
   | `NEXORA_ADMIN_EMAIL` | your email |
   | `OTP_TEST_NUMBERS` / `OTP_TEST_CODE` | only for the Play Store review, else empty |

   Leave `DB_HOST` empty (it is `mysql`, the service in the compose file).
   Do **not** copy `DB_HOST=127.0.0.1` from your laptop.
5. **Deploy.** The first build takes a few minutes.

## 3. After the first deploy

Coolify → the **app** container → **Terminal**:

```
php artisan nexora_tutor:deploy --check
```

Every line should be ✔ (⚠ lines: read them). Then open the website, log in
with 0768971213, and in the same terminal:

```
php artisan nexora:super-admin 0768971213
```

## 4. Backups

The database is in the `mysql` volume. In Coolify set a **scheduled backup**
(Server → Backups, or a scheduled task):

```
mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" nexora_tutor | gzip > /backup/nexora-$(date +%F).sql.gz
```

and keep a copy off the server (S3 / Google Drive). Or use a Coolify **MySQL
database resource** (it has backups to S3 built in): create it, set `DB_HOST`
to its internal host name, and delete the `mysql` service from the compose file.

## 5. Updating

Push to `main` → Coolify **Redeploy** (or turn on Auto Deploy with the GitHub
webhook). On start the app runs `migrate --force` and `optimize` itself.

Never run `migrate:fresh` on the live server (it is blocked there).
