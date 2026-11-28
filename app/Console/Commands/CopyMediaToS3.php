<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One-off migration of existing uploads (gallery, pages, posts, programmes,
 * branding) from the local public disk to S3, so their stored paths keep
 * working after MEDIA_DISK is switched to "s3". Files already in the bucket
 * are skipped, so it is safe to run more than once.
 */
#[Signature('media:copy-to-s3 {--from=public : Source disk} {--to=s3 : Destination disk} {--dry-run : List what would be copied}')]
#[Description('Copy existing media files from the local public disk to S3')]
class CopyMediaToS3 extends Command
{
    public function handle(): int
    {
        $from = Storage::disk($this->option('from'));
        $to = Storage::disk($this->option('to'));

        $files = collect($from->allFiles())
            ->reject(fn (string $path) => Str::startsWith($path, 'livewire-tmp/') || in_array(basename($path), ['.gitignore', '.DS_Store'], true));

        $copied = $skipped = 0;

        foreach ($files as $path) {
            if ($to->exists($path)) {
                $skipped++;

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("would copy {$path}");
            } else {
                $to->writeStream($path, $from->readStream($path), [
                    'CacheControl' => 'public, max-age=31536000, immutable',
                    'ContentType' => $from->mimeType($path) ?: 'application/octet-stream',
                ]);
                $this->line("copied {$path}");
            }

            $copied++;
        }

        $this->info(($this->option('dry-run') ? 'Would copy' : 'Copied')." {$copied} file(s), {$skipped} already on the destination.");

        return self::SUCCESS;
    }
}
