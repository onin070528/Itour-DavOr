<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Single, shared builder for every role's dashboard sidebar —
 * replaces the separate PtoNavigation/LguNavigation/EstablishmentNavigation
 * trees with one structure driven by the signed-in user's role.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Models\User;
use App\Services\ActionRequiredService;

/**
 * Every role's sidebar is built from the same section vocabulary — Main,
 * Work, Reports, Feedback, Management, Administration — in that fixed
 * order; a role that has nothing for a section simply never adds to it, and
 * sections() drops any section left empty. Badges show the number of
 * records waiting for THIS user's action, from App\Services\
 * ActionRequiredService (the same counts as the dashboard "Needs your
 * attention" card and the "Needs action" tabs); 0 shows no badge.
 */
class DashboardNavigation
{
    /**
     * @param  string  $strActive  Dot-path of the current page, e.g. "monitoring.arrivals".
     * @param  ?array<string, int>  $arrNavCounts  Badge counts by nav key; NULL reads them from ActionRequiredService.
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function sections(User $objUser, string $strActive, ?array $arrNavCounts = null): array
    {
        $arrSections = match (true) {
            $objUser->isPto() => self::_ptoSections($strActive),
            $objUser->isLgu() => self::_lguSections($strActive),
            $objUser->isEstablishment() => self::_establishmentSections($strActive, $objUser),
            default => [],
        };
        $arrCounts = $arrNavCounts ?? app(ActionRequiredService::class)->navCountsFor($objUser);

        // Hide any section with no items (array_filter keeps key order).
        return array_filter(self::_withBadges($arrSections, $arrCounts), fn (array $arrItems) => $arrItems !== []);
    }

    /**
     * Puts each count on the item (or group, or submenu item) with that
     * key; a zero or missing count leaves the badge empty.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $arrSections
     * @param  array<string, int>  $arrCounts
     * @return array<string, array<int, array<string, mixed>>>
     */
    private static function _withBadges(array $arrSections, array $arrCounts): array
    {
        $fnBadge = function (array $arrItem) use ($arrCounts, &$fnBadge): array {
            $intCount = (int) ($arrCounts[$arrItem['key']] ?? 0);
            $arrItem['badge'] = $intCount > 0 ? $intCount : null;

            if (! empty($arrItem['children'])) {
                $arrItem['children'] = array_map($fnBadge, $arrItem['children']);
                // A closed group with no count of its own shows its children's
                // total, so a badge is never hidden inside a collapsed menu.
                $intChildTotal = array_sum(array_map(fn (array $arrChild) => (int) $arrChild['badge'], $arrItem['children']));
                $blnUseChildTotal = $arrItem['badge'] === null && ! $arrItem['active'] && $intChildTotal > 0;
                if ($blnUseChildTotal) {
                    $arrItem['badge'] = $intChildTotal;
                }
            }

            return $arrItem;
        };

        return array_map(fn (array $arrItems) => array_map($fnBadge, $arrItems), $arrSections);
    } // end _withBadges

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private static function _ptoSections(string $strActive): array
    {
        $item = self::_itemBuilder($strActive);
        $group = self::_groupBuilder($strActive);

        return [
            'Main' => [
                $item('dashboard', 'ti-layout-dashboard', 'Dashboard', 'pto.dashboard'),
                $item('map', 'ti-map-2', 'Province Map', 'pto.map'),
            ],
            'Work' => [
                // The PTO reaches photos from the directory; /pto/images stays as an unlisted fallback.
                $group('tourismGuide', 'ti-route', 'Explore', [
                    $item('directory', 'ti-list-details', 'Tourism Directory', 'pto.directory.index'),
                    $item('activities', 'ti-compass', 'Activities', 'pto.activities.index'),
                    $item('events', 'ti-confetti', 'Events', 'pto.events.index'),
                ]),
                $group('publicInfo', 'ti-info-circle', 'Public Info', [
                    $item('announcements', 'ti-speakerphone', 'Announcements', 'pto.announcements.index'),
                    $item('travelTips', 'ti-bulb', 'Travel Tips', 'pto.travelTips.index'),
                    $item('hotlines', 'ti-phone', 'Hotlines', 'pto.hotlines.index'),
                ]),
            ],
            'Reports' => [
                $item('municipalReports', 'ti-clipboard-check', 'LGU Submissions', 'pto.municipalReports.index'),
                $item('monthlyReports', 'ti-calendar-event', 'Provincial Reports', 'pto.monthlyReports.index'),
                $item('officialReports', 'ti-file-certificate', 'Official DOT Reports', 'pto.monthlyReports.officialReports'),
            ],
            'Feedback' => [
                $group('feedback', 'ti-message-2', 'Tourist Feedback', [
                    $item('feedback.index', 'ti-messages', 'All Reviews', 'pto.feedback.index'),
                    $item('feedback.analytics', 'ti-heart-handshake', 'Analytics', 'pto.feedback.analytics'),
                ]),
            ],
            'Management' => [
                $item('users', 'ti-users-group', 'Users', 'pto.users'),
            ],
            // Settings is in the account menu (top right), like the other roles.
            'Administration' => [
                $item('auditLogs', 'ti-shield-check', 'Audit Logs', 'pto.auditLogs'),
            ],
        ];
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private static function _lguSections(string $strActive): array
    {
        $item = self::_itemBuilder($strActive);
        $group = self::_groupBuilder($strActive);
        // LGU destinations live on the Establishments page's Attractions view
        // (CLAUDE.md section 9; decision R3, 2026-12-08). The old Destinations
        // URL redirects there.
        $objAttractions = $item('directory.attractions', 'ti-mountain', 'Attractions', 'lgu.directory.establishments');
        $objAttractions['href'] = route('lgu.directory.establishments', ['view' => 'attractions']);

        return [
            'Main' => [
                $item('dashboard', 'ti-layout-dashboard', 'Dashboard', 'lgu.dashboard'),
                $item('map', 'ti-map-2', 'Municipality Map', 'lgu.map'),
            ],
            'Work' => [
                $group('directory', 'ti-list-details', 'Tourism Directory', [
                    $item('directory.establishments', 'ti-building-store', 'Establishments', 'lgu.directory.establishments'),
                    $objAttractions,
                ]),
                $item('events', 'ti-confetti', 'Events', 'lgu.events.index'),
            ],
            'Management' => [
                // Renamed from "Establishment Accounts" — the route (lgu.users) is
                // unchanged, only the label.
                $item('users', 'ti-users-group', 'Accounts', 'lgu.users'),
            ],
            'Reports' => [
                $item('reports.monthly', 'ti-calendar-event', 'Monthly Reports', 'lgu.monthlyReports.index'),
                $item('reports.manualEntry', 'ti-file-pencil', 'Encode Report', 'lgu.monthlyReports.manualEntry.index'),
                $item('reports.municipal', 'ti-chart-bar', 'Municipal Reports', 'lgu.monthlyReports.municipal'),
                $item('reports.officialReports', 'ti-file-certificate', 'Official DOT Reports', 'lgu.monthlyReports.officialReports'),
            ],
            'Feedback' => [
                $group('feedback', 'ti-message-2', 'Tourist Feedback', [
                    $item('feedback.index', 'ti-messages', 'All Reviews', 'lgu.feedback.index'),
                    $item('feedback.analytics', 'ti-heart-handshake', 'Analytics', 'lgu.feedback.analytics'),
                ]),
            ],
            'Administration' => [
                // Not named in the new role list, but kept reachable — no
                // instruction removed the Audit Logs page itself, and an
                // unreachable admin page would be a silent regression.
                $item('auditLogs', 'ti-shield-check', 'Audit Logs', 'lgu.auditLogs'),
            ],
        ];
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private static function _establishmentSections(string $strActive, User $objUser): array
    {
        $item = self::_itemBuilder($strActive);
        $group = self::_groupBuilder($strActive);

        // Arrival recording and monthly reports only apply to establishment
        // types whose category requires them (Listing::requiresArrivalRecords()).
        $blnRecordsArrivals = $objUser->establishment?->requiresArrivalRecords() ?? false;

        $arrSections = [
            'Main' => [
                $item('dashboard', 'ti-layout-dashboard', 'Dashboard', 'establishment.dashboard'),
            ],
            'Work' => [
                // "Establishment Profile" isn't named in the new role list
                // either, but it's the only place to edit the
                // establishment's own details (and, since the Profile/
                // Photos merge, its own photos) — kept reachable here.
                $item('establishment.profile', 'ti-info-circle', 'Establishment Profile', 'establishment.profile'),
                $group('arrivals', 'ti-users', 'Tourist Arrivals', [
                    $item('arrivals.record', 'ti-send', 'Add Arrival', 'establishment.arrivals.record'),
                    $item('arrivals.index', 'ti-list-details', 'Arrival Records', 'establishment.arrivals.index'),
                ]),
                $item('establishment.qr', 'ti-qrcode', 'QR Codes', 'establishment.qr'),
            ],
            'Reports' => [
                // The Monthly Tourist Arrival Report (the official DOT form) is
                // viewed and downloaded inside each monthly report.
                $item('reports.monthly', 'ti-calendar-event', 'Monthly Reports', 'establishment.arrivals.monthly'),
            ],
            'Feedback' => [
                $group('feedback', 'ti-message-2', 'Tourist Feedback', [
                    $item('feedback.index', 'ti-messages', 'All Reviews', 'establishment.feedback.index'),
                    $item('feedback.analytics', 'ti-heart-handshake', 'Analytics', 'establishment.feedback.analytics'),
                ]),
            ],
            'System' => [
                $item('activityLog', 'ti-shield-check', 'Activity Log', 'establishment.activityLog'),
            ],
        ];

        // A destination's details are managed by its LGU, so its maintainer
        // account has a Photos page instead of a profile.
        if ($objUser->establishment?->lst_category === 'destinations') {
            $arrSections['Work'] = array_values(array_map(
                fn (array $arrEntry) => $arrEntry['key'] === 'establishment.profile'
                    ? $item('establishment.photos', 'ti-photo', 'Photos', 'establishment.photos')
                    : $arrEntry,
                $arrSections['Work'],
            ));
        }

        if (! $blnRecordsArrivals) {
            unset($arrSections['Reports']);
            $arrSections['Work'] = array_values(array_filter(
                $arrSections['Work'],
                fn (array $arrEntry) => ! in_array($arrEntry['key'], ['arrivals'], true),
            ));
        }

        return $arrSections;
    }

    /**
     * @return \Closure(string, string, string, string, ?int=): array<string, mixed>
     */
    private static function _itemBuilder(string $strActive): \Closure
    {
        return fn (string $strKey, string $strIcon, string $strLabel, string $strRoute, ?int $intBadge = null) => [
            'key' => $strKey,
            'icon' => $strIcon,
            'label' => $strLabel,
            'href' => route($strRoute),
            'active' => $strActive === $strKey,
            'soon' => false,
            'badge' => $intBadge,
        ];
    }

    /**
     * @return \Closure(string, string, string, array, ?int=): array<string, mixed>
     */
    private static function _groupBuilder(string $strActive): \Closure
    {
        return fn (string $strKey, string $strIcon, string $strLabel, array $arrChildren, ?int $intBadge = null) => [
            'key' => $strKey,
            'icon' => $strIcon,
            'label' => $strLabel,
            'children' => $arrChildren,
            'badge' => $intBadge,
            // Open when its own key matches or any child page is active.
            'active' => $strActive === $strKey
                || str_starts_with($strActive, "{$strKey}.")
                || in_array(true, array_column($arrChildren, 'active'), true),
        ];
    }
}
