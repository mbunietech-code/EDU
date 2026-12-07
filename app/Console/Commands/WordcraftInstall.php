<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/** Puts the official WordCraft web build into public/vendor/wordcraft, after checking its SHA-256. */
class WordcraftInstall extends Command
{
    protected $signature = 'wordcraft:install {--from= : Use a zip you already downloaded instead of fetching it} {--force : Replace an existing install}';

    protected $description = 'Install the pinned official WordCraft web build (verified by checksum)';

    public function handle(): int
    {
        $dir = (string) config('wordcraft.dir');
        $version = (string) config('wordcraft.version');

        if (is_file($dir.'/index.html') && ! $this->option('force')) {
            $this->info("WordCraft is already installed in {$dir}. Use --force to replace it.");

            return self::SUCCESS;
        }

        $zip = (string) $this->option('from');
        $temp = null;
        if ($zip === '') {
            $temp = storage_path('app/wordcraft-'.$version.'.zip');
            $this->info('Downloading the official release (about 42 MB)...');
            $response = Http::timeout(600)->withOptions(['sink' => $temp])->get((string) config('wordcraft.url'));
            if (! $response->successful()) {
                @unlink($temp);
                $this->error('Download failed: HTTP '.$response->status());

                return self::FAILURE;
            }
            $zip = $temp;
        }

        if (! is_file($zip)) {
            $this->error("File not found: {$zip}");

            return self::FAILURE;
        }

        $hash = hash_file('sha256', $zip);
        if (! hash_equals((string) config('wordcraft.sha256'), $hash)) {
            $this->error("Checksum does not match the pinned release, nothing was installed.\nExpected ".config('wordcraft.sha256')."\nGot      {$hash}");
            $temp && @unlink($temp);

            return self::FAILURE;
        }
        $this->info('Checksum matches the official release.');

        $za = new ZipArchive;
        if ($za->open($zip) !== true) {
            $this->error('The zip cannot be opened.');

            return self::FAILURE;
        }

        $staging = $dir.'.tmp';
        File::deleteDirectory($staging);
        File::ensureDirectoryExists($staging);
        $prefix = 'wordcraft-web-'.$version.'/';
        $count = 0;

        for ($i = 0; $i < $za->numFiles; $i++) {
            $name = $za->getNameIndex($i);
            // Only files under the release folder, and never a path that climbs out of it.
            if (! str_starts_with($name, $prefix) || str_ends_with($name, '/') || str_contains($name, '..') || str_contains($name, '\\')) {
                continue;
            }
            $relative = substr($name, strlen($prefix));
            $target = $staging.'/'.$relative;
            File::ensureDirectoryExists(dirname($target));
            $in = $za->getStream($name);
            $out = fopen($target, 'wb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            $count++;
        }
        $za->close();

        if (! is_file($staging.'/index.html')) {
            File::deleteDirectory($staging);
            $this->error('The release has no index.html; nothing was installed.');

            return self::FAILURE;
        }

        $this->precompress($staging);

        File::deleteDirectory($dir);
        rename($staging, $dir);
        file_put_contents($dir.'/.installed', json_encode(['version' => $version, 'sha256' => $hash, 'at' => now()->toIso8601String()]));
        $temp && @unlink($temp);

        $this->info("Installed WordCraft {$version}: {$count} files in {$dir}");

        return self::SUCCESS;
    }

    /**
     * The editor's WebAssembly file is over 100 MB and many servers send it uncompressed.
     * Keep a gzip copy next to it and let .htaccess hand that to browsers that accept it:
     * about a third of the download, and nothing changes for browsers that do not.
     */
    private function precompress(string $dir): void
    {
        foreach (glob($dir.'/*.wasm') ?: [] as $wasm) {
            $in = fopen($wasm, 'rb');
            $out = gzopen($wasm.'.gz', 'wb9');
            if (! $in || ! $out) {
                $this->warn('Could not make a compressed copy; the editor still works, only the first load is bigger.');

                return;
            }
            while (! feof($in)) {
                gzwrite($out, (string) fread($in, 1 << 20));
            }
            fclose($in);
            gzclose($out);
        }

        $rules = <<<'HT'


# Serve the pre-compressed WebAssembly file to browsers that accept gzip (added by wordcraft:install).
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteCond %{HTTP:Accept-Encoding} gzip
  RewriteCond %{REQUEST_FILENAME}.gz -f
  RewriteRule ^(.+)\.wasm$ $1.wasm.gz [L,E=no-gzip:1]
</IfModule>
<FilesMatch "\.wasm\.gz$">
  ForceType application/wasm
  <IfModule mod_headers.c>
    Header set Content-Encoding gzip
    Header append Vary Accept-Encoding
    Header set Cache-Control "public, max-age=31536000, immutable"
  </IfModule>
</FilesMatch>
HT;
        file_put_contents($dir.'/.htaccess', $rules, FILE_APPEND);
    }
}
