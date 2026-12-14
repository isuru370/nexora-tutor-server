# Nexora Tutor Server

Laravel 13 backend and teacher web panel (Tailwind CSS) for **Nexora Tutor**, a multi-tenant app for private tutors.

One database, many teachers. Every teacher is a **tenant**; every business table has `tenant_id` and uses the `BelongsToTenant` trait, so one teacher never sees another teacher's data.

## Run it locally (Windows)

Needs PHP 8.3+, Composer and Node.js.

Create an empty MySQL database `nexora_tutor` (phpMyAdmin → Databases, collation `utf8mb4_unicode_ci`), then:

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve
```

With `SMS_DRIVER=log` the login code is written to `storage/logs/laravel.log` instead of being sent.

Run the tests:

```bash
php artisan test
```

## Login API (v1)

| Method | URL | Body | Notes |
|---|---|---|---|
| POST | `/api/v1/auth/otp/request` | `mobile` | Sends a 6-digit code by SMS |
| POST | `/api/v1/auth/otp/verify` | `mobile`, `code`, `device_name?` | Returns `token`. A new number gets a new teacher account |
| GET | `/api/v1/me` | | Needs `Authorization: Bearer <token>` |
| PUT | `/api/v1/me` | `name`, `business_name`, `subject?` | Onboarding / edit profile |
| POST | `/api/v1/auth/logout` | | Deletes the token |

When `needs_onboarding` is `true`, the app shows the onboarding screen and calls `PUT /api/v1/me`.

**OTP rules:** the code is stored hashed, expires in 5 minutes and allows 5 tries. One number can ask for 3 codes per 10 minutes. A new code cancels the old one.

## Sign-up and approval

1. Phone number + SMS code (`/api/v1/auth/otp/*`). A new number gets a new account (status **pending**).
2. **Register**: the name (`POST /api/v1/me/register`).
3. **Profile**: full name, class name, email, WhatsApp, address, town, subjects, grades, photo, logo (`PUT /api/v1/me`, `POST /api/v1/me/photo`, `POST /api/v1/me/logo`).
4. **Nexora approves** on the web (`/admin` → tutor → Approve). Until then classes, students ... answer 403 with `"stage"`.
5. **Email**: 6-digit code (`POST /api/v1/me/email/send-code`, `/verify`). The app works before it is verified.
6. **SMS sender name**: `POST /api/v1/me/sms-sender`; prices from `/admin/settings` are in `GET /api/v1/me` (`sms_pricing`).

`GET /api/v1/me` returns `stage`: `register`, `profile`, `pending`, `rejected`, `suspended` or `ready`.
Photos and logos are in the `images` table (MySQL).

## Classes API (v1)

| Method | URL | Notes |
|---|---|---|
| GET | `/api/v1/classes` | My classes with categories and fee options |
| POST | `/api/v1/classes` | The whole class in one request (see `StoreClassRequest`) |
| GET | `/api/v1/classes/{id}` | |
| DELETE | `/api/v1/classes/{id}` | Hide the class |
| GET | `/api/v1/category-types` | The teacher's category names (starts with Theory, Revision, Paper class) |
| POST | `/api/v1/category-types` | `name`; the same name twice returns the same row |
| DELETE | `/api/v1/category-types/{id}` | Classes that used it keep their category |

**Tables:** `grades`, `subjects`, `category_types` (per teacher, reused) → `tutor_classes` → `class_categories` → `class_schedules` + `fee_options` → `class_sessions` (one row per class day). Every table has `tenant_id`.

A class has **categories** (Theory, Revision, Paper ...). Each category has a start and end month and **one or more days a week** (day, time, optional hall), fee type (`monthly` or `weekly` = paid on each day the student comes), optional hall and **fee options** (Normal 2000, 50% discount 1000 ...). Saving makes one class day (`class_sessions`) for every week between the months.

The app sends a `client_uuid`, so a class saved offline and sent twice is made only once.

## Students API (v1)

| Method | URL | Notes |
|---|---|---|
| GET | `/api/v1/students?search=&grade=` | Name, card number or parent mobile |
| POST | `/api/v1/students` | Phone: `card_number`, `initial_name`, `gender`, `grade`, `guardian_mobile`, `photo` (base64, optional) |
| GET / PUT | `/api/v1/students/{id}` | Web sends every detail |
| GET | `/api/v1/students/{id}/photo` | The JPEG |
| GET | `/api/v1/students/card/{number}` | QR scan of the printed card |

`card_number` is unique per teacher. Photos are made small (max 480 px JPEG) and kept in `student_photos` in the database, never in server files.

## Student ID cards (super admin, web only)

1. Log in once with your number, then: `php artisan nexora:super-admin 0771234567`
2. Open `/admin` → pick a tutor → set the **prefix** (e.g. SSM)
3. **Make cards** (e.g. 200 → SSM0001 … SSM0200)
4. **Card design**: upload the background, drag the QR code and the number
5. **Download**: type a count (e.g. 25) → the next cards not printed yet, as PNG files (300 dpi) in a ZIP

The PNGs and the ZIP are made in the browser; the design is kept in MySQL. A student can only get a free card made for their tutor. In the app, **Replace card** gives a new card and disables the lost one (`POST /api/v1/students/{id}/replace-card`).

## Web panel

`http://localhost:8000` → log in with the SMS code → Classes → **New class** (everything on one page).

## Where things are

| Path | What |
|---|---|
| `app/Models/Concerns/BelongsToTenant.php` | Tenant scope for business models |
| `app/Http/Middleware/ResolveTenant.php` | Sets the tenant from the logged-in user |
| `app/Services/Auth/OtpService.php` | Login codes |
| `app/Services/Sms/SmsService.php` | ChatBiz / send.lk / log (ported from nexora-education-system) |
| `app/Services/Classes/` | Create class, weekly class days (used by API and web) |
| `app/Http/Requests/StoreClassRequest.php` | Class validation (API and web) |
| `resources/views/` | Web panel (Blade + Tailwind CSS + Alpine.js) |
| `resources/css/app.css` | Tailwind theme with the Nexora brand colours |
