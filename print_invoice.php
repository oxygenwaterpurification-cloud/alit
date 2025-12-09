<?php
// print_invoice.php
session_start();
require "config.php";

// بررسی دسترسی
if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ["technician", "admin"])) {
    header("Location: login.php");
    exit;
}

// دریافت invoice_id از URL
$invoice_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($invoice_id <= 0) {
    $_SESSION["error"] = "شماره فاکتور نامعتبر است.";
    header("Location: sales_invoice.php");
    exit;
}

// تابع تبدیل تاریخ میلادی به شمسی
function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = array(0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334);
    $jy = ($gy <= 1600) ? 0 : 979;
    $gy -= ($gy <= 1600) ? 621 : 1600;
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + ((int)(($gy2 + 3) / 4)) - ((int)(($gy2 + 99) / 100)) + ((int)(($gy2 + 399) / 400)) - 80 + $gd + $g_d_m[$gm - 1];
    $jy += 33 * ((int)($days / 12053));
    $days %= 12053;
    $jy += 4 * ((int)($days / 1461));
    $days %= 1461;
    $jy += (int)(($days - 1) / 365);
    if ($days > 365) $days = ($days - 1) % 365;
    $jm = ($days < 186) ? 1 + (int)($days / 31) : 7 + (int)(($days - 186) / 30);
    $jd = 1 + (($days < 186) ? ($days % 31) : (($days - 186) % 30));
    return array($jy, $jm, $jd);
}

