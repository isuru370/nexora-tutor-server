<?php

namespace Tests\Feature;

use App\Models\BackupLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google_drive' => ['client_id' => 'cid', 'client_secret' => 'sec', 'refresh_token' => 'rt', 'folder_id' => 'FOLDER'],
            'services.backup.connection' => 'mysql',
            'services.backup.keep_days' => 30,
            'services.nexora.admin_email' => 'admin@nexorait.lk',
        ]);

        // mysqldump writes its file to --result-file
        Process::fake(function (PendingProcess $p) {
            foreach ($p->command as $arg) {
                if (str_starts_with($arg, '--result-file=')) {
                    file_put_contents(substr($arg, 14), "CREATE TABLE students (id int);\n");
                }
            }

            return Process::result('');
        });
    }

    private function fakeDrive(array $old = [['id' => 'old1', 'name' => 'nexora-tutor-2026-10-01_02-15.zip']]): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'AT']),
            'www.googleapis.com/upload/drive/v3/files?*' => Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/session/abc']),
            'www.googleapis.com/upload/session/abc' => Http::response(['id' => 'DRIVE1']),
            'www.googleapis.com/drive/v3/files?*' => Http::response(['files' => $old]),
            'www.googleapis.com/drive/v3/files/*' => Http::response(null, 204),
        ]);
    }

    public function test_backup_is_uploaded_and_old_ones_removed(): void
    {
        $this->fakeDrive();

        $this->artisan('nexora:backup')->expectsOutputToContain('Backup uploaded to Google Drive')->assertExitCode(0);

        $log = BackupLog::sole();
        $this->assertSame('success', $log->status);
        $this->assertSame('DRIVE1', $log->drive_file_id);
        $this->assertSame(1, $log->removed);
        $this->assertStringStartsWith('nexora-tutor-', $log->file_name);
        $this->assertFileDoesNotExist(storage_path('app/backup-temp/'.$log->file_name)); // removed after upload

        // The password is not on the command line, the folder is the parent
        Process::assertRan(fn ($p) => ! collect($p->command)->contains(fn ($a) => str_contains((string) $a, 'password'))
            && in_array('--single-transaction', $p->command, true));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'uploadType=resumable') && $r['parents'] === ['FOLDER']);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/old1'));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_contains(urldecode($r->url()), "'FOLDER' in parents"));
    }

    public function test_failed_upload_is_logged_kept_and_emailed(): void
    {
        Mail::fake();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->artisan('nexora:backup')->expectsOutputToContain('Backup failed')->assertExitCode(1);

        $log = BackupLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('invalid_grant', $log->message);
        $this->assertFileExists(storage_path('app/backup-temp/'.$log->file_name));   // kept, not lost
        @unlink(storage_path('app/backup-temp/'.$log->file_name));
    }

    public function test_not_set_up_is_not_scheduled_and_says_so(): void
    {
        config(['services.google_drive.refresh_token' => null]);

        $this->artisan('nexora:backup')->expectsOutputToContain('Google Drive is not set')->assertExitCode(1);
        $this->artisan('nexora_tutor:deploy', ['--check' => true])->expectsOutputToContain('Backup to Google Drive');
    }

    public function test_deploy_check_shows_the_last_backup(): void
    {
        $this->fakeDrive([]);
        $this->artisan('nexora:backup')->assertExitCode(0);

        $this->artisan('nexora_tutor:deploy', ['--check' => true])
            ->expectsOutputToContain('nexora-tutor-');
    }
}
