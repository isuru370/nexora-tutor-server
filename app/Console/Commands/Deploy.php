<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Support\HtmlPdf;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * php artisan nexora_tutor:deploy
 *
 *   1. Checks the server is ready for production (.env, database, files, PDF,
 *      SMS, email, cron ...).
 *   2. Deploys: migrate + optimize (not with --check).
 *   3. Checks the website: opens the public pages over the internet, then opens
 *      every tutor page as a real tutor and looks for errors.
 *
 * Ends with a list: ✔ ok, ⚠ look at it, ✘ must be fixed. Exit code 1 when
 * something must be fixed.
 */
class Deploy extends Command
{
    protected $signature = 'nexora_tutor:deploy
        {--check : Only check, change nothing}
        {--url= : Website address to open (default: APP_URL)}';

    protected $description = 'Check that Nexora Tutor is ready for production, deploy, and check the website';

    /** @var array<int, array{0: string, 1: string, 2: string}> [state, what, detail] */
    private array $rows = [];

    public function handle(): int
    {
        $this->newLine();
        $this->line('<options=bold>Nexora Tutor · production check</>  '.config('app.url'));

        $this->section('Server');
        $this->checkPhp();
        $this->checkEnv();

        $this->section('Database');
        $dbOk = $this->checkDatabase();

        $this->section('Files');
        $this->checkFiles();

        $this->section('Services');
        $this->checkServices();

        if ($dbOk && ! $this->option('check')) {
            $this->section('Deploy');
            $this->deploy();
        }

        $this->section('Website (internet)');
        $this->checkWebsite();

        if ($dbOk) {
            $this->section('Website (every tutor page)');
            $this->checkPages();
        }

        return $this->summary();
    }

    // ------------------------------------------------------------------ checks

    private function checkPhp(): void
    {
        $php = version_compare(PHP_VERSION, '8.3.0', '>=');
        $this->result($php ? 'ok' : 'fail', 'PHP '.PHP_VERSION, $php ? '' : 'needs 8.3 or newer');

        // zip: Excel files; pdo_mysql: the database; the rest Laravel needs
        $missing = array_filter(['pdo_mysql', 'mbstring', 'openssl', 'curl', 'zip', 'fileinfo', 'tokenizer', 'xml', 'ctype', 'dom'], fn ($e) => ! extension_loaded($e));
        $this->result($missing ? 'fail' : 'ok', 'PHP extensions', $missing ? 'missing: '.implode(', ', $missing).' (sudo apt install php8.3-...)' : 'all there');
    }

    private function checkEnv(): void
    {
        $prod = app()->isProduction();
        $this->result($prod ? 'ok' : 'warn', 'APP_ENV='.app()->environment(), $prod ? '' : 'set APP_ENV=production on the live server');
        $this->result(config('app.key') ? 'ok' : 'fail', 'APP_KEY', config('app.key') ? 'set' : 'run: php artisan key:generate');
        $this->result(config('app.debug') ? ($prod ? 'fail' : 'warn') : 'ok', 'APP_DEBUG='.(config('app.debug') ? 'true' : 'false'),
            config('app.debug') ? 'must be false on the live server (shows code to visitors)' : '');

        $https = str_starts_with((string) config('app.url'), 'https://');
        $this->result($https ? 'ok' : ($prod ? 'fail' : 'warn'), 'APP_URL '.config('app.url'), $https ? '' : 'use https://');
        if ($https) {
            $this->result(config('session.secure') ? 'ok' : 'warn', 'SESSION_SECURE_COOKIE', config('session.secure') ? 'on' : 'set SESSION_SECURE_COOKIE=true');
        }
        $this->result(config('services.nexora.timezone') === 'Asia/Colombo' ? 'ok' : 'warn', 'Time zone '.config('services.nexora.timezone'));
        $this->result(in_array(config('logging.default'), ['daily', 'stack', 'stderr'], true) ? 'ok' : 'warn', 'Logs: '.config('logging.default'));
    }

    private function checkDatabase(): bool
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->result('fail', 'Database connection', Str::limit($e->getMessage(), 120));

