<?php
// customer_alarms.php - نسخه کامل بدون BOM
session_start();
require "config.php";

// بررسی دسترسی ادمین
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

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

function get_jalali_date($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

// تابع تبدیل شمسی به میلادی
function jalali_to_gregorian($j_y, $j_m, $j_d) {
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
        
        if ($g_day_no >= 365) $g_day_no++;
        else $leap = false;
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

// تابع محاسبه رنگ بر اساس تاریخ
function calculate_alarm_color($alarm_date) {
    $today = new DateTime();
    $alarm = new DateTime($alarm_date);
    $diff = $today->diff($alarm);
    $days_passed = $diff->days;
    
    if ($diff->invert == 0) {
        return 'normal';
    }
    
    if ($days_passed >= 60) {
        return 'red';
    } elseif ($days_passed >= 30) {
        return 'orange';
    }
    
    return 'normal';
}

// Toggle سیستم آلارم
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['toggle_alarm_system'])) {
    $newStatus = isset($_POST['alarm_system_active']) ? 1 : 0;
    
    try {
        $stmt = $pdo->prepare("UPDATE alarm_system_settings SET is_alarm_system_active = ? WHERE id = 1");
        $stmt->execute([$newStatus]);
        $_SESSION['message'] = "وضعیت سیستم آلارم به " . ($newStatus ? "فعال" : "غیرفعال") . " تغییر یافت.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا در تغییر وضعیت: " . $e->getMessage();
    }
    
    header("Location: customer_alarms.php");
    exit;
}

// افزودن آلارم دستی
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_manual_alarm'])) {
    $customer_name = trim($_POST['customer_name'] ?? '');
    $subscription_code = trim($_POST['subscription_code'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $product_name = trim($_POST['product_name'] ?? '');
    $alarm_date_jalali = trim($_POST['alarm_date_jalali'] ?? '');
    
    if ($customer_name === '' || $product_name === '' || $alarm_date_jalali === '') {
        $_SESSION['error'] = "نام مشتری، نام محصول و تاریخ آلارم الزامی است.";
        header("Location: customer_alarms.php");
        exit;
    }
    
    // تبدیل تاریخ شمسی به میلادی
    if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $alarm_date_jalali, $matches)) {
        list($jy, $jm, $jd) = [(int)$matches[1], (int)$matches[2], (int)$matches[3]];
        list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
        $alarm_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO customer_alarms (invoice_id, customer_name, subscription_code, mobile, address, product_name, alarm_date, alarm_date_jalali, quantity, status, sms_status, created_at) VALUES (0, ?, ?, ?, ?, ?, ?, ?, 1, 'پیگیری نشده', 'pending', NOW())");
            $stmt->execute([$customer_name, $subscription_code, $mobile, $address, $product_name, $alarm_date, $alarm_date_jalali]);
            $_SESSION['message'] = "آلارم دستی با موفقیت اضافه شد.";
        } catch (Exception $e) {
            $_SESSION['error'] = "خطا در افزودن آلارم: " . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = "فرمت تاریخ نامعتبر است. (مثال: 1404/08/05)";
    }
    
    header("Location: customer_alarms.php");
    exit;
}

