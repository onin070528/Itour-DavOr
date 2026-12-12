<?php

use App\Enums\ReportingMethod;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\User;
use App\Services\QrCodeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

function qrEndpointMunicipality(string $code, string $name): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $code], ['mun_name' => $name]);
}

/**
 * A published, QR-enabled establishment in $municipality — adopted (Online
 * iTOUR with a linked, active account) unless $blnWithAccount is false, in
 * which case it stays on the Manual/Paper default.
 */
function qrEndpointListing(Municipality $municipality, array $overrides = [], bool $blnWithAccount = true): Listing
{
    $category = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    $listing = Listing::query()->create(array_merge([
        'lst_slug' => Str::slug('qr-endpoint-'.Str::random(6)),
        'lst_name' => 'QR Endpoint Resort',
        'lst_category' => 'accommodation',
        'cat_id' => $category->cat_id,
        'lst_municipality' => $municipality->mun_name,
        'mun_id' => $municipality->mun_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => 'PUBLISHED',
    ], $overrides));

    if ($blnWithAccount) {
        $listing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();
        qrEndpointUser(UserRole::Establishment, $municipality, $listing);
    }

    return $listing;
}

function qrEndpointUser(UserRole $role, ?Municipality $municipality = null, ?Listing $listing = null): User
{
    return User::factory()->create([
        'usr_role' => $role,
        'usr_organization_name' => $listing?->lst_name ?? 'QR Endpoint Office',
        'usr_organization_subtitle' => 'Davao Oriental',
        'mun_id' => $municipality?->mun_id,
        'lst_id' => $listing?->lst_id,
    ]);
}

// --- QrCodeService ---

test('the check-in URL is built from the listing uuid on the APP_URL host, never the request host', function () {
    config(['app.url' => 'https://itour.example.gov.ph']);
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    $strUrl = app(QrCodeService::class)->buildCheckinUrl($listing);

    expect($strUrl)->toBe('https://itour.example.gov.ph/checkin/'.$listing->lst_uuid);
    expect($strUrl)->toBe('https://itour.example.gov.ph'.route('lgu.establishmentQr', ['establishment' => $listing->lst_uuid], false));
});

test('the service generates SVG markup for a listing', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    $strSvg = app(QrCodeService::class)->generateSvg($listing);

    expect($strSvg)->toContain('<svg');
});

test('the service returns null and logs instead of throwing when a listing has no uuid', function () {
    Log::spy();
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));
    DB::table('tbl_listings')->where('lst_id', $listing->lst_id)->update(['lst_uuid' => null]);

    expect(app(QrCodeService::class)->generateSvg($listing->fresh()))->toBeNull();
    Log::shouldHaveReceived('error')->once();
});

// --- Authorization: establishment own only, LGU own municipality, PTO all ---

test('an establishment can view and download its own QR code', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $listing = qrEndpointListing($mati);
    $owner = $listing->establishmentUser;

    test()->actingAs($owner)->get(route('qrCodes.show', $listing))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml');

    test()->actingAs($owner)->get(route('qrCodes.download', $listing))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="qr-endpoint-resort-qr-code.svg"');
});

test('an establishment cannot view or download another establishment\'s QR code', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $ownListing = qrEndpointListing($mati, ['lst_name' => 'Own Resort']);
    $otherListing = qrEndpointListing($mati, ['lst_name' => 'Other Resort']);

    test()->actingAs($ownListing->establishmentUser)->get(route('qrCodes.show', $otherListing))->assertForbidden();
    test()->actingAs($ownListing->establishmentUser)->get(route('qrCodes.download', $otherListing))->assertForbidden();
});

test('an LGU can view QR codes in its own municipality only', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $baganga = qrEndpointMunicipality('BAGANGA', 'Baganga');
    $matiListing = qrEndpointListing($mati);
    $bagangaListing = qrEndpointListing($baganga, ['lst_name' => 'Baganga Inn']);
    $lgu = qrEndpointUser(UserRole::Lgu, $mati);

    test()->actingAs($lgu)->get(route('qrCodes.download', $matiListing))->assertOk();
    test()->actingAs($lgu)->get(route('qrCodes.download', $bagangaListing))->assertForbidden();
});

test('the PTO can view any establishment\'s QR code', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('BAGANGA', 'Baganga'));
    $pto = qrEndpointUser(UserRole::PtoAdministrator);

    test()->actingAs($pto)->get(route('qrCodes.show', $listing))->assertOk();
});

