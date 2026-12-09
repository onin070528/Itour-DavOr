<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Middleware that restricts a route to one or more account roles.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Support\SecurityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Restrict a route to users whose role matches one of the given roles.
     *
     * Usage: ->middleware('role:pto_administrator') or ->middleware('role:lgu,establishment')
     *
     * A signed-in user with another role gets 403, and the refusal is
     * recorded through SecurityLogger::accessDenied() (CLAUDE.md section 5).
     */
    public function handle(Request $objRequest, Closure $fnNext, string ...$roles): Response
    {
        $objUser = $objRequest->user();

        $blnAllowed = collect($roles)
            ->map(fn (string $strRole) => UserRole::from($strRole))
            ->contains($objUser?->usr_role);

        if (! $blnAllowed) {
            $this->_logDenial($objRequest, $roles);
        }

        abort_unless($blnAllowed, 403);

        return $fnNext($objRequest);
    }

    /**
     * Record the refused role check: the user's role, the roles the route
     * requires, and the route name (or its path; never the query string or
     * other request data). SecurityLogger adds the user id and IP address.
     * Guests are not logged here; the auth middleware handles them first.
     *
     * @param  array<int, string>  $arrRequiredRoles
     */
    private function _logDenial(Request $objRequest, array $arrRequiredRoles): void
    {
        $objUser = $objRequest->user();

        if ($objUser === null) {
            return;
        }

        SecurityLogger::accessDenied($objUser, 'role_required', null, null, [
            'user_role' => $objUser->usr_role?->value,
            'required_roles' => $arrRequiredRoles,
            'route' => $objRequest->route()?->getName() ?? '/'.ltrim($objRequest->path(), '/'),
        ]);
    }
}
