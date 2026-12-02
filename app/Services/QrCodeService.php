<?php

namespace App\Services;

class QrCodeService
{
    /**
     * Generate an inline SVG QR code path and viewBox using byte-mode Version 1-5 Reed-Solomon EC Level L.
     *
     * @return array{size: int, path: string, viewBox: string}
     */
    public function generateSvg(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $specs = [
            1 => [26, 19, 7],
            2 => [44, 34, 10],
            3 => [70, 55, 15],
            4 => [100, 80, 20],
            5 => [134, 108, 26],
        ];

        $version = 1;
        while ($version <= 5 && count($bytes) > $specs[$version][1] - 2) {
            $version++;
        }

        if ($version > 5) {
            $bytes = array_slice($bytes, 0, $specs[5][1] - 2);
            $version = 5;
        }

        [, $dataCw, $ecCw] = $specs[$version];
        $bits = [];
        $putBits = static function (int $val, int $len) use (&$bits): void {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        $putBits(4, 4);
        $putBits(count($bytes), 8);
        foreach ($bytes as $byte) {
            $putBits($byte, 8);
        }

        $terminator = min(4, $dataCw * 8 - count($bits));
        $putBits(0, max(0, $terminator));
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $data = [];
        for ($i = 0, $max = count($bits); $i < $max; $i += 8) {
            $b = 0;
            for ($j = 0; $j < 8; $j++) {
                $b = ($b << 1) | $bits[$i + $j];
            }
            $data[] = $b;
        }

        $pad = 0xEC;
        while (count($data) < $dataCw) {
            $data[] = $pad;
            $pad ^= (0xEC ^ 0x11);
        }

        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if (($x & 256) !== 0) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        $mul = static fn (int $a, int $b): int => ($a !== 0 && $b !== 0) ? $exp[$log[$a] + $log[$b]] : 0;

        $gen = [1];
        for ($i = 0; $i < $ecCw; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            for ($j = 0, $gLen = count($gen); $j < $gLen; $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= $mul($gen[$j], $exp[$i]);
            }
            $gen = $next;
        }

        $rem = array_fill(0, $ecCw, 0);
        foreach ($data as $d) {
            $factor = $d ^ $rem[0];
            array_shift($rem);
            $rem[] = 0;
            for ($j = 0; $j < $ecCw; $j++) {
                $rem[$j] ^= $mul($gen[$j + 1], $factor);
            }
        }

        $all = array_merge($data, $rem);
        $size = 17 + 4 * $version;
        $matrix = array_fill(0, $size, array_fill(0, $size, false));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        $setFunc = static function (int $px, int $py, bool $val) use (&$matrix, &$isFunc, $size): void {
            if ($px >= 0 && $py >= 0 && $px < $size && $py < $size) {
                $matrix[$py][$px] = $val;
                $isFunc[$py][$px] = true;
            }
        };

        for ($i = 0; $i < $size; $i++) {
            $setFunc(6, $i, $i % 2 === 0);
            $setFunc($i, 6, $i % 2 === 0);
        }

        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $setFunc($cx + $dx, $cy + $dy, $dist !== 2 && $dist !== 4);
                }
            }
        }

        if ($version >= 2) {
            $center = $size - 7;
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $setFunc($center + $dx, $center + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }

        $formatData = (1 << 3) | 0;
        $remBits = $formatData;
        for ($i = 0; $i < 10; $i++) {
            $remBits = ($remBits << 1) ^ (($remBits >> 9) * 0x537);
        }
        $formatBits = (($formatData << 10) | $remBits) ^ 0x5412;
        $getBit = static fn (int $idx): bool => (($formatBits >> $idx) & 1) !== 0;

        for ($i = 0; $i <= 5; $i++) {
            $setFunc(8, $i, $getBit($i));
        }
        $setFunc(8, 7, $getBit(6));
        $setFunc(8, 8, $getBit(7));
        $setFunc(7, 8, $getBit(8));
        for ($i = 9; $i < 15; $i++) {
            $setFunc(14 - $i, 8, $getBit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $setFunc($size - 1 - $i, 8, $getBit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $setFunc(8, $size - 15 + $i, $getBit($i));
        }
        $setFunc(8, $size - 8, true);

        $bitIdx = 0;
        $totalBits = count($all) * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $px = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $py = $upward ? ($size - 1 - $vert) : $vert;
                    if (! $isFunc[$py][$px]) {
                        $bit = $bitIdx < $totalBits
                            ? ((($all[$bitIdx >> 3] >> (7 - ($bitIdx & 7))) & 1) === 1)
                            : false;
                        if (($px + $py) % 2 === 0) {
                            $bit = ! $bit;
                        }
                        $matrix[$py][$px] = $bit;
                        $bitIdx++;
                    }
                }
            }
        }

        $path = '';
        for ($py = 0; $py < $size; $py++) {
            for ($px = 0; $px < $size; $px++) {
                if ($matrix[$py][$px]) {
                    $path .= "M{$px} {$py}h1v1h-1z";
                }
            }
        }

        $boxSize = $size + 8;

        return [
            'size' => $size,
            'path' => $path,
            'viewBox' => "-4 -4 {$boxSize} {$boxSize}",
        ];
    }
}
