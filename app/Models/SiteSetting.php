<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_site_settings, editable site-wide text.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Support\OperationLogger;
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
     * The About Davao Oriental section's keys.
     *
     * @var array<int, string>
     */
    public const ABOUT_KEYS = [
        'about_label', 'about_heading', 'about_intro',
        'about_fact_1_value', 'about_fact_1_label', 'about_fact_2_value', 'about_fact_2_label',
        'about_fact_3_value', 'about_fact_3_label', 'about_fact_4_value', 'about_fact_4_label',
        'about_link_url',
    ];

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

    /**
     * Several stored values by key (missing keys are absent). A failed read
     * returns none, so a public page never breaks.
     *
     * @param  array<int, string>  $arrKeys
     * @return array<string, ?string>
     */
    public static function valuesOf(array $arrKeys): array
    {
        try {
            return self::query()->whereIn('sts_key', $arrKeys)->pluck('sts_value', 'sts_key')->all();
        } catch (Throwable $errQuery) {
            report($errQuery);

            return [];
        }
    }

    /**
     * Saves one value with who changed it, and records the change in the
     * operation log. Unchanged values are not written.
     */
    public static function store(User $objUser, string $strKey, ?string $strValue): void
    {
        $objSetting = self::query()->firstOrNew(['sts_key' => $strKey]);

        if ($objSetting->exists && $objSetting->sts_value === $strValue) {
            return;
        }

        $arrBefore = $objSetting->getOriginal();
        $objSetting->forceFill(['sts_value' => $strValue, 'sts_updated_by' => $objUser->usr_id])->save();

        OperationLogger::updated($objUser, 'site_setting', $objSetting->sts_id, null, null, OperationLogger::diff($arrBefore, $objSetting));
    }
}
