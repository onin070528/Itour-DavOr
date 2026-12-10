<?php

/*
 * System     : iTOUR - Integrated Tourism Information and Monitoring System
 * Purpose    : Validates and authorizes the LGU Add/Edit Establishment form — own municipality only, Category -> Type, optional photos.
 * Programmer : <name(s)>
 * Copyright  : 2026 University of Mindanao. All rights reserved.
 */

namespace App\Http\Requests;

use App\Models\Category;
use App\Models\Listing;
use App\Rules\ContactNumber;
use App\Rules\EstablishmentTypeBelongsToCategory;
use App\Rules\WithinDavaoOrientalBounds;
use App\Support\ContactNumber as ContactNumberFormat;
use App\Support\SecurityLogger;
use App\Support\TourismCatalog;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Used by Lgu\EstablishmentsController::store() and ::update(). The form
 * has no municipality field: the municipality always comes from the
 * signed-in LGU account, and any submitted `municipality`/`municipality_id`
 * is simply never read (it is not in rules(), so it never reaches
 * validated()). On edit, a listing whose destination request is with the
 * PTO (Listing::hasLockedPublicContent()) keeps its public destination
 * content (Listing::PUBLIC_CONTENT_FIELDS) out of the rules entirely, so
 * those values cannot change through this form. A Published listing's
 * public fields are validated here but held for PTO review by
 * Lgu\EstablishmentsController::update(), never applied directly.
 */
class SaveEstablishmentRequest extends FormRequest
{
    /**
     * LGU only; on edit, only an establishment in the LGU's own
     * municipality. A cross-municipality attempt is security-logged and
     * answered with 403 (CLAUDE.md), before any validation runs.
     */
    public function authorize(): bool
    {
        $objUser = $this->user();

        if ($objUser === null || ! $objUser->isLgu() || $objUser->mun_id === null) {
            return false;
        }

        $objListing = $this->_routeListing();

        if ($objListing === null) {
            return true;
        }

        $blnIsOwnMunicipality = $objListing->mun_id !== null && $objListing->mun_id === $objUser->mun_id;

        if (! $blnIsOwnMunicipality) {
            SecurityLogger::accessDenied($objUser, 'municipality_scope', Listing::class, $objListing->mun_id);

            return false;
        }

        // A destination is not edited through the establishment form.
        abort_if($objListing->lst_category === 'destinations', 404);

        return true;
    }

