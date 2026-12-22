<?php
declare(strict_types=1);

/**
 * Minimal QR code generator for the two-step login set-up page, so the secret never leaves the
 * server for an external QR service. One fixed size: version 6 (41x41), error correction L, byte
 * mode, mask 0. That holds 134 bytes, enough for the shortened otpauth address.
 */
const HAPPY_QR_MAX_BYTES = 134;

/** @return array<int, array<int, bool>> dark modules by row and column */
function happy_qr_matrix(string $text): array
{
    if (strlen($text) > HAPPY_QR_MAX_BYTES) {
        throw new InvalidArgumentException('QR text too long');
    }
    // 1. Data codewords: mode 0100, 8-bit length, bytes, terminator, padding to 136 codewords.
    $bits = '0100' . sprintf('%08b', strlen($text));
    foreach (str_split($text) as $char) {
        $bits .= sprintf('%08b', ord($char));
    }
    $bits .= str_repeat('0', min(4, 136 * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $data = array_map('bindec', str_split($bits, 8));
    for ($pad = 0xEC; count($data) < 136; $pad ^= 0xEC ^ 0x11) {
        $data[] = $pad;
    }

    // 2. Reed-Solomon: two blocks of 68 data and 18 correction codewords, interleaved.
    $exp = $log = [];
    for ($i = 0, $x = 1; $i < 255; $i++) {
        $exp[$i] = $x;
        $log[$x] = $i;
        $x <<= 1;
        if ($x > 255) {
            $x ^= 0x11D;
        }
    }
    $mul = static fn(int $a, int $b): int => $a === 0 || $b === 0 ? 0 : $exp[($log[$a] + $log[$b]) % 255];
    $gen = [1];
    for ($i = 0; $i < 18; $i++) {
        $next = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $k => $g) {
            $next[$k] ^= $g;
            $next[$k + 1] ^= $mul($g, $exp[$i]);
        }
        $gen = $next;
    }
    $blocks = array_chunk($data, 68);
    $ecc = [];
    foreach ($blocks as $block) {
        $rem = array_merge($block, array_fill(0, 18, 0));
        for ($i = 0; $i < 68; $i++) {
            $factor = $rem[$i];
            foreach ($gen as $k => $g) {
                $rem[$i + $k] ^= $mul($g, $factor);
            }
        }
        $ecc[] = array_slice($rem, 68);
    }
    $stream = '';
    for ($i = 0; $i < 68; $i++) {
        $stream .= sprintf('%08b%08b', $blocks[0][$i], $blocks[1][$i]);
    }
    for ($i = 0; $i < 18; $i++) {
        $stream .= sprintf('%08b%08b', $ecc[0][$i], $ecc[1][$i]);
    }

    // 3. Fixed patterns: finders, timing, alignment (34,34), dark module, format information.
    $n = 41;
    $grid = array_fill(0, $n, array_fill(0, $n, null));
    foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$top, $left]) {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                if (isset($grid[$top + $r]) && array_key_exists($left + $c, $grid[$top + $r])) {
                    $ring = max(abs($r - 3), abs($c - 3));
                    $grid[$top + $r][$left + $c] = $ring !== 2 && $ring !== 4;
                }
            }
        }
    }
    for ($i = 8; $i < $n - 8; $i++) {
        $grid[6][$i] = $grid[$i][6] = $i % 2 === 0;
    }
    for ($r = -2; $r <= 2; $r++) {
        for ($c = -2; $c <= 2; $c++) {
            $grid[34 + $r][34 + $c] = max(abs($r), abs($c)) !== 1;
        }
    }
    $format = '111011111000100'; // level L, mask 0
    for ($i = 0; $i < 15; $i++) {
        $bit = $format[$i] === '1';
        // Around the top-left finder, then split over the other two finders.
        [$r, $c] = $i < 6 ? [8, $i] : ($i < 8 ? [8, $i + 1] : ($i === 8 ? [7, 8] : [14 - $i, 8]));
        $grid[$r][$c] = $bit;
        [$r, $c] = $i < 7 ? [$n - 1 - $i, 8] : [8, $n - 15 + $i];
        $grid[$r][$c] = $bit;
    }
    $grid[$n - 8][8] = true;

    // 4. Data in two-column strips from the bottom right, zigzag, with mask 0 applied.
    $pos = 0;
    $up = true;
    for ($right = $n - 1; $right > 0; $right -= 2) {
        if ($right === 6) {
            $right = 5;
        }
        for ($step = 0; $step < $n; $step++) {
            $r = $up ? $n - 1 - $step : $step;
            foreach ([$right, $right - 1] as $c) {
                if ($grid[$r][$c] === null) {
                    $grid[$r][$c] = (($stream[$pos++] ?? '0') === '1') !== (($r + $c) % 2 === 0);
                }
            }
        }
        $up = !$up;
    }
    return $grid;
}

/** Inline SVG with the required quiet zone of 4 modules. */
function happy_qr_svg(string $text, string $label): string
{
    $path = '';
    foreach (happy_qr_matrix($text) as $r => $row) {
        foreach ($row as $c => $dark) {
            if ($dark) {
                $path .= 'M' . ($c + 4) . ' ' . ($r + 4) . 'h1v1h-1z';
            }
        }
    }
    return '<svg class="qr-code" viewBox="0 0 49 49" width="245" height="245" role="img" aria-label="' . e($label)
        . '" shape-rendering="crispEdges"><rect width="49" height="49" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
}
