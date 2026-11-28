<?php

use App\Enums\Role;
use App\Livewire\Admin\Gallery\Images;
use App\Models\GalleryImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    config(['foundation.media_disk' => 's3']);
    Storage::fake('s3');
    Storage::fake('public');
    actingAsRole(Role::ContentEditor);
});

it('saves gallery photos and their variants to S3 when MEDIA_DISK is s3', function () {
    Livewire::test(Images::class)
        ->set('photo', UploadedFile::fake()->image('photo.jpg', 1200, 800))
        ->call('storePhoto');

    $photo = GalleryImage::sole();

    Storage::disk('s3')->assertExists([$photo->path, ...array_values($photo->variants)]);
    Storage::disk('public')->assertMissing($photo->path);
});

it('saves gallery videos to S3 when MEDIA_DISK is s3', function () {
    $mp4 = UploadedFile::fake()->createWithContent('clip.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 2048));

    Livewire::test(Images::class)
        ->set('photo', $mp4)
        ->call('storePhoto');

    $video = GalleryImage::sole();

    expect($video->type)->toBe('video');
    Storage::disk('s3')->assertExists($video->path);
    Storage::disk('public')->assertMissing($video->path);
});

it('deletes gallery files from S3', function () {
    Livewire::test(Images::class)
        ->set('photo', UploadedFile::fake()->image('photo.jpg', 800, 600))
        ->call('storePhoto');

    $photo = GalleryImage::sole();

    Livewire::test(Images::class)->call('delete', $photo->id);

    Storage::disk('s3')->assertMissing($photo->path);
});

it('copies existing local media to S3 once', function () {
    Storage::disk('public')->put('pages/2026/11/hero.webp', 'hero');
    Storage::disk('public')->put('livewire-tmp/partial.tmp', 'tmp');

    $this->artisan('media:copy-to-s3')->assertSuccessful();
    $this->artisan('media:copy-to-s3')->expectsOutputToContain('Copied 0 file(s), 1 already on the destination')->assertSuccessful();

    Storage::disk('s3')->assertExists('pages/2026/11/hero.webp');
    Storage::disk('s3')->assertMissing('livewire-tmp/partial.tmp');
});
