<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renders the public Terms and Conditions page — the rules for using
 * iTOUR. Personal data is covered by the Privacy Notice (PrivacyController).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use Illuminate\View\View;

class TermsController extends Controller
{
    /**
     * Shows the Terms and Conditions page.
     */
    public function show(): View
    {
        return view('terms');
    }
}
