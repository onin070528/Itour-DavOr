<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — establishment photo validation messages, keeping typed
 * form values after a failed photo, protecting existing photos during a
 * failed replacement, and no orphaned files or half-saved establishments.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Every stored photo lands on a fake disk, so leftover files can be counted.
    Storage::fake('local');
});

function storedPhotoFiles(): array
{
    return Storage::disk('local')->allFiles('establishment-images');
}

function photoFormFile(string $strBinary, string $strName, string $strMimeType, int $intError = UPLOAD_ERR_OK): UploadedFile
{
    $strTempPath = tempnam(sys_get_temp_dir(), 'itourphoto');
    file_put_contents($strTempPath, $strBinary);

    return new UploadedFile($strTempPath, $strName, $strMimeType, $intError, true);
}

/**
 * A published photo on the listing, used as the photo being replaced.
 */
function livePhotoFixture(Listing $objListing, User $objUploader): EstablishmentImage
{
    Storage::disk('local')->put("establishment-images/{$objListing->lst_id}/live.jpg", 'live-photo');
    Storage::disk('local')->put("establishment-images/{$objListing->lst_id}/live_thumb.jpg", 'live-thumb');

    return EstablishmentImage::query()->create([
        'lst_id' => $objListing->lst_id,
        'img_path' => "establishment-images/{$objListing->lst_id}/live.jpg",
        'img_thumbnail_path' => "establishment-images/{$objListing->lst_id}/live_thumb.jpg",
        'img_alt_text' => $objListing->lst_name,
        'img_source_role' => ImageSourceRole::Establishment,
        'img_status' => ImageStatus::Published,
        'img_is_cover' => true,
        'img_sort_order' => 1,
        'img_hash' => hash('sha256', 'live-'.uniqid()),
        'img_uploaded_by' => $objUploader->usr_id,
        'img_has_ownership_declared' => true,
    ]);
}

function photoFormMunicipality(): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
}

function photoFormLgu(Municipality $objMunicipality): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => "{$objMunicipality->mun_name} LGU",
        'usr_organization_subtitle' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);
}

/**
 * A complete LGU Add Establishment form with a description, a select, and a checkbox.
 *
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function photoFormEstablishmentPayload(array $arrOverrides = []): array
{
    $objCategory = Category::query()->where('cat_name', 'Accommodation')->firstOrFail();

    return array_merge([
        'name' => "Pilot's View Resort",
        'cat_id' => $objCategory->cat_id,
        'type' => 'Hotel',
        'barangay' => 'Brgy. Dahican',
        'description' => "Hillside rooms with a view of the bay.\nOpen all year.",
        'email' => 'pilots-view@example.test',
        'owner_name' => 'Juan Dela Cruz',
        'contact_office' => 'Front Desk',
        'contact_phone' => '09171234567',
        'opening_time' => '08:00',
        'closing_time' => '17:00',
        'credit' => 'Photo by Ana',
        'ownership_declared' => '1',
    ], $arrOverrides);
}

/**
 * Whether the rendered modal is open (rendered without the "hidden" class).
 */
function isModalOpen(string $strHtml, string $strModalId): bool
{
    preg_match('/<div id="'.preg_quote($strModalId, '/').'"[^>]*class="([^"]*)"/', $strHtml, $arrMatch);

    return isset($arrMatch[1]) && ! str_contains($arrMatch[1], 'hidden');
}

// --- Validation messages ---

