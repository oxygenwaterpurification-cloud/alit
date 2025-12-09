<?php
// migrate.php - فقط یک بار اجرا شود
require "config.php";

echo "شروع مهاجرت دیتابیس...\n";

try {
    // ایجاد جداول جدید
    $pdo->exec("CREATE TABLE IF NOT EXISTS devices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS brands (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS customer_groups (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "✓ جداول با موفقیت ایجاد شدند\n";
    
    // بررسی و اضافه کردن ستون full_name
    $stmt = $pdo->query("SHOW COLUMNS FROM customers LIKE 'full_name'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE customers ADD COLUMN full_name VARCHAR(255) AFTER id");
        $pdo->exec("UPDATE customers SET full_name = CONCAT(COALESCE(name, ''), ' ', COALESCE(last_name, '')) WHERE full_name IS NULL OR full_name = ''");
        echo "✓ ستون full_name اضافه شد\n";
    }
    
    // اضافه کردن ستون‌های جدید
    $columns = [
        'phone2' => "VARCHAR(20) AFTER mobile",
        'referral_code' => "VARCHAR(100) AFTER subscription_code",
        'gender' => "ENUM('male', 'female') DEFAULT 'male' AFTER full_name",
        'notes' => "TEXT AFTER address",
        'device_id' => "INT AFTER notes",
        'brand_id' => "INT AFTER device_id",
        'group_id' => "INT AFTER brand_id"
    ];
    
    foreach ($columns as $col => $definition) {
        $stmt = $pdo->query("SHOW COLUMNS FROM customers LIKE '$col'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("ALTER TABLE customers ADD COLUMN $col $definition");
            echo "✓ ستون $col اضافه شد\n";
        }
    }
    
    // اضافه کردن Index ها برای سرعت بهتر
    try {
        $pdo->exec("ALTER TABLE customers ADD INDEX idx_full_name (full_name)");
        $pdo->exec("ALTER TABLE customers ADD INDEX idx_subscription (subscription_code)");
        $pdo->exec("ALTER TABLE customers ADD INDEX idx_mobile (mobile)");
        echo "✓ Index ها اضافه شدند\n";
    } catch (Exception $e) {
        echo "Index ها از قبل وجود دارند\n";
    }
    
    // اضافه کردن Foreign Keys
    try {
        $pdo->exec("ALTER TABLE customers 
            ADD CONSTRAINT fk_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE SET NULL,
            ADD CONSTRAINT fk_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL,
            ADD CONSTRAINT fk_group FOREIGN KEY (group_id) REFERENCES customer_groups(id) ON DELETE SET NULL
        ");
        echo "✓ Foreign Keys اضافه شدند\n";
    } catch (Exception $e) {
        echo "Foreign Keys از قبل وجود دارند\n";
    }
    
    // فقط گروه پیش‌فرض
    $pdo->exec("INSERT IGNORE INTO customer_groups (name) VALUES ('خانگی')");
    echo "✓ گروه پیش‌فرض ایجاد شد\n";
    
    echo "\n✅ مهاجرت با موفقیت انجام شد!\n";
    echo "⚠️ این فایل را فقط یک بار اجرا کنید و سپس آن را حذف کنید.\n";
    
} catch (Exception $e) {
    echo "❌ خطا در مهاجرت: " . $e->getMessage() . "\n";
}
?>