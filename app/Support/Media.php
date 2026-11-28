<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Single entry point for uploaded media (images, logos, avatars).
 *
 * Uses the disk named by MEDIA_DISK: "public" locally, "s3" in production.
 * Every stored file name is a fresh UUID, so files are immutable and can be
 * cached by browsers and CDNs for a year.
 */
class Media
{
    public static function diskName(): string
    {
        return config('foundation.media_disk', 'public');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(static::diskName());
    }

    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : static::fileUrl($path);
    }

    /**
     * Public URL of a stored file. When media lives on S3 but the file was
     * stored before the switch (it still exists on the local public disk,
     * e.g. the images the site was built with), the local copy is served,
     * so older content keeps working without being copied to the bucket.
     * The check is a local file stat, so it costs no S3 request.
     */
    public static function fileUrl(string $path): string
    {
        if (static::diskName() !== 'public' && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->url($path);
        }

        return static::disk()->url($path);
    }

    public static function put(string $path, string $contents): void
    {
        static::disk()->put($path, $contents, ['CacheControl' => 'public, max-age=31536000, immutable']);
    }
}
