<?php
// get_customer_discounts.php - دریافت تاریخچه تخفیف‌های مشتری
session_start();
require "config.php";

// بررسی دسترسی
if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ["technician", "admin"])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'دسترسی غیرمجاز']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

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

$subscription_code = trim($_GET['subscription_code'] ?? '');
$mobile = trim($_GET['mobile'] ?? '');
$customer_name = trim($_GET['customer_name'] ?? '');

if (empty($subscription_code) && empty($mobile) && empty($customer_name)) {
    echo json_encode(['success' => false, 'error' => 'اطلاعات مشتری وارد نشده']);
    exit;
}

try {
    // ساخت شرط جستجو
    $conditions = [];
    $params = [];
    
    if (!empty($subscription_code)) {
        $conditions[] = "subscription_code = ?";
        $params[] = $subscription_code;
    }
    if (!empty($mobile)) {
        $conditions[] = "mobile = ?";
        $params[] = $mobile;
    }
    if (!empty($customer_name)) {
        $conditions[] = "customer_name = ?";
        $params[] = $customer_name;
    }
    
    $whereClause = implode(' OR ', $conditions);
    
    // دریافت فاکتورهای با تخفیف
    $stmt = $pdo->prepare("
        SELECT 
            document_number,
            customer_name,
            total_amount,
            discount_amount,
            (total_amount - discount_amount) as payable_amount,
            invoice_date_jalali,
            created_at
        FROM sales_invoices 
        WHERE ($whereClause) AND discount_amount > 0
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute($params);
    $discounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // محاسبه آمار کلی
    $stmtStats = $pdo->prepare("
        SELECT 
            COUNT(*) as total_invoices,
            SUM(discount_amount) as total_discounts,
            AVG(discount_amount) as avg_discount,
            MAX(discount_amount) as max_discount
        FROM sales_invoices 
        WHERE ($whereClause) AND discount_amount > 0
    ");
    $stmtStats->execute($params);
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);
    
    // تبدیل تاریخ‌ها
    foreach ($discounts as &$discount) {
        if (empty($discount['invoice_date_jalali']) && !empty($discount['created_at'])) {
            $date = new DateTime($discount['created_at']);
            list($jy, $jm, $jd) = gregorian_to_jalali($date->format('Y'), $date->format('m'), $date->format('d'));
            $discount['invoice_date_jalali'] = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
        }
    }
    
    echo json_encode([
        'success' => true,
        'discounts' => $discounts,
        'stats' => [
            'total_invoices' => (int)($stats['total_invoices'] ?? 0),
            'total_discounts' => (float)($stats['total_discounts'] ?? 0),
            'avg_discount' => (float)($stats['avg_discount'] ?? 0),
            'max_discount' => (float)($stats['max_discount'] ?? 0)
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}