    /**
     * The contact number is validated and saved in its formatted form.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('contact_phone')) {
            $this->merge(['contact_phone' => ContactNumberFormat::normalizeAgainst($this->input('contact_phone'), $this->_routeListing()?->lst_contact_phone)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $objCategory = Category::query()->find($this->input('cat_id'));
        $blnIsTourGuide = Listing::isTourGuideType($this->input('type'));

        $arrRules = [
            'cat_id' => [
                'required',
                'integer',
                Rule::exists('tbl_categories', 'cat_id')
                    ->where('cat_is_active', true)
                    ->whereNot('cat_name', Category::DESTINATION_CATEGORY_NAME),
            ],
            ...self::listingFieldRules($objCategory, $blnIsTourGuide),
            // LGU form: these contact fields are required; description, website, latitude and longitude stay optional.
            'owner_name' => ['required', 'string', 'max:255'],
            'contact_office' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', new ContactNumber],
            'email' => ['required', 'email', 'max:255'],
            // Opening and closing times replace the free-text hours; establishmentFields() joins them into lst_hours.
            'opening_time' => ['required', 'date_format:H:i'],
            'closing_time' => ['required', 'date_format:H:i'],
        ];
        unset($arrRules['hours']);

        // Summary comment: the barangay must be one of the LGU's own municipality (a saved older value is still accepted).
        if (! $blnIsTourGuide) {
            $arrAllowedBarangays = TourismCatalog::barangaysFor((string) $this->user()?->usr_organization_subtitle);
            $strSavedBarangay = $this->_routeListing()?->lst_barangay;

            if ($strSavedBarangay !== null) {
                $arrAllowedBarangays[] = $strSavedBarangay;
            }

            $arrRules['barangay'] = ['required', 'string', 'max:255', Rule::in($arrAllowedBarangays)];
        }

        // Summary comment: public destination content stays as approved while with the PTO or live.
        $objListing = $this->_routeListing();

        if ($objListing !== null && $objListing->hasLockedPublicContent()) {
            $arrLockedFields = array_map(fn (string $strField) => Str::startsWith($strField, 'lst_') ? Str::after($strField, 'lst_') : $strField, Listing::PUBLIC_CONTENT_FIELDS);
            $arrRules = array_diff_key($arrRules, array_flip($arrLockedFields));
        }

        // Summary comment: the Photos section exists on the Add form only —
        // existing photos are managed with the photo manager on the edit page.
        if ($objListing === null) {
            $arrRules['photos'] = ['nullable', 'array', 'max:'.(int) config('establishment_images.max_live_images_per_listing')];
            $arrRules['photos.*'] = UploadEstablishmentImageRequest::photoFileRules();
            // `accepted` is an implicit rule, so skip it entirely when no photos are sent.
            $arrRules['ownership_declared'] = ['exclude_without:photos', 'required', 'accepted'];
            $arrRules['credit'] = ['nullable', 'string', 'max:255'];
        }

        return $arrRules;
    }

    /**
     * Establishment detail rules shared by the LGU form and the PTO
     * directory form (Pto\DirectoryController) — everything except the
     * category and municipality fields, which each caller scopes itself.
     * A tour guide is list-only: no coordinates, and a license number is
     * required.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function listingFieldRules(?Category $objCategory, bool $blnIsTourGuide): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => EstablishmentTypeBelongsToCategory::rulesFor($objCategory),
            'owner_name' => ['nullable', 'string', 'max:255'],
            'barangay' => [$blnIsTourGuide ? 'nullable' : 'required', 'string', 'max:255'],
            'lat' => $blnIsTourGuide ? ['prohibited'] : WithinDavaoOrientalBounds::latitudeRules(),
            'lng' => $blnIsTourGuide ? ['prohibited'] : WithinDavaoOrientalBounds::longitudeRules(),
            'description' => ['nullable', 'string'],
            'contact_office' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', new ContactNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'hours' => ['nullable', 'string', 'max:255'],
            // Written Visitor Guide: optional for establishments.
            'how_to_get_there' => ['nullable', 'string', 'max:2000'],
            'what_to_bring' => ['nullable', 'string', 'max:2000'],
            'safety_rules' => ['nullable', 'string', 'max:2000'],
            'best_time' => ['nullable', 'string', 'max:255'],
            'license_number' => [$blnIsTourGuide ? 'required' : 'nullable', 'string', 'max:255'],
            'category_note' => [$objCategory?->isOthers() ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cat_id.required' => 'Please choose a category.',
            'cat_id.exists' => 'Please choose a valid establishment category.',
            'photos.max' => 'You can add up to :max photos.',
            ...UploadEstablishmentImageRequest::photoMessages(),
        ];
    }

    /**
     * The standard redirect back with old input, with each photo error
     * naming the file it belongs to.
     */
    protected function failedValidation(ValidatorContract $objValidator): void
    {
        UploadEstablishmentImageRequest::throwLabelledPhotoErrors($this, $objValidator, $this->getRedirectUrl(), $this->errorBag);
    }

    /**
     * The validated establishment fields only (never photos), with every
     * optional field present so a cleared input saves as null.
     *
     * @return array<string, mixed>
     */
    public function establishmentFields(): array
    {
        $arrFieldNames = array_keys(self::listingFieldRules(null, false));
        $arrFieldNames[] = 'cat_id';

        $arrAllowedFields = array_intersect($arrFieldNames, array_keys($this->rules()));
        $arrValidated = $this->validated();
        $arrFields = [];

        foreach ($arrAllowedFields as $strField) {
            $arrFields[$strField] = $arrValidated[$strField] ?? null;
        } // end foreach allowed field

        // Stored together in the existing lst_hours text column, e.g. "8:00 AM - 5:00 PM".
        $arrFields['hours'] = (! empty($arrValidated['opening_time']) && ! empty($arrValidated['closing_time']))
            ? date('g:i A', strtotime($arrValidated['opening_time'])).' - '.date('g:i A', strtotime($arrValidated['closing_time']))
            : null;

        return $arrFields;
    }

    /**
     * The {listing} being edited, or null on the Add form.
     */
    private function _routeListing(): ?Listing
    {
        $objListing = $this->route('listing');

        return $objListing instanceof Listing ? $objListing : null;
    }
}
