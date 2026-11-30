<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: In-app notifications behind the dashboard bell — open (mark read
 * and go to the related page) and mark all read. Shared by every role; a
 * user can only ever touch their own notifications.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationsController extends Controller
{
    /**
     * Marks the signed-in user's own notification read (another user's id
     * is simply not found: 404) and goes to the page it is about. Only an
     * iTOUR link is followed — a relative path or an absolute URL on this
     * exact site — never an external URL; otherwise the user stays put.
     */
    public function open(Request $objRequest, string $notificationId): RedirectResponse
    {
        $objNotification = $objRequest->user()->notifications()->findOrFail($notificationId);
        $objNotification->markAsRead();

        $strUrl = (string) ($objNotification->data['url'] ?? '');
        $strBaseUrl = url('/');

        // A relative iTOUR path ("/lgu/..."), never "//host" or a backslash trick.
        $blnIsInternalPath = str_starts_with($strUrl, '/')
            && ! str_starts_with($strUrl, '//')
            && ! str_contains($strUrl, '\\');
        // An absolute URL on this exact site (the trailing "/" stops
        // "http://site.evil.example" or "http://site@evil.example").
        $blnIsSameSiteUrl = $strUrl === $strBaseUrl
            || str_starts_with($strUrl, $strBaseUrl.'/');

        return ($blnIsInternalPath || $blnIsSameSiteUrl) ? redirect()->to($strUrl) : back();
    }

    public function readAll(Request $objRequest): RedirectResponse
    {
        $objRequest->user()->unreadNotifications->markAsRead();

        return back();
    }
}