// بروزرسانی وضعیت آلارم و ارسال پیامک
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_status'])) {
    $alarm_id = (int)$_POST['alarm_id'];
    $new_status = $_POST['status'];
    
    try {
        // دریافت اطلاعات آلارم
        $stmtAlarm = $pdo->prepare("SELECT * FROM customer_alarms WHERE id = ?");
        $stmtAlarm->execute([$alarm_id]);
        $alarm = $stmtAlarm->fetch(PDO::FETCH_ASSOC);
        
        if (!$alarm) {
            throw new Exception("آلارم یافت نشد");
        }
        
        // اگر وضعیت "پیگیری با پیامک" باشد
        if ($new_status === 'پیگیری با پیامک' && $alarm['mobile']) {
            // دریافت متن پیامک
            $stmtSms = $pdo->prepare("SELECT message_text, is_active FROM sms_settings WHERE message_type = 'alarm_reminder'");
            $stmtSms->execute();
            $sms_config = $stmtSms->fetch(PDO::FETCH_ASSOC);
            
            if ($sms_config && $sms_config['is_active']) {
                // دریافت جنسیت مشتری
                $stmtCustomer = $pdo->prepare("SELECT gender FROM customers WHERE mobile = ? OR subscription_code = ? LIMIT 1");
                $stmtCustomer->execute([$alarm['mobile'], $alarm['subscription_code']]);
                $customer = $stmtCustomer->fetch(PDO::FETCH_ASSOC);
                $gender = ($customer && $customer['gender'] === 'female') ? 'خانم' : 'آقا';
                
                // جایگزینی متغیرها
                $message = str_replace(
                    ['{gender}', '{customer_name}', '{product_name}', '{alarm_date}', '{mobile}', '{subscription_code}'],
                    [$gender, $alarm['customer_name'], $alarm['product_name'], $alarm['alarm_date_jalali'], $alarm['mobile'], $alarm['subscription_code']],
                    $sms_config['message_text']
                );
                
                // فراخوانی تابع ارسال پیامک
                require_once 'send_sms.php';
                $sms_result = send_sms($alarm['mobile'], $message);
                
                if ($sms_result) {
                    // موفق
                    $updateSms = $pdo->prepare("UPDATE customer_alarms SET sms_sent = 1, sms_status = 'sent', last_sms_attempt = NOW(), status = 'پیگیری انجام شده - پیامک ارسال شده' WHERE id = ?");
                    $updateSms->execute([$alarm_id]);
                    
                    // ثبت لاگ پیامک
                    log_sms($pdo, $alarm_id, $alarm['customer_name'], $alarm['mobile'], $alarm['subscription_code'], $message, 'یادآوری آلارم', 'sent');
                    
                    $_SESSION['message'] = "وضعیت بروزرسانی و پیامک با موفقیت ارسال شد.";
                } else {
                    // ناموفق
                    $updateSms = $pdo->prepare("UPDATE customer_alarms SET sms_status = 'failed', last_sms_attempt = NOW(), sms_retry_count = sms_retry_count + 1, status = 'پیگیری شده - ناموفق' WHERE id = ?");
                    $updateSms->execute([$alarm_id]);
                    
                    // ثبت لاگ پیامک ناموفق
                    log_sms($pdo, $alarm_id, $alarm['customer_name'], $alarm['mobile'], $alarm['subscription_code'], $message, 'یادآوری آلارم', 'failed');
                    
                    $_SESSION['error'] = "وضعیت بروزرسانی شد اما خطا در ارسال پیامک.";
                }
            } else {
                $_SESSION['error'] = "تنظیمات پیامک غیرفعال یا موجود نیست.";
            }
        } else {
            // فقط بروزرسانی وضعیت
            $stmt = $pdo->prepare("UPDATE customer_alarms SET status = ? WHERE id = ?");
            $stmt->execute([$new_status, $alarm_id]);
            $_SESSION['message'] = "وضعیت آلارم با موفقیت بروزرسانی شد.";
        }
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا در بروزرسانی: " . $e->getMessage();
    }
    
    header("Location: customer_alarms.php");
    exit;
}

// حذف آلارم
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    try {
        $stmt = $pdo->prepare("DELETE FROM customer_alarms WHERE id = ?");
        $stmt->execute([$delete_id]);
        $_SESSION['message'] = "آلارم با موفقیت حذف شد.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا در حذف: " . $e->getMessage();
    }
    header("Location: customer_alarms.php");
    exit;
}

