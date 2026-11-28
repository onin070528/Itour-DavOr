<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — Ori chatbot answers from the local knowledge base only.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function chatbotListing(string $strName, array $arrOverrides = []): Listing
{
    test()->seed(CategorySeeder::class);
    $objCategory = Category::query()->where('cat_name', 'Tourist Destinations')->firstOrFail();

    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_description' => "About {$strName}.",
        'lst_status' => 'Active',
        'lst_owner_name' => 'Secret Owner',
    ], $arrOverrides));
}

test('an out-of-scope question gets the apology and no outside call is made', function () {
    Http::fake();

    $objResponse = $this->postJson(route('chatbot.ask'), ['message' => 'Who won the basketball game last night?']);

    $objResponse->assertOk()
        ->assertJson(['in_scope' => false, 'reply' => config('chatbot.apology')]);
    Http::assertNothingSent();
});

test('a knowledge base question is answered', function () {
    $this->postJson(route('chatbot.ask'), ['message' => 'How do I give feedback?'])
        ->assertOk()
        ->assertJson(['in_scope' => true])
        ->assertJsonPath('links.0.url', route('feedback.create'));
});

test('destination questions list only published listings for the named municipality', function () {
    Municipality::query()->create(['mun_name' => 'City of Mati', 'mun_code' => 'MATI']);
    chatbotListing('Dahican Beach');
    chatbotListing('Draft Cove', ['lst_status' => 'DRAFT']);
    chatbotListing('Cateel Falls', ['lst_municipality' => 'Cateel']);

    $objResponse = $this->postJson(route('chatbot.ask'), ['message' => 'What places can I visit in Mati?'])->assertOk();
    $strReply = $objResponse->json('reply');

    expect($strReply)->toContain('Dahican Beach')
        ->not->toContain('Draft Cove')
        ->not->toContain('Cateel Falls');
});

test('naming a listing describes it without private fields', function () {
    $objListing = chatbotListing('Sleeping Dinosaur');

    $objResponse = $this->postJson(route('chatbot.ask'), ['message' => 'Tell me about Sleeping Dinosaur'])->assertOk();

    expect($objResponse->json('reply'))->toContain('Sleeping Dinosaur')->not->toContain('Secret Owner')->not->toContain((string) $objListing->lst_uuid);
});

test('an unpublished listing is never described', function () {
    chatbotListing('Hidden Lagoon', ['lst_status' => 'DRAFT']);

    $this->postJson(route('chatbot.ask'), ['message' => 'Tell me about Hidden Lagoon'])
        ->assertOk()
        ->assertJson(['in_scope' => false]);
});

test('the message is required and length limited', function () {
    $this->postJson(route('chatbot.ask'), [])->assertUnprocessable();
    $this->postJson(route('chatbot.ask'), ['message' => str_repeat('a', 301)])->assertUnprocessable();
});
