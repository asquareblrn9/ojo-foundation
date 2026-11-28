<?php

use Illuminate\Support\Facades\Storage;

it('serves public media files without the storage symlink', function () {
    Storage::fake('public');
    Storage::disk('public')->put('pages/2026/11/photo.webp', 'image-bytes');

    $response = $this->get('/storage/pages/2026/11/photo.webp');

    $response->assertOk();
    expect($response->streamedContent())->toBe('image-bytes');
    expect($response->headers->get('Cache-Control'))->toContain('immutable');
});

it('returns 404 for missing files', function () {
    Storage::fake('public');

    $this->get('/storage/pages/missing.webp')->assertNotFound();
});

it('does not allow escaping the public disk', function () {
    Storage::fake('public');

    $this->get('/storage/../../.env')->assertNotFound();
    $this->get('/storage/..%2F..%2F.env')->assertNotFound();
});

it('does not start a session for media requests', function () {
    Storage::fake('public');
    Storage::disk('public')->put('brand/logo.png', 'png');

    $this->get('/storage/brand/logo.png')->assertCookieMissing(config('session.cookie'));
});
