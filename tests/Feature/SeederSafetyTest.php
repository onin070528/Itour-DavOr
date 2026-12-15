<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — re-running the seeders never overwrites records edited after seeding,
 * demo data is never written in production, and CategorySeeder only runs on a first install.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Arrival;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\User;
use App\Support\TourismCatalog;
use Database\Seeders\ArrivalSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAccountLinkSeeder;
use Database\Seeders\DemoMonthlyReportSeeder;
use Database\Seeders\ListingSeeder;
use Database\Seeders\MunicipalitySeeder;
use Database\Seeders\MunicipalReportSeeder;
use Database\Seeders\RbacDemoAccountSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/**
 * Every column of every row of the tables the seeders write, in id order —
 * compared before and after a re-run.
 *
 * @return array<string, array<int, array<string, mixed>>>
 */
function seederSafetySnapshot(): array
{
    return [
        'listings' => Listing::query()->orderBy('lst_id')->get()->map->getAttributes()->all(),
        'users' => User::query()->orderBy('usr_id')->get()->map->getAttributes()->all(),
        'arrivals' => Arrival::query()->orderBy('arr_id')->get()->map->getAttributes()->all(),
        'municipalReports' => MunicipalReport::query()->orderBy('mrp_id')->get()->map->getAttributes()->all(),
        'categories' => Category::query()->orderBy('cat_id')->get()->map->getAttributes()->all(),
    ];
}

/**
 * Runs a seeder the way `php artisan db:seed` does in production
 * (unguarded), without the console confirmation prompt.
 */
function seederSafetyRunInProduction(string $strSeederClass): void
{
    app()->instance('env', 'production');

    try {
        $objSeeder = (new $strSeederClass)->setContainer(app());
        Model::unguarded(fn () => $objSeeder->__invoke());
    } finally {
        app()->instance('env', 'testing');
    }
}

test('re-running ListingSeeder keeps edited listing content, coordinates, status, and photos', function () {
    $this->seed(ListingSeeder::class);

    $objDestination = Listing::query()->where('lst_slug', 'pusan-point')->firstOrFail();
    $objDestination->forceFill(['lst_name' => 'Pusan Point (corrected)', 'lst_lat' => 7.1234, 'lst_lng' => 126.5678, 'lst_barangay' => 'Brgy. Corrected'])->save();

    $objEstablishment = Listing::query()->where('lst_slug', 'botanika-nature-resort')->firstOrFail();
    $objEstablishment->forceFill(['lst_status' => 'Archived'])->save();
    $objEstablishment->images()->delete();

    $arrBefore = seederSafetySnapshot();

    $this->seed(ListingSeeder::class);

    expect(seederSafetySnapshot())->toBe($arrBefore);
    expect($objDestination->fresh()->lst_name)->toBe('Pusan Point (corrected)');
    expect($objDestination->fresh()->lst_lat)->toBe(7.1234);
    expect($objEstablishment->fresh()->lst_status)->toBe('Archived');
    expect($objEstablishment->images()->count())->toBe(0);
});

test('re-running RbacDemoAccountSeeder keeps edits to the demo listings and accounts', function () {
    $this->seed(MunicipalitySeeder::class);
    $this->seed(RbacDemoAccountSeeder::class);

    [$strMatiSlug, $strBagangaSlug] = TourismCatalog::DEMO_FIXTURE_SLUGS;
    Listing::query()->where('lst_slug', $strMatiSlug)->firstOrFail()
        ->forceFill(['lst_status' => 'PUBLISHED', 'lst_name' => 'Renamed Demo Resort', 'lst_description' => 'Edited by the PTO.'])->save();
    Listing::query()->where('lst_slug', $strBagangaSlug)->firstOrFail()
        ->forceFill(['lst_status' => 'Archived'])->save();

    User::query()->where('usr_email', 'tourism@itourdavor.gov.ph')->firstOrFail()
        ->forceFill(['usr_password' => 'Primary-PTO-own-passw0rd!', 'usr_name' => 'Renamed PTO'])->save();
    User::query()->where('usr_email', 'establishments@itourdavor.gov.ph')->firstOrFail()
        ->forceFill(['usr_password' => 'Establishment-own-passw0rd!'])->save();
    User::query()->where('usr_email', 'tourism.cateel@itourdavor.gov.ph')->firstOrFail()
        ->forceFill(['usr_status' => 'Inactive', 'usr_name' => 'Edited LGU name'])->save();

    $arrBefore = seederSafetySnapshot();

    $this->seed(RbacDemoAccountSeeder::class);

    expect(seederSafetySnapshot())->toBe($arrBefore);

    $objMatiDemo = Listing::query()->where('lst_slug', $strMatiSlug)->firstOrFail();
    expect($objMatiDemo->lst_status)->toBe('PUBLISHED');
    expect($objMatiDemo->lst_name)->toBe('Renamed Demo Resort');
    expect(Listing::query()->where('lst_slug', $strBagangaSlug)->value('lst_status'))->toBe('Archived');
    expect(Hash::check('Primary-PTO-own-passw0rd!', User::query()->where('usr_email', 'tourism@itourdavor.gov.ph')->value('usr_password')))->toBeTrue();
    expect(Hash::check('Establishment-own-passw0rd!', User::query()->where('usr_email', 'establishments@itourdavor.gov.ph')->value('usr_password')))->toBeTrue();
    expect(User::query()->where('usr_email', 'tourism.cateel@itourdavor.gov.ph')->value('usr_status'))->toBe('Inactive');
});

