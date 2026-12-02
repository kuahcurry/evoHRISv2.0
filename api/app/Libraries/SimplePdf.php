<?php

namespace App\Libraries;

/**
 * Lightweight zero-dependency pure-PHP PDF 1.4 generator for A4 reports.
 * Supports core Type1 Helvetica fonts (Regular, Bold, Italic), WinAnsi text
 * metrics & word wrapping, PNG logo embedding via GD + FlateDecode,
 * key-value grids, and auto-paginated tables with repeating headers.
 */
class SimplePdf
{
    public float $pageWidth = 595.28;   // A4 width in pt
    public float $pageHeight = 841.89;  // A4 height in pt
    public float $marginLeft = 34.0;
    public float $marginRight = 34.0;
    public float $marginTop = 30.0;
    public float $marginBottom = 40.0;

    private float $y = 30.0;
    private int $currentPage = -1;
    /** @var string[] */
    private array $pages = [];
    /** @var array<string, array{w:int, h:int, data:string}> */
    private array $images = [];
    private string $textColorCmd = '0.067 0.067 0.067 rg';

    private const WIDTHS_REGULAR = [
        32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556,
        64 => 1015, 65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556,
        96 => 333, 97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556,
        104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556, 111 => 556,
        112 => 556, 113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556, 118 => 500, 119 => 722,
        120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260, 125 => 334, 126 => 584,
    ];

    private const WIDTHS_BOLD = [
        32 => 278, 33 => 333, 34 => 474, 35 => 556, 36 => 556, 37 => 889, 38 => 722, 39 => 238,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 333, 59 => 333, 60 => 584, 61 => 584, 62 => 584, 63 => 611,
        64 => 975, 65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 333, 92 => 278, 93 => 333, 94 => 584, 95 => 556,
        96 => 333, 97 => 556, 98 => 611, 99 => 556, 100 => 611, 101 => 556, 102 => 333, 103 => 611,
        104 => 611, 105 => 278, 106 => 278, 107 => 556, 108 => 278, 109 => 889, 110 => 611, 111 => 611,
        112 => 611, 113 => 611, 114 => 389, 115 => 556, 116 => 333, 117 => 611, 118 => 556, 119 => 778,
        120 => 556, 121 => 556, 122 => 500, 123 => 389, 124 => 280, 125 => 389, 126 => 584,
    ];

    public function __construct()
    {
        $this->addPage();
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
        $this->y = $this->marginTop;
        $this->setLineWidth(0.5);
        $this->setDrawColor(51, 51, 51);
        $this->setFillColor(255, 255, 255);
        $this->setTextColor(17, 17, 17);
    }

    public function currentY(): float
    {
        return $this->y;
    }

    public function setY(float $y): void
    {
        $this->y = $y;
    }

    public function getContentWidth(): float
    {
        return $this->pageWidth - $this->marginLeft - $this->marginRight;
    }

    public function ensureSpace(float $neededHeight): bool
    {
        if ($this->y + $neededHeight > ($this->pageHeight - $this->marginBottom)) {
            $this->addPage();
            return true;
        }
        return false;
    }

