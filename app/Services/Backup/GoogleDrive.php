<?php

namespace App\Services\Backup;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Uploads backups to a Google Drive folder with the OAuth refresh token
 * (the same Google client as the old Nexora system, scope drive.file:
 * it only sees the files it uploaded itself).
 */
class GoogleDrive
{
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';
    private const FILES = 'https://www.googleapis.com/drive/v3/files';

    private ?string $token = null;

    public static function configured(): bool
    {
        $c = config('services.google_drive');

        return filled($c['client_id'] ?? null) && filled($c['client_secret'] ?? null)
            && filled($c['refresh_token'] ?? null) && filled($c['folder_id'] ?? null);
    }

    /** @return string the Drive file id */
    public function upload(string $path, string $name): string
    {
        // Resumable upload: works for big files too (multipart is for ≤ 5 MB)
        $start = Http::withToken($this->token())
            ->withHeaders(['X-Upload-Content-Type' => 'application/zip', 'X-Upload-Content-Length' => (string) filesize($path)])
            ->post(self::UPLOAD.'?uploadType=resumable&fields=id', [
                'name' => $name,
                'parents' => [config('services.google_drive.folder_id')],
            ]);

        $location = $start->header('Location');
        if (! $start->successful() || ! $location) {
            throw new RuntimeException('Drive upload could not start: '.$this->error($start));
        }

        $done = Http::withToken($this->token())->timeout(900)
            ->withBody(Utils::streamFor(fopen($path, 'rb')), 'application/zip')
            ->put($location);

        if (! $done->successful() || ! $done->json('id')) {
            throw new RuntimeException('Drive upload failed: '.$this->error($done));
        }

        return (string) $done->json('id');
    }

    /** Removes our backups in the folder that are older than $days. @return int how many */
    public function removeOlderThan(int $days): int
    {
        $folder = str_replace("'", "\\'", (string) config('services.google_drive.folder_id'));
        $before = now()->subDays($days)->utc()->format('Y-m-d\TH:i:s');
        $removed = 0;
        $page = null;

        do {
            $list = Http::withToken($this->token())->get(self::FILES, array_filter([
                'q' => "'{$folder}' in parents and trashed = false and name contains 'nexora-tutor-' and createdTime < '{$before}'",
                'fields' => 'nextPageToken, files(id, name)',
                'pageSize' => 100,
                'pageToken' => $page,
            ]));

            if (! $list->successful()) {
                throw new RuntimeException('Could not list old backups: '.$this->error($list));
            }

            foreach ($list->json('files', []) as $file) {
                if (Http::withToken($this->token())->delete(self::FILES.'/'.$file['id'])->successful()) {
                    $removed++;
                }
            }

            $page = $list->json('nextPageToken');
        } while ($page);

        return $removed;
    }

    private function token(): string
    {
        if ($this->token) {
            return $this->token;
        }

        $res = Http::asForm()->post(self::TOKEN, [
            'client_id' => config('services.google_drive.client_id'),
            'client_secret' => config('services.google_drive.client_secret'),
            'refresh_token' => config('services.google_drive.refresh_token'),
            'grant_type' => 'refresh_token',
        ]);

        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('Google login failed (refresh token): '.$this->error($res));
        }

        return $this->token = (string) $res->json('access_token');
    }

    private function error($res): string
    {
        return $res->status().' '.($res->json('error.message') ?? $res->json('error_description') ?? $res->json('error') ?? substr($res->body(), 0, 200));
    }
}
