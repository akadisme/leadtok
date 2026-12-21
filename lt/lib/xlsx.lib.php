<?php
// 엑셀(.xlsx) 파일 만들기 — 따로 설치할 것 없이 (카톡·드라이브로 보내기 좋게)
if (!defined('_GNUBOARD_')) exit;

function lt_xlsx_col($i) { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m).$s; $i = intdiv($i - $m - 1, 26); } return $s; }

/** $rows: 첫 줄은 제목 · 나머지는 내용 (모두 글자로 넣어요) */
function lt_xlsx_build($rows, $sheet = 'Sheet1', $widths = [])
{
    $x = function ($v) { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$v), ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
    $data = '';
    foreach (array_values($rows) as $ri => $row) {
        $data .= '<row r="'.($ri + 1).'">';
        foreach (array_values($row) as $ci => $v) {
            $data .= '<c r="'.lt_xlsx_col($ci).($ri + 1).'" t="inlineStr"'.($ri === 0 ? ' s="1"' : ' s="2"').'><is><t xml:space="preserve">'.$x($v).'</t></is></c>';
        }
        $data .= '</row>';
    }
    $cols = '';
    if ($widths) { $cols = '<cols>'; foreach (array_values($widths) as $i => $w) $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.(float)$w.'" customWidth="1"/>'; $cols .= '</cols>'; }
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$x($sheet).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="맑은 고딕"/></font><font><b/><sz val="11"/><name val="맑은 고딕"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE6F6F4"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'.$cols.'<sheetData>'.$data.'</sheetData></worksheet>',
    ];
    return lt_zip_store($files);
}

/** 압축 없이 담는 zip (엑셀 파일은 zip 이에요) */
function lt_zip_store($files)
{
    $out = ''; $cd = ''; $n = 0;
    $t = getdate(); $dt = (($t['year'] - 1980) << 25) | ($t['mon'] << 21) | ($t['mday'] << 16) | ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
    foreach ($files as $name => $body) {
        $crc = crc32($body); $len = strlen($body); $off = strlen($out);
        $out .= pack('VvvvVVVVvv', 0x04034b50, 20, 0x0800, 0, $dt, $crc, $len, $len, strlen($name), 0).$name.$body;
        $cd .= pack('VvvvvVVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $dt, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $off).$name;
        $n++;
    }
    return $out.$cd.pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($cd), strlen($out), 0);
}

function lt_xlsx_send($filename, $rows, $sheet = 'Sheet1', $widths = [])
{
    $bin = lt_xlsx_build($rows, $sheet, $widths);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $ascii = preg_replace('/[^A-Za-z0-9._-]/', '', $filename); if ($ascii === '' || $ascii[0] === '_' || $ascii[0] === '.') $ascii = 'leadtok'.$ascii;
    header('Content-Disposition: attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($filename));
    header('Content-Length: '.strlen($bin));
    echo $bin;
    exit;
}
