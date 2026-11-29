<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Paket konten interaktif H5P (.h5p = zip berisi h5p.json, content/ dan library JS).
 * Dibongkar ke disk public supaya bisa diputar h5p-standalone di /h5p/{materi}.
 */
class H5pPackage
{
    /** Ekstensi yang diizinkan H5P core (h5p-php-library); selain ini dilewati, termasuk .php/.html. */
    public const ALLOWED_EXTENSIONS = [
        'json', 'png', 'jpg', 'jpeg', 'gif', 'bmp', 'tif', 'tiff', 'svg', 'eot', 'ttf', 'woff', 'woff2', 'otf',
        'webm', 'mp4', 'ogg', 'mp3', 'm4a', 'wav', 'txt', 'pdf', 'rtf', 'doc', 'docx', 'xls', 'xlsx', 'ppt',
        'pptx', 'odt', 'ods', 'odp', 'xml', 'csv', 'diff', 'patch', 'md', 'textile', 'vtt', 'webvtt', 'js', 'css',
    ];

    public const MAX_UNPACKED_BYTES = 300 * 1024 * 1024;

    /**
     * Cek isi paket tanpa membongkar. Mengembalikan info h5p.json.
     *
     * @return array{title: string, main: string}
     */
    public static function inspect(string $zipPath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File bukan paket H5P yang valid (bukan zip).');
        }
        try {
            $meta = json_decode((string) $zip->getFromName('h5p.json'), true);
            if (! is_array($meta) || empty($meta['mainLibrary'])) {
                throw new RuntimeException('Paket H5P tidak punya h5p.json yang valid.');
            }
            if ($zip->locateName('content/content.json') === false) {
                throw new RuntimeException('Paket H5P tidak punya content/content.json.');
            }
            $main = collect($meta['preloadedDependencies'] ?? [])->firstWhere('machineName', $meta['mainLibrary']);
            if ($main && $zip->locateName("{$main['machineName']}-{$main['majorVersion']}.{$main['minorVersion']}/library.json") === false) {
                throw new RuntimeException("Library {$meta['mainLibrary']} tidak ikut di dalam paket. "
                    .'Ekspor ulang dari Lumi atau h5p.org dengan library disertakan.');
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += $zip->statIndex($i)['size'];
            }
            if ($total > self::MAX_UNPACKED_BYTES) {
                throw new RuntimeException('Isi paket H5P terlalu besar (lebih dari 300 MB setelah dibongkar).');
            }

            return ['title' => (string) ($meta['title'] ?? ''), 'main' => (string) $meta['mainLibrary']];
        } finally {
            $zip->close();
        }
    }

    /**
     * Bongkar ke storage/app/public/h5p/<acak>/ dan kembalikan folder relatif disk public.
     *
     * @return array{dir: string, title: string, main: string}
     */
    public static function extract(string $zipPath): array
    {
        $info = self::inspect($zipPath);
        $dir = 'h5p/'.Str::random(24);
        $disk = Storage::disk('public');
        $zip = new ZipArchive;
        $zip->open($zipPath);
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', $zip->getNameIndex($i));
                if (str_ends_with($name, '/') || ! self::isSafePath($name)) {
                    continue;
                }
                if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::ALLOWED_EXTENSIONS, true)) {
                    continue;
                }
                $disk->put("$dir/$name", $zip->getFromIndex($i));
            }
        } catch (\Throwable $e) {
            $disk->deleteDirectory($dir);
            throw $e;
        } finally {
            $zip->close();
        }

        return ['dir' => $dir, ...$info];
    }

    /** Tolak path absolut dan yang keluar folder (zip slip). */
    private static function isSafePath(string $name): bool
    {
        if ($name === '' || str_starts_with($name, '/') || preg_match('/^[a-zA-Z]:/', $name)) {
            return false;
        }

        return ! in_array('..', explode('/', $name), true);
    }
}
