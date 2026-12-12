<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: LGU navigation to photos waiting for verification: list filter, tab
 * counts, the notice links, and the Tourism Directory sidebar badge.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A listing with its own account; $blnWithPhoto uploads one photo that waits for the LGU.
 */
function lguNavListing(string $strCategory, bool $blnWithPhoto, string $strCode = 'MATI'): Listing
{
    Storage::fake('local');
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => "Town {$strCode}"]);
    $blnIsAttraction = $strCategory === 'destinations';
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => $blnIsAttraction ? Category::DESTINATION_CATEGORY_NAME : 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );
    $objListing = Listing::query()->create([
        'lst_slug' => 'lgu-nav-'.Str::random(8),
        'lst_name' => 'Nav Place '.Str::random(5),
        'lst_category' => $strCategory,
        'cat_id' => $objCategory->cat_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => $blnIsAttraction ? 'Active' : 'DRAFT',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);

    if ($blnWithPhoto) {
        $objOwner = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objMunicipality->mun_id, 'lst_id' => $objListing->lst_id]);
        test()->actingAs($objOwner)->post(route('establishment.images.store'), [
            'listing_id' => $objListing->lst_id,
            'photos' => [UploadedFile::fake()->image(uniqid().'.jpg', 1600 + random_int(1, 400), 1200)],
            'ownership_declared' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // An establishment uploads while unsent, then submits.
        if (! $blnIsAttraction) {
            $objListing->update(['lst_status' => 'FOR_LGU_REVIEW']);
        }
    }

    return $objListing;
}

function lguNavOfficer(Listing $objListing): User
{
    return User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objListing->mun_id, 'usr_organization_subtitle' => $objListing->lst_municipality]);
}

test('both views mark waiting rows, count them on their tabs, and link the notice to the filtered lists', function () {
    $objInn = lguNavListing('accommodation', true);
    lguNavListing('accommodation', false);
    lguNavListing('destinations', true);
    lguNavListing('destinations', true);
    $objLgu = lguNavOfficer($objInn);
    $strEstablishments = route('lgu.directory.establishments', ['photos' => 'pending']);
    $strAttractions = route('lgu.directory.establishments', ['view' => 'attractions', 'photos' => 'pending']);

    $objPage = test()->actingAs($objLgu)->get(route('lgu.directory.establishments'))->assertOk()
        ->assertSee('data-tab-to-verify="establishments">1 with photos to verify', false)
        ->assertSee('data-tab-to-verify="attractions">2 with photos to verify', false)
        ->assertSee($strEstablishments)
        ->assertSee($strAttractions)
        ->assertSee('data-photos="pending"', false)
        ->assertSee('data-photos="clear"', false)
        ->assertSee('data-filter-key="photos"', false)
        // The badge counts records (ActionRequiredService): 3 photos plus the
        // one listing waiting for the LGU's review.
        ->assertSee('data-nav-badge="directory">4<', false);
    expect($objPage->getContent())->not->toContain('<option value="pending" selected');

    foreach ([$strEstablishments, $strAttractions] as $strUrl) {
        expect(test()->actingAs($objLgu)->get($strUrl)->assertOk()->getContent())->toContain('<option value="pending" selected');
    }
});

test('another municipality gets no counts, notice, or badge, and the queue page stays available', function () {
    lguNavListing('destinations', true);
    $objElsewhere = lguNavListing('accommodation', false, 'BAG');
    $objOtherLgu = lguNavOfficer($objElsewhere);

    test()->actingAs($objOtherLgu)->get(route('lgu.directory.establishments'))->assertOk()
        ->assertDontSee('data-tab-to-verify', false)
        ->assertDontSee('data-nav-badge', false)
        ->assertDontSee('data-photos="pending"', false)
        ->assertDontSee('photos=pending', false);

    test()->actingAs($objOtherLgu)->get(route('lgu.images.index'))->assertOk();
});

test('Manage Photos highlights Tourism Directory, and the queue is an unlisted fallback', function () {
    $objListing = lguNavListing('accommodation', false);
    $objLgu = lguNavOfficer($objListing);

    test()->actingAs($objLgu)->get(route('lgu.images.manage', $objListing))->assertOk()
        ->assertViewHas('navSections', fn (array $arrSections) => collect($arrSections)->flatten(1)->firstWhere('key', 'directory')['active']);
    test()->actingAs($objLgu)->get(route('lgu.images.index'))->assertOk();
    test()->actingAs($objLgu)->get(route('lgu.dashboard'))->assertDontSee('href="'.route('lgu.images.index').'"', false);
});
