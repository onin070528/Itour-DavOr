<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Reads the About section's static province map (resources/svg) and prepares it for the landing page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Models\Municipality;
use DOMDocument;
use Throwable;

/**
 * The SVG is built once by scripts/build_province_map.mjs; this class only
 * reads it. Its projection is stored on the <svg> element, so landmark pins
 * (config/tourism_directory.php) are placed with the same formula:
 * x = (lng - west) * kx * scale, y = (north - lat) * scale.
 */
class ProvinceMap
{
    /**
     * Parsed SVG files, keyed by path and modification time.
     *
     * @var array<string, ?array<string, mixed>>
     */
    private static array $arrParsed = [];

    /**
     * Whether the built map file exists (cheap; used by the site footer for
     * the boundary data credit).
     */
    public static function isAvailable(): bool
    {
        return is_file(self::_svgPath());
    }

    /**
     * Everything the landing page draws, or null when the map cannot be
     * shown (no file, unreadable file, or municipalities without P-codes).
     * A failure never breaks the page.
     *
     * @return ?array{width: float, height: float, municipalities: array<int, array<string, mixed>>, landmarks: array<int, array<string, mixed>>, ocean: ?array<string, mixed>}
     */
    public static function forPage(): ?array
    {
        try {
            $arrShapes = self::_shapes();

            if ($arrShapes === null) {
                return null;
            }

            $objMunicipalities = Municipality::query()->whereNotNull('mun_pcode')->get()->keyBy('mun_pcode');
            $strCapital = (string) config('tourism_directory.province_map.capital_pcode');
            $arrOffsets = (array) config('tourism_directory.province_map.label_offsets');
            $arrMunicipalities = [];

            foreach ($arrShapes['municipalities'] as $strPcode => $arrShape) {
                $objMunicipality = $objMunicipalities->get($strPcode);

                if ($objMunicipality === null) {
                    return null;
                }

                $arrOffset = (array) ($arrOffsets[$strPcode] ?? []);
                $arrMunicipalities[] = [
                    'id' => $objMunicipality->mun_id,
                    'name' => $objMunicipality->mun_name,
                    'href' => route('explore', ['municipality' => $objMunicipality->mun_name]),
                    'd' => $arrShape['d'],
                    'labelX' => round($arrShape['labelX'] + (float) ($arrOffset['dx'] ?? 0), 1),
                    'labelY' => round($arrShape['labelY'] + (float) ($arrOffset['dy'] ?? 0), 1),
                    // An outside label is right-aligned left of the shape, with a leader line to its inner point.
                    'isOutside' => (bool) ($arrOffset['outside'] ?? false),
                    'anchorX' => $arrShape['labelX'],
                    'anchorY' => $arrShape['labelY'],
                    'isCapital' => $strPcode === $strCapital,
                ];
            }

            return [
                'width' => $arrShapes['width'],
                'height' => $arrShapes['height'],
                'municipalities' => $arrMunicipalities,
                'landmarks' => self::_landmarks($arrShapes['projection']),
                'ocean' => self::_oceanLabel($arrShapes['projection']),
            ];
        } catch (Throwable $errMap) {
            report($errMap);

            return null;
        }
    }

    /**
     * SVG x/y of a latitude/longitude, with the map's own projection.
     *
     * @param  array{west: float, north: float, kx: float, scale: float}  $arrProjection
     * @return array{0: float, 1: float}
     */
    public static function project(float $fltLatitude, float $fltLongitude, array $arrProjection): array
    {
        return [
            ($fltLongitude - $arrProjection['west']) * $arrProjection['kx'] * $arrProjection['scale'],
            ($arrProjection['north'] - $fltLatitude) * $arrProjection['scale'],
        ];
    }

