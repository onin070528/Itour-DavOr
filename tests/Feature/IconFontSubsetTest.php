<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — every icon name (ti-...) used in the code has a rule in the
 * trimmed icon stylesheet (resources/css/tabler_icons.css), every rule's glyph
 * is in the trimmed font (python scripts/build_icon_font.py --check, skipped
 * without Python and fonttools), and no page loads the full icon font from
 * the CDN any more. When a new icon is used, run scripts/build_icon_font.py.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Names used in the code that Tabler Icons 3.46.0 (outline set) does not
 * have. They rendered blank with the full CDN font too; left as they were.
 */
const ICON_NAMES_NOT_IN_ICON_SET = ['ti-map-pin-filled', 'ti-star-filled', 'ti-star-half-filled'];

/**
 * Every ti-... name in the folders scripts/build_icon_font.py scans, with the same pattern.
 *
 * @return array<int, string>
 */
function iconFontUsedNames(): array
{
    $arrNames = [];

    foreach (['app', 'config', 'database/seeders', 'resources/views', 'resources/js'] as $strFolder) {
        foreach (File::allFiles(base_path($strFolder)) as $objFile) {
            if (! in_array($objFile->getExtension(), ['php', 'js'], true)) {
                continue;
            }

            preg_match_all('/\bti-[a-z0-9]+(?:-[a-z0-9]+)*\b/', $objFile->getContents(), $arrMatches);
            array_push($arrNames, ...$arrMatches[0]);
        }
    }

    $arrNames = array_values(array_unique($arrNames));
    sort($arrNames);

    return $arrNames;
}

/**
 * The icon names that have a rule in the trimmed stylesheet.
 *
 * @return array<int, string>
 */
function iconFontDefinedNames(): array
{
    preg_match_all('/^\.(ti-[a-z0-9-]+):before \{ content: "\\\\[0-9a-f]+"; \}$/m', File::get(resource_path('css/tabler_icons.css')), $arrMatches);

    return $arrMatches[1];
}

test('every icon name used in the code has a rule in the trimmed icon stylesheet', function () {
    $arrMissing = array_values(array_diff(iconFontUsedNames(), iconFontDefinedNames(), ICON_NAMES_NOT_IN_ICON_SET));

    expect($arrMissing)->toBe([], 'Run python scripts/build_icon_font.py. Missing: '.implode(', ', $arrMissing));
});

test('the list of names missing from the icon set is still accurate', function () {
    $arrUsed = iconFontUsedNames();
    $arrDefined = iconFontDefinedNames();

    foreach (ICON_NAMES_NOT_IN_ICON_SET as $strName) {
        expect($arrUsed)->toContain($strName)
            ->and($arrDefined)->not->toContain($strName);
    }
});

test('the trimmed stylesheet loads the trimmed font and keeps the icon base rule', function () {
    $strCss = File::get(resource_path('css/tabler_icons.css'));
    $intFontBytes = File::size(resource_path('fonts/tabler_icons_subset.woff2'));

    expect($strCss)->toContain('src: url("../fonts/tabler_icons_subset.woff2") format("woff2");')
        ->and($strCss)->toContain('font-family:"tabler-icons" !important;')
        ->and($strCss)->toContain('line-height:1;')
        ->and($intFontBytes)->toBeGreaterThan(1000)
        // The full font is about 462 KB; the trimmed one is far smaller.
        ->and($intFontBytes)->toBeLessThan(100000);
});

test('no page loads the icon font from the CDN', function () {
    $arrOffenders = [];

    foreach (File::allFiles(resource_path('views')) as $objFile) {
        if (str_contains($objFile->getContents(), 'cdnjs.cloudflare.com/ajax/libs/tabler-icons')) {
            $arrOffenders[] = $objFile->getRelativePathname();
        }
    }

    expect($arrOffenders)->toBe([]);
});

test('every icon rule has its glyph in the trimmed font (python --check)', function () {
    try {
        $blnHasFontTools = Process::run(['python', '-c', 'import fontTools, brotli'])->successful();
    } catch (Throwable) {
        $blnHasFontTools = false;
    }

    if (! $blnHasFontTools) {
        $this->markTestSkipped('Python with fonttools[woff] is not installed.');
    }

    $objResult = Process::path(base_path())->run(['python', 'scripts/build_icon_font.py', '--check']);

    expect($objResult->successful())->toBeTrue($objResult->output().$objResult->errorOutput())
        ->and($objResult->output())->toContain('OK: ');
});
