<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the landing page shows no star ratings and no tourist
 * feedback cards, even when rated feedback exists (ratings stay on the
 * listing pages).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Listing;
use App\Models\Municipality;
use App\Models\QrFeedback;
use Illuminate\Support\Str;

function landingFeedbackListing(string $strName, string $strStatus = 'PUBLISHED'): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);

    return Listing::query()->create([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_barangay' => 'Brgy. Dahican',
        'lst_category' => 'accommodation',
        'lst_municipality' => 'City of Mati',
        'mun_id' => $objMunicipality->mun_id,
        'lst_status' => $strStatus,
    ]);
}

test('the landing page shows no star ratings, even when rated feedback exists', function () {
    $objPublic = landingFeedbackListing('Landing Public Resort');
    $objDraft = landingFeedbackListing('Landing Draft Resort', 'DRAFT');

    QrFeedback::factory()->create(['lst_id' => $objPublic->lst_id, 'fbk_rating' => 5, 'fbk_text' => 'Wonderful stay by the sea', 'fbk_name' => 'Secret Name']);
    QrFeedback::factory()->negative()->create(['lst_id' => $objPublic->lst_id, 'fbk_text' => 'Disappointing visit']);
    QrFeedback::factory()->create(['lst_id' => $objDraft->lst_id, 'fbk_rating' => 5, 'fbk_text' => 'Hidden draft praise']);

    test()->get(route('home'))
        ->assertOk()
        ->assertDontSee('ti-star', false)
        ->assertDontSee('out of 5 stars')
        ->assertDontSee('5/5')
        ->assertDontSee('1/5')
        ->assertDontSee('What tourists are saying')
        ->assertDontSee('Wonderful stay by the sea')
        ->assertDontSee('Hidden draft praise')
        ->assertDontSee('Secret Name');
});

test('the landing page hides the feedback section when there is no feedback', function () {
    test()->get(route('home'))
        ->assertOk()
        ->assertDontSee('What tourists are saying');
});
