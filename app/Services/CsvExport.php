<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams a list as a CSV download (FR-IMP-02, FR-RPT-01). Opens in Excel directly. */
class CsvExport
{
    /**
     * @param  string[]  $headers
     * @param  iterable<array>  $rows
     */
    public static function stream(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $filename = preg_replace('/[^A-Za-z0-9_\-]+/', '-', $filename).'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel reads Bengali text correctly
            fputcsv($out, $headers, ",", "\"", "\\");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_bool($v) ? ($v ? __('Yes') : __('No')) : $v, array_values($row)), ",", "\"", "\\");
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
