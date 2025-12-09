<?php
// delete_invoice.php
session_start();
require "config.php";

// بررسی دسترسی - فقط ادمین
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

// بررسی درخواست POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'متد درخواست نامعتبر']);
    exit;
}

$invoice_id = (int)($_POST['invoice_id'] ?? 0);

if ($invoice_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'شناسه فاکتور نامعتبر']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // دریافت اطلاعات فاکتور قبل از حذف
    $stmt = $pdo->prepare("SELECT document_number, customer_name FROM sales_invoices WHERE id = ?");
    $stmt->execute([$invoice_id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$invoice) {
        throw new Exception("فاکتور یافت نشد");
    }
    
    // حذف آیتم‌های فاکتور
    $stmt = $pdo->prepare("DELETE FROM sales_invoice_items WHERE invoice_id = ?");
    $stmt->execute([$invoice_id]);
    
    // حذف آلارم‌ها
    $stmt = $pdo->prepare("DELETE FROM customer_alarms WHERE invoice_id = ?");
    $stmt->execute([$invoice_id]);
    
    // حذف گارانتی‌ها
    $stmt = $pdo->prepare("DELETE FROM customer_product_warranties WHERE invoice_id = ?");
    $stmt->execute([$invoice_id]);
    
    // حذف فاکتور
    $stmt = $pdo->prepare("DELETE FROM sales_invoices WHERE id = ?");
    $stmt->execute([$invoice_id]);
    
    $pdo->commit();
    
    // Log عملیات حذف
    error_log("Invoice deleted by admin: ID={$invoice_id}, Document={$invoice['document_number']}, Customer={$invoice['customer_name']}, Admin_ID={$_SESSION['user_id']}");
    
    echo json_encode([
        'success' => true, 
        'message' => "فاکتور شماره {$invoice['document_number']} با موفقیت حذف شد",
        'document_number' => $invoice['document_number']
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    error_log("Error deleting invoice ID={$invoice_id}: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'خطا در حذف فاکتور: ' . $e->getMessage()]);
}
?>