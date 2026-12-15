<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use ZipArchive;

/** mysqldump of the whole database, zipped (like the old Nexora system) */
class DatabaseDump
{
    public function dir(): string
    {
        return storage_path('app/backup-temp');
    }

    /** @return string path of the zip */
    public function make(): string
    {
        $name = config('services.backup.connection') ?: config('database.default');
        $db = config("database.connections.{$name}");

        if (! in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Backups need MySQL (the database is {$db['driver']}).");
        }

        File::ensureDirectoryExists($this->dir());
        $this->removeOldLocal();

        // Sri Lanka time in the name
        $file = 'nexora-tutor-'.now(config('services.nexora.timezone', 'Asia/Colombo'))->format('Y-m-d_H-i');
        $sql = $this->dir()."/{$file}.sql";
        $zip = $this->dir()."/{$file}.zip";

        // The password goes in MYSQL_PWD, so it is never in the process list
        $result = Process::timeout(900)->env(['MYSQL_PWD' => (string) $db['password']])->run([
            config('services.backup.mysqldump') ?: 'mysqldump',
            '--host='.$db['host'],
            '--port='.($db['port'] ?: 3306),
            '--user='.$db['username'],
            '--single-transaction',     // a consistent copy without locking the tables
            '--quick',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--result-file='.$sql,
            $db['database'],
        ]);

        if (! $result->successful()) {
            File::delete($sql);
            throw new RuntimeException('mysqldump failed: '.trim($result->errorOutput() ?: $result->output()));
        }

        if (! is_file($sql) || filesize($sql) === 0) {
            File::delete($sql);
            throw new RuntimeException('mysqldump made an empty file.');
        }

        $archive = new ZipArchive;
        if ($archive->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not make the zip file.');
        }
        $archive->addFile($sql, basename($sql));
        $archive->close();
        File::delete($sql);

        if (! is_file($zip) || filesize($zip) === 0) {
            throw new RuntimeException('The zip file was not made.');
        }

        return $zip;
    }

    /** Zips kept after a failed upload are removed after 7 days */
    private function removeOldLocal(): void
    {
        foreach (File::files($this->dir()) as $file) {
            if ($file->getMTime() < now()->subDays(7)->timestamp) {
                File::delete($file->getPathname());
            }
        }
    }
}