// Import از Excel
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['import_excel'])) {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['excel_file']['tmp_name'];
        
        // خواندن فایل Excel (نیاز به کتابخانه PHPSpreadsheet دارد)
        // برای سادگی، از فرمت CSV استفاده می‌کنیم
        
        try {
            $handle = fopen($file, 'r');
            $row = 0;
            $imported = 0;
            $errors = [];
            
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                $row++;
                
                // Skip header
                if ($row === 1) continue;
                
                // فرمت: نام مشتری, نام محصول, تاریخ آلارم, کد اشتراک, موبایل, تعداد, توضیحات
                if (count($data) < 3) {
                    $errors[] = "سطر {$row}: داده ناقص";
                    continue;
                }
                
                $customer_name = trim($data[0] ?? '');
                $product_name = trim($data[1] ?? '');
                $alarm_date_jalali = trim($data[2] ?? '');
                $subscription_code = trim($data[3] ?? '');
                $mobile = trim($data[4] ?? '');
                $quantity = (int)($data[5] ?? 1);
                $notes = trim($data[6] ?? '');
                
                if ($customer_name === '' || $product_name === '' || $alarm_date_jalali === '') {
                    $errors[] = "سطر {$row}: فیلدهای الزامی خالی";
                    continue;
                }
                
                // تبدیل تاریخ
                if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $alarm_date_jalali, $matches)) {
                    list($jy, $jm, $jd) = [(int)$matches[1], (int)$matches[2], (int)$matches[3]];
                    list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
                    $alarm_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
                    
                    $stmt = $pdo->prepare("INSERT INTO customer_alarms (invoice_id, customer_name, subscription_code, mobile, address, product_name, alarm_date, alarm_date_jalali, quantity, notes, status, sms_status, created_at) VALUES (0, ?, ?, ?, '', ?, ?, ?, ?, ?, 'پیگیری نشده', 'pending', NOW())");
                    $stmt->execute([$customer_name, $subscription_code, $mobile, $product_name, $alarm_date, $alarm_date_jalali, $quantity, $notes]);
                    $imported++;
                } else {
                    $errors[] = "سطر {$row}: فرمت تاریخ نامعتبر";
                }
            }
            
            fclose($handle);
            
            if ($imported > 0) {
                $_SESSION['message'] = "{$imported} آلارم با موفقیت وارد شد.";
            }
            
            if (count($errors) > 0) {
                $_SESSION['error'] = "خطاها: " . implode(", ", array_slice($errors, 0, 5));
            }
        } catch (Exception $e) {
            $_SESSION['error'] = "خطا در پردازش فایل: " . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = "فایل آپلود نشد.";
    }
    
    header("Location: customer_alarms.php");
    exit;
}

