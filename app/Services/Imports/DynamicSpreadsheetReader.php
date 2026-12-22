<?php

namespace App\Services\Imports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Pembaca spreadsheet dinamis lintas format (.xlsx, .xls, .csv).
 * Mendukung multi-sheet, auto-deteksi baris header (melewati baris judul/banner),
 * dan mempertahankan kolom tambahan agar tidak ada data yang hilang.
 */
class DynamicSpreadsheetReader
{
    /**
     * Baca seluruh sheet atau hanya sheet aktif dari berkas spreadsheet.
     *
     * @return array<int, array{sheet: string, header_row: int, headers: array<int, string>, normalized_headers: array<int, string>, rows: array<int, array<string, mixed>>}>
     */
    public function read(string $filePath, bool $allSheets = true): array
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION) ?: 'xlsx');
        if (in_array($ext, ['csv', 'txt'], true)) {
            $reader = new Csv();
        } elseif ($ext === 'xls') {
            $reader = new Xls();
        } elseif ($ext === 'xlsx') {
            $reader = new Xlsx();
        } else {
            $reader = IOFactory::createReaderForFile($filePath);
        }

        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }

        $spreadsheet = $reader->load($filePath);
        $sheets = $allSheets ? $spreadsheet->getAllSheets() : [$spreadsheet->getActiveSheet()];
        $result = [];

        foreach ($sheets as $sheet) {
            $rawRows = $sheet->toArray(null, true, false, false);
            $parsed = $this->parseSheetRows($rawRows, $sheet->getTitle());
            if ($parsed !== null) {
                $result[] = $parsed;
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $result;
    }

    /**
     * Parse baris mentah satu sheet menjadi header ternormalisasi dan daftar asosiatif baris.
     */
    public function parseSheetRows(array $rawRows, string $sheetTitle = 'Sheet1'): ?array
    {
        $nonEmpty = [];
        foreach ($rawRows as $rowIdx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $hasContent = false;
            foreach ($row as $cell) {
                if ($cell !== null && trim((string) $cell) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if ($hasContent) {
                $nonEmpty[] = ['orig_idx' => $rowIdx + 1, 'cells' => $row];
            }
        }

        if (count($nonEmpty) < 2) {
            return null;
        }

        // Auto-deteksi baris header: lewati baris banner judul yang hanya terisi 1 sel sedangkan baris berikutnya punya >= 3 kolom.
        $headerPos = 0;
        $firstCellsNonEmpty = count(array_filter($nonEmpty[0]['cells'], fn ($v) => $v !== null && trim((string) $v) !== ''));
        $secondCellsNonEmpty = count(array_filter($nonEmpty[1]['cells'], fn ($v) => $v !== null && trim((string) $v) !== ''));
        if ($firstCellsNonEmpty <= 1 && $secondCellsNonEmpty >= 3) {
            $headerPos = 1;
        }

        if (count($nonEmpty) <= $headerPos + 1) {
            return null;
        }

        $rawHeaders = array_map(fn ($v) => trim((string) ($v ?? '')), $nonEmpty[$headerPos]['cells']);
        $dataSlice = array_slice($nonEmpty, $headerPos + 1);

        // Trim kolom kosong paling kanan yang memang kosong di header maupun seluruh baris data
        while (count($rawHeaders) > 0 && end($rawHeaders) === '') {
            $colIdx = count($rawHeaders) - 1;
            $hasAnyData = false;
            foreach ($dataSlice as $entry) {
                if (isset($entry['cells'][$colIdx]) && trim((string) $entry['cells'][$colIdx]) !== '') {
                    $hasAnyData = true;
                    break;
                }
            }
            if (! $hasAnyData) {
                array_pop($rawHeaders);
            } else {
                break;
            }
        }

        $normalizedHeaders = array_map([self::class, 'normalizeHeader'], $rawHeaders);
        $rows = [];

        foreach ($dataSlice as $entry) {
            $cells = $entry['cells'];
            $assoc = [];
            $extraCols = [];
            $positional = [];

            $maxCols = max(count($rawHeaders), count($cells));
            for ($c = 0; $c < $maxCols; $c++) {
                $rawVal = $cells[$c] ?? null;
                $val = $rawVal === null ? '' : trim((string) $rawVal);
                $positional[$c] = $val;

                $hdr = $rawHeaders[$c] ?? '';
                $norm = $normalizedHeaders[$c] ?? '';

                if ($norm !== '') {
                    if (! array_key_exists($norm, $assoc) || $assoc[$norm] === '') {
                        $assoc[$norm] = $val;
                    } elseif ($val !== '') {
                        $extraCols["col_{$c}_{$norm}"] = $val;
                    }
                    $assoc["_raw_headers"][$norm] = $hdr;
                } elseif ($val !== '') {
                    $extraCols["col_{$c}"] = $val;
                }
            }

            $rows[] = [
                '_sheet' => $sheetTitle,
                '_line' => $entry['orig_idx'],
                '_positional' => $positional,
                '_extra' => $extraCols,
                'fields' => $assoc,
            ];
        }

        return [
            'sheet' => $sheetTitle,
            'header_row' => $nonEmpty[$headerPos]['orig_idx'],
            'headers' => $rawHeaders,
            'normalized_headers' => $normalizedHeaders,
            'rows' => $rows,
        ];
    }

    public static function normalizeHeader(?string $header): string
    {
        $norm = strtolower(trim((string) ($header ?? '')));

        return str_replace([' ', '_', '-', '.', ':', '/', '(', ')', '&', ','], '', $norm);
    }

    /**
     * Normalisasi NIY/NIK yang terbaca sebagai notasi ilmiah Excel (mis. 2.6081573E7).
     */
    public static function normalizeIdentifier(?string $value): string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '' || $v === '-' || strcasecmp($v, '#N/A') === 0) {
            return '';
        }
        if (is_numeric($v) && (stripos($v, 'e') !== false || str_ends_with($v, '.0'))) {
            $v = sprintf('%.0f', (float) $v);
        }

        return $v;
    }

    /**
     * Normalisasi angka jam Excel (0..1 pecahan hari) atau string jam ("07.30", "07:30", "07:30:00") -> "HH:MM:SS".
     */
    public static function normalizeTime(?string $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '' || $v === '-') {
            return null;
        }

        if (is_numeric($v)) {
            $num = (float) $v;
            if ($num >= 0 && $num < 1.5) {
                try {
                    $dt = ExcelDate::excelToDateTimeObject($num);

                    return $dt->format('H:i:s');
                } catch (\Throwable) {
                    $totalSeconds = (int) round(($num - floor($num)) * 86400);
                    $hours = intdiv($totalSeconds, 3600) % 24;
                    $mins = intdiv($totalSeconds % 3600, 60);
                    $secs = $totalSeconds % 60;

                    return sprintf('%02d:%02d:%02d', $hours, $mins, $secs);
                }
            }
        }

        $v = str_replace('.', ':', $v);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $v, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            $s = isset($m[3]) ? (int) $m[3] : 0;
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 && $s >= 0 && $s <= 59) {
                return sprintf('%02d:%02d:%02d', $h, $i, $s);
            }
        }

        return null;
    }

    /**
     * Konversi nama hari Indonesia/Inggris atau angka ke integer 1..7 (Senin=1 .. Minggu=7).
     */
    public static function normalizeDayOfWeek(mixed $value): ?int
    {
        if (is_numeric($value)) {
            $n = (int) $value;

            return ($n >= 1 && $n <= 7) ? $n : null;
        }

        $v = strtolower(trim((string) ($value ?? '')));
        return match ($v) {
            'senin', 'monday', 'mon', 'ahad/senin' => 1,
            'selasa', 'tuesday', 'tue' => 2,
            'rabu', 'wednesday', 'wed' => 3,
            'kamis', 'thursday', 'thu' => 4,
            'jumat', "jum'at", 'friday', 'fri' => 5,
            'sabtu', 'saturday', 'sat' => 6,
            'minggu', 'ahad', 'sunday', 'sun' => 7,
            default => null,
        };
    }

    /**
     * Konversi status aktif string/bool.
     */
    public static function normalizeBool(mixed $value, bool $default = true): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $v = strtolower(trim((string) ($value ?? '')));
        if ($v === '') {
            return $default;
        }
        if (in_array($v, ['1', 'true', 'yes', 'ya', 'aktif', 'active', 'on'], true)) {
            return true;
        }
        if (in_array($v, ['0', 'false', 'no', 'tidak', 'nonaktif', 'non-aktif', 'inactive', 'off'], true)) {
            return false;
        }

        return $default;
    }
}

