<?php
require "config.php";

// تابع تبدیل تاریخ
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

try {
    echo "<h2>🔍 تست درج آلارم</h2>";
    
    // بررسی جدول
    $check = $pdo->query("SHOW TABLES LIKE 'customer_alarms'");
    if ($check->rowCount() === 0) {
        die("❌ جدول customer_alarms وجود ندارد!");
    }
    echo "✅ جدول customer_alarms موجود است<br>";
    
    // بررسی ساختار جدول
    $columns = $pdo->query("DESCRIBE customer_alarms");
    echo "<br>📊 ستون‌های جدول:<br>";
    foreach ($columns as $col) {
        echo "  - {$col['Field']} ({$col['Type']})<br>";
    }
    
    // تست درج
    echo "<br>🔔 شروع درج آلارم تستی...<br>";
    
    $today = date('Y-m-d');
    $alarm_date = date('Y-m-d', strtotime("$today +6 months"));
    $alarm_date_jalali = get_jalali_date_formatted($alarm_date);
    
    $stmt = $pdo->prepare("INSERT INTO customer_alarms 
        (invoice_id, customer_name, subscription_code, mobile, address, product_name, alarm_date, alarm_date_jalali, status, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    
    $result = $stmt->execute([
        1,  // invoice_id تستی
        'مشتری تستی',
        'TEST123',
        '09123456789',
        'تهران',
        'محصول تستی',
        $alarm_date,
        $alarm_date_jalali,
        'پیگیری نشده'
    ]);
    
    if ($result) {
        $alarm_id = $pdo->lastInsertId();
        echo "<br>✅ آلارم با موفقیت ثبت شد!<br>";
        echo "🆔 ID آلارم: {$alarm_id}<br>";
        echo "📅 تاریخ آلارم: {$alarm_date_jalali}<br>";
        
        // خواندن داده ثبت شده
        $verify = $pdo->prepare("SELECT * FROM customer_alarms WHERE id = ?");
        $verify->execute([$alarm_id]);
        $data = $verify->fetch(PDO::FETCH_ASSOC);
        
        echo "<br>📋 داده ثبت شده:<br>";
        echo "<pre>" . print_r($data, true) . "</pre>";
    } else {
        echo "❌ خطا در ثبت<br>";
        print_r($stmt->errorInfo());
    }
    
} catch (Exception $e) {
    echo "❌ خطا: " . $e->getMessage() . "<br>";
    echo "Stack trace:<br><pre>" . $e->getTraceAsString() . "</pre>";
}
?>