    /**
     * The configured landmark pins, projected.
     *
     * @param  array{west: float, north: float, kx: float, scale: float}  $arrProjection
     * @return array<int, array{name: string, x: float, y: float, isLabelLeft: bool, labelX: float, hasLeader: bool}>
     */
    private static function _landmarks(array $arrProjection): array
    {
        $fltDefaultGap = 13.0;
        $arrPins = [];

        foreach ((array) config('tourism_directory.province_map.landmarks') as $arrLandmark) {
            [$fltX, $fltY] = self::project((float) $arrLandmark['latitude'], (float) $arrLandmark['longitude'], $arrProjection);
            $blnIsLabelLeft = ($arrLandmark['label'] ?? 'right') === 'left';
            $fltGap = (float) ($arrLandmark['label_gap'] ?? $fltDefaultGap);
            $arrPins[] = [
                'name' => (string) $arrLandmark['name'],
                'x' => round($fltX, 1),
                'y' => round($fltY, 1),
                'isLabelLeft' => $blnIsLabelLeft,
                'labelX' => round($blnIsLabelLeft ? $fltX - $fltGap : $fltX + $fltGap, 1),
                'hasLeader' => $fltGap > $fltDefaultGap,
            ];
        }

        return $arrPins;
    }

    /**
     * The decorative sea name, projected, or null when none is configured.
     *
     * @param  array{west: float, north: float, kx: float, scale: float}  $arrProjection
     * @return ?array{text: string, x: float, y: float}
     */
    private static function _oceanLabel(array $arrProjection): ?array
    {
        $arrLabel = config('tourism_directory.province_map.ocean_label');

        if (! is_array($arrLabel) || blank($arrLabel['text'] ?? null)) {
            return null;
        }

        [$fltX, $fltY] = self::project((float) $arrLabel['latitude'], (float) $arrLabel['longitude'], $arrProjection);

        return ['text' => (string) $arrLabel['text'], 'x' => round($fltX, 1), 'y' => round($fltY, 1)];
    }

    /**
     * The SVG's size, projection, and paths, or null when the file is
     * missing or not what the build script writes.
     *
     * @return ?array<string, mixed>
     */
    private static function _shapes(): ?array
    {
        $strPath = self::_svgPath();

        if (! is_file($strPath)) {
            return null;
        }

        $strKey = $strPath.':'.filemtime($strPath);

        if (! array_key_exists($strKey, self::$arrParsed)) {
            self::$arrParsed[$strKey] = self::_parse((string) file_get_contents($strPath));
        }

        return self::$arrParsed[$strKey];
    }

    /**
     * @return ?array<string, mixed>
     */
    private static function _parse(string $strSvg): ?array
    {
        $objDocument = new DOMDocument;

        if ($strSvg === '' || ! $objDocument->loadXML($strSvg, LIBXML_NONET)) {
            return null;
        }

        $objRoot = $objDocument->documentElement;
        $arrViewBox = array_map('floatval', preg_split('/\s+/', trim($objRoot->getAttribute('viewBox'))));

        if (count($arrViewBox) !== 4 || $objRoot->getAttribute('data-scale') === '') {
            return null;
        }

        $arrMunicipalities = [];

        foreach ($objDocument->getElementsByTagName('path') as $objPath) {
            if ($objPath->getAttribute('data-role') === 'municipality') {
                $arrMunicipalities[$objPath->getAttribute('data-pcode')] = [
                    'd' => $objPath->getAttribute('d'),
                    'labelX' => (float) $objPath->getAttribute('data-label-x'),
                    'labelY' => (float) $objPath->getAttribute('data-label-y'),
                ];
            }
        }

        return [
            'width' => $arrViewBox[2],
            'height' => $arrViewBox[3],
            'projection' => [
                'west' => (float) $objRoot->getAttribute('data-west'),
                'north' => (float) $objRoot->getAttribute('data-north'),
                'kx' => (float) $objRoot->getAttribute('data-kx'),
                'scale' => (float) $objRoot->getAttribute('data-scale'),
            ],
            'municipalities' => $arrMunicipalities,
        ];
    }

    private static function _svgPath(): string
    {
        return base_path((string) config('tourism_directory.province_map.svg_path'));
    }
}