test('an establishment with no linked account has no QR code (404), even for the PTO', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'), [], false);
    $pto = qrEndpointUser(UserRole::PtoAdministrator);

    test()->actingAs($pto)->get(route('qrCodes.show', $listing))->assertNotFound();
});

test('a destination with an active account has a QR code, regardless of its reporting method', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $category = Category::query()->firstOrCreate(
        ['cat_name' => 'Tourist Destinations'],
        ['cat_sort_order' => 0, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );
    $destination = qrEndpointListing($mati, [
        'lst_name' => 'Dahican Beach', 'lst_category' => 'destinations', 'cat_id' => $category->cat_id, 'lst_status' => 'Active',
    ], false);
    $pto = qrEndpointUser(UserRole::PtoAdministrator);

    // No account yet: no usable QR (the PTO may view, so it is 404, not 403).
    expect($destination->isAcceptingRegistrations())->toBeFalse();
    test()->actingAs($pto)->get(route('qrCodes.show', $destination))->assertNotFound();

    // A destination account is always online — the Manual/Paper default never blocks its QR.
    $account = qrEndpointUser(UserRole::Establishment, $mati, $destination);
    expect($destination->fresh()->reportingMethod()->isOnline())->toBeFalse()
        ->and($destination->fresh()->isAcceptingRegistrations())->toBeTrue()
        ->and($destination->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_ACTIVE);
    test()->actingAs($account)->get(route('qrCodes.show', $destination))->assertOk();
    test()->actingAs($pto)->get(route('qrCodes.show', $destination))->assertOk();
});

test('guests cannot reach the QR code endpoints', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    test()->get(route('qrCodes.download', $listing))->assertRedirect(route('login'));
});

// --- Screens render the QR through the service ---

test('the PTO directory renders the QR code for an establishment accepting registrations', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));
    $pto = qrEndpointUser(UserRole::PtoAdministrator);

    test()->actingAs($pto)->get(route('pto.directory.index'))
        ->assertOk()
        ->assertSee('qr-view-'.$listing->lst_id, false)
        ->assertSee(route('qrCodes.show', $listing), false)
        ->assertSee(route('qrCodes.poster', $listing), false)
        ->assertSee(route('qrCodes.download', $listing), false)
        // PTO is read-only: no on/off switch in its modal.
        ->assertDontSee(route('qrCodes.updateStatus', $listing), false);
});

test('the establishment QR page explains why there is no QR while the establishment is suspended', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'), ['lst_status' => 'Suspended']);

    test()->actingAs($listing->establishmentUser)->get(route('establishment.qr'))
        ->assertOk()
        ->assertSee("QR check-in isn't available yet")
        ->assertDontSee('No directory listing found')
        ->assertDontSee('Tourist Arrival QR')
        ->assertDontSee('establishment-qr-svg', false);
});

test('the establishment QR page shows the QR for an Online establishment whose listing is not published yet', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'), ['lst_status' => 'DRAFT']);

    // The two-QR page (1846ffd) shows the arrival QR card itself; its
    // download/print buttons work in the browser (initQrActions()).
    test()->actingAs($listing->establishmentUser)->get(route('establishment.qr'))
        ->assertOk()
        ->assertDontSee("QR check-in isn't available yet")
        ->assertSee('Tourist Arrival QR')
        ->assertSee(app(QrCodeService::class)->buildCheckinUrl($listing), false);
});

// --- Branded QR (Phase 2b) ---

test('the branded QR is valid SVG with the brand module color and the centered logo', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    $strSvg = app(QrCodeService::class)->generateSvg($listing, 256, true);

    expect(simplexml_load_string($strSvg))->not->toBeFalse();
    expect($strSvg)->toContain('fill="'.config('qr_codes.module_color').'"');
    expect($strSvg)->toContain('class="itour-qr-logo"');
    expect($strSvg)->toContain('data:image/jpeg;base64,');
});

test('the plain QR is used when branding is switched off in config', function () {
    config(['qr_codes.is_branded' => false]);
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    $strSvg = app(QrCodeService::class)->generateSvg($listing);

    expect($strSvg)->toContain('<svg');
    expect($strSvg)->not->toContain('itour-qr-logo');
});

