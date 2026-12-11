<?php

namespace App\Support;

use Carbon\Carbon;

class CsvImportHelper
{
    /**
     * Baca seluruh baris CSV dengan menghapus UTF-8 BOM dan mendeteksi delimiter (',' / ';' / "\t") otomatis.
     *
     * @return array<int, array<int, string>>
     */
    public static function parseFile(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        // Hapus UTF-8 BOM jika ada (umum pada file CSV ekspor Excel Windows)
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $lines = preg_split("/\r\n|\n|\r/", $raw) ?: [];
        $nonEmpty = array_values(array_filter($lines, static fn (string $l): bool => trim($l) !== ''));
        if ($nonEmpty === []) {
            return [];
        }

        $delimiter = self::detectDelimiter($nonEmpty[0]);

        $rows = [];
        foreach ($nonEmpty as $line) {
            $cols = str_getcsv($line, $delimiter);
            $rows[] = array_map(static fn ($col): string => trim((string) $col), $cols);
        }

        return $rows;
    }

    public static function detectDelimiter(string $headerLine): string
    {
        $candidates = [
            ';' => substr_count($headerLine, ';'),
            ',' => substr_count($headerLine, ','),
            "\t" => substr_count($headerLine, "\t"),
        ];
        arsort($candidates);
        $topDelimiter = (string) array_key_first($candidates);

        return $candidates[$topDelimiter] > 0 ? $topDelimiter : ',';
    }

    /**
     * Normalisasi string header menjadi snake_case lowercase untuk pencocokan kolom yang fleksibel.
     *
     * @param  array<int, string>  $row
     * @return array<string, int>
     */
    public static function mapHeaderColumns(array $row): array
    {
        $map = [];
        foreach ($row as $idx => $col) {
            $key = strtolower(trim($col));
            $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? $key;
            $key = trim($key, '_');
            if ($key !== '') {
                $map[$key] = $idx;
            }
        }

        return $map;
    }

    /**
     * Parse berbagai format tanggal umum dari Excel/CSV menjadi YYYY-MM-DD (Asia/Jakarta).
     */
    public static function parseDate(string $raw): ?string
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        $formats = [
            'Y-m-d',
            'd/m/Y',
            'd-m-Y',
            'Y/m/d',
            'j/n/Y',
            'j-n-Y',
            'd.m.Y',
        ];

        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat('!'.$fmt, $value, 'Asia/Jakarta');
                if ($dt !== false && $dt->format($fmt) === $value) {
                    return $dt->toDateString();
                }
            } catch (\Throwable) {
                // Coba format berikutnya
            }
        }

        // Dukungan angka serial tanggal Excel (mis. 46368)
        if (ctype_digit($value) && (int) $value >= 25569 && (int) $value <= 73050) {
            return Carbon::createFromTimestamp(((int) $value - 25569) * 86400, 'UTC')->toDateString();
        }

        try {
            return Carbon::parse($value, 'Asia/Jakarta')->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Normalisasi jam (07:00, 7:00, 07.00, 07:00:00) menjadi HH:MM.
     */
    public static function parseTime(string $raw): ?string
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        $value = str_replace('.', ':', $value);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m) === 1) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59) {
                return sprintf('%02d:%02d', $h, $min);
            }
        }

        return null;
    }

    /**
     * Tambahkan UTF-8 BOM agar Excel Windows membuka CSV tanpa merusak karakter atau kolom.
     */
    public static function withUtf8Bom(string $csv): string
    {
        return "\xEF\xBB\xBF".$csv;
    }
}
