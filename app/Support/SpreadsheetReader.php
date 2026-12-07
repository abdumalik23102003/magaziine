<?php

namespace App\Support;

use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

/** .xlsx (ZipArchive + SimpleXML) va .csv fayllardan qatorlarni o'qiydi. Qo'shimcha kutubxonasiz. */
final class SpreadsheetReader
{
    public const MAX_ROWS = 5000;

    /**
     * Birinchi qator sarlavha: kichik harfli ustun nomi => qiymat.
     *
     * @return list<array<string, string>>
     */
    public static function read(string $path, string $extension): array
    {
        $raw = match (strtolower($extension)) {
            'xlsx' => self::xlsx($path),
            'csv', 'txt' => self::csv($path),
            default => throw new InvalidArgumentException('Faqat .xlsx yoki .csv fayl qabul qilinadi.'),
        };

        if (count($raw) < 2) {
            return [];
        }

        if (count($raw) - 1 > self::MAX_ROWS) {
            throw new InvalidArgumentException('Faylda '.self::MAX_ROWS.' qatordan ko\'p bo\'lmasin.');
        }

        $header = array_map(fn ($h): string => mb_strtolower(trim((string) $h)), array_shift($raw));
        $rows = [];

        foreach ($raw as $cells) {
            $row = [];
            foreach ($header as $i => $name) {
                if ($name !== '') {
                    $row[$name] = trim((string) ($cells[$i] ?? ''));
                }
            }

            if (array_filter($row, fn (string $v): bool => $v !== '') !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private static function csv(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $first = strtok($text, "\n") ?: '';
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $rows = [];

        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            if (trim($line) !== '') {
                $rows[] = str_getcsv($line, $delimiter, '"', '');
            }
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private static function xlsx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('Fayl ochilmadi: to\'g\'ri .xlsx emas.');
        }

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $strings = [];

        if (($shared = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            foreach (self::xml($shared)->si ?? [] as $si) {
                $strings[] = self::text($si);
            }
        }

        $zip->close();

        if ($sheet === false) {
            throw new InvalidArgumentException('Faylda birinchi varaq topilmadi.');
        }

        $rows = [];

        foreach (self::xml($sheet)->sheetData->row ?? [] as $row) {
            $cells = [];

            foreach ($row->c as $cell) {
                $index = self::columnIndex((string) $cell['r']);
                $type = (string) $cell['t'];
                $cells[$index] = match ($type) {
                    's' => $strings[(int) $cell->v] ?? '',
                    'inlineStr' => self::text($cell->is),
                    default => (string) $cell->v,
                };
            }

            if ($cells !== []) {
                $line = [];
                for ($i = 0; $i <= max(array_keys($cells)); $i++) {
                    $line[] = $cells[$i] ?? '';
                }
                $rows[] = $line;
            }
        }

        return $rows;
    }

    private static function xml(string $content): SimpleXMLElement
    {
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);

        if ($xml === false) {
            throw new InvalidArgumentException('Fayl ichidagi ma\'lumot o\'qilmadi.');
        }

        return $xml;
    }

    private static function text(SimpleXMLElement $node): string
    {
        $text = '';

        if (isset($node->t)) {
            $text .= (string) $node->t;
        }

        foreach ($node->r ?? [] as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private static function columnIndex(string $ref): int
    {
        preg_match('/^[A-Z]+/', strtoupper($ref), $m);
        $index = 0;

        foreach (str_split($m[0] ?? 'A') as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }
}