test('a branding failure falls back to the plain QR instead of failing', function () {
    Log::spy();
    config(['qr_codes.logo_path' => storage_path('app/does-not-exist/missing-logo.jpg')]);
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    $strSvg = app(QrCodeService::class)->generateSvg($listing, 256, true);

    expect($strSvg)->toContain('<svg');
    expect($strSvg)->not->toContain('itour-qr-logo');
    Log::shouldHaveReceived('warning')->once();
});

test('an invalid brand color also falls back to the plain QR', function () {
    config(['qr_codes.module_color' => 'teal']);
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    $strSvg = app(QrCodeService::class)->generateSvg($listing, 256, true);

    expect($strSvg)->toContain('<svg');
    expect($strSvg)->not->toContain('itour-qr-logo');
});

// --- Printable poster ---

test('the establishment can open its own A4 poster with the current name, municipality, and uuid URL', function () {
    config(['app.url' => 'https://itour.example.gov.ph']);
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'), ['lst_name' => 'Seaside Haven']);

    test()->actingAs($listing->establishmentUser)->get(route('qrCodes.poster', $listing))
        ->assertOk()
        ->assertSee('Scan to register your visit')
        ->assertSee('Seaside Haven')
        ->assertSee('City of Mati, Davao Oriental')
        ->assertSee('itour.example.gov.ph/checkin/'.$listing->lst_uuid)
        ->assertSee('size: A4', false)
        ->assertSee('poster-qr', false);
});

test('the table card layout is served with ?layout=card', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    test()->actingAs($listing->establishmentUser)->get(route('qrCodes.poster', ['listing' => $listing, 'layout' => 'card']))
        ->assertOk()
        ->assertSee('Cut along the dashed line')
        ->assertSee('card-qr', false);
});

test('the poster follows the same authorization as the QR download', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $baganga = qrEndpointMunicipality('BAGANGA', 'Baganga');
    $matiListing = qrEndpointListing($mati, ['lst_name' => 'Mati Resort']);
    $otherMatiListing = qrEndpointListing($mati, ['lst_name' => 'Other Mati Resort']);
    $bagangaListing = qrEndpointListing($baganga, ['lst_name' => 'Baganga Resort']);
    $noAccountListing = qrEndpointListing($mati, ['lst_name' => 'No Account Resort'], false);

    $matiLgu = qrEndpointUser(UserRole::Lgu, $mati);

    test()->actingAs($matiListing->establishmentUser)->get(route('qrCodes.poster', $otherMatiListing))->assertForbidden();
    test()->actingAs($matiLgu)->get(route('qrCodes.poster', $matiListing))->assertOk();
    test()->actingAs($matiLgu)->get(route('qrCodes.poster', $bagangaListing))->assertForbidden();
    test()->actingAs(qrEndpointUser(UserRole::PtoAdministrator))->get(route('qrCodes.poster', $bagangaListing))->assertOk();
    test()->actingAs(qrEndpointUser(UserRole::PtoAdministrator))->get(route('qrCodes.poster', $noAccountListing))->assertNotFound();
});

// --- QR on/off switch (Phase 4) ---

test('an establishment can turn its own QR check-in off and on, each change audit-logged with old and new values', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));
    $owner = $listing->establishmentUser;
    $strUuid = $listing->lst_uuid;

    test()->actingAs($owner)->patch(route('qrCodes.updateStatus', $listing), ['is_enabled' => '0'])->assertRedirect();

    expect($listing->fresh()->lst_is_qr_enabled)->toBeFalse();
    $offLog = OperationLog::query()->where('opl_entity_type', 'establishment')->where('opl_entity_id', $listing->lst_id)->latest('opl_id')->first();
    expect($offLog->opl_action)->toBe('update');
    expect($offLog->usr_id)->toBe($owner->usr_id);
    expect($offLog->opl_old_values)->toBe(['lst_is_qr_enabled' => true]);
    expect($offLog->opl_new_values)->toBe(['lst_is_qr_enabled' => false]);
    expect($offLog->opl_reason)->toBe('QR check-in switched off');

    // Public page refuses; the establishment's QR page offers to turn it back on.
    test()->get(route('lgu.establishmentQr', ['establishment' => $strUuid]))->assertSee('This establishment is not accepting registrations');
    test()->actingAs($owner)->get(route('establishment.qr'))->assertSee('QR check-in is turned off')->assertSee('Turn QR check-in back on');

    test()->actingAs($owner)->patch(route('qrCodes.updateStatus', $listing), ['is_enabled' => '1'])->assertRedirect();

    expect($listing->fresh()->lst_is_qr_enabled)->toBeTrue();
    expect($listing->fresh()->lst_uuid)->toBe($strUuid);
    $onLog = OperationLog::query()->where('opl_entity_type', 'establishment')->where('opl_entity_id', $listing->lst_id)->latest('opl_id')->first();
    expect($onLog->opl_new_values)->toBe(['lst_is_qr_enabled' => true]);
    test()->get(route('lgu.establishmentQr', ['establishment' => $strUuid]))->assertSee('establishment-qr-form', false);
});

