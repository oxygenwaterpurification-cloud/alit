<?php
// view_sales_invoices.php - نسخه بهینه‌سازی شده با سیستم جستجوی دکمه‌ای
session_start();
require "config.php";

// بهینه‌سازی PHP
ini_set('memory_limit', '256M');
set_time_limit(120);

// بررسی دسترسی
if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ["technician", "admin"])) {
    header("Location: login.php");
    exit;
}

// **رفع مشکل URL:** حذف پارامترهای اضافی
if (isset($_GET['refresh']) && isset($_GET['timestamp'])) {
    $cleanParams = $_GET;
    unset($cleanParams['refresh']);
    unset($cleanParams['timestamp']);
    
    $queryString = http_build_query($cleanParams);
    $redirectUrl = 'view_sales_invoices.php' . ($queryString ? '?' . $queryString : '');
    
    header("Location: $redirectUrl");
    exit;
}

// تابع تبدیل تاریخ میلادی به شمسی (بهینه‌سازی شده)
function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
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
    return [$jy, $jm, $jd];
}

function get_persian_date($date = null) {
    static $cache = [];
    if ($date === null) $date = date('Y-m-d');
    if (isset($cache[$date])) return $cache[$date];
    
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    
    $persian_months = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر',
        5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان',
        9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'
    ];
    
    $cache[$date] = $jd . ' ' . $persian_months[$jm] . ' ' . $jy;
    return $cache[$date];
}

function get_persian_weekday($date = null) {
    if ($date === null) $date = date('Y-m-d');
    $weekday = date('w', strtotime($date));
    $persian_weekdays = [
        0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه',
        4 => 'پنج‌شنبه', 5 => 'جمعه', 6 => 'شنبه'
    ];
    return $persian_weekdays[$weekday];
}

// تعیین لینک بازگشت
$dashboard_link = $_SESSION["role"] === "admin" ? "admin_dashboard.php" : "technician_dashboard.php";

// تشخیص ستون نام کاربر (کش شده)
static $nameColumn = null;
static $technicians = null;

if ($nameColumn === null || $technicians === null) {
    try {
        $checkStmt = $pdo->query("DESCRIBE users");
        $columns = $checkStmt->fetchAll(PDO::FETCH_ASSOC);
        
        $nameColumn = 'username';
        foreach ($columns as $column) {
            if (in_array($column['Field'], ['full_name', 'name', 'display_name', 'real_name', 'first_name'])) {
                $nameColumn = $column['Field'];
                break;
            }
        }
        
        $techniciansQuery = "SELECT id, username, COALESCE({$nameColumn}, username) as display_name FROM users WHERE role IN ('technician', 'admin') ORDER BY display_name";
        $techniciansStmt = $pdo->query($techniciansQuery);
        $technicians = $techniciansStmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $e) {
        $techniciansStmt = $pdo->query("SELECT id, username, username as display_name FROM users WHERE role IN ('technician', 'admin') ORDER BY username");
        $technicians = $techniciansStmt->fetchAll(PDO::FETCH_ASSOC);
        $nameColumn = 'username';
    }
}

// بررسی وجود جدول missions (یکبار)
static $hasMissionsTable = null;
if ($hasMissionsTable === null) {
    try {
        $pdo->query("DESCRIBE missions");
        $hasMissionsTable = true;
    } catch (Exception $e) {
        $hasMissionsTable = false;
    }
}

// **خروجی PDF**
if (isset($_GET['export_pdf'])) {
    $filterStatus = $_GET['filter_status'] ?? 'all';
    $filterTechnician = (int)($_GET['filter_technician'] ?? 0);
    $filterDate = $_GET['filter_date'] ?? 'all';
    
    $whereConditions = [];
    $params = [];
    
    if ($_SESSION["role"] === "admin" && $filterTechnician > 0) {
        if ($hasMissionsTable) {
            $whereConditions[] = "(si.technician_id = ? OR m.technician_id = ?)";
            $params[] = $filterTechnician;
            $params[] = $filterTechnician;
        } else {
            $whereConditions[] = "si.technician_id = ?";
            $params[] = $filterTechnician;
        }
    }
    
    if ($filterStatus === 'active') {
        $whereConditions[] = "si.is_used = 0";
    } elseif ($filterStatus === 'used') {
        $whereConditions[] = "si.is_used = 1";
    }
    
    $today = date('Y-m-d');
    if ($filterDate === 'today') {
        $whereConditions[] = "DATE(si.created_at) = ?";
        $params[] = $today;
    } elseif ($filterDate === 'tomorrow') {
        $whereConditions[] = "DATE(si.created_at) = ?";
        $params[] = date('Y-m-d', strtotime('+1 day'));
    } elseif ($filterDate === 'day_after_tomorrow') {
        $whereConditions[] = "DATE(si.created_at) = ?";
        $params[] = date('Y-m-d', strtotime('+2 days'));
    }
    
    $whereClause = count($whereConditions) > 0 ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    $sql = "SELECT si.*, COUNT(sii.id) as items_count, SUM(sii.price * sii.quantity) as total_amount
            FROM sales_invoices si
            LEFT JOIN sales_invoice_items sii ON si.id = sii.invoice_id
            {$whereClause}
            GROUP BY si.id
            ORDER BY si.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: application/pdf; charset=UTF-8');
    header('Content-Disposition: attachment; filename="invoices_' . date('Y-m-d_H-i-s') . '.pdf"');
    
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8">';
    $html .= '<style>';
    $html .= 'body { font-family: DejaVu Sans, sans-serif; direction: rtl; text-align: right; margin: 20px; }';
    $html .= 'h1 { text-align: center; color: #f59e0b; margin-bottom: 20px; border-bottom: 3px solid #f59e0b; padding-bottom: 10px; }';
    $html .= 'table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 9px; }';
    $html .= 'th { background-color: #f59e0b; color: white; padding: 8px 5px; border: 1px solid #ddd; font-weight: bold; }';
    $html .= 'td { padding: 6px 5px; border: 1px solid #ddd; }';
    $html .= 'tr:nth-child(even) { background-color: #fef3e2; }';
    $html .= '.header-info { background: #fef3e2; padding: 15px; border-radius: 10px; margin-bottom: 20px; border: 2px solid #f59e0b; }';
    $html .= '.footer { text-align: center; margin-top: 30px; font-size: 8px; color: #666; border-top: 1px solid #ddd; padding-top: 10px; }';
    $html .= '.status-active { color: #059669; font-weight: bold; }';
    $html .= '.status-used { color: #6b7280; }';
    $html .= '</style></head><body>';
    
    $html .= '<div class="header-info">';
    $html .= '<h1>گزارش فاکتورهای فروش</h1>';
    $html .= '<p style="text-align: center;">تاریخ: ' . get_persian_date() . ' | ساعت: ' . date('H:i') . '</p>';
    $html .= '<p style="text-align: center;">تعداد فاکتورها: ' . count($invoices) . '</p>';
    $html .= '</div>';
    
    $html .= '<table>';
    $html .= '<thead><tr>';
    $html .= '<th>ردیف</th><th>شماره سند</th><th>نام مشتری</th><th>کد اشتراک</th>';
    $html .= '<th>موبایل</th><th>تعداد آیتم</th><th>مبلغ کل</th><th>وضعیت</th><th>تاریخ</th>';
    $html .= '</tr></thead><tbody>';
    
    $counter = 1;
    foreach ($invoices as $inv) {
        $html .= '<tr>';
        $html .= '<td>' . $counter++ . '</td>';
        $html .= '<td>' . htmlspecialchars($inv['document_number']) . '</td>';
        $html .= '<td>' . htmlspecialchars($inv['customer_name']) . '</td>';
        $html .= '<td>' . htmlspecialchars($inv['subscription_code']) . '</td>';
        $html .= '<td>' . htmlspecialchars($inv['mobile']) . '</td>';
        $html .= '<td>' . $inv['items_count'] . '</td>';
        $html .= '<td>' . number_format($inv['total_amount']) . '</td>';
        $html .= '<td class="' . ($inv['is_used'] ? 'status-used' : 'status-active') . '">';
        $html .= $inv['is_used'] ? 'استفاده شده' : 'فعال';
        $html .= '</td>';
        $html .= '<td>' . get_persian_date(date('Y-m-d', strtotime($inv['created_at']))) . '</td>';
        $html .= '</tr>';
    }
    
    $html .= '</tbody></table>';
    $html .= '<div class="footer">';
    $html .= '<p>سیستم مدیریت فاکتورهای فروش | تولید شده در ' . date('Y/m/d H:i:s') . '</p>';
    $html .= '</div>';
    $html .= '</body></html>';
    
    echo $html;
    exit;
}

