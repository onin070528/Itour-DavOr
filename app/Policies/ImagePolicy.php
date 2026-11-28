<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Single source of truth for who may upload, view, approve, and manage establishment images.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Policies;

use App\Enums\ImageSourceRole;
use App\Enums\UserRole;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\User;

/**
 * Every "who can do what" check for tbl_establishment_images lives here —
 * controllers call these methods (via Gate::authorize()/$user->can()),
 * never re-derive the rule inline.
 */
class ImagePolicy
{
    /**
     * I1: who may upload a photo for $objListing. Establishment users may
     * only upload for their own linked listing. LGU may upload within its
     * own municipality for any listing it manages — including an
     * establishment with an Online iTOUR account (QA D3); its uploads are
     * still approved by the PTO before they are public. PTO may upload for
     * any listing.
     */
    public function uploadFor(User $objUser, Listing $objListing): bool
    {
        return match ($objUser->usr_role) {
            // Establishment self-review (see ListingPolicy::update()): the
            // same editable window as the profile form — an unsent profile,
            // or a live one whose change request is still with the
            // establishment (Listing::isEditableByEstablishment()).
            UserRole::Establishment => $objUser->lst_id === $objListing->lst_id
<<<<<<< HEAD
                && $this->isEstablishmentEditWindowOpen($objListing),
=======
                && $objListing->isEditableByEstablishment(),
>>>>>>> 3a57f5ab2ac4dea2b0c1b38d0ee452a6f0b2864c
            UserRole::Lgu => $objUser->mun_id !== null
                && $objUser->mun_id === $objListing->mun_id
                && ! $objListing->isManagedByPto(),
            UserRole::PtoAdministrator => true,
            default => false,
        };
    }

    /**
     * Who may view a non-Published image (Pending/Returned/Archived) — the
     * uploader, whoever is allowed to approve it, or anyone allowed to
     * manage it. Published images are public and never reach this check
     * (see Establishment\ImageFileController).
     */
    public function view(User $objUser, EstablishmentImage $objImage): bool
    {
        if ($objUser->usr_id === $objImage->img_uploaded_by) {
            return true;
        }

        return $this->approve($objUser, $objImage) || $this->manage($objUser, $objImage);
    }

    /**
     * Approval routing (single source of truth, alongside
     * EstablishmentImage::currentApproverRole()): an Establishment-sourced
     * image is first verified by the LGU Admin of the SAME municipality and
     * then approved by the PTO — LGU verification alone never publishes it
     * (QA P2); an LGU-sourced image is approved only by PTO — an LGU can
     * never approve its own upload or replacement, even one of its own
     * establishments'. PTO uploads auto-publish and are never routed here
     * at all.
     */
    public function approve(User $objUser, EstablishmentImage $objImage): bool
    {
        $objApproverRole = $objImage->currentApproverRole();

        if ($objApproverRole === null) {
            return false;
        }

        return match ($objApproverRole) {
            // Not before the establishment has submitted its profile (QA D1).
            ImageSourceRole::Lgu => $objUser->usr_role === UserRole::Lgu
                && $objUser->mun_id !== null
                && $objUser->mun_id === $objImage->listing->mun_id
                && ! $objImage->isAwaitingProfileSubmission(),
            ImageSourceRole::Pto => $objUser->usr_role === UserRole::PtoAdministrator,
            ImageSourceRole::Establishment => false,
        };
    }

    /**
     * Remove / cover / order / credit / caption — same reach as approve()'s
     * scope, minus the "never your own upload" restriction (I4: these
     * actions need no approval at all). On a live profile the establishment
     * may only withdraw or edit its own not-yet-published photos: the
     * published photos stay exactly as they are until the PTO approves a
     * change (QA P2), so they are changed only through Replace.
     */
    public function manage(User $objUser, EstablishmentImage $objImage): bool
    {
        $objListing = $objImage->listing;
        $blnIsLiveEstablishmentEdit = $objUser->usr_role === UserRole::Establishment && $objListing->isPubliclyVisible();

        if ($blnIsLiveEstablishmentEdit) {
            return $objUser->lst_id === $objListing->lst_id
                && $objListing->isEditableByEstablishment()
                && ! $objImage->isPublished();
        }

        return $this->manageListing($objUser, $objListing);
    }

    /**
     * Replace a published photo: the new one stays pending and the old one
     * stays public until the replacement is approved. Same reach as
     * manage(), except that on a live profile the establishment may replace
     * its published photos as part of its change request.
     */
    public function replace(User $objUser, EstablishmentImage $objImage): bool
    {
        $objListing = $objImage->listing;
        $blnIsLiveEstablishmentEdit = $objUser->usr_role === UserRole::Establishment && $objListing->isPubliclyVisible();

        if ($blnIsLiveEstablishmentEdit) {
            return $objUser->lst_id === $objListing->lst_id
                && $objListing->isEditableByEstablishment()
                && $objImage->isPublished();
        }

        return $this->manage($objUser, $objImage);
    }

    /**
     * Same reach as manage() above, but for actions scoped to the
     * establishment itself rather than one specific image — e.g. reorder(),
     * which touches every image on the listing at once.
     */
    public function manageListing(User $objUser, Listing $objListing): bool
    {
        return match ($objUser->usr_role) {
            // Same editable window as uploadFor() above — LGU/PTO keep
            // managing photos regardless of status, their own review work
            // is unaffected. An LGU never manages a PTO-managed
            // destination's photos (Objective 3, D10).
            UserRole::Establishment => $objUser->lst_id === $objListing->lst_id
<<<<<<< HEAD
                && $this->isEstablishmentEditWindowOpen($objListing),
=======
                && in_array($objListing->lst_status, Listing::UNSUBMITTED_STATUSES, true),
>>>>>>> 3a57f5ab2ac4dea2b0c1b38d0ee452a6f0b2864c
            UserRole::Lgu => $objUser->mun_id !== null
                && $objUser->mun_id === $objListing->mun_id
                && ! $objListing->isManagedByPto(),
            UserRole::PtoAdministrator => true,
            default => false,
        };
    }

    /**
     * When the account holder itself may add or change photos. An
     * establishment only while its package is a Draft/Unpublished one; a
     * destination (which has no publish workflow, just Active/Suspended/
     * Archived) at any time except once Archived. Every photo it adds still
     * goes to its LGU for approval.
     */
    private function isEstablishmentEditWindowOpen(Listing $objListing): bool
    {
        if ($objListing->lst_category === 'destinations') {
            return $objListing->lst_status !== 'Archived';
        }

        return in_array($objListing->lst_status, ['DRAFT', 'UNPUBLISHED'], true);
    }
}