test('repeating the current QR state changes nothing and writes no audit log', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    test()->actingAs($listing->establishmentUser)->patch(route('qrCodes.updateStatus', $listing), ['is_enabled' => '1'])->assertRedirect();

    expect(OperationLog::query()->where('opl_entity_type', 'establishment')->where('opl_entity_id', $listing->lst_id)->count())->toBe(0);
});

test('the LGU can switch QR check-in for its own municipality only; the PTO and other establishments cannot', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $baganga = qrEndpointMunicipality('BAGANGA', 'Baganga');
    $matiListing = qrEndpointListing($mati, ['lst_name' => 'Mati Resort']);
    $otherMatiListing = qrEndpointListing($mati, ['lst_name' => 'Other Mati Resort']);
    $bagangaListing = qrEndpointListing($baganga, ['lst_name' => 'Baganga Resort']);

    $matiLgu = qrEndpointUser(UserRole::Lgu, $mati);

    test()->actingAs($matiLgu)->patch(route('qrCodes.updateStatus', $matiListing), ['is_enabled' => '0'])->assertRedirect();
    expect($matiListing->fresh()->lst_is_qr_enabled)->toBeFalse();

    test()->actingAs($matiLgu)->patch(route('qrCodes.updateStatus', $bagangaListing), ['is_enabled' => '0'])->assertForbidden();
    test()->actingAs(qrEndpointUser(UserRole::PtoAdministrator))->patch(route('qrCodes.updateStatus', $bagangaListing), ['is_enabled' => '0'])->assertForbidden();
    test()->actingAs($matiListing->establishmentUser)->patch(route('qrCodes.updateStatus', $otherMatiListing), ['is_enabled' => '0'])->assertForbidden();

    expect($bagangaListing->fresh()->lst_is_qr_enabled)->toBeTrue();
    expect($otherMatiListing->fresh()->lst_is_qr_enabled)->toBeTrue();
});

test('the QR switch rejects a missing or non-boolean value and applies to destination accounts like establishments', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $listing = qrEndpointListing($mati);

    test()->actingAs($listing->establishmentUser)->patch(route('qrCodes.updateStatus', $listing), ['is_enabled' => 'maybe'])
        ->assertSessionHasErrors('is_enabled');
    expect($listing->fresh()->lst_is_qr_enabled)->toBeTrue();

    $destination = qrEndpointListing($mati, ['lst_name' => 'Dahican Beach', 'lst_category' => 'destinations', 'lst_status' => 'Active'], false);
    qrEndpointUser(UserRole::Establishment, $mati, $destination);
    test()->actingAs(qrEndpointUser(UserRole::Lgu, $mati))->patch(route('qrCodes.updateStatus', $destination), ['is_enabled' => '0'])->assertRedirect();
    expect($destination->fresh()->lst_is_qr_enabled)->toBeFalse();

    // Another municipality's LGU is still refused.
    $baganga = qrEndpointMunicipality('BAGANGA', 'Baganga');
    test()->actingAs(qrEndpointUser(UserRole::Lgu, $baganga))->patch(route('qrCodes.updateStatus', $destination), ['is_enabled' => '1'])->assertForbidden();
});

// --- Screens wired to the QR endpoints (Phase 5) ---

