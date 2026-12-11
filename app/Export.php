<?php
declare(strict_types=1);

namespace Portal;

use ZipArchive;

const EXPORT_HEADERS = ['Collaborateur', 'Département', 'Demande', 'Date de début', 'Date de fin', 'Montant ou durée', 'Statut'];

function reportRows(string $kind, array $rows): array
{
    return array_map(static function (array $row) use ($kind): array {
        return [
            recordName($row['employee_id']), recordName($row['department_id']),
            (string) ($kind === 'expenses' ? $row['name'] : recordName($row['holiday_status_id'])),
            dateLabel($row['request_date_from'] ?? $row['date_from'] ?? $row['date'] ?? false),
            dateLabel($row['request_date_to'] ?? $row['date_to'] ?? false),
            $kind === 'expenses' ? money((float) $row['total_amount_currency'], recordName($row['currency_id'])) : (string) $row['duration_display'],
            stateLabel($row['state']),
        ];
    }, $rows);
}

function exportPdf(array $rows): never
{
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
    $pages = [];
    foreach (array_chunk($rows ?: [['Aucun résultat']], 35) as $index => $chunk) {
        $commands = "0.20 0.09 0.38 rg\n";
        $draw = static function (string $value, int $x, int $y, int $size): string {
            $latin = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: ' ';
            $escaped = strtr($latin, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
            return "BT /F1 $size Tf $x $y Td ($escaped) Tj ET\n";
        };
        $commands .= $draw('Nexora HR · Rapport des demandes', 28, 555, 16)
            . $draw('Page ' . ($index + 1) . ' · ' . date('d/m/Y'), 680, 555, 10);
        $widths = [25, 21, 30, 15, 15, 22, 23];
        $positions = [28, 154, 264, 412, 502, 588, 698];
        foreach ([EXPORT_HEADERS, ...$chunk] as $line => $values) {
            $y = 525 - $line * 14;
            if ($line % 2 === 0) {
                $commands .= "0.95 0.94 0.98 rg 24 " . ($y - 4) . " 792 13 re f\n";
            }
            $commands .= "0.11 0.08 0.21 rg\n";
            foreach ($values as $col => $value) {
                $commands .= $draw(mb_strimwidth($value, 0, $widths[$col], '…'), $positions[$col], $y, 8);
            }
        }
        $content = count($objects) + 1;
        $objects[$content] = '<< /Length ' . strlen($commands) . " >>\nstream\n" . $commands . 'endstream';
        $page = $content + 1;
        $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R >> >> /Contents $content 0 R >>";
        $pages[] = "$page 0 R";
    }
    $objects[2] = '<< /Type /Pages /Count ' . count($pages) . ' /Kids [' . implode(' ', $pages) . '] >>';
    $file = "%PDF-1.4\n";
    $offsets = ["0000000000 65535 f \n"];
    foreach ($objects as $index => $object) {
        $offsets[] = sprintf("%010d 00000 n \n", strlen($file));
        $file .= "$index 0 obj\n$object\nendobj\n";
    }
    $start = strlen($file);
    $count = count($offsets);
    $file .= "xref\n0 $count\n" . implode($offsets) . "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
    download($file, 'rapport-nexora.pdf', 'application/pdf');
}

function exportExcel(array $rows): never
{
    $temp = tempnam(privateStorage(), 'rapport-');
    if (!$temp) {
        throw new \RuntimeException('Le fichier du rapport ne peut pas être créé.');
    }
    try {
        $archive = new ZipArchive();
        if ($archive->open($temp, ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Le classeur ne peut pas être créé.');
        }
        $files = [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Demandes" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
        ];
        $sheet = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="7" width="24" customWidth="1"/></cols><sheetData>';
        foreach ([EXPORT_HEADERS, ...$rows] as $index => $row) {
            $number = $index + 1;
            $sheet .= '<row r="' . $number . '">';
            foreach ($row as $col => $value) {
                $cell = chr(65 + $col) . $number;
                $text = htmlspecialchars($value, ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
                $sheet .= '<c r="' . $cell . '" t="inlineStr"><is><t xml:space="preserve">' . $text . '</t></is></c>';
            }
            $sheet .= '</row>';
        }
        $files['xl/worksheets/sheet1.xml'] = $sheet . '</sheetData></worksheet>';
        foreach ($files as $path => $xml) {
            $archive->addFromString($path, '<?xml version="1.0" encoding="UTF-8"?>' . $xml);
        }
        if (!$archive->close() || ($file = file_get_contents($temp)) === false) {
            throw new \RuntimeException('Le classeur ne peut pas être enregistré.');
        }
    } finally {
        unlink($temp);
    }
    download($file, 'rapport-nexora.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}

function download(string $contents, string $name, string $mime): never
{
    header('Content-Type: ' . $mime);
    header("Content-Disposition: attachment; filename=\"document\"; filename*=UTF-8''" . rawurlencode($name));
    header('Content-Length: ' . strlen($contents));
    echo $contents;
    exit;
}
