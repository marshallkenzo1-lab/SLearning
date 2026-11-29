<?php
/**
 * SLearning - Pembuat QR lokal untuk tautan undangan kelas.
 * Tidak memakai layanan QR pihak ketiga; QR dibuat di server ini.
 * Mendukung versi 1 sampai 6, level koreksi L, mode byte.
 */

if (!function_exists('sl_qr_gf_mul')) {
    function sl_qr_gf_mul(int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ ((($z >> 7) & 1) * 0x11D)) & 0xFF;
            $z ^= (($x >> $i) & 1) * $y;
        }
        return $z & 0xFF;
    }
}

if (!function_exists('sl_qr_rs_divisor')) {
    function sl_qr_rs_divisor(int $degree): array {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = sl_qr_gf_mul($result[$j], $root);
                if ($j + 1 < $degree) $result[$j] ^= $result[$j + 1];
            }
            $root = sl_qr_gf_mul($root, 0x02);
        }
        return $result;
    }
}

if (!function_exists('sl_qr_rs_remainder')) {
    function sl_qr_rs_remainder(array $data, array $divisor): array {
        $degree = count($divisor);
        $result = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $result[0];
            for ($i = 0; $i < $degree - 1; $i++) $result[$i] = $result[$i + 1];
            $result[$degree - 1] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $result[$i] ^= sl_qr_gf_mul($divisor[$i], $factor);
            }
        }
        return $result;
    }
}

if (!function_exists('sl_qr_get_bit')) {
    function sl_qr_get_bit(int $value, int $index): bool {
        return (($value >> $index) & 1) === 1;
    }
}

if (!function_exists('sl_qr_format_bits')) {
    function sl_qr_format_bits(int $eclBits, int $mask): int {
        $data = ($eclBits << 3) | $mask;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ((($rem >> $i) & 1) === 1) $rem ^= 0x537 << ($i - 10);
        }
        return (($data << 10) | $rem) ^ 0x5412;
    }
}

if (!function_exists('sl_qr_mask')) {
    function sl_qr_mask(int $mask, int $x, int $y): bool {
        switch ($mask) {
            case 0: return ($x + $y) % 2 === 0;
            case 1: return $y % 2 === 0;
            case 2: return $x % 3 === 0;
            case 3: return ($x + $y) % 3 === 0;
            case 4: return (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0;
            case 5: return (($x * $y) % 2) + (($x * $y) % 3) === 0;
            case 6: return ((($x * $y) % 2) + (($x * $y) % 3)) % 2 === 0;
            default: return ((($x + $y) % 2) + (($x * $y) % 3)) % 2 === 0;
        }
    }
}

if (!function_exists('sl_qr_penalty')) {
    function sl_qr_penalty(array $matrix, int $size): int {
        $penalty = 0;

        for ($pass = 0; $pass < 2; $pass++) {
            for ($i = 0; $i < $size; $i++) {
                $line = [];
                for ($j = 0; $j < $size; $j++) {
                    $line[] = $pass === 0 ? $matrix[$i][$j] : $matrix[$j][$i];
                }

                $runColor = $line[0];
                $run = 1;
                for ($j = 1; $j < $size; $j++) {
                    if ($line[$j] === $runColor) {
                        $run++;
                    } else {
                        if ($run >= 5) $penalty += 3 + ($run - 5);
                        $runColor = $line[$j];
                        $run = 1;
                    }
                }
                if ($run >= 5) $penalty += 3 + ($run - 5);

                for ($j = 0; $j <= $size - 7; $j++) {
                    $pattern = [$line[$j], $line[$j + 1], $line[$j + 2], $line[$j + 3], $line[$j + 4], $line[$j + 5], $line[$j + 6]];
                    if ($pattern !== [true, false, true, true, true, false, true]) continue;
                    $before = $j >= 4 && !$line[$j - 1] && !$line[$j - 2] && !$line[$j - 3] && !$line[$j - 4];
                    $after = $j + 10 < $size && !$line[$j + 7] && !$line[$j + 8] && !$line[$j + 9] && !$line[$j + 10];
                    if ($before || $after) $penalty += 40;
                }
            }
        }

        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $matrix[$y][$x];
                if ($matrix[$y][$x + 1] === $c && $matrix[$y + 1][$x] === $c && $matrix[$y + 1][$x + 1] === $c) $penalty += 3;
            }
        }

        $dark = 0;
        foreach ($matrix as $row) foreach ($row as $cell) if ($cell) $dark++;
        $total = $size * $size;
        $penalty += (int)floor(abs($dark * 20 - $total * 10) / $total) * 10;

        return $penalty;
    }
}

