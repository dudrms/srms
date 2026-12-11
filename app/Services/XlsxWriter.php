<?php
declare(strict_types=1);

namespace App\Services;

/**
 * 외부 라이브러리·PHP zip 확장 없이 .xlsx 를 만든다(압축 없는 ZIP, 시트 1개 이상).
 * 모든 값은 문자열(inlineStr)로 저장하므로 "=1+1" 같은 값도 수식으로 실행되지 않고 앞자리 0도 보존된다.
 */
final class XlsxWriter
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const MAX_CELL = 32767;

    /**
     * @param list<string> $head 머리글(굵게·배경색, 첫 행 고정, 자동 필터)
     * @param list<list<mixed>> $rows
     * @param list<int> $widths 열 너비(문자 수). 비우면 내용 길이로 정한다.
     */
    public static function build(string $sheetName, array $head, array $rows, array $widths = []): string
    {
        return self::buildSheets([['name' => $sheetName, 'head' => $head, 'rows' => $rows, 'widths' => $widths]]);
    }

    /**
     * 여러 시트를 가진 통합문서. 시트 이름은 금지 문자를 바꾸고 31자로 줄이며 겹치면 번호를 붙인다.
     * @param list<array{name:string,head:list<string>,rows:list<list<mixed>>,widths?:list<int>}> $sheets
     */
    public static function buildSheets(array $sheets): string
    {
        if ($sheets === []) {
            throw new \InvalidArgumentException('no sheets');
        }
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $used = [];
        $types = '';
        $sheetTags = '';
        $defined = '';
        $rels = '';
        $parts = [];
        foreach (array_values($sheets) as $i => $s) {
            $n = $i + 1;
            $name = self::uniqueName((string)$s['name'], $used);
            [$sheet, $lastCol, $lastRow] = self::sheetXml($xml, $s['head'], $s['rows'], $s['widths'] ?? []);
            $parts['xl/worksheets/sheet' . $n . '.xml'] = $sheet;
            $types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $esc = self::esc($name);
            $sheetTags .= '<sheet name="' . $esc . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $defined .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\'' . str_replace("'", "''", $esc)
                . '\'!$A$1:$' . $lastCol . '$' . $lastRow . '</definedName>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="' . self::REL . '/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $styleId = count($sheets) + 1;
        $files = [
            '[Content_Types].xml' => $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . $types
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . self::REL . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $xml . '<workbook xmlns="' . self::NS . '" xmlns:r="' . self::REL . '">'
                . '<sheets>' . $sheetTags . '</sheets><definedNames>' . $defined . '</definedNames></workbook>',
            'xl/_rels/workbook.xml.rels' => $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . $rels . '<Relationship Id="rId' . $styleId . '" Type="' . self::REL . '/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $xml . '<styleSheet xmlns="' . self::NS . '">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                . '<fill><patternFill patternType="solid"><fgColor rgb="FFD9E1F2"/><bgColor indexed="64"/></patternFill></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ] + $parts;
        return self::zip($files);
    }

    /** @param list<string> $used 이미 쓴 이름(소문자) */
    private static function uniqueName(string $raw, array &$used): string
    {
        $base = mb_substr((string)preg_replace('/[\[\]:*?\/\\\\]/u', '_', trim($raw, " '")), 0, 31);
        $base = $base === '' ? 'Sheet' : $base;
        $name = $base;
        for ($i = 2; in_array(mb_strtolower($name), $used, true); $i++) {
            $name = mb_substr($base, 0, 31 - strlen((string)$i) - 1) . '_' . $i;
        }
        $used[] = mb_strtolower($name);
        return $name;
    }

    /** @return array{0:string,1:string,2:int} [시트 XML, 마지막 열 문자, 마지막 행] */
    private static function sheetXml(string $xml, array $head, array $rows, array $widths): array
    {
        $lastCol = self::col(max(0, count($head) - 1));
        $lastRow = count($rows) + 1;
        $sheet = $xml . '<worksheet xmlns="' . self::NS . '"><sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/><cols>';
        foreach (self::widths($head, $rows, $widths) as $i => $w) {
            $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $sheet .= '</cols><sheetData>' . self::row(1, $head, 1);
        foreach ($rows as $i => $row) {
            $sheet .= self::row($i + 2, array_values($row), 0);
        }
        $sheet .= '</sheetData><autoFilter ref="A1:' . $lastCol . $lastRow . '"/></worksheet>';
        return [$sheet, $lastCol, $lastRow];
    }

    /** 0 → A, 25 → Z, 26 → AA */
    public static function col(int $i): string
    {
        $s = '';
        for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }
        return $s;
    }

    /** @param list<mixed> $cells */
    private static function row(int $r, array $cells, int $style): string
    {
        $out = '<row r="' . $r . '">';
        foreach ($cells as $i => $v) {
            $s = self::text($v);
            if ($s === '') {
                continue;
            }
            $out .= '<c r="' . self::col($i) . $r . '" t="inlineStr"' . ($style > 0 ? ' s="' . $style . '"' : '')
                . '><is><t xml:space="preserve">' . self::esc($s) . '</t></is></c>';
        }
        return $out . '</row>';
    }

    private static function text(mixed $v): string
    {
        $s = mb_scrub((string)$v);
        $s = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
        return mb_substr($s, 0, self::MAX_CELL);
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param list<string> $head
     * @param list<list<mixed>> $rows
     * @param list<int> $given
     * @return list<int|float>
     */
    private static function widths(array $head, array $rows, array $given): array
    {
        $out = [];
        foreach ($head as $i => $h) {
            if (isset($given[$i])) {
                $out[] = $given[$i];
                continue;
            }
            $w = mb_strwidth(self::text($h));
            foreach ($rows as $row) {
                $w = max($w, mb_strwidth(self::text(array_values($row)[$i] ?? '')));
            }
            $out[] = min(60, max(8, $w + 2));
        }
        return $out;
    }

    /** 압축 없는 ZIP(저장 방식). @param array<string,string> $files 파일명 => 내용(파일명은 ASCII) */
    private static function zip(array $files): string
    {
        $dt = getdate();
        $time = ($dt['hours'] << 11) | ($dt['minutes'] << 5) | intdiv($dt['seconds'], 2);
        $date = ((max(1980, $dt['year']) - 1980) << 9) | ($dt['mon'] << 5) | $dt['mday'];
        $out = '';
        $central = '';
        $offset = 0;
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $size = strlen($data);
            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $time, $date, $crc, $size, $size, strlen($name), 0) . $name;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $time, $date, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
            $out .= $local . $data;
            $offset += strlen($local) + $size;
        }
        return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), $offset, 0);
    }
}
