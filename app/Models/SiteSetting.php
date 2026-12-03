<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_site_settings, editable site-wide text.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Throwable;

#[Table('tbl_site_settings', key: 'sts_id')]
#[Fillable(['sts_key', 'sts_value'])]
class SiteSetting extends Model
{
    public const CREATED_AT = 'sts_created_at';

    public const UPDATED_AT = 'sts_updated_at';

    public const FOOTER_ATTRIBUTION = 'footer_attribution';

    /**
     * The stored text, or null. A failed read never breaks a public page.
     */
    public static function valueOf(string $strKey): ?string
    {
        try {
            return self::query()->where('sts_key', $strKey)->value('sts_value');
        } catch (Throwable $errQuery) {
            report($errQuery);

            return null;
        }
    }
}
