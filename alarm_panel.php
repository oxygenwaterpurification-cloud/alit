<?php
// alarm_panel.php - پنل آلارم پیشرفته
session_start();
require "config.php";
require "send_sms.php";

// بررسی دسترسی ادمین
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// تابع تبدیل تاریخ میلادی به شمسی
function gregorianToJalali($g_y, $g_m, $g_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $gy = $g_y - 1600;
    $gm = $g_m - 1;
    $gd = $g_d - 1;
    
    $g_day_no = 365 * $gy + floor(($gy + 3) / 4) - floor(($gy + 99) / 100) + floor(($gy + 399) / 400);
    
    for ($i = 0; $i < $gm; ++$i)
        $g_day_no += $g_days_in_month[$i];
    if ($gm > 1 && (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)))
        $g_day_no++;
    $g_day_no += $gd;
    
    $j_day_no = $g_day_no - 79;
    
    $j_np = floor($j_day_no / 12053);
    $j_day_no = $j_day_no % 12053;
    
    $jy = 979 + 33 * $j_np + 4 * floor($j_day_no / 1461);
    
    $j_day_no %= 1461;
    
    if ($j_day_no >= 366) {
        $jy += floor(($j_day_no - 1) / 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }
    
    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i)
        $j_day_no -= $j_days_in_month[$i];
    $jm = $i + 1;
    $jd = $j_day_no + 1;
    
    return array($jy, $jm, $jd);
}

function getCurrentJalaliDate() {
    $g = explode('-', date('Y-m-d'));
    $j = gregorianToJalali($g[0], $g[1], $g[2]);
    return sprintf('%04d/%02d/%02d', $j[0], $j[1], $j[2]);
}

function getCurrentJalaliDateTime() {
    $g = explode('-', date('Y-m-d'));
    $j = gregorianToJalali($g[0], $g[1], $g[2]);
    return sprintf('%04d/%02d/%02d %s', $j[0], $j[1], $j[2], date('H:i'));
}

// تابع تبدیل شمسی به میلادی
function jalaliToGregorian($j_y, $j_m, $j_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;
    
    $j_day_no = 365 * $jy + floor($jy / 33) * 8 + floor(($jy % 33 + 3) / 4);
    for ($i = 0; $i < $jm; ++$i)
        $j_day_no += $j_days_in_month[$i];
    
    $j_day_no += $jd;
    
    $g_day_no = $j_day_no + 79;
    
    $gy = 1600 + 400 * floor($g_day_no / 146097);
    $g_day_no = $g_day_no % 146097;
    
    $leap = true;
    if ($g_day_no >= 36525) {
        $g_day_no--;
        $gy += 100 * floor($g_day_no / 36524);
        $g_day_no = $g_day_no % 36524;
        
        if ($g_day_no >= 365)
            $g_day_no++;
        $leap = false;
    }
    
    $gy += 4 * floor($g_day_no / 1461);
    $g_day_no %= 1461;
    
    if ($g_day_no >= 366) {
        $leap = false;
        
        $g_day_no--;
        $gy += floor($g_day_no / 365);
        $g_day_no = $g_day_no % 365;
    }
    
    for ($i = 0; $g_day_no >= $g_days_in_month[$i] + ($i == 1 && $leap); $i++)
        $g_day_no -= $g_days_in_month[$i] + ($i == 1 && $leap);
    $gm = $i + 1;
    $gd = $g_day_no + 1;
    
    return array($gy, $gm, $gd);
}

