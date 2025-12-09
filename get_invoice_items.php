<?php
// get_invoice_items.php
require "config.php";

$document_number = $_GET['document_number'] ?? '';
$document_number = trim($document_number);

if ($document_number === '') {
    echo json_encode(['error' => 'شماره سند الزامی است']);
    exit;
}

try {
    // دریافت اطلاعات فاکتور
    $stmtInvoice = $pdo->prepare("SELECT * FROM sales_invoices WHERE document_number = ?");
    $stmtInvoice->execute([$document_number]);
    $invoice = $stmtInvoice->fetch(PDO::FETCH_ASSOC);
    
    if (!$invoice) {
        echo json_encode(['error' => 'فاکتوری با این شماره سند یافت نشد']);
        exit;
    }
    
    // بررسی اینکه آیا فاکتور قبلاً استفاده شده یا نه
    if ($invoice['is_used']) {
        echo json_encode([
            'error' => 'این فاکتور قبلاً در ماموریت شماره ' . $invoice['used_in_mission_id'] . ' استفاده شده است',
            'used' => true,
            'mission_id' => $invoice['used_in_mission_id']
        ]);
        exit;
    }
    
    // دریافت آیتم‌های فاکتور
    $stmtItems = $pdo->prepare("SELECT * FROM sales_invoice_items WHERE invoice_id = ?");
    $stmtItems->execute([$invoice['id']]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    
    $response = [
        'success' => true,
        'invoice' => $invoice,
        'items' => $items
    ];
    
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'خطا در دریافت اطلاعات فاکتور: ' . $e->getMessage()]);
}
?>