function get_jalali_date_formatted($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

// تابع تبدیل عدد به حروف فارسی
function number_to_persian_words($number) {
    $ones = array('', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه');
    $tens = array('', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود');
    $hundreds = array('', 'یکصد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد');
    $teens = array('ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده');

    if ($number == 0) return 'صفر';
    
    $result = '';
    
    if ($number >= 1000000000) {
        $billions = floor($number / 1000000000);
        $result .= number_to_persian_words($billions) . ' میلیارد';
        $number %= 1000000000;
        if ($number > 0) $result .= ' و ';
    }
    
    if ($number >= 1000000) {
        $millions = floor($number / 1000000);
        $result .= number_to_persian_words($millions) . ' میلیون';
        $number %= 1000000;
        if ($number > 0) $result .= ' و ';
    }
    
    if ($number >= 1000) {
        $thousands = floor($number / 1000);
        $result .= number_to_persian_words($thousands) . ' هزار';
        $number %= 1000;
        if ($number > 0) $result .= ' و ';
    }
    
    if ($number >= 100) {
        $result .= $hundreds[floor($number / 100)];
        $number %= 100;
        if ($number > 0) $result .= ' و ';
    }
    
    if ($number >= 20) {
        $result .= $tens[floor($number / 10)];
        $number %= 10;
        if ($number > 0) $result .= ' و ';
    } elseif ($number >= 10) {
        $result .= $teens[$number - 10];
        $number = 0;
    }
    
    if ($number > 0) {
        $result .= $ones[$number];
    }
    
    return $result;
}

// بارگذاری اطلاعات فاکتور
try {
    $stmt = $pdo->prepare("
        SELECT si.*, u.username as technician_name 
        FROM sales_invoices si
        LEFT JOIN users u ON si.technician_id = u.id
        WHERE si.id = ?
    ");
    $stmt->execute([$invoice_id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$invoice) {
        $_SESSION["error"] = "فاکتور مورد نظر یافت نشد.";
        header("Location: sales_invoice.php");
        exit;
    }
    
    // بارگذاری آیتم‌های فاکتور
    $stmtItems = $pdo->prepare("SELECT * FROM sales_invoice_items WHERE invoice_id = ? ORDER BY id");
    $stmtItems->execute([$invoice_id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    
    // دریافت اطلاعات گارانتی برای هر آیتم
    $has_warranty = false;
    foreach ($items as &$item) {
        if (!empty($item['name'])) {
            // جستجو برای دریافت warranty_months از جدول products بر اساس نام محصول
            $stmtProduct = $pdo->prepare("SELECT warranty_months FROM products WHERE name = ? LIMIT 1");
            $stmtProduct->execute([$item['name']]);
            $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);
            $item['warranty_months'] = $product['warranty_months'] ?? null;
            
            // بررسی اینکه آیا هر کدام از محصولات گارانتی دارند
            if (!empty($item['warranty_months'])) {
                $has_warranty = true;
            }
        }
    }
    unset($item);
    
    // بارگذاری پرداخت‌های فاکتور
    $stmtPayments = $pdo->prepare("
        SELECT * FROM invoice_payments 
        WHERE invoice_id = ? 
        ORDER BY payment_date, created_at
    ");
    $stmtPayments->execute([$invoice_id]);
    $payments = $stmtPayments->fetchAll(PDO::FETCH_ASSOC);
    
    // محاسبه جمع کل آیتم‌ها
    $total = 0;
    foreach ($items as $item) {
        $quantity = isset($item['quantity']) ? (int)$item['quantity'] : 1;
        $total += $item['price'] * $quantity;
    }
    
    // دریافت مبالغ از فاکتور
    $total_amount = (float)$invoice['total_amount'];
    $discount_amount = (float)$invoice['discount_amount'];
    $paid_amount = (float)$invoice['paid_amount'];
    $remaining_amount = (float)$invoice['remaining_amount'];
    $payable_amount = $total_amount - $discount_amount;
    
    $invoice_date_jalali = get_jalali_date_formatted(date('Y-m-d', strtotime($invoice['created_at'])));
    
} catch (Exception $e) {
    $_SESSION["error"] = "خطا در بارگذاری فاکتور: " . $e->getMessage();
    header("Location: sales_invoice.php");
    exit;
}

$dashboard_link = $_SESSION["role"] === "admin" ? "admin_dashboard.php" : "technician_dashboard.php";

// مسیر لوگو
$logo_path = "assets/logo.png";
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>چاپ فاکتور شماره <?= htmlspecialchars($invoice['document_number']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;900&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<style>
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: #f5f5f5;
    padding: 20px;
    color: #333;
  }

  .no-print {
    text-align: center;
    margin-bottom: 20px;
  }

  .no-print button,
  .no-print a {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 12px 30px;
    border: none;
    border-radius: 8px;
    font-family: 'Vazirmatn', sans-serif;
    font-weight: 700;
    font-size: 14px;
    cursor: pointer;
    margin: 5px;
    text-decoration: none;
    display: inline-block;
    transition: all 0.3s ease;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
  }

  .no-print button:hover,
  .no-print a:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
  }

  .no-print .btn-pdf {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
  }

  .no-print .btn-new {
    background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
  }

  .no-print .btn-back {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
  }

  .invoice-container {
    width: 148mm;
    max-width: 148mm;
    margin: 0 auto;
    background: white;
    padding: 4mm;
    box-shadow: 0 0 30px rgba(0,0,0,0.1);
    position: relative;
    overflow: hidden;
  }

  /* Header */
  .invoice-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 2px solid #667eea;
    padding-bottom: 6px;
    margin-bottom: 8px;
  }

  .header-right {
    flex: 1;
    text-align: right;
  }

  .header-left {
    width: 110px;
    text-align: left;
  }

  .invoice-title {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 5px;
    text-align: center;
    font-size: 15px;
    font-weight: 900;
    margin-bottom: 6px;
    border-radius: 6px;
  }

  /* نام فروشگاه + لوگو */
  .shop-info {
    display: flex;
    align-items: center;
    gap: 10px;
  }

  .logo-container {
    flex-shrink: 0;
  }

  .logo-container img {
    width: 80px;
    height: 80px;
    object-fit: contain;
    border: 2px solid #667eea;
    border-radius: 6px;
    padding: 3px;
    background: white;
  }

  .shop-name {
    font-size: 16px;
    font-weight: 900;
    color: #667eea;
    text-align: right;
    white-space: nowrap;
  }

  /* کادر شماره و تاریخ */
  .invoice-meta-box {
    background: linear-gradient(135deg, #e0e7ff 0%, #f3e8ff 100%);
    border: 2px solid #667eea;
    border-radius: 6px;
    padding: 7px 8px;
  }

  .meta-row {
    display: flex;
    align-items: center;
    margin-bottom: 5px;
    font-size: 10px;
    white-space: nowrap;
  }

  .meta-row:last-child {
    margin-bottom: 0;
  }

  .meta-icon {
    font-size: 12px;
    margin-left: 4px;
  }

  .meta-label {
    font-weight: 700;
    color: #667eea;
    margin-left: 4px;
  }

  .meta-value {
    font-weight: 900;
    color: #333;
  }

  /* مشخصات مشتری */
  .customer-info {
    background: linear-gradient(135deg, #e0e7ff 0%, #f3e8ff 100%);
    border: 2px solid #667eea;
    border-radius: 6px;
    padding: 7px 8px;
    margin-bottom: 8px;
  }

  .customer-title {
    font-weight: 900;
    color: #667eea;
    font-size: 11px;
    margin-bottom: 5px;
    border-bottom: 2px solid #667eea;
    padding-bottom: 3px;
  }

  .customer-details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 5px;
    font-size: 10px;
  }

  .customer-row {
    display: flex;
    align-items: center;
  }

  .customer-row .label {
    font-weight: 700;
    color: #555;
    min-width: 65px;
  }

  .customer-row .value {
    color: #333;
    font-weight: 600;
  }

  .customer-row.full-width {
    grid-column: 1 / -1;
  }

  /* جدول محصولات */
  .items-table-wrapper {
    min-height: 180px;
    max-height: 180px;
    display: flex;
    flex-direction: column;
    margin-bottom: 8px;
  }

  .items-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 11px;
  }

  .items-table thead {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
  }

  .items-table th {
    padding: 7px 3px;
    text-align: center;
    font-weight: 900;
    border: 1px solid #667eea;
    font-size: 12px;
  }

  .items-table td {
    padding: 7px 3px;
    text-align: center;
    border: 1px solid #ddd;
    font-weight: 600;
    font-size: 11px;
  }

  .items-table td:nth-child(3),
  .items-table td:nth-child(4),
  .items-table td:nth-child(5) {
    font-size: 12px;
    font-weight: 700;
  }

  .items-table tbody tr:nth-child(even) {
    background: #f8f9fa;
  }

  .table-spacer {
    flex-grow: 1;
  }

  /* بخش مالی */
  .financial-section {
    background: linear-gradient(135deg, #fff7ed 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 6px;
    padding: 8px;
    margin-bottom: 8px;
  }

  .financial-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 5px 0;
    border-bottom: 1px dashed #f59e0b;
    font-size: 11px;
  }

  .financial-row:last-child {
    border-bottom: none;
    margin-top: 5px;
    padding-top: 8px;
    border-top: 2px solid #f59e0b;
  }

  .financial-label {
    font-weight: 700;
    color: #92400e;
  }

  .financial-value {
    font-weight: 900;
    color: #92400e;
  }

  .financial-row.total {
    font-size: 13px;
  }

  .financial-row.total .financial-value {
    font-size: 15px;
    color: #d97706;
  }

  /* بخش پرداخت‌ها */
  .payments-section {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 2px solid #0ea5e9;
    border-radius: 6px;
    padding: 8px;
    margin-bottom: 8px;
  }

  .payments-title {
    font-weight: 900;
    color: #0c4a6e;
    font-size: 11px;
    margin-bottom: 6px;
    border-bottom: 2px solid #0ea5e9;
    padding-bottom: 3px;
  }

  .payment-item-print {
    background: white;
    border: 1px solid #bae6fd;
    border-radius: 4px;
    padding: 6px;
    margin-bottom: 5px;
    font-size: 10px;
  }

  .payment-item-print:last-child {
    margin-bottom: 0;
  }

  .payment-header-print {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 4px;
  }

  .payment-type-print {
    font-weight: 900;
    color: #0c4a6e;
  }

  .payment-amount-print {
    font-weight: 900;
    color: #0284c7;
    font-size: 11px;
  }

  .payment-details-print {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    font-size: 9px;
    color: #475569;
  }

  .payment-detail-row {
    display: flex;
    gap: 4px;
    min-width: 48%;
  }

  .payment-detail-label {
    font-weight: 700;
  }

  .payment-detail-value {
    font-weight: 600;
  }

  .payment-status-badge {
    display: inline-block;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 9px;
    font-weight: 700;
  }

  .status-received {
    background: #d1fae5;
    color: #065f46;
  }

  .status-pending {
    background: #fef3c7;
    color: #92400e;
  }

  /* تبدیل به حروف */
  .total-words {
    font-size: 10px;
    color: #555;
    text-align: center;
    margin-top: 5px;
    padding-top: 5px;
    border-top: 2px dashed #d63031;
    font-weight: 700;
  }

  /* پیام اعتماد */
  .trust-message {
    font-size: 12px;
    font-weight: 900;
    color: #667eea;
    text-align: center;
    padding: 6px;
    background: linear-gradient(135deg, #e0e7ff 0%, #f3e8ff 100%);
    border-radius: 6px;
    border: 2px solid #667eea;
    margin-bottom: 6px;
  }

  /* فوتر */
  .invoice-footer {
    padding-top: 6px;
    border-top: 2px dashed #999;
    text-align: center;
    font-size: 10px;
    color: #666;
  }

  .footer-thanks {
    margin-bottom: 5px;
    font-weight: 600;
  }

  .footer-info {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 15px;
    font-weight: 700;
    color: #667eea;
    font-size: 10px;
    flex-wrap: wrap;
  }

  .footer-contact,
  .footer-address {
    display: flex;
    align-items: center;
    gap: 4px;
  }

  /* حالت چاپ - سیاه سفید */
  @media print {
    body {
      background: white;
      padding: 0;
      margin: 0;
    }

    .no-print {
      display: none !important;
    }

    .invoice-container {
      width: 148mm;
      margin: 0;
      padding: 4mm;
      box-shadow: none;
      page-break-after: always;
    }

    /* حذف تمام پس‌زمینه‌های رنگی */
    .invoice-title,
    .invoice-meta-box,
    .customer-info,
    .items-table thead,
    .financial-section,
    .payments-section,
    .trust-message {
      background: white !important;
      color: black !important;
      border-color: black !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    .invoice-title {
      background: white !important;
      color: black !important;
      border: 2px solid black !important;
    }

    .items-table thead {
      background: white !important;
    }

    .items-table th {
      color: black !important;
      border: 1px solid black !important;
    }

    .shop-name,
    .customer-title,
    .meta-label,
    .footer-contact,
    .footer-address,
    .trust-message,
    .payments-title,
    .payment-type-print,
    .financial-label {
      color: black !important;
    }

    /* حذف سایه‌ها */
    * {
      box-shadow: none !important;
      text-shadow: none !important;
    }

    @page {
      size: A5;
      margin: 0;
    }
  }

  /* Modal */
  .modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.6);
  }

  .modal-content {
    background: white;
    margin: 10% auto;
    padding: 30px;
    border-radius: 15px;
    width: 90%;
    max-width: 400px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.3);
  }

  .modal-header {
    text-align: center;
    margin-bottom: 25px;
  }

  .modal-title {
    font-size: 20px;
    font-weight: 900;
    color: #667eea;
    margin-bottom: 10px;
  }

  .modal-body {
    text-align: center;
  }

  .modal-body label {
    display: block;
    font-weight: 700;
    color: #555;
    margin-bottom: 10px;
    font-size: 14px;
  }

  .modal-body input {
    width: 100%;
    padding: 12px;
    border: 2px solid #ddd;
    border-radius: 8px;
    font-size: 16px;
    text-align: center;
    font-family: 'Vazirmatn', sans-serif;
    font-weight: 700;
  }

  .modal-buttons {
    display: flex;
    gap: 10px;
    margin-top: 20px;
  }

  .modal-btn {
    flex: 1;
    padding: 12px;
    border: none;
    border-radius: 8px;
    font-family: 'Vazirmatn', sans-serif;
    font-weight: 700;
    font-size: 14px;
    cursor: pointer;
  }

  .modal-btn-confirm {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
  }

  .modal-btn-cancel {
    background: #e0e0e0;
    color: #555;
  }
</style>
</head>
<body>

<div class="no-print">
  <button onclick="showPrintModal()">🖨️ چاپ</button>
  <button onclick="downloadPDF()" class="btn-pdf">📄 PDF</button>
  <a href="sales_invoice.php" class="btn-new">➕ جدید</a>
  <a href="<?= htmlspecialchars($dashboard_link) ?>" class="btn-back">🏠 برگشت</a>
</div>

<div id="printModal" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-title">🖨️ تنظیمات چاپ</div>
    </div>
    <div class="modal-body">
      <label>تعداد نسخه:</label>
      <input type="number" id="printCopies" min="1" max="10" value="1" />
    </div>
    <div class="modal-buttons">
      <button class="modal-btn modal-btn-confirm" onclick="confirmPrint()">✅ چاپ</button>
      <button class="modal-btn modal-btn-cancel" onclick="closeModal()">❌ انصراف</button>
    </div>
  </div>
</div>

<div class="invoice-container" id="invoiceContent">
  <div class="invoice-header">
    <div class="header-right">
      <div class="invoice-title">🧾 فاکتور فروش</div>
      <div class="shop-info">
        <div class="logo-container">
          <?php if (file_exists($logo_path)): ?>
            <img src="<?= htmlspecialchars($logo_path) ?>" alt="لوگو" />
          <?php else: ?>
            <div style="width: 80px; height: 80px; border: 2px dashed #999; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #999;">لوگو</div>
          <?php endif; ?>
        </div>
        <div class="shop-name">
          تاسیسات و تصفیه آب اکسیژن
        </div>
      </div>
    </div>
    <div class="header-left">
      <div class="invoice-meta-box">
        <div class="meta-row">
          <span class="meta-icon">📋</span>
          <span class="meta-label">شماره سند:</span>
          <span class="meta-value"><?= htmlspecialchars($invoice['document_number']) ?></span>
        </div>
        <div class="meta-row">
          <span class="meta-icon">📅</span>
          <span class="meta-label">تاریخ:</span>
          <span class="meta-value"><?= htmlspecialchars($invoice_date_jalali) ?></span>
        </div>
      </div>
    </div>
  </div>

  <div class="customer-info">
    <div class="customer-title">👤 مشخصات مشتری</div>
    <div class="customer-details">
      <div class="customer-row">
        <span class="label">نام مشتری:</span>
        <span class="value"><?= htmlspecialchars($invoice['customer_name']) ?></span>
      </div>
      <?php if ($invoice['subscription_code']): ?>
      <div class="customer-row">
        <span class="label">کد اشتراک:</span>
        <span class="value"><?= htmlspecialchars($invoice['subscription_code']) ?></span>
      </div>
      <?php endif; ?>
      <?php if ($invoice['mobile']): ?>
      <div class="customer-row">
        <span class="label">شماره تماس:</span>
        <span class="value"><?= htmlspecialchars($invoice['mobile']) ?></span>
      </div>
      <?php endif; ?>
      <?php if ($invoice['address']): ?>
      <div class="customer-row full-width">
        <span class="label">📍 آدرس:</span>
        <span class="value"><?= htmlspecialchars($invoice['address']) ?></span>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="items-table-wrapper">
    <table class="items-table">
      <thead>
        <tr>
          <th style="width: 8%;">ردیف</th>
          <th style="width: 40%;">شرح کالا/خدمات</th>
          <th style="width: 10%;">تعداد</th>
          <th style="width: 12%;">قیمت واحد</th>
          <th style="width: 12%;">قیمت کل</th>
          <?php if ($has_warranty): ?>
          <th style="width: 18%;">گارانتی</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php 
        foreach ($items as $index => $item): 
          $quantity = isset($item['quantity']) ? (int)$item['quantity'] : 1;
          $unit_price = $item['price'];
          $total_price = $unit_price * $quantity;
          
          // محاسبه تاریخ‌های گارانتی
          $warranty_start = $invoice_date_jalali;
          $warranty_end = 'بدون گارانتی';
          
          if (!empty($item['warranty_months'])) {
            $invoice_datetime = new DateTime($invoice['created_at']);
            $invoice_datetime->add(new DateInterval('P' . intval($item['warranty_months']) . 'M'));
            $warranty_end_date = $invoice_datetime->format('Y-m-d');
            list($jy, $jm, $jd) = gregorian_to_jalali(
              explode('-', $warranty_end_date)[0],
              explode('-', $warranty_end_date)[1],
              explode('-', $warranty_end_date)[2]
            );
            $warranty_end = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
          }
        ?>
        <tr>
          <td><?= $index + 1 ?></td>
          <td style="text-align: right;"><?= htmlspecialchars($item['name']) ?></td>
          <td><?= $quantity ?></td>
          <td><?= number_format($unit_price) ?></td>
          <td><?= number_format($total_price) ?></td>
          <?php if ($has_warranty): ?>
          <td style="font-size: 10px; color: <?= $warranty_end === 'بدون گارانتی' ? '#999' : '#059669' ?>;">
            <?php if ($warranty_end !== 'بدون گارانتی'): ?>
              <span style="display: block; margin-bottom: 2px;">شروع: <?= $warranty_start ?></span>
              <span style="display: block; font-weight: 700; color: #059669;">پایان: <?= $warranty_end ?></span>
            <?php else: ?>
              <?= $warranty_end ?>
            <?php endif; ?>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="table-spacer"></div>
  </div>

  <!-- بخش مالی -->
  <div class="financial-section">
    <div class="financial-row">
      <span class="financial-label">جمع کل کالاها:</span>
      <span class="financial-value"><?= number_format($total_amount) ?> تومان</span>
    </div>
    
   <div class="financial-row">
    <span class="financial-label">🎁 تخفیف:</span>
    <span class="financial-value" style="color: #059669;"><?= number_format($discount_amount) ?> تومان</span>
   </div>
    
    <div class="financial-row">
      <span class="financial-label">قابل پرداخت:</span>
      <span class="financial-value"><?= number_format($payable_amount) ?> تومان</span>
    </div>
    
    <div class="financial-row">
      <span class="financial-label">💰 دریافتی:</span>
      <span class="financial-value" style="color: #059669;"><?= number_format($paid_amount) ?> تومان</span>
    </div>
    
    <div class="financial-row">
      <span class="financial-label">باقیمانده:</span>
      <span class="financial-value" style="color: <?= $remaining_amount > 0 ? '#dc2626' : '#059669' ?>;">
        <?= number_format($remaining_amount) ?> تومان
      </span>
    </div>
    
    <!-- مخفی شدن در چاپ -->
    <div class="financial-row total no-print">
      <span class="financial-label">💰 وضعیت:</span>
      <span class="financial-value">
        <?php
        if ($invoice['is_fully_paid']) {
          echo '✅ تسویه شده';
        } elseif ($invoice['settlement_status'] === 'partial') {
          echo '🔸 پرداخت جزئی';
        } else {
          echo '❌ تسویه نشده';
        }
        ?>
      </span>
    </div>
    
    <div class="total-words">
      <strong>قابل پرداخت به حروف:</strong> <?= number_to_persian_words($payable_amount) ?> تومان
    </div>
  </div>

  <!-- بخش پرداخت‌ها -->
  <?php if (count($payments) > 0): ?>
  <div class="payments-section">
    <div class="payments-title">💳 اطلاعات پرداخت</div>
    
    <?php foreach ($payments as $payment): ?>
      <div class="payment-item-print">
        <div class="payment-header-print">
          <span class="payment-type-print">
            <?php
            $typeIcons = [
              'cash' => '💵 وجه نقد',
              'card' => '💳 کارت بانکی',
              'check' => '🧾 چک',
              'installment' => '📅 اقساط'
            ];
            echo $typeIcons[$payment['payment_type']] ?? $payment['payment_type'];
            ?>
          </span>
          <span class="payment-amount-print"><?= number_format($payment['amount']) ?> تومان</span>
        </div>
        
        <div class="payment-details-print">
          <div class="payment-detail-row">
            <span class="payment-detail-label">تاریخ:</span>
            <span class="payment-detail-value"><?= htmlspecialchars($payment['payment_date_jalali']) ?></span>
          </div>
          
          <div class="payment-detail-row">
            <span class="payment-detail-label">وضعیت:</span>
            <span class="payment-status-badge <?= $payment['is_received'] ? 'status-received' : 'status-pending' ?>">
              <?= $payment['is_received'] ? '✓ دریافت شده' : '⏳ در انتظار' ?>
            </span>
          </div>
          
          <?php if ($payment['payment_type'] === 'check'): ?>
            <?php if (!empty($payment['check_number'])): ?>
            <div class="payment-detail-row">
              <span class="payment-detail-label">شماره چک:</span>
              <span class="payment-detail-value"><?= htmlspecialchars($payment['check_number']) ?></span>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($payment['check_bank_name'])): ?>
            <div class="payment-detail-row">
              <span class="payment-detail-label">بانک:</span>
              <span class="payment-detail-value"><?= htmlspecialchars($payment['check_bank_name']) ?></span>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($payment['check_branch'])): ?>
            <div class="payment-detail-row">
              <span class="payment-detail-label">شعبه:</span>
              <span class="payment-detail-value"><?= htmlspecialchars($payment['check_branch']) ?></span>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($payment['check_account_number'])): ?>
            <div class="payment-detail-row">
              <span class="payment-detail-label">شماره حساب:</span>
              <span class="payment-detail-value"><?= htmlspecialchars($payment['check_account_number']) ?></span>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($payment['check_amount_rial'])): ?>
            <div class="payment-detail-row">
              <span class="payment-detail-label">مبلغ (ریال):</span>
              <span class="payment-detail-value"><?= number_format($payment['check_amount_rial']) ?></span>
            </div>
            <?php endif; ?>
          <?php endif; ?>
          
          <?php if (!empty($payment['notes'])): ?>
          <div class="payment-detail-row" style="min-width: 100%;">
            <span class="payment-detail-label">یادداشت:</span>
            <span class="payment-detail-value"><?= htmlspecialchars($payment['notes']) ?></span>
          </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="trust-message">
    ⭐ اعتماد شما سرمایه ما ⭐
  </div>

  <div class="invoice-footer">
    <div class="footer-thanks">با تشکر از خرید شما 🙏</div>
    <div class="footer-info">
      <div class="footer-contact">📞 09135419309</div>
      <div class="footer-address">📍 کرمان، قرنی، بین کوچه 4و6</div>
    </div>
  </div>
</div>

<script>
function showPrintModal() {
  document.getElementById('printModal').style.display = 'block';
  document.getElementById('printCopies').focus();
}

function closeModal() {
  document.getElementById('printModal').style.display = 'none';
}

function confirmPrint() {
  const copies = parseInt(document.getElementById('printCopies').value) || 1;
  closeModal();
  for (let i = 0; i < copies; i++) {
    setTimeout(() => window.print(), i * 500);
  }
}

function downloadPDF() {
  const element = document.getElementById('invoiceContent');
  const opt = {
    margin: 0,
    filename: 'فاکتور_<?= $invoice['document_number'] ?>.pdf',
    image: { type: 'jpeg', quality: 0.98 },
    html2canvas: { scale: 2 },
    jsPDF: { unit: 'mm', format: 'a5', orientation: 'portrait' }
  };
  html2pdf().set(opt).from(element).save();
}

document.addEventListener('keydown', e => e.key === 'Escape' && closeModal());
document.getElementById('printCopies').addEventListener('keypress', e => e.key === 'Enter' && confirmPrint());
window.onclick = e => e.target === document.getElementById('printModal') && closeModal();
</script>

</body>
</html>