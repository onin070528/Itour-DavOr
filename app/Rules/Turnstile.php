<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Server-side verification of a Cloudflare Turnstile response token
 * against Cloudflare's siteverify endpoint, as a normal Laravel validation
 * rule on the login form.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Validates the `cf-turnstile-response` token the Turnstile widget submits
 * alongside the login form. The secret key never reaches the browser — it's
 * only ever used here, server-side, to call Cloudflare's siteverify API.
 */
class Turnstile implements ValidationRule
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    // Cloudflare's published dummy keys (for example 1x00000000000000000000AA
    // and 1x0000000000000000000000000000000AA). The always-pass test secret
    // accepts the public dummy token, so it would let anyone through.
    private const TEST_KEY_PATTERN = '/^[123]x0+[A-Z]{2}$/';

    // The only environments allowed to verify with a Cloudflare test key.
    private const TEST_KEY_ENVIRONMENTS = ['local', 'testing'];

    public function __construct(private readonly ?string $remoteIp = null) {}

    /**
     * Whether the given key is one of Cloudflare's published Turnstile test keys.
     */
    public static function isCloudflareTestKey(?string $strKey): bool
    {
        return is_string($strKey) && preg_match(self::TEST_KEY_PATTERN, $strKey) === 1;
    }

    public function validate(string $strAttribute, mixed $value, Closure $fnFail): void
    {
        if (! is_string($value) || $value === '') {
            $fnFail('Please complete the verification check.');

            return;
        }

        // Fail closed when a development test secret reaches any environment
        // other than local or testing, so test keys can never weaken a real
        // deployment. The key value itself is never logged.
        $strSecret = config('services.turnstile.secret_key');
        $blnIsTestKeyRefused = self::isCloudflareTestKey($strSecret)
            && ! app()->environment(self::TEST_KEY_ENVIRONMENTS);

        if ($blnIsTestKeyRefused) {
            Log::error('Turnstile verification refused: a Cloudflare test secret key is configured outside the local environment.');

            $fnFail('Verification check failed. Please try again.');

            return;
        }

        try {
            $objResponse = Http::asForm()->post(self::VERIFY_URL, [
                'secret' => $strSecret,
                'response' => $value,
                'remoteip' => $this->remoteIp,
            ]);

            if (! $objResponse->successful() || ! ($objResponse->json('success') === true)) {
                Log::warning('Turnstile verification failed.', [
                    'status' => $objResponse->status(),
                    'response' => $objResponse->json(),
                ]);

                $fnFail('Verification check failed. Please try again.');
            }
        } catch (\Throwable $objException) {
            Log::error('Turnstile verification request failed.', ['exception' => $objException]);

            $fnFail('Verification check failed. Please try again.');
        }
    }
}
