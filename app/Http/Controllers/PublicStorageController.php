<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\PathTraversalDetected;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves files from the "public" disk at /storage/{path}.
 *
 * Normally the web server serves these straight from the public/storage
 * symlink (php artisan storage:link). Shared hosting deployed over FTP
 * can't create that symlink, so requests fall through to Laravel and are
 * answered here instead. Media file names are UUIDs, so they are cached
 * as immutable.
 */
class PublicStorageController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        $disk = Storage::disk('public');

        try {
            abort_unless($disk->fileExists($path), 404);
        } catch (PathTraversalDetected) {
            abort(404);
        }

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            // Neutralise scripts in uploaded SVG/HTML if opened directly
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