test('a valid photo is accepted and stored', function () {
    $objUser = actingAsEstablishment('Valid Photo Resort');

    test()->actingAs($objUser)->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [UploadedFile::fake()->image('beach.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors();

    expect(EstablishmentImage::query()->where('lst_id', $objUser->lst_id)->count())->toBe(1);
    expect(storedPhotoFiles())->toHaveCount(2);
});

test('each rejected photo gets a clear message naming the file, and nothing is stored', function (Closure $fnFile, string $strExpected) {
    config(['establishment_images.max_pixels' => 2000000]);
    $objUser = actingAsEstablishment('Rejected Photo Resort');

    test()->actingAs($objUser)->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [$fnFile()],
        'ownership_declared' => '1',
    ])->assertSessionHasErrors(['photos.0' => $strExpected]);

    expect(EstablishmentImage::query()->where('lst_id', $objUser->lst_id)->count())->toBe(0);
    expect(storedPhotoFiles())->toBe([]);
})->with([
    'too large' => [fn () => UploadedFile::fake()->image('big.jpg', 1600, 1200)->size(6144), 'big.jpg: This photo is too large. Please use a file under 5 MB.'],
    'unsupported format' => [fn () => UploadedFile::fake()->image('beach.gif', 1600, 1200), 'beach.gif: Please use a JPG, PNG, or WebP photo.'],
    'script renamed to .jpg' => [fn () => photoFormFile('<?php echo "x"; ?>', 'evil.jpg', 'image/jpeg'), 'evil.jpg: Please use a JPG, PNG, or WebP photo.'],
    'corrupted image' => [fn () => photoFormFile("\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\x00", 64), 'broken.jpg', 'image/jpeg'), 'broken.jpg: This file is not a readable photo. Please use a different one.'],
    'too small' => [fn () => UploadedFile::fake()->image('small.jpg', 400, 300), 'small.jpg: This photo is 400 × 300 pixels, which is too small. Please use a photo at least 640 × 426 pixels.'],
    'resolution too high' => [fn () => UploadedFile::fake()->image('huge.jpg', 1700, 1300), "huge.jpg: This photo's resolution is too high (1700 × 1300 pixels). Please resize it to 2 megapixels or less."],
    'refused by PHP (upload_max_filesize)' => [fn () => photoFormFile('x', 'phone.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE), 'phone.jpg: This photo could not be uploaded. It may be larger than 5 MB; please choose a smaller photo.'],
]);

test('a missing photo is reported', function () {
    $objUser = actingAsEstablishment('No Photo Resort');

    test()->actingAs($objUser)->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'ownership_declared' => '1',
    ])->assertSessionHasErrors(['photos' => 'Please select at least 1 photo.']);
});

test('one bad photo in a multi-photo upload is named, and none of the photos are stored', function () {
    $objUser = actingAsEstablishment('Multi Photo Resort');

    test()->actingAs($objUser)->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [UploadedFile::fake()->image('good.jpg', 1600, 1200), UploadedFile::fake()->image('tiny.jpg', 300, 200)],
        'ownership_declared' => '1',
    ])->assertSessionHasErrors(['photos.1' => 'tiny.jpg: This photo is 300 × 200 pixels, which is too small. Please use a photo at least 640 × 426 pixels.'])
        ->assertSessionDoesntHaveErrors('photos.0');

    expect(EstablishmentImage::query()->count())->toBe(0);
    expect(storedPhotoFiles())->toBe([]);
});

test('the same photo chosen twice in one upload is refused without leaving files behind', function () {
    $objUser = actingAsEstablishment('Twice Photo Resort');

    test()->actingAs($objUser)->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [UploadedFile::fake()->image('a.jpg', 1600, 1200), UploadedFile::fake()->image('b.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasErrors(['photos' => 'The same photo was selected more than once. Please choose each photo only once.']);

    expect(EstablishmentImage::query()->count())->toBe(0);
    expect(storedPhotoFiles())->toBe([]);
});

// --- Establishment Profile Editing: keeping typed values ---

test('the profile form shows the saved values when there is no old input', function () {
    $objUser = actingAsEstablishment('Saved Values Resort');
    Listing::query()->whereKey($objUser->lst_id)->update(['lst_description' => 'Saved description text.', 'lst_email' => 'saved@example.test']);

    test()->actingAs($objUser)->get(route('establishment.profile'))
        ->assertOk()
        ->assertSee('Saved description text.')
        ->assertSee('value="saved@example.test"', false);
});

test('a failed profile save keeps every typed value and shows the error beside the field', function () {
    $objUser = actingAsEstablishment('Typed Values Resort');

    test()->actingAs($objUser)->from(route('establishment.profile'))->put(route('establishment.profile.update'), [
        'name' => 'Typed Name Resort',
        'address' => 'Purok 3, Dahican',
        'description' => "Typed description,\nkept exactly.",
        'how_to_get_there' => 'Take the coastal road.',
        'hours' => '7:00 AM - 9:00 PM',
        'email' => 'not-an-email',
        'website' => 'facebook.com/typed',
    ])->assertRedirect(route('establishment.profile'));

    test()->actingAs($objUser)->get(route('establishment.profile'))
        ->assertOk()
        ->assertSee('value="Typed Name Resort"', false)
        ->assertSee('value="Purok 3, Dahican"', false)
        ->assertSee("Typed description,\nkept exactly.")
        ->assertSee('Take the coastal road.')
        ->assertSee('value="7:00 AM - 9:00 PM"', false)
        ->assertSee('value="not-an-email"', false)
        ->assertSee('value="facebook.com/typed"', false)
        ->assertSee('The email field must be a valid email address.');

    expect(Listing::query()->find($objUser->lst_id)->lst_name)->toBe('Typed Values Resort');
});

test('a failed Add Photo reopens the dialog with its errors, the typed credit, and a choose-again notice', function () {
    $objUser = actingAsEstablishment('Reopen Dialog Resort');

    test()->actingAs($objUser)->from(route('establishment.profile'))->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photo_form' => 'add',
        'photos' => [UploadedFile::fake()->image('small.jpg', 400, 300)],
        'credit' => 'Photo by Ana',
        'ownership_declared' => '1',
    ])->assertRedirect(route('establishment.profile'));

    $strHtml = test()->actingAs($objUser)->get(route('establishment.profile'))->assertOk()->getContent();

    expect(isModalOpen($strHtml, 'add-photo-modal'))->toBeTrue();
    expect($strHtml)
        ->toContain('small.jpg: This photo is 400 × 300 pixels, which is too small. Please use a photo at least 640 × 426 pixels.')
        ->toContain('Please choose the photos again.')
        ->toContain('value="Photo by Ana"');
});

