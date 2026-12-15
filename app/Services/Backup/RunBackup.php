<?php

namespace App\Services\Backup;

use App\Models\BackupLog;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Dump → zip → Google Drive → remove old ones. Every run is a backup_logs row. */
class RunBackup
{
    public function __construct(private DatabaseDump $dump, private GoogleDrive $drive) {}

    public function run(): BackupLog
    {
        $log = BackupLog::create(['status' => 'pending', 'started_at' => now(), 'message' => 'Started']);
        $zip = null;

        try {
            if (! GoogleDrive::configured()) {
                throw new \RuntimeException('Google Drive is not set: GOOGLE_DRIVE_CLIENT_ID, _CLIENT_SECRET, _REFRESH_TOKEN, _FOLDER_ID');
            }

            $zip = $this->dump->make();
            $name = basename($zip);
            $size = filesize($zip);
            $id = $this->drive->upload($zip, $name);
            File::delete($zip);

            // Old ones go only after today's copy is safely on Drive
            $removed = 0;
            $note = '';
            try {
                $removed = $this->drive->removeOlderThan(max(1, (int) config('services.backup.keep_days', 30)));
            } catch (Throwable $e) {
                $note = ' (old ones not removed: '.$e->getMessage().')';
            }

            $log->update([
                'status' => 'success', 'file_name' => $name, 'size' => $size, 'drive_file_id' => $id,
                'removed' => $removed, 'message' => 'Uploaded to Google Drive'.$note, 'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('Database backup failed', ['error' => $e->getMessage()]);

            // A zip that could not be uploaded stays on the server (removed after 7 days)
            $kept = $zip && is_file($zip) ? ' Kept on the server: '.$zip : '';
            $log->update([
                'status' => 'failed', 'file_name' => $zip ? basename($zip) : null,
                'message' => mb_substr($e->getMessage().$kept, 0, 2000), 'completed_at' => now(),
            ]);
            $this->alert($log);
        }

        return $log;
    }

    private function alert(BackupLog $log): void
    {
        $to = config('services.nexora.admin_email');
        if (! $to) {
            return;
        }

        try {
            Mail::raw(
                "The Nexora Tutor database backup failed.\n\nTime: {$log->started_at}\nServer: ".config('app.url')."\n\n{$log->message}\n\nRun it again: php artisan nexora:backup",
                fn ($m) => $m->to($to)->subject('Nexora Tutor: database backup FAILED')
            );
        } catch (Throwable $e) {
            Log::warning('Backup alert email failed', ['error' => $e->getMessage()]);
        }
    }
}
