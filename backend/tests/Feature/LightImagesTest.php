<?php

use App\Filament\Resources\Brands\Pages\CreateBrand;
use App\Models\Brand;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\LightImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('public'));

/** A PNG with a transparent corner and a red middle. */
function transparentPng(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, intdiv($width, 4), intdiv($height, 4), intdiv($width * 3, 4), intdiv($height * 3, 4), imagecolorallocate($image, 200, 0, 0));
    $path = tempnam(sys_get_temp_dir(), 'png');
    imagepng($image, $path);

    return $path;
}

it('keeps a large and a small light copy, with the transparent background', function () {
    $path = LightImages::store(new UploadedFile(transparentPng(1600, 800), 'BN-1.png', test: true), 'products');
    $disk = Storage::disk('public');

    expect($path)->toStartWith('products/')->toEndWith('.lg.webp')->and($disk->allFiles())->toHaveCount(2);

    [$width, $height, $type] = getimagesize($disk->path($path));
    expect([$width, $height, $type])->toBe([1200, 600, IMAGETYPE_WEBP]);
    expect(array_slice(getimagesize($disk->path(LightImages::small($path))), 0, 2))->toBe([480, 240]);

    $small = imagecreatefromwebp($disk->path(LightImages::small($path)));
    expect(imagecolorsforindex($small, imagecolorat($small, 2, 2))['alpha'])->toBe(127)
        ->and(imagecolorsforindex($small, imagecolorat($small, 240, 120))['alpha'])->toBe(0);
});

it('never enlarges a small photo', function () {
    $path = LightImages::store(new UploadedFile(transparentPng(300, 100), 'a.png', test: true), 'products');

    expect(array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 2))->toBe([300, 100]);
});

it('turns a sideways phone photo upright', function () {
    $image = imagecreatetruecolor(400, 200);
    $file = tempnam(sys_get_temp_dir(), 'jpg');
    imagejpeg($image, $file);
    // The camera's note «turn me a quarter», written the way phones write it.
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
    $jpeg = file_get_contents($file);
    file_put_contents($file, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));

    $path = LightImages::store(new UploadedFile($file, 'a.jpg', test: true), 'products');

    expect(array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 2))->toBe([200, 400]);
})->skip(! function_exists('exif_read_data'), 'needs ext-exif');

it('stores a photo it cannot open as it came', function () {
    $file = UploadedFile::fake()->createWithContent('broken.png', 'not an image');
    $path = LightImages::store($file, 'products');

    expect($path)->not->toEndWith('.lg.webp')->and(Storage::disk('public')->get($path))->toBe('not an image')->and(LightImages::small($path))->toBe($path);
});

it('gives the app the small copy for lists', function () {
    $variant = ProductVariant::factory()->create(['image_path' => 'products/x.lg.webp']);

    $this->getJson('/api/v1/products')->assertOk()
        ->assertJsonPath('data.0.image_url', fn (string $url): bool => str_ends_with($url, '/storage/products/x.lg.webp'))
        ->assertJsonPath('data.0.thumb_url', fn (string $url): bool => str_ends_with($url, '/storage/products/x.sm.webp'));

    $variant->update(['image_path' => 'products/old.png']);
    $this->getJson('/api/v1/products')->assertJsonPath('data.0.thumb_url', fn (string $url): bool => str_ends_with($url, '/storage/products/old.png'));
});

it('shrinks older photos once, moving every color that shares one', function () {
    $disk = Storage::disk('public');
    $disk->put('products/old.png', file_get_contents(transparentPng(900, 450)));
    [$a, $b] = ProductVariant::factory()->count(2)->create(['image_path' => 'products/old.png'])->all();
    $missing = ProductVariant::factory()->create(['image_path' => 'products/gone.png']);

    $this->artisan('bana:shrink-images')->assertSuccessful();
    $path = $a->refresh()->image_path;

    expect($path)->toEndWith('.lg.webp')->and($b->refresh()->image_path)->toBe($path)
        ->and($missing->refresh()->image_path)->toBe('products/gone.png')
        ->and($disk->allFiles())->toHaveCount(2);

    $this->artisan('bana:shrink-images')->assertSuccessful();
    expect($a->refresh()->image_path)->toBe($path);

    LightImages::delete([$path]);
    expect($disk->allFiles())->toBe([]);
});

it('shrinks a photo uploaded in a dashboard form', function () {
    Livewire::actingAs(User::factory()->create(), 'web')->test(CreateBrand::class)
        ->fillForm(['name' => 'Test', 'slug' => 'test', 'sort_order' => 0, 'logo_path' => UploadedFile::fake()->image('logo.png', 2000, 1000)])
        ->call('create')->assertHasNoFormErrors();

    $path = Brand::sole()->logo_path;
    expect($path)->toStartWith('brands/')->toEndWith('.lg.webp');
    Storage::disk('public')->assertExists([$path, LightImages::small($path)]);
});
