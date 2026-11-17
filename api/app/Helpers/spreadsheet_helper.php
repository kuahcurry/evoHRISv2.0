<?php

/**
 * Helper pembaca berkas spreadsheet sederhana tanpa dependency eksternal.
 * Dipakai oleh endpoint import/upload (mis. jadwal pegawai).
 */

if (!function_exists('spreadsheet_parse_file')) {
    /**
     * Parse file .xlsx / .xls / .csv / .txt menjadi array of rows.
     */
    function spreadsheet_parse_file($filePath, $originalName = '')
    {
        $ext = strtolower(pathinfo($originalName !== '' ? $originalName : $filePath, PATHINFO_EXTENSION));

        if ($ext === 'xlsx') {
            return spreadsheet_parse_xlsx($filePath);
        }

        if ($ext === 'xls') {
            $content = @file_get_contents($filePath);
            if ($content !== false && (stripos($content, '<table') !== false || stripos($content, '<html') !== false)) {
                return spreadsheet_parse_html_table($content);
            }
            return spreadsheet_parse_csv($filePath);
        }

        if ($ext === 'csv' || $ext === 'txt' || $ext === 'tsv') {
            return spreadsheet_parse_csv($filePath);
        }

        $content = @file_get_contents($filePath);
        if ($content !== false && stripos($content, '<table') !== false) {
            return spreadsheet_parse_html_table($content);
        }

        return spreadsheet_parse_csv($filePath);
    }
}

if (!function_exists('spreadsheet_parse_xlsx')) {
    function spreadsheet_parse_xlsx($filePath)
    {
        if (!class_exists('ZipArchive')) {
            throw new \Exception('Ekstensi ZipArchive tidak tersedia untuk membaca berkas .xlsx.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \Exception('Berkas .xlsx tidak dapat dibuka.');
        }

        $strings = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            $xmlStrings = simplexml_load_string($zip->getFromName('xl/sharedStrings.xml'));
            if ($xmlStrings !== false) {
                foreach ($xmlStrings->si as $si) {
                    if (isset($si->t)) {
                        $strings[] = (string)$si->t;
                    } elseif (isset($si->r)) {
                        $t = '';
                        foreach ($si->r as $r) { $t .= (string)$r->t; }
                        $strings[] = $t;
                    } else {
                        $strings[] = '';
                    }
                }
            }
        }

        $sheetName = 'xl/worksheets/sheet1.xml';
        if ($zip->locateName($sheetName) === false) {
            $zip->close();
            throw new \Exception('Lembar kerja sheet1.xml tidak ditemukan dalam berkas .xlsx.');
        }

        $sheetXml = simplexml_load_string($zip->getFromName($sheetName));
        if ($sheetXml === false) {
            $zip->close();
            throw new \Exception('Isi lembar kerja .xlsx tidak dapat dibaca.');
        }

        $colToIdx = function ($col) {
            $idx = 0;
            $col = strtoupper($col);
            for ($i = 0; $i < strlen($col); $i++) {
                $idx = $idx * 26 + (ord($col[$i]) - ord('A') + 1);
            }
            return $idx - 1;
        };

        $rows = [];
        foreach ($sheetXml->sheetData->row as $row) {
            $rowData = [];
            foreach ($row->c as $cell) {
                $ref = (string)$cell['r'];
                $colLetters = preg_replace('/[0-9]/', '', $ref);
                $colIdx = $colToIdx($colLetters);

                $t = (string)$cell['t'];
                $val = (string)$cell->v;

                if ($t === 's' && isset($strings[(int)$val])) {
                    $val = $strings[(int)$val];
                } elseif ($t === 'inlineStr' && isset($cell->is->t)) {
                    $val = (string)$cell->is->t;
                }

                $rowData[$colIdx] = $val;
            }

            if (!empty($rowData)) {
                $maxIdx = max(array_keys($rowData));
                $fullRow = [];
                for ($i = 0; $i <= $maxIdx; $i++) {
                    $fullRow[$i] = $rowData[$i] ?? '';
                }
                $rows[] = $fullRow;
            }
        }

        $zip->close();
        return $rows;
    }
}

if (!function_exists('spreadsheet_parse_html_table')) {
    function spreadsheet_parse_html_table($content)
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML(mb_convert_encoding($content, 'HTML-ENTITIES', 'UTF-8'));
        $trElements = $dom->getElementsByTagName('tr');

        $rows = [];
        foreach ($trElements as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $node) {
                if (in_array(strtolower($node->nodeName), ['th', 'td'])) {
                    $cells[] = trim($node->textContent);
                }
            }
            if (!empty($cells)) {
                $rows[] = $cells;
            }
        }
        return $rows;
    }
}

if (!function_exists('spreadsheet_parse_csv')) {
    function spreadsheet_parse_csv($filePath)
    {
        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            throw new \Exception('Tidak dapat membaca berkas CSV.');
        }

        $firstLine = fgets($handle);
        rewind($handle);

        $delimiter = ',';
        if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        }

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = $data;
        }
        fclose($handle);
        return $rows;
    }
}

if (!function_exists('spreadsheet_normalize_header')) {
    function spreadsheet_normalize_header($value)
    {
        $value = strtolower(trim((string)$value));
        $value = preg_replace('/[^a-z0-9]+/', '_', $value);
        return trim($value, '_');
    }
}
