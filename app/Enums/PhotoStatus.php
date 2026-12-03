<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Rights status of a published photo.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Enums;

enum PhotoStatus: string
{
    case Sourced = 'sourced';
    case Approved = 'approved';
    case SuppliedByClient = 'supplied_by_client';
    case Own = 'own';

    public function label(): string
    {
        return match ($this) {
            self::Sourced => 'Sourced (permission not yet given)',
            self::Approved => 'Approved',
            self::SuppliedByClient => 'Supplied by client',
            self::Own => 'Our own photo',
        };
    }
}