test('the Add Photo dialog stays closed on a normal visit', function () {
    $objUser = actingAsEstablishment('Closed Dialog Resort');

    $strHtml = test()->actingAs($objUser)->get(route('establishment.profile'))->assertOk()->getContent();

    expect(isModalOpen($strHtml, 'add-photo-modal'))->toBeFalse();
    expect($strHtml)->not->toContain('Please choose the photos again.');
});

// --- Replacing a photo ---

test('a successful replacement adds a pending photo and keeps the live one until approval', function () {
    $objUser = actingAsEstablishment('Replace Ok Resort');
    $objListing = Listing::query()->findOrFail($objUser->lst_id);
    $objLive = livePhotoFixture($objListing, $objUser);

    test()->actingAs($objUser)->post(route('establishment.images.replace', $objLive), [
        'photo' => UploadedFile::fake()->image('new.jpg', 1600, 1200),
    ])->assertSessionHasNoErrors();

    $objReplacement = EstablishmentImage::query()->where('img_replaces_id', $objLive->img_id)->sole();
    expect($objReplacement->img_status)->toBe(ImageStatus::Pending);
    expect($objLive->fresh()->img_status)->toBe(ImageStatus::Published);
    expect(Storage::disk('local')->exists($objLive->img_path))->toBeTrue();
    expect(Storage::disk('local')->exists($objReplacement->img_path))->toBeTrue();
});

test('a failed replacement leaves the live photo untouched, adds no files, and reopens its dialog', function () {
    $objUser = actingAsEstablishment('Replace Fail Resort');
    $objListing = Listing::query()->findOrFail($objUser->lst_id);
    $objLive = livePhotoFixture($objListing, $objUser);
    $arrFilesBefore = storedPhotoFiles();

    test()->actingAs($objUser)->from(route('establishment.profile'))->post(route('establishment.images.replace', $objLive), [
        'photo_form' => 'replace-'.$objLive->img_id,
        'photo' => UploadedFile::fake()->image('tiny.jpg', 300, 200)->size(6144),
        'credit' => 'Replacement credit',
    ])->assertRedirect(route('establishment.profile'));

    $objLive->refresh();
    expect($objLive->img_status)->toBe(ImageStatus::Published);
    expect($objLive->img_is_cover)->toBeTrue();
    expect(EstablishmentImage::query()->where('img_replaces_id', $objLive->img_id)->exists())->toBeFalse();
    expect(storedPhotoFiles())->toBe($arrFilesBefore);

    $strHtml = test()->actingAs($objUser)->get(route('establishment.profile'))->assertOk()->getContent();
    expect(isModalOpen($strHtml, 'replace-photo-'.$objLive->img_id))->toBeTrue();
    expect($strHtml)
        ->toContain('This photo is too large. Please use a file under 5 MB.')
        ->toContain('value="Replacement credit"')
        ->toContain('Please choose the photo again.');
});

