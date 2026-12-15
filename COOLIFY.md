# Nexora Tutor on Coolify

The repo has a `Dockerfile` and `docker-compose.yaml`. Coolify builds them from
the public Git repo. The database is a separate **Coolify MySQL resource**
(it has backups). Two containers come from the compose file:

| Service | What it does |
|---|---|
| `app` | The website and the app's API (Apache + PHP). On start: waits for MySQL, `migrate`, `optimize`. |
| `scheduler` | `php artisan schedule:work`: class days close, 60-day inactive students, old codes removed. |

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
   | `SMS_DRIVER` / `SMS_BASE_URL` / `SMS_USER_ID` / `SMS_API_KEY` | from your laptop `.env` |
   | `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` / `MAIL_ENCRYPTION` | your SMTP |
   | `NEXORA_ADMIN_EMAIL` | your email |
   | `OTP_TEST_NUMBERS` / `OTP_TEST_CODE` | only for the Play Store review, else empty |

   | `DB_HOST` | the MySQL resource's internal host name (its id, e.g. `l0zrczrpqy0vh8cfi393gxii`) |
   | `DB_DATABASE` / `DB_USERNAME` | as in the MySQL resource (`nexora_tutor_db` / `nexora_tutor`) |

   `DB_PASSWORD` = the MySQL resource's **Normal user password**.
   Do **not** copy `DB_HOST=127.0.0.1` from your laptop.
   Turn on **Connect To Predefined Network** in the app's settings, so it can
   reach the MySQL resource.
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

## 4. Backups (Google Drive, every night at 02:15)

The scheduler runs `php artisan nexora:backup`: mysqldump → zip → your
Google Drive folder. Backups older than `BACKUP_KEEP_DAYS` (30) are removed
from Drive. If it fails, the admin email gets a message and
`nexora_tutor:deploy --check` shows ✘.

Coolify → Environment Variables (the same Google client as the old Nexora;
only the folder is new):

| Name | Value |
|---|---|
| `GOOGLE_DRIVE_CLIENT_ID` | from the old Nexora |
| `GOOGLE_DRIVE_CLIENT_SECRET` | from the old Nexora |
| `GOOGLE_DRIVE_REFRESH_TOKEN` | from the old Nexora |
| `GOOGLE_DRIVE_FOLDER_ID` | a new Drive folder "Nexora Tutor Backups": the id at the end of its link |

Redeploy, then try it once in the app Terminal:

```
php artisan nexora:backup
```

Every backup is a row in the `backup_logs` table.

## 5. Updating

Push to `main` → Coolify **Redeploy** (or turn on Auto Deploy with the GitHub
webhook). On start the app runs `migrate --force` and `optimize` itself.

Never run `migrate:fresh` on the live server (it is blocked there).
