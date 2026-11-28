<?php

namespace App\Support\Concerns;

/** Shared validation rules for admin image (and gallery video) uploads. */
trait HandlesImageUpload
{
    protected function imageRule(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'image',
            'mimes:'.implode(',', config('foundation.uploads.image_mimes')),
            'max:'.config('foundation.uploads.image_max_kb'),
            'dimensions:max_width=8000,max_height=8000',
        ];
    }

    protected function videoRule(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            'mimetypes:'.implode(',', config('foundation.uploads.video_mime_types')),
            'max:'.config('foundation.uploads.video_max_kb'),
        ];
    }

    /** Whether an upload is a video, judged by its detected (not client) MIME type. */
    protected function isVideoUpload($file): bool
    {
        return $file && in_array((string) $file->getMimeType(), config('foundation.uploads.video_mime_types'), true);
    }
}
