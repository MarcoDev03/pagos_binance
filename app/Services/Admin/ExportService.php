<?php

namespace App\Services\Admin;

use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportService
{
    /**
     * Exporta filas tabulares a CSV UTF-8 con BOM compatible con Excel.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    public function streamCsv(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $safeName = preg_replace('/[^A-Za-z0-9_\-.]/', '_', $filename) ?: 'export.csv';

        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // BOM UTF-8 para abrir tildes correctamente en Microsoft Excel
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers, ';');

            foreach ($rows as $row) {
                fputcsv($handle, array_map(static fn ($v) => $v ?? '', $row), ';');
            }

            fclose($handle);
        }, $safeName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Exporta filas tabulares a SpreadsheetML XML (.xls) compatible nativamente con Excel sin librerías externas.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    public function streamExcelXml(string $filename, string $sheetTitle, array $headers, iterable $rows): StreamedResponse
    {
        $safeName = preg_replace('/[^A-Za-z0-9_\-.]/', '_', $filename) ?: 'export.xls';
        $safeSheet = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $sheetTitle) ?: 'Reporte', 0, 31);

        return response()->streamDownload(function () use ($safeSheet, $headers, $rows): void {
            $e = static fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');

            echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
            echo '<?mso-application progid="Excel.Sheet"?>'."\n";
            echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" '
                .'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'."\n";
            echo '<Styles><Style ss:ID="hdr"><Font ss:Bold="1"/></Style></Styles>'."\n";
            echo '<Worksheet ss:Name="'.$e($safeSheet).'"><Table>'."\n";

            echo '<Row>';
            foreach ($headers as $header) {
                echo '<Cell ss:StyleID="hdr"><Data ss:Type="String">'.$e($header).'</Data></Cell>';
            }
            echo "</Row>\n";

            foreach ($rows as $row) {
                echo '<Row>';
                foreach ($row as $cell) {
                    $isNumeric = is_int($cell) || is_float($cell);
                    $type = $isNumeric ? 'Number' : 'String';
                    echo '<Cell><Data ss:Type="'.$type.'">'.$e($cell).'</Data></Cell>';
                }
                echo "</Row>\n";
            }

            echo '</Table></Worksheet></Workbook>';
        }, $safeName, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }
}
