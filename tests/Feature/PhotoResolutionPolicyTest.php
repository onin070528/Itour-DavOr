<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the system-wide photo resolution policy: a mandatory
 * minimum of 640 × 426 pixels (below it a photo is refused with a clear
 * message) and a recommended 1200 × 800 (below it a photo is accepted with
 * an informational note), applied the same way to every listing photo
 * upload (establishment, LGU, PTO, add establishment, add attraction,
 * replace) and to PTO activity photos. Event photos keep their own rule.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use App\Support\PhotoUploadLimits;
use Database\Seeders\CategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const RESOLUTION_TOO_SMALL_TAIL = 'which is too small. Please use a photo at least 640 × 426 pixels.';
const RESOLUTION_NOTE_TEXT = 'smaller than the recommended 1200 × 800 pixels';

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

function resolutionMunicipality(): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
}

function resolutionLgu(): User
{
    $objMunicipality = resolutionMunicipality();

    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => "{$objMunicipality->mun_name} Tourism Office",
        'usr_organization_subtitle' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);
}

function resolutionListing(): Listing
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    return Listing::query()->create([
        'lst_slug' => Str::slug('resolution-fixture-'.Str::random(6)),
        'lst_name' => 'Resolution Test Resort',
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => 'City of Mati',
        'mun_id' => resolutionMunicipality()->mun_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => 'DRAFT',
    ]);
}

/**
 * A published photo on the listing, used as the photo being replaced.
 */