// **خروجی Excel**
if (isset($_GET['export_excel'])) {
    $filterStatus = $_GET['filter_status'] ?? 'all';
    $filterTechnician = (int)($_GET['filter_technician'] ?? 0);
    $filterDate = $_GET['filter_date'] ?? 'all';
    
    $whereConditions = [];
    $params = [];
    
    if ($_SESSION["role"] === "admin" && $filterTechnician > 0) {
        if ($hasMissionsTable) {
            $whereConditions[] = "(si.technician_id = ? OR m.technician_id = ?)";
            $params[] = $filterTechnician;
            $params[] = $filterTechnician;
        } else {
            $whereConditions[] = "si.technician_id = ?";
            $params[] = $filterTechnician;
        }
    }
    
    if ($filterStatus === 'active') {
        $whereConditions[] = "si.is_used = 0";
    } elseif ($filterStatus === 'used') {
        $whereConditions[] = "si.is_used = 1";
    }
    
    $today = date('Y-m-d');
    if ($filterDate === 'today') {
        $whereConditions[] = "DATE(si.created_at) = ?";
        $params[] = $today;
    } elseif ($filterDate === 'tomorrow') {
        $whereConditions[] = "DATE(si.created_at) = ?";
        $params[] = date('Y-m-d', strtotime('+1 day'));
    } elseif ($filterDate === 'day_after_tomorrow') {
        $whereConditions[] = "DATE(si.created_at) = ?";
        $params[] = date('Y-m-d', strtotime('+2 days'));
    }
    
    $whereClause = count($whereConditions) > 0 ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    $sql = "SELECT si.*, COUNT(sii.id) as items_count, SUM(sii.price * sii.quantity) as total_amount
            FROM sales_invoices si
            LEFT JOIN sales_invoice_items sii ON si.id = sii.invoice_id
            {$whereClause}
            GROUP BY si.id
            ORDER BY si.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoices_' . date('Y-m-d_H-i-s') . '.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo "\xEF\xBB\xBF";
    echo '<table border="1" style="border-collapse: collapse;">';
    echo '<thead>';
    echo '<tr style="background-color: #f59e0b; color: white; font-weight: bold;">';
    echo '<th>ردیف</th><th>شماره سند</th><th>نام مشتری</th><th>کد اشتراک</th>';
    echo '<th>موبایل</th><th>آدرس</th><th>تعداد آیتم</th><th>مبلغ کل (تومان)</th>';
    echo '<th>وضعیت</th><th>تاریخ ثبت</th>';
    echo '</tr>';
    echo '</thead><tbody>';
    
    $counter = 1;
    foreach ($invoices as $inv) {
        echo '<tr>';
        echo '<td>' . $counter++ . '</td>';
        echo '<td>' . htmlspecialchars($inv['document_number']) . '</td>';
        echo '<td>' . htmlspecialchars($inv['customer_name']) . '</td>';
        echo '<td>' . htmlspecialchars($inv['subscription_code']) . '</td>';
        echo '<td>' . htmlspecialchars($inv['mobile']) . '</td>';
        echo '<td>' . htmlspecialchars($inv['address']) . '</td>';
        echo '<td>' . $inv['items_count'] . '</td>';
        echo '<td>' . number_format($inv['total_amount']) . '</td>';
        echo '<td>' . ($inv['is_used'] ? 'استفاده شده' : 'فعال') . '</td>';
        echo '<td>' . get_persian_date(date('Y-m-d', strtotime($inv['created_at']))) . '</td>';
        echo '</tr>';
    }
    
    echo '</tbody></table>';
    exit;
}

// پارامترهای فیلتر
$filterStatus = $_GET['filter_status'] ?? 'all';
$filterTechnician = (int)($_GET['filter_technician'] ?? 0);
$filterDate = $_GET['filter_date'] ?? 'all';
$currentUserId = $_SESSION["user_id"];
$currentUserRole = $_SESSION["role"];

// ساخت WHERE برای فیلتر
$whereConditions = [];
$params = [];

if ($currentUserRole === "admin" && $filterTechnician > 0) {
    if ($hasMissionsTable) {
        $whereConditions[] = "(si.technician_id = ? OR m.technician_id = ?)";
        $params[] = $filterTechnician;
        $params[] = $filterTechnician;
    } else {
        $whereConditions[] = "si.technician_id = ?";
        $params[] = $filterTechnician;
    }
}

if ($filterStatus === 'active') {
    $whereConditions[] = "si.is_used = 0";
} elseif ($filterStatus === 'used') {
    $whereConditions[] = "si.is_used = 1";
}

$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$dayAfterTomorrow = date('Y-m-d', strtotime('+2 days'));

if ($filterDate === 'today') {
    $whereConditions[] = "DATE(si.created_at) = ?";
    $params[] = $today;
} elseif ($filterDate === 'tomorrow') {
    $whereConditions[] = "DATE(si.created_at) = ?";
    $params[] = $tomorrow;
} elseif ($filterDate === 'day_after_tomorrow') {
    $whereConditions[] = "DATE(si.created_at) = ?";
    $params[] = $dayAfterTomorrow;
}

