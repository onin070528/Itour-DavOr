<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Single write path for App\Models\SecurityLog rows. Called from
 * app/Listeners (Laravel's own auth events plus this app's account-lifecycle
 * events), not directly from controllers, so every security event is logged
 * exactly once in exactly one place.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Enums\UserRole;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Throwable;

class SecurityLogger
{
    /** Request attribute: a denial was already recorded for this request. */
    private const REQUEST_DENIAL_LOGGED = 'security_logger.denial_logged';

    /** Request attribute: the last policy check that said no in this request. */
    private const REQUEST_LAST_POLICY_DENIAL = 'security_logger.last_policy_denial';

    /** The same refusal by the same user is recorded once in this window. */
    private const DENIAL_DEDUPE_SECONDS = 30;

    public static function loginSuccess(User $objUser): void
    {
        self::write('login_success', user: $objUser);
    }

    /**
     * @param  string|null  $strReason  Non-sensitive context only, e.g.
     *                                  'invalid_credentials' or
     *                                  'account_suspended' — never a password.
     */
    public static function loginFailed(?User $objUser, ?string $strAttemptedEmail, ?string $strReason = null): void
    {
        self::write('login_failed', user: $objUser, attemptedEmail: $objUser ? null : $strAttemptedEmail, details: $strReason ? ['reason' => $strReason] : []);
    }

    public static function logout(User $objUser): void
    {
        self::write('logout', user: $objUser);
    }

    public static function passwordChanged(User $objUser): void
    {
        self::write('password_changed', user: $objUser);
    }

    public static function passwordResetRequested(User $objUser): void
    {
        self::write('password_reset_requested', user: $objUser);
    }

    public static function passwordResetCompleted(User $objUser): void
    {
        self::write('password_reset_completed', user: $objUser);
    }

    public static function accountCreated(User $objActor, User $objAccount): void
    {
        self::write('account_created', user: $objActor, targetUser: $objAccount);
    }

    /**
     * @param  string  $strNewStatus  'Active' or 'Inactive'.
     */
    public static function accountStatusChanged(User $objActor, User $objAccount, string $strNewStatus): void
    {
        self::write($strNewStatus === 'Inactive' ? 'account_suspended' : 'account_reactivated', user: $objActor, targetUser: $objAccount);
    }

    /**
     * Records a denied authorization attempt without recording request
     * payloads or other sensitive data. $arrExtraDetails adds caller-chosen,
     * non-sensitive context (for example the role check's route and roles).
     *
     * @param  array<string, mixed>  $arrExtraDetails
     */
    public static function accessDenied(User $objUser, string $strAbility, ?string $strResource = null, ?int $intTargetMunicipalityId = null, array $arrExtraDetails = []): void
    {
        // The request-level marker: the 403 this denial leads to is not
        // recorded a second time by forbiddenResponse().
        self::_markDenialLogged();

        self::write('access_denied', user: $objUser, details: array_filter([
            'ability' => $strAbility,
            'resource' => $strResource,
            'target_municipality_id' => $intTargetMunicipalityId,
            ...$arrExtraDetails,
        ], static fn (mixed $mixedValue): bool => $mixedValue !== null));
    }

    /**
     * A policy check denied for an LGU account — recorded as access_denied
     * with the ability, the target's class, and the target's municipality.
     * Other roles are not recorded here. Used by the photo actions that
     * call ImagePolicy directly (photo upload and reorder).
     */
    public static function lguPolicyDenied(User $objUser, string $strAbility, mixed $mixTarget = null): void
    {
        if (! $objUser->isLgu()) {
            return;
        }

        $intTargetMunicipalityId = is_object($mixTarget) && isset($mixTarget->mun_id)
            ? (int) $mixTarget->mun_id
            : null;

        self::accessDenied($objUser, $strAbility, is_object($mixTarget) ? $mixTarget::class : null, $intTargetMunicipalityId);
    }

    /**
     * Remembers — in memory, for this request only — the last policy check
     * that said no. Nothing is written here: an ordinary "may this user
     * see the Verify button?" check that says no is not a denied access.
     * Only a request that actually ends in a 403 is recorded, by
     * forbiddenResponse(), with these details. Called from Gate::after
     * (AppServiceProvider).
     */
    public static function rememberPolicyDenial(User $objUser, string $strAbility, mixed $mixTarget = null): void
    {
        try {
            Request::instance()->attributes->set(self::REQUEST_LAST_POLICY_DENIAL, [
                'ability' => $strAbility,
                'resource' => is_object($mixTarget) ? $mixTarget::class : null,
                'target_municipality_id' => is_object($mixTarget) && isset($mixTarget->mun_id) ? (int) $mixTarget->mun_id : null,
                'target_key' => $mixTarget instanceof Model ? (string) $mixTarget->getKey() : '',
            ]);
        } catch (Throwable) {
            // Remembering is best effort; it never affects the check itself.
        }
    } // end rememberPolicyDenial