    public function setFillColor(int $r, int $g, int $b): void
    {
        $this->append(sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255));
    }

    public function setDrawColor(int $r, int $g, int $b): void
    {
        $this->append(sprintf('%.3F %.3F %.3F RG', $r / 255, $g / 255, $b / 255));
    }

    public function setTextColor(int $r, int $g, int $b): void
    {
        $this->textColorCmd = sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255);
    }

    public function setLineWidth(float $w): void
    {
        $this->append(sprintf('%.2F w', $w));
    }

    public function rect(float $x, float $y, float $w, float $h, string $style = 'D'): void
    {
        $op = 'S';
        if ($style === 'F') {
            $op = 'f';
        } elseif ($style === 'DF' || $style === 'FD') {
            $op = 'B';
        }
        $pdfY = $this->pageHeight - ($y + $h);
        $this->append(sprintf('%.3F %.3F %.3F %.3F re %s', $x, $pdfY, $w, $h, $op));
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $py1 = $this->pageHeight - $y1;
        $py2 = $this->pageHeight - $y2;
        $this->append(sprintf('%.3F %.3F m %.3F %.3F l S', $x1, $py1, $x2, $py2));
    }

    public function text(float $x, float $y, string $text, string $font = 'F1', float $size = 9.0): void
    {
        $encoded = $this->escapePdfLiteral($this->toWinAnsi($text));
        $pdfY = $this->pageHeight - $y;
        $this->append(sprintf(
            "BT %s /%s %.2F Tf 1 0 0 1 %.3F %.3F Tm (%s) Tj ET",
            $this->textColorCmd,
            $font,
            $size,
            $x,
            $pdfY,
            $encoded
        ));
    }

    public function textAligned(
        float $x,
        float $y,
        float $w,
        string $text,
        string $align = 'L',
        string $font = 'F1',
        float $size = 9.0
    ): void {
        $textW = $this->getStringWidth($text, $font, $size);
        $tx = $x;
        if ($align === 'C') {
            $tx = $x + max(0.0, ($w - $textW) / 2.0);
        } elseif ($align === 'R') {
            $tx = $x + max(0.0, $w - $textW);
        }
        $this->text($tx, $y, $text, $font, $size);
    }

    public function addPngImage(string $filePath, float $x, float $y, float $maxW, float $maxH): bool
    {
        if (
            !is_file($filePath) ||
            !function_exists('imagecreatefrompng') ||
            !function_exists('imagecreatetruecolor') ||
            !function_exists('gzcompress')
        ) {
            return false;
        }

        try {
            $src = @imagecreatefrompng($filePath);
            if ($src === false) {
                return false;
            }

            $origW = imagesx($src);
            $origH = imagesy($src);
            if ($origW <= 0 || $origH <= 0) {
                unset($src);
                return false;
            }

            $targetW = $origW;
            $targetH = $origH;
            if ($origW > 320 || $origH > 320) {
                $scaleDown = min(320 / $origW, 320 / $origH);
                $targetW = max(1, (int) round($origW * $scaleDown));
                $targetH = max(1, (int) round($origH * $scaleDown));
            }

            $canvas = imagecreatetruecolor($targetW, $targetH);
            if ($canvas === false) {
                unset($src);
                return false;
            }

            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagealphablending($canvas, true);
            imagecopyresampled($canvas, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);

            $rawRgb = '';
            for ($py = 0; $py < $targetH; $py++) {
                for ($px = 0; $px < $targetW; $px++) {
                    $rgb = imagecolorat($canvas, $px, $py);
                    $rawRgb .= chr(($rgb >> 16) & 0xFF) . chr(($rgb >> 8) & 0xFF) . chr($rgb & 0xFF);
                }
            }

            unset($src, $canvas);

            $compressed = gzcompress($rawRgb, 6);
            if ($compressed === false) {
                return false;
            }

            $imgName = 'Im' . (count($this->images) + 1);
            $this->images[$imgName] = [
                'w' => $targetW,
                'h' => $targetH,
                'data' => $compressed,
            ];

            $scale = min($maxW / $targetW, $maxH / $targetH);
            $drawW = $targetW * $scale;
            $drawH = $targetH * $scale;
            $drawX = $x + ($maxW - $drawW) / 2.0;
            $drawY = $y + ($maxH - $drawH) / 2.0;
            $pdfY = $this->pageHeight - ($drawY + $drawH);

            $this->append(sprintf(
                'q %.3F 0 0 %.3F %.3F %.3F cm /%s Do Q',
                $drawW,
                $drawH,
                $drawX,
                $pdfY,
                $imgName
            ));
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getStringWidth(string $text, string $font = 'F1', float $size = 9.0): float
    {
        $winAnsi = $this->toWinAnsi($text);
        $map = ($font === 'F2') ? self::WIDTHS_BOLD : self::WIDTHS_REGULAR;
        $total = 0;
        $len = strlen($winAnsi);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($winAnsi[$i]);
            $total += $map[$ord] ?? 556;
        }
        return ($total / 1000.0) * $size;
    }

    /**
     * @return string[]
     */
    public function wrapText(string $text, float $maxWidth, string $font = 'F1', float $size = 8.0): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return ['-'];
        }

        $maxWidth = max(12.0, $maxWidth);
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $paragraph = trim(preg_replace('/\s+/', ' ', $paragraph) ?? '');
            if ($paragraph === '') {
                $lines[] = '';
                continue;
            }

            $words = explode(' ', $paragraph);
            $current = '';
            foreach ($words as $word) {
                $candidate = ($current === '') ? $word : ($current . ' ' . $word);
                if ($this->getStringWidth($candidate, $font, $size) <= $maxWidth) {
                    $current = $candidate;
                    continue;
                }

                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }

                if ($this->getStringWidth($word, $font, $size) <= $maxWidth) {
                    $current = $word;
                } else {
                    foreach ($this->breakLongToken($word, $maxWidth, $font, $size) as $idx => $chunk) {
                        if ($idx > 0 && $current !== '') {
                            $lines[] = $current;
                            $current = '';
                        }
                        $current = $chunk;
                    }
                }
            }

            if ($current !== '') {
                $lines[] = $current;
            }
        }

        return $lines ?: ['-'];
    }

    public function drawSectionHeader(string $title): void
    {
        $this->ensureSpace(44.0);
        $x = $this->marginLeft;
        $w = $this->getContentWidth();
        $h = 18.0;

        $this->setLineWidth(0.6);
        $this->setDrawColor(51, 51, 51);
        $this->setFillColor(233, 236, 239);
        $this->rect($x, $this->y, $w, $h, 'DF');

        $this->setTextColor(17, 17, 17);
        $this->text($x + 6.0, $this->y + 12.2, $title, 'F2', 8.5);
        $this->y += $h;
    }

    /**
     * @param array<int, array<int, array{label:string, value:string, full?:bool}>> $rows
     */
    public function drawKeyValueGrid(array $rows, float $labelW = 94.0): void
    {
        $totalW = $this->getContentWidth();
        $halfW = $totalW / 2.0;
        $valHalfW = $halfW - $labelW;
        $valFullW = $totalW - $labelW;
        $fontSize = 8.0;
        $lineH = 10.5;
        $padY = 4.0;
        $padX = 5.0;

        foreach ($rows as $row) {
            $isFull = (count($row) === 1) || !empty($row[0]['full']);
            if ($isFull) {
                $item = $row[0];
                $lblLines = $this->wrapText($item['label'], $labelW - 2 * $padX, 'F2', $fontSize);
                $valLines = $this->wrapText($item['value'], $valFullW - 2 * $padX, 'F1', $fontSize);
                $maxLines = max(count($lblLines), count($valLines), 1);
                $rowH = ($maxLines * $lineH) + (2 * $padY);

                $this->ensureSpace($rowH);
                $x = $this->marginLeft;
                $y = $this->y;

                $this->setLineWidth(0.5);
                $this->setDrawColor(68, 68, 68);
                $this->setFillColor(248, 249, 250);
                $this->rect($x, $y, $labelW, $rowH, 'DF');
                $this->setFillColor(255, 255, 255);
                $this->rect($x + $labelW, $y, $valFullW, $rowH, 'DF');

                $this->setTextColor(33, 37, 41);
                $this->drawWrappedCellLines($x + $padX, $y + $padY + $fontSize * 0.85, $lblLines, $lineH, $labelW - 2 * $padX, 'L', 'F2', $fontSize);
                $this->setTextColor(17, 17, 17);
                $this->drawWrappedCellLines($x + $labelW + $padX, $y + $padY + $fontSize * 0.85, $valLines, $lineH, $valFullW - 2 * $padX, 'L', 'F1', $fontSize);
                $this->y += $rowH;
            } else {
                $left = $row[0];
                $right = $row[1] ?? ['label' => '', 'value' => ''];
                $lLblLines = $this->wrapText($left['label'], $labelW - 2 * $padX, 'F2', $fontSize);
                $lValLines = $this->wrapText($left['value'], $valHalfW - 2 * $padX, 'F1', $fontSize);
                $rLblLines = $this->wrapText($right['label'], $labelW - 2 * $padX, 'F2', $fontSize);
                $rValLines = $this->wrapText($right['value'], $valHalfW - 2 * $padX, 'F1', $fontSize);
                $maxLines = max(count($lLblLines), count($lValLines), count($rLblLines), count($rValLines), 1);
                $rowH = ($maxLines * $lineH) + (2 * $padY);

                $this->ensureSpace($rowH);
                $x = $this->marginLeft;
                $y = $this->y;

                $this->setLineWidth(0.5);
                $this->setDrawColor(68, 68, 68);
                $this->setFillColor(248, 249, 250);
                $this->rect($x, $y, $labelW, $rowH, 'DF');
                $this->setFillColor(255, 255, 255);
                $this->rect($x + $labelW, $y, $valHalfW, $rowH, 'DF');
                $this->setFillColor(248, 249, 250);
                $this->rect($x + $halfW, $y, $labelW, $rowH, 'DF');
                $this->setFillColor(255, 255, 255);
                $this->rect($x + $halfW + $labelW, $y, $valHalfW, $rowH, 'DF');

                $baseY = $y + $padY + $fontSize * 0.85;
                $this->setTextColor(33, 37, 41);
                $this->drawWrappedCellLines($x + $padX, $baseY, $lLblLines, $lineH, $labelW - 2 * $padX, 'L', 'F2', $fontSize);
                $this->drawWrappedCellLines($x + $halfW + $padX, $baseY, $rLblLines, $lineH, $labelW - 2 * $padX, 'L', 'F2', $fontSize);
                $this->setTextColor(17, 17, 17);
                $this->drawWrappedCellLines($x + $labelW + $padX, $baseY, $lValLines, $lineH, $valHalfW - 2 * $padX, 'L', 'F1', $fontSize);
                $this->drawWrappedCellLines($x + $halfW + $labelW + $padX, $baseY, $rValLines, $lineH, $valHalfW - 2 * $padX, 'L', 'F1', $fontSize);
                $this->y += $rowH;
            }
        }
    }

    /**
     * @param array<int, array{label:string, width:float, align?:string}> $columns
     * @param array<int, array<int, string>> $rows
     */
    public function drawTable(array $columns, array $rows, string $emptyText): void
    {
        $padX = 4.0;
        $padY = 4.0;
        $hdrFontSize = 7.8;
        $hdrLineH = 10.0;
        $cellFontSize = 7.8;
        $cellLineH = 10.2;

        $headerWrapped = [];
        $headerMaxLines = 1;
        foreach ($columns as $cIdx => $col) {
            $wrapped = $this->wrapText($col['label'], $col['width'] - 2 * $padX, 'F2', $hdrFontSize);
            $headerWrapped[$cIdx] = $wrapped;
            $headerMaxLines = max($headerMaxLines, count($wrapped));
        }
        $headerH = ($headerMaxLines * $hdrLineH) + (2 * $padY);

        $drawHeader = function () use ($columns, $headerWrapped, $headerH, $padX, $padY, $hdrFontSize, $hdrLineH): void {
            $cx = $this->marginLeft;
            $y = $this->y;
            $this->setLineWidth(0.5);
            $this->setDrawColor(68, 68, 68);
            foreach ($columns as $cIdx => $col) {
                $w = $col['width'];
                $this->setFillColor(241, 243, 245);
                $this->rect($cx, $y, $w, $headerH, 'DF');
                $this->setTextColor(17, 17, 17);
                $this->drawWrappedCellLines(
                    $cx + $padX,
                    $y + $padY + $hdrFontSize * 0.85,
                    $headerWrapped[$cIdx],
                    $hdrLineH,
                    $w - 2 * $padX,
                    'C',
                    'F2',
                    $hdrFontSize
                );
                $cx += $w;
            }
            $this->y += $headerH;
        };

        if (empty($rows)) {
            $emptyH = 20.0;
            $this->ensureSpace($headerH + $emptyH);
            $drawHeader();
            $totalW = $this->getContentWidth();
            $this->setLineWidth(0.5);
            $this->setDrawColor(68, 68, 68);
            $this->setFillColor(255, 255, 255);
            $this->rect($this->marginLeft, $this->y, $totalW, $emptyH, 'DF');
            $this->setTextColor(100, 100, 100);
            $this->textAligned($this->marginLeft + $padX, $this->y + 12.5, $totalW - 2 * $padX, $emptyText, 'C', 'F3', 7.8);
            $this->y += $emptyH;
            return;
        }

        $this->ensureSpace($headerH + 18.0);
        $drawHeader();

        foreach ($rows as $rIdx => $row) {
            $cellWrapped = [];
            $maxLines = 1;
            foreach ($columns as $cIdx => $col) {
                $val = (string) ($row[$cIdx] ?? '-');
                $wrapped = $this->wrapText($val, $col['width'] - 2 * $padX, 'F1', $cellFontSize);
                $cellWrapped[$cIdx] = $wrapped;
                $maxLines = max($maxLines, count($wrapped));
            }
            $rowH = ($maxLines * $cellLineH) + (2 * $padY);

            if ($this->ensureSpace($rowH)) {
                $drawHeader();
            }

            $cx = $this->marginLeft;
            $y = $this->y;
            $isAlt = ($rIdx % 2) === 1;

            $this->setLineWidth(0.5);
            $this->setDrawColor(68, 68, 68);
            foreach ($columns as $cIdx => $col) {
                $w = $col['width'];
                $align = $col['align'] ?? 'L';
                if ($isAlt) {
                    $this->setFillColor(251, 252, 253);
                } else {
                    $this->setFillColor(255, 255, 255);
                }
                $this->rect($cx, $y, $w, $rowH, 'DF');
                $this->setTextColor(17, 17, 17);
                $this->drawWrappedCellLines(
                    $cx + $padX,
                    $y + $padY + $cellFontSize * 0.85,
                    $cellWrapped[$cIdx],
                    $cellLineH,
                    $w - 2 * $padX,
                    $align,
                    'F1',
                    $cellFontSize
                );
                $cx += $w;
            }
            $this->y += $rowH;
        }
    }

    public function output(string $footerLeft = ''): string
    {
        $totalPages = count($this->pages);
        $savedPage = $this->currentPage;
        $footerY = $this->pageHeight - 22.0;
        $ruleY = $this->pageHeight - 31.0;

        for ($p = 0; $p < $totalPages; $p++) {
            $this->currentPage = $p;
            $this->setLineWidth(0.4);
            $this->setDrawColor(190, 190, 190);
            $this->line($this->marginLeft, $ruleY, $this->pageWidth - $this->marginRight, $ruleY);
            $this->setTextColor(100, 100, 100);
            if ($footerLeft !== '') {
                $this->text($this->marginLeft, $footerY, $footerLeft, 'F3', 7.5);
            }
            $pageLabel = 'Halaman ' . ($p + 1) . ' / ' . $totalPages;
            $this->textAligned($this->marginLeft, $footerY, $this->getContentWidth(), $pageLabel, 'R', 'F1', 7.5);
        }
        $this->currentPage = $savedPage;

        $objects = [];
        // 1: Catalog, 2: Pages, 3: F1 Helvetica, 4: F2 Helvetica-Bold, 5: F3 Helvetica-Oblique
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = ''; // Placeholder populated after page IDs are assigned
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>";

        $nextId = 6;
        $xObjectEntries = [];
        foreach ($this->images as $imgName => $img) {
            $objId = $nextId++;
            $len = strlen($img['data']);
            $objects[$objId] = "<< /Type /XObject /Subtype /Image /Width {$img['w']} /Height {$img['h']} "
                . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length {$len} >>\n"
                . "stream\n" . $img['data'] . "\nendstream";
            $xObjectEntries[] = "/{$imgName} {$objId} 0 R";
        }

        $xObjDict = empty($xObjectEntries) ? '' : ' /XObject << ' . implode(' ', $xObjectEntries) . ' >>';
        $resources = "<< /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >>{$xObjDict} >>";

        $pageIds = [];
        foreach ($this->pages as $stream) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageIds[] = $pageId;

            $streamLen = strlen($stream);
            $objects[$contentId] = "<< /Length {$streamLen} >>\nstream\n{$stream}\nendstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R "
                . "/MediaBox [0 0 " . sprintf('%.2F %.2F', $this->pageWidth, $this->pageHeight) . "] "
                . "/Resources {$resources} /Contents {$contentId} 0 R >>";
        }

        $kids = implode(' ', array_map(static fn (int $id): string => "{$id} 0 R", $pageIds));
        $objects[2] = "<< /Type /Pages /Kids [ {$kids} ] /Count " . count($pageIds) . " >>";

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $maxId; $id++) {
            $off = $offsets[$id] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }

        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    /**
     * @param string[] $lines
     */
    private function drawWrappedCellLines(
        float $x,
        float $startY,
        array $lines,
        float $lineH,
        float $maxW,
        string $align,
        string $font,
        float $size
    ): void {
        $y = $startY;
        foreach ($lines as $line) {
            if ($line !== '') {
                $this->textAligned($x, $y, $maxW, $line, $align, $font, $size);
            }
            $y += $lineH;
        }
    }

    /**
     * @return string[]
     */
    private function breakLongToken(string $token, float $maxWidth, string $font, float $size): array
    {
        $chunks = [];
        $current = '';
        $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($token);
        foreach ($chars as $ch) {
            $next = $current . $ch;
            if ($current !== '' && $this->getStringWidth($next, $font, $size) > $maxWidth) {
                $chunks[] = $current;
                $current = $ch;
            } else {
                $current = $next;
            }
        }
        if ($current !== '') {
            $chunks[] = $current;
        }
        return $chunks ?: [$token];
    }

    private function toWinAnsi(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $replaced = strtr($decoded, [
            "\u{2013}" => '-',
            "\u{2014}" => '-',
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{2022}" => '*',
            "\u{2192}" => '->',
            "\u{2264}" => '<=',
            "\u{2265}" => '>=',
            "\u{00A0}" => ' ',
        ]);

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'WINDOWS-1252//TRANSLIT//IGNORE', $replaced);
            if ($converted !== false) {
                return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $converted) ?? $converted;
            }
        }

        return preg_replace('/[^\x20-\x7E\xA0-\xFF]/', '?', $replaced) ?? $replaced;
    }

    private function escapePdfLiteral(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function append(string $cmd): void
    {
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }
}