            return false;
        }
        $driver = DB::connection()->getDriverName();
        $this->result($driver === 'mysql' || $driver === 'mariadb' ? 'ok' : (app()->isProduction() ? 'fail' : 'warn'),
            'Database: '.$driver.' / '.DB::connection()->getDatabaseName());

        try {
            $ran = DB::table('migrations')->pluck('migration')->all();
        } catch (Throwable) {
            $ran = [];
        }
        $files = collect(glob(database_path('migrations/*.php')))->map(fn ($f) => basename($f, '.php'));
        $pending = $files->diff($ran)->count();
        $unknown = collect($ran)->diff($files)->count();
        $this->result($pending ? 'warn' : 'ok', 'Migrations', $pending ? "{$pending} not run yet".($this->option('check') ? ' (run without --check)' : ' (run now)') : 'all run');
        if ($unknown) {
            $this->result('warn', 'Old migrations in the database', "{$unknown} no longer exist (the database was made with old migrations: php artisan migrate:fresh on a new server)");
        }

        if (! $pending) {
            $admins = User::query()->where('is_super_admin', true)->count();
            $this->result($admins ? 'ok' : 'warn', 'Nexora super admin', $admins ? "{$admins}" : 'log in once, then: php artisan nexora:super-admin 07XXXXXXXX');
            $tutors = Tenant::query()->where('status', 'approved')->count();
            $this->result('ok', 'Tutors approved', (string) $tutors);
        }

        return true;
    }

    private function checkFiles(): void
    {
        foreach (['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
            $path = base_path($dir);
            $ok = is_dir($path) && is_writable($path);
            $this->result($ok ? 'ok' : 'fail', $dir.' writable', $ok ? '' : 'sudo chown -R $USER:www-data storage bootstrap/cache && sudo chmod -R ug+rwX storage bootstrap/cache');
        }

        $manifest = public_path('build/manifest.json');
        $this->result(is_file($manifest) ? 'ok' : 'fail', 'CSS / JS built', is_file($manifest) ? '' : 'run: npm ci && npm run build');
        $this->result(is_file(public_path('hot')) ? 'fail' : 'ok', 'Not in Vite dev mode', is_file(public_path('hot')) ? 'delete public/hot (npm run dev was left running)' : '');
    }

    private function checkServices(): void
    {
        $prod = app()->isProduction();

        $chrome = HtmlPdf::chrome();
        $this->result($chrome ? 'ok' : 'warn', 'Chrome for report PDFs', $chrome ?: 'not found: install google-chrome or set CHROME_PATH (Share PDF in the app will not work)');

        $sms = config('services.sms.driver');
        $smsOk = $sms !== 'log' && filled(config('services.sms.api_key'));
        $this->result($smsOk ? 'ok' : ($prod ? 'fail' : 'warn'), 'SMS: '.$sms, $smsOk ? '' : 'set SMS_DRIVER=chatbiz|sendlk and the API key (login codes are sent by SMS)');

        $mail = config('mail.default');
        $mailOk = ! in_array($mail, ['log', 'array'], true) && filled(config('mail.mailers.'.$mail.'.host') ?? 'x');
        $this->result($mailOk ? 'ok' : ($prod ? 'fail' : 'warn'), 'Email: '.$mail, $mailOk ? '' : 'set MAIL_MAILER=smtp and the SMTP details (admin login codes go by email)');
        $this->result(config('services.nexora.admin_email') ? 'ok' : 'warn', 'NEXORA_ADMIN_EMAIL', config('services.nexora.admin_email') ?: 'set it (account deletion requests, admin codes)');

        $test = array_filter((array) config('services.otp.test_numbers'));
        $this->result($test ? 'warn' : 'ok', 'Review / test login numbers', $test ? implode(', ', $test).' log in with a fixed code (remove after the Play Store review)' : 'none');

        $this->result(in_array(config('queue.default'), ['sync', 'database'], true) ? 'ok' : 'warn', 'Queue: '.config('queue.default'));

        $this->checkBackup($prod);

        // The schedule writes a heartbeat every minute (routes/console.php)
        $beat = Cache::get('nexora:scheduler');
        $fresh = $beat && now()->timestamp - (int) $beat < 300;
        $this->result($fresh ? 'ok' : 'warn', 'Cron (scheduler)', $fresh ? 'ran '.now()->diffForHumans(now()->setTimestamp((int) $beat), true).' ago'
            : 'not running: add  * * * * * cd '.base_path().' && php artisan schedule:run  (class days close, inactive students)');
    }

    private function checkBackup(bool $prod): void
    {
        if (! \App\Services\Backup\GoogleDrive::configured()) {
            $this->result('warn', 'Backup to Google Drive', 'not set: GOOGLE_DRIVE_CLIENT_ID, _CLIENT_SECRET, _REFRESH_TOKEN, _FOLDER_ID');

            return;
        }

        $dump = config('services.backup.mysqldump') ?: 'mysqldump';
        $has = \Illuminate\Support\Facades\Process::run([$dump, '--version'])->successful();
        if (! $has) {
            $this->result($prod ? 'fail' : 'warn', 'Backup to Google Drive', "{$dump} not found (install the MySQL client)");

            return;
        }

        $last = \App\Models\BackupLog::query()->latest('id')->first();
        $ok = \App\Models\BackupLog::query()->where('status', 'success')->latest('id')->first();

        if (! $last) {
            $this->result('warn', 'Backup to Google Drive', 'none yet: run  php artisan nexora:backup');
        } elseif ($last->status === 'failed') {
            $this->result('fail', 'Backup to Google Drive', 'last one failed: '.mb_substr((string) $last->message, 0, 150));
        } elseif ($ok && $ok->created_at->gt(now()->subHours(26))) {
            $this->result('ok', 'Backup to Google Drive', $ok->file_name.' · '.round($ok->size / 1048576, 1).' MB · '.$ok->created_at->diffForHumans());
        } else {
            $this->result('warn', 'Backup to Google Drive', 'last good backup '.($ok ? $ok->created_at->diffForHumans() : 'never').' (it runs at 02:15)');
        }
    }

    // ------------------------------------------------------------------ deploy

    private function deploy(): void
    {
        foreach ([['migrate', ['--force' => true]], ['optimize:clear', []], ['optimize', []]] as [$command, $args]) {
            try {
                $code = Artisan::call($command, $args);
                $this->result($code === 0 ? 'ok' : 'fail', 'php artisan '.$command, $code === 0 ? '' : Str::limit(trim(Artisan::output()), 150));
            } catch (Throwable $e) {
                $this->result('fail', 'php artisan '.$command, Str::limit($e->getMessage(), 150));
            }
        }
    }

    // ------------------------------------------------------------------ website

    private function checkWebsite(): void
    {
        $url = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        if (! $this->option('url') && (str_contains($url, 'localhost') || str_contains($url, '127.0.0.1'))) {
            $this->result('warn', 'Website over the internet', "skipped for {$url} (use --url=https://your-domain)");

            return;
        }

        $http = fn () => Http::timeout(15)->withOptions(['allow_redirects' => false])->withHeaders(['User-Agent' => 'NexoraDeployCheck']);
        foreach (['/up' => 'Health', '/login' => 'Login page', '/privacy' => 'Privacy policy', '/delete-account' => 'Delete account page'] as $path => $name) {
            try {
                $res = $http()->get($url.$path);
                $this->result($res->successful() ? 'ok' : 'fail', $name.' '.$path, 'HTTP '.$res->status());
                if ($path === '/login' && $res->successful()) {
                    $headers = ['X-Frame-Options', 'X-Content-Type-Options'];
                    $missing = array_filter($headers, fn ($h) => ! $res->header($h));
                    $this->result($missing ? 'warn' : 'ok', 'Security headers', $missing ? 'missing: '.implode(', ', $missing) : '');
                    if (str_starts_with($url, 'https://')) {
                        $this->result($res->header('Strict-Transport-Security') ? 'ok' : 'warn', 'HTTPS only (HSTS)');
                    }
                    if (preg_match('~/build/assets/[^"]+\.css~', $res->body(), $m)) {
                        $css = $http()->get($url.$m[0]);
                        $this->result($css->successful() ? 'ok' : 'fail', 'Styles load', 'HTTP '.$css->status());
                    }
                }
            } catch (Throwable $e) {
                $this->result('fail', $name.' '.$path, Str::limit($e->getMessage(), 120));
            }
        }

        if (str_starts_with($url, 'https://')) {
            try {
                $res = $http()->get('http://'.Str::after($url, 'https://').'/login');
                $to = (string) $res->header('Location');
                $this->result($res->status() >= 300 && $res->status() < 400 && str_starts_with($to, 'https://') ? 'ok' : 'warn',
                    'http:// goes to https://', 'HTTP '.$res->status().($to ? ' -> '.$to : ''));
            } catch (Throwable $e) {
                $this->result('warn', 'http:// goes to https://', Str::limit($e->getMessage(), 100));
            }
        }
    }

    /** Opens every tutor page (and report) as a real tutor, inside this server */
    private function checkPages(): void
    {
        $user = User::query()->where('role', 'owner')->where('is_super_admin', false)
            ->whereIn('tenant_id', Tenant::query()->where('status', 'approved')->select('id'))
            ->orderBy('id')->first();
        if (! $user) {
            $this->result('warn', 'Tutor pages', 'no approved tutor yet: approve one in /admin, then run this again');

            return;
        }

        $tenant = $user->tenant_id;
        $first = fn (string $table) => DB::table($table)->where('tenant_id', $tenant)->value('id');
        $month = now(config('services.nexora.timezone', 'Asia/Colombo'))->format('Y-m');
        $pages = ['/dashboard', '/attendance', '/payments', '/schedule', '/schedule?view=list', '/classes', '/classes/create', '/students',
            '/students/create', '/add-to-class', '/cards/replace', '/cards/report', '/admissions', '/expenses', '/receipts',
            '/unpaid-admissions', '/settings', '/profile', '/sms-sender',
            '/reports/class?month='.$month, '/reports/summary?month='.$month, '/reports/daily-attendance', '/reports/income?month='.$month,
            '/reports/daily-income', '/reports/dues', '/reports/students'];
        if ($id = $first('students')) {
            array_push($pages, "/students/{$id}", "/students/{$id}/edit", "/students/{$id}/classes", "/payments?student={$id}");
        }
        if ($id = $first('tutor_classes')) {
            $pages[] = "/classes/{$id}";
        }
        if ($id = $first('receipts')) {
            $pages[] = "/receipts/{$id}";
        }

        $kernel = app(HttpKernel::class);
        $failed = [];
        foreach ($pages as $page) {
            try {
                app('auth')->forgetGuards();
                app('auth')->guard('web')->setUser($user);
                $response = $kernel->handle(Request::create($page, 'GET'));
                if ($response->getStatusCode() >= 400) {
                    $failed[] = $page.' ('.$response->getStatusCode().')';
                }
            } catch (Throwable $e) {
                $failed[] = $page.' ('.Str::limit($e->getMessage(), 60).')';
            }
        }
        app('auth')->forgetGuards();

        $this->result($failed ? 'fail' : 'ok', count($pages).' pages opened as '.($user->tenant?->name ?? 'a tutor'),
            $failed ? 'errors: '.implode(', ', $failed).' (see storage/logs)' : 'no errors');
    }

    // ------------------------------------------------------------------ output

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("<fg=cyan;options=bold>{$title}</>");
    }

    private function result(string $state, string $what, string $detail = ''): void
    {
        $this->rows[] = [$state, $what, $detail];
        $mark = ['ok' => '<fg=green>✔</>', 'warn' => '<fg=yellow>⚠</>', 'fail' => '<fg=red>✘</>'][$state];
        $this->line("  {$mark} {$what}".($detail !== '' ? "  <fg=gray>{$detail}</>" : ''));
    }

    private function summary(): int
    {
        $count = fn ($s) => count(array_filter($this->rows, fn ($r) => $r[0] === $s));
        $this->newLine();
        $line = sprintf('%d ok · %d to look at · %d to fix', $count('ok'), $count('warn'), $count('fail'));
        if ($count('fail')) {
            $this->error(" Not ready: {$line} ");

            return self::FAILURE;
        }
        $count('warn') ? $this->warn(" Ready, but look at the ⚠ lines: {$line} ") : $this->info(" Ready for production: {$line} ");

        return self::SUCCESS;
    }
}
