<?php
// admin_mission_register.php - نسخه با فیلتر تکنسین و تاریخ/ساعت فارسی
session_start();
require "config.php";

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// بررسی دسترسی - فقط ادمین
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

function get_jalali_date_formatted($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

// تابع دریافت تاریخ و ساعت فارسی کامل
function get_jalali_datetime_now() {
    $now = new DateTime();
    $date = $now->format('Y-m-d');
    $time = $now->format('H:i:s');
    
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    
    return sprintf('%04d/%02d/%02d - %s', $jy, $jm, $jd, $time);
}

// ⭐ پردازش اختصاص تکنسین به فاکتورها
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['assign_technician'])) {
    $selected_invoices = $_POST['selected_invoices'] ?? [];
    $technician_id = (int)($_POST['technician_id'] ?? 0);
    
    if (count($selected_invoices) > 0 && $technician_id > 0) {
        try {
            $pdo->beginTransaction();
            
            // بررسی و ایجاد ستون‌ها در صورت نیاز
            try {
                $stmtCheck = $pdo->query("SHOW COLUMNS FROM sales_invoices LIKE 'assigned_technician_id'");
                if (!$stmtCheck->fetch()) {
                    $pdo->exec("ALTER TABLE sales_invoices ADD COLUMN assigned_technician_id INT NULL AFTER technician_id, ADD INDEX idx_assigned_technician (assigned_technician_id)");
                    error_log("✅ ستون assigned_technician_id ایجاد شد");
                }
                
                $stmtCheck2 = $pdo->query("SHOW COLUMNS FROM sales_invoices LIKE 'assignment_datetime'");
                if (!$stmtCheck2->fetch()) {
                    $pdo->exec("ALTER TABLE sales_invoices ADD COLUMN assignment_datetime DATETIME NULL AFTER assigned_technician_id");
                    error_log("✅ ستون assignment_datetime ایجاد شد");
                }
            } catch (Exception $e) {
                error_log("⚠️ خطا در بررسی/ایجاد ستون: " . $e->getMessage());
            }
            
            $jalaliDatetime = get_jalali_datetime_now();
            $currentDatetime = date('Y-m-d H:i:s');
            
            $placeholders = str_repeat('?,', count($selected_invoices) - 1) . '?';
            $stmt = $pdo->prepare("UPDATE sales_invoices SET assigned_technician_id = ?, assignment_datetime = ? WHERE id IN ($placeholders) AND is_used = 0");
            $params = array_merge([$technician_id, $currentDatetime], $selected_invoices);
            $stmt->execute($params);
            
            $affected = $stmt->rowCount();
            
            $pdo->commit();
            
            $_SESSION["message"] = "✅ {$affected} فاکتور به تکنسین در تاریخ {$jalaliDatetime} اختصاص داده شد.";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("❌ خطا در اختصاص: " . $e->getMessage());
            $_SESSION["error"] = "خطا در اختصاص تکنسین: " . $e->getMessage();
        }
        
        header("Location: admin_mission_register.php");
        exit;
    }
}