test('getQrStatus explains why a QR is or is not usable', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $active = qrEndpointListing($mati, ['lst_name' => 'Active Inn']);
    $switchedOff = qrEndpointListing($mati, ['lst_name' => 'Paused Inn']);
    $switchedOff->forceFill(['lst_is_qr_enabled' => false])->save();
    $paper = qrEndpointListing($mati, ['lst_name' => 'Paper Inn'], false);
    $onlineWithoutAccount = qrEndpointListing($mati, ['lst_name' => 'Online Inn'], false);
    $onlineWithoutAccount->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();
    $suspendedAccount = qrEndpointListing($mati, ['lst_name' => 'Suspended Account Inn']);
    $suspendedAccount->establishmentUser->update(['usr_status' => 'Inactive']);
    // QR does not depend on the destination listing being Published.
    $draft = qrEndpointListing($mati, ['lst_name' => 'Draft Inn', 'lst_status' => 'DRAFT']);
    $suspended = qrEndpointListing($mati, ['lst_name' => 'Suspended Inn', 'lst_status' => 'Suspended']);

    expect($active->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_ACTIVE);
    expect($switchedOff->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_SWITCHED_OFF);
    expect($paper->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_MANUAL_REPORTING);
    expect($onlineWithoutAccount->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_NO_ACCOUNT);
    expect($suspendedAccount->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_NO_ACCOUNT);
    expect($draft->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_ACTIVE);
    expect($suspended->fresh()->getQrStatus())->toBe(Listing::QR_STATUS_NOT_ELIGIBLE);
});

// --- QR eligibility does not depend on publication (CLAUDE.md §9) ---

test('an Online establishment accepts QR check-in in every unpublished working status', function (string $strStatus) {
    $objListing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'), ['lst_status' => $strStatus])->fresh();

    expect($objListing->isPubliclyVisible())->toBeFalse();
    expect($objListing->isQrEnabled())->toBeTrue();
    expect($objListing->isAcceptingRegistrations())->toBeTrue();
    expect($objListing->getQrStatus())->toBe(Listing::QR_STATUS_ACTIVE);

    test()->get(route('lgu.establishmentQr', $objListing->lst_uuid))
        ->assertOk()
        ->assertSee('establishment-qr-form', false);
})->with(['DRAFT', 'FOR_LGU_REVIEW', 'FOR_PTO_REVIEW', 'FOR_CORRECTION', 'UNPUBLISHED']);

test('a Suspended or Archived establishment stays QR-disabled and its check-in saves nothing', function (string $strStatus) {
    $objListing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'), ['lst_status' => $strStatus])->fresh();

    expect($objListing->isQrEnabled())->toBeFalse();
    expect($objListing->isAcceptingRegistrations())->toBeFalse();
    expect($objListing->getQrStatus())->toBe(Listing::QR_STATUS_NOT_ELIGIBLE);

    test()->get(route('lgu.establishmentQr', $objListing->lst_uuid))->assertSee('not accepting registrations');
    test()->postJson(route('checkin.store', $objListing->lst_uuid), [
        'visitorName' => 'Jane Doe', 'visitorContact' => '0912', 'visitType' => 'Daytour',
        'totalVisitors' => 1, 'submissionKey' => (string) Str::uuid(),
    ])->assertStatus(422);
    expect(Arrival::query()->where('lst_id', $objListing->lst_id)->count())->toBe(0);
})->with(['Suspended', 'Archived']);

test('an unpublished establishment still gets no QR when another QR requirement fails', function (Closure $fnBreakRequirement, string $strExpectedStatus) {
    $objListing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'), ['lst_status' => 'DRAFT']);
    $fnBreakRequirement($objListing);
    $objListing = $objListing->fresh();

    expect($objListing->isAcceptingRegistrations())->toBeFalse();
    expect($objListing->getQrStatus())->toBe($strExpectedStatus);
    test()->get(route('lgu.establishmentQr', $objListing->lst_uuid))->assertSee('not accepting registrations');
})->with([
    'non-QR category' => [
        fn (Listing $objListing) => $objListing->forceFill(['cat_id' => Category::query()->firstOrCreate(
            ['cat_name' => 'Others'],
            ['cat_sort_order' => 9, 'cat_is_active' => true, 'cat_is_qr_enabled' => false]
        )->cat_id])->save(),
        Listing::QR_STATUS_NOT_ELIGIBLE,
    ],
    'tour guide' => [
        fn (Listing $objListing) => $objListing->forceFill(['lst_type' => config('establishment_categories.tour_guide_type')])->save(),
        Listing::QR_STATUS_NOT_ELIGIBLE,
    ],
    'inactive account' => [
        fn (Listing $objListing) => $objListing->establishmentUser->update(['usr_status' => 'Inactive']),
        Listing::QR_STATUS_NO_ACCOUNT,
    ],
    'offline (Manual/Paper) reporting' => [
        fn (Listing $objListing) => $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::ManualPaper])->save(),
        Listing::QR_STATUS_MANUAL_REPORTING,
    ],
    'QR switched off' => [
        fn (Listing $objListing) => $objListing->forceFill(['lst_is_qr_enabled' => false])->save(),
        Listing::QR_STATUS_SWITCHED_OFF,
    ],
]);

