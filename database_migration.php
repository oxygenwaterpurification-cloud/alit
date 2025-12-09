<?php
// database_migration.php - اعمال تغییرات دیتابیس برای سیستم آلارم پیشرفته
session_start();
require "config.php";

// فقط ادمین می‌تواند اجرا کند
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    die("دسترسی غیرمجاز");
}

echo "<h1>در حال اعمال تغییرات دیتابیس...</h1>";

try {
    // 1. بروزرسانی جدول products
    echo "<p>✓ بررسی جدول products...</p>";
    $pdo->exec("ALTER TABLE products ADD COLUMN IF NOT EXISTS alarm_configs TEXT DEFAULT NULL COMMENT 'JSON array of alarm configurations'");
    
    // 2. بروزرسانی جدول customer_alarms
    echo "<p>✓ بررسی جدول customer_alarms...</p>";
    
    $columns_to_add = [
        "alarm_config_index INT DEFAULT 0 COMMENT 'Index of alarm config used'",
        "product_category VARCHAR(255) DEFAULT NULL",
        "quantity INT DEFAULT 1",
        "sms_status ENUM('pending', 'sent', 'failed', 'retrying') DEFAULT 'pending'",
        "last_sms_attempt DATETIME DEFAULT NULL",
        "sms_retry_count INT DEFAULT 0",
        "is_replaced TINYINT(1) DEFAULT 0",
        "replaced_at DATETIME DEFAULT NULL"
    ];
    
    foreach ($columns_to_add as $col) {
        try {
            $pdo->exec("ALTER TABLE customer_alarms ADD COLUMN $col");
        } catch (Exception $e) {
            // ستون از قبل موجود است
        }
    }
    
    // 3. ایجاد جدول تنظیمات سیستم آلارم
    echo "<p>✓ ایجاد جدول alarm_system_settings...</p>";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS alarm_system_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            is_alarm_system_active TINYINT(1) DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    // درج رکورد پیش‌فرض
    $stmt = $pdo->query("SELECT COUNT(*) FROM alarm_system_settings");
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("INSERT INTO alarm_system_settings (is_alarm_system_active) VALUES (1)");
    }
    
    // 4. بروزرسانی sms_settings
    echo "<p>✓ بروزرسانی sms_settings...</p>";
    $stmt = $pdo->prepare("SELECT id FROM sms_settings WHERE message_type = 'alarm_reminder'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        $defaultMessage = "سلام مشتری گرامی {gender} {customer_name} محترم زمان سرویس دستگاه تصفیه آب شما در تاریخ {alarm_date} فرا رسیده است. اولویت ما، سلامتی شما با ارائه خدمات دقیق و به موقع است. تصفیه آب اکسیژن 09135419309 حسنی سعدی";
        
        $stmt = $pdo->prepare("INSERT INTO sms_settings (message_type, message_title, message_text, is_active) VALUES (?, ?, ?, ?)");
        $stmt->execute(['alarm_reminder', 'یادآوری آلارم سرویس', $defaultMessage, 1]);
    }
    
    // 5. ایجاد جدول sms_logs (اگر وجود ندارد)
    echo "<p>✓ ایجاد جدول sms_logs...</p>";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sms_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_name VARCHAR(255) DEFAULT NULL,
            customer_mobile VARCHAR(20) DEFAULT NULL,
            customer_code VARCHAR(100) DEFAULT NULL,
            message_text TEXT NOT NULL,
            message_title VARCHAR(100) DEFAULT NULL,
            status ENUM('sent', 'failed') DEFAULT 'sent',
            sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            alarm_id INT DEFAULT NULL,
            invoice_id INT DEFAULT NULL,
            INDEX idx_mobile (customer_mobile),
            INDEX idx_code (customer_code),
            INDEX idx_alarm (alarm_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    echo "<h2 style='color: green;'>✅ تمام تغییرات با موفقیت اعمال شد!</h2>";
    echo "<p><a href='admin_dashboard.php'>بازگشت به داشبورد</a></p>";
    
} catch (Exception $e) {
    echo "<h2 style='color: red;'>❌ خطا: " . $e->getMessage() . "</h2>";
}
?>