    /**
     * Records a request that ended in 403 — the genuine refusal, at the
     * point it fails (bootstrap/app.php). Same scope as before E1: a policy
     * denial for an LGU account (cross-municipality, PTO-only actions such
     * as archive); other roles' refusals are logged only where the code
     * calls accessDenied() itself. Recorded at most once per request
     * (skipped when the code that refused it already called accessDenied()),
     * and the same refusal by the same user is recorded once per short
     * window, so a page retried or reloaded does not flood the log. Never
     * throws: a logging failure must not turn the 403 into a 500.
     */
    public static function forbiddenResponse(HttpRequest $objRequest): void
    {
        try {
            $objUser = $objRequest->user();
            $blnIsAlreadyLogged = (bool) $objRequest->attributes->get(self::REQUEST_DENIAL_LOGGED, false);
            $arrDenial = $objRequest->attributes->get(self::REQUEST_LAST_POLICY_DENIAL);
            $blnIsLguPolicyDenial = $objUser instanceof User && $objUser->isLgu() && is_array($arrDenial);

            if (! $blnIsLguPolicyDenial || $blnIsAlreadyLogged) {
                return;
            }

            if (! self::_isFirstWithinWindow($objUser, $arrDenial, $objRequest)) {
                self::_markDenialLogged();

                return;
            }

            self::accessDenied($objUser, $arrDenial['ability'], $arrDenial['resource'], $arrDenial['target_municipality_id']);
        } catch (Throwable $objException) {
            Log::error('Failed to record a forbidden response.', ['exception' => $objException]);
        }
    } // end forbiddenResponse

    /**
     * Whether this refusal (same user, ability, target, URL and real HTTP
     * method) has not been recorded within the dedupe window. A cache failure counts as
     * "first", so the refusal is still recorded.
     *
     * @param  array<string, mixed>  $arrDenial
     */
    private static function _isFirstWithinWindow(User $objUser, array $arrDenial, HttpRequest $objRequest): bool
    {
        $strKey = 'security-denial:'.sha1(implode('|', [
            $objUser->usr_id,
            $arrDenial['ability'],
            $arrDenial['resource'] ?? '',
            $arrDenial['target_key'] ?? '',
            $objRequest->getRealMethod(),
            $objRequest->path(),
        ]));

        try {
            return Cache::add($strKey, true, self::DENIAL_DEDUPE_SECONDS);
        } catch (Throwable) {
            return true;
        }
    } // end _isFirstWithinWindow

    /** Sets the request-level "a denial was recorded" marker. */
    private static function _markDenialLogged(): void
    {
        try {
            Request::instance()->attributes->set(self::REQUEST_DENIAL_LOGGED, true);
        } catch (Throwable) {
            // Best effort only.
        }
    } // end _markDenialLogged

    public static function roleChanged(User $objActor, User $objAccount, UserRole $objFromRole, UserRole $objToRole): void
    {
        self::write('role_changed', user: $objActor, targetUser: $objAccount, details: [
            'from' => $objFromRole->value,
            'to' => $objToRole->value,
        ]);
    }

    /**
     * @param  array<string, mixed>  $details  Short, non-sensitive context only.
     */
    private static function write(
        string $eventType,
        ?User $user = null,
        ?string $attemptedEmail = null,
        ?User $targetUser = null,
        array $details = [],
    ): void {
        try {
            SecurityLog::query()->create([
                'sec_event_type' => $eventType,
                'usr_id' => $user?->usr_id,
                'sec_attempted_email' => $attemptedEmail,
                'sec_target_user_id' => $targetUser?->usr_id,
                'mun_id' => $user?->mun_id ?? $targetUser?->mun_id,
                'sec_ip_address' => Request::ip(),
                'sec_user_agent' => Str::limit((string) Request::userAgent(), 255, ''),
                'sec_details' => $details ?: null,
            ]);
        } catch (Throwable $objException) {
            // Never let a logging failure break the action it's logging.
            Log::error('Failed to write security log.', ['event_type' => $eventType, 'exception' => $objException]);
        }
    }
}
