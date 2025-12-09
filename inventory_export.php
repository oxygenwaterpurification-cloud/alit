<?php
// inventory_export.php - خروجی انبار به Excel یا PDF
session_start();
require "config.php";

$format = $_GET['format'] ?? 'excel';
$category_id = (int)($_GET['category_id'] ?? 0);
$search = trim($_GET['search'] ?? '');

// دریافت داده‌ها
$whereClause = "WHERE 1=1";
$params = [];

if ($search !== '') {
    $whereClause .= " AND p.name LIKE ?";
    $params[] = "%$search%";
}

if ($category_id > 0) {
    $whereClause .= " AND p.category_id = ?";
    $params[] = $category_id;
}

$stmt = $pdo->prepare("
    SELECT p.id AS product_id, p.name, p.category_id, p.alarm_months, p.warranty_months, 
           c.name AS category_name, pp.id AS price_id, pp.price, pp.partner_price
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN product_prices pp ON p.id = pp.product_id
    $whereClause
    ORDER BY c.name, p.name, pp.price DESC
");

$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// سازماندهی داده‌ها
$products = [];
foreach ($rows as $row) {
    $pid = $row['product_id'];
    if (!isset($products[$pid])) {
        // دریافت کامپوننت‌ها
        $stmtComp = $pdo->prepare("
            SELECT pc.quantity, p.name, p.alarm_months 
            FROM product_components pc 
            JOIN products p ON pc.component_product_id = p.id 
            WHERE pc.parent_product_id = ?
        ");
        $stmtComp->execute([$pid]);
        $components = $stmtComp->fetchAll(PDO::FETCH_ASSOC);
        
        $products[$pid] = [
            'id' => $pid,
            'name' => $row['name'],
            'category_name' => $row['category_name'] ?? 'بدون دسته‌بندی',
            'alarm_months' => $row['alarm_months'],
            'warranty_months' => $row['warranty_months'],
            'prices' => [],
            'components' => $components
        ];
    }
    if ($row['price_id']) {
        $products[$pid]['prices'][] = [
            'price' => $row['price'],
            'partner_price' => $row['partner_price']
        ];
    }
}

if ($format === 'excel') {
    exportToExcel($products);
} else {
    exportToPDF($products);
}

// ========== تابع خروجی Excel ==========
function exportToExcel($products) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet; charset=UTF-8');
    header('Content-Disposition: attachment; filename="inventory_' . date('Y-m-d_H-i-s') . '.xlsx"');
    header('Cache-Control: max-age=0');
    
    $zip = new ZipArchive();
    $tempFile = tempnam(sys_get_temp_dir(), 'excel');
    $zip->open($tempFile, ZipArchive::OVERWRITE);
    
    // فایل‌های ساختاری Excel
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>');
    
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');
    
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>');
    
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets>
<sheet name="موجودی انبار" sheetId="1" r:id="rId1"/>
</sheets>
</workbook>');
    
    // استایل‌ها
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="2">
<font><sz val="11"/><name val="Calibri"/></font>
<font><b/><sz val="12"/><name val="Calibri"/></font>
</fonts>
<fills count="3">
<fill><patternFill patternType="none"/></fill>
<fill><patternFill patternType="gray125"/></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF4472C4"/></patternFill></fill>
</fills>
<borders count="1">
<border><left/><right/><top/><bottom/><diagonal/></border>
</borders>
<cellXfs count="2">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
<xf numFmtId="0" fontId="1" fillId="2" borderId="0" applyFont="1" applyFill="1"/>
</cellXfs>
</styleSheet>');
    
    // ساخت WorkSheet
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    
    // تنظیم عرض ستون‌ها
    $xml .= '<cols>';
    $xml .= '<col min="1" max="1" width="30" customWidth="1"/>';
    $xml .= '<col min="2" max="2" width="20" customWidth="1"/>';
    $xml .= '<col min="3" max="3" width="15" customWidth="1"/>';
    $xml .= '<col min="4" max="4" width="15" customWidth="1"/>';
    $xml .= '<col min="5" max="5" width="12" customWidth="1"/>';
    $xml .= '<col min="6" max="6" width="12" customWidth="1"/>';
    $xml .= '<col min="7" max="7" width="30" customWidth="1"/>';
    $xml .= '</cols>';
    
    $xml .= '<sheetData>';
    
    // ردیف عنوان
    $xml .= '<row r="1">';
    $headers = ['نام محصول', 'دسته‌بندی', 'قیمت عادی', 'قیمت همکار', 'آلارم (ماه)', 'گارانتی (ماه)', 'کامپوننت‌ها'];
    foreach ($headers as $colIndex => $header) {
        $cellRef = chr(65 + $colIndex) . '1';
        $xml .= '<c r="' . $cellRef . '" s="1" t="inlineStr">';
        $xml .= '<is><t>' . htmlspecialchars($header, ENT_XML1) . '</t></is>';
        $xml .= '</c>';
    }
    $xml .= '</row>';
    
    // ردیف‌های داده
    $rowNum = 2;
    foreach ($products as $product) {
        $xml .= '<row r="' . $rowNum . '">';
        
        // نام محصول
        $xml .= '<c r="A' . $rowNum . '" t="inlineStr"><is><t>' . htmlspecialchars($product['name'], ENT_XML1) . '</t></is></c>';
        
        // دسته‌بندی
        $xml .= '<c r="B' . $rowNum . '" t="inlineStr"><is><t>' . htmlspecialchars($product['category_name'], ENT_XML1) . '</t></is></c>';
        
        // قیمت عادی (اولین قیمت)
        $price = isset($product['prices'][0]) ? number_format($product['prices'][0]['price']) : '-';
        $xml .= '<c r="C' . $rowNum . '" t="inlineStr"><is><t>' . $price . '</t></is></c>';
        
        // قیمت همکار
        $partnerPrice = (isset($product['prices'][0]) && $product['prices'][0]['partner_price']) ? number_format($product['prices'][0]['partner_price']) : '-';
        $xml .= '<c r="D' . $rowNum . '" t="inlineStr"><is><t>' . $partnerPrice . '</t></is></c>';
        
        // آلارم
        $alarm = $product['alarm_months'] ? $product['alarm_months'] : '-';
        $xml .= '<c r="E' . $rowNum . '" t="inlineStr"><is><t>' . $alarm . '</t></is></c>';
        
        // گارانتی
        $warranty = $product['warranty_months'] ? $product['warranty_months'] : '-';
        $xml .= '<c r="F' . $rowNum . '" t="inlineStr"><is><t>' . $warranty . '</t></is></c>';
        
        // کامپوننت‌ها
        $componentsText = '';
        if (!empty($product['components'])) {
            $compParts = [];
            foreach ($product['components'] as $comp) {
                $alarmInfo = $comp['alarm_months'] ? " (آلارم: {$comp['alarm_months']}ماه)" : '';
                $compParts[] = "{$comp['quantity']}× {$comp['name']}{$alarmInfo}";
            }
            $componentsText = implode(', ', $compParts);
        } else {
            $componentsText = '-';
        }
        $xml .= '<c r="G' . $rowNum . '" t="inlineStr"><is><t>' . htmlspecialchars($componentsText, ENT_XML1) . '</t></is></c>';
        
        $xml .= '</row>';
        $rowNum++;
    }
    
    $xml .= '</sheetData>';
    $xml .= '</worksheet>';
    
    $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
    $zip->close();
    
    readfile($tempFile);
    unlink($tempFile);
    exit;
}

// ========== تابع خروجی PDF ==========
function exportToPDF($products) {
    header('Content-Type: application/pdf; charset=UTF-8');
    header('Content-Disposition: attachment; filename="inventory_' . date('Y-m-d_H-i-s') . '.pdf"');
    header('Cache-Control: max-age=0');
    
    // استفاده از HTML2PDF ساده
    $html = '<html><head><meta charset="UTF-8">';
    $html .= '<style>';
    $html .= 'body { font-family: DejaVu Sans, sans-serif; direction: rtl; text-align: right; }';
    $html .= 'h1 { text-align: center; color: #22c55e; margin-bottom: 20px; }';
    $html .= 'table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 10px; }';
    $html .= 'th { background-color: #22c55e; color: white; padding: 8px; border: 1px solid #ddd; font-weight: bold; }';
    $html .= 'td { padding: 6px; border: 1px solid #ddd; }';
    $html .= 'tr:nth-child(even) { background-color: #f0fdf4; }';
    $html .= '.header { background: #f0f9ff; padding: 15px; border-radius: 10px; margin-bottom: 20px; }';
    $html .= '.footer { text-align: center; margin-top: 30px; font-size: 9px; color: #666; }';
    $html .= '.component { font-size: 8px; color: #666; }';
    $html .= '</style>';
    $html .= '</head><body>';
    
    // هدر
    $html .= '<div class="header">';
    $html .= '<h1>گزارش موجودی انبار</h1>';
    $html .= '<p style="text-align: center;">تاریخ: ' . date('Y/m/d H:i') . ' | تعداد محصولات: ' . count($products) . '</p>';
    $html .= '</div>';
    
    // جدول
    $html .= '<table>';
    $html .= '<thead><tr>';
    $html .= '<th style="width: 25%;">نام محصول</th>';
    $html .= '<th style="width: 15%;">دسته‌بندی</th>';
    $html .= '<th style="width: 12%;">قیمت عادی</th>';
    $html .= '<th style="width: 12%;">قیمت همکار</th>';
    $html .= '<th style="width: 8%;">آلارم</th>';
    $html .= '<th style="width: 8%;">گارانتی</th>';
    $html .= '<th style="width: 20%;">کامپوننت‌ها</th>';
    $html .= '</tr></thead><tbody>';
    
    foreach ($products as $product) {
        $html .= '<tr>';
        $html .= '<td><strong>' . htmlspecialchars($product['name']) . '</strong></td>';
        $html .= '<td>' . htmlspecialchars($product['category_name']) . '</td>';
        
        $price = isset($product['prices'][0]) ? number_format($product['prices'][0]['price']) : '-';
        $html .= '<td>' . $price . '</td>';
        
        $partnerPrice = (isset($product['prices'][0]) && $product['prices'][0]['partner_price']) ? number_format($product['prices'][0]['partner_price']) : '-';
        $html .= '<td>' . $partnerPrice . '</td>';
        
        $alarm = $product['alarm_months'] ? $product['alarm_months'] . ' ماه' : '-';
        $html .= '<td>' . $alarm . '</td>';
        
        $warranty = $product['warranty_months'] ? $product['warranty_months'] . ' ماه' : '-';
        $html .= '<td>' . $warranty . '</td>';
        
        // کامپوننت‌ها
        $html .= '<td class="component">';
        if (!empty($product['components'])) {
            foreach ($product['components'] as $comp) {
                $alarmInfo = $comp['alarm_months'] ? " (آلارم: {$comp['alarm_months']}ماه)" : '';
                $html .= "{$comp['quantity']}× {$comp['name']}{$alarmInfo}<br>";
            }
        } else {
            $html .= '-';
        }
        $html .= '</td>';
        
        $html .= '</tr>';
    }
    
    $html .= '</tbody></table>';
    
    // فوتر
    $html .= '<div class="footer">';
    $html .= '<p>سیستم مدیریت انبار | تولید شده توسط نرم‌افزار مدیریت</p>';
    $html .= '</div>';
    
    $html .= '</body></html>';
    
    // تبدیل HTML به PDF با wkhtmltopdf (اگر نصب باشد) یا mPDF
    // اینجا از روش ساده استفاده می‌کنیم
    
    // اگر wkhtmltopdf نصب است:
    if (isWkhtmltopdfInstalled()) {
        $tempHtml = tempnam(sys_get_temp_dir(), 'html');
        file_put_contents($tempHtml, $html);
        
        $tempPdf = tempnam(sys_get_temp_dir(), 'pdf');
        
        exec("wkhtmltopdf --encoding UTF-8 --page-size A4 --orientation Landscape $tempHtml $tempPdf 2>&1", $output, $return);
        
        if ($return === 0 && file_exists($tempPdf)) {
            readfile($tempPdf);
            unlink($tempHtml);
            unlink($tempPdf);
            exit;
        }
    }
    
    // اگر wkhtmltopdf نصب نیست، از DomPDF استفاده می‌کنیم (ساده)
    useDomPDF($html);
}

function isWkhtmltopdfInstalled() {
    exec('which wkhtmltopdf', $output, $return);
    return $return === 0;
}

function useDomPDF($html) {
    // اگر DomPDF نصب نباشد، یک PDF ساده با FPDF می‌سازیم
    // یا HTML را به صورت متنی در PDF قرار می‌دهیم
    
    // برای سادگی، فقط HTML را در یک PDF ساده قرار می‌دهیم
    // این قسمت نیاز به کتابخانه FPDF دارد که می‌توان آن را اضافه کرد
    
    // برای الان، فقط HTML را به صورت متن خروجی می‌دهیم
    header('Content-Type: text/html; charset=UTF-8');
    echo $html;
    exit;
}
?>