// خروجی Excel
if (isset($_GET['export_excel'])) {
    $stmt = $pdo->query("SELECT customer_name, product_name, alarm_date_jalali, subscription_code, mobile, status, sms_sent, quantity, notes FROM customer_alarms ORDER BY alarm_date DESC");
    $alarms = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="customer_alarms_' . date('Y-m-d_H-i-s') . '.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";
    echo '<table border="1">';
    echo '<tr style="background-color: #f59e0b; color: white; font-weight: bold;">';
    echo '<th>نام مشتری</th><th>نام محصول</th><th>تاریخ آلارم</th><th>کد اشتراک</th><th>موبایل</th><th>تعداد</th><th>وضعیت</th><th>پیامک</th><th>توضیحات</th>';
    echo '</tr>';

    foreach ($alarms as $alarm) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($alarm['customer_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($alarm['product_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($alarm['alarm_date_jalali'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($alarm['subscription_code'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($alarm['mobile'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($alarm['quantity'] ?? '1') . '</td>';
        echo '<td>' . htmlspecialchars($alarm['status'] ?? '') . '</td>';
        echo '<td>' . ($alarm['sms_sent'] ? 'ارسال شده' : 'ارسال نشده') . '</td>';
        echo '<td>' . htmlspecialchars($alarm['notes'] ?? '') . '</td>';
        echo '</tr>';
    }
    echo '</table>';
    exit;
}

// دانلود فایل نمونه Excel
if (isset($_GET['download_sample'])) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="sample_alarms.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";
    echo '<table border="1">';
    echo '<tr style="background-color: #f59e0b; color: white; font-weight: bold;">';
    echo '<th>نام مشتری</th><th>نام محصول</th><th>تاریخ آلارم (شمسی)</th><th>کد اشتراک</th><th>موبایل</th><th>تعداد</th><th>توضیحات</th>';
    echo '</tr>';
    
    echo '<tr>';
    echo '<td>علی رضایی</td>';
    echo '<td>فیلتر کوکونات</td>';
    echo '<td>1404/08/05</td>';
    echo '<td>12345</td>';
    echo '<td>09123456789</td>';
    echo '<td>2</td>';
    echo '<td>نمونه آلارم</td>';
    echo '</tr>';
    
    echo '<tr>';
    echo '<td>فاطمه احمدی</td>';
    echo '<td>فیلتر پسته</td>';
    echo '<td>1404/09/15</td>';
    echo '<td>12346</td>';
    echo '<td>09123456790</td>';
    echo '<td>1</td>';
    echo '<td></td>';
    echo '</tr>';
    
    echo '</table>';
    exit;
}

// دریافت فیلترها
$filter_status = $_GET['filter_status'] ?? '';
$filter_color = $_GET['filter_color'] ?? '';
$filter_date_from = $_GET['filter_date_from'] ?? '';
$filter_date_to = $_GET['filter_date_to'] ?? '';
$search_name = $_GET['search_name'] ?? '';
$search_mobile = $_GET['search_mobile'] ?? '';

// ساخت کوئری
$where_clauses = [];
$params = [];

if ($filter_status !== '') {
    $where_clauses[] = "status = ?";
    $params[] = $filter_status;
}

if ($search_name !== '') {
    $where_clauses[] = "customer_name LIKE ?";
    $params[] = "%{$search_name}%";
}

if ($search_mobile !== '') {
    $where_clauses[] = "mobile LIKE ?";
    $params[] = "%{$search_mobile}%";
}

if ($filter_date_from !== '') {
    $where_clauses[] = "alarm_date >= ?";
    $params[] = $filter_date_from;
}

if ($filter_date_to !== '') {
    $where_clauses[] = "alarm_date <= ?";
    $params[] = $filter_date_to;
}

$where_sql = count($where_clauses) > 0 ? "WHERE " . implode(" AND ", $where_clauses) : "";

$stmt = $pdo->prepare("SELECT * FROM customer_alarms {$where_sql} ORDER BY alarm_date DESC");
$stmt->execute($params);
$alarms = $stmt->fetchAll(PDO::FETCH_ASSOC);

// فیلتر رنگ (client-side)
if ($filter_color !== '') {
    $alarms = array_filter($alarms, function($alarm) use ($filter_color) {
        return calculate_alarm_color($alarm['alarm_date']) === $filter_color;
    });
}

// دریافت وضعیت سیستم آلارم
$stmt = $pdo->query("SELECT is_alarm_system_active FROM alarm_system_settings WHERE id = 1 LIMIT 1");
$alarmSystemActive = $stmt ? (bool)$stmt->fetchColumn() : true;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت آلارم‌های مشتریان</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    min-height: 100vh;
    padding: 1.5rem;
    color: #1e293b;
  }

  h1 {
    text-align: center;
    font-weight: 900;
    font-size: 2rem;
    margin-bottom: 2rem;
    background: linear-gradient(90deg, #f59e0b, #d97706);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .container {
    max-width: 1400px;
    margin: 0 auto;
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 0 20px 40px rgba(245, 158, 11, 0.15);
  }

  .alarm-system-toggle {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .toggle-label {
    font-weight: 900;
    font-size: 1.1rem;
    color: #92400e;
  }

  .toggle-switch {
    position: relative;
    display: inline-block;
    width: 60px;
    height: 34px;
  }

  .toggle-switch input {
    opacity: 0;
    width: 0;
    height: 0;
  }

  .slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: .4s;
    border-radius: 34px;
  }

  .slider:before {
    position: absolute;
    content: "";
    height: 26px;
    width: 26px;
    left: 4px;
    bottom: 4px;
    background-color: white;
    transition: .4s;
    border-radius: 50%;
  }

  input:checked + .slider {
    background-color: #10b981;
  }

  input:checked + .slider:before {
    transform: translateX(26px);
  }

  .toolbar {
    display: flex;
    gap: 1rem;
    margin-bottom: 2rem;
    flex-wrap: wrap;
    justify-content: center;
  }

  .toolbar-btn {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    text-decoration: none;
  }

  .toolbar-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(245, 158, 11, 0.4);
  }

  .toolbar-btn.add {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
  }

  .toolbar-btn.export {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
  }

  .toolbar-btn.import {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
  }

  .filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1rem;
    margin-bottom: 2rem;
    padding: 1.5rem;
    background: #fef3e2;
    border-radius: 1rem;
  }

  .filters label {
    font-weight: 700;
    display: block;
    margin-bottom: 0.5rem;
    color: #334155;
  }

  .filters input,
  .filters select {
    width: 100%;
    padding: 0.75rem;
    border: 1.5px solid #cbd5e1;
    border-radius: 0.75rem;
    font-size: 0.95rem;
    transition: all 0.3s ease;
  }

  .filters input:focus,
  .filters select:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.2);
    outline: none;
  }

  .btn-filter {
    background: linear-gradient(90deg, #f59e0b, #d97706);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: transform 0.2s ease;
    grid-column: 1 / -1;
  }

  .btn-filter:hover {
    transform: translateY(-2px);
  }

  .table-container {
    overflow-x: auto;
    border-radius: 1rem;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  table {
    width: 100%;
    border-collapse: collapse;
    background: white;
  }

  thead {
    background: linear-gradient(90deg, #f59e0b, #d97706);
    color: white;
  }

  th {
    padding: 1rem;
    text-align: right;
    font-weight: 900;
    white-space: nowrap;
  }

  td {
    padding: 1rem;
    border-bottom: 1px solid #e2e8f0;
  }

  tr:hover {
    background: #fef3e2;
  }

  .alarm-row.normal {
    background: white;
  }

  .alarm-row.orange {
    background: linear-gradient(90deg, #fed7aa 0%, #fef3e2 100%);
  }

  .alarm-row.red {
    background: linear-gradient(90deg, #fecaca 0%, #fee2e2 100%);
  }

  .status-badge {
    display: inline-block;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    font-weight: 700;
    font-size: 0.85rem;
    white-space: nowrap;
  }

  .btn-action {
    padding: 0.5rem 1rem;
    border: none;
    border-radius: 0.5rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.85rem;
    white-space: nowrap;
  }

  .btn-delete {
    background: #ef4444;
    color: white;
    text-decoration: none;
    display: inline-block;
  }

  .btn-delete:hover {
    background: #dc2626;
  }

  .message {
    padding: 1rem 1.5rem;
    border-radius: 1rem;
    margin-bottom: 1.5rem;
    font-weight: 700;
    text-align: center;
  }

  .success {
    background: #d1fae5;
    color: #065f46;
  }

  .error {
    background: #fee2e2;
    color: #b91c1c;
  }

  .back-link {
    display: inline-block;
    margin-top: 1.5rem;
    color: #f59e0b;
    font-weight: 700;
    text-decoration: none;
    transition: color 0.3s ease;
  }

  .back-link:hover {
    color: #d97706;
  }

  .color-legend {
    display: flex;
    gap: 1rem;
    margin-bottom: 1.5rem;
    padding: 1rem;
    background: #f8fafc;
    border-radius: 0.75rem;
    flex-wrap: wrap;
  }

  .legend-item {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-weight: 600;
    font-size: 0.9rem;
  }

  .legend-box {
    width: 30px;
    height: 20px;
    border-radius: 0.25rem;
    border: 1px solid #cbd5e1;
  }

  .legend-box.normal {
    background: white;
  }

  .legend-box.orange {
    background: #fed7aa;
  }

  .legend-box.red {
    background: #fecaca;
  }

  .modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.6);
    backdrop-filter: blur(5px);
  }

  .modal-content {
    background: white;
    margin: 5% auto;
    padding: 2rem;
    border-radius: 1.5rem;
    width: 90%;
    max-width: 600px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
  }

  .modal h2 {
    font-weight: 900;
    font-size: 1.5rem;
    margin-bottom: 1.5rem;
    color: #1f2937;
  }

  .form-group {
    margin-bottom: 1.5rem;
  }

  .form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 700;
    color: #374151;
  }

  .form-input {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.2s ease;
  }

  .form-input:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  .modal-actions {
    display: flex;
    gap: 1rem;
    margin-top: 2rem;
  }

  .btn-save,
  .btn-cancel {
    flex: 1;
    padding: 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .btn-save {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .btn-save:hover {
    transform: translateY(-2px);
  }

  .btn-cancel {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
  }

  .btn-cancel:hover {
    transform: translateY(-2px);
  }

  .file-upload-wrapper {
    border: 2px dashed #f59e0b;
    border-radius: 1rem;
    padding: 2rem;
    text-align: center;
    background: #fef3e2;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .file-upload-wrapper:hover {
    border-color: #d97706;
    background: #fed7aa;
  }

  .file-upload-wrapper input[type="file"] {
    display: none;
  }

  @media (max-width: 768px) {
    body {
      padding: 1rem;
    }

    h1 {
      font-size: 1.5rem;
    }

    .container {
      padding: 1rem;
    }

    .filters {
      grid-template-columns: 1fr;
    }

    table {
      font-size: 0.85rem;
    }

    th, td {
      padding: 0.75rem 0.5rem;
    }
  }
</style>
</head>
<body>
  <h1>📢 مدیریت آلارم‌های مشتریان</h1>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success"><?= htmlspecialchars($_SESSION["message"]) ?></div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>

  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <div class="container">
    <!-- Toggle سیستم آلارم -->
    <form method="POST" class="alarm-system-toggle">
      <span class="toggle-label">
        <i class="fas fa-power-off"></i>
        سیستم آلارم: <?= $alarmSystemActive ? 'فعال' : 'غیرفعال' ?>
      </span>
      <label class="toggle-switch">
        <input type="checkbox" name="alarm_system_active" <?= $alarmSystemActive ? 'checked' : '' ?> onchange="this.form.submit()">
        <span class="slider"></span>
      </label>
      <input type="hidden" name="toggle_alarm_system" value="1">
    </form>

    <!-- Toolbar -->
    <div class="toolbar">
      <button type="button" class="toolbar-btn add" onclick="openModal('addAlarm')">
        <i class="fas fa-plus"></i>
        افزودن آلارم دستی
      </button>
      <a href="?export_excel=1" class="toolbar-btn export">
        <i class="fas fa-file-excel"></i>
        خروجی Excel
      </a>
      <a href="?download_sample=1" class="toolbar-btn">
        <i class="fas fa-download"></i>
        دانلود نمونه
      </a>
      <button type="button" class="toolbar-btn import" onclick="openModal('importExcel')">
        <i class="fas fa-file-upload"></i>
        Import از Excel
      </button>
    </div>

    <!-- راهنمای رنگ‌ها -->
    <div class="color-legend">
      <div class="legend-item">
        <div class="legend-box normal"></div>
        <span>عادی</span>
      </div>
      <div class="legend-item">
        <div class="legend-box orange"></div>
        <span>1 ماه گذشته</span>
      </div>
      <div class="legend-item">
        <div class="legend-box red"></div>
        <span>2 ماه گذشته</span>
      </div>
    </div>

    <!-- فیلترها -->
    <form method="GET" action="customer_alarms.php" class="filters">
      <div>
        <label>جستجو نام مشتری</label>
        <input type="text" name="search_name" placeholder="نام مشتری..." value="<?= htmlspecialchars($search_name) ?>" />
      </div>

      <div>
        <label>جستجو موبایل</label>
        <input type="text" name="search_mobile" placeholder="موبایل..." value="<?= htmlspecialchars($search_mobile) ?>" />
      </div>

      <div>
        <label>وضعیت</label>
        <select name="filter_status">
          <option value="">همه</option>
          <option value="پیگیری نشده" <?= $filter_status === 'پیگیری نشده' ? 'selected' : '' ?>>پیگیری نشده</option>
          <option value="پیگیری انجام شده - پیامک ارسال شده" <?= $filter_status === 'پیگیری انجام شده - پیامک ارسال شده' ? 'selected' : '' ?>>پیامک ارسال شده</option>
          <option value="پیگیری شده - ناموفق" <?= $filter_status === 'پیگیری شده - ناموفق' ? 'selected' : '' ?>>ناموفق</option>
        </select>
      </div>

      <div>
        <label>رنگ</label>
        <select name="filter_color">
          <option value="">همه</option>
          <option value="normal" <?= $filter_color === 'normal' ? 'selected' : '' ?>>عادی</option>
          <option value="orange" <?= $filter_color === 'orange' ? 'selected' : '' ?>>نارنجی (1 ماه)</option>
          <option value="red" <?= $filter_color === 'red' ? 'selected' : '' ?>>قرمز (2 ماه)</option>
        </select>
      </div>

      <div>
        <label>از تاریخ</label>
        <input type="date" name="filter_date_from" value="<?= htmlspecialchars($filter_date_from) ?>" />
      </div>

      <div>
        <label>تا تاریخ</label>
        <input type="date" name="filter_date_to" value="<?= htmlspecialchars($filter_date_to) ?>" />
      </div>

      <button type="submit" class="btn-filter">
        <i class="fas fa-filter"></i> اعمال فیلتر
      </button>
    </form>

    <!-- جدول آلارم‌ها -->
    <div class="table-container">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>نام مشتری</th>
            <th>کد اشتراک</th>
            <th>موبایل</th>
            <th>محصول</th>
            <th>تعداد</th>
            <th>تاریخ آلارم</th>
            <th>وضعیت</th>
            <th>پیامک</th>
            <th>عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($alarms) === 0): ?>
            <tr>
              <td colspan="10" style="text-align: center; color: #64748b; padding: 2rem;">
                <i class="fas fa-inbox" style="font-size: 3rem; display: block; margin-bottom: 1rem;"></i>
                هیچ آلارمی یافت نشد
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($alarms as $index => $alarm): 
              $color = calculate_alarm_color($alarm['alarm_date']);
            ?>
              <tr class="alarm-row <?= $color ?>">
                <td><?= $index + 1 ?></td>
                <td><?= htmlspecialchars($alarm['customer_name']) ?></td>
                <td><?= htmlspecialchars($alarm['subscription_code'] ?? '-') ?></td>
                <td><?= htmlspecialchars($alarm['mobile'] ?? '-') ?></td>
                <td><?= htmlspecialchars($alarm['product_name']) ?></td>
                <td><?= htmlspecialchars($alarm['quantity'] ?? '1') ?></td>
                <td>
                  <?= htmlspecialchars($alarm['alarm_date_jalali']) ?>
                  <br>
                  <small style="color: #64748b;">(<?= htmlspecialchars($alarm['alarm_date']) ?>)</small>
                </td>
                <td>
                  <span class="status-badge" style="background: <?php
                    if (strpos($alarm['status'], 'ارسال شده') !== false) {
                      echo '#d1fae5; color: #065f46';
                    } elseif (strpos($alarm['status'], 'ناموفق') !== false) {
                      echo '#fee2e2; color: #991b1b';
                    } else {
                      echo '#e2e8f0; color: #334155';
                    }
                  ?>">
                    <?= htmlspecialchars($alarm['status']) ?>
                  </span>
                </td>
                <td>
                  <?php if ($alarm['sms_sent']): ?>
                    <span style="color: #059669; font-weight: 700;">✓ ارسال شده</span>
                  <?php else: ?>
                    <span style="color: #64748b;">✗ ارسال نشده</span>
                  <?php endif; ?>
                  <?php if ($alarm['sms_retry_count'] > 0): ?>
                    <br><small style="color: #ef4444;">تلاش: <?= $alarm['sms_retry_count'] ?></small>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="POST" style="display: inline;">
                    <input type="hidden" name="alarm_id" value="<?= $alarm['id'] ?>" />
                    <input type="hidden" name="update_status" value="1" />
                    <button type="submit" name="status" value="پیگیری با پیامک" class="btn-action" style="background: #3b82f6; color: white; margin-left: 0.5rem;">
                      <i class="fas fa-sms"></i> ارسال
                    </button>
                  </form>
                  <a href="customer_alarms.php?delete_id=<?= $alarm['id'] ?>" 
                     class="btn-action btn-delete" 
                     onclick="return confirm('آیا از حذف این آلارم اطمینان دارید؟')">
                    <i class="fas fa-trash"></i> حذف
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <a href="admin_dashboard.php" class="back-link">
      <i class="fas fa-arrow-right"></i> بازگشت به داشبورد
    </a>
  </div>

  <!-- Modal افزودن آلارم دستی -->
  <div id="addAlarmModal" class="modal">
    <div class="modal-content">
      <h2>
        <i class="fas fa-plus-circle"></i>
        افزودن آلارم دستی
      </h2>
      <form method="POST">
        <div class="form-group">
          <label>نام مشتری *</label>
          <input type="text" name="customer_name" class="form-input" required>
        </div>

        <div class="form-group">
          <label>کد اشتراک</label>
          <input type="text" name="subscription_code" class="form-input">
        </div>

        <div class="form-group">
          <label>موبایل</label>
          <input type="tel" name="mobile" class="form-input" pattern="09\d{9}">
        </div>

        <div class="form-group">
          <label>آدرس</label>
          <input type="text" name="address" class="form-input">
        </div>

        <div class="form-group">
          <label>نام محصول *</label>
          <input type="text" name="product_name" class="form-input" required placeholder="مثال: فیلتر کوکونات">
        </div>

        <div class="form-group">
          <label>تاریخ آلارم (شمسی) *</label>
          <input type="text" name="alarm_date_jalali" class="form-input" required placeholder="1404/08/05" pattern="\d{4}\/\d{1,2}\/\d{1,2}">
          <small style="color: #64748b; font-size: 0.85rem;">فرمت: سال/ماه/روز (مثال: 1404/08/05)</small>
        </div>

        <div class="modal-actions">
          <button type="submit" name="add_manual_alarm" class="btn-save">ذخیره آلارم</button>
          <button type="button" class="btn-cancel" onclick="closeModal('addAlarm')">انصراف</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Import از Excel -->
  <div id="importExcelModal" class="modal">
    <div class="modal-content">
      <h2>
        <i class="fas fa-file-upload"></i>
        وارد کردن آلارم‌ها از Excel
      </h2>
      <form method="POST" enctype="multipart/form-data">
        <div class="form-group">
          <label class="file-upload-wrapper" for="excel_file_input">
            <i class="fas fa-cloud-upload-alt" style="font-size: 3rem; color: #f59e0b; display: block; margin-bottom: 1rem;"></i>
            <p style="font-size: 1.1rem; font-weight: 700; color: #92400e; margin-bottom: 0.5rem;">کلیک کنید یا فایل را بکشید</p>
            <p style="font-size: 0.9rem; color: #b45309;">فرمت: Excel (.xls, .xlsx)</p>
            <input type="file" name="excel_file" id="excel_file_input" accept=".xls,.xlsx,.csv" required>
          </label>
        </div>

        <div style="background: #f0f9ff; border: 2px solid #0ea5e9; border-radius: 0.75rem; padding: 1rem; margin-bottom: 1.5rem;">
          <h4 style="font-weight: 700; color: #0c4a6e; margin-bottom: 0.5rem;">
            <i class="fas fa-info-circle"></i>
            فرمت فایل Excel:
          </h4>
          <ul style="list-style: none; padding: 0; margin: 0; color: #075985;">
            <li>• ستون 1: نام مشتری</li>
            <li>• ستون 2: نام محصول</li>
            <li>• ستون 3: تاریخ آلارم (شمسی - مثال: 1404/08/05)</li>
            <li>• ستون 4: کد اشتراک</li>
            <li>• ستون 5: موبایل</li>
            <li>• ستون 6: تعداد</li>
            <li>• ستون 7: توضیحات</li>
          </ul>
        </div>

        <div class="modal-actions">
          <button type="submit" name="import_excel" class="btn-save">
            <i class="fas fa-upload"></i>
            وارد کردن
          </button>
          <button type="button" class="btn-cancel" onclick="closeModal('importExcel')">انصراف</button>
        </div>
      </form>
    </div>
  </div>

  <script>
  function openModal(type) {
    document.getElementById(type + 'Modal').style.display = 'block';
  }

  function closeModal(type) {
    document.getElementById(type + 'Modal').style.display = 'none';
  }

  window.onclick = function(e) {
    if (e.target.classList.contains('modal')) {
      e.target.style.display = 'none';
    }
  }

  // نمایش نام فایل انتخاب شده
  document.getElementById('excel_file_input')?.addEventListener('change', function(e) {
    const fileName = e.target.files[0]?.name || 'فایل انتخاب نشده';
    const wrapper = this.closest('.file-upload-wrapper');
    let fileNameDisplay = wrapper.querySelector('.file-name-display');
    
    if (!fileNameDisplay) {
      fileNameDisplay = document.createElement('p');
      fileNameDisplay.className = 'file-name-display';
      fileNameDisplay.style.cssText = 'margin-top: 1rem; font-weight: 700; color: #059669;';
      wrapper.appendChild(fileNameDisplay);
    }
    
    fileNameDisplay.innerHTML = `<i class="fas fa-file-excel"></i> ${fileName}`;
  });

  // حذف پیام‌ها پس از 5 ثانیه
  setTimeout(() => {
    const messages = document.querySelectorAll('.message');
    messages.forEach(msg => {
      msg.style.transition = 'all 0.5s ease';
      msg.style.opacity = '0';
      msg.style.transform = 'translateY(-20px)';
      setTimeout(() => msg.remove(), 500);
    });
  }, 5000);
  </script>
</body>
</html>