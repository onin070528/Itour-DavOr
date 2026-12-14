<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for an append-only authentication/account-security
 * event row. See App\Support\SecurityLogger for the write path — rows should
 * not be created directly from controllers.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\AppendOnly;
use Database\Factories\SecurityLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('tbl_security_logs', key: 'sec_id')]
#[Fillable(['sec_event_type', 'usr_id', 'sec_attempted_email', 'sec_target_user_id', 'mun_id', 'sec_ip_address', 'sec_user_agent', 'sec_details'])]
class SecurityLog extends Model
{
    /** @use HasFactory<SecurityLogFactory> */
    use AppendOnly, HasFactory;

    public const CREATED_AT = 'sec_created_at';

    public const UPDATED_AT = null;

    /**
     * The closed sec_event_type vocabulary — the single source of truth for
     * filter-input validation and the Audit Logs page's badge colors.
     */
    public const EVENT_TYPES = [
        'login_success', 'login_failed', 'logout', 'password_changed',
        'password_reset_requested', 'password_reset_completed',
        'otp_sent', 'otp_failed', 'otp_verified',
        'account_created', 'account_approved', 'account_suspended', 'account_reactivated',
        'role_changed', 'access_denied',
    ];

    /**
     * Routine sign-in events: hidden from the PTO's Audit Logs unless the
     * "Include routine sign-ins" toggle is on, and never shown to an LGU.
     */
    public const ROUTINE_EVENT_TYPES = ['login_success', 'logout', 'otp_sent', 'otp_verified'];

    /**
     * The event types each role's Audit Logs page shows, keyed by the
     * UserRole value — the single source of truth for the table, the
     * summary cards, the event filter, and the CSV export.
     * PTO: security and account events (routine sign-ins only on request).
     * LGU: access denials and the establishment accounts it manages.
     * Establishment: every event of its own account ("My Login History").
     */
    public const EVENT_TYPES_FOR_ROLE = [
        'pto_administrator' => [
            'login_failed', 'password_changed', 'password_reset_requested', 'password_reset_completed',
            'otp_failed', 'account_created', 'account_approved', 'account_suspended', 'account_reactivated',
            'role_changed', 'access_denied',
        ],
        'lgu' => [
            'access_denied', 'account_created', 'account_approved', 'account_suspended', 'account_reactivated',
            'role_changed',
        ],
        'establishment' => self::EVENT_TYPES,
    ];

    protected function casts(): array
    {
        return [
            'sec_details' => 'array',
        ];
    }

    /**
     * The account that performed the action (null for a failed login on an
     * unknown email — see sec_attempted_email).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usr_id', 'usr_id');
    }

    /**
     * The account that was acted on, e.g. the account an admin suspended.
     * Distinct from `user` (the acting admin) — the two are the same only
     * for self-service events like a user's own login/logout.
     */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sec_target_user_id', 'usr_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class, 'mun_id', 'mun_id');
    }

    /**
     * Badge tone for the Audit Logs page — see resources/views/components/
     * dashboard/status-badge.blade.php for the tone => classes mapping.
     */
    public static function badgeTone(string $strEventType): string
    {
        return match ($strEventType) {
            'login_success', 'otp_verified' => 'success',
            'return', 'unlock', 'password_reset_requested', 'account_suspended' => 'warning',
            'login_failed', 'otp_failed', 'access_denied' => 'danger',
            'account_created', 'password_changed', 'role_changed' => 'info',
            'account_approved' => 'success',
            default => 'neutral',
        };
    }

    /**
     * PTO sees every row. LGU sees only its own security events plus those
     * of establishment_owner accounts in its own municipality — checked on
     * whichever side (user/target_user) of the row an Establishment account
     * would appear on. Establishment sees only its own login history.
     * Default deny for any other role. An LGU without a municipality sees
     * only its own events — never every establishment account whose
     * municipality is also missing.
     */
    public function scopeVisibleTo(Builder $objQuery, User $objViewer): Builder
    {
        $blnHasMunicipality = $objViewer->mun_id !== null;

        return match ($objViewer->usr_role) {
            UserRole::PtoAdministrator => $objQuery,
            UserRole::Lgu => $objQuery->where(function (Builder $objQuery) use ($objViewer, $blnHasMunicipality) {
                $objQuery->where('usr_id', $objViewer->usr_id)
                    ->orWhere('sec_target_user_id', $objViewer->usr_id);

                if ($blnHasMunicipality) {
                    $objQuery->orWhereHas('user', fn (Builder $objQuery2) => $objQuery2->where('usr_role', UserRole::Establishment)->where('mun_id', $objViewer->mun_id))
                        ->orWhereHas('targetUser', fn (Builder $objQuery2) => $objQuery2->where('usr_role', UserRole::Establishment)->where('mun_id', $objViewer->mun_id));
                }
            }),
            UserRole::Establishment => $objQuery->where('usr_id', $objViewer->usr_id),
            default => $objQuery->whereRaw('1 = 0'),
        };
    }

    /**
     * The event types the viewer's role is shown (EVENT_TYPES_FOR_ROLE), in
     * EVENT_TYPES order. Routine sign-ins are added only for the PTO and
     * only when asked; any other role ignores $blnIncludeRoutine.
     *
     * @return list<string>
     */
    public static function eventTypesFor(User $objViewer, bool $blnIncludeRoutine = false): array
    {
        $arrAllowed = self::EVENT_TYPES_FOR_ROLE[$objViewer->usr_role?->value] ?? [];
        $blnAddRoutine = $blnIncludeRoutine && $objViewer->usr_role === UserRole::PtoAdministrator;

        if ($blnAddRoutine) {
            $arrAllowed = [...$arrAllowed, ...self::ROUTINE_EVENT_TYPES];
        }

        return array_values(array_intersect(self::EVENT_TYPES, $arrAllowed));
    }

    /**
     * Only the event types relevant to the viewer's role. Used together with
     * scopeVisibleTo(), which decides whose rows; this decides which kinds.
     */
    public function scopeRelevantTo(Builder $objQuery, User $objViewer, bool $blnIncludeRoutine = false): Builder
    {
        return $objQuery->whereIn('sec_event_type', self::eventTypesFor($objViewer, $blnIncludeRoutine));
    }
}
