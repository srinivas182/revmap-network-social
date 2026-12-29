<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use RuntimeException;
use ZipArchive;

/** A small Excel file: sheets with words and numbers, a bold first line and nothing else. */
final class Book
{
    /** @param array<string, list<list<string|int>>> $sheets name => rows, the first row is the head */
    public static function make(array $sheets): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'book');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The Excel file could not be made.');
        }

        $safe = fn (string $words): string => htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $words), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $names = array_keys($sheets);
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $all = fn (callable $one): string => implode('', array_map($one, array_keys($names), $names));
        $zip->addFromString('[Content_Types].xml', $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$all(fn (int $at): string => '<Override PartName="/xl/worksheets/sheet'.($at + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>').'</Types>');
        $zip->addFromString('_rels/.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head.'<workbook xmlns="'.$main.'" xmlns:r="'.$rel.'"><sheets>'.$all(fn (int $at, string $name): string => '<sheet name="'.$safe(mb_substr($name, 0, 31)).'" sheetId="'.($at + 1).'" r:id="rId'.($at + 1).'"/>').'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$all(fn (int $at): string => '<Relationship Id="rId'.($at + 1).'" Type="'.$rel.'/worksheet" Target="worksheets/sheet'.($at + 1).'.xml"/>').'<Relationship Id="rId'.(count($names) + 1).'" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $head.'<styleSheet xmlns="'.$main.'"><fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><name val="Arial"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');

        foreach (array_values($sheets) as $at => $rows) {
            $lines = '';

            foreach ($rows as $row => $cells) {
                $lines .= '<row r="'.($row + 1).'">'.implode('', array_map(fn (string|int $cell): string => is_int($cell) ? '<c'.($row === 0 ? ' s="1"' : '')."><v>{$cell}</v></c>" : '<c t="inlineStr"'.($row === 0 ? ' s="1"' : '').'><is><t xml:space="preserve">'.$safe($cell).'</t></is></c>', $cells)).'</row>';
            }

            $zip->addFromString('xl/worksheets/sheet'.($at + 1).'.xml', $head.'<worksheet xmlns="'.$main.'"><cols><col min="1" max="1" width="34" customWidth="1"/><col min="2" max="12" width="18" customWidth="1"/></cols><sheetData>'.$lines.'</sheetData></worksheet>');
        }

        $zip->close();
        $made = (string) file_get_contents($path);
        unlink($path);

        return $made;
    }
}
