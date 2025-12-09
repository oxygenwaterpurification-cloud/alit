<?php
// send_payment_reminders.php
// اسکریپت ارسال خودکار یادآوری پرداخت‌ها (Cron Job)

require "config.php";
require "send_sms.php";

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

function get_jalali_date_formatted($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

// تنظیمات یادآوری
$reminder_days_before = 3; // چند روز قبل از سررسید یادآوری شود
$max_reminders_per_payment = 3; // حداکثر تعداد یادآوری برای هر پرداخت

error_log("=== شروع اجرای send_payment_reminders.php ===");
error_log("⏰ زمان اجرا: " . date('Y-m-d H:i:s'));

try {
    // دریافت تنظیمات پیامک
    $stmtSmsSettings = $pdo->query("SELECT * FROM sms_settings WHERE is_active = 1");
    $smsSettings = [];
    while ($row = $stmtSmsSettings->fetch(PDO::FETCH_ASSOC)) {
        $smsSettings[$row['message_type']] = $row;
    }
    
    error_log("📱 تنظیمات پیامک فعال: " . count($smsSettings));
    
    // 1️⃣ پیدا کردن پرداخت‌هایی که نزدیک سررسید هستند
    $date_threshold = date('Y-m-d', strtotime("+{$reminder_days_before} days"));
    
    $queryUpcoming = "
        SELECT 
            ip.*,
            si.customer_name,
            si.mobile,
            si.document_number,
            DATEDIFF(ip.payment_date, CURDATE()) as days_until_due,
            (SELECT COUNT(*) FROM payment_reminders WHERE payment_id = ip.id) as reminder_count
        FROM invoice_payments ip
        JOIN sales_invoices si ON ip.invoice_id = si.id
        WHERE 
            ip.payment_type IN ('check', 'installment')
            AND ip.is_received = 0
            AND ip.status != 'paid'
            AND ip.payment_date BETWEEN CURDATE() AND ?
            AND (SELECT COUNT(*) FROM payment_reminders WHERE payment_id = ip.id) < ?
        ORDER BY ip.payment_date ASC
    ";
    
    $stmtUpcoming = $pdo->prepare($queryUpcoming);
    $stmtUpcoming->execute([$date_threshold, $max_reminders_per_payment]);
    $upcomingPayments = $stmtUpcoming->fetchAll(PDO::FETCH_ASSOC);
    
    error_log("🔜 پرداخت‌های نزدیک سررسید: " . count($upcomingPayments));
    
    // 2️⃣ پیدا کردن پرداخت‌های سررسید گذشته
    $queryOverdue = "
        SELECT 
            ip.*,
            si.customer_name,
            si.mobile,
            si.document_number,
            DATEDIFF(CURDATE(), ip.payment_date) as days_overdue,
            (SELECT COUNT(*) FROM payment_reminders WHERE payment_id = ip.id) as reminder_count
        FROM invoice_payments ip
        JOIN sales_invoices si ON ip.invoice_id = si.id
        WHERE 
            ip.payment_type IN ('check', 'installment')
            AND ip.is_received = 0
            AND ip.status != 'paid'
            AND ip.payment_date < CURDATE()
            AND (SELECT COUNT(*) FROM payment_reminders WHERE payment_id = ip.id) < ?
        ORDER BY days_overdue DESC
    ";
    
    $stmtOverdue = $pdo->prepare($queryOverdue);
    $stmtOverdue->execute([$max_reminders_per_payment]);
    $overduePayments = $stmtOverdue->fetchAll(PDO::FETCH_ASSOC);
    
    error_log("⚠️ پرداخت‌های سررسید گذشته: " . count($overduePayments));
    
    $sent_count = 0;
    $failed_count = 0;
    
    // 3️⃣ ارسال یادآوری برای پرداخت‌های نزدیک سررسید
    foreach ($upcomingPayments as $payment) {
        if (empty($payment['mobile'])) {
            error_log("⚠️ پرداخت {$payment['id']} بدون شماره موبایل");
            continue;
        }
        
        // انتخاب متن پیامک مناسب
        $message_type = $payment['payment_type'] === 'check' ? 'check_reminder' : 'installment_reminder';
        
        if (!isset($smsSettings[$message_type]) || empty($smsSettings[$message_type]['message_text'])) {
            error_log("⚠️ متن پیامک برای نوع {$message_type} یافت نشد");
            continue;
        }
        
        $message_template = $smsSettings[$message_type]['message_text'];
        
        // جایگزینی متغیرها
        $replacements = [
            '{customer_name}' => $payment['customer_name'],
            '{amount}' => number_format($payment['amount']),
            '{due_date}' => $payment['payment_date_jalali'],
            '{check_number}' => $payment['check_number'] ?? '',
            '{mobile}' => '09135419309', // شماره فروشگاه
            '{days_remaining}' => $payment['days_until_due']
        ];
        
        $message = str_replace(array_keys($replacements), array_values($replacements), $message_template);
        
        error_log("📤 ارسال یادآوری به {$payment['mobile']} برای پرداخت {$payment['id']}");
        error_log("💬 متن: {$message}");
        
        // ارسال پیامک
        if (send_sms($payment['mobile'], $message)) {
            // ثبت در payment_reminders
            try {
                $stmtLog = $pdo->prepare("
                    INSERT INTO payment_reminders 
                    (payment_id, invoice_id, customer_name, customer_mobile, payment_type, amount, 
                     due_date, due_date_jalali, reminder_sent, reminder_sent_at, sms_status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), 'sent', NOW())
                ");
                $stmtLog->execute([
                    $payment['id'],
                    $payment['invoice_id'],
                    $payment['customer_name'],
                    $payment['mobile'],
                    $payment['payment_type'],
                    $payment['amount'],
                    $payment['payment_date'],
                    $payment['payment_date_jalali']
                ]);
                
                $sent_count++;
                error_log("✅ یادآوری ثبت شد برای پرداخت {$payment['id']}");
            } catch (Exception $e) {
                error_log("❌ خطا در ثبت یادآوری: " . $e->getMessage());
                $failed_count++;
            }
        } else {
            $failed_count++;
            error_log("❌ خطا در ارسال پیامک به {$payment['mobile']}");
            
            // ثبت شکست ارسال
            try {
                $stmtLog = $pdo->prepare("
                    INSERT INTO payment_reminders 
                    (payment_id, invoice_id, customer_name, customer_mobile, payment_type, amount, 
                     due_date, due_date_jalali, reminder_sent, sms_status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'failed', NOW())
                ");
                $stmtLog->execute([
                    $payment['id'],
                    $payment['invoice_id'],
                    $payment['customer_name'],
                    $payment['mobile'],
                    $payment['payment_type'],
                    $payment['amount'],
                    $payment['payment_date'],
                    $payment['payment_date_jalali']
                ]);
            } catch (Exception $e) {
                error_log("❌ خطا در ثبت شکست: " . $e->getMessage());
            }
        }
        
        // تاخیر کوتاه بین ارسال‌ها (جلوگیری از محدودیت API)
        usleep(200000); // 0.2 ثانیه
    }
    
    // 4️⃣ ارسال یادآوری برای پرداخت‌های سررسید گذشته
    foreach ($overduePayments as $payment) {
        if (empty($payment['mobile'])) {
            error_log("⚠️ پرداخت {$payment['id']} بدون شماره موبایل");
            continue;
        }
        
        // متن پیامک سررسید گذشته
        $message_type = 'payment_overdue';
        
        if (!isset($smsSettings[$message_type]) || empty($smsSettings[$message_type]['message_text'])) {
            error_log("⚠️ متن پیامک برای نوع {$message_type} یافت نشد");
            continue;
        }
        
        $message_template = $smsSettings[$message_type]['message_text'];
        
        $replacements = [
            '{customer_name}' => $payment['customer_name'],
            '{amount}' => number_format($payment['amount']),
            '{due_date}' => $payment['payment_date_jalali'],
            '{check_number}' => $payment['check_number'] ?? '',
            '{mobile}' => '09135419309',
            '{days_overdue}' => $payment['days_overdue']
        ];
        
        $message = str_replace(array_keys($replacements), array_values($replacements), $message_template);
        
        error_log("⚠️ ارسال هشدار سررسید گذشته به {$payment['mobile']} برای پرداخت {$payment['id']}");
        error_log("💬 متن: {$message}");
        
        if (send_sms($payment['mobile'], $message)) {
            try {
                $stmtLog = $pdo->prepare("
                    INSERT INTO payment_reminders 
                    (payment_id, invoice_id, customer_name, customer_mobile, payment_type, amount, 
                     due_date, due_date_jalali, reminder_sent, reminder_sent_at, sms_status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), 'sent_overdue', NOW())
                ");
                $stmtLog->execute([
                    $payment['id'],
                    $payment['invoice_id'],
                    $payment['customer_name'],
                    $payment['mobile'],
                    $payment['payment_type'],
                    $payment['amount'],
                    $payment['payment_date'],
                    $payment['payment_date_jalali']
                ]);
                
                // بروزرسانی وضعیت پرداخت به سررسید گذشته
                $stmtUpdateStatus = $pdo->prepare("UPDATE invoice_payments SET status = 'overdue' WHERE id = ?");
                $stmtUpdateStatus->execute([$payment['id']]);
                
                $sent_count++;
                error_log("✅ هشدار سررسید گذشته ثبت شد برای پرداخت {$payment['id']}");
            } catch (Exception $e) {
                error_log("❌ خطا در ثبت هشدار: " . $e->getMessage());
                $failed_count++;
            }
        } else {
            $failed_count++;
            error_log("❌ خطا در ارسال هشدار به {$payment['mobile']}");
        }
        
        usleep(200000);
    }
    
    // 5️⃣ خلاصه اجرا
    $summary = [
        'execution_time' => date('Y-m-d H:i:s'),
        'upcoming_payments_found' => count($upcomingPayments),
        'overdue_payments_found' => count($overduePayments),
        'total_reminders_sent' => $sent_count,
        'total_failed' => $failed_count
    ];
    
    error_log("=== خلاصه اجرا ===");
    error_log("⏰ زمان: {$summary['execution_time']}");
    error_log("🔜 نزدیک سررسید: {$summary['upcoming_payments_found']}");
    error_log("⚠️ سررسید گذشته: {$summary['overdue_payments_found']}");
    error_log("✅ ارسال موفق: {$summary['total_reminders_sent']}");
    error_log("❌ ارسال ناموفق: {$summary['total_failed']}");
    error_log("=== پایان اجرا ===");
    
    // ذخیره خلاصه در فایل لاگ جداگانه
    $log_file = __DIR__ . '/logs/payment_reminders_' . date('Y-m-d') . '.log';
    $log_dir = dirname($log_file);
    
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    file_put_contents(
        $log_file, 
        date('[Y-m-d H:i:s] ') . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n", 
        FILE_APPEND
    );
    
    // اگر از مرورگر اجرا شود، نمایش نتیجه
    if (php_sapi_name() !== 'cli') {
        echo "<html dir='rtl'>";
        echo "<head><meta charset='UTF-8'><style>
            body { font-family: Tahoma; padding: 2rem; background: #f0fdf4; }
            .summary { background: white; padding: 2rem; border-radius: 1rem; box-shadow: 0 4px 12px rgba(0,0,0,0.1); max-width: 600px; margin: 0 auto; }
            h1 { color: #059669; margin-bottom: 1.5rem; }
            .stat { padding: 0.75rem; margin: 0.5rem 0; border-radius: 0.5rem; display: flex; justify-content: space-between; }
            .stat.success { background: #d1fae5; color: #065f46; }
            .stat.warning { background: #fef3c7; color: #92400e; }
            .stat.error { background: #fee2e2; color: #991b1b; }
            .stat.info { background: #dbeafe; color: #1e40af; }
            strong { font-weight: 900; }
        </style></head>";
        echo "<body><div class='summary'>";
        echo "<h1>📊 گزارش ارسال یادآوری پرداخت‌ها</h1>";
        echo "<div class='stat info'><span>⏰ زمان اجرا:</span><strong>{$summary['execution_time']}</strong></div>";
        echo "<div class='stat info'><span>🔜 نزدیک سررسید:</span><strong>{$summary['upcoming_payments_found']}</strong></div>";
        echo "<div class='stat warning'><span>⚠️ سررسید گذشته:</span><strong>{$summary['overdue_payments_found']}</strong></div>";
        echo "<div class='stat success'><span>✅ ارسال موفق:</span><strong>{$summary['total_reminders_sent']}</strong></div>";
        echo "<div class='stat error'><span>❌ ارسال ناموفق:</span><strong>{$summary['total_failed']}</strong></div>";
        echo "</div></body></html>";
    }
    
} catch (Exception $e) {
    error_log("❌ خطای کلی در اجرای اسکریپت: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    if (php_sapi_name() !== 'cli') {
        echo "<html dir='rtl'><body style='font-family: Tahoma; padding: 2rem; background: #fee2e2;'>";
        echo "<div style='background: white; padding: 2rem; border-radius: 1rem; max-width: 600px; margin: 0 auto;'>";
        echo "<h1 style='color: #dc2626;'>❌ خطا در اجرای اسکریپت</h1>";
        echo "<p style='color: #991b1b; font-weight: 600;'>" . htmlspecialchars($e->getMessage()) . "</p>";
        echo "</div></body></html>";
    }
}

error_log("=== پایان send_payment_reminders.php ===");
?>