<?php
// cron_update_payments.php
// اسکریپت بروزرسانی خودکار وضعیت پرداخت‌ها (Cron Job)

require "config.php";

error_log("=== شروع اجرای cron_update_payments.php ===");
error_log("⏰ زمان اجرا: " . date('Y-m-d H:i:s'));

try {
    // فراخوانی Stored Procedure برای بروزرسانی
    $stmt = $pdo->query("CALL sp_update_payment_status()");
    
    error_log("✅ وضعیت پرداخت‌ها با موفقیت بروزرسانی شد");
    
    // دریافت آمار بروزرسانی
    $stmtStats = $pdo->query("
        SELECT 
            COUNT(*) as total_invoices,
            SUM(CASE WHEN is_fully_paid = 1 THEN 1 ELSE 0 END) as settled_count,
            SUM(CASE WHEN settlement_status = 'partial' THEN 1 ELSE 0 END) as partial_count,
            SUM(CASE WHEN settlement_status = 'unsettled' THEN 1 ELSE 0 END) as unsettled_count,
            (SELECT COUNT(*) FROM invoice_payments WHERE status = 'overdue') as overdue_payments_count
        FROM sales_invoices
    ");
    
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);
    
    error_log("📊 آمار بروزرسانی:");
    error_log("  - کل فاکتورها: {$stats['total_invoices']}");
    error_log("  - تسویه شده: {$stats['settled_count']}");
    error_log("  - پرداخت جزئی: {$stats['partial_count']}");
    error_log("  - تسویه نشده: {$stats['unsettled_count']}");
    error_log("  - پرداخت‌های سررسید گذشته: {$stats['overdue_payments_count']}");
    
    // ذخیره لاگ
    $log_file = __DIR__ . '/logs/payment_updates_' . date('Y-m-d') . '.log';
    $log_dir = dirname($log_file);
    
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    $log_data = [
        'execution_time' => date('Y-m-d H:i:s'),
        'total_invoices' => $stats['total_invoices'],
        'settled_count' => $stats['settled_count'],
        'partial_count' => $stats['partial_count'],
        'unsettled_count' => $stats['unsettled_count'],
        'overdue_payments_count' => $stats['overdue_payments_count']
    ];
    
    file_put_contents(
        $log_file, 
        date('[Y-m-d H:i:s] ') . json_encode($log_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n", 
        FILE_APPEND
    );
    
    error_log("=== پایان موفق cron_update_payments.php ===");
    
    // نمایش نتیجه در مرورگر
    if (php_sapi_name() !== 'cli') {
        echo "<html dir='rtl'>";
        echo "<head><meta charset='UTF-8'><style>
            body { font-family: Tahoma; padding: 2rem; background: #f0fdf4; }
            .summary { background: white; padding: 2rem; border-radius: 1rem; box-shadow: 0 4px 12px rgba(0,0,0,0.1); max-width: 600px; margin: 0 auto; }
            h1 { color: #059669; margin-bottom: 1.5rem; }
            .stat { padding: 0.75rem; margin: 0.5rem 0; border-radius: 0.5rem; display: flex; justify-content: space-between; }
            .stat.success { background: #d1fae5; color: #065f46; }
            .stat.warning { background: #fef3c7; color: #92400e; }
            .stat.info { background: #dbeafe; color: #1e40af; }
            strong { font-weight: 900; }
        </style></head>";
        echo "<body><div class='summary'>";
        echo "<h1>✅ بروزرسانی وضعیت پرداخت‌ها</h1>";
        echo "<div class='stat info'><span>⏰ زمان اجرا:</span><strong>" . date('Y-m-d H:i:s') . "</strong></div>";
        echo "<div class='stat info'><span>📊 کل فاکتورها:</span><strong>{$stats['total_invoices']}</strong></div>";
        echo "<div class='stat success'><span>✅ تسویه شده:</span><strong>{$stats['settled_count']}</strong></div>";
        echo "<div class='stat warning'><span>🔸 پرداخت جزئی:</span><strong>{$stats['partial_count']}</strong></div>";
        echo "<div class='stat warning'><span>❌ تسویه نشده:</span><strong>{$stats['unsettled_count']}</strong></div>";
        echo "<div class='stat warning'><span>⚠️ سررسید گذشته:</span><strong>{$stats['overdue_payments_count']}</strong></div>";
        echo "</div></body></html>";
    }
    
} catch (Exception $e) {
    error_log("❌ خطا در بروزرسانی وضعیت پرداخت‌ها: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    if (php_sapi_name() !== 'cli') {
        echo "<html dir='rtl'><body style='font-family: Tahoma; padding: 2rem; background: #fee2e2;'>";
        echo "<div style='background: white; padding: 2rem; border-radius: 1rem; max-width: 600px; margin: 0 auto;'>";
        echo "<h1 style='color: #dc2626;'>❌ خطا در بروزرسانی</h1>";
        echo "<p style='color: #991b1b; font-weight: 600;'>" . htmlspecialchars($e->getMessage()) . "</p>";
        echo "</div></body></html>";
    }
}
?>