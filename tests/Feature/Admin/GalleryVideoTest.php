<?php

use App\Enums\Role;
use App\Livewire\Admin\Gallery\Images;
use App\Livewire\Public\GalleryGrid;
use App\Models\GalleryAlbum;
use App\Models\GalleryImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Minimal MP4 header so MIME detection sees a real video/mp4 file. */
function fakeMp4(string $name = 'clip.mp4'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 2048));
}

beforeEach(function () {
    Storage::fake('public');
    actingAsRole(Role::ContentEditor);
});

it('uploads a video to the gallery without re-encoding it', function () {
    Livewire::test(Images::class)
        ->set('photo', fakeMp4('Graduation Day.mp4'))
        ->call('storePhoto');

    $video = GalleryImage::sole();

    expect($video->type)->toBe('video')
        ->and($video->mime_type)->toBe('video/mp4')
        ->and($video->path)->toEndWith('.mp4')
        ->and($video->variants)->toBeNull()
        ->and($video->alt)->toBe('Graduation Day');

    Storage::disk('public')->assertExists($video->path);
});

it('still processes photos as webp images', function () {
    Livewire::test(Images::class)
        ->set('photo', UploadedFile::fake()->image('photo.jpg', 1200, 800))
        ->call('storePhoto');

    $photo = GalleryImage::sole();

    expect($photo->type)->toBe('image')
        ->and($photo->path)->toEndWith('.webp')
        ->and($photo->variants)->toHaveKeys(['sm', 'md', 'lg']);
});

it('rejects files that are neither photos nor videos', function () {
    Livewire::test(Images::class)
        ->set('photo', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
        ->call('storePhoto');

    expect(GalleryImage::count())->toBe(0);
});

it('rejects videos over the size limit', function () {
    config(['foundation.uploads.video_max_kb' => 1]);

    Livewire::test(Images::class)
        ->set('photo', fakeMp4())
        ->call('storePhoto');

    expect(GalleryImage::count())->toBe(0);
});

it('never makes a video an album cover', function () {
    $album = GalleryAlbum::factory()->create();
    $video = GalleryImage::factory()->video()->for($album, 'album')->create();

    Livewire::test(Images::class)
        ->call('edit', $video->id)
        ->set('editIsCover', true)
        ->call('saveEdit');

    expect($album->fresh()->cover_image_id)->toBeNull();
});

it('shows videos in the public gallery with a video player in the lightbox', function () {
    GalleryImage::factory()->video()->create(['caption' => 'Outreach highlights']);
    GalleryImage::factory()->create(['caption' => 'Classroom photo']);

    Livewire::test(GalleryGrid::class)
        ->assertSee('Outreach highlights')
        ->assertSee('Classroom photo')
        ->assertSeeHtml('data-type="video"')
        ->assertSeeHtml('<video');
});

it('keeps videos out of the home page photo preview', function () {
    GalleryImage::factory()->video()->create(['caption' => 'Video only']);

    expect(GalleryImage::publiclyVisible()->photos()->count())->toBe(0);
});
