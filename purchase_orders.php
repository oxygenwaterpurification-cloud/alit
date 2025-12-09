<?php
// purchase_orders.php - نسخه ارتقا یافته با تاریخچه PDF و قیمت‌گذاری
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

$dashboard_link = "admin_dashboard.php";
$user_id = $_SESSION["user_id"];

// 🔧 Migration: ایجاد و بروزرسانی جداول
try {
    // جدول اصلی سفارشات
    $pdo->exec("CREATE TABLE IF NOT EXISTS `purchase_orders` (
      `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
      `order_title` VARCHAR(255) DEFAULT 'سفارش خرید',
      `receiver_name` VARCHAR(255) DEFAULT '',
      `product_id` INT NOT NULL DEFAULT 0,
      `product_name` VARCHAR(255) NOT NULL,
      `category_name` VARCHAR(255) DEFAULT NULL,
      `quantity` INT NOT NULL DEFAULT 1,
      `price` DECIMAL(12,0) DEFAULT 0,
      `unit` VARCHAR(50) DEFAULT 'عدد',
      `is_manual` TINYINT(1) DEFAULT 0,
      `is_purchased` TINYINT(1) DEFAULT 0,
      `added_by` INT NOT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      `last_pdf_export` TIMESTAMP NULL,
      KEY `idx_product` (`product_id`),
      KEY `idx_is_purchased` (`is_purchased`),
      KEY `idx_added_by` (`added_by`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // جدول تاریخچه PDF
    $pdo->exec("CREATE TABLE IF NOT EXISTS `pdf_history` (
      `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
      `pdf_number` VARCHAR(50) NOT NULL UNIQUE,
      `order_title` VARCHAR(255) DEFAULT 'سفارش خرید',
      `receiver_name` VARCHAR(255) DEFAULT '',
      `items_json` LONGTEXT NOT NULL,
      `total_items` INT DEFAULT 0,
      `total_quantity` INT DEFAULT 0,
      `total_price` DECIMAL(15,0) DEFAULT 0,
      `start_row` INT DEFAULT 1,
      `end_row` INT DEFAULT 0,
      `created_by` INT NOT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      KEY `idx_created_at` (`created_at`),
      KEY `idx_created_by` (`created_by`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // بررسی و افزودن ستون‌های جدید
    $columns = $pdo->query("SHOW COLUMNS FROM `purchase_orders`")->fetchAll(PDO::FETCH_COLUMN);
    
    $migrations = [
        'order_title' => "ALTER TABLE `purchase_orders` ADD COLUMN `order_title` VARCHAR(255) DEFAULT 'سفارش خرید' AFTER `id`",
        'receiver_name' => "ALTER TABLE `purchase_orders` ADD COLUMN `receiver_name` VARCHAR(255) DEFAULT '' AFTER `order_title`",
        'price' => "ALTER TABLE `purchase_orders` ADD COLUMN `price` DECIMAL(12,0) DEFAULT 0 AFTER `quantity`",
        'unit' => "ALTER TABLE `purchase_orders` ADD COLUMN `unit` VARCHAR(50) DEFAULT 'عدد' AFTER `price`",
        'is_manual' => "ALTER TABLE `purchase_orders` ADD COLUMN `is_manual` TINYINT(1) DEFAULT 0 AFTER `unit`",
        'last_pdf_export' => "ALTER TABLE `purchase_orders` ADD COLUMN `last_pdf_export` TIMESTAMP NULL AFTER `updated_at`"
    ];
    
    foreach ($migrations as $col => $sql) {
        if (!in_array($col, $columns)) {
            $pdo->exec($sql);
        }
    }
    
} catch (Exception $e) {
    error_log("خطا در Migration: " . $e->getMessage());
    die("خطا در ساختار دیتابیس. لطفاً با مدیر سیستم تماس بگیرید.");
}

// تابع تبدیل به شمسی
function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = array(0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334);
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + ((int)(($gy2 + 3) / 4)) - ((int)(($gy2 + 99) / 100)) + ((int)(($gy2 + 399) / 400)) + $gd + $g_d_m[$gm - 1];
    $jy = -1595 + (33 * ((int)($days / 12053)));
    $days %= 12053;
    $jy += 4 * ((int)($days / 1461));
    $days %= 1461;
    if ($days > 365) {
        $jy += (int)(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + (int)($days / 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + (int)(($days - 186) / 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return array($jy, $jm, $jd);
}

function number_format_fa($number) {
    return number_format($number, 0, '.', ',');
}

// AJAX: ذخیره تنظیمات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    header('Content-Type: application/json');
    
    $order_title = trim($_POST['order_title'] ?? 'سفارش خرید');
    $receiver_name = trim($_POST['receiver_name'] ?? '');
    
    try {
        $stmt = $pdo->prepare("UPDATE purchase_orders SET order_title = ?, receiver_name = ? WHERE 1=1");
        $stmt->execute([$order_title, $receiver_name]);
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: دریافت تنظیمات
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_get_settings'])) {
    header('Content-Type: application/json');
    
    try {
        $stmt = $pdo->query("SELECT order_title, receiver_name FROM purchase_orders LIMIT 1");
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$settings) {
            $settings = ['order_title' => 'سفارش خرید', 'receiver_name' => ''];
        }
        
        echo json_encode(['success' => true, 'settings' => $settings]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: افزودن آیتم دستی
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_manual_item') {
    header('Content-Type: application/json');
    
    $product_name = trim($_POST['product_name'] ?? '');
    $quantity = (int)($_POST['quantity'] ?? 1);
    $price = (int)($_POST['price'] ?? 0);
    $unit = trim($_POST['unit'] ?? 'عدد');
    
    if (empty($product_name)) {
        echo json_encode(['success' => false, 'error' => 'نام محصول الزامی است']);
        exit;
    }
    
    if ($quantity < 1) {
        echo json_encode(['success' => false, 'error' => 'تعداد باید حداقل 1 باشد']);
        exit;
    }
    
    try {
        $stmtSettings = $pdo->query("SELECT order_title, receiver_name FROM purchase_orders LIMIT 1");
        $settings = $stmtSettings->fetch(PDO::FETCH_ASSOC);
        
        $order_title = $settings['order_title'] ?? 'سفارش خرید';
        $receiver_name = $settings['receiver_name'] ?? '';
        
        $stmt = $pdo->prepare("
            INSERT INTO purchase_orders 
            (order_title, receiver_name, product_id, product_name, category_name, quantity, price, unit, is_manual, added_by) 
            VALUES (?, ?, 0, ?, 'دستی', ?, ?, ?, 1, ?)
        ");
        $stmt->execute([$order_title, $receiver_name, $product_name, $quantity, $price, $unit, $user_id]);
        
        $stmt = $pdo->query("SELECT * FROM purchase_orders ORDER BY is_purchased ASC, created_at DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'orders' => $orders, 'message' => 'آیتم دستی با موفقیت افزوده شد']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'خطا در ذخیره: ' . $e->getMessage()]);
    }
    exit;
}

// AJAX: جستجوی محصولات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'search_products') {
    header('Content-Type: application/json');
    
    $search = trim($_POST['search'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0);
    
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
    
    try {
        $stmt = $pdo->prepare("
            SELECT p.id, p.name, p.category_id, p.price AS product_price, p.unit, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            $whereClause
            ORDER BY c.name, p.name
            LIMIT 100
        ");
        $stmt->execute($params);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'products' => $products]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: دریافت لیست سفارشات
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_get_orders'])) {
    header('Content-Type: application/json');
    
    try {
        $stmt = $pdo->query("SELECT * FROM purchase_orders ORDER BY is_purchased ASC, created_at DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'orders' => $orders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: افزودن از لیست محصولات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_order') {
    header('Content-Type: application/json');
    
    $product_id = (int)($_POST['product_id'] ?? 0);
    $product_name = trim($_POST['product_name'] ?? '');
    $quantity = (int)($_POST['quantity'] ?? 1);
    $price = (int)($_POST['price'] ?? 0);
    $unit = trim($_POST['unit'] ?? 'عدد');
    $category_name = trim($_POST['category_name'] ?? '');
    
    if ($product_id < 1 || empty($product_name) || $quantity < 1) {
        echo json_encode(['success' => false, 'error' => 'اطلاعات نامعتبر است']);
        exit;
    }
    
    try {
        $stmtSettings = $pdo->query("SELECT order_title, receiver_name FROM purchase_orders LIMIT 1");
        $settings = $stmtSettings->fetch(PDO::FETCH_ASSOC);
        
        $order_title = $settings['order_title'] ?? 'سفارش خرید';
        $receiver_name = $settings['receiver_name'] ?? '';
        
        $stmtCheck = $pdo->prepare("
            SELECT id, quantity 
            FROM purchase_orders 
            WHERE product_id = ? AND is_manual = 0
        ");
        $stmtCheck->execute([$product_id]);
        $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        
        if ($existing) {
            $newQty = $existing['quantity'] + $quantity;
            $stmt = $pdo->prepare("
                UPDATE purchase_orders 
                SET quantity = ?, is_purchased = 0, order_title = ?, receiver_name = ?, price = ?, unit = ? 
                WHERE id = ?
            ");
            $stmt->execute([$newQty, $order_title, $receiver_name, $price, $unit, $existing['id']]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO purchase_orders 
                (order_title, receiver_name, product_id, product_name, category_name, quantity, price, unit, is_manual, added_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
            ");
            $stmt->execute([$order_title, $receiver_name, $product_id, $product_name, $category_name, $quantity, $price, $unit, $user_id]);
        }
        
        $stmt = $pdo->query("SELECT * FROM purchase_orders ORDER BY is_purchased ASC, created_at DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'orders' => $orders, 'message' => 'محصول با موفقیت افزوده شد']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'خطا در ذخیره: ' . $e->getMessage()]);
    }
    exit;
}

// AJAX: بروزرسانی تعداد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_quantity') {
    header('Content-Type: application/json');
    
    $order_id = (int)($_POST['order_id'] ?? 0);
    $quantity = (int)($_POST['quantity'] ?? 1);
    
    if ($order_id < 1 || $quantity < 1) {
        echo json_encode(['success' => false, 'error' => 'مقادیر نامعتبر']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("UPDATE purchase_orders SET quantity = ? WHERE id = ?");
        $stmt->execute([$quantity, $order_id]);
        
        $stmt = $pdo->query("SELECT * FROM purchase_orders ORDER BY is_purchased ASC, created_at DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'orders' => $orders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: بروزرسانی قیمت
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_price') {
    header('Content-Type: application/json');
    
    $order_id = (int)($_POST['order_id'] ?? 0);
    $price = (int)($_POST['price'] ?? 0);
    
    if ($order_id < 1) {
        echo json_encode(['success' => false, 'error' => 'شناسه نامعتبر']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("UPDATE purchase_orders SET price = ? WHERE id = ?");
        $stmt->execute([$price, $order_id]);
        
        $stmt = $pdo->query("SELECT * FROM purchase_orders ORDER BY is_purchased ASC, created_at DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'orders' => $orders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: حذف
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_order') {
    header('Content-Type: application/json');
    
    $order_id = (int)($_POST['order_id'] ?? 0);
    
    if ($order_id < 1) {
        echo json_encode(['success' => false, 'error' => 'شناسه نامعتبر']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("DELETE FROM purchase_orders WHERE id = ?");
        $stmt->execute([$order_id]);
        
        echo json_encode(['success' => true, 'message' => 'آیتم حذف شد']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: تغییر وضعیت
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_purchased') {
    header('Content-Type: application/json');
    
    $order_id = (int)($_POST['order_id'] ?? 0);
    $is_purchased = (int)($_POST['is_purchased'] ?? 0);
    
    if ($order_id < 1) {
        echo json_encode(['success' => false, 'error' => 'شناسه نامعتبر']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("UPDATE purchase_orders SET is_purchased = ? WHERE id = ?");
        $stmt->execute([$is_purchased, $order_id]);
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: حذف تهیه شده‌ها
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_purchased') {
    header('Content-Type: application/json');
    
    try {
        $stmt = $pdo->prepare("DELETE FROM purchase_orders WHERE is_purchased = 1");
        $stmt->execute();
        
        $stmt = $pdo->query("SELECT * FROM purchase_orders ORDER BY is_purchased ASC, created_at DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'orders' => $orders, 'message' => 'آیتم‌های تهیه شده حذف شدند']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: بارگذاری محصولات
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_load_products'])) {
    header('Content-Type: application/json');
    
    try {
        $stmt = $pdo->query("
            SELECT p.id, p.name, p.category_id, p.price AS product_price, p.unit, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            ORDER BY c.name, p.name
            LIMIT 200
        ");
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'products' => $products]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: دریافت تاریخچه PDF
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_get_pdf_history'])) {
    header('Content-Type: application/json');
    
    try {
        $stmt = $pdo->query("
            SELECT * FROM pdf_history 
            ORDER BY created_at DESC 
            LIMIT 50
        ");
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'history' => $history]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: حذف از تاریخچه
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_pdf_history') {
    header('Content-Type: application/json');
    
    $history_id = (int)($_POST['history_id'] ?? 0);
    
    if ($history_id < 1) {
        echo json_encode(['success' => false, 'error' => 'شناسه نامعتبر']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("DELETE FROM pdf_history WHERE id = ?");
        $stmt->execute([$history_id]);
        
        echo json_encode(['success' => true, 'message' => 'حذف شد']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// خروجی PDF - فقط آیتم‌های تیک‌خورده
if (isset($_GET['export_pdf'])) {
    try {
        // دریافت تنظیمات
        $stmt = $pdo->query("SELECT order_title, receiver_name FROM purchase_orders LIMIT 1");
        $firstOrder = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $order_title = $firstOrder['order_title'] ?? 'سفارش خرید';
        $receiver_name = $firstOrder['receiver_name'] ?? '';
        
        // فقط آیتم‌های تیک‌خورده (is_purchased = 1)
        $stmt = $pdo->query("SELECT * FROM purchase_orders WHERE is_purchased = 1 ORDER BY created_at DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (count($orders) === 0) {
            $_SESSION['error'] = 'هیچ آیتمی برای PDF انتخاب نشده است. لطفاً ابتدا آیتم‌ها را تیک بزنید.';
            header('Location: purchase_orders.php');
            exit;
        }
        
        // محاسبه شماره ردیف شروع (از آخرین PDF)
        $stmtLast = $pdo->query("SELECT end_row FROM pdf_history ORDER BY created_at DESC LIMIT 1");
        $lastPdf = $stmtLast->fetch(PDO::FETCH_ASSOC);
        $startRow = ($lastPdf && $lastPdf['end_row']) ? $lastPdf['end_row'] + 1 : 1;
        $endRow = $startRow + count($orders) - 1;
        
        // محاسبات مالی
        $totalItems = count($orders);
        $totalQuantity = array_sum(array_column($orders, 'quantity'));
        $totalPrice = 0;
        foreach ($orders as $order) {
            $totalPrice += ($order['price'] * $order['quantity']);
        }
        
        // تولید شماره PDF یکتا
        $pdfNumber = 'PDF-' . date('Ymd-His') . '-' . uniqid();
        
        // ذخیره در تاریخچه
        $itemsJson = json_encode($orders, JSON_UNESCAPED_UNICODE);
        $stmt = $pdo->prepare("
            INSERT INTO pdf_history 
            (pdf_number, order_title, receiver_name, items_json, total_items, total_quantity, total_price, start_row, end_row, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $pdfNumber, 
            $order_title, 
            $receiver_name, 
            $itemsJson, 
            $totalItems, 
            $totalQuantity, 
            $totalPrice, 
            $startRow, 
            $endRow, 
            $user_id
        ]);
        
        // حذف آیتم‌های تیک‌خورده از لیست اصلی
        $pdo->exec("DELETE FROM purchase_orders WHERE is_purchased = 1");
        
        // تاریخ شمسی
        $today = getdate();
        list($jy, $jm, $jd) = gregorian_to_jalali($today['year'], $today['mon'], $today['mday']);
        $jalali_date = "$jy/$jm/$jd";
        
        // تقسیم به صفحات 14 تایی
        $itemsPerPage = 14;
        $totalPages = ceil(count($orders) / $itemsPerPage);
        $orderChunks = array_chunk($orders, $itemsPerPage);
        
        ob_start();
        ?>
<!DOCTYPE html>
<html dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($order_title) ?> - <?= $pdfNumber ?></title>
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
    color-adjust: exact !important;
}

@page { 
    size: 148mm 210mm;
    margin: 0;
}

@media print {
    html, body {
        width: 148mm;
        height: 210mm;
        margin: 0;
        padding: 0;
    }
    
    .page {
        page-break-after: always;
        page-break-inside: avoid;
    }
    
    .page:last-child {
        page-break-after: auto;
    }
}

html, body { 
    font-family: Tahoma, Arial, sans-serif; 
    direction: rtl; 
    text-align: right;
    font-size: 9pt;
    line-height: 1.2;
    color: #1a1a1a;
    background: white;
    width: 148mm;
    margin: 0;
    padding: 0;
}

.page {
    width: 148mm;
    min-height: 210mm;
    max-height: 210mm;
    margin: 0;
    padding: 0;
    position: relative;
    overflow: hidden;
}

.container {
    width: 148mm;
    height: 210mm;
    border: 2px solid #f59e0b;
    border-radius: 8px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    background: white;
}

.header {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%) !important;
    color: white !important;
    padding: 8px 12px;
    text-align: center;
    flex-shrink: 0;
}

.store-name {
    font-size: 15pt;
    font-weight: bold;
    margin: 0 0 4px 0;
    color: white !important;
}

.store-info {
    font-size: 8pt;
    margin: 2px 0;
    opacity: 0.95;
    color: white !important;
}

.divider {
    height: 2px;
    background: linear-gradient(to left, #f59e0b, #fbbf24, #f59e0b) !important;
    flex-shrink: 0;
}

.order-info {
    background: #fef3e2 !important;
    padding: 6px 12px;
    border-bottom: 1px solid #fbbf24;
    flex-shrink: 0;
}

.info-row {
    display: flex;
    justify-content: space-between;
    margin: 3px 0;
    font-size: 8pt;
}

.info-label {
    font-weight: bold;
    color: #92400e !important;
}

.info-value {
    color: #1a1a1a !important;
}

.pdf-number {
    background: #fbbf24 !important;
    color: #78350f !important;
    padding: 4px 8px;
    border-radius: 4px;
    font-weight: bold;
    font-size: 7pt;
    display: inline-block;
}

.content {
    padding: 8px 12px;
    flex: 1;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin: 4px 0;
    flex-shrink: 0;
}

thead {
    display: table-header-group;
}

tbody {
    display: table-row-group;
}

th {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%) !important;
    color: white !important;
    padding: 6px 4px;
    text-align: center;
    font-weight: bold;
    border: 1px solid #f59e0b;
    font-size: 8pt;
}

td {
    padding: 5px 4px;
    border: 1px solid #e5e7eb;
    text-align: center;
    font-size: 7.5pt;
}

tr {
    page-break-inside: avoid;
    break-inside: avoid;
}

tbody tr:nth-child(even) {
    background-color: #fefce8 !important;
}

.row-number {
    background: #fef3c7 !important;
    font-weight: bold;
    color: #92400e !important;
    width: 8%;
}

.product-name {
    text-align: right;
    font-weight: 600;
    color: #1a1a1a !important;
    width: 47%;
}

.quantity {
    font-weight: bold;
    color: #059669 !important;
    font-size: 9pt;
    width: 12%;
}

.unit-col {
    color: #64748b !important;
    font-size: 7pt;
    width: 10%;
}

.price {
    font-weight: bold;
    color: #0369a1 !important;
    font-size: 8pt;
    width: 12%;
}

.total-price {
    font-weight: bold;
    color: #7c2d12 !important;
    font-size: 9pt;
    width: 15%;
}

.signature-section {
    margin-top: auto;
    padding: 8px 12px;
    background: #f9fafb !important;
    border: 1px dashed #d1d5db;
    border-radius: 5px;
    flex-shrink: 0;
}

.signature-title {
    font-weight: bold;
    color: #374151 !important;
    margin-bottom: 5px;
    font-size: 8pt;
}

.signature-line {
    border-top: 2px solid #6b7280;
    margin-top: 15px;
    width: 50%;
}

.footer {
    background: #fef3c7 !important;
    padding: 6px 12px;
    text-align: center;
    font-size: 7pt;
    color: #92400e !important;
    border-top: 2px solid #fbbf24;
    flex-shrink: 0;
    font-weight: bold;
}

.footer-summary {
    display: flex;
    justify-content: space-around;
    margin-bottom: 4px;
    padding-bottom: 4px;
    border-bottom: 1px dashed #d97706;
}

.footer-item {
    font-size: 8pt;
    color: #78350f !important;
}

.footer-label {
    font-weight: bold;
}

.footer-value {
    color: #92400e !important;
    font-weight: 900;
}

.page-number {
    position: absolute;
    bottom: 3mm;
    left: 50%;
    transform: translateX(-50%);
    font-size: 8pt;
    color: #6b7280;
    background: white;
    padding: 2px 10px;
    border-radius: 4px;
    border: 1px solid #e5e7eb;
    z-index: 10;
}
</style>
</head>
<body>

<?php foreach ($orderChunks as $pageIndex => $pageOrders): ?>
<div class="page">
  <div class="container">
    <div class="header">
        <div class="store-name">🏪 فروشگاه اکسیژن</div>
        <div class="store-info">📞 09135419309 | 📍 کرمان، خیابان قرنی، بین کوچه 4 و 6</div>
    </div>
    
    <div class="divider"></div>
    
    <div class="order-info">
        <div class="info-row">
            <span class="info-label">📋 عنوان:</span>
            <span class="info-value"><?= htmlspecialchars($order_title) ?></span>
        </div>
        <?php if ($receiver_name): ?>
        <div class="info-row">
            <span class="info-label">👤 تحویل‌گیرنده:</span>
            <span class="info-value"><?= htmlspecialchars($receiver_name) ?></span>
        </div>
        <?php endif; ?>
        <div class="info-row">
            <span class="info-label">📅 تاریخ:</span>
            <span class="info-value"><?= $jalali_date ?> - <?= date('H:i') ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">🔢 شماره:</span>
            <span class="pdf-number"><?= htmlspecialchars($pdfNumber) ?></span>
        </div>
    </div>
    
    <div class="content">
        <table>
            <thead>
                <tr>
                    <th class="row-number">ردیف</th>
                    <th class="product-name">نام محصول</th>
                    <th class="quantity">تعداد</th>
                    <th class="unit-col">واحد</th>
                    <th class="price">قیمت واحد</th>
                    <th class="total-price">جمع</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $currentRow = $startRow + ($pageIndex * $itemsPerPage);
            foreach ($pageOrders as $order):
                $itemTotal = $order['price'] * $order['quantity'];
            ?>
                <tr>
                    <td class="row-number"><?= $currentRow++ ?></td>
                    <td class="product-name"><?= htmlspecialchars($order['product_name']) ?></td>
                    <td class="quantity"><?= number_format_fa($order['quantity']) ?></td>
                    <td class="unit-col"><?= htmlspecialchars($order['unit'] ?? 'عدد') ?></td>
                    <td class="price"><?= number_format_fa($order['price']) ?></td>
                    <td class="total-price"><?= number_format_fa($itemTotal) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        
        <?php if ($pageIndex === $totalPages - 1): ?>
        <div class="signature-section">
            <div class="signature-title">امضا فروشگاه:</div>
            <div class="signature-line"></div>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="footer">
        <div class="footer-summary">
            <div class="footer-item">
                <span class="footer-label">تعداد اقلام:</span>
                <span class="footer-value"><?= number_format_fa($totalItems) ?></span>
            </div>
            <div class="footer-item">
                <span class="footer-label">مجموع تعداد:</span>
                <span class="footer-value"><?= number_format_fa($totalQuantity) ?></span>
            </div>
            <div class="footer-item">
                <span class="footer-label">جمع کل (تومان):</span>
                <span class="footer-value"><?= number_format_fa($totalPrice) ?></span>
            </div>
        </div>
        <strong>فروشگاه اکسیژن</strong> | تاریخ: <?= $jalali_date ?> - <?= date('H:i:s') ?>
    </div>
    
    <div class="page-number">صفحه <?= $pageIndex + 1 ?> از <?= $totalPages ?></div>
  </div>
</div>
<?php endforeach; ?>

<script>
window.onload = function() {
    setTimeout(function() {
        window.print();
        setTimeout(function() {
            window.close();
        }, 500);
    }, 300);
};
</script>
</body>
</html>
        <?php
        $html = ob_get_clean();
        echo $html;
        exit;
    } catch (Exception $e) {
        $_SESSION['error'] = 'خطا در تولید PDF: ' . $e->getMessage();
        header('Location: purchase_orders.php');
        exit;
    }
}

// تولید مجدد PDF از تاریخچه
if (isset($_GET['regenerate_pdf']) && isset($_GET['history_id'])) {
    try {
        $history_id = (int)$_GET['history_id'];
        
        $stmt = $pdo->prepare("SELECT * FROM pdf_history WHERE id = ?");
        $stmt->execute([$history_id]);
        $pdfHistory = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$pdfHistory) {
            $_SESSION['error'] = 'PDF مورد نظر یافت نشد';
            header('Location: purchase_orders.php');
            exit;
        }
        
        $orders = json_decode($pdfHistory['items_json'], true);
        $order_title = $pdfHistory['order_title'];
        $receiver_name = $pdfHistory['receiver_name'];
        $pdfNumber = $pdfHistory['pdf_number'];
        $startRow = $pdfHistory['start_row'];
        $totalItems = $pdfHistory['total_items'];
        $totalQuantity = $pdfHistory['total_quantity'];
        $totalPrice = $pdfHistory['total_price'];
        
        $today = getdate();
        list($jy, $jm, $jd) = gregorian_to_jalali($today['year'], $today['mon'], $today['mday']);
        $jalali_date = "$jy/$jm/$jd";
        
        $itemsPerPage = 14;
        $totalPages = ceil(count($orders) / $itemsPerPage);
        $orderChunks = array_chunk($orders, $itemsPerPage);
        
        ob_start();
        ?>
<!DOCTYPE html>
<html dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($order_title) ?> - <?= $pdfNumber ?></title>
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
    color-adjust: exact !important;
}

@page { 
    size: 148mm 210mm;
    margin: 0;
}

@media print {
    html, body {
        width: 148mm;
        height: 210mm;
        margin: 0;
        padding: 0;
    }
    
    .page {
        page-break-after: always;
        page-break-inside: avoid;
    }
    
    .page:last-child {
        page-break-after: auto;
    }
}

html, body { 
    font-family: Tahoma, Arial, sans-serif; 
    direction: rtl; 
    text-align: right;
    font-size: 9pt;
    line-height: 1.2;
    color: #1a1a1a;
    background: white;
    width: 148mm;
    margin: 0;
    padding: 0;
}

.page {
    width: 148mm;
    min-height: 210mm;
    max-height: 210mm;
    margin: 0;
    padding: 0;
    position: relative;
    overflow: hidden;
}

.container {
    width: 148mm;
    height: 210mm;
    border: 2px solid #f59e0b;
    border-radius: 8px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    background: white;
}

.header {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%) !important;
    color: white !important;
    padding: 8px 12px;
    text-align: center;
    flex-shrink: 0;
}

.store-name {
    font-size: 15pt;
    font-weight: bold;
    margin: 0 0 4px 0;
    color: white !important;
}

.store-info {
    font-size: 8pt;
    margin: 2px 0;
    opacity: 0.95;
    color: white !important;
}

.divider {
    height: 2px;
    background: linear-gradient(to left, #f59e0b, #fbbf24, #f59e0b) !important;
    flex-shrink: 0;
}

.order-info {
    background: #fef3e2 !important;
    padding: 6px 12px;
    border-bottom: 1px solid #fbbf24;
    flex-shrink: 0;
}

.info-row {
    display: flex;
    justify-content: space-between;
    margin: 3px 0;
    font-size: 8pt;
}

.info-label {
    font-weight: bold;
    color: #92400e !important;
}

.info-value {
    color: #1a1a1a !important;
}

.pdf-number {
    background: #fbbf24 !important;
    color: #78350f !important;
    padding: 4px 8px;
    border-radius: 4px;
    font-weight: bold;
    font-size: 7pt;
    display: inline-block;
}

.regenerate-badge {
    background: #10b981 !important;
    color: white !important;
    padding: 3px 6px;
    border-radius: 4px;
    font-size: 7pt;
    font-weight: bold;
    display: inline-block;
    margin-right: 5px;
}

.content {
    padding: 8px 12px;
    flex: 1;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin: 4px 0;
    flex-shrink: 0;
}

thead {
    display: table-header-group;
}

tbody {
    display: table-row-group;
}

th {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%) !important;
    color: white !important;
    padding: 6px 4px;
    text-align: center;
    font-weight: bold;
    border: 1px solid #f59e0b;
    font-size: 8pt;
}

td {
    padding: 5px 4px;
    border: 1px solid #e5e7eb;
    text-align: center;
    font-size: 7.5pt;
}

tr {
    page-break-inside: avoid;
    break-inside: avoid;
}

tbody tr:nth-child(even) {
    background-color: #fefce8 !important;
}

.row-number {
    background: #fef3c7 !important;
    font-weight: bold;
    color: #92400e !important;
    width: 8%;
}

.product-name {
    text-align: right;
    font-weight: 600;
    color: #1a1a1a !important;
    width: 47%;
}

.quantity {
    font-weight: bold;
    color: #059669 !important;
    font-size: 9pt;
    width: 12%;
}

.unit-col {
    color: #64748b !important;
    font-size: 7pt;
    width: 10%;
}

.price {
    font-weight: bold;
    color: #0369a1 !important;
    font-size: 8pt;
    width: 12%;
}

.total-price {
    font-weight: bold;
    color: #7c2d12 !important;
    font-size: 9pt;
    width: 15%;
}

.signature-section {
    margin-top: auto;
    padding: 8px 12px;
    background: #f9fafb !important;
    border: 1px dashed #d1d5db;
    border-radius: 5px;
    flex-shrink: 0;
}

.signature-title {
    font-weight: bold;
    color: #374151 !important;
    margin-bottom: 5px;
    font-size: 8pt;
}

.signature-line {
    border-top: 2px solid #6b7280;
    margin-top: 15px;
    width: 50%;
}

.footer {
    background: #fef3c7 !important;
    padding: 6px 12px;
    text-align: center;
    font-size: 7pt;
    color: #92400e !important;
    border-top: 2px solid #fbbf24;
    flex-shrink: 0;
    font-weight: bold;
}

.footer-summary {
    display: flex;
    justify-content: space-around;
    margin-bottom: 4px;
    padding-bottom: 4px;
    border-bottom: 1px dashed #d97706;
}

.footer-item {
    font-size: 8pt;
    color: #78350f !important;
}

.footer-label {
    font-weight: bold;
}

.footer-value {
    color: #92400e !important;
    font-weight: 900;
}

.page-number {
    position: absolute;
    bottom: 3mm;
    left: 50%;
    transform: translateX(-50%);
    font-size: 8pt;
    color: #6b7280;
    background: white;
    padding: 2px 10px;
    border-radius: 4px;
    border: 1px solid #e5e7eb;
    z-index: 10;
}
</style>
</head>
<body>

<?php foreach ($orderChunks as $pageIndex => $pageOrders): ?>
<div class="page">
  <div class="container">
    <div class="header">
        <div class="store-name">🏪 فروشگاه اکسیژن</div>
        <div class="store-info">📞 09135419309 | 📍 کرمان، خیابان قرنی، بین کوچه 4 و 6</div>
    </div>
    
    <div class="divider"></div>
    
    <div class="order-info">
        <div class="info-row">
            <span class="info-label">📋 عنوان:</span>
            <span class="info-value"><?= htmlspecialchars($order_title) ?></span>
        </div>
        <?php if ($receiver_name): ?>
        <div class="info-row">
            <span class="info-label">👤 تحویل‌گیرنده:</span>
            <span class="info-value"><?= htmlspecialchars($receiver_name) ?></span>
        </div>
        <?php endif; ?>
        <div class="info-row">
                    <span class="info-label">📅 تاریخ اصلی:</span>
            <span class="info-value"><?= htmlspecialchars(substr($pdfHistory['created_at'], 0, 16)) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">📅 تولید مجدد:</span>
            <span class="info-value"><?= $jalali_date ?> - <?= date('H:i') ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">🔢 شماره:</span>
            <span class="regenerate-badge">🔄 تولید مجدد</span>
            <span class="pdf-number"><?= htmlspecialchars($pdfNumber) ?></span>
        </div>
    </div>
    
    <div class="content">
        <table>
            <thead>
                <tr>
                    <th class="row-number">ردیف</th>
                    <th class="product-name">نام محصول</th>
                    <th class="quantity">تعداد</th>
                    <th class="unit-col">واحد</th>
                    <th class="price">قیمت واحد</th>
                    <th class="total-price">جمع</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $currentRow = $startRow + ($pageIndex * $itemsPerPage);
            foreach ($pageOrders as $order):
                $itemTotal = $order['price'] * $order['quantity'];
            ?>
                <tr>
                    <td class="row-number"><?= $currentRow++ ?></td>
                    <td class="product-name"><?= htmlspecialchars($order['product_name']) ?></td>
                    <td class="quantity"><?= number_format_fa($order['quantity']) ?></td>
                    <td class="unit-col"><?= htmlspecialchars($order['unit'] ?? 'عدد') ?></td>
                    <td class="price"><?= number_format_fa($order['price']) ?></td>
                    <td class="total-price"><?= number_format_fa($itemTotal) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        
        <?php if ($pageIndex === $totalPages - 1): ?>
        <div class="signature-section">
            <div class="signature-title">امضا فروشگاه:</div>
            <div class="signature-line"></div>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="footer">
        <div class="footer-summary">
            <div class="footer-item">
                <span class="footer-label">تعداد اقلام:</span>
                <span class="footer-value"><?= number_format_fa($totalItems) ?></span>
            </div>
            <div class="footer-item">
                <span class="footer-label">مجموع تعداد:</span>
                <span class="footer-value"><?= number_format_fa($totalQuantity) ?></span>
            </div>
            <div class="footer-item">
                <span class="footer-label">جمع کل (تومان):</span>
                <span class="footer-value"><?= number_format_fa($totalPrice) ?></span>
            </div>
        </div>
        <strong>فروشگاه اکسیژن</strong> | تولید مجدد: <?= $jalali_date ?> - <?= date('H:i:s') ?>
    </div>
    
    <div class="page-number">صفحه <?= $pageIndex + 1 ?> از <?= $totalPages ?></div>
  </div>
</div>
<?php endforeach; ?>

<script>
window.onload = function() {
    setTimeout(function() {
        window.print();
        setTimeout(function() {
            window.close();
        }, 500);
    }, 300);
};
</script>
</body>
</html>
        <?php
        $html = ob_get_clean();
        echo $html;
        exit;
    } catch (Exception $e) {
        $_SESSION['error'] = 'خطا در تولید مجدد PDF: ' . $e->getMessage();
        header('Location: purchase_orders.php');
        exit;
    }
}

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت سفارش خرید</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;900&display=swap');

  * {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
  }

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 50%, #fbbf24 100%);
    min-height: 100vh;
    color: #1e293b;
    padding: 1rem;
  }

  .main-container {
    max-width: 1800px;
    margin: 0 auto;
  }

  .header {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem 2rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
  }

  .header-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
  }

  .header h1 {
    font-size: 2rem;
    font-weight: 900;
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 50%, #b45309 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .settings-inputs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    margin-top: 1rem;
  }

  .input-group {
    position: relative;
  }

  .input-label {
    display: block;
    font-size: 0.85rem;
    font-weight: 700;
    color: #92400e;
    margin-bottom: 0.5rem;
  }

  .settings-input {
    width: 100%;
    padding: 0.75rem 1rem;
    font-size: 1rem;
    font-weight: 600;
    border-radius: 0.75rem;
    border: 2px solid #fbbf24;
    background: white;
    transition: all 0.2s ease;
  }

  .settings-input:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  .back-btn {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 1rem 2rem;
    border-radius: 1rem;
    text-decoration: none;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    transition: all 0.2s ease;
  }

  .back-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .content-layout {
    display: grid;
    grid-template-columns: 1fr 550px 400px;
    gap: 1.5rem;
  }

  .products-panel {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    max-height: 80vh;
    overflow-y: auto;
  }

  .search-box {
    position: relative;
    margin-bottom: 1rem;
  }

  .search-input {
    width: 100%;
    padding: 1rem 3rem 1rem 1rem;
    font-size: 1.1rem;
    border-radius: 1rem;
    border: 2px solid #e2e8f0;
    background: white;
    transition: all 0.2s ease;
  }

  .search-input:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  .search-icon {
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #64748b;
    pointer-events: none;
  }

  .category-select {
    width: 100%;
    padding: 0.75rem 1rem;
    border-radius: 0.75rem;
    border: 2px solid #e2e8f0;
    background: white;
    font-weight: 600;
    cursor: pointer;
    margin-bottom: 1rem;
  }

  .products-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .product-item {
    background: linear-gradient(135deg, #fefce8 0%, #fef3c7 100%);
    border: 1px solid #fbbf24;
    border-radius: 1rem;
    padding: 1rem;
    cursor: pointer;
    transition: all 0.2s ease;
    position: relative;
  }

  .product-item:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 16px rgba(251, 191, 36, 0.3);
    border-color: #f59e0b;
  }

  .product-name {
    font-size: 1rem;
    font-weight: 700;
    color: #92400e;
    margin-bottom: 0.5rem;
  }

  .product-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .product-category {
    font-size: 0.8rem;
    color: #b45309;
  }

  .product-price {
    font-size: 0.85rem;
    font-weight: 700;
    color: #0369a1;
    background: #e0f2fe;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
  }

  .quick-add {
    position: absolute;
    top: 0.75rem;
    left: 0.75rem;
    background: #10b981;
    color: white;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    border: none;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .quick-add:hover {
    background: #059669;
    transform: scale(1.1);
  }

  .orders-panel {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    max-height: 80vh;
    overflow-y: auto;
  }

  .panel-header {
    font-size: 1.5rem;
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .manual-add-form {
    background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
    border: 2px solid #6366f1;
    border-radius: 1rem;
    padding: 1.25rem;
    margin-bottom: 1.5rem;
  }

  .manual-form-title {
    font-weight: 900;
    color: #3730a3;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 1.1rem;
  }

  .manual-form-group {
    margin-bottom: 1rem;
  }

  .manual-form-label {
    display: block;
    font-size: 0.85rem;
    font-weight: 700;
    color: #4338ca;
    margin-bottom: 0.5rem;
  }

  .manual-form-input {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #a5b4fc;
    border-radius: 0.75rem;
    font-size: 1rem;
    background: white;
  }

  .manual-form-input:focus {
    border-color: #6366f1;
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1);
    outline: none;
  }

  .manual-form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem;
  }

  .btn-add-manual {
    width: 100%;
    background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
    color: white;
    padding: 0.75rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    transition: all 0.2s ease;
  }

  .btn-add-manual:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(99, 102, 241, 0.4);
  }

  .summary-box {
    background: linear-gradient(135deg, #fed7aa 0%, #fdba74 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1.25rem;
    margin-bottom: 1.5rem;
  }

  .summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.75rem;
    padding-bottom: 0.75rem;
    border-bottom: 1px solid rgba(180, 83, 9, 0.2);
  }

  .summary-row:last-child {
    margin-bottom: 0;
    padding-bottom: 0;
    border-bottom: none;
  }

  .summary-label {
    font-weight: 700;
    color: #92400e;
  }

  .summary-value {
    font-weight: 900;
    color: #92400e;
    font-size: 1.2rem;
  }

  .orders-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
    max-height: 400px;
    overflow-y: auto;
  }

  .order-item {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 1px solid #0ea5e9;
    border-radius: 0.75rem;
    padding: 1rem;
    position: relative;
  }

  .order-item.manual-item {
    background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%);
    border-color: #8b5cf6;
  }

  .order-item.purchased {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    border-color: #10b981;
    opacity: 0.7;
  }

  .manual-badge {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    background: #8b5cf6;
    color: white;
    padding: 0.25rem 0.5rem;
    border-radius: 0.5rem;
    font-size: 0.7rem;
    font-weight: 700;
  }

  .order-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.75rem;
  }

  .order-name {
    font-weight: 700;
    color: #0c4a6e;
    flex: 1;
  }

  .order-controls {
    display: flex;
    gap: 0.5rem;
    align-items: center;
  }

  .checkbox-purchased {
    width: 20px;
    height: 20px;
    cursor: pointer;
  }

  .btn-remove {
    background: #ef4444;
    color: white;
    border: none;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .btn-remove:hover {
    background: #dc2626;
    transform: scale(1.1);
  }

  .order-details {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.9rem;
    margin-bottom: 0.75rem;
  }

  .order-category {
    color: #0369a1;
    font-weight: 600;
  }

  .order-pricing {
    display: flex;
    gap: 0.5rem;
    align-items: center;
  }

  .price-badge {
    background: #e0f2fe;
    color: #0369a1;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.8rem;
    font-weight: 700;
  }

  .total-badge {
    background: #fef3c7;
    color: #92400e;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.8rem;
    font-weight: 700;
  }

  .quantity-controls {
    display: flex;
    gap: 0.5rem;
    align-items: center;
  }

  .qty-btn {
    background: #3b82f6;
    color: white;
    border: none;
    width: 28px;
    height: 28px;
    border-radius: 0.5rem;
    font-weight: 700;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .qty-btn:hover {
    background: #2563eb;
  }

  .qty-input {
    width: 60px;
    padding: 0.5rem;
    text-align: center;
    border: 2px solid #e2e8f0;
    border-radius: 0.5rem;
    font-weight: 700;
  }

  .qty-input:focus {
    border-color: #3b82f6;
    outline: none;
  }

  .price-input {
    width: 90px;
    padding: 0.5rem;
    text-align: center;
    border: 2px solid #e2e8f0;
    border-radius: 0.5rem;
    font-weight: 700;
    font-size: 0.85rem;
  }

  .price-input:focus {
    border-color: #0ea5e9;
    outline: none;
  }

  .panel-actions {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .action-btn {
    padding: 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    text-decoration: none;
    transition: all 0.2s ease;
  }

  .btn-clear-purchased {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
  }

  .btn-export-pdf {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
  }

  .pdf-history-panel {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    max-height: 80vh;
    overflow-y: auto;
  }

  .history-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .history-item {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border: 1px solid #10b981;
    border-radius: 0.75rem;
    padding: 1rem;
    transition: all 0.2s ease;
  }

  .history-item:hover {
    transform: translateX(-5px);
    box-shadow: 0 4px 16px rgba(16, 185, 129, 0.3);
  }

  .history-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.5rem;
  }

  .history-title {
    font-weight: 700;
    color: #065f46;
    font-size: 0.95rem;
  }

  .history-actions {
    display: flex;
    gap: 0.5rem;
  }

  .btn-regenerate {
    background: #10b981;
    color: white;
    border: none;
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .btn-regenerate:hover {
    background: #059669;
    transform: scale(1.05);
  }

  .btn-delete-history {
    background: #ef4444;
    color: white;
    border: none;
    padding: 0.5rem;
    border-radius: 0.5rem;
    width: 28px;
    height: 28px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
  }

  .btn-delete-history:hover {
    background: #dc2626;
  }

  .history-info {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    font-size: 0.8rem;
    color: #047857;
  }

  .history-number {
    background: #d1fae5;
    color: #065f46;
    padding: 0.25rem 0.5rem;
    border-radius: 0.5rem;
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-block;
    margin-bottom: 0.5rem;
  }

  .history-stats {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
  }

  .history-stat {
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .empty-state {
    text-align: center;
    padding: 2rem 1rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1rem;
    border: 2px dashed #cbd5e1;
  }

  .modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
    backdrop-filter: blur(8px);
  }

  .modal-content {
    background: white;
    margin: 10% auto;
    padding: 2rem;
    border-radius: 1.5rem;
    width: 90%;
    max-width: 500px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
  }

  .modal h3 {
    font-weight: 900;
    font-size: 1.5rem;
    margin-bottom: 1.5rem;
    color: #1f2937;
  }

  .form-group {
    margin-bottom: 1rem;
  }

  .form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 700;
    color: #374151;
  }

  .form-input {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
  }

  .form-input:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  .form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
  }

  .modal-actions {
    display: flex;
    gap: 1rem;
    margin-top: 1.5rem;
  }

  .btn-save, .btn-cancel {
    flex: 1;
    padding: 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
  }

  .btn-save {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .btn-cancel {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
  }

  .toast {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: #10b981;
    color: white;
    padding: 1rem 1.5rem;
    border-radius: 0.75rem;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
    z-index: 9999;
    animation: slideIn 0.3s ease;
  }

  @keyframes slideIn {
    from {
      transform: translateX(400px);
      opacity: 0;
    }
    to {
      transform: translateX(0);
      opacity: 1;
    }
  }

  @media (max-width: 1400px) {
    .content-layout {
      grid-template-columns: 1fr 500px;
    }
    .pdf-history-panel {
      display: none;
    }
  }

  @media (max-width: 1024px) {
    .content-layout {
      grid-template-columns: 1fr;
    }
    .orders-panel {
      max-height: none;
    }
    .settings-inputs {
      grid-template-columns: 1fr;
    }
  }

  ::-webkit-scrollbar {
    width: 8px;
  }

  ::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, #f59e0b, #d97706);
    border-radius: 4px;
  }
</style>
</head>
<body>
<div class="main-container">
  <div class="header">
    <div class="header-top">
      <h1>
        <i class="fas fa-shopping-cart"></i>
        مدیریت سفارش خرید
      </h1>
      <a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-btn">
        <i class="fas fa-arrow-right"></i>
        بازگشت
      </a>
    </div>
    
    <div class="settings-inputs">
      <div class="input-group">
        <label class="input-label">
          <i class="fas fa-heading"></i>
          عنوان سفارش
        </label>
        <input type="text" id="orderTitle" class="settings-input" placeholder="مثلاً: سفارش خرید هفتگی" />
      </div>
      
      <div class="input-group">
        <label class="input-label">
          <i class="fas fa-user"></i>
          نام تحویل‌گیرنده
        </label>
        <input type="text" id="receiverName" class="settings-input" placeholder="مثلاً: محمد رضایی" />
      </div>
    </div>
  </div>

  <div class="content-layout">
    <div class="products-panel">
      <div class="search-box">
        <input type="text" id="searchInput" class="search-input" placeholder="جستجوی محصولات..." autocomplete="off" />
        <i class="fas fa-search search-icon"></i>
      </div>

      <select id="categoryFilter" class="category-select">
        <option value="">همه دسته‌بندی‌ها</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
        <?php endforeach; ?>
      </select>

      <div class="products-list" id="productsList">
        <div class="empty-state">
          <i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: #cbd5e1;"></i>
          <p style="margin-top: 1rem;">در حال بارگذاری...</p>
        </div>
      </div>
    </div>

    <div class="orders-panel">
      <div class="panel-header">
        <i class="fas fa-clipboard-list"></i>
        لیست خرید
      </div>

      <div class="manual-add-form">
        <div class="manual-form-title">
          <i class="fas fa-plus-circle"></i>
          افزودن آیتم دستی
        </div>
        
        <div class="manual-form-group">
          <label class="manual-form-label">نام محصول</label>
          <input type="text" id="manualProductName" class="manual-form-input" placeholder="نام محصول را وارد کنید..." />
        </div>
        
        <div class="manual-form-row">
          <div class="manual-form-group">
            <label class="manual-form-label">تعداد</label>
            <input type="number" id="manualQuantity" class="manual-form-input" min="1" value="1" />
          </div>
          
          <div class="manual-form-group">
            <label class="manual-form-label">قیمت واحد</label>
            <input type="number" id="manualPrice" class="manual-form-input" min="0" value="0" placeholder="تومان" />
          </div>
        </div>
        
        <div class="manual-form-group">
          <label class="manual-form-label">واحد</label>
          <input type="text" id="manualUnit" class="manual-form-input" value="عدد" />
        </div>
        
        <button class="btn-add-manual" onclick="addManualItem()">
          <i class="fas fa-plus"></i>
          افزودن به لیست
        </button>
      </div>

      <div class="summary-box">
        <div class="summary-row">
          <span class="summary-label">
            <i class="fas fa-boxes"></i>
            تعداد اقلام:
          </span>
          <span class="summary-value" id="totalItems">0</span>
        </div>
        <div class="summary-row">
          <span class="summary-label">
            <i class="fas fa-layer-group"></i>
            مجموع تعداد:
          </span>
          <span class="summary-value" id="totalQuantity">0</span>
        </div>
        <div class="summary-row">
          <span class="summary-label">
            <i class="fas fa-money-bill-wave"></i>
            جمع کل (تومان):
          </span>
          <span class="summary-value" id="totalPrice">0</span>
        </div>
      </div>

      <div class="orders-list" id="ordersList"></div>

      <div class="panel-actions">
        <button class="action-btn btn-clear-purchased" onclick="clearPurchased()">
          <i class="fas fa-check-double"></i>
          حذف تهیه شده‌ها
        </button>
        <a href="?export_pdf=1" class="action-btn btn-export-pdf">
          <i class="fas fa-file-pdf"></i>
          دریافت PDF (فقط تیک‌خورده‌ها)
        </a>
      </div>
    </div>

    <div class="pdf-history-panel">
      <div class="panel-header">
        <i class="fas fa-history"></i>
        تاریخچه PDF
      </div>

      <div class="history-list" id="historyList">
        <div class="empty-state">
          <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: #cbd5e1;"></i>
          <p style="margin-top: 0.5rem;">بارگذاری...</p>
        </div>
      </div>
    </div>
  </div>
</div>

<div id="quantityModal" class="modal">
  <div class="modal-content">
    <h3><i class="fas fa-cart-plus"></i> افزودن محصول</h3>
    <div class="form-group">
      <label>محصول:</label>
      <input type="text" id="modalProductName" class="form-input" readonly>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label>تعداد:</label>
        <input type="number" id="modalQuantity" class="form-input" min="1" value="1">
      </div>
      <div class="form-group">
        <label>قیمت واحد:</label>
        <input type="number" id="modalPrice" class="form-input" min="0" value="0" placeholder="تومان">
      </div>
    </div>
    <div class="form-group">
      <label>واحد:</label>
      <input type="text" id="modalUnit" class="form-input" value="عدد">
    </div>
    <div class="modal-actions">
      <button class="btn-save" onclick="confirmAddOrder()">افزودن</button>
      <button class="btn-cancel" onclick="closeModal()">انصراف</button>
    </div>
  </div>
</div>

<script>
let allProducts = [];
let currentOrders = [];
let pdfHistory = [];
let selectedProduct = null;
let searchTimeout;
let settingsSaveTimeout;

function showToast(message, type = 'success') {
  const toast = document.createElement('div');
  toast.className = 'toast';
  toast.style.background = type === 'success' ? '#10b981' : '#ef4444';
  toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`;
  document.body.appendChild(toast);
  
  setTimeout(() => {
    toast.remove();
  }, 3000);
}

function formatNumber(num) {
  return new Intl.NumberFormat('fa-IR').format(num || 0);
}

async function loadProducts() {
  try {
    const response = await fetch('purchase_orders.php?ajax_load_products=1');
    const data = await response.json();
    
    if (data.success) {
      allProducts = data.products || [];
      renderProducts(allProducts);
    } else {
      showToast('خطا در بارگذاری محصولات', 'error');
    }
    
    await loadOrders();
    await loadSettings();
    await loadPdfHistory();
  } catch (error) {
    console.error('خطا:', error);
    showToast('خطا در ارتباط با سرور', 'error');
  }
}

async function loadSettings() {
  try {
    const response = await fetch('purchase_orders.php?ajax_get_settings=1');
    const data = await response.json();
    
    if (data.success && data.settings) {
_title || 'سفارش خرید';
      document.getElementById('receiverName').value = data.settings.receiver_name || '';
    }
  } catch (error) {
    console.error('خطا در بارگذاری تنظیمات:', error);
  }
}

function autoSaveSettings() {
  clearTimeout(settingsSaveTimeout);
  settingsSaveTimeout = setTimeout(async () => {
    const orderTitle = document.getElementById('orderTitle').value.trim() || 'سفارش خرید';
    const receiverName = document.getElementById('receiverName').value.trim();
    
    const formData = new FormData();
    formData.append('action', 'save_settings');
    formData.append('order_title', orderTitle);
    formData.append('receiver_name', receiverName);
    
    try {
      const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
      const data = await response.json();
      
      if (!data.success) {
        console.error('خطا در ذخیره تنظیمات');
      }
    } catch (error) {
      console.error('خطا:', error);
    }
  }, 1000);
}

document.getElementById('orderTitle').addEventListener('input', autoSaveSettings);
document.getElementById('receiverName').addEventListener('input', autoSaveSettings);

async function addManualItem() {
  const productName = document.getElementById('manualProductName').value.trim();
  const quantity = parseInt(document.getElementById('manualQuantity').value) || 1;
  const price = parseInt(document.getElementById('manualPrice').value) || 0;
  const unit = document.getElementById('manualUnit').value.trim() || 'عدد';
  
  if (!productName) {
    showToast('لطفاً نام محصول را وارد کنید', 'error');
    return;
  }
  
  if (quantity < 1) {
    showToast('تعداد باید حداقل 1 باشد', 'error');
    return;
  }
  
  const formData = new FormData();
  formData.append('action', 'add_manual_item');
  formData.append('product_name', productName);
  formData.append('quantity', quantity);
  formData.append('price', price);
  formData.append('unit', unit);
  
  try {
    const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
    const data = await response.json();
    
    if (data.success) {
      currentOrders = data.orders;
      renderOrders();
      updateSummary();
      
      document.getElementById('manualProductName').value = '';
      document.getElementById('manualQuantity').value = 1;
      document.getElementById('manualPrice').value = 0;
      document.getElementById('manualUnit').value = 'عدد';
      
      showToast('آیتم دستی با موفقیت افزوده شد', 'success');
    } else {
      showToast(data.error || 'خطا در افزودن', 'error');
    }
  } catch (error) {
    console.error('خطا:', error);
    showToast('خطا در ارتباط با سرور', 'error');
  }
}

function renderProducts(products) {
  const productsList = document.getElementById('productsList');
  
  if (!products || products.length === 0) {
    productsList.innerHTML = '<div class="empty-state"><p style="font-weight:700;">محصولی یافت نشد</p></div>';
    return;
  }

  productsList.innerHTML = products.map(p => `
    <div class="product-item" onclick="openQuantityModal(${p.id}, '${escapeHtml(p.name)}', '${escapeHtml(p.category_name || '')}', ${p.product_price || 0}, '${escapeHtml(p.unit || 'عدد')}')">
      <button class="quick-add" onclick="event.stopPropagation(); quickAdd(${p.id}, '${escapeHtml(p.name)}', '${escapeHtml(p.category_name || '')}', ${p.product_price || 0}, '${escapeHtml(p.unit || 'عدد')}')" title="افزودن سریع">
        <i class="fas fa-plus"></i>
      </button>
      <div class="product-name">${escapeHtml(p.name)}</div>
      <div class="product-info">
        <div class="product-category"><i class="fas fa-tag"></i> ${escapeHtml(p.category_name || 'بدون دسته')}</div>
        <div class="product-price">${formatNumber(p.product_price || 0)} تومان</div>
      </div>
    </div>
  `).join('');
}

function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

document.getElementById('searchInput').addEventListener('input', function() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(async () => {
    const search = this.value.trim();
    if (!search) {
      renderProducts(allProducts);
      return;
    }
    
    const formData = new FormData();
    formData.append('action', 'search_products');
    formData.append('search', search);
    
    try {
      const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
      const data = await response.json();
      
      if (data.success) {
        renderProducts(data.products || []);
      }
    } catch (error) {
      console.error('خطا در جستجو:', error);
    }
  }, 300);
});

document.getElementById('categoryFilter').addEventListener('change', function() {
  const categoryId = this.value;
  if (!categoryId) {
    renderProducts(allProducts);
    return;
  }
  renderProducts(allProducts.filter(p => p.category_id == categoryId));
});

function openQuantityModal(productId, productName, categoryName, price, unit) {
  selectedProduct = { id: productId, name: productName, category_name: categoryName, price: price, unit: unit };
  document.getElementById('modalProductName').value = productName;
  document.getElementById('modalQuantity').value = 1;
  document.getElementById('modalPrice').value = price || 0;
  document.getElementById('modalUnit').value = unit || 'عدد';
  document.getElementById('quantityModal').style.display = 'block';
  setTimeout(() => {
    document.getElementById('modalQuantity').focus();
    document.getElementById('modalQuantity').select();
  }, 100);
}

function closeModal() {
  document.getElementById('quantityModal').style.display = 'none';
}

async function quickAdd(productId, productName, categoryName, price, unit) {
  await addOrder(productId, productName, categoryName, 1, price, unit);
}

async function confirmAddOrder() {
  const quantity = parseInt(document.getElementById('modalQuantity').value) || 1;
  const price = parseInt(document.getElementById('modalPrice').value) || 0;
  const unit = document.getElementById('modalUnit').value.trim() || 'عدد';
  
  if (quantity < 1) {
    showToast('تعداد باید حداقل 1 باشد', 'error');
    return;
  }
  
  await addOrder(selectedProduct.id, selectedProduct.name, selectedProduct.category_name, quantity, price, unit);
  closeModal();
}

async function addOrder(productId, productName, categoryName, quantity, price, unit) {
  const formData = new FormData();
  formData.append('action', 'add_order');
  formData.append('product_id', productId);
  formData.append('product_name', productName);
  formData.append('category_name', categoryName);
  formData.append('quantity', quantity);
  formData.append('price', price);
  formData.append('unit', unit);
  
  try {
    const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
    const data = await response.json();
    
    if (data.success) {
      currentOrders = data.orders;
      renderOrders();
      updateSummary();
      showToast('محصول با موفقیت افزوده شد', 'success');
    } else {
      showToast(data.error || 'خطا در افزودن', 'error');
    }
  } catch (error) {
    console.error('خطا:', error);
    showToast('خطا در ارتباط با سرور', 'error');
  }
}

async function loadOrders() {
  try {
    const response = await fetch('purchase_orders.php?ajax_get_orders=1');
    const data = await response.json();
    
    if (data.success) {
      currentOrders = data.orders || [];
      renderOrders();
      updateSummary();
    }
  } catch (error) {
    console.error('خطا:', error);
  }
}

function renderOrders() {
  const ordersList = document.getElementById('ordersList');
  
  if (currentOrders.length === 0) {
    ordersList.innerHTML = '<div class="empty-state"><p style="font-weight:700;">لیست خالی است</p></div>';
    return;
  }

  ordersList.innerHTML = currentOrders.map(order => {
    const total = (order.price * order.quantity);
    return `
    <div class="order-item ${order.is_manual ? 'manual-item' : ''} ${order.is_purchased ? 'purchased' : ''}">
      ${order.is_manual ? '<span class="manual-badge">دستی</span>' : ''}
      <div class="order-header">
        <div class="order-name">${escapeHtml(order.product_name)}</div>
        <div class="order-controls">
          <input type="checkbox" class="checkbox-purchased" 
                 ${order.is_purchased ? 'checked' : ''} 
                 onchange="togglePurchased(${order.id}, this.checked)"
                 title="تیک بزنید برای انتخاب در PDF">
          <button class="btn-remove" onclick="removeOrder(${order.id})" title="حذف">
            <i class="fas fa-times"></i>
          </button>
        </div>
      </div>
      <div class="order-details">
        <span class="order-category"><i class="fas fa-tag"></i> ${escapeHtml(order.category_name || '')}</span>
        <div class="order-pricing">
          <span class="price-badge">${formatNumber(order.price)} ت/${escapeHtml(order.unit || 'عدد')}</span>
          <span class="total-badge">جمع: ${formatNumber(total)} ت</span>
        </div>
      </div>
      <div class="quantity-controls">
        <button class="qty-btn" onclick="decreaseQty(${order.id})" title="کاهش">
          <i class="fas fa-minus"></i>
        </button>
        <input type="number" class="qty-input" value="${order.quantity}" 
               min="1" 
               onchange="updateQuantity(${order.id}, this.value)"
               onclick="this.select()"
               title="تعداد">
        <button class="qty-btn" onclick="increaseQty(${order.id})" title="افزایش">
          <i class="fas fa-plus"></i>
        </button>
        <input type="number" class="price-input" value="${order.price}" 
               min="0" 
               onchange="updatePrice(${order.id}, this.value)"
               onclick="this.select()"
               placeholder="قیمت"
               title="قیمت واحد">
      </div>
    </div>
  `}).join('');
}

async function updateQuantity(orderId, newQuantity) {
  const quantity = parseInt(newQuantity) || 1;
  if (quantity < 1) {
    showToast('حداقل تعداد 1 است', 'error');
    loadOrders();
    return;
  }
  
  const formData = new FormData();
  formData.append('action', 'update_quantity');
  formData.append('order_id', orderId);
  formData.append('quantity', quantity);
  
  try {
    const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
    const data = await response.json();
    
    if (data.success) {
      currentOrders = data.orders;
      renderOrders();
      updateSummary();
    } else {
      showToast(data.error || 'خطا', 'error');
    }
  } catch (error) {
    console.error('خطا:', error);
  }
}

async function updatePrice(orderId, newPrice) {
  const price = parseInt(newPrice) || 0;
  
  const formData = new FormData();
  formData.append('action', 'update_price');
  formData.append('order_id', orderId);
  formData.append('price', price);
  
  try {
    const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
    const data = await response.json();
    
    if (data.success) {
      currentOrders = data.orders;
      renderOrders();
      updateSummary();
    } else {
      showToast(data.error || 'خطا', 'error');
    }
  } catch (error) {
    console.error('خطا:', error);
  }
}

async function increaseQty(orderId) {
  const order = currentOrders.find(o => o.id == orderId);
  if (order) {
    await updateQuantity(orderId, order.quantity + 1);
  }
}

async function decreaseQty(orderId) {
  const order = currentOrders.find(o => o.id == orderId);
  if (order && order.quantity > 1) {
    await updateQuantity(orderId, order.quantity - 1);
  }
}

async function removeOrder(orderId) {
  if (!confirm('آیا مطمئن هستید؟')) return;
  
  const formData = new FormData();
  formData.append('action', 'remove_order');
  formData.append('order_id', orderId);
  
  try {
    const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
    const data = await response.json();
    
    if (data.success) {
      await loadOrders();
      showToast('آیتم حذف شد', 'success');
    } else {
      showToast(data.error || 'خطا', 'error');
    }
  } catch (error) {
    console.error('خطا:', error);
  }
}

async function togglePurchased(orderId, isPurchased) {
  const formData = new FormData();
  formData.append('action', 'toggle_purchased');
  formData.append('order_id', orderId);
  formData.append('is_purchased', isPurchased ? '1' : '0');
  
  try {
    await fetch('purchase_orders.php', { method: 'POST', body: formData });
    await loadOrders();
  } catch (error) {
    console.error('خطا:', error);
  }
}

async function clearPurchased() {
  if (!confirm('آیا می‌خواهید تمام آیتم‌های تهیه شده حذف شوند؟')) return;
  
  const formData = new FormData();
  formData.append('action', 'clear_purchased');
  
  try {
    const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
    const data = await response.json();
    
    if (data.success) {
      currentOrders = data.orders;
      renderOrders();
      updateSummary();
      showToast('آیتم‌های تهیه شده حذف شدند', 'success');
    } else {
      showToast(data.error || 'خطا', 'error');
    }
  } catch (error) {
    console.error('خطا:', error);
  }
}

function updateSummary() {
  const totalItems = currentOrders.length;
  const totalQuantity = currentOrders.reduce((sum, o) => sum + parseInt(o.quantity), 0);
  const totalPrice = currentOrders.reduce((sum, o) => sum + (parseInt(o.price) * parseInt(o.quantity)), 0);
  
  document.getElementById('totalItems').textContent = formatNumber(totalItems);
  document.getElementById('totalQuantity').textContent = formatNumber(totalQuantity);
  document.getElementById('totalPrice').textContent = formatNumber(totalPrice);
}

async function loadPdfHistory() {
  try {
    const response = await fetch('purchase_orders.php?ajax_get_pdf_history=1');
    const data = await response.json();
    
    if (data.success) {
      pdfHistory = data.history || [];
      renderPdfHistory();
    }
  } catch (error) {
    console.error('خطا در بارگذاری تاریخچه:', error);
  }
}

function renderPdfHistory() {
  const historyList = document.getElementById('historyList');
  
  if (pdfHistory.length === 0) {
    historyList.innerHTML = '<div class="empty-state"><p style="font-weight:700;">تاریخچه‌ای وجود ندارد</p></div>';
    return;
  }

  historyList.innerHTML = pdfHistory.map(h => `
    <div class="history-item">
      <div class="history-header">
        <div class="history-title">${escapeHtml(h.order_title)}</div>
        <div class="history-actions">
          <button class="btn-regenerate" onclick="regeneratePdf(${h.id})" title="تولید مجدد PDF">
            <i class="fas fa-redo"></i> تولید مجدد
          </button>
          <button class="btn-delete-history" onclick="deletePdfHistory(${h.id})" title="حذف">
            <i class="fas fa-trash"></i>
          </button>
        </div>
      </div>
      <span class="history-number">${escapeHtml(h.pdf_number)}</span>
      <div class="history-info">
        ${h.receiver_name ? `<div><i class="fas fa-user"></i> ${escapeHtml(h.receiver_name)}</div>` : ''}
        <div><i class="fas fa-calendar"></i> ${escapeHtml(h.created_at)}</div>
        <div class="history-stats">
          <div class="history-stat"><i class="fas fa-boxes"></i> ${formatNumber(h.total_items)} قلم</div>
          <div class="history-stat"><i class="fas fa-layer-group"></i> ${formatNumber(h.total_quantity)} عدد</div>
          <div class="history-stat"><i class="fas fa-money-bill-wave"></i> ${formatNumber(h.total_price)} تومان</div>
        </div>
        <div style="margin-top:0.5rem; font-size:0.75rem; color:#047857;">
          <i class="fas fa-list-ol"></i> ردیف ${formatNumber(h.start_row)} تا ${formatNumber(h.end_row)}
        </div>
      </div>
    </div>
  `).join('');
}

async function regeneratePdf(historyId) {
  if (!confirm('آیا می‌خواهید این PDF را مجدداً تولید کنید؟')) return;
  
  window.open(`purchase_orders.php?regenerate_pdf=1&history_id=${historyId}`, '_blank');
  
  setTimeout(() => {
    showToast('PDF در حال تولید مجدد است...', 'success');
  }, 500);
}

async function deletePdfHistory(historyId) {
  if (!confirm('آیا می‌خواهید این مورد از تاریخچه حذف شود؟')) return;
  
  const formData = new FormData();
  formData.append('action', 'delete_pdf_history');
  formData.append('history_id', historyId);
  
  try {
    const response = await fetch('purchase_orders.php', { method: 'POST', body: formData });
    const data = await response.json();
    
    if (data.success) {
      await loadPdfHistory();
      showToast('از تاریخچه حذف شد', 'success');
    } else {
      showToast(data.error || 'خطا', 'error');
    }
  } catch (error) {
    console.error('خطا:', error);
  }
}

window.onclick = e => {
  if (e.target.classList.contains('modal')) closeModal();
}

document.addEventListener('DOMContentLoaded', loadProducts);
</script>
</body>
</html>
