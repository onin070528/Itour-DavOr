<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Raised when a processed photo cannot be stored in, or read back
 * from, the off-container photo host. The message is a short, fixed reason
 * that is safe to show and to log: it never contains the image, the host's
 * response, or the API key.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Exceptions;

use RuntimeException;

class ImageStorageFailedException extends RuntimeException
{
    public const NOT_CONFIGURED = 'The photo host is not configured.';

    public const REQUEST_FAILED = 'The photo host could not be reached.';

    public const INVALID_RESPONSE = 'The photo host returned an unexpected response.';
}
