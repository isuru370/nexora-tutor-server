<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A print page (HTML with its styles inside) -> a real PDF, made by Chrome
 * without a window ("headless"). Page size and margins come from the page's
 * own @page rule, so the PDF looks like "Print -> Save as PDF".
 *
 * Chrome is found by itself (Windows: Chrome or Edge; Linux: google-chrome /
 * chromium), or set CHROME_PATH in .env.
 */
class HtmlPdf
{
    private const PLACES = [
        'C:\Program Files\Google\Chrome\Application\chrome.exe',
        'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
        'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
        'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
        '/usr/bin/google-chrome',
        '/usr/bin/google-chrome-stable',
        '/usr/bin/chromium',
        '/usr/bin/chromium-browser',
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    ];

    public static function chrome(): ?string
    {
        $set = config('services.nexora.chrome_path');
        if ($set) {
            return is_file($set) ? $set : null;
        }
        foreach (self::PLACES as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /** @return string the PDF bytes */
    public static function make(string $html): string
    {
        $chrome = self::chrome();
        if (! $chrome) {
            throw new RuntimeException('PDF is not set up on the server (Chrome was not found). Set CHROME_PATH in .env.');
        }

        $dir = storage_path('app/pdf-'.Str::random(12));
        File::ensureDirectoryExists($dir);
        $in = $dir.DIRECTORY_SEPARATOR.'page.html';
        $out = $dir.DIRECTORY_SEPARATOR.'page.pdf';
        File::put($in, $html);

        try {
            // HOME: Chrome writes a little there; the web user's home may be read-only
            $result = Process::timeout(60)->env(['HOME' => $dir])->run([
                $chrome,
                '--headless=new',
                '--disable-gpu',
                '--no-sandbox',
                '--no-first-run',
                '--disable-extensions',
                '--disable-background-networking',
                '--disable-component-update',
                '--disable-sync',
                '--no-default-browser-check',
                '--metrics-recording-only',
                '--no-pdf-header-footer',
                '--user-data-dir='.$dir.DIRECTORY_SEPARATOR.'profile',
                '--print-to-pdf='.$out,
                'file:///'.ltrim(str_replace('\\', '/', $in), '/'),
            ]);

            if (! is_file($out) || filesize($out) === 0) {
                throw new RuntimeException('The PDF could not be made. '.trim(Str::limit($result->errorOutput(), 300)));
            }

            return File::get($out);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
