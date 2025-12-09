<?php
// send_sms.php

/**
 * تابع ارسال پیامک
 * این تابع را بر اساس API پنل پیامکی خود تنظیم کنید
 */
function send_sms($mobile, $message) {
    // ⚠️ مهم: این قسمت را بر اساس API پنل پیامکی خود تنظیم کنید
    
    // مثال 1: پنل Kavenegar
    /*
    $api_key = "YOUR_API_KEY";
    $sender = "YOUR_SENDER_NUMBER";
    
    $url = "https://api.kavenegar.com/v1/{$api_key}/sms/send.json";
    $data = [
        'sender' => $sender,
        'receptor' => $mobile,
        'message' => $message
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code == 200) {
        error_log("✅ پیامک با موفقیت ارسال شد: {$mobile}");
        return true;
    } else {
        error_log("❌ خطا در ارسال پیامک: {$response}");
        return false;
    }
    */
    
    // مثال 2: پنل Ghasedak
    /*
    $api_key = "YOUR_API_KEY";
    $sender = "YOUR_SENDER_NUMBER";
    
    $url = "https://api.ghasedak.me/v2/sms/send/simple";
    $data = [
        'lineNumber' => $sender,
        'receptor' => $mobile,
        'message' => $message
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'apikey: ' . $api_key
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code == 200) {
        error_log("✅ پیامک با موفقیت ارسال شد: {$mobile}");
        return true;
    } else {
        error_log("❌ خطا در ارسال پیامک: {$response}");
        return false;
    }
    */
    
    // حالت تست (فقط لاگ می‌کند، پیامک ارسال نمی‌شود)
    error_log("📱 [TEST MODE] پیامک به {$mobile}: {$message}");
    
    // در محیط تست، همیشه true برمی‌گرداند
    // در محیط واقعی، این خط را حذف کنید و کد API واقعی را فعال کنید
    return true;
}

/**
 * تابع ارسال پیامک گروهی
 */
function send_bulk_sms($mobiles, $message) {
    $success_count = 0;
    $failed_count = 0;
    
    foreach ($mobiles as $mobile) {
        if (send_sms($mobile, $message)) {
            $success_count++;
        } else {
            $failed_count++;
        }
        
        // تاخیر کوتاه بین ارسال‌ها (جلوگیری از محدودیت API)
        usleep(100000); // 0.1 ثانیه
    }
    
    return [
        'success' => $success_count,
        'failed' => $failed_count
    ];
}

/**
 * تابع ثبت لاگ پیامک در دیتابیس
 */
function log_sms($pdo, $alarm_id, $customer_name, $customer_mobile, $customer_code, $message_text, $message_title, $status) {
    try {
        $stmt = $pdo->prepare("INSERT INTO sms_logs (alarm_id, customer_name, customer_mobile, customer_code, message_text, message_title, status, sent_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$alarm_id, $customer_name, $customer_mobile, $customer_code, $message_text, $message_title, $status]);
        return true;
    } catch (Exception $e) {
        error_log("❌ خطا در ثبت لاگ پیامک: " . $e->getMessage());
        return false;
    }
}
?>