// ⭐ پردازش ثبت ماموریت
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'register_mission' || $action === 'edit_mission') {
        $mission_id = isset($_POST['mission_id']) && $_POST['mission_id'] !== '' ? (int)$_POST['mission_id'] : 0;
        $invoice_id = (int)($_POST["invoice_id"] ?? 0);
        $technician_id = (int)($_POST["technician_id"] ?? 0);
        $discount = (int)($_POST["discount"] ?? 0);
        $payment_status = $_POST["payment_status"] ?? "paid";
        $description = trim($_POST["description"] ?? "");
        $items = $_POST["items"] ?? [];

        if ($invoice_id <= 0 || $technician_id <= 0) {
            $_SESSION["error"] = "لطفا فاکتور و تکنسین را انتخاب کنید.";
            header("Location: admin_mission_register.php");
            exit;
        }

        try {
            $pdo->beginTransaction();

            // بررسی ستون registered_datetime_jalali
            try {
                $stmtCheck = $pdo->query("SHOW COLUMNS FROM missions LIKE 'registered_datetime_jalali'");
                if (!$stmtCheck->fetch()) {
                    $pdo->exec("ALTER TABLE missions ADD COLUMN registered_datetime_jalali VARCHAR(50) NULL AFTER description");
                    error_log("✅ ستون registered_datetime_jalali ایجاد شد");
                }
            } catch (Exception $e) {
                error_log("⚠️ خطا در بررسی/ایجاد ستون: " . $e->getMessage());
            }

            $stmtInvoice = $pdo->prepare("SELECT * FROM sales_invoices WHERE id = ?");
            $stmtInvoice->execute([$invoice_id]);
            $invoice = $stmtInvoice->fetch(PDO::FETCH_ASSOC);

            if (!$invoice) {
                throw new Exception("فاکتور یافت نشد.");
            }

            $jalaliDatetime = get_jalali_datetime_now();
            $mission_status = ($payment_status === 'paid') ? 'pending' : 'awaiting_payment';
            
            if ($action === 'edit_mission' && $mission_id > 0) {
                $stmtDeleteItems = $pdo->prepare("DELETE FROM mission_items WHERE mission_id = ?");
                $stmtDeleteItems->execute([$mission_id]);
                
                $stmtUpdateMission = $pdo->prepare("
                    UPDATE missions 
                    SET technician_id = ?, discount = ?, payment_status = ?, status = ?, description = ?, registered_datetime_jalali = ?
                    WHERE id = ?
                ");
                $stmtUpdateMission->execute([
                    $technician_id,
                    $discount,
                    $payment_status,
                    $mission_status,
                    $description,
                    $jalaliDatetime,
                    $mission_id
                ]);
                
            } else {
                $stmtMission = $pdo->prepare("
                    INSERT INTO missions 
                    (technician_id, customer_name, subscription_code, mobile, address, document_number, discount, payment_status, status, description, registered_datetime_jalali, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmtMission->execute([
                    $technician_id,
                    $invoice["customer_name"],
                    $invoice["subscription_code"],
                    $invoice["mobile"],
                    $invoice["address"],
                    $invoice["document_number"],
                    $discount,
                    $payment_status,
                    $mission_status,
                    $description,
                    $jalaliDatetime
                ]);
                $mission_id = $pdo->lastInsertId();
            }

            $stmtItem = $pdo->prepare("
                INSERT INTO mission_items (mission_id, name, price, quantity, type, category, status_open) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $totalAmount = 0;
            $returnedCount = 0;
            $warrantyCount = 0;

            foreach ($items as $item) {
                if (!isset($item['selected']) || $item['selected'] != '1') continue;

                $name = trim($item["name"] ?? "");
                if (empty($name)) continue;
                
                $price = (int)($item["price"] ?? 0);
                $quantity = (int)($item["quantity"] ?? 1);
                $type = ($item["type"] ?? "+") === "-" ? "-" : "+";
                $category = $item["category"] ?? "manual";
                $status_open = 1;

                if (in_array($category, ['returned', 'warranty'])) {
                    $price = 1;
                }

                $stmtItem->execute([$mission_id, $name, $price, $quantity, $type, $category, $status_open]);

                $amount = $price * $quantity;
                if ($type === "-") {
                    $amount = -$amount;
                }
                $totalAmount += $amount;

                if ($category === "returned") {
                    $returnedCount += $quantity;
                } elseif ($category === "warranty") {
                    $warrantyCount += $quantity;
                }
            }

            if ($discount > 0) {
                $totalAmount += $discount;
            }

            $stmtMarkUsed = $pdo->prepare("UPDATE sales_invoices SET is_used = 1, used_in_mission_id = ? WHERE id = ?");
            $stmtMarkUsed->execute([$mission_id, $invoice_id]);

            $pdo->commit();

            $successMessage = "ماموریت شماره {$mission_id} در تاریخ {$jalaliDatetime} با موفقیت ثبت شد.";
            if ($returnedCount > 0) {
                $successMessage .= " ({$returnedCount} برگشتی)";
            }
            if ($warrantyCount > 0) {
                $successMessage .= " ({$warrantyCount} گارانتی)";
            }

            $_SESSION["message"] = $successMessage;
            header("Location: admin_mission_register.php");
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION["error"] = "خطا: " . $e->getMessage();
            header("Location: admin_mission_register.php");
            exit;
        }
    }
}

// دریافت فیلتر و جستجو
$date_filter = $_GET['date_filter'] ?? 'all';
$status_filter = $_GET['status_filter'] ?? 'all';
$assigned_technician_filter = isset($_GET['assigned_technician']) ? (int)$_GET['assigned_technician'] : 0;
$search_term = trim($_GET['search'] ?? '');
$search_field = $_GET['search_field'] ?? 'subscription_code';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 60;
$offset = ($page - 1) * $per_page;

// شرط جستجو
$where_conditions = [];
$params = [];

if (!empty($search_term)) {
    $validFields = ['subscription_code', 'document_number', 'customer_name', 'mobile'];
    if (in_array($search_field, $validFields)) {
        $where_conditions[] = "si.{$search_field} LIKE ?";
        $params[] = "%{$search_term}%";
    }
} else {
    switch ($date_filter) {
        case 'today':
            $todayJalali = get_jalali_date_formatted(date('Y-m-d'));
            $where_conditions[] = "si.invoice_date_jalali = ?";
            $params[] = $todayJalali;
            break;
        case 'yesterday':
            $yesterdayDate = date('Y-m-d', strtotime('-1 day'));
            $yesterdayJalali = get_jalali_date_formatted($yesterdayDate);
            $where_conditions[] = "si.invoice_date_jalali = ?";
            $params[] = $yesterdayJalali;
            break;
        case '2days':
            $twoDaysAgoDate = date('Y-m-d', strtotime('-2 days'));
            $twoDaysAgoJalali = get_jalali_date_formatted($twoDaysAgoDate);
            $where_conditions[] = "si.invoice_date_jalali = ?";
            $params[] = $twoDaysAgoJalali;
            break;
        case 'week':
            $where_conditions[] = "si.invoice_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            break;
        case 'month':
            $where_conditions[] = "MONTH(si.invoice_date) = MONTH(CURDATE()) AND YEAR(si.invoice_date) = YEAR(CURDATE())";
            break;
    }
}

if ($status_filter === 'unused') {
    $where_conditions[] = "si.is_used = 0";
} elseif ($status_filter === 'used') {
    $where_conditions[] = "si.is_used = 1";
}

// ⭐ فیلتر براساس تکنسین اختصاص‌داده‌شده
if ($assigned_technician_filter > 0) {
    $where_conditions[] = "si.assigned_technician_id = ?";
    $params[] = $assigned_technician_filter;
}

$where_clause = count($where_conditions) > 0 ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// محاسبه تعداد کل
$countQuery = "SELECT COUNT(*) FROM sales_invoices si {$where_clause}";
$stmtCount = $pdo->prepare($countQuery);
$stmtCount->execute($params);
$total_invoices = $stmtCount->fetchColumn();
$total_pages = ceil($total_invoices / $per_page);

// دریافت فاکتورها
$query = "
    SELECT 
        si.id,
        si.document_number,
        si.invoice_date,
        si.invoice_date_jalali,
        si.customer_name,
        si.subscription_code,
        si.mobile,
        si.address,
        si.total_amount,
        si.discount_amount,
        si.is_used,
        si.used_in_mission_id,
        si.assigned_technician_id,
        si.assignment_datetime,
        m.id as mission_id,
        m.status as mission_status,
        m.registered_datetime_jalali,
        COALESCE(u.first_name, u.username) as technician_name,
        COALESCE(u2.first_name, u2.username) as assigned_technician_name
    FROM sales_invoices si
    LEFT JOIN missions m ON si.used_in_mission_id = m.id
    LEFT JOIN users u ON m.technician_id = u.id
    LEFT JOIN users u2 ON si.assigned_technician_id = u2.id
    {$where_clause}
    ORDER BY si.assigned_technician_id IS NOT NULL DESC, si.invoice_date DESC, si.id DESC
    LIMIT {$per_page} OFFSET {$offset}
";

$stmtInvoices = $pdo->prepare($query);
$stmtInvoices->execute($params);
$invoices = $stmtInvoices->fetchAll(PDO::FETCH_ASSOC);

// دریافت لیست تکنسین‌ها
$stmtTechnicians = $pdo->query("
    SELECT id, COALESCE(first_name, username) as name 
    FROM users 
    WHERE role = 'technician' 
    ORDER BY name
");
$technicians = $stmtTechnicians->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ثبت ماموریت از فاکتورها</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  * { margin: 0; padding: 0; box-sizing: border-box; }

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
  }

  .back-dashboard {
    position: fixed;
    top: 1rem;
    left: 1rem;
    z-index: 1000;
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.25rem;
    border-radius: 1rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .back-dashboard:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 30px rgba(107, 114, 128, 0.5);
  }

  h1 {
    text-align: center;
    font-weight: 900;
    font-size: 2rem;
    margin-bottom: 2rem;
    background: linear-gradient(90deg, #3b82f6, #2563eb);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    user-select: none;
  }

  .technician-assignment-section {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border: 2px solid #10b981;
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(16, 185, 129, 0.12);
  }

  .technician-assignment-section h3 {
    font-size: 1.3rem;
    font-weight: 900;
    color: #065f46;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .assignment-form {
    display: flex;
    gap: 1rem;
    align-items: flex-end;
    flex-wrap: wrap;
  }

  .assignment-form > div {
    flex: 1;
    min-width: 250px;
  }

  .assignment-form label {
    display: block;
    font-weight: 700;
    color: #065f46;
    margin-bottom: 0.5rem;
    font-size: 0.95rem;
  }

  .assignment-form select {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #10b981;
    border-radius: 0.75rem;
    font-size: 1rem;
    font-weight: 600;
    background: white;
  }

  .assignment-form select:focus {
    border-color: #059669;
    box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1);
    outline: none;
  }

  .btn-assign {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.75rem 2rem;
    border-radius: 0.75rem;
    font-weight: 900;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
    white-space: nowrap;
  }

  .btn-assign:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .btn-assign:disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }

  .selected-count {
    background: rgba(255, 255, 255, 0.9);
    padding: 0.75rem 1rem;
    border-radius: 0.75rem;
    font-weight: 700;
    color: #059669;
    border: 2px solid #10b981;
    min-width: 150px;
    text-align: center;
  }

  .filter-section {
    background: white;
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
  }

  .filter-row {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    margin-bottom: 1rem;
  }

  .filter-row select {
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    font-weight: 600;
    transition: all 0.3s ease;
  }

  .filter-row select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    outline: none;
  }

  .search-container {
    display: flex;
    gap: 0.75rem;
    align-items: center;
    flex-wrap: wrap;
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 2px solid #3b82f6;
    border-radius: 1rem;
    padding: 1rem;
  }

  .search-field-buttons {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
  }

  .search-field-btn {
    background: white;
    color: #64748b;
    padding: 0.5rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.85rem;
  }

  .search-field-btn:hover {
    border-color: #3b82f6;
  }

  .search-field-btn.active {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    border-color: #3b82f6;
    box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
  }

  .search-input-wrapper {
    flex: 1;
    min-width: 250px;
    display: flex;
    gap: 0.5rem;
    align-items: center;
  }

  .search-input {
    flex: 1;
    padding: 0.75rem 1rem;
    border: 2px solid #3b82f6;
    border-radius: 0.75rem;
    font-size: 1rem;
    font-weight: 600;
    transition: all 0.3s ease;
  }

  .search-input:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.2);
    outline: none;
  }

  .search-btn {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    border: none;
    border-radius: 0.75rem;
    padding: 0.75rem 1.5rem;
    cursor: pointer;
    font-weight: 700;
    transition: all 0.3s ease;
    white-space: nowrap;
  }

  .search-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
  }

  .clear-search-btn {
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 1rem;
    cursor: pointer;
    font-size: 0.85rem;
    font-weight: 700;
    transition: all 0.3s ease;
  }

  .clear-search-btn:hover {
    background: #dc2626;
  }

  .invoices-table {
    background: white;
    border-radius: 1.5rem;
    overflow: hidden;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
  }

  table {
    width: 100%;
    border-collapse: collapse;
  }

  thead {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
  }

  thead th {
    padding: 1rem;
    color: white;
    font-weight: 900;
    font-size: 0.9rem;
    text-align: center;
  }

  tbody td {
    padding: 1rem;
    border-bottom: 1px solid #e5e7eb;
    text-align: center;
    font-size: 0.85rem;
  }

  tbody tr:hover {
    background: #f8fafc;
  }

  tbody tr.assigned {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
  }

  tbody tr.assigned:hover {
    background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
  }

  .invoice-checkbox {
    width: 20px;
    height: 20px;
    cursor: pointer;
    accent-color: #10b981;
  }

  .invoice-checkbox:disabled {
    cursor: not-allowed;
    opacity: 0.5;
  }

  .btn-register {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
    font-size: 0.8rem;
  }

  .btn-register:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .btn-edit {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
    font-size: 0.8rem;
  }

  .btn-edit:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(245, 158, 11, 0.4);
  }

  .badge-assigned {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-block;
  }

  .badge-used {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-block;
  }

  .badge-available {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-block;
  }

  .badge-pending {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-block;
  }

  .pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 0.5rem;
    margin-top: 2rem;
    flex-wrap: wrap;
  }

  .pagination a,
  .pagination span {
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    font-weight: 700;
    transition: all 0.3s ease;
    text-decoration: none;
  }

  .pagination a {
    background: white;
    color: #3b82f6;
    border: 2px solid #3b82f6;
  }

  .pagination a:hover {
    background: #3b82f6;
    color: white;
    transform: translateY(-2px);
  }

  .pagination span.current {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    border: 2px solid #3b82f6;
  }

  .pagination span.disabled {
    background: #e2e8f0;
    color: #94a3b8;
    border: 2px solid #e2e8f0;
    cursor: not-allowed;
  }

  .modal {
    display: none;
    position: fixed;
    z-index: 1001;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(5px);
  }

  .modal-content {
    background: white;
    margin: 2% auto;
    padding: 2rem;
    border-radius: 1.5rem;
    width: 90%;
    max-width: 1000px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
  }

  .close-modal {
    color: #aaa;
    float: left;
    font-size: 2rem;
    font-weight: 700;
    cursor: pointer;
    transition: color 0.3s ease;
  }

  .close-modal:hover {
    color: #000;
  }

  .modal-header {
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid #e5e7eb;
  }

  .modal-header h2 {
    font-size: 1.5rem;
    font-weight: 900;
    color: #1f2937;
  }

  .customer-info-box {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 2px solid #3b82f6;
    border-radius: 1rem;
    padding: 1rem;
    margin-bottom: 1.5rem;
  }

  .customer-info-box .info-row {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    margin-bottom: 0.5rem;
  }

  .customer-info-box .info-item {
    flex: 1;
    min-width: 200px;
  }

  .customer-info-box .label {
    font-weight: 700;
    color: #1e40af;
    font-size: 0.85rem;
  }

  .customer-info-box .value {
    color: #1f2937;
    font-size: 0.95rem;
    font-weight: 600;
  }

  .items-section {
    margin-bottom: 1.5rem;
  }

  .items-section h3 {
    font-size: 1.2rem;
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 1rem;
  }

  .item-card {
    background: #f8fafc;
    border: 2px solid #e2e8f0;
    border-radius: 1rem;
    padding: 1rem;
    margin-bottom: 1rem;
    transition: all 0.3s ease;
  }

  .item-card:hover {
    border-color: #3b82f6;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
  }

  .item-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 0.75rem;
  }

  .item-name {
    font-weight: 900;
    color: #1f2937;
    font-size: 1rem;
  }

  .btn-remove-item {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.4rem 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.75rem;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
  }

  .btn-remove-item:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
  }

  .item-controls {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 0.75rem;
    margin-bottom: 0.75rem;
  }

  .item-controls label {
    font-size: 0.8rem;
    font-weight: 700;
    color: #64748b;
    margin-bottom: 0.25rem;
  }

  .item-controls input,
  .item-controls select {
    padding: 0.5rem;
    border: 1px solid #cbd5e1;
    border-radius: 0.5rem;
    font-size: 0.85rem;
    font-weight: 600;
    width: 100%;
  }

  .action-buttons {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 0.5rem;
  }

  .action-btn {
    padding: 0.5rem;
    border: none;
    border-radius: 0.5rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.75rem;
  }

  .action-btn.positive {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .action-btn.negative {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
  }

  .action-btn.returned {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
  }

  .action-btn.warranty {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
  }

  .action-btn.selected {
    transform: scale(1.05);
    box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.8), 0 4px 12px rgba(0, 0, 0, 0.3);
  }

  .settings-section {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1rem;
    margin-bottom: 1.5rem;
  }

  .settings-section h3 {
    font-size: 1.1rem;
    font-weight: 900;
    color: #92400e;
    margin-bottom: 1rem;
  }

  .form-group {
    margin-bottom: 1rem;
  }

  .form-group label {
    display: block;
    font-weight: 700;
    color: #1f2937;
    margin-bottom: 0.5rem;
  }

  .form-group input,
  .form-group select,
  .form-group textarea {
    width: 100%;
    padding: 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 0.95rem;
    font-weight: 600;
  }

  .payment-status-options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
  }

  .payment-option {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .payment-option:hover {
    border-color: #3b82f6;
    background: #f8fafc;
  }

  .payment-option input[type="radio"] {
    width: auto;
    margin: 0;
  }

  .registrar-options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    margin-top: 0.5rem;
  }

  .registrar-option {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .registrar-option:hover {
    border-color: #8b5cf6;
    background: #f8fafc;
  }

  .registrar-option input[type="radio"] {
    width: auto;
    margin: 0;
  }

  .total-sum {
    background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
    border: 2px solid #6366f1;
    border-radius: 1rem;
    padding: 1rem;
    text-align: center;
    font-size: 1.2rem;
    font-weight: 900;
    color: #312e81;
    margin-bottom: 1.5rem;
  }

  .modal-footer {
    display: flex;
    gap: 1rem;
    justify-content: flex-end;
    padding-top: 1.5rem;
    border-top: 2px solid #e5e7eb;
  }

  .btn-submit {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.75rem 2rem;
    border-radius: 0.75rem;
    font-weight: 900;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
  }

  .btn-submit:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .btn-cancel {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 2rem;
    border-radius: 0.75rem;
    font-weight: 900;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
  }

  .btn-cancel:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .btn-add-manual {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
    margin-bottom: 1rem;
    width: 100%;
  }

  .btn-add-manual:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(139, 92, 246, 0.4);
  }

  .message {
    max-width: 1200px;
    margin: 0 auto 1.5rem;
    padding: 1rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    text-align: center;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  .success {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    border: 1px solid #6ee7b7;
  }

  .error {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c;
    border: 1px solid #fca5a5;
  }

  .datetime-badge {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-block;
    margin-top: 0.25rem;
  }

  @keyframes fadeOut {
    from { opacity: 1; transform: scale(1); }
    to { opacity: 0; transform: scale(0.8); }
  }

  @media (max-width: 768px) {
    .assignment-form { flex-direction: column; }
    .assignment-form > div { width: 100%; }
    .filter-row { flex-direction: column; }
    .filter-row select { width: 100%; }
    .search-field-buttons { width: 100%; }
    .search-field-btn { flex: 1; }
    .action-buttons { grid-template-columns: repeat(2, 1fr); }
    .payment-status-options { grid-template-columns: 1fr; }
    .registrar-options { grid-template-columns: 1fr; }
    .modal-content { width: 95%; padding: 1rem; margin: 5% auto; }
    .modal-footer { flex-direction: column; }
    .btn-submit, .btn-cancel { width: 100%; }
    .pagination { font-size: 0.85rem; }
  }
</style>
</head>
<body>

<a href="admin_dashboard.php" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت
</a>

<div style="max-width: 1400px; margin: 0 auto; padding-top: 1rem;">
  <h1>
    <i class="fas fa-clipboard-check"></i>
    ثبت ماموریت از فاکتورها
  </h1>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success">
      <i class="fas fa-check-circle"></i>
      <?= htmlspecialchars($_SESSION["message"]) ?>
    </div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>

  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error">
      <i class="fas fa-exclamation-triangle"></i>
      <?= htmlspecialchars($_SESSION["error"]) ?>
    </div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <!-- بخش اختصاص تکنسین -->
  <div class="technician-assignment-section">
    <h3>
      <i class="fas fa-user-tie"></i>
      اختصاص فاکتورها به تکنسین
    </h3>
    <form method="POST" id="assignmentForm" class="assignment-form">
      <input type="hidden" name="assign_technician" value="1" />
      
      <div>
        <label>
          <i class="fas fa-users"></i>
          انتخاب تکنسین
        </label>
        <select name="technician_id" id="assignment_technician_id" required>
          <option value="">-- انتخاب کنید --</option>
          <?php foreach ($technicians as $tech): ?>
            <option value="<?= $tech['id'] ?>"><?= htmlspecialchars($tech['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      
      <div class="selected-count" id="selectedCount">
        <i class="fas fa-check-square"></i>
        0 فاکتور انتخاب شده
      </div>
      
      <button type="submit" class="btn-assign" id="assignBtn" disabled>
        <i class="fas fa-link"></i>
        اختصاص به تکنسین
      </button>
    </form>
  </div>

  <!-- فیلتر -->
  <div class="filter-section">
    <form method="GET" id="filterForm">
      <input type="hidden" name="page" value="1" />
      
      <div class="filter-row">
        <label style="font-weight: 900; color: #1f2937;">
          <i class="fas fa-calendar-day"></i>
          تاریخ:
        </label>
        <select name="date_filter" onchange="this.form.submit()">
          <option value="today" <?= $date_filter === 'today' ? 'selected' : '' ?>>امروز</option>
          <option value="yesterday" <?= $date_filter === 'yesterday' ? 'selected' : '' ?>>دیروز</option>
          <option value="2days" <?= $date_filter === '2days' ? 'selected' : '' ?>>2 روز قبل</option>
          <option value="week" <?= $date_filter === 'week' ? 'selected' : '' ?>>یک هفته</option>
          <option value="month" <?= $date_filter === 'month' ? 'selected' : '' ?>>ماه جاری</option>
          <option value="all" <?= $date_filter === 'all' ? 'selected' : '' ?>>همه</option>
        </select>

        <label style="font-weight: 900; color: #1f2937;">
          <i class="fas fa-filter"></i>
          وضعیت:
        </label>
        <select name="status_filter" onchange="this.form.submit()">
          <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>همه</option>
          <option value="unused" <?= $status_filter === 'unused' ? 'selected' : '' ?>>آماده ثبت</option>
          <option value="used" <?= $status_filter === 'used' ? 'selected' : '' ?>>ثبت شده</option>
        </select>

        <label style="font-weight: 900; color: #1f2937;">
          <i class="fas fa-user-tie"></i>
          تکنسین:
        </label>
        <select name="assigned_technician" onchange="this.form.submit()">
          <option value="0">همه تکنسین‌ها</option>
          <?php foreach ($technicians as $tech): ?>
            <option value="<?= $tech['id'] ?>" <?= $assigned_technician_filter == $tech['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($tech['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- جستجو -->
      <div class="search-container">
        <label style="font-weight: 900; color: #1e40af;">
          <i class="fas fa-search"></i>
          جستجو:
        </label>
        
        <div class="search-field-buttons">
          <button type="button" class="search-field-btn <?= $search_field === 'subscription_code' ? 'active' : '' ?>" onclick="setSearchField('subscription_code')">
            <i class="fas fa-id-card"></i>
            کد اشتراک
          </button>
          <button type="button" class="search-field-btn <?= $search_field === 'document_number' ? 'active' : '' ?>" onclick="setSearchField('document_number')">
            <i class="fas fa-file-invoice"></i>
            شماره سند
          </button>
          <button type="button" class="search-field-btn <?= $search_field === 'customer_name' ? 'active' : '' ?>" onclick="setSearchField('customer_name')">
            <i class="fas fa-user"></i>
            نام مشتری
          </button>
          <button type="button" class="search-field-btn <?= $search_field === 'mobile' ? 'active' : '' ?>" onclick="setSearchField('mobile')">
            <i class="fas fa-mobile-alt"></i>
            موبایل
          </button>
        </div>

        <div class="search-input-wrapper">
          <input type="text" id="liveSearchInput" class="search-input" placeholder="جستجو..." value="<?= htmlspecialchars($search_term) ?>" autocomplete="off" />
          <button type="submit" class="search-btn">
            <i class="fas fa-search"></i>
            جستجو
          </button>
          <?php if (!empty($search_term)): ?>
            <button type="button" class="clear-search-btn" onclick="clearSearch()">
              <i class="fas fa-times"></i>
            </button>
          <?php endif; ?>
        </div>
        
        <input type="hidden" name="search" id="search_hidden" value="<?= htmlspecialchars($search_term) ?>" />
        <input type="hidden" name="search_field" id="search_field_hidden" value="<?= htmlspecialchars($search_field) ?>" />
      </div>
    </form>

    <div style="text-align: center; margin-top: 1rem; font-weight: 700; color: #1e40af;">
      <i class="fas fa-receipt"></i>
      نمایش <?= count($invoices) ?> از <?= $total_invoices ?> فاکتور
      (صفحه <?= $page ?> از <?= $total_pages ?>)
    </div>
  </div>

  <!-- جدول فاکتورها -->
  <div class="invoices-table">
    <table>
      <thead>
        <tr>
          <th>
            <input type="checkbox" id="selectAll" style="width: 20px; height: 20px; cursor: pointer;" />
          </th>
          <th>ردیف</th>
          <th>شماره سند</th>
          <th>تاریخ فاکتور</th>
          <th>مشتری</th>
          <th>کد اشتراک</th>
          <th>موبایل</th>
          <th>مبلغ کل</th>
          <th>تکنسین/وضعیت</th>
          <th>تاریخ اختصاص</th>
          <th>عملیات</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($invoices) === 0): ?>
          <tr>
            <td colspan="11" style="padding: 2rem; text-align: center; color: #64748b;">
              <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #cbd5e1;"></i>
              فاکتوری یافت نشد
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($invoices as $index => $inv): ?>
            <?php 
              $isAssigned = !empty($inv['assigned_technician_id']);
              $isUsed = $inv['is_used'];
              $canSelect = !$isUsed;
              
              // تبدیل تاریخ اختصاص به فارسی
              $assignmentDatetimeJalali = '';
              if (!empty($inv['assignment_datetime'])) {
                  $dt = new DateTime($inv['assignment_datetime']);
                  $date = $dt->format('Y-m-d');
                  $time = $dt->format('H:i:s');
                  list($year, $month, $day) = explode('-', $date);
                  list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
                  $assignmentDatetimeJalali = sprintf('%04d/%02d/%02d - %s', $jy, $jm, $jd, $time);
              }
            ?>
            <tr class="<?= $isAssigned ? 'assigned' : '' ?>">
              <td>
                <input type="checkbox" 
                       class="invoice-checkbox" 
                       value="<?= $inv['id'] ?>" 
                       data-invoice-id="<?= $inv['id'] ?>"
                       data-technician-id="<?= $inv['assigned_technician_id'] ?? '' ?>"
                       <?= !$canSelect ? 'disabled' : '' ?> />
              </td>
              <td><?= ($offset + $index + 1) ?></td>
              <td style="font-weight: 700;"><?= htmlspecialchars($inv['document_number']) ?></td>
              <td><?= htmlspecialchars($inv['invoice_date_jalali']) ?></td>
              <td style="font-weight: 600;"><?= htmlspecialchars($inv['customer_name']) ?></td>
              <td><?= htmlspecialchars($inv['subscription_code']) ?></td>
              <td><?= htmlspecialchars($inv['mobile']) ?></td>
              <td style="font-weight: 700; direction: ltr;"><?= number_format($inv['total_amount']) ?></td>
              <td>
                <?php if ($isAssigned && !$isUsed): ?>
                  <span class="badge-assigned">
                    <i class="fas fa-user-check"></i>
                    <?= htmlspecialchars($inv['assigned_technician_name']) ?>
                  </span>
                <?php elseif ($isUsed): ?>
                  <?php if ($inv['mission_status'] === 'approved'): ?>
                    <span class="badge-used">تایید شده</span>
                  <?php elseif ($inv['mission_status'] === 'pending'): ?>
                    <span class="badge-pending">در حال بررسی</span>
                  <?php else: ?>
                    <span class="badge-used">استفاده شده</span>
                  <?php endif; ?>
                  <br><small style="font-size: 0.7rem; color: #64748b;">
                    (<?= htmlspecialchars($inv['technician_name'] ?? '-') ?>)
                  </small>
                  <?php if (!empty($inv['registered_datetime_jalali'])): ?>
                    <br><span class="datetime-badge">
                      <i class="fas fa-clock"></i>
                      <?= htmlspecialchars($inv['registered_datetime_jalali']) ?>
                    </span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="badge-available">آماده</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!empty($assignmentDatetimeJalali)): ?>
                  <span class="datetime-badge">
                    <i class="fas fa-calendar-check"></i>
                    <?= htmlspecialchars($assignmentDatetimeJalali) ?>
                  </span>
                <?php else: ?>
                  <span style="color: #94a3b8; font-size: 0.8rem;">-</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!$isUsed): ?>
                  <button class="btn-register" type="button" 
                          onclick="openModalNew(<?= $inv['id'] ?>, '<?= htmlspecialchars($inv['document_number'], ENT_QUOTES) ?>', <?= $inv['assigned_technician_id'] ?? 'null' ?>)">
                    <i class="fas fa-plus"></i>
                    ثبت ماموریت
                  </button>
                <?php else: ?>
                  <button class="btn-edit" type="button" 
                          onclick="openModalEdit(<?= $inv['mission_id'] ?>, <?= $inv['id'] ?>, '<?= htmlspecialchars($inv['document_number'], ENT_QUOTES) ?>')">
                    <i class="fas fa-edit"></i>
                    ویرایش
                  </button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
    <div class="pagination">
      <?php 
        $pagination_params = http_build_query([
          'date_filter' => $date_filter,
          'status_filter' => $status_filter,
          'assigned_technician' => $assigned_technician_filter,
          'search' => $search_term,
          'search_field' => $search_field
        ]);
      ?>
      
      <?php if ($page > 1): ?>
        <a href="?page=1&<?= $pagination_params ?>">
          <i class="fas fa-angle-double-right"></i>
        </a>
        <a href="?page=<?= $page - 1 ?>&<?= $pagination_params ?>">
          <i class="fas fa-angle-right"></i>
        </a>
      <?php else: ?>
        <span class="disabled"><i class="fas fa-angle-double-right"></i></span>
        <span class="disabled"><i class="fas fa-angle-right"></i></span>
      <?php endif; ?>

      <?php
        $start_page = max(1, $page - 2);
        $end_page = min($total_pages, $page + 2);
        
        for ($i = $start_page; $i <= $end_page; $i++):
      ?>
        <?php if ($i == $page): ?>
          <span class="current"><?= $i ?></span>
        <?php else: ?>
          <a href="?page=<?= $i ?>&<?= $pagination_params ?>">
            <?= $i ?>
          </a>
        <?php endif; ?>
      <?php endfor; ?>

      <?php if ($page < $total_pages): ?>
        <a href="?page=<?= $page + 1 ?>&<?= $pagination_params ?>">
          <i class="fas fa-angle-left"></i>
        </a>
        <a href="?page=<?= $total_pages ?>&<?= $pagination_params ?>">
          <i class="fas fa-angle-double-left"></i>
        </a>
      <?php else: ?>
        <span class="disabled"><i class="fas fa-angle-left"></i></span>
        <span class="disabled"><i class="fas fa-angle-double-left"></i></span>
      <?php endif; ?>
    </div>
  <?php endif; ?>

</div>

<!-- Modal ثبت/ویرایش ماموریت -->
<div id="missionModal" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <span class="close-modal" onclick="closeModal()">&times;</span>
      <h2 id="modalTitle">ثبت ماموریت</h2>
    </div>

    <form id="missionForm" method="POST" action="admin_mission_register.php">
      <input type="hidden" name="action" id="form_action" value="register_mission" />
      <input type="hidden" name="mission_id" id="mission_id" />
      <input type="hidden" name="invoice_id" id="invoice_id" />

      <!-- اطلاعات مشتری -->
      <div class="customer-info-box">
        <div class="info-row">
          <div class="info-item">
            <span class="label">مشتری:</span>
            <span class="value" id="modal_customer_name">-</span>
          </div>
          <div class="info-item">
            <span class="label">کد اشتراک:</span>
            <span class="value" id="modal_subscription_code">-</span>
          </div>
          <div class="info-item">
            <span class="label">موبایل:</span>
            <span class="value" id="modal_mobile">-</span>
          </div>
        </div>
        <div class="info-row">
          <div class="info-item" style="flex: 1 1 100%;">
            <span class="label">آدرس:</span>
            <span class="value" id="modal_address">-</span>
          </div>
        </div>
      </div>

      <!-- آیتم‌های فاکتور -->
      <div class="items-section">
        <h3>
          <i class="fas fa-boxes"></i>
          آیتم‌های فاکتور
        </h3>
        <div id="itemsContainer">
          <div style="text-align: center; color: #64748b; padding: 2rem;">
            <i class="fas fa-spinner fa-spin" style="font-size: 2rem;"></i>
            <p style="margin-top: 1rem;">در حال بارگذاری...</p>
          </div>
        </div>

        <button type="button" class="btn-add-manual" onclick="addManualItem()">
          <i class="fas fa-plus"></i>
          افزودن آیتم دستی
        </button>
      </div>

      <!-- تنظیمات -->
      <div class="settings-section">
        <h3>
          <i class="fas fa-cog"></i>
          تنظیمات ماموریت
        </h3>

        <div class="form-group">
          <label>
            <i class="fas fa-user-tie"></i>
            تکنسین
          </label>
          <select name="technician_id" id="technician_id" required>
            <option value="">-- انتخاب کنید --</option>
            <?php foreach ($technicians as $tech): ?>
              <option value="<?= $tech['id'] ?>"><?= htmlspecialchars($tech['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label>
            <i class="fas fa-gift"></i>
            تخفیف (تومان)
          </label>
          <input type="number" name="discount" id="discount" value="0" min="0" oninput="updateTotalSum()" />
        </div>

        <div class="form-group">
          <label>
            <i class="fas fa-credit-card"></i>
            وضعیت پرداخت
          </label>
          <div class="payment-status-options">
            <div class="payment-option">
              <input type="radio" id="payment_paid" name="payment_status" value="paid" checked />
              <label for="payment_paid">
                <strong>✅ پرداخت شده</strong>
              </label>
            </div>
            <div class="payment-option">
              <input type="radio" id="payment_pending" name="payment_status" value="pending" />
              <label for="payment_pending">
                <strong>⏳ در انتظار پرداخت</strong>
              </label>
            </div>
          </div>
        </div>

        <div class="form-group">
          <label>
            <i class="fas fa-comment-alt"></i>
            توضیحات
          </label>
          <textarea name="description" id="description" rows="4" readonly style="background: #f1f5f9; cursor: default;"></textarea>
          
          <div style="margin-top: 0.75rem;">
            <label style="font-size: 0.9rem; color: #475569; margin-bottom: 0.5rem;">
              <i class="fas fa-user-edit"></i>
              انتخاب کاربر ثبت‌کننده
            </label>
            <div class="registrar-options">
              <div class="registrar-option">
                <input type="radio" id="registrar_mahmoudi" name="registrar" value="آقای محمودی" checked onchange="updateDescription()" />
                <label for="registrar_mahmoudi">
                  <strong>آقای محمودی</strong>
                </label>
              </div>
              <div class="registrar-option">
                <input type="radio" id="registrar_ferdowsi" name="registrar" value="خانم فردوسی" onchange="updateDescription()" />
                <label for="registrar_ferdowsi">
                  <strong>خانم فردوسی</strong>
                </label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="total-sum" id="totalSumDisplay">
        جمع کل: 0 تومان
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="closeModal()">
          <i class="fas fa-times"></i>
          انصراف
        </button>
        <button type="submit" class="btn-submit" id="submitBtn">
          <i class="fas fa-check"></i>
          ثبت ماموریت
        </button>
      </div>
    </form>
  </div>
</div>

<script>
let currentInvoiceData = null;
let currentMissionId = null;
let isEditMode = false;
let searchTimeout = null;
let currentSearchField = '<?= htmlspecialchars($search_field) ?>';
let manualItemCounter = 0;

document.addEventListener('DOMContentLoaded', function() {
  const selectAllCheckbox = document.getElementById('selectAll');
  const invoiceCheckboxes = document.querySelectorAll('.invoice-checkbox');
  const technicianSelect = document.getElementById('assignment_technician_id');
  
  // انتخاب همه
  if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', function(e) {
      e.preventDefault();
      e.stopPropagation();
      
      const isChecked = this.checked;
      
      invoiceCheckboxes.forEach(checkbox => {
        if (!checkbox.disabled) {
          checkbox.checked = isChecked;
        }
      });
      
      updateSelectedCount();
    });
  }

  // تغییر هر checkbox
  invoiceCheckboxes.forEach(checkbox => {
    checkbox.addEventListener('change', function(e) {
      e.preventDefault();
      e.stopPropagation();
      updateSelectedCount();
    });
  });

  // تغییر تکنسین
  if (technicianSelect) {
    technicianSelect.addEventListener('change', function(e) {
      e.preventDefault();
      e.stopPropagation();
      updateSelectedCount();
    });
  }

  // شمارش فاکتورهای انتخاب شده
  function updateSelectedCount() {
    const selected = document.querySelectorAll('.invoice-checkbox:checked:not(:disabled)').length;
    const countDisplay = document.getElementById('selectedCount');
    const assignBtn = document.getElementById('assignBtn');
    const technicianId = technicianSelect ? technicianSelect.value : '';
    
    if (countDisplay) {
      countDisplay.innerHTML = `<i class="fas fa-check-square"></i> ${selected} فاکتور انتخاب شده`;
    }
    
    if (selected > 0 && technicianId) {
      assignBtn.disabled = false;
      if (countDisplay) {
        countDisplay.style.background = 'rgba(16, 185, 129, 0.2)';
      }
    } else {
      assignBtn.disabled = true;
      if (countDisplay) {
        countDisplay.style.background = 'rgba(255, 255, 255, 0.9)';
      }
    }
  }

  // ارسال فرم اختصاص با AJAX
  const assignmentForm = document.getElementById('assignmentForm');
  if (assignmentForm) {
    assignmentForm.addEventListener('submit', function(e) {
      e.preventDefault();
      e.stopPropagation();
      
      const technicianId = technicianSelect.value;
      const selectedCheckboxes = document.querySelectorAll('.invoice-checkbox:checked:not(:disabled)');
      
      if (!technicianId || selectedCheckboxes.length === 0) {
        alert('لطفاً تکنسین و حداقل یک فاکتور را انتخاب کنید');
        return false;
      }
      
      const formData = new FormData();
      formData.append('assign_technician', '1');
      formData.append('technician_id', technicianId);
      
      selectedCheckboxes.forEach(checkbox => {
        formData.append('selected_invoices[]', checkbox.value);
      });
      
      const assignBtn = document.getElementById('assignBtn');
      const originalText = assignBtn.innerHTML;
      assignBtn.disabled = true;
      assignBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال اختصاص...';
      
      fetch('admin_mission_register.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.text())
      .then(() => {
        window.location.reload();
      })
      .catch(error => {
        console.error('خطا:', error);
        alert('خطا در اختصاص تکنسین');
        assignBtn.disabled = false;
        assignBtn.innerHTML = originalText;
      });
    });
  }

  // بهبود جستجو
  const searchInput = document.getElementById('liveSearchInput');
  
  if (searchInput) {
    searchInput.addEventListener('input', function() {
      clearTimeout(searchTimeout);
      const term = this.value.trim();
      
      searchTimeout = setTimeout(() => {
        if (term.length >= 2 || term.length === 0) {
          document.getElementById('search_hidden').value = term;
          document.getElementById('filterForm').submit();
        }
      }, 800);
    });
  }
  
  // بستن پیام‌ها
  setTimeout(() => {
    document.querySelectorAll('.message').forEach(msg => {
      msg.style.transition = 'opacity 0.5s ease';
      msg.style.opacity = '0';
      setTimeout(() => msg.remove(), 500);
    });
  }, 5000);

  updateSelectedCount();
  
  // مقداردهی اولیه توضیحات
  updateDescription();
});

function setSearchField(field) {
  currentSearchField = field;
  document.getElementById('search_field_hidden').value = field;
  
  document.querySelectorAll('.search-field-btn').forEach(btn => {
    btn.classList.remove('active');
  });
  event.target.classList.add('active');
}

function clearSearch() {
  document.getElementById('liveSearchInput').value = '';
  document.getElementById('search_hidden').value = '';
  document.getElementById('filterForm').submit();
}

function updateDescription() {
  const selectedRegistrar = document.querySelector('input[name="registrar"]:checked');
  if (selectedRegistrar) {
    const registrarName = selectedRegistrar.value;
    document.getElementById('description').value = `کاربر ثبت کننده: ${registrarName}`;
  }
}

function openModalNew(invoiceId, documentNumber, assignedTechnicianId = null) {
  isEditMode = false;
  currentMissionId = null;
  manualItemCounter = 0;
  
  document.getElementById('form_action').value = 'register_mission';
  document.getElementById('mission_id').value = '';
  document.getElementById('invoice_id').value = invoiceId;
  
  document.getElementById('modalTitle').innerHTML = `
    <i class="fas fa-clipboard-check"></i>
    ثبت ماموریت جدید - فاکتور ${documentNumber}
  `;
  
  document.getElementById('submitBtn').innerHTML = `
    <i class="fas fa-check"></i>
    ثبت ماموریت
  `;
  
  document.getElementById('registrar_mahmoudi').checked = true;
  updateDescription();
  document.getElementById('discount').value = '0';
  
  if (assignedTechnicianId) {
    document.getElementById('technician_id').value = assignedTechnicianId;
  } else {
    document.getElementById('technician_id').value = '';
  }
  
  document.getElementById('payment_paid').checked = true;
  
  loadInvoiceItemsByDocumentNumber(documentNumber);
  
  document.getElementById('missionModal').style.display = 'block';
}

function openModalEdit(missionId, invoiceId, documentNumber) {
  isEditMode = true;
  currentMissionId = missionId;
  manualItemCounter = 0;
  
  document.getElementById('form_action').value = 'edit_mission';
  document.getElementById('mission_id').value = missionId;
  document.getElementById('invoice_id').value = invoiceId;
  
  document.getElementById('modalTitle').innerHTML = `
    <i class="fas fa-edit"></i>
    ویرایش ماموریت - فاکتور ${documentNumber}
  `;
  
  document.getElementById('submitBtn').innerHTML = `
    <i class="fas fa-save"></i>
    ذخیره تغییرات
  `;
  
  loadMissionData(missionId, documentNumber);
  
  document.getElementById('missionModal').style.display = 'block';
}

function closeModal() {
  document.getElementById('missionModal').style.display = 'none';
  currentInvoiceData = null;
  currentMissionId = null;
  isEditMode = false;
  manualItemCounter = 0;
}

function loadInvoiceItemsByDocumentNumber(documentNumber) {
  const container = document.getElementById('itemsContainer');
  container.innerHTML = '<div style="text-align: center; color: #64748b; padding: 2rem;"><i class="fas fa-spinner fa-spin" style="font-size: 2rem;"></i><p style="margin-top: 1rem;">در حال بارگذاری...</p></div>';
  
  fetch(`get_invoice_items.php?document_number=${encodeURIComponent(documentNumber)}`)
    .then(response => response.json())
    .then(data => {
      if (data.success && data.invoice && data.items) {
        currentInvoiceData = data.invoice;
        
        document.getElementById('modal_customer_name').textContent = data.invoice.customer_name || '-';
        document.getElementById('modal_subscription_code').textContent = data.invoice.subscription_code || '-';
        document.getElementById('modal_mobile').textContent = data.invoice.mobile || '-';
        document.getElementById('modal_address').textContent = data.invoice.address || '-';
        
        renderItems(data.items);
        updateTotalSum();
      } else {
        alert(data.error || 'خطا در بارگذاری اطلاعات فاکتور');
        closeModal();
      }
    })
    .catch(error => {
      alert('خطا در بارگذاری آیتم‌ها: ' + error.message);
      closeModal();
    });
}

function loadMissionData(missionId, documentNumber) {
  const container = document.getElementById('itemsContainer');
  container.innerHTML = '<div style="text-align: center; color: #64748b; padding: 2rem;"><i class="fas fa-spinner fa-spin" style="font-size: 2rem;"></i><p style="margin-top: 1rem;">در حال بارگذاری...</p></div>';
  
  fetch(`get_invoice_items.php?document_number=${encodeURIComponent(documentNumber)}`)
    .then(response => response.json())
    .then(data => {
      if (data.success && data.invoice) {
        currentInvoiceData = data.invoice;
        
        document.getElementById('modal_customer_name').textContent = data.invoice.customer_name || '-';
        document.getElementById('modal_subscription_code').textContent = data.invoice.subscription_code || '-';
        document.getElementById('modal_mobile').textContent = data.invoice.mobile || '-';
        document.getElementById('modal_address').textContent = data.invoice.address || '-';
        
        return fetch(`get_mission_data.php?mission_id=${missionId}`);
      } else {
        throw new Error(data.error || 'خطا در بارگذاری فاکتور');
      }
    })
    .then(response => response.json())
    .then(missionData => {
      if (missionData.success) {
        document.getElementById('technician_id').value = missionData.mission.technician_id;
        document.getElementById('discount').value = missionData.mission.discount || 0;
        
        // استخراج کاربر ثبت‌کننده از توضیحات
        const description = missionData.mission.description || '';
        if (description.includes('آقای محمودی')) {
          document.getElementById('registrar_mahmoudi').checked = true;
        } else if (description.includes('خانم فردوسی')) {
          document.getElementById('registrar_ferdowsi').checked = true;
        } else {
          document.getElementById('registrar_mahmoudi').checked = true;
        }
        updateDescription();
        
        if (missionData.mission.payment_status === 'paid') {
          document.getElementById('payment_paid').checked = true;
        } else {
          document.getElementById('payment_pending').checked = true;
        }
        
        renderItemsForEdit(missionData.items);
        updateTotalSum();
      } else {
        alert(missionData.error || 'خطا در بارگذاری اطلاعات ماموریت');
        closeModal();
      }
    })
    .catch(error => {
      alert('خطا: ' + error.message);
      closeModal();
    });
}

function renderItems(items) {
  const container = document.getElementById('itemsContainer');
  container.innerHTML = '';
  
  if (!items || items.length === 0) {
    container.innerHTML = '<div style="text-align: center; color: #64748b; padding: 1rem;">آیتمی یافت نشد</div>';
    return;
  }
  
  items.forEach((item, index) => {
    const itemDiv = createItemCard(item, index, false);
    container.appendChild(itemDiv);
  });
}

function renderItemsForEdit(items) {
  const container = document.getElementById('itemsContainer');
  container.innerHTML = '';
  
  if (!items || items.length === 0) {
    container.innerHTML = '<div style="text-align: center; color: #64748b; padding: 1rem;">آیتمی یافت نشد</div>';
    return;
  }
  
  items.forEach((item, index) => {
    const itemDiv = createItemCard(item, index, true);
    container.appendChild(itemDiv);
  });
}

function createItemCard(item, index, isEdit = false) {
  const itemDiv = document.createElement('div');
  itemDiv.className = 'item-card';
  itemDiv.dataset.itemIndex = index;
  
  const selectedClass = (isEdit && item.type && item.category) ? getActionBtnClass(item.type, item.category) : '';
  
  let displayPrice = item.price || 0;
  let isPriceReadonly = false;
  
  if (isEdit && (item.category === 'returned' || item.category === 'warranty')) {
    displayPrice = 1;
    isPriceReadonly = true;
  }
  
  const itemName = item.name || 'بدون نام';
  
  itemDiv.innerHTML = `
    <div class="item-header">
      <div style="display: flex; align-items: center; gap: 0.5rem;">
        <input type="checkbox" name="items[${index}][selected]" value="1" checked onchange="updateTotalSum()" style="width: 20px; height: 20px; cursor: pointer;" />
        <span class="item-name">${itemName}</span>
      </div>
      <button type="button" class="btn-remove-item" onclick="removeItem(${index})">
        <i class="fas fa-trash"></i>
        حذف
      </button>
    </div>
    
    <input type="hidden" name="items[${index}][name]" value="${itemName}" />
    
    <div class="item-controls">
      <div>
        <label>تعداد</label>
        <input type="number" name="items[${index}][quantity]" value="${item.quantity || 1}" min="1" oninput="updateTotalSum()" />
      </div>
      <div>
        <label>قیمت واحد</label>
        <input type="number" name="items[${index}][price]" value="${displayPrice}" min="0" oninput="updateTotalSum()" ${isPriceReadonly ? 'readonly style="background: #f1f5f9;"' : ''} />
      </div>
      <div>
        <label>نوع</label>
        <select name="items[${index}][type]" onchange="updateTotalSum()">
          <option value="+" ${!isEdit || item.type === '+' ? 'selected' : ''}>واریز (+)</option>
          <option value="-" ${isEdit && item.type === '-' ? 'selected' : ''}>کسر (-)</option>
        </select>
      </div>
      <div>
        <label>دسته</label>
        <select name="items[${index}][category]" onchange="handleCategoryChange(this, ${index})">
          <option value="manual" ${!isEdit || item.category === 'manual' ? 'selected' : ''}>دستی</option>
          <option value="inventory" ${isEdit && item.category === 'inventory' ? 'selected' : ''}>موجودی انبار</option>
          <option value="returned" ${isEdit && item.category === 'returned' ? 'selected' : ''}>🔄 برگشتی</option>
          <option value="warranty" ${isEdit && item.category === 'warranty' ? 'selected' : ''}>🛡️ گارانتی</option>
        </select>
      </div>
    </div>
    
    <div class="action-buttons">
      <button type="button" class="action-btn positive ${selectedClass === 'positive' ? 'selected' : ''}" onclick="setItemAction(${index}, '+', 'manual')">
        <i class="fas fa-plus"></i>
        واریز (+)
      </button>
      <button type="button" class="action-btn negative ${selectedClass === 'negative' ? 'selected' : ''}" onclick="setItemAction(${index}, '-', 'manual')">
        <i class="fas fa-minus"></i>
        کسر (-)
      </button>
      <button type="button" class="action-btn returned ${selectedClass === 'returned' ? 'selected' : ''}" onclick="setItemAction(${index}, '-', 'returned')">
        <i class="fas fa-undo"></i>
        برگشتی
      </button>
      <button type="button" class="action-btn warranty ${selectedClass === 'warranty' ? 'selected' : ''}" onclick="setItemAction(${index}, '-', 'warranty')">
        <i class="fas fa-shield-alt"></i>
        گارانتی
      </button>
    </div>
  `;
  
  return itemDiv;
}

function getActionBtnClass(type, category) {
  if (type === '+' && category === 'manual') return 'positive';
  if (type === '-' && category === 'manual') return 'negative';
  if (category === 'returned') return 'returned';
  if (category === 'warranty') return 'warranty';
  return '';
}

function addManualItem() {
  const container = document.getElementById('itemsContainer');
  const index = container.children.length + manualItemCounter;
  manualItemCounter++;
  
  const itemDiv = document.createElement('div');
  itemDiv.className = 'item-card';
  itemDiv.dataset.itemIndex = 'manual_' + index;
  itemDiv.style.borderColor = '#8b5cf6';
  
  itemDiv.innerHTML = `
    <div class="item-header">
      <div style="display: flex; align-items: center; gap: 0.5rem;">
        <input type="checkbox" name="items[manual_${index}][selected]" value="1" checked onchange="updateTotalSum()" style="width: 20px; height: 20px; cursor: pointer;" />
        <span class="item-name" style="color: #8b5cf6;">
          <i class="fas fa-pencil-alt"></i>
          آیتم دستی ${manualItemCounter}
        </span>
      </div>
      <button type="button" class="btn-remove-item" onclick="removeItem('manual_${index}')">
        <i class="fas fa-trash"></i>
        حذف
      </button>
    </div>
    
    <div class="item-controls">
      <div style="grid-column: 1 / -1;">
        <label>نام آیتم</label>
        <input type="text" name="items[manual_${index}][name]" placeholder="نام آیتم را وارد کنید" required />
      </div>
      <div>
        <label>تعداد</label>
        <input type="number" name="items[manual_${index}][quantity]" value="1" min="1" oninput="updateTotalSum()" />
      </div>
      <div>
        <label>قیمت واحد</label>
        <input type="number" name="items[manual_${index}][price]" value="0" min="0" oninput="updateTotalSum()" />
      </div>
      <div>
        <label>نوع</label>
        <select name="items[manual_${index}][type]" onchange="updateTotalSum()">
          <option value="+" selected>واریز (+)</option>
          <option value="-">کسر (-)</option>
        </select>
      </div>
      <div>
        <label>دسته</label>
        <select name="items[manual_${index}][category]" onchange="handleCategoryChange(this, 'manual_${index}')">
          <option value="manual" selected>دستی</option>
          <option value="inventory">موجودی انبار</option>
          <option value="returned">🔄 برگشتی</option>
          <option value="warranty">🛡️ گارانتی</option>
        </select>
      </div>
    </div>
    
    <div class="action-buttons">
      <button type="button" class="action-btn positive selected" onclick="setItemAction('manual_${index}', '+', 'manual')">
        <i class="fas fa-plus"></i>
        واریز (+)
      </button>
      <button type="button" class="action-btn negative" onclick="setItemAction('manual_${index}', '-', 'manual')">
        <i class="fas fa-minus"></i>
        کسر (-)
      </button>
      <button type="button" class="action-btn returned" onclick="setItemAction('manual_${index}', '-', 'returned')">
        <i class="fas fa-undo"></i>
        برگشتی
      </button>
      <button type="button" class="action-btn warranty" onclick="setItemAction('manual_${index}', '-', 'warranty')">
        <i class="fas fa-shield-alt"></i>
        گارانتی
      </button>
    </div>
  `;
  
  container.appendChild(itemDiv);
  updateTotalSum();
}

function removeItem(index) {
  if (confirm('آیا از حذف این آیتم مطمئن هستید؟')) {
    const itemCard = document.querySelector(`[data-item-index="${index}"]`);
    if (itemCard) {
      itemCard.style.animation = 'fadeOut 0.4s ease-out';
      setTimeout(() => {
        itemCard.remove();
        updateTotalSum();
      }, 400);
    }
  }
}

function setItemAction(index, type, category) {
  const itemCard = document.querySelector(`[data-item-index="${index}"]`);
  if (!itemCard) return;
  
  const typeSelect = itemCard.querySelector(`select[name*="[type]"]`);
  const categorySelect = itemCard.querySelector(`select[name*="[category]"]`);
  const priceInput = itemCard.querySelector(`input[name*="[price]"]`);
  
  if (typeSelect) typeSelect.value = type;
  if (categorySelect) categorySelect.value = category;
  
  if (priceInput) {
    if (category === 'returned' || category === 'warranty') {
      priceInput.value = 1;
      priceInput.readOnly = true;
      priceInput.style.background = '#f1f5f9';
    } else {
      priceInput.readOnly = false;
      priceInput.style.background = 'white';
    }
  }
  
  itemCard.querySelectorAll('.action-btn').forEach(btn => btn.classList.remove('selected'));
  
  const clickedBtn = event.target.closest('.action-btn');
  if (clickedBtn) {
    clickedBtn.classList.add('selected');
  }
  
  updateTotalSum();
}

function handleCategoryChange(selectElement, index) {
  const category = selectElement.value;
  const itemCard = selectElement.closest('.item-card');
  const priceInput = itemCard.querySelector(`input[name*="[price]"]`);
  
  if (!priceInput) return;
  
  if (category === 'returned' || category === 'warranty') {
    priceInput.value = 1;
    priceInput.readOnly = true;
    priceInput.style.background = '#f1f5f9';
  } else {
    priceInput.readOnly = false;
    priceInput.style.background = 'white';
  }
  
  updateTotalSum();
}

function updateTotalSum() {
  let total = 0;
  
  document.querySelectorAll('.item-card').forEach(itemCard => {
    const checkbox = itemCard.querySelector('input[type="checkbox"][name*="[selected]"]');
    if (!checkbox || !checkbox.checked) return;
    
    const priceInput = itemCard.querySelector('input[name*="[price]"]');
    const quantityInput = itemCard.querySelector('input[name*="[quantity]"]');
    const typeSelect = itemCard.querySelector('select[name*="[type]"]');
    
    if (!priceInput || !quantityInput || !typeSelect) return;
    
    const price = parseInt(priceInput.value) || 0;
    const quantity = parseInt(quantityInput.value) || 1;
    const type = typeSelect.value;
    
    let amount = price * quantity;
    if (type === '-') {
      amount = -amount;
    }
    
    total += amount;
  });
  
  const discountInput = document.getElementById('discount');
  const discount = discountInput ? parseInt(discountInput.value) || 0 : 0;
  total += discount;
  
  const totalDisplay = document.getElementById('totalSumDisplay');
  if (totalDisplay) {
    totalDisplay.textContent = `جمع کل: ${total >= 0 ? '+' : ''}${total.toLocaleString()} تومان`;
    totalDisplay.style.color = total >= 0 ? '#312e81' : '#b91c1c';
  }
}

window.onclick = function(event) {
  const modal = document.getElementById('missionModal');
  if (event.target === modal) {
    closeModal();
  }
}
</script>

</body>
</html>