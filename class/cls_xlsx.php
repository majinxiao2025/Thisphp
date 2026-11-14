<?php
/**
 * 极简 xlsx 导出（不依赖第三方库，只用 PHP 自带的 ZipArchive）
 * 用法：inClass('xlsx')->download('文件名.xlsx', '工作表名', $rows, ['bold'=>[0], 'widths'=>[24,10], 'money'=>[4,5]]);
 *   $rows：二维数组，每个值是 string / int / float / null；int、float 写成数字单元格（Excel 里能直接求和）
 *   bold：要加粗的行号（从 0 开始）；widths：各列宽度（字符数）；money：这些列（从 0 开始）的数字显示两位小数
 * 字符串一律写成内联文本，不会被 Excel 当成公式（以 = + - @ 开头也安全）
 * 2026-11-14
 */
class cls_xlsx
{
    public function __construct($params = '')
    {
    }

    /**
     * 生成 xlsx 并直接输出给浏览器下载，输出后 exit
     */
    public function download(string $filename, string $sheet, array $rows, array $opt = []): never
    {
        $file = $this->build($sheet, $rows, $opt);
        $ascii = preg_replace('/[^\w.\-]/', '_', $filename);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($filename));
        header('Content-Length: '.filesize($file));
        header('Cache-Control: private, no-store');
        readfile($file);
        @unlink($file);
        exit;
    }

    /**
     * 生成 xlsx 到临时文件，返回文件路径（调用方负责删除）
     */
    public function build(string $sheet, array $rows, array $opt = []): string
    {
        $bold = array_flip($opt['bold'] ?? []);
        $money = array_flip($opt['money'] ?? []);
        $x = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $cols = '';
        foreach (($opt['widths'] ?? []) as $i => $w) {
            $n = $i + 1;
            $cols .= '<col min="'.$n.'" max="'.$n.'" width="'.(float)$w.'" customWidth="1"/>';
        }
        $data = '';
        foreach (array_values($rows) as $r => $row) {
            $data .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $c => $v) {
                if ($v === null || $v === '') continue;
                $ref = self::col($c).($r + 1);
                //样式：0 普通 1 加粗 2 两位小数 3 加粗+两位小数（见 styles.xml）
                $s = (isset($bold[$r]) ? 1 : 0) + (isset($money[$c]) && (is_int($v) || is_float($v)) ? 2 : 0);
                $st = $s ? ' s="'.$s.'"' : '';
                if (is_int($v) || is_float($v)) {
                    $data .= '<c r="'.$ref.'"'.$st.'><v>'.$v.'</v></c>';
                } else {
                    $data .= '<c r="'.$ref.'" t="inlineStr"'.$st.'><is><t xml:space="preserve">'.$x($v).'</t></is></c>';
                }
            }
            $data .= '</row>';
        }
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($cols ? '<cols>'.$cols.'</cols>' : '').'<sheetData>'.$data.'</sheetData></worksheet>';
        //工作表名：Excel 限 31 字符，不能含 []:*?/\
        $name = mb_substr(preg_replace('#[\[\]:*?/\\\\]#u', ' ', $sheet) ?: 'Sheet1', 0, 31);

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
            exit('无法生成 Excel 文件');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$x($name).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="2" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'
            .'</cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();
        return $file;
    }

    /** 列号(从 0 开始) → A、B … Z、AA … */
    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }
        return $s;
    }
}