function resolutionLivePhoto(Listing $objListing, User $objUploader): EstablishmentImage
{
    Storage::disk('local')->put("establishment-images/{$objListing->lst_id}/live.jpg", 'live-photo');

    return EstablishmentImage::query()->create([
        'lst_id' => $objListing->lst_id,
        'img_path' => "establishment-images/{$objListing->lst_id}/live.jpg",
        'img_thumbnail_path' => "establishment-images/{$objListing->lst_id}/live.jpg",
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

/**
 * Every listing and activity photo upload, as one function each that
 * posts a single photo and returns the response.
 *
 * @return array<string, array{0: Closure}>
 */
function resolutionWorkflows(): array
{
    return [
        'establishment Add Photo' => [function (UploadedFile $objFile): TestResponse {
            $objUser = actingAsEstablishment('Resolution Own Resort');

            return test()->actingAs($objUser)->post(route('establishment.images.store'), [
                'listing_id' => $objUser->lst_id,
                'photos' => [$objFile],
                'ownership_declared' => '1',
            ]);
        }],
        'establishment Replace' => [function (UploadedFile $objFile): TestResponse {
            $objUser = actingAsEstablishment('Resolution Replace Resort');
            $objLive = resolutionLivePhoto(Listing::query()->findOrFail($objUser->lst_id), $objUser);

            return test()->actingAs($objUser)->post(route('establishment.images.replace', $objLive), ['photo' => $objFile]);
        }],
        'LGU photo upload' => [function (UploadedFile $objFile): TestResponse {
            return test()->actingAs(resolutionLgu())->post(route('lgu.images.store'), [
                'listing_id' => resolutionListing()->lst_id,
                'photos' => [$objFile],
                'ownership_declared' => '1',
            ]);
        }],
        'PTO photo upload' => [function (UploadedFile $objFile): TestResponse {
            return test()->actingAs(User::factory()->create(['usr_role' => UserRole::PtoAdministrator]))->post(route('pto.images.store'), [
                'listing_id' => resolutionListing()->lst_id,
                'photos' => [$objFile],
                'ownership_declared' => '1',
            ]);
        }],
        'LGU Add Establishment' => [function (UploadedFile $objFile): TestResponse {
            test()->seed(CategorySeeder::class);

            return test()->actingAs(resolutionLgu())->post(route('lgu.directory.establishments.store'), [
                'name' => 'Resolution Bay Resort',
                'cat_id' => Category::query()->where('cat_name', 'Accommodation')->firstOrFail()->cat_id,
                'type' => 'Hotel',
                'barangay' => 'Brgy. Dahican',
                'description' => 'Rooms by the bay.',
                'email' => 'resolution-bay@example.test',
                'owner_name' => 'Juan Dela Cruz',
                'contact_office' => 'Front Desk',
                'contact_phone' => '09171234567',
                'opening_time' => '08:00',
                'closing_time' => '17:00',
                'photos' => [$objFile],
                'ownership_declared' => '1',
            ]);
        }],
        'LGU Add Attraction' => [function (UploadedFile $objFile): TestResponse {
            return test()->actingAs(resolutionLgu())->post(route('lgu.directory.attractions.store'), [
                'name' => 'Resolution Falls',
                'barangay' => 'Brgy. Dahican',
                ...destinationVisitorGuide(),
                'photos' => [$objFile],
                'ownership_declared' => '1',
            ]);
        }],
        'PTO activity photo' => [function (UploadedFile $objFile): TestResponse {
            // Activity tags are chosen from the tags already on listings.
            resolutionListing()->forceFill(['lst_tags' => ['Waterfalls']])->save();

            return test()->actingAs(User::factory()->create(['usr_role' => UserRole::PtoAdministrator]))->post(route('pto.activities.store'), [
                'act_name' => 'Chase waterfalls',
                'act_slug' => '',
                'act_summary' => 'Follow the cascades of Aliwagwag Falls in Cateel.',
                'act_tip' => '',
                'tags' => ['Waterfalls'],
                'photo_status' => 'own',
                'act_is_signature' => '0',
                'act_water_based' => '0',
                'act_is_published' => '0',
                'act_sort_order' => '10',
                'image' => $objFile,
            ]);
        }],
    ];
}

/**
 * Saved photos across listings and activities, to prove a refusal stores nothing.
 */
function resolutionSavedPhotoCount(): int
{
    return EstablishmentImage::query()->count() + Activity::query()->whereNotNull('act_image')->count();
}

// --- The policy itself ---

test('the policy has one mandatory minimum and one recommended size', function () {
    expect(PhotoUploadLimits::minimumSizeLabel())->toBe('640 × 426 pixels')
        ->and(PhotoUploadLimits::recommendedSizeLabel())->toBe('1200 × 800 pixels')
        ->and(PhotoUploadLimits::isAboveMinimum(640, 426))->toBeTrue()
        ->and(PhotoUploadLimits::isAboveMinimum(639, 426))->toBeFalse()
        ->and(PhotoUploadLimits::isAboveMinimum(640, 425))->toBeFalse()
        ->and(PhotoUploadLimits::isBelowRecommended(1200, 800))->toBeFalse()
        ->and(PhotoUploadLimits::isBelowRecommended(970, 646))->toBeTrue()
        ->and(PhotoUploadLimits::isBelowRecommended(1199, 800))->toBeTrue()
        ->and(PhotoUploadLimits::isBelowRecommended(1200, 799))->toBeTrue();
});

test('the informational note counts only the photos below the recommended size', function () {
    $objGood = UploadedFile::fake()->image('good.jpg', 1200, 800);
    $objSmall = UploadedFile::fake()->image('small.jpg', 970, 646);

    expect(PhotoUploadLimits::belowRecommendedNotice([$objGood]))->toBeNull()
        ->and(PhotoUploadLimits::belowRecommendedNotice([]))->toBeNull()
        ->and(PhotoUploadLimits::belowRecommendedNotice([null]))->toBeNull()
        ->and(PhotoUploadLimits::belowRecommendedNotice([$objSmall]))
        ->toBe('Note: this photo is smaller than the recommended 1200 × 800 pixels. It was accepted, but it may look less sharp on large screens.')
        ->and(PhotoUploadLimits::belowRecommendedNotice([$objGood, $objSmall]))
        ->toBe('Note: 1 of these photos is smaller than the recommended 1200 × 800 pixels. They were accepted, but they may look less sharp on large screens.');
});

// --- Every workflow, the same policy ---

test('a 1200 × 800 photo is accepted without a note', function (Closure $fnUpload) {
    $fnUpload(UploadedFile::fake()->image('recommended.jpg', 1200, 800))
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('photo_notice');

    expect(resolutionSavedPhotoCount())->toBeGreaterThan(0);
})->with(resolutionWorkflows());

test('a 970 × 646 photo is accepted with an informational note', function (Closure $fnUpload) {
    $intBefore = resolutionSavedPhotoCount();

    $objResponse = $fnUpload(UploadedFile::fake()->image('modest.jpg', 970, 646))
        ->assertSessionHasNoErrors();

    expect(session('photo_notice'))->toContain(RESOLUTION_NOTE_TEXT)
        ->and(session('toast_tone'))->not->toBe('danger')
        ->and(resolutionSavedPhotoCount())->toBeGreaterThan($intBefore);
})->with(resolutionWorkflows());

test('a 640 × 426 photo, exactly the minimum, is accepted', function (Closure $fnUpload) {
    $fnUpload(UploadedFile::fake()->image('minimum.jpg', 640, 426))
        ->assertSessionHasNoErrors();

    expect(session('photo_notice'))->toContain(RESOLUTION_NOTE_TEXT)
        ->and(resolutionSavedPhotoCount())->toBeGreaterThan(0);
})->with(resolutionWorkflows());

test('a photo below 640 × 426 is refused with a clear message and nothing is saved', function (Closure $fnUpload, int $intWidth, int $intHeight) {
    $objResponse = $fnUpload(UploadedFile::fake()->image('tiny.jpg', $intWidth, $intHeight));

    $objResponse->assertSessionHasErrors()->assertSessionMissing('photo_notice');
    expect(session('errors')->first())->toContain("This photo is {$intWidth} × {$intHeight} pixels, ".RESOLUTION_TOO_SMALL_TAIL);

    // Only the replaced photo fixture may exist; no new photo was stored.
    expect(EstablishmentImage::query()->where('img_status', ImageStatus::Pending->value)->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
})->with(resolutionWorkflows())->with([
    'too narrow' => [639, 426],
    'too short' => [640, 425],
    'far too small' => [400, 300],
]);

// --- Existing checks still apply ---

test('file size, format, real content type, and unreadable files are still refused', function (Closure $fnFile, string $strExpected) {
    // The size limit is the app's 5 MB or PHP's upload_max_filesize, whichever is lower.
    $strExpected = str_replace(':max', PhotoUploadLimits::maxPhotoLabel(), $strExpected);
    $objUser = actingAsEstablishment('Resolution Checks Resort');

    test()->actingAs($objUser)->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [$fnFile()],
        'ownership_declared' => '1',
    ])->assertSessionHasErrors(['photos.0' => $strExpected]);

    expect(EstablishmentImage::query()->count())->toBe(0);
})->with([
    'too large' => [fn () => UploadedFile::fake()->image('big.jpg', 970, 646)->size(6144), 'big.jpg: This photo is too large. Please use a file under :max.'],
    'unsupported format' => [fn () => UploadedFile::fake()->image('modest.gif', 970, 646), 'modest.gif: Please use a JPG, PNG, or WebP photo.'],
    'script renamed to .jpg' => [function () {
        $strPath = tempnam(sys_get_temp_dir(), 'itourphoto');
        file_put_contents($strPath, '<?php echo "x"; ?>');

        return new UploadedFile($strPath, 'evil.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);
    }, 'evil.jpg: Please use a JPG, PNG, or WebP photo.'],
    'corrupted image' => [function () {
        $strPath = tempnam(sys_get_temp_dir(), 'itourphoto');
        file_put_contents($strPath, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\x00", 64));

        return new UploadedFile($strPath, 'broken.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);
    }, 'broken.jpg: This file is not a readable photo. Please use a different one.'],
]);

test('an accepted photo below the recommended size is stored as it is, never upscaled', function () {
    $objUser = actingAsEstablishment('Resolution No Upscale Resort');

    test()->actingAs($objUser)->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [UploadedFile::fake()->image('modest.jpg', 970, 646)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors();

    $objImage = EstablishmentImage::query()->where('lst_id', $objUser->lst_id)->sole();
    $arrSize = getimagesizefromstring(Storage::disk('local')->get($objImage->img_path));

    expect([$arrSize[0], $arrSize[1]])->toBe([970, 646]);
});

// --- What people see ---

test('the dashboard shows the note after saving, and the upload fields explain both sizes', function () {
    $objUser = actingAsEstablishment('Resolution Notice Resort');

    test()->actingAs($objUser)->from(route('establishment.profile'))->post(route('establishment.images.store'), [
        'listing_id' => $objUser->lst_id,
        'photos' => [UploadedFile::fake()->image('modest.jpg', 970, 646)],
        'ownership_declared' => '1',
    ])->assertRedirect(route('establishment.profile'));

    test()->actingAs($objUser)->get(route('establishment.profile'))
        ->assertOk()
        ->assertSee('data-photo-resolution-notice', false)
        ->assertSee('Note: this photo is smaller than the recommended 1200 × 800 pixels.')
        ->assertSee('data-min-width="640"', false)
        ->assertSee('data-min-height="426"', false)
        ->assertSee('data-recommended-width="1200"', false)
        ->assertSee('data-recommended-height="800"', false)
        ->assertSee('at least 640 × 426 pixels (1200 × 800 or larger recommended)')
        ->assertSee('data-photo-client-notes', false);

    // The note is shown once, not on every later page.
    test()->actingAs($objUser)->get(route('establishment.profile'))
        ->assertDontSee('data-photo-resolution-notice', false);
});

test('the PTO Photos page and the activity form state the new sizes', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    // The PTO Photos page uses the shared photo field (E12), which words the
    // same sizes as "640 × 426 pixels (1200 × 800 or larger recommended)".
    test()->actingAs($objPto)->get(route('pto.images.index'))
        ->assertOk()
        ->assertSee('at least 640 × 426 pixels (1200 × 800 or larger recommended)');

    test()->actingAs($objPto)->get(route('pto.activities.create'))
        ->assertOk()
        ->assertSee('at least 640 × 426 pixels (1200 × 800 pixels or larger recommended)')
        ->assertDontSee('at least 1200 × 800 px');
});

test('event photos keep their own, more permissive rule', function () {
    expect((int) config('tourism_directory.event_image_min_shortest_side_px'))->toBe(200)
        ->and((int) config('tourism_directory.event_image_soft_shortest_side_px'))->toBe(800);
});