// ایجاد جداول مورد نیاز
try {
    // جدول آلارم‌ها
    $pdo->exec("CREATE TABLE IF NOT EXISTS `alarms` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        message_text TEXT NOT NULL,
        message_template_id INT NULL,
        send_type ENUM('immediate', 'scheduled') DEFAULT 'immediate',
        scheduled_date VARCHAR(10) NULL,
        scheduled_time VARCHAR(5) NULL,
        target_type ENUM('all', 'filtered', 'selected') DEFAULT 'all',
        phone_target ENUM('mobile1', 'mobile2', 'both') DEFAULT 'mobile1',
        filters JSON NULL,
        selected_customers JSON NULL,
        total_recipients INT DEFAULT 0,
        sent_count INT DEFAULT 0,
        failed_count INT DEFAULT 0,
        status ENUM('draft', 'pending', 'sending', 'completed', 'cancelled') DEFAULT 'draft',
        created_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        sent_at TIMESTAMP NULL,
        completed_at TIMESTAMP NULL,
        INDEX idx_status (status),
        INDEX idx_scheduled (scheduled_date, scheduled_time),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // جدول لاگ ارسال پیامک‌ها
    $pdo->exec("CREATE TABLE IF NOT EXISTS `alarm_logs` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        alarm_id INT NOT NULL,
        customer_id INT NULL,
        customer_name VARCHAR(255),
        customer_mobile VARCHAR(20),
        message_text TEXT,
        status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
        error_message TEXT NULL,
        sent_at TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_alarm (alarm_id),
        INDEX idx_status (status),
        INDEX idx_customer (customer_id),
        FOREIGN KEY (alarm_id) REFERENCES alarms(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
} catch (Exception $e) {
    // جداول قبلاً ایجاد شده‌اند
}

// تابع جایگزینی متغیرها در متن پیامک
function replaceMessageVariables($message, $customer) {
    $gender = ($customer['gender'] ?? 'male') === 'female' ? 'خانم' : 'آقا';
    
    $replacements = [
        '{gender}' => $gender,
        '{customer_name}' => $customer['full_name'] ?? '',
        '{product_name}' => $customer['device_name'] ?? '',
        '{mobile}' => $customer['mobile'] ?? '',
        '{subscription_code}' => $customer['subscription_code'] ?? '',
        '{alarm_date}' => getCurrentJalaliDate(),
        '{neighborhood}' => $customer['neighborhood'] ?? '',
        '{brand}' => $customer['brand_name'] ?? '',
        '{group}' => $customer['group_name'] ?? '',
    ];
    
    return str_replace(array_keys($replacements), array_values($replacements), $message);
}

// تابع اضافه کردن "لغو11" به انتهای پیامک
function addCancelSuffix($message) {
    $message = trim($message);
    if (strpos($message, 'لغو11') === false) {
        $message .= "\n\nلغو11";
    }
    return $message;
}

// AJAX: دریافت مشتریان با فیلتر
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    switch ($_POST['action']) {
        case 'get_filtered_customers':
            try {
                $where = ["1=1"];
                $params = [];
                
                // فیلتر گروه
                if (!empty($_POST['group_id'])) {
                    $where[] = "c.group_id = ?";
                    $params[] = (int)$_POST['group_id'];
                }
                
                // فیلتر دستگاه
                if (!empty($_POST['device_id'])) {
                    $where[] = "c.device_id = ?";
                    $params[] = (int)$_POST['device_id'];
                }
                
                // فیلتر مارک
                if (!empty($_POST['brand_id'])) {
                    $where[] = "c.brand_id = ?";
                    $params[] = (int)$_POST['brand_id'];
                }
                
                // فیلتر محله
                if (!empty($_POST['neighborhood'])) {
                    $where[] = "c.neighborhood LIKE ?";
                    $params[] = '%' . $_POST['neighborhood'] . '%';
                }
                
                // فیلتر تاریخ ثبت‌نام
                if (!empty($_POST['reg_date_from'])) {
                    $where[] = "c.registration_date_jalali >= ?";
                    $params[] = $_POST['reg_date_from'];
                }
                if (!empty($_POST['reg_date_to'])) {
                    $where[] = "c.registration_date_jalali <= ?";
                    $params[] = $_POST['reg_date_to'];
                }
                
                // فیلتر تاریخ خرید
                if (!empty($_POST['purchase_date_from'])) {
                    $where[] = "c.purchase_date_jalali >= ?";
                    $params[] = $_POST['purchase_date_from'];
                }
                if (!empty($_POST['purchase_date_to'])) {
                    $where[] = "c.purchase_date_jalali <= ?";
                    $params[] = $_POST['purchase_date_to'];
                }
                
                // فیلتر داشتن موبایل 2
                if (!empty($_POST['has_mobile2'])) {
                    $where[] = "c.phone2 IS NOT NULL AND c.phone2 != ''";
                }
                
                $whereClause = implode(' AND ', $where);
                
                $stmt = $pdo->prepare("
                    SELECT c.id, c.full_name, c.gender, c.mobile, c.phone2, c.subscription_code,
                           c.neighborhood, c.address,
                           d.name as device_name, b.name as brand_name, g.name as group_name
                    FROM customers c
                    LEFT JOIN devices d ON c.device_id = d.id
                    LEFT JOIN brands b ON c.brand_id = b.id
                    LEFT JOIN customer_groups g ON c.group_id = g.id
                    WHERE $whereClause
                    ORDER BY c.full_name ASC
                ");
                $stmt->execute($params);
                $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo json_encode(['success' => true, 'customers' => $customers, 'count' => count($customers)]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'search_customers':
            try {
                $search = trim($_POST['search'] ?? '');
                if (strlen($search) < 2) {
                    echo json_encode(['success' => true, 'customers' => []]);
                    exit;
                }
                
                $stmt = $pdo->prepare("
                    SELECT c.id, c.full_name, c.gender, c.mobile, c.phone2, c.subscription_code,
                           c.neighborhood, c.address,
                           d.name as device_name, b.name as brand_name, g.name as group_name
                    FROM customers c
                    LEFT JOIN devices d ON c.device_id = d.id
                    LEFT JOIN brands b ON c.brand_id = b.id
                    LEFT JOIN customer_groups g ON c.group_id = g.id
                    WHERE c.full_name LIKE ? OR c.mobile LIKE ? OR c.subscription_code LIKE ?
                    ORDER BY c.full_name ASC
                    LIMIT 50
                ");
                $searchTerm = '%' . $search . '%';
                $stmt->execute([$searchTerm, $searchTerm, $searchTerm]);
                $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo json_encode(['success' => true, 'customers' => $customers]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'get_template':
            try {
                $template_id = (int)($_POST['template_id'] ?? 0);
                $stmt = $pdo->prepare("SELECT * FROM sms_settings WHERE id = ?");
                $stmt->execute([$template_id]);
                $template = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($template) {
                    echo json_encode(['success' => true, 'template' => $template]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'قالب یافت نشد']);
                }
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'preview_message':
            try {
                $message = $_POST['message'] ?? '';
                $customer_id = (int)($_POST['customer_id'] ?? 0);
                
                if ($customer_id > 0) {
                    $stmt = $pdo->prepare("
                        SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name
                        FROM customers c
                        LEFT JOIN devices d ON c.device_id = d.id
                        LEFT JOIN brands b ON c.brand_id = b.id
                        LEFT JOIN customer_groups g ON c.group_id = g.id
                        WHERE c.id = ?
                    ");
                    $stmt->execute([$customer_id]);
                    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($customer) {
                        $message = replaceMessageVariables($message, $customer);
                    }
                }
                
                $message = addCancelSuffix($message);
                echo json_encode(['success' => true, 'preview' => $message]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'send_alarm':
            try {
                $title = trim($_POST['title'] ?? '');
                $message_text = trim($_POST['message_text'] ?? '');
                $template_id = (int)($_POST['template_id'] ?? 0) ?: null;
                $send_type = $_POST['send_type'] ?? 'immediate';
                $scheduled_date = trim($_POST['scheduled_date'] ?? '');
                $scheduled_time = trim($_POST['scheduled_time'] ?? '');
                $target_type = $_POST['target_type'] ?? 'all';
                $phone_target = $_POST['phone_target'] ?? 'mobile1';
                $selected_customers = json_decode($_POST['selected_customers'] ?? '[]', true);
                $filters = json_decode($_POST['filters'] ?? '{}', true);
                
                if (empty($title)) {
                    throw new Exception('عنوان آلارم را وارد کنید');
                }
                
                if (empty($message_text)) {
                    throw new Exception('متن پیامک را وارد کنید');
                }
                
                // دریافت لیست مشتریان
                $customers = [];
                
                if ($target_type === 'selected') {
                    if (empty($selected_customers)) {
                        throw new Exception('حداقل یک مشتری انتخاب کنید');
                    }
                    
                    $placeholders = implode(',', array_fill(0, count($selected_customers), '?'));
                    $stmt = $pdo->prepare("
                        SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name
                        FROM customers c
                        LEFT JOIN devices d ON c.device_id = d.id
                        LEFT JOIN brands b ON c.brand_id = b.id
                        LEFT JOIN customer_groups g ON c.group_id = g.id
                        WHERE c.id IN ($placeholders)
                    ");
                    $stmt->execute($selected_customers);
                    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                } elseif ($target_type === 'filtered') {
                    $where = ["1=1"];
                    $params = [];
                    
                    if (!empty($filters['group_id'])) {
                        $where[] = "c.group_id = ?";
                        $params[] = (int)$filters['group_id'];
                    }
                    if (!empty($filters['device_id'])) {
                        $where[] = "c.device_id = ?";
                        $params[] = (int)$filters['device_id'];
                    }
                    if (!empty($filters['brand_id'])) {
                        $where[] = "c.brand_id = ?";
                        $params[] = (int)$filters['brand_id'];
                    }
                    if (!empty($filters['neighborhood'])) {
                        $where[] = "c.neighborhood LIKE ?";
                        $params[] = '%' . $filters['neighborhood'] . '%';
                    }
                    if (!empty($filters['reg_date_from'])) {
                        $where[] = "c.registration_date_jalali >= ?";
                        $params[] = $filters['reg_date_from'];
                    }
                    if (!empty($filters['reg_date_to'])) {
                        $where[] = "c.registration_date_jalali <= ?";
                        $params[] = $filters['reg_date_to'];
                    }
                    if (!empty($filters['purchase_date_from'])) {
                        $where[] = "c.purchase_date_jalali >= ?";
                        $params[] = $filters['purchase_date_from'];
                    }
                    if (!empty($filters['purchase_date_to'])) {
                        $where[] = "c.purchase_date_jalali <= ?";
                        $params[] = $filters['purchase_date_to'];
                    }
                    
                    $whereClause = implode(' AND ', $where);
                    $stmt = $pdo->prepare("
                        SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name
                        FROM customers c
                        LEFT JOIN devices d ON c.device_id = d.id
                        LEFT JOIN brands b ON c.brand_id = b.id
                        LEFT JOIN customer_groups g ON c.group_id = g.id
                        WHERE $whereClause
                    ");
                    $stmt->execute($params);
                    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                } else {
                    // همه مشتریان
                    $stmt = $pdo->query("
                        SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name
                        FROM customers c
                        LEFT JOIN devices d ON c.device_id = d.id
                        LEFT JOIN brands b ON c.brand_id = b.id
                        LEFT JOIN customer_groups g ON c.group_id = g.id
                    ");
                    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
                
                if (empty($customers)) {
                    throw new Exception('هیچ مشتری‌ای یافت نشد');
                }
                
                // محاسبه تعداد گیرندگان
                $total_recipients = 0;
                foreach ($customers as $customer) {
                    if ($phone_target === 'mobile1' && !empty($customer['mobile'])) {
                        $total_recipients++;
                    } elseif ($phone_target === 'mobile2' && !empty($customer['phone2'])) {
                        $total_recipients++;
                    } elseif ($phone_target === 'both') {
                        if (!empty($customer['mobile'])) $total_recipients++;
                        if (!empty($customer['phone2'])) $total_recipients++;
                    }
                }
                
                if ($total_recipients === 0) {
                    throw new Exception('هیچ شماره موبایل معتبری یافت نشد');
                }
                
                // ذخیره آلارم
                $status = ($send_type === 'scheduled') ? 'pending' : 'sending';
                
                $stmt = $pdo->prepare("
                    INSERT INTO alarms (title, message_text, message_template_id, send_type, 
                                       scheduled_date, scheduled_time, target_type, phone_target,
                                       filters, selected_customers, total_recipients, status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $title,
                    $message_text,
                    $template_id,
                    $send_type,
                    $scheduled_date ?: null,
                    $scheduled_time ?: null,
                    $target_type,
                    $phone_target,
                    json_encode($filters),
                    json_encode($selected_customers),
                    $total_recipients,
                    $status,
                    $_SESSION['user_id'] ?? null
                ]);
                
                $alarm_id = $pdo->lastInsertId();
                
                // اگر ارسال فوری است
                if ($send_type === 'immediate') {
                    $sent_count = 0;
                    $failed_count = 0;
                    
                    foreach ($customers as $customer) {
                        $personalizedMessage = replaceMessageVariables($message_text, $customer);
                        $finalMessage = addCancelSuffix($personalizedMessage);
                        
                        $phones = [];
                        if ($phone_target === 'mobile1' && !empty($customer['mobile'])) {
                            $phones[] = $customer['mobile'];
                        } elseif ($phone_target === 'mobile2' && !empty($customer['phone2'])) {
                            $phones[] = $customer['phone2'];
                        } elseif ($phone_target === 'both') {
                            if (!empty($customer['mobile'])) $phones[] = $customer['mobile'];
                            if (!empty($customer['phone2'])) $phones[] = $customer['phone2'];
                        }
                        
                        foreach ($phones as $phone) {
                            $result = send_sms($phone, $finalMessage);
                            
                            // ثبت لاگ
                            $logStmt = $pdo->prepare("
                                INSERT INTO alarm_logs (alarm_id, customer_id, customer_name, customer_mobile, message_text, status, sent_at)
                                VALUES (?, ?, ?, ?, ?, ?, NOW())
                            ");
                            $logStmt->execute([
                                $alarm_id,
                                $customer['id'],
                                $customer['full_name'],
                                $phone,
                                $finalMessage,
                                $result ? 'sent' : 'failed'
                            ]);
                            
                            if ($result) {
                                $sent_count++;
                            } else {
                                $failed_count++;
                            }
                            
                            // تأخیر بین ارسال‌ها
                            usleep(100000); // 0.1 ثانیه
                        }
                    }
                    
                    // بروزرسانی آلارم
                    $stmt = $pdo->prepare("
                        UPDATE alarms SET sent_count = ?, failed_count = ?, status = 'completed', 
                                         sent_at = NOW(), completed_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$sent_count, $failed_count, $alarm_id]);
                    
                    echo json_encode([
                        'success' => true,
                        'message' => "ارسال تکمیل شد",
                        'sent' => $sent_count,
                        'failed' => $failed_count,
                        'total' => $total_recipients
                    ]);
                } else {
                    // ارسال زمان‌بندی شده
                    // ذخیره لاگ‌های pending
                    foreach ($customers as $customer) {
                        $personalizedMessage = replaceMessageVariables($message_text, $customer);
                        $finalMessage = addCancelSuffix($personalizedMessage);
                        
                        $phones = [];
                        if ($phone_target === 'mobile1' && !empty($customer['mobile'])) {
                            $phones[] = $customer['mobile'];
                        } elseif ($phone_target === 'mobile2' && !empty($customer['phone2'])) {
                            $phones[] = $customer['phone2'];
                        } elseif ($phone_target === 'both') {
                            if (!empty($customer['mobile'])) $phones[] = $customer['mobile'];
                            if (!empty($customer['phone2'])) $phones[] = $customer['phone2'];
                        }
                        
                        foreach ($phones as $phone) {
                            $logStmt = $pdo->prepare("
                                INSERT INTO alarm_logs (alarm_id, customer_id, customer_name, customer_mobile, message_text, status)
                                VALUES (?, ?, ?, ?, ?, 'pending')
                            ");
                            $logStmt->execute([
                                $alarm_id,
                                $customer['id'],
                                $customer['full_name'],
                                $phone,
                                $finalMessage
                            ]);
                        }
                    }
                    
                    echo json_encode([
                        'success' => true,
                        'message' => "آلارم برای تاریخ {$scheduled_date} ساعت {$scheduled_time} زمان‌بندی شد",
                        'alarm_id' => $alarm_id,
                        'total' => $total_recipients
                    ]);
                }
                
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'cancel_alarm':
            try {
                $alarm_id = (int)($_POST['alarm_id'] ?? 0);
                
                $stmt = $pdo->prepare("UPDATE alarms SET status = 'cancelled' WHERE id = ? AND status = 'pending'");
                $stmt->execute([$alarm_id]);
                
                if ($stmt->rowCount() > 0) {
                    echo json_encode(['success' => true, 'message' => 'آلارم لغو شد']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'آلارم قابل لغو نیست']);
                }
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'get_alarm_logs':
            try {
                $alarm_id = (int)($_POST['alarm_id'] ?? 0);
                
                $stmt = $pdo->prepare("
                    SELECT * FROM alarm_logs 
                    WHERE alarm_id = ? 
                    ORDER BY id DESC
                ");
                $stmt->execute([$alarm_id]);
                $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo json_encode(['success' => true, 'logs' => $logs]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'delete_alarm':
            try {
                $alarm_id = (int)($_POST['alarm_id'] ?? 0);
                
                $stmt = $pdo->prepare("DELETE FROM alarms WHERE id = ?");
                $stmt->execute([$alarm_id]);
                
                echo json_encode(['success' => true, 'message' => 'آلارم حذف شد']);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'resend_failed':
            try {
                $alarm_id = (int)($_POST['alarm_id'] ?? 0);
                
                $stmt = $pdo->prepare("
                    SELECT * FROM alarm_logs 
                    WHERE alarm_id = ? AND status = 'failed'
                ");
                $stmt->execute([$alarm_id]);
                $failed_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $resent = 0;
                $still_failed = 0;
                
                foreach ($failed_logs as $log) {
                    $result = send_sms($log['customer_mobile'], $log['message_text']);
                    
                    if ($result) {
                        $updateStmt = $pdo->prepare("
                            UPDATE alarm_logs SET status = 'sent', sent_at = NOW() WHERE id = ?
                        ");
                        $updateStmt->execute([$log['id']]);
                        $resent++;
                    } else {
                        $still_failed++;
                    }
                    
                    usleep(100000);
                }
                
                // بروزرسانی آمار آلارم
                $stmt = $pdo->prepare("
                    UPDATE alarms SET 
                        sent_count = sent_count + ?,
                        failed_count = failed_count - ?
                    WHERE id = ?
                ");
                $stmt->execute([$resent, $resent, $alarm_id]);
                
                echo json_encode([
                    'success' => true,
                    'message' => "ارسال مجدد: $resent موفق، $still_failed ناموفق"
                ]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
    }
}

// دریافت داده‌های مورد نیاز
$templates = $pdo->query("SELECT * FROM sms_settings WHERE is_active = 1 ORDER BY message_title")->fetchAll(PDO::FETCH_ASSOC);
$groups = $pdo->query("SELECT * FROM customer_groups ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$devices = $pdo->query("SELECT * FROM devices ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$brands = $pdo->query("SELECT * FROM brands ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// دریافت محله‌های یکتا
$neighborhoods = $pdo->query("SELECT DISTINCT neighborhood FROM customers WHERE neighborhood IS NOT NULL AND neighborhood != '' ORDER BY neighborhood")->fetchAll(PDO::FETCH_COLUMN);

// دریافت آلارم‌های اخیر
$recent_alarms = $pdo->query("
    SELECT a.*, 
           (SELECT COUNT(*) FROM alarm_logs WHERE alarm_id = a.id AND status = 'sent') as actual_sent,
           (SELECT COUNT(*) FROM alarm_logs WHERE alarm_id = a.id AND status = 'failed') as actual_failed
    FROM alarms a 
    ORDER BY a.created_at DESC 
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

// آمار کلی
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total_alarms,
        SUM(sent_count) as total_sent,
        SUM(failed_count) as total_failed,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_alarms,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_alarms
    FROM alarms
")->fetch(PDO::FETCH_ASSOC);

$total_customers = $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>پنل آلارم پیشرفته</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800;900&display=swap');

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    padding: 1rem;
}

.container {
    max-width: 1600px;
    margin: 0 auto;
}

/* Header */
.header {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 2rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.header h1 {
    font-size: 2.5rem;
    font-weight: 900;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    text-align: center;
    margin-bottom: 1.5rem;
}

/* Stats Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 1rem;
}

.stat-card {
    background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    border-radius: 1rem;
    padding: 1.25rem;
    text-align: center;
    border: 2px solid transparent;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
    border-color: #667eea;
}

.stat-card.primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
.stat-card.success { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; }
.stat-card.warning { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; }
.stat-card.danger { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white; }
.stat-card.info { background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); color: white; }

.stat-number {
    font-size: 2rem;
    font-weight: 900;
    display: block;
}

.stat-label {
    font-size: 0.85rem;
    font-weight: 600;
    opacity: 0.9;
}

/* Main Grid */
.main-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 2rem;
}

@media (max-width: 1200px) {
    .main-grid {
        grid-template-columns: 1fr;
    }
}

/* Cards */
.card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
    margin-bottom: 2rem;
}

.card-title {
    font-size: 1.25rem;
    font-weight: 800;
    color: #1e293b;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid #e2e8f0;
}

.card-title i {
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 0.75rem;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Form Elements */
.form-group {
    margin-bottom: 1.25rem;
}

.form-label {
    display: block;
    font-weight: 700;
    color: #374151;
    margin-bottom: 0.5rem;
    font-size: 0.95rem;
}

.form-input, .form-select, .form-textarea {
    width: 100%;
    padding: 0.875rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-family: 'Vazirmatn', sans-serif;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: white;
}

.form-input:focus, .form-select:focus, .form-textarea:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
    outline: none;
}

.form-textarea {
    min-height: 150px;
    resize: vertical;
    line-height: 1.8;
}

/* Radio & Checkbox Groups */
.radio-group, .checkbox-group {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.radio-item, .checkbox-item {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem 1.25rem;
    background: #f8fafc;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    cursor: pointer;
    transition: all 0.3s ease;
    font-weight: 600;
}

.radio-item:hover, .checkbox-item:hover {
    border-color: #667eea;
    background: #f0f4ff;
}

.radio-item input:checked + span,
.checkbox-item input:checked + span {
    color: #667eea;
}

.radio-item:has(input:checked),
.checkbox-item:has(input:checked) {
    border-color: #667eea;
    background: linear-gradient(135deg, #f0f4ff 0%, #e8ecff 100%);
}

.radio-item input, .checkbox-item input {
    width: 18px;
    height: 18px;
    accent-color: #667eea;
}

/* Buttons */
.btn {
    padding: 0.875rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    font-family: 'Vazirmatn', sans-serif;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(102, 126, 234, 0.5);
}

.btn-success {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4);
}

.btn-success:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.5);
}

.btn-danger {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    box-shadow: 0 4px 15px rgba(239, 68, 68, 0.4);
}

.btn-warning {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
}

.btn-secondary {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
}

.btn-sm {
    padding: 0.5rem 1rem;
    font-size: 0.85rem;
}

.btn-block {
    width: 100%;
}

/* Filter Section */
.filter-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1rem;
}

/* Customer Selection */
.customer-search-box {
    position: relative;
}

.search-results {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: white;
    border: 2px solid #e2e8f0;
    border-top: none;
    border-radius: 0 0 0.75rem 0.75rem;
    max-height: 300px;
    overflow-y: auto;
    z-index: 100;
    display: none;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
}

.search-results.show {
    display: block;
}

.search-result-item {
    padding: 0.875rem 1rem;
    border-bottom: 1px solid #f1f5f9;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.search-result-item:hover {
    background: #f0f4ff;
}

.search-result-item:last-child {
    border-bottom: none;
}

.customer-info {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.customer-name {
    font-weight: 700;
    color: #1e293b;
}

.customer-details {
    font-size: 0.8rem;
    color: #64748b;
}

/* Selected Customers */
.selected-customers {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-top: 1rem;
    min-height: 50px;
    padding: 1rem;
    background: #f8fafc;
    border-radius: 0.75rem;
    border: 2px dashed #cbd5e1;
}

.selected-customer-tag {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 1rem;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 2rem;
    font-size: 0.85rem;
    font-weight: 600;
}

.selected-customer-tag .remove-btn {
    width: 20px;
    height: 20px;
    background: rgba(255, 255, 255, 0.3);
    border: none;
    border-radius: 50%;
    color: white;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    transition: all 0.2s ease;
}

.selected-customer-tag .remove-btn:hover {
    background: rgba(255, 255, 255, 0.5);
}

/* Preview Box */
.preview-box {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-top: 1rem;
}

.preview-box h4 {
    font-weight: 800;
    color: #92400e;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.preview-content {
    background: white;
    border-radius: 0.75rem;
    padding: 1rem;
    white-space: pre-wrap;
    line-height: 1.8;
    font-size: 0.95rem;
    color: #1e293b;
    border: 1px solid #fbbf24;
}

/* Alarms Table */
.alarms-table {
    width: 100%;
    border-collapse: collapse;
}

.alarms-table th {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 1rem 0.75rem;
    text-align: right;
    font-weight: 700;
    font-size: 0.9rem;
}

.alarms-table th:first-child {
    border-radius: 0.75rem 0 0 0;
}

.alarms-table th:last-child {
    border-radius: 0 0.75rem 0 0;
}

.alarms-table td {
    padding: 0.875rem 0.75rem;
    border-bottom: 1px solid #e2e8f0;
    font-size: 0.9rem;
}

.alarms-table tr:hover {
    background: #f8fafc;
}

/* Status Badges */
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.35rem 0.75rem;
    border-radius: 2rem;
    font-size: 0.8rem;
    font-weight: 700;
}

.status-badge.pending {
    background: #fef3c7;
    color: #92400e;
}

.status-badge.sending {
    background: #dbeafe;
    color: #1e40af;
}

.status-badge.completed {
    background: #d1fae5;
    color: #065f46;
}

.status-badge.cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.status-badge.draft {
    background: #f1f5f9;
    color: #475569;
}

/* Counter Badge */
.counter-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 28px;
    height: 28px;
    padding: 0 0.5rem;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 2rem;
    font-size: 0.85rem;
    font-weight: 700;
}

/* Modal */
.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(5px);
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    width: 90%;
    max-width: 800px;
    max-height: 85vh;
    overflow-y: auto;
    box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
    animation: modalSlideIn 0.3s ease;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid #e2e8f0;
}

.modal-title {
    font-size: 1.5rem;
    font-weight: 800;
    color: #1e293b;
}

.modal-close {
    width: 40px;
    height: 40px;
    background: #f1f5f9;
    border: none;
    border-radius: 0.75rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    color: #64748b;
    transition: all 0.2s ease;
}

.modal-close:hover {
    background: #fee2e2;
    color: #ef4444;
}

/* Logs Table */
.logs-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.85rem;
}

.logs-table th {
    background: #f1f5f9;
    padding: 0.75rem;
    text-align: right;
    font-weight: 700;
    color: #475569;
}

.logs-table td {
    padding: 0.75rem;
    border-bottom: 1px solid #e2e8f0;
}

/* Loading */
.loading-overlay {
    display: none;
    position: fixed;
    z-index: 2000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(5px);
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 1rem;
}

.loading-overlay.show {
    display: flex;
}

.loading-spinner {
    width: 60px;
    height: 60px;
    border: 4px solid #e2e8f0;
    border-top-color: #667eea;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

.loading-text {
    font-size: 1.25rem;
    font-weight: 700;
    color: #667eea;
}

/* Back Button */
.back-btn {
    position: fixed;
    top: 1.5rem;
    left: 1.5rem;
    background: rgba(255, 255, 255, 0.95);
    color: #667eea;
    padding: 0.75rem 1.25rem;
    border-radius: 1rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s ease;
    z-index: 100;
}

.back-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
}

/* Tabs */
.tabs {
    display: flex;
    gap: 0.5rem;
    margin-bottom: 1.5rem;
    border-bottom: 2px solid #e2e8f0;
    padding-bottom: 0.5rem;
}

.tab-btn {
    padding: 0.75rem 1.5rem;
    background: transparent;
    border: none;
    border-radius: 0.75rem 0.75rem 0 0;
    font-weight: 700;
    color: #64748b;
    cursor: pointer;
    transition: all 0.3s ease;
    font-family: 'Vazirmatn', sans-serif;
}

.tab-btn:hover {
    color: #667eea;
    background: #f0f4ff;
}

.tab-btn.active {
    color: #667eea;
    background: linear-gradient(135deg, #f0f4ff 0%, #e8ecff 100%);
    border-bottom: 3px solid #667eea;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

/* Info Box */
.info-box {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    border: 2px solid #3b82f6;
    border-radius: 1rem;
    padding: 1.25rem;
    margin-bottom: 1.5rem;
}

.info-box h4 {
    font-weight: 800;
    color: #1e40af;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.info-box ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.info-box li {
    padding: 0.35rem 0;
    color: #1e3a8a;
    font-weight: 600;
    font-size: 0.9rem;
}

.info-box code {
    background: white;
    padding: 0.2rem 0.5rem;
    border-radius: 0.25rem;
    color: #667eea;
    font-weight: 700;
    font-size: 0.85rem;
}

/* Responsive */
@media (max-width: 768px) {
    .header h1 {
        font-size: 1.75rem;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .filter-grid {
        grid-template-columns: 1fr;
    }
    
    .radio-group, .checkbox-group {
        flex-direction: column;
    }
    
    .radio-item, .checkbox-item {
        width: 100%;
    }
    
    .tabs {
        flex-wrap: wrap;
    }
    
    .tab-btn {
        flex: 1;
        min-width: 120px;
        text-align: center;
    }
    
    .back-btn {
        top: 0.5rem;
        left: 0.5rem;
        padding: 0.5rem 1rem;
        font-size: 0.85rem;
    }
}

/* Character Counter */
.char-counter {
    text-align: left;
    font-size: 0.85rem;
    color: #64748b;
    margin-top: 0.5rem;
    font-weight: 600;
}

.char-counter.warning {
    color: #f59e0b;
}

.char-counter.danger {
    color: #ef4444;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 3rem;
    color: #94a3b8;
}

.empty-state i {
    font-size: 4rem;
    margin-bottom: 1rem;
    opacity: 0.5;
}

.empty-state p {
    font-size: 1.1rem;
    font-weight: 600;
}
</style>
</head>
<body>

<a href="admin_dashboard.php" class="back-btn">
    <i class="fas fa-arrow-right"></i>
    بازگشت به داشبورد
</a>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="loading-spinner"></div>
    <div class="loading-text">در حال ارسال پیامک...</div>
</div>

<div class="container">
    <!-- Header -->
    <div class="header">
        <h1><i class="fas fa-bell"></i> پنل آلارم پیشرفته</h1>
        
        <div class="stats-grid">
            <div class="stat-card primary">
                <span class="stat-number"><?= number_format($total_customers) ?></span>
                <span class="stat-label">کل مشتریان</span>
            </div>
            <div class="stat-card info">
                <span class="stat-number"><?= number_format($stats['total_alarms'] ?? 0) ?></span>
                <span class="stat-label">کل آلارم‌ها</span>
            </div>
            <div class="stat-card success">
                <span class="stat-number"><?= number_format($stats['total_sent'] ?? 0) ?></span>
                <span class="stat-label">ارسال موفق</span>
            </div>
            <div class="stat-card danger">
                <span class="stat-number"><?= number_format($stats['total_failed'] ?? 0) ?></span>
                <span class="stat-label">ارسال ناموفق</span>
            </div>
            <div class="stat-card warning">
                <span class="stat-number"><?= number_format($stats['pending_alarms'] ?? 0) ?></span>
                <span class="stat-label">در انتظار ارسال</span>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-grid">
        <!-- Left Column - Create Alarm -->
        <div>
            <div class="card">
                <h2 class="card-title">
                    <i class="fas fa-plus-circle"></i>
                    ایجاد آلارم جدید
                </h2>

                <!-- Tabs -->
                <div class="tabs">
                    <button class="tab-btn active" onclick="switchTab('basic')">
                        <i class="fas fa-cog"></i> تنظیمات اصلی
                    </button>
                    <button class="tab-btn" onclick="switchTab('customers')">
                        <i class="fas fa-users"></i> انتخاب مشتریان
                    </button>
                    <button class="tab-btn" onclick="switchTab('schedule')">
                        <i class="fas fa-clock"></i> زمان‌بندی
                    </button>
                </div>

                <form id="alarmForm">
                    <!-- Tab 1: Basic Settings -->
                    <div id="tab-basic" class="tab-content active">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-heading"></i> عنوان آلارم *
                            </label>
                            <input type="text" name="title" id="alarmTitle" class="form-input" 
                                   placeholder="مثال: یادآوری سرویس دوره‌ای" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-file-alt"></i> انتخاب قالب پیامک
                            </label>
                            <select name="template_id" id="templateSelect" class="form-select" onchange="loadTemplate()">
                                <option value="">-- انتخاب قالب (اختیاری) --</option>
                                <?php foreach ($templates as $template): ?>
                                    <option value="<?= $template['id'] ?>" data-text="<?= htmlspecialchars($template['message_text']) ?>">
                                        <?= htmlspecialchars($template['message_title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-comment-alt"></i> متن پیامک *
                            </label>
                            <textarea name="message_text" id="messageText" class="form-textarea" 
                                      placeholder="متن پیامک را وارد کنید..." required
                                      oninput="updateCharCounter(); updatePreview();"></textarea>
                            <div class="char-counter" id="charCounter">
                                <span id="charCount">0</span> کاراکتر | 
                                <span id="smsCount">0</span> پیامک |
                                <span style="color: #10b981;">+ لغو11 خودکار اضافه می‌شود</span>
                            </div>
                        </div>

                        <!-- Variables Info -->
                        <div class="info-box">
                            <h4><i class="fas fa-info-circle"></i> متغیرهای قابل استفاده</h4>
                            <ul>
                                <li><code>{gender}</code> جنسیت (آقا/خانم)</li>
                                <li><code>{customer_name}</code> نام مشتری</li>
                                <li><code>{product_name}</code> نام دستگاه</li>
                                <li><code>{mobile}</code> شماره موبایل</li>
                                <li><code>{subscription_code}</code> کد اشتراک</li>
                                <li><code>{neighborhood}</code> محله</li>
                                <li><code>{brand}</code> مارک دستگاه</li>
                                <li><code>{alarm_date}</code> تاریخ امروز</li>
                            </ul>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-mobile-alt"></i> ارسال به کدام شماره؟ *
                            </label>
                            <div class="radio-group">
                                <label class="radio-item">
                                    <input type="radio" name="phone_target" value="mobile1" checked>
                                    <span>موبایل اصلی</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="phone_target" value="mobile2">
                                    <span>موبایل 2</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="phone_target" value="both">
                                    <span>هر دو شماره</span>
                                </label>
                            </div>
                        </div>

                        <!-- Preview -->
                        <div class="preview-box">
                            <h4><i class="fas fa-eye"></i> پیش‌نمایش پیامک</h4>
                            <div class="preview-content" id="messagePreview">
                                متن پیامک اینجا نمایش داده می‌شود...
                                
لغو11
                            </div>
                        </div>
                    </div>

                    <!-- Tab 2: Customer Selection -->
                    <div id="tab-customers" class="tab-content">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-users"></i> نوع انتخاب مشتریان *
                            </label>
                            <div class="radio-group">
                                <label class="radio-item">
                                    <input type="radio" name="target_type" value="all" checked onchange="toggleTargetType()">
                                    <span>همه مشتریان</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="target_type" value="filtered" onchange="toggleTargetType()">
                                    <span>فیلتر شده</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="target_type" value="selected" onchange="toggleTargetType()">
                                    <span>انتخاب دستی</span>
                                </label>
                            </div>
                        </div>

                        <!-- All Customers Info -->
                        <div id="allCustomersInfo" class="info-box">
                            <h4><i class="fas fa-users"></i> همه مشتریان</h4>
                            <p style="font-size: 1.1rem;">
                                پیامک به <strong style="color: #667eea;"><?= number_format($total_customers) ?></strong> مشتری ارسال خواهد شد.
                            </p>
                        </div>

                        <!-- Filter Section -->
                        <div id="filterSection" style="display: none;">
                            <h4 style="font-weight: 700; margin-bottom: 1rem; color: #374151;">
                                <i class="fas fa-filter"></i> فیلترها
                            </h4>
                            
                            <div class="filter-grid">
                                <div class="form-group">
                                    <label class="form-label">گروه</label>
                                    <select name="filter_group" id="filterGroup" class="form-select" onchange="applyFilters()">
                                        <option value="">همه گروه‌ها</option>
                                        <?php foreach ($groups as $group): ?>
                                            <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">دستگاه</label>
                                    <select name="filter_device" id="filterDevice" class="form-select" onchange="applyFilters()">
                                        <option value="">همه دستگاه‌ها</option>
                                        <?php foreach ($devices as $device): ?>
                                            <option value="<?= $device['id'] ?>"><?= htmlspecialchars($device['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">مارک</label>
                                    <select name="filter_brand" id="filterBrand" class="form-select" onchange="applyFilters()">
                                        <option value="">همه مارک‌ها</option>
                                        <?php foreach ($brands as $brand): ?>
                                            <option value="<?= $brand['id'] ?>"><?= htmlspecialchars($brand['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">محله</label>
                                    <select name="filter_neighborhood" id="filterNeighborhood" class="form-select" onchange="applyFilters()">
                                        <option value="">همه محله‌ها</option>
                                        <?php foreach ($neighborhoods as $neighborhood): ?>
                                            <option value="<?= htmlspecialchars($neighborhood) ?>"><?= htmlspecialchars($neighborhood) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">تاریخ ثبت‌نام از</label>
                                    <input type="text" id="filterRegDateFrom" class="form-input" 
                                           placeholder="1403/01/01" onchange="applyFilters()">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">تاریخ ثبت‌نام تا</label>
                                    <input type="text" id="filterRegDateTo" class="form-input" 
                                           placeholder="1403/12/29" onchange="applyFilters()">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">تاریخ خرید از</label>
                                    <input type="text" id="filterPurchaseDateFrom" class="form-input" 
                                           placeholder="1403/01/01" onchange="applyFilters()">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">تاریخ خرید تا</label>
                                    <input type="text" id="filterPurchaseDateTo" class="form-input" 
                                           placeholder="1403/12/29" onchange="applyFilters()">
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="checkbox-item" style="width: fit-content;">
                                    <input type="checkbox" id="filterHasMobile2" onchange="applyFilters()">
                                    <span>فقط مشتریانی که موبایل 2 دارند</span>
                                </label>
                            </div>

                            <div id="filteredCount" class="info-box" style="margin-top: 1rem;">
                                <p style="font-size: 1.1rem; margin: 0;">
                                    <i class="fas fa-users"></i>
                                    تعداد مشتریان فیلتر شده: <strong id="filteredCountNumber" style="color: #667eea;">0</strong>
                                </p>
                            </div>
                        </div>

                        <!-- Manual Selection -->
                        <div id="manualSelection" style="display: none;">
                            <div class="form-group">
                                <label class="form-label">جستجوی مشتری</label>
                                <div class="customer-search-box">
                                    <input type="text" id="customerSearch" class="form-input" 
                                           placeholder="نام، موبایل یا کد اشتراک..." 
                                           oninput="searchCustomers()">
                                    <div class="search-results" id="searchResults"></div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    مشتریان انتخاب شده 
                                    <span class="counter-badge" id="selectedCount">0</span>
                                </label>
                                <div class="selected-customers" id="selectedCustomers">
                                    <p style="color: #94a3b8; margin: 0;">هنوز مشتری‌ای انتخاب نشده...</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 3: Schedule -->
                    <div id="tab-schedule" class="tab-content">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-paper-plane"></i> زمان ارسال *
                            </label>
                            <div class="radio-group">
                                <label class="radio-item">
                                    <input type="radio" name="send_type" value="immediate" checked onchange="toggleSchedule()">
                                    <span><i class="fas fa-bolt"></i> ارسال فوری</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="send_type" value="scheduled" onchange="toggleSchedule()">
                                    <span><i class="fas fa-calendar-alt"></i> زمان‌بندی شده</span>
                                </label>
                            </div>
                        </div>

                        <div id="scheduleFields" style="display: none;">
                            <div class="filter-grid">
                                <div class="form-group">
                                    <label class="form-label">تاریخ ارسال (شمسی)</label>
                                    <input type="text" name="scheduled_date" id="scheduledDate" class="form-input" 
                                           placeholder="1403/10/15">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">ساعت ارسال</label>
                                    <input type="time" name="scheduled_time" id="scheduledTime" class="form-input" 
                                           value="09:00">
                                </div>
                            </div>

                            <div class="info-box">
                                <h4><i class="fas fa-info-circle"></i> توجه</h4>
                                <ul>
                                    <li>آلارم‌های زمان‌بندی شده توسط کرون‌جاب ارسال می‌شوند</li>
                                    <li>مطمئن شوید کرون‌جاب روی سرور فعال است</li>
                                    <li>می‌توانید قبل از زمان ارسال، آلارم را لغو کنید</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Buttons -->
                    <div style="margin-top: 2rem; display: flex; gap: 1rem; flex-wrap: wrap;">
                        <button type="button" class="btn btn-success btn-block" onclick="sendAlarm()" style="flex: 2;">
                            <i class="fas fa-paper-plane"></i>
                            ارسال آلارم
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="resetForm()" style="flex: 1;">
                            <i class="fas fa-redo"></i>
                            پاک کردن فرم
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Column - Alarms List -->
        <div>
            <div class="card">
                <h2 class="card-title">
                    <i class="fas fa-list"></i>
                    آلارم‌های اخیر
                </h2>

                <?php if (empty($recent_alarms)): ?>
                    <div class="empty-state">
                        <i class="fas fa-bell-slash"></i>
                        <p>هنوز آلارمی ثبت نشده است</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table class="alarms-table">
                            <thead>
                                <tr>
                                    <th>عنوان</th>
                                    <th>گیرندگان</th>
                                    <th>وضعیت</th>
                                    <th>ارسال</th>
                                    <th>تاریخ</th>
                                    <th>عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_alarms as $alarm): ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($alarm['title']) ?></strong>
                                            <br>
                                            <small style="color: #64748b;">
                                                <?= $alarm['target_type'] === 'all' ? 'همه' : ($alarm['target_type'] === 'filtered' ? 'فیلتر شده' : 'انتخابی') ?>
                                            </small>
                                        </td>
                                        <td>
                                            <span class="counter-badge"><?= number_format($alarm['total_recipients']) ?></span>
                                        </td>
                                        <td>
                                            <?php
                                            $statusClass = '';
                                            $statusText = '';
                                            switch ($alarm['status']) {
                                                case 'pending':
                                                    $statusClass = 'pending';
                                                    $statusText = '⏳ در انتظار';
                                                    break;
                                                case 'sending':
                                                    $statusClass = 'sending';
                                                    $statusText = '📤 در حال ارسال';
                                                    break;
                                                case 'completed':
                                                    $statusClass = 'completed';
                                                    $statusText = '✅ تکمیل شده';
                                                    break;
                                                case 'cancelled':
                                                    $statusClass = 'cancelled';
                                                    $statusText = '❌ لغو شده';
                                                    break;
                                                default:
                                                    $statusClass = 'draft';
                                                    $statusText = '📝 پیش‌نویس';
                                            }
                                            ?>
                                            <span class="status-badge <?= $statusClass ?>"><?= $statusText ?></span>
                                        </td>
                                        <td>
                                            <span style="color: #10b981; font-weight: 700;"><?= number_format($alarm['actual_sent'] ?? $alarm['sent_count']) ?></span>
                                            /
                                            <span style="color: #ef4444; font-weight: 700;"><?= number_format($alarm['actual_failed'] ?? $alarm['failed_count']) ?></span>
                                        </td>
                                        <td>
                                            <small>
                                                <?php
                                                $created = new DateTime($alarm['created_at']);
                                                $g = explode('-', $created->format('Y-m-d'));
                                                $j = gregorianToJalali($g[0], $g[1], $g[2]);
                                                echo sprintf('%04d/%02d/%02d', $j[0], $j[1], $j[2]);
                                                echo '<br>' . $created->format('H:i');
                                                ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div style="display: flex; gap: 0.25rem; flex-wrap: wrap;">
                                                <button class="btn btn-primary btn-sm" onclick="viewAlarmLogs(<?= $alarm['id'] ?>)" title="مشاهده لاگ">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                
                                                <?php if ($alarm['status'] === 'pending'): ?>
                                                    <button class="btn btn-warning btn-sm" onclick="cancelAlarm(<?= $alarm['id'] ?>)" title="لغو">
                                                        <i class="fas fa-ban"></i>
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <?php if (($alarm['actual_failed'] ?? $alarm['failed_count']) > 0): ?>
                                                    <button class="btn btn-success btn-sm" onclick="resendFailed(<?= $alarm['id'] ?>)" title="ارسال مجدد ناموفق‌ها">
                                                        <i class="fas fa-redo"></i>
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <button class="btn btn-danger btn-sm" onclick="deleteAlarm(<?= $alarm['id'] ?>)" title="حذف">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quick Stats Card -->
            <div class="card">
                <h2 class="card-title">
                    <i class="fas fa-chart-pie"></i>
                    آمار سریع
                </h2>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div style="text-align: center; padding: 1.5rem; background: #f0fdf4; border-radius: 1rem;">
                        <div style="font-size: 2rem; font-weight: 900; color: #10b981;">
                            <?php
                            $successRate = ($stats['total_sent'] ?? 0) > 0 
                                ? round((($stats['total_sent'] ?? 0) / (($stats['total_sent'] ?? 0) + ($stats['total_failed'] ?? 0))) * 100, 1)
                                : 0;
                            echo $successRate . '%';
                            ?>
                        </div>
                        <div style="font-weight: 600; color: #065f46;">نرخ موفقیت</div>
                    </div>
                    
                    <div style="text-align: center; padding: 1.5rem; background: #eff6ff; border-radius: 1rem;">
                        <div style="font-size: 2rem; font-weight: 900; color: #3b82f6;">
                            <?= number_format($stats['completed_alarms'] ?? 0) ?>
                        </div>
                        <div style="font-weight: 600; color: #1e40af;">آلارم تکمیل شده</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal for Logs -->
<div class="modal" id="logsModal">
    <div class="modal-content" style="max-width: 1000px;">
        <div class="modal-header">
            <h3 class="modal-title">
                <i class="fas fa-list-alt"></i>
                لاگ ارسال پیامک‌ها
            </h3>
            <button class="modal-close" onclick="closeModal('logsModal')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div id="logsContent">
            <div class="empty-state">
                <i class="fas fa-spinner fa-spin"></i>
                <p>در حال بارگذاری...</p>
            </div>
        </div>
    </div>
</div>

<script>
// Variables
let selectedCustomers = [];
let filteredCustomers = [];

// Tab Switching
function switchTab(tabName) {
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    event.target.closest('.tab-btn').classList.add('active');
    document.getElementById('tab-' + tabName).classList.add('active');
}

// Load Template
function loadTemplate() {
    const select = document.getElementById('templateSelect');
    const option = select.options[select.selectedIndex];
    const text = option.dataset.text || '';
    
    document.getElementById('messageText').value = text;
    updateCharCounter();
    updatePreview();
}

// Character Counter
function updateCharCounter() {
    const text = document.getElementById('messageText').value;
    const charCount = text.length;
    const cancelText = '\n\nلغو11';
    const totalChars = charCount + cancelText.length;
    
    // محاسبه تعداد پیامک (فارسی: 70 کاراکتر اول، 67 کاراکتر بعدی)
    let smsCount = 0;
    if (totalChars <= 70) {
        smsCount = 1;
    } else {
        smsCount = Math.ceil(totalChars / 67);
    }
    
    document.getElementById('charCount').textContent = totalChars;
    document.getElementById('smsCount').textContent = smsCount;
    
    const counter = document.getElementById('charCounter');
    counter.classList.remove('warning', 'danger');
    if (smsCount > 3) {
        counter.classList.add('danger');
    } else if (smsCount > 1) {
        counter.classList.add('warning');
    }
}

// Update Preview
function updatePreview() {
    let text = document.getElementById('messageText').value || 'متن پیامک اینجا نمایش داده می‌شود...';
    text = text + '\n\nلغو11';
    document.getElementById('messagePreview').textContent = text;
}

// Toggle Target Type
function toggleTargetType() {
    const targetType = document.querySelector('input[name="target_type"]:checked').value;
    
    document.getElementById('allCustomersInfo').style.display = 'none';
    document.getElementById('filterSection').style.display = 'none';
    document.getElementById('manualSelection').style.display = 'none';
    
    if (targetType === 'all') {
        document.getElementById('allCustomersInfo').style.display = 'block';
    } else if (targetType === 'filtered') {
        document.getElementById('filterSection').style.display = 'block';
        applyFilters();
    } else if (targetType === 'selected') {
        document.getElementById('manualSelection').style.display = 'block';
    }
}

// Toggle Schedule
function toggleSchedule() {
    const sendType = document.querySelector('input[name="send_type"]:checked').value;
    document.getElementById('scheduleFields').style.display = sendType === 'scheduled' ? 'block' : 'none';
}

// Apply Filters
function applyFilters() {
    const formData = new FormData();
    formData.append('action', 'get_filtered_customers');
    formData.append('group_id', document.getElementById('filterGroup').value);
    formData.append('device_id', document.getElementById('filterDevice').value);
    formData.append('brand_id', document.getElementById('filterBrand').value);
    formData.append('neighborhood', document.getElementById('filterNeighborhood').value);
    formData.append('reg_date_from', document.getElementById('filterRegDateFrom').value);
    formData.append('reg_date_to', document.getElementById('filterRegDateTo').value);
    formData.append('purchase_date_from', document.getElementById('filterPurchaseDateFrom').value);
    formData.append('purchase_date_to', document.getElementById('filterPurchaseDateTo').value);
    formData.append('has_mobile2', document.getElementById('filterHasMobile2').checked ? '1' : '');
    
    fetch('alarm_panel.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            filteredCustomers = data.customers;
            document.getElementById('filteredCountNumber').textContent = data.count;
        }
    })
    .catch(error => console.error('Error:', error));
}

// Search Customers
let searchTimeout;
function searchCustomers() {
    clearTimeout(searchTimeout);
    const search = document.getElementById('customerSearch').value.trim();
    const resultsDiv = document.getElementById('searchResults');
    
    if (search.length < 2) {
        resultsDiv.classList.remove('show');
        return;
    }
    
    searchTimeout = setTimeout(() => {
        const formData = new FormData();
        formData.append('action', 'search_customers');
        formData.append('search', search);
        
        fetch('alarm_panel.php', {
                        method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.customers.length > 0) {
                resultsDiv.innerHTML = data.customers.map(c => `
                    <div class="search-result-item" onclick="selectCustomer(${c.id}, '${escapeHtml(c.full_name)}', '${c.mobile || ''}', '${c.phone2 || ''}')">
                        <div class="customer-info">
                            <span class="customer-name">${escapeHtml(c.full_name)}</span>
                            <span class="customer-details">
                                ${c.mobile || '-'} | کد: ${c.subscription_code || '-'} | ${c.neighborhood || '-'}
                            </span>
                        </div>
                        <i class="fas fa-plus-circle" style="color: #667eea;"></i>
                    </div>
                `).join('');
                resultsDiv.classList.add('show');
            } else {
                resultsDiv.innerHTML = '<div class="search-result-item" style="color: #94a3b8; justify-content: center;">نتیجه‌ای یافت نشد</div>';
                resultsDiv.classList.add('show');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            resultsDiv.classList.remove('show');
        });
    }, 300);
}

// Escape HTML
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML.replace(/'/g, "\\'");
}

// Select Customer
function selectCustomer(id, name, mobile, phone2) {
    // Check if already selected
    if (selectedCustomers.find(c => c.id === id)) {
        alert('این مشتری قبلاً انتخاب شده است');
        return;
    }
    
    selectedCustomers.push({ id, name, mobile, phone2 });
    updateSelectedCustomersUI();
    
    // Clear search
    document.getElementById('customerSearch').value = '';
    document.getElementById('searchResults').classList.remove('show');
}

// Remove Customer
function removeCustomer(id) {
    selectedCustomers = selectedCustomers.filter(c => c.id !== id);
    updateSelectedCustomersUI();
}

// Update Selected Customers UI
function updateSelectedCustomersUI() {
    const container = document.getElementById('selectedCustomers');
    const countBadge = document.getElementById('selectedCount');
    
    countBadge.textContent = selectedCustomers.length;
    
    if (selectedCustomers.length === 0) {
        container.innerHTML = '<p style="color: #94a3b8; margin: 0;">هنوز مشتری‌ای انتخاب نشده...</p>';
        return;
    }
    
    container.innerHTML = selectedCustomers.map(c => `
        <span class="selected-customer-tag">
            ${escapeHtml(c.name)}
            <button class="remove-btn" onclick="removeCustomer(${c.id})" title="حذف">
                <i class="fas fa-times"></i>
            </button>
        </span>
    `).join('');
}

// Close search results when clicking outside
document.addEventListener('click', function(e) {
    const searchBox = document.querySelector('.customer-search-box');
    if (searchBox && !searchBox.contains(e.target)) {
        document.getElementById('searchResults').classList.remove('show');
    }
});

// Send Alarm
function sendAlarm() {
    const title = document.getElementById('alarmTitle').value.trim();
    const messageText = document.getElementById('messageText').value.trim();
    const templateId = document.getElementById('templateSelect').value;
    const targetType = document.querySelector('input[name="target_type"]:checked').value;
    const phoneTarget = document.querySelector('input[name="phone_target"]:checked').value;
    const sendType = document.querySelector('input[name="send_type"]:checked').value;
    const scheduledDate = document.getElementById('scheduledDate').value;
    const scheduledTime = document.getElementById('scheduledTime').value;
    
    // Validation
    if (!title) {
        alert('عنوان آلارم را وارد کنید');
        switchTab('basic');
        document.getElementById('alarmTitle').focus();
        return;
    }
    
    if (!messageText) {
        alert('متن پیامک را وارد کنید');
        switchTab('basic');
        document.getElementById('messageText').focus();
        return;
    }
    
    if (targetType === 'selected' && selectedCustomers.length === 0) {
        alert('حداقل یک مشتری انتخاب کنید');
        switchTab('customers');
        return;
    }
    
    if (sendType === 'scheduled' && !scheduledDate) {
        alert('تاریخ ارسال را وارد کنید');
        switchTab('schedule');
        document.getElementById('scheduledDate').focus();
        return;
    }
    
    // Confirm
    let confirmMsg = 'آیا از ارسال آلارم اطمینان دارید؟\n\n';
    confirmMsg += 'عنوان: ' + title + '\n';
    confirmMsg += 'نوع ارسال: ' + (sendType === 'immediate' ? 'فوری' : 'زمان‌بندی شده') + '\n';
    
    if (targetType === 'all') {
        confirmMsg += 'گیرندگان: همه مشتریان\n';
    } else if (targetType === 'filtered') {
        confirmMsg += 'گیرندگان: ' + document.getElementById('filteredCountNumber').textContent + ' مشتری فیلتر شده\n';
    } else {
        confirmMsg += 'گیرندگان: ' + selectedCustomers.length + ' مشتری انتخاب شده\n';
    }
    
    if (!confirm(confirmMsg)) {
        return;
    }
    
    // Prepare filters
    const filters = {
        group_id: document.getElementById('filterGroup').value,
        device_id: document.getElementById('filterDevice').value,
        brand_id: document.getElementById('filterBrand').value,
        neighborhood: document.getElementById('filterNeighborhood').value,
        reg_date_from: document.getElementById('filterRegDateFrom').value,
        reg_date_to: document.getElementById('filterRegDateTo').value,
        purchase_date_from: document.getElementById('filterPurchaseDateFrom').value,
        purchase_date_to: document.getElementById('filterPurchaseDateTo').value,
        has_mobile2: document.getElementById('filterHasMobile2').checked
    };
    
    // Show loading
    document.getElementById('loadingOverlay').classList.add('show');
    
    // Send request
    const formData = new FormData();
    formData.append('action', 'send_alarm');
    formData.append('title', title);
    formData.append('message_text', messageText);
    formData.append('template_id', templateId);
    formData.append('target_type', targetType);
    formData.append('phone_target', phoneTarget);
    formData.append('send_type', sendType);
    formData.append('scheduled_date', scheduledDate);
    formData.append('scheduled_time', scheduledTime);
    formData.append('filters', JSON.stringify(filters));
    formData.append('selected_customers', JSON.stringify(selectedCustomers.map(c => c.id)));
    
    fetch('alarm_panel.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById('loadingOverlay').classList.remove('show');
        
        if (data.success) {
            let msg = data.message + '\n\n';
            if (data.sent !== undefined) {
                msg += '✅ ارسال موفق: ' + data.sent + '\n';
                msg += '❌ ارسال ناموفق: ' + data.failed + '\n';
                msg += '📊 کل: ' + data.total;
            }
            alert(msg);
            location.reload();
        } else {
            alert('خطا: ' + data.error);
        }
    })
    .catch(error => {
        document.getElementById('loadingOverlay').classList.remove('show');
        console.error('Error:', error);
        alert('خطا در ارسال درخواست');
    });
}

// Reset Form
function resetForm() {
    if (!confirm('آیا از پاک کردن فرم اطمینان دارید؟')) return;
    
    document.getElementById('alarmForm').reset();
    document.getElementById('messageText').value = '';
    selectedCustomers = [];
    filteredCustomers = [];
    updateSelectedCustomersUI();
    updateCharCounter();
    updatePreview();
    toggleTargetType();
    toggleSchedule();
    switchTab('basic');
}

// View Alarm Logs
function viewAlarmLogs(alarmId) {
    const modal = document.getElementById('logsModal');
    const content = document.getElementById('logsContent');
    
    modal.classList.add('show');
    content.innerHTML = '<div class="empty-state"><i class="fas fa-spinner fa-spin"></i><p>در حال بارگذاری...</p></div>';
    
    const formData = new FormData();
    formData.append('action', 'get_alarm_logs');
    formData.append('alarm_id', alarmId);
    
    fetch('alarm_panel.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.logs.length > 0) {
            let html = `
                <div style="margin-bottom: 1rem; display: flex; gap: 1rem; flex-wrap: wrap;">
                    <span style="padding: 0.5rem 1rem; background: #d1fae5; color: #065f46; border-radius: 0.5rem; font-weight: 700;">
                        ✅ موفق: ${data.logs.filter(l => l.status === 'sent').length}
                    </span>
                    <span style="padding: 0.5rem 1rem; background: #fee2e2; color: #991b1b; border-radius: 0.5rem; font-weight: 700;">
                        ❌ ناموفق: ${data.logs.filter(l => l.status === 'failed').length}
                    </span>
                    <span style="padding: 0.5rem 1rem; background: #fef3c7; color: #92400e; border-radius: 0.5rem; font-weight: 700;">
                        ⏳ در انتظار: ${data.logs.filter(l => l.status === 'pending').length}
                    </span>
                </div>
                <div style="overflow-x: auto;">
                    <table class="logs-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>نام مشتری</th>
                                <th>شماره موبایل</th>
                                <th>وضعیت</th>
                                <th>زمان ارسال</th>
                            </tr>
                        </thead>
                        <tbody>
            `;
            
            data.logs.forEach((log, index) => {
                let statusBadge = '';
                switch (log.status) {
                    case 'sent':
                        statusBadge = '<span class="status-badge completed">✅ ارسال شد</span>';
                        break;
                    case 'failed':
                        statusBadge = '<span class="status-badge cancelled">❌ ناموفق</span>';
                        break;
                    default:
                        statusBadge = '<span class="status-badge pending">⏳ در انتظار</span>';
                }
                
                html += `
                    <tr>
                        <td>${index + 1}</td>
                        <td>${log.customer_name || '-'}</td>
                        <td style="direction: ltr; text-align: right;">${log.customer_mobile || '-'}</td>
                        <td>${statusBadge}</td>
                        <td>${log.sent_at || '-'}</td>
                    </tr>
                `;
            });
            
            html += '</tbody></table></div>';
            content.innerHTML = html;
        } else {
            content.innerHTML = '<div class="empty-state"><i class="fas fa-inbox"></i><p>لاگی یافت نشد</p></div>';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        content.innerHTML = '<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><p>خطا در بارگذاری</p></div>';
    });
}

// Cancel Alarm
function cancelAlarm(alarmId) {
    if (!confirm('آیا از لغو این آلارم اطمینان دارید؟')) return;
    
    const formData = new FormData();
    formData.append('action', 'cancel_alarm');
    formData.append('alarm_id', alarmId);
    
    fetch('alarm_panel.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert(data.message);
            location.reload();
        } else {
            alert('خطا: ' + data.error);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('خطا در ارسال درخواست');
    });
}

// Delete Alarm
function deleteAlarm(alarmId) {
    if (!confirm('آیا از حذف این آلارم اطمینان دارید؟\nتمام لاگ‌های مربوطه نیز حذف خواهند شد.')) return;
    
    const formData = new FormData();
    formData.append('action', 'delete_alarm');
    formData.append('alarm_id', alarmId);
    
    fetch('alarm_panel.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert(data.message);
            location.reload();
        } else {
            alert('خطا: ' + data.error);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('خطا در ارسال درخواست');
    });
}

// Resend Failed
function resendFailed(alarmId) {
    if (!confirm('آیا می‌خواهید پیامک‌های ناموفق را مجدداً ارسال کنید؟')) return;
    
    document.getElementById('loadingOverlay').classList.add('show');
    document.querySelector('.loading-text').textContent = 'در حال ارسال مجدد...';
    
    const formData = new FormData();
    formData.append('action', 'resend_failed');
    formData.append('alarm_id', alarmId);
    
    fetch('alarm_panel.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById('loadingOverlay').classList.remove('show');
        
        if (data.success) {
            alert(data.message);
            location.reload();
        } else {
            alert('خطا: ' + data.error);
        }
    })
    .catch(error => {
        document.getElementById('loadingOverlay').classList.remove('show');
        console.error('Error:', error);
        alert('خطا در ارسال درخواست');
    });
}

// Close Modal
function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

// Close modal on outside click
document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) {
            this.classList.remove('show');
        }
    });
});

// Close modal on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal.show').forEach(modal => {
            modal.classList.remove('show');
        });
    }
});

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    updateCharCounter();
    updatePreview();
    toggleTargetType();
    toggleSchedule();
});
</script>

</body>
</html>