test('re-running UserSeeder never resets a changed password, status, or profile', function () {
    $this->seed(UserSeeder::class);

    User::query()->where('usr_email', 'frontdesk@botanikaresort.ph')->firstOrFail()
        ->forceFill(['usr_password' => 'Front-desk-own-passw0rd!', 'usr_status' => 'Inactive', 'usr_name' => 'Renamed Front Desk'])->save();

    $arrBefore = seederSafetySnapshot();

    $this->seed(UserSeeder::class);

    expect(seederSafetySnapshot())->toBe($arrBefore);

    $objUser = User::query()->where('usr_email', 'frontdesk@botanikaresort.ph')->firstOrFail();
    expect(Hash::check('Front-desk-own-passw0rd!', $objUser->usr_password))->toBeTrue();
    expect($objUser->usr_status)->toBe('Inactive');
});

test('re-running MunicipalReportSeeder keeps edited reports and never replaces an existing report for the same period', function () {
    // MunicipalReportSeeder consolidates the establishment reports
    // DemoMonthlyReportSeeder creates, so the chain is seeded in that order.
    $this->seed(MunicipalitySeeder::class);
    $this->seed(UserSeeder::class);
    $this->seed(ListingSeeder::class);
    // Categories decide which listings record arrivals, so they must exist
    // before the monthly reports are seeded.
    $this->seed(CategorySeeder::class);
    $this->seed(DemoMonthlyReportSeeder::class);
    $this->seed(MunicipalReportSeeder::class);

    $objReport = MunicipalReport::query()->where('mrp_municipality', 'City of Mati')->where('mrp_period_start', 'like', '2026-08-01%')->firstOrFail();
    $objReport->forceFill(['mrp_total_arrivals' => 4321, 'mrp_remarks' => 'Edited after review.'])->save();

    $arrBefore = seederSafetySnapshot();

    $this->seed(MunicipalReportSeeder::class);

    expect(seederSafetySnapshot())->toBe($arrBefore);
    expect($objReport->fresh()->mrp_total_arrivals)->toBe(4321);
});

test('re-running ArrivalSeeder never deletes or replaces existing front-desk arrivals', function () {
    $this->seed(ListingSeeder::class);
    $this->seed(ArrivalSeeder::class);

    $objListing = Listing::query()->where('lst_name', 'Botanika Nature Resort')->firstOrFail();
    $intSeededCount = $objListing->arrivals()->where('arr_source', 'staff')->count();
    expect($intSeededCount)->toBeGreaterThan(1);

    $objListing->arrivals()->where('arr_source', 'staff')->orderBy('arr_id')->first()->delete();
    $objListing->arrivals()->where('arr_source', 'staff')->orderBy('arr_id')->first()->forceFill(['arr_remarks' => 'Corrected by staff.'])->save();

    $arrBefore = seederSafetySnapshot();

    $this->seed(ArrivalSeeder::class);

    expect(seederSafetySnapshot())->toBe($arrBefore);
    expect($objListing->arrivals()->where('arr_source', 'staff')->count())->toBe($intSeededCount - 1);
});

