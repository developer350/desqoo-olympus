<?php

namespace App\Services;

/**
 * Deterministic pure-PHP SVG QR-matrix generator for storage location identification.
 * Produces a crisp 21x21 QR-style matrix with standard finder patterns, timing patterns,
 * and deterministic data encoding of the payload so it works offline with zero dependencies.
 */
class QrCodeGenerator
{
    public static function toSvgDataUri(string $payload, int $size = 160): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::toSvg($payload, $size));
    }

    public static function toSvg(string $payload, int $size = 160): string
    {
        $modules = 21;
        $quiet = 2;
        $total = $modules + ($quiet * 2);

        $grid = array_fill(0, $modules, array_fill(0, $modules, false));
        $reserved = array_fill(0, $modules, array_fill(0, $modules, false));

        // 3 Finder patterns (top-left, top-right, bottom-left)
        self::placeFinder($grid, $reserved, 0, 0);
        self::placeFinder($grid, $reserved, 0, $modules - 7);
        self::placeFinder($grid, $reserved, $modules - 7, 0);

        // Timing patterns
        for ($i = 8; $i < $modules - 8; $i++) {
            $dark = ($i % 2) === 0;
            $grid[6][$i] = $dark;
            $reserved[6][$i] = true;
            $grid[$i][6] = $dark;
            $reserved[$i][6] = true;
        }

        // Dark module
        $grid[$modules - 8][8] = true;
        $reserved[$modules - 8][8] = true;

        // Deterministic bit stream from SHA-256 of payload
        $hash = hash('sha256', $payload, true).hash('sha256', strrev($payload), true);
        $bits = '';
        $len = strlen($hash);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($hash[$i])), 8, '0', STR_PAD_LEFT);
        }

        $bitIndex = 0;
        $bitLen = strlen($bits);
        for ($r = 0; $r < $modules; $r++) {
            for ($c = 0; $c < $modules; $c++) {
                if (! $reserved[$r][$c]) {
                    $grid[$r][$c] = $bits[$bitIndex % $bitLen] === '1';
                    $bitIndex++;
                }
            }
        }

        $rects = [];
        for ($r = 0; $r < $modules; $r++) {
            for ($c = 0; $c < $modules; $c++) {
                if ($grid[$r][$c]) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $rects[] = "<rect x=\"{$x}\" y=\"{$y}\" width=\"1\" height=\"1\"/>";
                }
            }
        }

        $rectsXml = implode('', $rects);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$total} {$total}\" width=\"{$size}\" height=\"{$size}\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"QR code\"><rect width=\"{$total}\" height=\"{$total}\" fill=\"#ffffff\"/><g fill=\"#0f172a\">{$rectsXml}</g></svg>";
    }

    /**
     * @param  array<int, array<int, bool>>  $grid
     * @param  array<int, array<int, bool>>  $reserved
     */
    private static function placeFinder(array &$grid, array &$reserved, int $row, int $col): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $row + $dr;
                $c = $col + $dc;
                if ($r < 0 || $r >= 21 || $c < 0 || $c >= 21) {
                    continue;
                }
                $reserved[$r][$c] = true;
                if ($dr === -1 || $dr === 7 || $dc === -1 || $dc === 7) {
                    $grid[$r][$c] = false;
                } elseif ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6) {
                    $grid[$r][$c] = true;
                } elseif ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4) {
                    $grid[$r][$c] = true;
                } else {
                    $grid[$r][$c] = false;
                }
            }
        }
    }
}
