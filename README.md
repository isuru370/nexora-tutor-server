# Nexora Tutor Server

Laravel 13 backend and teacher web panel (Tailwind CSS) for **Nexora Tutor**, a multi-tenant app for private tutors.

One database, many teachers. Every teacher is a **tenant**; every business table has `tenant_id` and uses the `BelongsToTenant` trait, so one teacher never sees another teacher's data.

## Run it locally (Windows)

Needs PHP 8.3+, Composer and Node.js.

```bash
composer install
copy .env.example .env
php artisan key:generate
type nul > database\database.sqlite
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

## Where things are

| Path | What |
|---|---|
| `app/Models/Concerns/BelongsToTenant.php` | Tenant scope for business models |
| `app/Http/Middleware/ResolveTenant.php` | Sets the tenant from the logged-in user |
| `app/Services/Auth/OtpService.php` | Login codes |
| `app/Services/Sms/SmsService.php` | ChatBiz / send.lk / log (ported from nexora-education-system) |
| `resources/css/app.css` | Tailwind theme with the Nexora brand colours |
