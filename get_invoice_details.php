<?php
// get_invoice_details.php
session_start();
require "config.php";

header('Content-Type: application/json; charset=utf-8');

// بررسی دسترسی
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    echo json_encode(['error' => 'دسترسی غیرمجاز'], JSON_UNESCAPED_UNICODE);
    exit;
}

$invoice_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($invoice_id <= 0) {
    echo json_encode(['error' => 'شماره فاکتور نامعتبر'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // دریافت اطلاعات فاکتور
    $stmt = $pdo->prepare("
        SELECT 
            si.*,
            u.username as settled_by_name
        FROM sales_invoices si
        LEFT JOIN users u ON si.settled_by = u.id
        WHERE si.id = ?
    ");
    $stmt->execute([$invoice_id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$invoice) {
        echo json_encode(['error' => 'فاکتور یافت نشد'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // دریافت پرداخت‌های فاکتور
    $stmtPayments = $pdo->prepare("
        SELECT * FROM invoice_payments 
        WHERE invoice_id = ? 
        ORDER BY payment_date, created_at
    ");
    $stmtPayments->execute([$invoice_id]);
    $payments = $stmtPayments->fetchAll(PDO::FETCH_ASSOC);
    
    // دریافت آیتم‌های فاکتور
    $stmtItems = $pdo->prepare("
        SELECT * FROM sales_invoice_items 
        WHERE invoice_id = ? 
        ORDER BY id
    ");
    $stmtItems->execute([$invoice_id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'invoice' => $invoice,
        'payments' => $payments,
        'items' => $items
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode(['error' => 'خطا در بارگذاری: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
?>