$whereClause = count($whereConditions) > 0 ? "WHERE " . implode(" AND ", $whereConditions) : "";

// **بهینه‌سازی کوئری: استفاده از LEFT JOIN و GROUP BY**
if ($hasMissionsTable) {
    $sql = "SELECT 
        si.id,
        si.document_number,
        si.customer_name,
        si.subscription_code,
        si.mobile,
        si.address,
        si.is_used,
        si.used_in_mission_id,
        si.created_at,
        si.technician_id,
        CASE 
            WHEN si.is_used = 1 AND si.used_in_mission_id IS NOT NULL THEN 
                COALESCE(mission_tech.{$nameColumn}, mission_tech.username, 'نامشخص')
            ELSE 'استفاده نشده'
        END as mission_technician_name,
        COUNT(sii.id) as items_count,
        SUM(sii.price * sii.quantity) as total_amount
    FROM sales_invoices si
    LEFT JOIN sales_invoice_items sii ON si.id = sii.invoice_id
    LEFT JOIN missions m ON si.used_in_mission_id = m.id
    LEFT JOIN users mission_tech ON m.technician_id = mission_tech.id
    {$whereClause}
    GROUP BY si.id
    ORDER BY si.created_at DESC";
} else {
    $sql = "SELECT 
        si.id,
        si.document_number,
        si.customer_name,
        si.subscription_code,
        si.mobile,
        si.address,
        si.is_used,
        si.used_in_mission_id,
        si.created_at,
        si.technician_id,
        'آماده ماموریت' as mission_technician_name,
        COUNT(sii.id) as items_count,
        SUM(sii.price * sii.quantity) as total_amount
    FROM sales_invoices si
    LEFT JOIN sales_invoice_items sii ON si.id = sii.invoice_id
    {$whereClause}
    GROUP BY si.id
    ORDER BY si.created_at DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// **بهینه‌سازی: دریافت آیتم‌ها یکجا با IN**
$invoiceIds = array_column($invoices, 'id');
$itemsData = [];

if (count($invoiceIds) > 0) {
    $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
    $stmtItems = $pdo->prepare("SELECT invoice_id, name, price, quantity FROM sales_invoice_items WHERE invoice_id IN ($placeholders) ORDER BY invoice_id, id");
    $stmtItems->execute($invoiceIds);
    $allItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($allItems as $item) {
        $itemsData[$item['invoice_id']][] = $item;
    }
}

$persian_date = get_persian_date();
$persian_weekday = get_persian_weekday();
$current_time = date('H:i');

// بررسی عملیات admin (حذف فاکتور)
if ($_SERVER["REQUEST_METHOD"] === "POST" && $_SESSION["role"] === "admin" && isset($_POST["delete_invoice"])) {
    $invoice_id = (int)$_POST["invoice_id"];
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("DELETE FROM sales_invoice_items WHERE invoice_id = ?");
        $stmt->execute([$invoice_id]);
        
        $stmt = $pdo->prepare("DELETE FROM customer_alarms WHERE invoice_id = ?");
        $stmt->execute([$invoice_id]);
        
        $stmt = $pdo->prepare("DELETE FROM customer_product_warranties WHERE invoice_id = ?");
        $stmt->execute([$invoice_id]);
        
        $stmt = $pdo->prepare("DELETE FROM sales_invoices WHERE id = ?");
        $stmt->execute([$invoice_id]);
        
        $pdo->commit();
        $_SESSION["message"] = "فاکتور با موفقیت حذف شد.";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION["error"] = "خطا در حذف فاکتور: " . $e->getMessage();
    }
    
    $redirectUrl = "view_sales_invoices.php?filter_status={$filterStatus}&filter_technician={$filterTechnician}&filter_date={$filterDate}";
    header("Location: {$redirectUrl}");
    exit;
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مشاهده فاکتورهای فروش</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(245, 158, 11, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(217, 119, 6, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(180, 83, 9, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
    overflow-x: hidden;
  }

  .float-shapes {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    overflow: hidden;
    z-index: -1;
    pointer-events: none;
  }

  .shape {
    position: absolute;
    border-radius: 50%;
    animation: float 25s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 120px;
    height: 120px;
    background: linear-gradient(45deg, rgba(245, 158, 11, 0.1), rgba(217, 119, 6, 0.1));
    top: 10%;
    left: 10%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 140px;
    height: 140px;
    background: linear-gradient(45deg, rgba(217, 119, 6, 0.1), rgba(180, 83, 9, 0.1));
    top: 65%;
    right: 8%;
    animation-delay: 8s;
  }

  .shape:nth-child(3) {
    width: 100px;
    height: 100px;
    background: linear-gradient(45deg, rgba(180, 83, 9, 0.1), rgba(245, 158, 11, 0.1));
    bottom: 20%;
    left: 60%;
    animation-delay: 16s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-50px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(30px) rotate(240deg) scale(0.9); }
  }

  .back-dashboard {
    position: fixed;
    top: 1.5rem;
    right: 1.5rem;
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.25rem;
    border-radius: 1rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
    transition: all 0.3s ease;
    z-index: 1000;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
  }

  .back-dashboard:hover {
    transform: translateY(-3px) scale(1.05);
    box-shadow: 0 8px 30px rgba(107, 114, 128, 0.5);
  }

  .date-calendar-section {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 2px solid #0ea5e9;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    text-align: center;
    box-shadow: 0 8px 32px rgba(14, 165, 233, 0.15);
    max-width: 600px;
    margin-left: auto;
    margin-right: auto;
  }

  .date-display {
    font-size: 1.5rem;
    font-weight: 900;
    color: #0c4a6e;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }

  .weekday-display {
    font-size: 1.1rem;
    font-weight: 700;
    color: #0369a1;
    margin-bottom: 0.75rem;
  }

  .time-display {
    font-size: 1rem;
    font-weight: 600;
    color: #075985;
    padding: 0.5rem 1rem;
    background: rgba(255, 255, 255, 0.7);
    border-radius: 0.5rem;
    display: inline-block;
    border: 1px solid #7dd3fc;
  }

  .container {
    max-width: 1400px;
    margin: 0 auto;
    padding-top: 1rem;
  }

  .header {
    text-align: center;
    margin-bottom: 2rem;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 2rem;
    padding: 2rem;
    box-shadow: 
      0 10px 40px rgba(245, 158, 11, 0.2),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  h1 {
    font-weight: 900;
    font-size: 2.5rem;
    margin-bottom: 1rem;
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 50%, #b45309 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
  }

  .filters-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .filters-title {
    font-size: 1.25rem;
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .filters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    margin-bottom: 1.5rem;
  }

  .filter-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .filter-label {
    font-size: 0.9rem;
    font-weight: 700;
    color: #374151;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .filter-select {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #e5e7eb;
    border-radius: 0.75rem;
    font-size: 0.9rem;
    font-weight: 600;
    color: #1f2937;
    background: white;
    transition: all 0.3s ease;
    cursor: pointer;
  }

  .filter-select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    outline: none;
  }

  .filter-actions {
    display: flex;
    gap: 1rem;
    justify-content: center;
    flex-wrap: wrap;
  }

  .filter-btn {
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    text-decoration: none;
  }

  .apply-filter-btn {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
  }

  .apply-filter-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(59, 130, 246, 0.4);
  }

  .clear-filter-btn {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
  }

  .export-btn {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
  }

  .export-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(16, 185, 129, 0.4);
  }

  .active-filters {
    margin-bottom: 1rem;
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
  }

  .active-filter-tag {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
    padding: 0.25rem 0.75rem;
    border-radius: 1rem;
    font-size: 0.8rem;
    font-weight: 600;
    border: 1px solid #3b82f6;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .refresh-section {
    display: flex;
    justify-content: center;
    margin-bottom: 1.5rem;
  }

  .refresh-btn {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 1rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.95rem;
  }

  .refresh-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  /* **استایل‌های سیستم جستجوی دکمه‌ای** */
  .search-section {
    margin-bottom: 2rem;
    position: sticky;
    top: 1rem;
    z-index: 100;
  }

  .search-container {
    max-width: 900px;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 
      0 10px 40px rgba(0, 0, 0, 0.12),
      0 0 0 1px rgba(245, 158, 11, 0.1);
    border: 2px solid transparent;
    transition: all 0.3s ease;
  }

  .search-container:focus-within {
    border-color: #f59e0b;
    box-shadow: 
      0 15px 50px rgba(245, 158, 11, 0.2),
      0 0 0 4px rgba(245, 158, 11, 0.1);
    transform: translateY(-2px);
  }

  .search-type-buttons {
    display: flex;
    gap: 0.75rem;
    margin-bottom: 1rem;
    justify-content: center;
    flex-wrap: wrap;
  }

  .search-type-btn {
    padding: 0.75rem 1.5rem;
    border: 2px solid #e5e7eb;
    border-radius: 0.75rem;
    background: white;
    color: #6b7280;
    font-weight: 700;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .search-type-btn:hover {
    border-color: #f59e0b;
    color: #f59e0b;
    transform: translateY(-2px);
  }

  .search-type-btn.active {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    border-color: #f59e0b;
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
  }

  .search-box {
    position: relative;
    margin-bottom: 1rem;
  }

  input#searchInput {
    width: 100%;
    padding: 1.25rem 3.5rem 1.25rem 3.5rem;
    font-size: 1.1rem;
    border-radius: 1rem;
    border: 2px solid #e5e7eb;
    background: white;
    transition: all 0.3s ease;
    font-weight: 500;
    color: #1f2937;
  }

  input#searchInput:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  input#searchInput::placeholder {
    color: #9ca3af;
    font-weight: 400;
  }

  .search-box::before {
    content: "\f002";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    position: absolute;
    right: 1.25rem;
    top: 50%;
    transform: translateY(-50%);
    color: #f59e0b;
    font-size: 1.25rem;
    pointer-events: none;
    z-index: 2;
  }

  .clear-search-btn {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    border: none;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
    z-index: 2;
  }

  .clear-search-btn:hover {
    transform: translateY(-50%) scale(1.1);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
  }

  .search-results-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.75rem 1rem;
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border-radius: 0.75rem;
    border: 1px solid #f59e0b;
  }

  #searchResultsCount {
    font-size: 0.95rem;
    font-weight: 700;
    color: #92400e;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .search-stats {
    display: flex;
    gap: 1.5rem;
    font-size: 0.85rem;
    color: #78350f;
  }

  .search-stat {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    font-weight: 600;
  }

  .stats-section {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1rem;
    margin-bottom: 2rem;
  }

  .stat-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1rem;
    padding: 1.5rem;
    text-align: center;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
  }

  .stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
  }

  .stat-number {
    font-size: 2rem;
    font-weight: 900;
    color: #f59e0b;
    display: block;
  }

  .stat-label {
    font-size: 0.9rem;
    color: #64748b;
    font-weight: 600;
    margin-top: 0.5rem;
  }

  .invoices-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(420px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
  }

  .invoice-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    will-change: transform;
  }

  .invoice-card.used {
    background: rgba(156, 163, 175, 0.3);
    border: 2px solid #9ca3af;
    opacity: 0.7;
  }

  .invoice-card.hidden {
    display: none !important;
  }

  .invoice-card:not(.used):hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
  }

  .invoice-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
  }

  .invoice-number {
    font-size: 1.25rem;
    font-weight: 900;
    color: #1f2937;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .invoice-status {
    padding: 0.25rem 0.75rem;
    border-radius: 1rem;
    font-size: 0.8rem;
    font-weight: 700;
  }

  .status-active {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    border: 1px solid #6ee7b7;
  }

  .status-used {
    background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
    color: #374151;
    border: 1px solid #d1d5db;
  }

  .customer-info {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
  }

  .info-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.5rem;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 0.75rem;
    transition: all 0.3s ease;
  }

  .info-row:hover {
    background: rgba(245, 158, 11, 0.1);
    transform: translateX(3px);
  }

  .info-icon {
    width: 2rem;
    height: 2rem;
    border-radius: 0.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.875rem;
    color: white;
    flex-shrink: 0;
  }

  .info-icon.customer { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
  .info-icon.subscription { background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); }
  .info-icon.mobile { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
  .info-icon.date { background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); }
  .info-icon.mission-technician { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }

  .info-text {
    flex: 1;
    font-weight: 600;
    color: #374151;
  }

  .persian-date {
    font-size: 0.85rem;
    color: #6b7280;
    font-weight: 600;
    margin-top: 0.25rem;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .invoice-items {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    padding: 1rem;
    margin: 1rem 0;
  }

  .items-header {
    font-size: 0.9rem;
    font-weight: 700;
    color: #475569;
    margin-bottom: 0.75rem;
  }

  .item-detail {
    background: white;
    border-radius: 0.5rem;
    padding: 0.75rem;
    margin-bottom: 0.5rem;
    border: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: all 0.3s ease;
  }

  .item-detail:hover {
    border-color: #f59e0b;
    transform: translateX(3px);
  }

  .item-name {
    font-weight: 600;
    color: #1f2937;
    flex: 1;
  }

  .item-quantity {
    font-size: 0.8rem;
    color: #6b7280;
    margin-right: 0.5rem;
  }

  .item-price {
    font-weight: 700;
    color: #059669;
    font-size: 0.9rem;
  }

  .invoice-summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    padding: 1rem;
    border-radius: 0.75rem;
    border: 1px solid #f59e0b;
  }

  .items-count {
    font-size: 0.9rem;
    color: #92400e;
    font-weight: 600;
  }

  .total-amount {
    font-size: 1.1rem;
    font-weight: 900;
    color: #b45309;
  }

  .invoice-actions {
    display: flex;
    gap: 0.5rem;
    margin-top: 1rem;
  }

  .action-btn {
    flex: 1;
    padding: 0.5rem 1rem;
    border: none;
    border-radius: 0.5rem;
    font-weight: 700;
    font-size: 0.8rem;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    text-align: center;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
  }

  .print-btn {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(139, 92, 246, 0.3);
  }

  .print-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4);
  }

  .admin-actions {
    display: flex;
    gap: 0.5rem;
    margin-top: 0.5rem;
  }

  .edit-btn {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
  }

  .edit-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
  }

  .delete-btn {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
  }

  .delete-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
  }

  .empty-state {
    text-align: center;
    padding: 4rem 2rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1.5rem;
    border: 2px dashed #cbd5e1;
    margin: 2rem 0;
    grid-column: 1 / -1;
  }

  .used-indicator {
    position: absolute;
    top: 1rem;
    left: 1rem;
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: 1rem;
    font-size: 0.7rem;
    font-weight: 700;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .modal {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    opacity: 0;
    visibility: hidden;
    transition: all 0.3s ease;
  }

  .modal.show {
    opacity: 1;
    visibility: visible;
  }

  .modal-content {
    background: white;
    border-radius: 1rem;
    padding: 2rem;
    max-width: 400px;
    width: 90%;
    text-align: center;
    transform: scale(0.8);
    transition: transform 0.3s ease;
  }

  .modal.show .modal-content {
    transform: scale(1);
  }

  .modal-title {
    font-size: 1.5rem;
    font-weight: 900;
    color: #ef4444;
    margin-bottom: 1rem;
  }

  .modal-text {
    color: #6b7280;
    margin-bottom: 2rem;
    line-height: 1.6;
  }

  .modal-actions {
    display: flex;
    gap: 1rem;
  }

  .modal-btn {
    flex: 1;
    padding: 0.75rem;
    border: none;
    border-radius: 0.5rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .modal-btn.confirm {
    background: #ef4444;
    color: white;
  }

  .modal-btn.cancel {
    background: #6b7280;
    color: white;
  }

  .modal-btn:hover {
    transform: translateY(-2px);
  }

  .message {
    max-width: 100%;
    margin: 0 auto 1.5rem;
    padding: 1rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    text-align: center;
    position: fixed;
    top: 2rem;
    left: 50%;
    transform: translateX(-50%);
    z-index: 9999;
    min-width: 300px;
  }

  .success {
    background: #d1fae5;
    color: #065f46;
    box-shadow: 0 4px 12px rgba(6, 95, 70, 0.2);
  }

  .error {
    background: #fee2e2;
    color: #b91c1c;
    box-shadow: 0 4px 12px rgba(185, 28, 28, 0.2);
  }

  @media (max-width: 768px) {
    .back-dashboard {
      top: 1rem;
      right: 1rem;
      padding: 0.5rem 1rem;
      font-size: 0.85rem;
    }

    .header {
      padding: 1.5rem 1rem;
    }

    h1 {
      font-size: 1.75rem;
    }

    .filters-grid {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .invoices-grid {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .stats-section {
      grid-template-columns: repeat(2, 1fr);
    }

    input#searchInput {
      padding: 1rem 3rem 1rem 3rem;
      font-size: 0.95rem;
    }

    .search-container {
      padding: 1rem;
    }

    .search-type-buttons {
      gap: 0.5rem;
    }

    .search-type-btn {
      padding: 0.6rem 1rem;
      font-size: 0.85rem;
    }
  }

  @keyframes slideUp {
    from {
      opacity: 0;
      transform: translateY(30px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  .invoice-card {
    animation: slideUp 0.6s ease-out forwards;
  }
</style>
</head>
<body>
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت به داشبورد
</a>

<div class="date-calendar-section">
  <div class="date-display">
    <i class="fas fa-calendar-alt"></i>
    <?= $persian_date ?>
  </div>
  <div class="weekday-display">
    <?= $persian_weekday ?>
  </div>
  <div class="time-display">
    <i class="fas fa-clock"></i>
    ساعت: <span id="current-time"><?= $current_time ?></span>
  </div>
</div>

<?php if (!empty($_SESSION["message"])): ?>
  <div class="message success">
    <i class="fas fa-check-circle"></i>
    <?= htmlspecialchars($_SESSION["message"]) ?>
  </div>
  <?php unset($_SESSION["message"]); ?>
<?php endif; ?>

<?php if (!empty($_SESSION["error"])): ?>
  <div class="message error">
    <i class="fas fa-exclamation-circle"></i>
    <?= htmlspecialchars($_SESSION["error"]) ?>
  </div>
  <?php unset($_SESSION["error"]); ?>
<?php endif; ?>

<div class="container">
  <div class="header">
    <h1><i class="fas fa-file-invoice"></i> فاکتورهای فروش</h1>
  </div>

  <div class="filters-section">
    <div class="filters-title"><i class="fas fa-filter"></i> فیلترهای جستجو</div>
    
    <form method="GET" id="filtersForm">
      <div class="filters-grid">
        <div class="filter-group">
          <label class="filter-label">
            <i class="fas fa-toggle-on"></i>
            وضعیت فاکتور
          </label>
          <select name="filter_status" class="filter-select">
            <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>همه فاکتورها</option>
            <option value="active" <?= $filterStatus === 'active' ? 'selected' : '' ?>>فعال</option>
            <option value="used" <?= $filterStatus === 'used' ? 'selected' : '' ?>>استفاده شده</option>
          </select>
        </div>

        <?php if ($currentUserRole === "admin"): ?>
        <div class="filter-group">
          <label class="filter-label">
            <i class="fas fa-user-tie"></i>
            تکنسین ماموریت
          </label>
          <select name="filter_technician" class="filter-select">
            <option value="0">همه تکنسین‌ها</option>
            <?php foreach ($technicians as $technician): ?>
              <option value="<?= $technician['id'] ?>" <?= $filterTechnician == $technician['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($technician['display_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>

        <div class="filter-group">
          <label class="filter-label">
            <i class="fas fa-calendar-day"></i>
            فیلتر تاریخ
          </label>
          <select name="filter_date" class="filter-select">
            <option value="all" <?= $filterDate === 'all' ? 'selected' : '' ?>>همه تاریخ‌ها</option>
            <option value="today" <?= $filterDate === 'today' ? 'selected' : '' ?>>امروز</option>
            <option value="tomorrow" <?= $filterDate === 'tomorrow' ? 'selected' : '' ?>>فردا</option>
            <option value="day_after_tomorrow" <?= $filterDate === 'day_after_tomorrow' ? 'selected' : '' ?>>پس‌فردا</option>
          </select>
        </div>
      </div>

      <div class="active-filters">
        <?php
        $activeFilters = [];
        
        if ($filterStatus !== 'all') {
          $statusLabels = ['active' => 'فعال', 'used' => 'استفاده شده'];
          $activeFilters[] = "وضعیت: " . $statusLabels[$filterStatus];
        }
        
        if ($currentUserRole === "admin" && $filterTechnician > 0) {
          $techName = '';
          foreach ($technicians as $tech) {
            if ($tech['id'] == $filterTechnician) {
              $techName = $tech['display_name'];
              break;
            }
          }
          $activeFilters[] = "تکنسین: " . $techName;
        }
        
        if ($filterDate !== 'all') {
          $dateLabels = ['today' => 'امروز', 'tomorrow' => 'فردا', 'day_after_tomorrow' => 'پس‌فردا'];
          $activeFilters[] = "تاریخ: " . $dateLabels[$filterDate];
        }
        
        if (count($activeFilters) > 0):
        ?>
          <span style="font-weight: 700; color: #374151; margin-left: 0.5rem;">فیلترهای فعال:</span>
          <?php foreach ($activeFilters as $filter): ?>
            <span class="active-filter-tag">
              <i class="fas fa-filter"></i>
              <?= htmlspecialchars($filter) ?>
            </span>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="filter-actions">
        <button type="submit" class="filter-btn apply-filter-btn">
          <i class="fas fa-search"></i>
          اعمال فیلتر
        </button>
        <a href="view_sales_invoices.php" class="filter-btn clear-filter-btn">
          <i class="fas fa-times"></i>
          پاک کردن
        </a>
        <a href="?export_excel=1&filter_status=<?= $filterStatus ?>&filter_technician=<?= $filterTechnician ?>&filter_date=<?= $filterDate ?>" class="filter-btn export-btn">
          <i class="fas fa-file-excel"></i>
          خروجی Excel
        </a>
        <a href="?export_pdf=1&filter_status=<?= $filterStatus ?>&filter_technician=<?= $filterTechnician ?>&filter_date=<?= $filterDate ?>" class="filter-btn export-btn">
          <i class="fas fa-file-pdf"></i>
          خروجی PDF
        </a>
      </div>
    </form>
  </div>

  <!-- **سیستم جستجوی دکمه‌ای** -->
  <div class="search-section">
    <div class="search-container">
      <div class="search-type-buttons">
        <button type="button" class="search-type-btn active" data-type="document" onclick="setSearchType('document')">
          <i class="fas fa-file-alt"></i>
          شماره سند
        </button>
        <button type="button" class="search-type-btn" data-type="mobile" onclick="setSearchType('mobile')">
          <i class="fas fa-mobile-alt"></i>
          شماره تلفن
        </button>
        <button type="button" class="search-type-btn" data-type="customer" onclick="setSearchType('customer')">
          <i class="fas fa-user"></i>
          نام مشتری
        </button>
      </div>
      
      <div class="search-box">
        <input 
          type="text" 
          id="searchInput" 
          placeholder="جستجو بر اساس شماره سند..." 
          autocomplete="off"
          spellcheck="false"
        >
        <button type="button" id="clearSearch" class="clear-search-btn" style="display: none;">
          <i class="fas fa-times"></i>
        </button>
      </div>
      
      <div class="search-results-info">
        <span id="searchResultsCount">
          <i class="fas fa-list"></i>
          نمایش <?= count($invoices) ?> فاکتور
        </span>
        <div class="search-stats">
          <span class="search-stat">
            <i class="fas fa-keyboard"></i>
            <span>کلید "/" برای جستجو</span>
          </span>
          <span class="search-stat">
            <i class="fas fa-times-circle"></i>
            <span>ESC برای پاک کردن</span>
          </span>
        </div>
      </div>
    </div>
  </div>

  <div class="refresh-section">
    <button class="refresh-btn" onclick="refreshData()">
      <i class="fas fa-sync-alt" id="refresh-icon"></i>
      بروزرسانی
    </button>
  </div>

  <div class="stats-section">
    <?php
    $totalInvoices = count($invoices);
    $activeInvoices = count(array_filter($invoices, fn($inv) => !$inv['is_used']));
    $usedInvoices = $totalInvoices - $activeInvoices;
    $totalAmount = array_sum(array_column($invoices, 'total_amount'));
    ?>
    <div class="stat-card">
      <span class="stat-number"><?= $totalInvoices ?></span>
      <div class="stat-label">کل فاکتورها</div>
    </div>
    <div class="stat-card">
      <span class="stat-number" style="color: #10b981;"><?= $activeInvoices ?></span>
      <div class="stat-label">فعال</div>
    </div>
    <div class="stat-card">
      <span class="stat-number" style="color: #6b7280;"><?= $usedInvoices ?></span>
      <div class="stat-label">استفاده شده</div>
    </div>
    <div class="stat-card">
      <span class="stat-number" style="color: #059669;"><?= number_format($totalAmount) ?></span>
      <div class="stat-label">مجموع مبلغ (تومان)</div>
    </div>
  </div>

  <div class="invoices-grid" id="invoices-grid">
    <?php if (count($invoices) === 0): ?>
      <div class="empty-state">
        <i class="fas fa-file-invoice" style="font-size: 4rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
        <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
          هیچ فاکتوری یافت نشد
        </h3>
        <p>فیلترهای مختلفی امتحان کنید یا فاکتور جدید ثبت کنید.</p>
      </div>
    <?php else: ?>
      <?php foreach ($invoices as $invoice): ?>
        <?php
        $items = $itemsData[$invoice['id']] ?? [];
        ?>
        <div class="invoice-card <?= $invoice['is_used'] ? 'used' : '' ?>" 
             data-invoice-id="<?= $invoice['id'] ?>"
             data-document-number="<?= strtolower(htmlspecialchars($invoice['document_number'])) ?>" 
             data-customer-name="<?= strtolower(htmlspecialchars($invoice['customer_name'])) ?>" 
             data-mobile="<?= strtolower(htmlspecialchars($invoice['mobile'])) ?>">
          
          <?php if ($invoice['is_used']): ?>
            <div class="used-indicator">
              <i class="fas fa-check"></i>
              استفاده شده
            </div>
          <?php endif; ?>
          
          <div class="invoice-header">
            <div class="invoice-number">
              <i class="fas fa-file-alt"></i>
              سند: <?= htmlspecialchars($invoice['document_number']) ?>
            </div>
            <div class="invoice-status <?= $invoice['is_used'] ? 'status-used' : 'status-active' ?>">
              <?= $invoice['is_used'] ? '🔒 استفاده شده' : '✅ فعال' ?>
            </div>
          </div>
          
          <div class="customer-info">
            <div class="info-row">
              <div class="info-icon customer">
                <i class="fas fa-user"></i>
              </div>
              <div class="info-text">
                <?= htmlspecialchars($invoice['customer_name']) ?>
              </div>
            </div>
            
            <div class="info-row">
              <div class="info-icon subscription">
                <i class="fas fa-id-card"></i>
              </div>
              <div class="info-text">
                <?= htmlspecialchars($invoice['subscription_code']) ?>
              </div>
            </div>
            
            <div class="info-row">
              <div class="info-icon mobile">
                <i class="fas fa-mobile-alt"></i>
              </div>
              <div class="info-text" style="direction: ltr; text-align: left;">
                <?= htmlspecialchars($invoice['mobile']) ?>
              </div>
            </div>

            <div class="info-row">
              <div class="info-icon mission-technician">
                <i class="fas fa-user-cog"></i>
              </div>
              <div class="info-text">
                <?php if ($invoice['is_used'] && $invoice['used_in_mission_id']): ?>
                  تکنسین: <?= htmlspecialchars($invoice['mission_technician_name']) ?>
                <?php else: ?>
                  <span style="color: #6b7280;">آماده تخصیص</span>
                <?php endif; ?>
              </div>
            </div>
            
            <div class="info-row">
              <div class="info-icon date">
                <i class="fas fa-calendar"></i>
              </div>
              <div class="info-text">
                <?= date('H:i', strtotime($invoice['created_at'])) ?>
                <div class="persian-date">
                  <i class="fas fa-calendar-day"></i>
                  <?= get_persian_date(date('Y-m-d', strtotime($invoice['created_at']))) ?>
                </div>
              </div>
            </div>
          </div>

          <?php if (count($items) > 0): ?>
            <div class="invoice-items">
              <div class="items-header">
                <i class="fas fa-list"></i>
                آیتم‌های فاکتور (<?= count($items) ?> مورد)
              </div>
              <?php foreach ($items as $item): ?>
                <div class="item-detail">
                  <div class="item-name"><?= htmlspecialchars($item['name']) ?></div>
                  <div class="item-quantity">تعداد: <?= $item['quantity'] ?></div>
                  <div class="item-price"><?= number_format($item['price'] * $item['quantity']) ?> تومان</div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          
          <div class="invoice-summary">
            <div class="items-count">
              <i class="fas fa-list"></i>
              <?= $invoice['items_count'] ?> آیتم
            </div>
            <div class="total-amount">
              <?= number_format($invoice['total_amount']) ?> تومان
            </div>
          </div>

          <div class="invoice-actions">
            <a href="print_invoice.php?id=<?= $invoice['id'] ?>" target="_blank" class="action-btn print-btn">
              <i class="fas fa-print"></i>
              پرینت
            </a>
          </div>

          <?php if ($_SESSION["role"] === "admin"): ?>
            <div class="admin-actions">
              <a href="edit_invoice.php?id=<?= $invoice['id'] ?>" class="action-btn edit-btn">
                <i class="fas fa-edit"></i>
                ویرایش
              </a>
              <button type="button" class="action-btn delete-btn" onclick="confirmDelete(<?= $invoice['id'] ?>, '<?= htmlspecialchars($invoice['document_number']) ?>')">
                <i class="fas fa-trash"></i>
                حذف
              </button>
            </div>
          <?php endif; ?>
          
          <?php if ($invoice['is_used'] && $invoice['used_in_mission_id']): ?>
            <div style="margin-top: 0.75rem; padding: 0.5rem; background: rgba(239, 68, 68, 0.1); border-radius: 0.5rem; font-size: 0.8rem; color: #dc2626; font-weight: 600; text-align: center;">
              <i class="fas fa-link"></i>
              ماموریت #<?= $invoice['used_in_mission_id'] ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<div class="modal" id="deleteModal">
  <div class="modal-content">
    <div class="modal-title">
      <i class="fas fa-exclamation-triangle"></i>
      تأیید حذف
    </div>
    <div class="modal-text">
      آیا از حذف فاکتور شماره <strong id="deleteInvoiceNumber"></strong> اطمینان دارید؟
      <br><br>
      <span style="color: #ef4444;">این عمل غیرقابل بازگشت است.</span>
    </div>
    <div class="modal-actions">
      <button class="modal-btn cancel" onclick="closeDeleteModal()">انصراف</button>
      <button class="modal-btn confirm" onclick="deleteInvoice()">حذف نهایی</button>
    </div>
  </div>
</div>

<script>
// **سیستم جستجوی دکمه‌ای بهینه‌شده**

let deleteInvoiceId = null;
const searchInput = document.getElementById('searchInput');
const clearSearchBtn = document.getElementById('clearSearch');
const searchResultsCount = document.getElementById('searchResultsCount');
const invoiceCards = document.querySelectorAll('.invoice-card');
const totalInvoices = invoiceCards.length;

// نوع جستجوی فعال (پیش‌فرض: document)
let currentSearchType = 'document';

// Placeholders برای هر نوع جستجو
const placeholders = {
  document: 'جستجو بر اساس شماره سند...',
  mobile: 'جستجو بر اساس شماره تلفن...',
  customer: 'جستجو بر اساس نام مشتری...'
};

// تغییر نوع جستجو
function setSearchType(type) {
  currentSearchType = type;
  
  // بروزرسانی دکمه‌ها
  document.querySelectorAll('.search-type-btn').forEach(btn => {
    btn.classList.remove('active');
  });
  document.querySelector(`[data-type="${type}"]`).classList.add('active');
  
  // بروزرسانی placeholder
  searchInput.placeholder = placeholders[type];
  
  // اجرای مجدد جستجو با نوع جدید
  const query = searchInput.value.trim();
  if (query) {
    performSearch(query);
  }
  
  // فوکوس روی input
  searchInput.focus();
}

// **تابع اصلی جستجو**
function performSearch(query) {
  query = query.toLowerCase().trim();
  
  if (!query) {
    showAllInvoices();
    return;
  }
  
  let visibleCount = 0;
  
  invoiceCards.forEach(card => {
    let isMatch = false;
    
    // جستجو بر اساس نوع انتخابی
    switch(currentSearchType) {
      case 'document':
        const documentNumber = card.dataset.documentNumber || '';
        isMatch = documentNumber.includes(query);
        break;
        
      case 'mobile':
        const mobile = card.dataset.mobile || '';
        isMatch = mobile.includes(query);
        break;
        
      case 'customer':
        const customerName = card.dataset.customerName || '';
        isMatch = customerName.includes(query);
        break;
    }
    
    if (isMatch) {
      card.classList.remove('hidden');
      card.style.display = 'block';
      visibleCount++;
    } else {
      card.classList.add('hidden');
      card.style.display = 'none';
    }
  });
  
  updateSearchStats(visibleCount, query);
  showNoResultsMessage(visibleCount, query);
}

// نمایش همه فاکتورها
function showAllInvoices() {
  invoiceCards.forEach(card => {
    card.classList.remove('hidden');
    card.style.display = 'block';
  });
  
  clearSearchBtn.style.display = 'none';
  updateSearchStats(totalInvoices, '');
  removeNoResultsMessage();
}

// بروزرسانی آمار جستجو
function updateSearchStats(count, query) {
  if (query) {
    const typeLabels = {
      document: 'شماره سند',
      mobile: 'شماره تلفن',
      customer: 'نام مشتری'
    };
    
    searchResultsCount.innerHTML = `
      <i class="fas fa-search"></i>
      ${count} نتیجه یافت شد برای "${typeLabels[currentSearchType]}"
    `;
  } else {
    searchResultsCount.innerHTML = `
      <i class="fas fa-list"></i>
      نمایش ${totalInvoices} فاکتور
    `;
  }
}

// نمایش پیام "نتیجه‌ای یافت نشد"
function showNoResultsMessage(count, query) {
  removeNoResultsMessage();
  
  if (count === 0 && query) {
    const typeLabels = {
      document: 'شماره سند',
      mobile: 'شماره تلفن',
      customer: 'نام مشتری'
    };
    
    const noResultDiv = document.createElement('div');
    noResultDiv.id = 'no-search-results';
    noResultDiv.className = 'empty-state';
    noResultDiv.innerHTML = `
      <i class="fas fa-search" style="font-size: 4rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
      <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem; color: #374151;">
        نتیجه‌ای یافت نشد
      </h3>
      <p style="color: #6b7280;">
        برای ${typeLabels[currentSearchType]} "<strong style="color: #f59e0b;">${query}</strong>" موردی پیدا نشد.
      </p>
      <button onclick="clearSearchInput()" style="margin-top: 1rem; padding: 0.75rem 1.5rem; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; border: none; border-radius: 0.75rem; font-weight: 700; cursor: pointer; transition: all 0.3s ease;">
        <i class="fas fa-times"></i>
        پاک کردن جستجو
      </button>
    `;
    
    document.getElementById('invoices-grid').appendChild(noResultDiv);
  }
}

// حذف پیام "نتیجه‌ای یافت نشد"
function removeNoResultsMessage() {
  const existing = document.getElementById('no-search-results');
  if (existing) existing.remove();
}

// **Event Listeners با Debounce**
let searchTimeout;

searchInput.addEventListener('input', function() {
  const query = this.value.trim();
  
  // نمایش/مخفی کردن دکمه پاک کردن
  clearSearchBtn.style.display = query ? 'flex' : 'none';
  
  // Debounce برای بهبود performance
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    performSearch(query);
  }, 300);
});

// دکمه پاک کردن جستجو
clearSearchBtn.addEventListener('click', clearSearchInput);

function clearSearchInput() {
  searchInput.value = '';
  clearSearchBtn.style.display = 'none';
  performSearch('');
  searchInput.focus();
}

// **Keyboard Shortcuts**
document.addEventListener('keydown', function(e) {
  // "/" برای فوکوس روی جستجو
  if (e.key === '/' && document.activeElement !== searchInput) {
    e.preventDefault();
    searchInput.focus();
    searchInput.select();
  }
  
  // ESC برای پاک کردن جستجو
  if (e.key === 'Escape') {
    if (document.activeElement === searchInput && searchInput.value) {
      clearSearchInput();
    }
  }
  
  // Ctrl/Cmd + F برای جستجو
  if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
    e.preventDefault();
    searchInput.focus();
    searchInput.select();
  }
  
  // کلیدهای 1, 2, 3 برای تغییر سریع نوع جستجو
  if (e.key === '1' && !searchInput.matches(':focus')) {
    setSearchType('document');
  }
  if (e.key === '2' && !searchInput.matches(':focus')) {
    setSearchType('mobile');
  }
  if (e.key === '3' && !searchInput.matches(':focus')) {
    setSearchType('customer');
  }
});

// **تابع بروزرسانی ساعت**
function updateTime() {
  const now = new Date();
  const hours = String(now.getHours()).padStart(2, '0');
  const minutes = String(now.getMinutes()).padStart(2, '0');
  const seconds = String(now.getSeconds()).padStart(2, '0');
  
  const timeDisplay = document.getElementById('current-time');
  if (timeDisplay) {
    timeDisplay.textContent = `${hours}:${minutes}:${seconds}`;
  }
}

// **تابع بروزرسانی صفحه**
function refreshData() {
  const refreshBtn = document.querySelector('.refresh-btn');
  const refreshIcon = document.getElementById('refresh-icon');
  
  refreshBtn.style.opacity = '0.6';
  refreshBtn.style.pointerEvents = 'none';
  refreshIcon.classList.add('fa-spin');
  
  const url = new URL(window.location.href);
  url.searchParams.delete('refresh');
  url.searchParams.delete('timestamp');
  
  setTimeout(() => {
    window.location.href = url.toString();
  }, 500);
}

// **حذف فاکتور**
function confirmDelete(invoiceId, documentNumber) {
  deleteInvoiceId = invoiceId;
  document.getElementById('deleteInvoiceNumber').textContent = documentNumber;
  document.getElementById('deleteModal').classList.add('show');
}

function closeDeleteModal() {
  document.getElementById('deleteModal').classList.remove('show');
  deleteInvoiceId = null;
}

function deleteInvoice() {
  if (!deleteInvoiceId) return;
  
  const form = document.createElement('form');
  form.method = 'POST';
  form.style.display = 'none';
  
  const invoiceIdInput = document.createElement('input');
  invoiceIdInput.type = 'hidden';
  invoiceIdInput.name = 'invoice_id';
  invoiceIdInput.value = deleteInvoiceId;
  
  const deleteInput = document.createElement('input');
  deleteInput.type = 'hidden';
  deleteInput.name = 'delete_invoice';
  deleteInput.value = '1';
  
  form.appendChild(invoiceIdInput);
  form.appendChild(deleteInput);
  document.body.appendChild(form);
  
  form.submit();
}

// بستن modal با کلیک روی backdrop
document.getElementById('deleteModal').addEventListener('click', function(e) {
  if (e.target === this) {
    closeDeleteModal();
  }
});

// **Initialization**
document.addEventListener('DOMContentLoaded', function() {
  // شروع ساعت
  setInterval(updateTime, 1000);
  updateTime();
  
  // فوکوس خودکار روی جستجو
  setTimeout(() => {
    searchInput.focus();
  }, 500);
  
  // حذف خودکار پیام‌ها بعد از 5 ثانیه
  setTimeout(() => {
    document.querySelectorAll('.message').forEach(msg => {
      msg.style.transition = 'all 0.5s ease';
      msg.style.opacity = '0';
      msg.style.transform = 'translateY(-20px)';
      setTimeout(() => msg.remove(), 500);
    });
  }, 5000);
});

// **Console log برای راهنمایی**
console.log('%c🔍 سیستم جستجوی دکمه‌ای فعال است!', 'color: #f59e0b; font-size: 14px; font-weight: bold;');
console.log('%cکلیدهای میانبر:', 'color: #3b82f6; font-weight: bold;');
console.log('  / → فوکوس روی جستجو');
console.log('  ESC → پاک کردن جستجو');
console.log('  1 → جستجو بر اساس شماره سند');
console.log('  2 → جستجو بر اساس شماره تلفن');
console.log('  3 → جستجو بر اساس نام مشتری');
</script>
</body>
</html>