test('destination-only records keep their existing QR rule: only an Active destination is QR-enabled', function () {
    $objMati = qrEndpointMunicipality('MATI', 'City of Mati');
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Tourist Destinations'],
        ['cat_sort_order' => 0, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );
    $arrExpected = ['Active' => true, 'DRAFT' => false, 'FOR_PTO_REVIEW' => false, 'FOR_CORRECTION' => false, 'Suspended' => false, 'Archived' => false];

    foreach ($arrExpected as $strStatus => $blnIsExpectedEnabled) {
        $objDestination = qrEndpointListing($objMati, [
            'lst_name' => 'Beach '.$strStatus, 'lst_category' => 'destinations', 'cat_id' => $objCategory->cat_id, 'lst_status' => $strStatus,
        ])->fresh();

        expect($objDestination->isQrEnabled())->toBe($blnIsExpectedEnabled, "isQrEnabled for a {$strStatus} destination");
        expect($objDestination->isAcceptingRegistrations())->toBe($blnIsExpectedEnabled, "isAcceptingRegistrations for a {$strStatus} destination");
    }
});

test('the LGU Establishments page shows each own establishment\'s QR status, with view, print, download, and the on/off switch', function () {
    $mati = qrEndpointMunicipality('MATI', 'City of Mati');
    $active = qrEndpointListing($mati, ['lst_name' => 'Active Inn']);
    $switchedOff = qrEndpointListing($mati, ['lst_name' => 'Paused Inn']);
    $switchedOff->forceFill(['lst_is_qr_enabled' => false])->save();
    qrEndpointListing($mati, ['lst_name' => 'Paper Inn'], false);
    $lgu = User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => 'City of Mati LGU',
        'usr_organization_subtitle' => 'City of Mati',
        'mun_id' => $mati->mun_id,
    ]);

    test()->actingAs($lgu)->get(route('lgu.directory.establishments'))
        ->assertOk()
        ->assertSee('qr-view-'.$active->lst_id, false)
        ->assertSee(route('qrCodes.show', $active), false)
        ->assertSee(route('qrCodes.poster', $active), false)
        ->assertSee(route('qrCodes.download', $active), false)
        ->assertSee(route('qrCodes.updateStatus', $active), false)
        ->assertSee('QR off')
        ->assertSee('Turn back on')
        ->assertSee('Manual/Paper');
});

// Since the two-QR page (1846ffd) each card downloads and prints its own
// sign in the browser (initQrActions() in resources/js/establishment.js);
// the authorized qrCodes.download / qrCodes.poster endpoints serve the LGU
// and PTO views (tested above).
test('the establishment QR page offers download and print on both QR cards', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));

    $strHtml = test()->actingAs($listing->establishmentUser)->get(route('establishment.qr'))
        ->assertOk()
        ->assertSee('Tourist Arrival QR')
        ->assertSee('Feedback QR')
        ->assertSee('Turn off QR check-in')
        ->getContent();

    expect(substr_count($strHtml, 'data-qr-card-download'))->toBe(2)
        ->and(substr_count($strHtml, 'data-qr-card-print'))->toBe(2);
});

test('a QR switch that fails to save shows a danger toast, never a success-coloured one', function () {
    $listing = qrEndpointListing(qrEndpointMunicipality('MATI', 'City of Mati'));
    Log::spy();
    Listing::saving(function (): void {
        throw new RuntimeException('Simulated save failure.');
    });

    test()->actingAs($listing->establishmentUser)
        ->patch(route('qrCodes.updateStatus', $listing), ['is_enabled' => '0'])
        ->assertRedirect()
        ->assertSessionHas('toast', 'The QR check-in setting could not be saved. Please try again.')
        ->assertSessionHas('toast_tone', 'danger');

    expect($listing->fresh()->lst_is_qr_enabled)->toBeTrue();
});
