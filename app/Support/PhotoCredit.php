<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validation and public display rules for photo credits.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Enums\PhotoStatus;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use Illuminate\Validation\Rule;
use Throwable;

class PhotoCredit
{
    /**
     * Rules of the four credit form fields. A credit is required unless the
     * photo is our own.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $strOwn = PhotoStatus::Own->value;

        return [
            'photo_status' => ['required', Rule::enum(PhotoStatus::class)],
            'credit' => ['nullable', 'required_unless:photo_status,'.$strOwn, 'string', 'max:255'],
            'credit_short' => ['nullable', 'string', 'max:50'],
            'source_url' => ['nullable', 'string', 'max:500', 'url:https'],
        ];
    }

    /**
     * What a public badge shows, or null when there is no badge.
     *
     * @return array{credit: string, short: string, url: ?string}|null
     */
    public static function forDisplay(?string $strCredit, ?string $strShort, ?string $strUrl, ?string $strStatus): ?array
    {
        if (blank($strCredit) || blank($strStatus) || $strStatus === PhotoStatus::Own->value) {
            return null;
        }

        return [
            'credit' => $strCredit,
            'short' => filled($strShort) ? $strShort : $strCredit,
            'url' => str_starts_with((string) $strUrl, 'https://') ? $strUrl : null,
        ];
    }

    /**
     * The credit of the photo a listing's public card shows: its cover
     * upload when it has one, otherwise its fallback photo.
     *
     * @return array{credit: string, short: string, url: ?string}|null
     */
    public static function forListingCover(Listing $objListing): ?array
    {
        $objCover = $objListing->publishedGalleryImages()->firstWhere('img_is_cover', true);

        if ($objCover !== null) {
            return self::forDisplay($objCover->img_credit, $objCover->img_photo_credit_short, $objCover->img_photo_source_url, $objCover->img_photo_status);
        }

        if ($objListing->lst_image === null) {
            return null;
        }

        return self::forDisplay($objListing->lst_photo_credit, $objListing->lst_photo_credit_short, $objListing->lst_photo_source_url, $objListing->lst_photo_status);
    }

    /**
     * Whether any published photo is not our own, in the hero config or the
     * database. A failure hides the footer line instead of breaking pages.
     */
    public static function isAttributionNeeded(): bool
    {
        $strOwn = PhotoStatus::Own->value;

        foreach ((array) config('photo_credits.hero_slides') as $arrSlide) {
            if (($arrSlide['status'] ?? $strOwn) !== $strOwn) {
                return true;
            }
        }

        try {
            return Listing::query()->publiclyVisible()->where('lst_photo_status', '!=', $strOwn)->exists()
                || EstablishmentImage::query()
                    ->where('img_status', 'PUBLISHED')
                    ->where('img_photo_status', '!=', $strOwn)
                    ->whereHas('listing', fn ($objQuery) => $objQuery->publiclyVisible())
                    ->exists();
        } catch (Throwable $errQuery) {
            report($errQuery);

            return false;
        }
    }
}