test('another establishment cannot replace or add photos to a listing it does not own', function () {
    $objOwner = actingAsEstablishment('Owner Resort');
    $objListing = Listing::query()->findOrFail($objOwner->lst_id);
    $objLive = livePhotoFixture($objListing, $objOwner);
    $objIntruder = actingAsEstablishment('Intruder Resort');

    test()->actingAs($objIntruder)->post(route('establishment.images.replace', $objLive), [
        'photo' => UploadedFile::fake()->image('new.jpg', 1600, 1200),
    ])->assertForbidden();

    test()->actingAs($objIntruder)->post(route('establishment.images.store'), [
        'listing_id' => $objListing->lst_id,
        'photos' => [UploadedFile::fake()->image('new.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertForbidden();

    expect(EstablishmentImage::query()->count())->toBe(1);
});

test('an LGU cannot add photos to another municipality\'s establishment', function () {
    $objMati = photoFormMunicipality();
    $objLupon = Municipality::query()->firstOrCreate(['mun_code' => 'LUPON'], ['mun_name' => 'Lupon']);
    $objUser = actingAsEstablishment('Mati Photo Resort');
    Listing::query()->whereKey($objUser->lst_id)->update(['mun_id' => $objMati->mun_id]);

    test()->actingAs(photoFormLgu($objLupon))->post(route('lgu.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [UploadedFile::fake()->image('beach.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertForbidden();

    expect(EstablishmentImage::query()->count())->toBe(0);
});

// --- LGU Add Establishment ---

test('LGU Add Establishment keeps every typed value when a photo fails validation, and saves nothing', function () {
    test()->seed(CategorySeeder::class);
    $objLgu = photoFormLgu(photoFormMunicipality());
    $arrPayload = photoFormEstablishmentPayload(['photos' => [UploadedFile::fake()->image('small.jpg', 400, 300)]]);

    test()->actingAs($objLgu)->from(route('lgu.directory.establishments.create'))
        ->post(route('lgu.directory.establishments.store'), $arrPayload)
        ->assertRedirect(route('lgu.directory.establishments.create'));

    expect(Listing::query()->where('lst_name', "Pilot's View Resort")->exists())->toBeFalse();
    expect(storedPhotoFiles())->toBe([]);

    // Checked on the next page (as a browser sees it), not with assertSessionHasErrors().
    $strHtml = test()->actingAs($objLgu)->get(route('lgu.directory.establishments.create'))->assertOk()->getContent();

    expect($strHtml)
        ->toContain('value="Pilot&#039;s View Resort"')
        ->toContain("Hillside rooms with a view of the bay.\nOpen all year.")
        ->toContain('value="Juan Dela Cruz"')
        ->toContain('value="pilots-view@example.test"')
        ->toContain('value="Photo by Ana"')
        ->toContain('small.jpg: This photo is 400 × 300 pixels, which is too small. Please use a photo at least 640 × 426 pixels.')
        ->toContain('Please choose the photos again.');
    expect(preg_match('/<option value="'.$arrPayload['cat_id'].'"[^>]*selected/', $strHtml))->toBe(1);
    expect(preg_match('/<option value="Brgy\. Dahican"[^>]*selected/', $strHtml))->toBe(1);
    expect(preg_match('/name="ownership_declared" value="1" checked/', $strHtml))->toBe(1);
});

test('LGU Add Establishment saves nothing and leaves no files when the uploader refuses a photo', function () {
    test()->seed(CategorySeeder::class);
    $objLgu = photoFormLgu(photoFormMunicipality());

    // Both pass validation; the uploader refuses the duplicate after storing the first.
    test()->actingAs($objLgu)->from(route('lgu.directory.establishments.create'))
        ->post(route('lgu.directory.establishments.store'), photoFormEstablishmentPayload([
            'photos' => [UploadedFile::fake()->image('a.jpg', 1600, 1200), UploadedFile::fake()->image('b.jpg', 1600, 1200)],
        ]))
        ->assertRedirect(route('lgu.directory.establishments.create'))
        ->assertSessionHasErrors('photos')
        ->assertSessionHasInput('name', "Pilot's View Resort");

    expect(Listing::query()->where('lst_name', "Pilot's View Resort")->exists())->toBeFalse();
    expect(EstablishmentImage::query()->count())->toBe(0);
    expect(storedPhotoFiles())->toBe([]);
});

test('LGU Add Establishment with valid photos saves the establishment and its photos together', function () {
    test()->seed(CategorySeeder::class);
    $objLgu = photoFormLgu(photoFormMunicipality());

    test()->actingAs($objLgu)->post(route('lgu.directory.establishments.store'), photoFormEstablishmentPayload([
        'photos' => [UploadedFile::fake()->image('a.jpg', 1600, 1200), UploadedFile::fake()->image('b.jpg', 1601, 1200)],
    ]))->assertSessionHasNoErrors();

    $objListing = Listing::query()->where('lst_name', "Pilot's View Resort")->sole();
    expect($objListing->establishmentImages()->where('img_status', ImageStatus::Pending->value)->count())->toBe(2);
    expect(storedPhotoFiles())->toHaveCount(4);
});
