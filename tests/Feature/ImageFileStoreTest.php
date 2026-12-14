<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — App\Services\ImageFileStore and ImgbbImageHost: photos
 * go to the ordinary disk unless the off-container host is switched on and
 * keyed, the host's URL is kept instead of a path, a hosted photo is never
 * deleted or network-checked, and the API key never leaves the request.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Exceptions\ImageStorageFailedException;
use App\Services\ImageFileStore;
use App\Services\ImgbbImageHost;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Switches the host on with a fake key. No test ever reaches ImgBB: every
 * call is faked.
 */
function imgbbEnabled(): void
{
    config(['services.imgbb.enabled' => true, 'services.imgbb.key' => 'test-key']);
}

test('photos go to the ordinary disk while the photo host is off', function () {
    Storage::fake('local');
    config(['services.imgbb.enabled' => false, 'services.imgbb.key' => 'test-key']);
    Http::fake();

    $strReference = (new ImageFileStore)->put('local', 'event-images/photo.jpg', 'image-bytes');

    expect($strReference)->toBe('event-images/photo.jpg');
    expect(ImageFileStore::isRemote($strReference))->toBeFalse();
    Storage::disk('local')->assertExists('event-images/photo.jpg');
    Http::assertNothingSent();
});

test('the host stays off when it is switched on but has no key', function () {
    Storage::fake('local');
    config(['services.imgbb.enabled' => true, 'services.imgbb.key' => '']);
    Http::fake();

    expect((new ImgbbImageHost)->isEnabled())->toBeFalse();
    expect((new ImageFileStore)->put('local', 'event-images/photo.jpg', 'image-bytes'))->toBe('event-images/photo.jpg');
    Http::assertNothingSent();
});

test('with the host on, the photo is uploaded and its URL is kept instead of a path', function () {
    Storage::fake('local');
    imgbbEnabled();
    Http::fake(['api.imgbb.com/*' => Http::response(['success' => true, 'data' => ['url' => 'https://i.ibb.co/abc/photo.jpg']], 200)]);

    $strReference = (new ImageFileStore)->put('local', 'event-images/photo.jpg', 'image-bytes');

    expect($strReference)->toBe('https://i.ibb.co/abc/photo.jpg');
    expect(ImageFileStore::isRemote($strReference))->toBeTrue();
    Storage::disk('local')->assertMissing('event-images/photo.jpg');

    Http::assertSent(function (Request $objRequest) {
        // The photo is sent base64-encoded under a name that is never the
        // uploader's own filename, and the key travels in the query string.
        expect($objRequest['image'])->toBe(base64_encode('image-bytes'));
        expect($objRequest['name'])->toBe('photo.jpg');

        return str_contains($objRequest->url(), 'key=test-key');
    });
});

test('an unreachable or nonsense host answer fails cleanly without a path', function (array $arrResponse, int $intStatus) {
    imgbbEnabled();
    Http::fake(['api.imgbb.com/*' => Http::response($arrResponse, $intStatus)]);

    expect(fn () => (new ImageFileStore)->put('local', 'event-images/photo.jpg', 'image-bytes'))
        ->toThrow(ImageStorageFailedException::class);
})->with([
    'server error' => [[], 500],
    'no url in the answer' => [[['success' => false]], 200],
    'url that is not https' => [[['data' => ['url' => 'javascript:alert(1)']]], 200],
]);

test('a hosted photo counts as present and is never deleted, a disk photo is', function () {
    Storage::fake('local');
    Storage::disk('local')->put('event-images/photo.jpg', 'image-bytes');
    imgbbEnabled();
    Http::fake();

    $objStore = new ImageFileStore;

    expect($objStore->exists('local', 'https://i.ibb.co/abc/photo.jpg'))->toBeTrue();
    expect($objStore->exists('local', 'event-images/photo.jpg'))->toBeTrue();
    expect($objStore->exists('local', null))->toBeFalse();

    // A hosted photo cannot be deleted with an API key alone: the call is a
    // no-op for it and still removes the disk file beside it.
    $objStore->delete('local', ['https://i.ibb.co/abc/photo.jpg', 'event-images/photo.jpg']);

    Storage::disk('local')->assertMissing('event-images/photo.jpg');
    Http::assertNothingSent();
});

test('a hosted photo is read back through the host, a disk photo from the disk', function () {
    Storage::fake('local');
    Storage::disk('local')->put('event-images/photo.jpg', 'disk-bytes');
    imgbbEnabled();
    Http::fake(['i.ibb.co/*' => Http::response('hosted-bytes', 200)]);

    $objStore = new ImageFileStore;

    expect($objStore->contents('local', 'https://i.ibb.co/abc/photo.jpg'))->toBe('hosted-bytes');
    expect($objStore->contents('local', 'event-images/photo.jpg'))->toBe('disk-bytes');
});

test('a hosted photo is fetched once and then served from the cache', function () {
    imgbbEnabled();
    Http::fake(['i.ibb.co/*' => Http::response('hosted-bytes', 200)]);

    $objStore = new ImageFileStore;

    expect($objStore->contents('local', 'https://i.ibb.co/abc/photo.jpg'))->toBe('hosted-bytes');
    expect($objStore->contents('local', 'https://i.ibb.co/abc/photo.jpg'))->toBe('hosted-bytes');

    Http::assertSentCount(1);
});

test('a photo too large to cache is still served, and asked for each time', function () {
    imgbbEnabled();
    config(['services.imgbb.max_cached_bytes' => 4]);
    Http::fake(['i.ibb.co/*' => Http::response('hosted-bytes', 200)]);

    $objStore = new ImageFileStore;

    expect($objStore->contents('local', 'https://i.ibb.co/abc/big.jpg'))->toBe('hosted-bytes');
    expect($objStore->contents('local', 'https://i.ibb.co/abc/big.jpg'))->toBe('hosted-bytes');

    Http::assertSentCount(2);
});
