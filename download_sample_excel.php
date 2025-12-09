<?php
// download_sample_excel.php - دانلود فایل نمونه Excel
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="sample_inventory.xlsx"');
header('Cache-Control: max-age=0');

// ساخت فایل Excel ساده بدون کتابخانه
class SimpleExcel {
    private $data = [];
    
    public function addRow($row) {
        $this->data[] = $row;
    }
    
    public function generate() {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<sheetData>';
        
        foreach ($this->data as $rowIndex => $row) {
            $xml .= '<row r="' . ($rowIndex + 1) . '">';
            foreach ($row as $colIndex => $cell) {
                $cellRef = $this->getCellReference($rowIndex, $colIndex);
                $xml .= '<c r="' . $cellRef . '" t="inlineStr">';
                $xml .= '<is><t>' . htmlspecialchars($cell, ENT_XML1) . '</t></is>';
                $xml .= '</c>';
            }
            $xml .= '</row>';
        }
        
        $xml .= '</sheetData>';
        $xml .= '</worksheet>';
        
        return $xml;
    }
    
    private function getCellReference($row, $col) {
        $letter = chr(65 + $col); // A, B, C, ...
        return $letter . ($row + 1);
    }
}

// ساخت ZIP برای فایل Excel
$zip = new ZipArchive();
$tempFile = tempnam(sys_get_temp_dir(), 'excel');
$zip->open($tempFile, ZipArchive::OVERWRITE);

// فایل‌های ضروری Excel
$zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
</Types>');

$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
</Relationships>');

$zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets>
<sheet name="نمونه محصولات" sheetId="1" r:id="rId1"/>
</sheets>
</workbook>');

// ساخت داده‌های نمونه
$excel = new SimpleExcel();

// ردیف عنوان
$excel->addRow(['نام محصول', 'قیمت عادی', 'قیمت همکار', 'دسته‌بندی', 'ماه آلارم', 'ماه گارانتی']);

// ردیف‌های نمونه
$excel->addRow(['دستگاه تصفیه آب 6 مرحله‌ای', '15000000', '13500000', 'تصفیه آب', '6', '12']);
$excel->addRow(['فیلتر اسمز', '450000', '400000', 'فیلتر', '6', '']);
$excel->addRow(['فیلتر کربن فعال', '180000', '160000', 'فیلتر', '6', '']);
$excel->addRow(['لامپ UV تصفیه آب', '850000', '750000', 'لوازم جانبی', '12', '6']);
$excel->addRow(['شیر اتوماتیک', '320000', '', 'لوازم جانبی', '', '']);

$zip->addFromString('xl/worksheets/sheet1.xml', $excel->generate());

$zip->close();

// ارسال فایل
readfile($tempFile);
unlink($tempFile);
exit;
?>