<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — runs the Node tests for Ori's in-memory conversation
 * history (tests/js/ori_history.test.js): a reply that arrives after Ori
 * was closed is never remembered, across repeated close and reopen.
 * Skipped when Node.js is not installed.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Support\Facades\Process;

test('Ori browser history forgets replies that arrive after Ori is closed (node --test)', function () {
    try {
        $blnHasNode = Process::run(['node', '--version'])->successful();
    } catch (Throwable) {
        $blnHasNode = false;
    }

    if (! $blnHasNode) {
        $this->markTestSkipped('Node.js is not installed.');
    }

    $objResult = Process::path(base_path())->run(['node', '--test', 'tests/js/ori_history.test.js']);

    expect($objResult->successful())->toBeTrue($objResult->output().$objResult->errorOutput())
        ->and($objResult->output())->toContain('# pass 8')
        ->and($objResult->output())->toContain('# fail 0');
});