if (!function_exists('sl_qr_matrix')) {
    function sl_qr_matrix(string $text): array {
        $byteCount = strlen($text);
        $versions = [
            1 => ['total' => 26,  'ec' => 7,  'blocks' => 1],
            2 => ['total' => 44,  'ec' => 10, 'blocks' => 1],
            3 => ['total' => 70,  'ec' => 15, 'blocks' => 1],
            4 => ['total' => 100, 'ec' => 20, 'blocks' => 1],
            5 => ['total' => 134, 'ec' => 26, 'blocks' => 1],
            6 => ['total' => 172, 'ec' => 18, 'blocks' => 2],
        ];

        $version = 0;
        foreach ($versions as $v => $spec) {
            $capacityBits = ($spec['total'] - $spec['ec'] * $spec['blocks']) * 8 - 12;
            if ($byteCount * 8 <= $capacityBits) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) throw new RuntimeException('Tautan undangan terlalu panjang untuk QR.');

        $spec = $versions[$version];
        $dataCapacity = $spec['total'] - $spec['ec'] * $spec['blocks'];
        $bits = '';
        $append = function (int $value, int $length) use (&$bits): void {
            $bits .= substr(str_pad(decbin($value), $length, '0', STR_PAD_LEFT), -$length);
        };

        $append(4, 4);
        $append($byteCount, 8);
        for ($i = 0; $i < $byteCount; $i++) $append(ord($text[$i]), 8);
        for ($i = 0; $i < 4 && strlen($bits) < $dataCapacity * 8; $i++) $bits .= '0';
        while (strlen($bits) % 8 !== 0) $bits .= '0';
        $pad = 0;
        while (strlen($bits) / 8 < $dataCapacity) {
            $append($pad % 2 === 0 ? 0xEC : 0x11, 8);
            $pad++;
        }

        $allBytes = [];
        for ($i = 0; $i < strlen($bits); $i += 8) $allBytes[] = bindec(substr($bits, $i, 8));

        $shortLen = intdiv($dataCapacity, $spec['blocks']);
        $longCount = $dataCapacity % $spec['blocks'];
        $dataBlocks = [];
        $offset = 0;
        for ($j = 0; $j < $spec['blocks']; $j++) {
            $length = $shortLen + ($j >= ($spec['blocks'] - $longCount) ? 1 : 0);
            $dataBlocks[] = array_slice($allBytes, $offset, $length);
            $offset += $length;
        }

        $divisor = sl_qr_rs_divisor($spec['ec']);
        $eccBlocks = [];
        foreach ($dataBlocks as $block) $eccBlocks[] = sl_qr_rs_remainder($block, $divisor);

        $codewords = [];
        $maxDataLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) if (isset($block[$i])) $codewords[] = $block[$i];
        }
        for ($i = 0; $i < $spec['ec']; $i++) {
            foreach ($eccBlocks as $block) $codewords[] = $block[$i];
        }

        $size = 17 + 4 * $version;
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));
        $setFunction = function (int $x, int $y, bool $dark) use (&$modules, &$isFunction, $size): void {
            if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) return;
            $modules[$y][$x] = $dark;
            $isFunction[$y][$x] = true;
        };

        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as $center) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $setFunction($center[0] + $dx, $center[1] + $dy, $dist !== 2 && $dist !== 4);
                }
            }
        }

        for ($i = 8; $i < $size - 8; $i++) {
            $setFunction($i, 6, $i % 2 === 0);
            $setFunction(6, $i, $i % 2 === 0);
        }

        $alignments = [
            2 => [6, 18], 3 => [6, 22], 4 => [6, 26],
            5 => [6, 30], 6 => [6, 34],
        ];
        if (isset($alignments[$version])) {
            $positions = $alignments[$version];
            $last = end($positions);
            foreach ($positions as $cx) {
                foreach ($positions as $cy) {
                    if (($cx === 6 && $cy === 6) || ($cx === 6 && $cy === $last) || ($cx === $last && $cy === 6)) continue;
                    for ($dy = -2; $dy <= 2; $dy++) {
                        for ($dx = -2; $dx <= 2; $dx++) {
                            $setFunction($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                        }
                    }
                }
            }
        }

        for ($i = 0; $i <= 5; $i++) {
            $setFunction(8, $i, false);
            $setFunction($i, 8, false);
        }
        $setFunction(8, 7, false);
        $setFunction(8, 8, false);
        $setFunction(7, 8, false);
        for ($i = 9; $i <= 14; $i++) $setFunction(14 - $i, 8, false);
        for ($i = 0; $i <= 7; $i++) $setFunction($size - 1 - $i, 8, false);
        for ($i = 8; $i <= 14; $i++) $setFunction(8, $size - 15 + $i, false);
        $setFunction(8, $size - 8, true);

        $best = null;
        $bestPenalty = PHP_INT_MAX;
        $totalBits = count($codewords) * 8;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $modules;
            $reserved = $isFunction;
            $format = sl_qr_format_bits(1, $mask);
            $placeFormat = function (int $x, int $y, bool $dark) use (&$candidate, &$reserved): void {
                $candidate[$y][$x] = $dark;
                $reserved[$y][$x] = true;
            };

            for ($i = 0; $i <= 5; $i++) $placeFormat(8, $i, sl_qr_get_bit($format, $i));
            $placeFormat(8, 7, sl_qr_get_bit($format, 6));
            $placeFormat(8, 8, sl_qr_get_bit($format, 7));
            $placeFormat(7, 8, sl_qr_get_bit($format, 8));
            for ($i = 9; $i <= 14; $i++) $placeFormat(14 - $i, 8, sl_qr_get_bit($format, $i));
            for ($i = 0; $i <= 7; $i++) $placeFormat($size - 1 - $i, 8, sl_qr_get_bit($format, $i));
            for ($i = 8; $i <= 14; $i++) $placeFormat(8, $size - 15 + $i, sl_qr_get_bit($format, $i));
            $placeFormat(8, $size - 8, true);

            $bitIndex = 0;
            $x = $size - 1;
            $upward = true;
            while ($x > 0) {
                if ($x === 6) $x--;
                for ($i = 0; $i < $size; $i++) {
                    $y = $upward ? $size - 1 - $i : $i;
                    for ($dx = 0; $dx < 2; $dx++) {
                        $xx = $x - $dx;
                        if ($xx < 0 || $y < 0 || $xx >= $size || $y >= $size) continue;
                        if ($reserved[$y][$xx]) continue;
                        $dark = false;
                        if ($bitIndex < $totalBits) {
                            $byte = $codewords[intdiv($bitIndex, 8)];
                            $dark = (($byte >> (7 - ($bitIndex % 8))) & 1) === 1;
                            $bitIndex++;
                        }
                        if (sl_qr_mask($mask, $xx, $y)) $dark = !$dark;
                        $candidate[$y][$xx] = $dark;
                    }
                }
                $x -= 2;
                $upward = !$upward;
            }

            $penalty = sl_qr_penalty($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $candidate;
            }
        }

        return $best;
    }
}

if (!function_exists('sl_qr_svg')) {
    function sl_qr_svg(array $matrix): string {
        $size = count($matrix);
        $border = 4;
        $total = $size + $border * 2;
        $path = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix[$y][$x]) $path .= 'M' . ($x + $border) . ' ' . ($y + $border) . 'h1v1h-1z';
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges" role="img" aria-label="QR undangan kelas">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#FFFFFF"/>'
            . '<path fill="#1D261D" d="' . $path . '"/></svg>';
    }
}
