<?php

namespace App\Services;

class BarcodeService
{
    /**
     * Standard Code 128 bar/space width patterns for symbol values 0..106.
     *
     * @var array<int, string>
     */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /**
     * Generate a scannable Code 128B 1D barcode inline SVG path and viewBox.
     *
     * @return array{width: int, height: int, path: string, viewBox: string, value: string}
     */
    public function generateCode128Svg(string $text, int $height = 40): array
    {
        $clean = preg_replace('/[^\x20-\x7E]/', '', trim($text)) ?? '';
        if ($clean === '') {
            $clean = 'P-000';
        }

        // Start Code B (value 104)
        $values = [104];
        $checksum = 104;

        $length = strlen($clean);
        for ($i = 0; $i < $length; $i++) {
            $codeValue = ord($clean[$i]) - 32;
            $values[] = $codeValue;
            $checksum += ($i + 1) * $codeValue;
        }

        $values[] = $checksum % 103;
        $values[] = 106; // Stop pattern

        $quietZone = 10;
        $cursorX = $quietZone;
        $path = '';

        foreach ($values as $symbol) {
            $pattern = self::PATTERNS[$symbol];
            $patternLen = strlen($pattern);

            for ($j = 0; $j < $patternLen; $j++) {
                $barWidth = (int) $pattern[$j];
                if ($j % 2 === 0) {
                    $path .= "M{$cursorX} 0h{$barWidth}v{$height}h-{$barWidth}z";
                }
                $cursorX += $barWidth;
            }
        }

        $totalWidth = $cursorX + $quietZone;

        return [
            'width' => $totalWidth,
            'height' => $height,
            'path' => $path,
            'viewBox' => "0 0 {$totalWidth} {$height}",
            'value' => $clean,
        ];
    }
}