test('re-running the whole DatabaseSeeder leaves every edited record exactly as it was', function () {
    $this->seed(DatabaseSeeder::class);

    Listing::query()->where('lst_slug', 'dahican-beach')->firstOrFail()->forceFill(['lst_lat' => 6.9601, 'lst_contact_office' => 'Edited office'])->save();
    Listing::query()->whereIn('lst_slug', TourismCatalog::demoListingSlugs())->get()
        ->each(fn (Listing $objListing) => $objListing->forceFill(['lst_status' => 'Archived'])->save());
    Category::query()->where('cat_name', 'Accommodation')->firstOrFail()->forceFill(['cat_is_qr_enabled' => false])->save();

    $arrBefore = seederSafetySnapshot();

    $this->seed(DatabaseSeeder::class);

    expect(seederSafetySnapshot())->toBe($arrBefore);
    expect(Listing::query()->whereIn('lst_slug', TourismCatalog::demoListingSlugs())->pluck('lst_status')->unique()->all())->toBe(['Archived']);
});

test('the central demo listing list names every demo establishment and no destination', function () {
    expect(TourismCatalog::demoListingSlugs())->toBe([
        'botanika-nature-resort', 'badjao-seafront', 'pasalubong-center', 'dahican-surf-guides',
        'delicacies-hub', 'tourist-transport-terminal', 'itour-demo-establishment-mati', 'itour-demo-establishment-baganga',
        'itour-demo-establishment-banaybanay', 'itour-demo-establishment-boston', 'itour-demo-establishment-caraga',
        'itour-demo-establishment-lupon', 'itour-demo-establishment-manay', 'itour-demo-establishment-tarragona',
        'itour-demo-aliwagwag-eco-lodge',
    ]);
});

test('in production the demo seeders write nothing', function (string $strSeederClass) {
    $this->seed(MunicipalitySeeder::class);
    $this->seed(ListingSeeder::class);
    Arrival::query()->delete();
    $arrBefore = seederSafetySnapshot();

    seederSafetyRunInProduction($strSeederClass);

    expect(seederSafetySnapshot())->toBe($arrBefore);
})->with([UserSeeder::class, MunicipalReportSeeder::class, ArrivalSeeder::class, RbacDemoAccountSeeder::class, DemoAccountLinkSeeder::class]);

test('in production ListingSeeder seeds only the curated destinations', function () {
    seederSafetyRunInProduction(ListingSeeder::class);

    expect(Listing::query()->where('lst_category', '!=', 'destinations')->count())->toBe(0);
    expect(Listing::query()->where('lst_category', 'destinations')->count())->toBeGreaterThan(0);
    expect(Listing::query()->whereIn('lst_slug', TourismCatalog::demoListingSlugs())->exists())->toBeFalse();
});

test('in production DatabaseSeeder runs only the structural seeders and the curated destinations', function () {
    seederSafetyRunInProduction(DatabaseSeeder::class);

    expect(Municipality::count())->toBe(11);
    expect(Category::count())->toBeGreaterThan(0);
    expect(User::count())->toBe(0);
    expect(Arrival::count())->toBe(0);
    expect(MunicipalReport::count())->toBe(0);
    expect(Listing::query()->where('lst_category', '!=', 'destinations')->count())->toBe(0);
});

test('on an existing database DatabaseSeeder skips CategorySeeder, so a listing without a category and category settings stay unchanged', function () {
    $this->seed(MunicipalitySeeder::class);
    $this->seed(CategorySeeder::class);
    Category::query()->where('cat_name', 'Accommodation')->firstOrFail()->forceFill(['cat_is_qr_enabled' => false, 'cat_sort_order' => 42])->save();

    // Like listing 18: an accommodation awaiting confirmation, with no category yet.
    $objAwaiting = Listing::query()->create([
        'lst_slug' => 'awaiting-confirmation-resort',
        'lst_name' => 'Awaiting Confirmation Resort',
        'lst_category' => 'accommodation',
        'lst_municipality' => 'Governor Generoso',
        'lst_barangay' => 'Brgy. Lavigan',
        'lst_status' => 'PUBLISHED',
    ]);
    expect($objAwaiting->cat_id)->toBeNull();

    $this->seed(DatabaseSeeder::class);

    expect($objAwaiting->fresh()->cat_id)->toBeNull();
    $objAccommodation = Category::query()->where('cat_name', 'Accommodation')->firstOrFail();
    expect($objAccommodation->cat_is_qr_enabled)->toBeFalse();
    expect($objAccommodation->cat_sort_order)->toBe(42);
});

test('on a first install DatabaseSeeder runs CategorySeeder and gives the seeded listings their categories', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Category::count())->toBeGreaterThan(0);
    expect(Listing::query()->whereNull('cat_id')->count())->toBe(0);
});
