<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_feedback, the formal QR-form feedback (rating, aspects, comment) about a destination or establishment.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Formal QR-form tourist feedback (separate from the analytics Feedback model on tbl_feedbacks). Its sentiment, polarity and language columns
 * were filled by the former App\Services\SentimentAnalyzer (removed 2026-12-10); new feedback goes to tbl_feedbacks and
 * App\Services\FeedbackAnalysisService.
 */
#[Table('tbl_feedback', key: 'fbk_id')]
#[Fillable([
    'lst_id', 'fbk_name', 'fbk_email', 'fbk_visit_date', 'fbk_visit_purpose', 'fbk_visitor_origin',
    'fbk_rating', 'fbk_aspect_ratings', 'fbk_would_recommend',
    'fbk_text', 'fbk_language', 'fbk_sentiment', 'fbk_polarity',
])]
class QrFeedback extends Model
{
    use HasFactory;

    public const CREATED_AT = 'fbk_created_at';

    public const UPDATED_AT = 'fbk_updated_at';

    protected function casts(): array
    {
        return [
            'fbk_rating' => 'integer',
            'fbk_polarity' => 'float',
            'fbk_visit_date' => 'date',
            'fbk_aspect_ratings' => 'array',
            'fbk_would_recommend' => 'boolean',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'lst_id', 'lst_id');
    }

    /**
     * Feedback about listings (destinations and establishments) located in
     * one municipality, matched on the listing's municipality label — the
     * same key every LGU data helper uses.
     */
    public function scopeForMunicipality(Builder $objQuery, string $strMunicipality): Builder
    {
        return $objQuery->whereHas('listing', fn (Builder $objListingQuery) => $objListingQuery->where('lst_municipality', $strMunicipality));
    }
}
