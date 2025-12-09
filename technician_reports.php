<?php
// technician_reports.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "technician") {
    header("Location: login.php");
    exit;
}

$technician_id = $_SESSION["user_id"];

// === تابع تبدیل تاریخ میلادی به شمسی ===
function gregorian_to_jalali($g_y, $g_m, $g_d) {
    $g_days_in_month = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $j_days_in_month = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];
    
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
    $j_day_no %= 12053;
    
    $jy = 979 + 33 * $j_np + 4 * floor($j_day_no / 1461);
    
    $j_day_no %= 1461;
    
    if ($j_day_no >= 366) {
        $jy += floor(($j_day_no - 1) / 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }
    
    $j_month = 0;
    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i) {
        $j_day_no -= $j_days_in_month[$i];
        $j_month++;
    }
    $jm = $j_month + 1;
    $jd = $j_day_no + 1;
    
    return [$jy, $jm, $jd];
}

// === تابع تبدیل تاریخ شمسی به میلادی ===
function jalali_to_gregorian($j_y, $j_m, $j_d) {
    $g_days_in_month = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $j_days_in_month = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];
    
    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;
    
    $j_day_no = 365 * $jy + floor($jy / 33) * 8 + floor(($jy % 33 + 3) / 4);
    for ($i = 0; $i < $jm; ++$i)
        $j_day_no += $j_days_in_month[$i];
    
    $j_day_no += $jd;
    
    $g_day_no = $j_day_no + 79;
    
    $gy = 1600 + 400 * floor($g_day_no / 146097);
    $g_day_no %= 146097;
    
    $leap = true;
    if ($g_day_no >= 36525) {
        $g_day_no--;
        $gy += 100 * floor($g_day_no / 36524);
        $g_day_no %= 36524;
        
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
        $g_day_no %= 365;
    }
    
    $g_month = 0;
    for ($i = 0; $g_day_no >= $g_days_in_month[$i] + ($i == 1 && $leap ? 1 : 0); $i++) {
        $g_day_no -= $g_days_in_month[$i] + ($i == 1 && $leap ? 1 : 0);
        $g_month++;
    }
    $gm = $g_month + 1;
    $gd = $g_day_no + 1;
    
    return [$gy, $gm, $gd];
}

// === نام ماه‌های فارسی ===
function get_persian_month_name($month) {
    $months = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر',
        5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان',
        9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'
    ];
    return $months[$month] ?? '';
}

// پردازش AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'update_mission':
            $mission_id = (int)$_POST['mission_id'];
            $customer_name = trim($_POST['customer_name']);
            $discount = (float)$_POST['discount'];
            $description = trim($_POST['description'] ?? '');
            
            $stmt = $pdo->prepare("SELECT id FROM missions WHERE id = ? AND technician_id = ? AND status = 'pending'");
            $stmt->execute([$mission_id, $technician_id]);
            
            if ($stmt->rowCount() > 0) {
                $updateStmt = $pdo->prepare("UPDATE missions SET customer_name = ?, discount = ?, description = ? WHERE id = ?");
                if ($updateStmt->execute([$customer_name, $discount, $description, $mission_id])) {
                    echo json_encode(['success' => true, 'message' => 'ماموریت با موفقیت به‌روزرسانی شد']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'خطا در به‌روزرسانی']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
            }
            exit;
            
        case 'delete_mission':
            $mission_id = (int)$_POST['mission_id'];
            
            $stmt = $pdo->prepare("SELECT id FROM missions WHERE id = ? AND technician_id = ? AND status = 'pending'");
            $stmt->execute([$mission_id, $technician_id]);
            
            if ($stmt->rowCount() > 0) {
                $pdo->beginTransaction();
                try {
                    $deleteItems = $pdo->prepare("DELETE FROM mission_items WHERE mission_id = ?");
                    $deleteItems->execute([$mission_id]);
                    
                    $deleteMission = $pdo->prepare("DELETE FROM missions WHERE id = ?");
                    $deleteMission->execute([$mission_id]);
                    
                    $pdo->commit();
                    echo json_encode(['success' => true, 'message' => 'ماموریت با موفقیت حذف شد']);
                } catch (Exception $e) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'خطا در حذف ماموریت']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
            }
            exit;
            
        case 'get_mission_details':
            $mission_id = (int)$_POST['mission_id'];
            
            $stmt = $pdo->prepare("SELECT * FROM missions WHERE id = ? AND technician_id = ?");
            $stmt->execute([$mission_id, $technician_id]);
            $mission = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($mission) {
                echo json_encode(['success' => true, 'data' => $mission]);
            } else {
                echo json_encode(['success' => false, 'message' => 'ماموریت یافت نشد']);
            }
            exit;

        case 'reactivate_invoice':
            $invoice_id = (int)$_POST['invoice_id'];
            
            // بررسی مالکیت فاکتور
            $stmt = $pdo->prepare("SELECT id, document_number, is_used, used_in_mission_id FROM sales_invoices WHERE id = ? AND technician_id = ?");
            $stmt->execute([$invoice_id, $technician_id]);
            $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($invoice && $invoice['is_used']) {
                try {
                    $pdo->beginTransaction();
                    
                    // بازگردانی فاکتور به حالت فعال
                    $updateStmt = $pdo->prepare("UPDATE sales_invoices SET is_used = 0, used_in_mission_id = NULL WHERE id = ?");
                    $updateStmt->execute([$invoice_id]);
                    
                    $pdo->commit();
                    echo json_encode([
                        'success' => true, 
                        'message' => "فاکتور شماره {$invoice['document_number']} به حالت فعال برگردانده شد و قابل استفاده مجدد است."
                    ]);
                } catch (Exception $e) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'خطا در بازگردانی فاکتور: ' . $e->getMessage()]);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'فاکتور یافت نشد یا دسترسی غیرمجاز']);
            }
            exit;
    }
}

// پردازش export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $export_data = $_GET['data'] ?? 'missions';
    exportToCSV($export_data, $technician_id, $pdo, $_GET);
    exit;
}

// دریافت فیلترها با پشتیبانی تاریخ شمسی
$date_from_jalali = $_GET['date_from'] ?? '';
$date_to_jalali = $_GET['date_to'] ?? '';

// تبدیل تاریخ شمسی به میلادی برای کوئری
$date_from = '';
$date_to = '';

if (!empty($date_from_jalali)) {
    $parts = explode('-', $date_from_jalali);
    if (count($parts) === 3) {
        $gregorian = jalali_to_gregorian((int)$parts[0], (int)$parts[1], (int)$parts[2]);
        $date_from = sprintf('%04d-%02d-%02d', $gregorian[0], $gregorian[1], $gregorian[2]);
    }
}

if (!empty($date_to_jalali)) {
    $parts = explode('-', $date_to_jalali);
    if (count($parts) === 3) {
        $gregorian = jalali_to_gregorian((int)$parts[0], (int)$parts[1], (int)$parts[2]);
        $date_to = sprintf('%04d-%02d-%02d', $gregorian[0], $gregorian[1], $gregorian[2]);
    }
}

$status_filter = $_GET['status'] ?? '';
$view_tab = $_GET['tab'] ?? 'missions';

// صفحه‌بندی
$limit = 20;
$missions_page = max(1, (int)($_GET['missions_page'] ?? 1));
$returns_page = max(1, (int)($_GET['returns_page'] ?? 1));
$warranties_page = max(1, (int)($_GET['warranties_page'] ?? 1));
$invoices_page = max(1, (int)($_GET['invoices_page'] ?? 1));

$missions_offset = ($missions_page - 1) * $limit;
$returns_offset = ($returns_page - 1) * $limit;
$warranties_offset = ($warranties_page - 1) * $limit;
$invoices_offset = ($invoices_page - 1) * $limit;

// آمار ماموریت‌ها
$statsWhere = "WHERE technician_id = ?";
$statsParams = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $statsWhere .= " AND DATE(created_at) BETWEEN ? AND ?";
    $statsParams[] = $date_from;
    $statsParams[] = $date_to;
}

$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_missions,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_missions,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_missions,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_missions
    FROM missions 
    {$statsWhere}
");
$stmt->execute($statsParams);
$missionStats = $stmt->fetch(PDO::FETCH_ASSOC);

// آمار مالی
$stmt = $pdo->prepare("SELECT COALESCE(balance, 0) as current_balance FROM wallets WHERE technician_id = ?");
$stmt->execute([$technician_id]);
$walletData = $stmt->fetch(PDO::FETCH_ASSOC);
$currentBalance = $walletData['current_balance'] ?? 0;

// آمار تراکنش‌ها
$transStatsWhere = "WHERE wallet_id = ?";
$transStatsParams = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $transStatsWhere .= " AND DATE(created_at) BETWEEN ? AND ?";
    $transStatsParams[] = $date_from;
    $transStatsParams[] = $date_to;
}

$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_transactions,
        SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as total_income,
        SUM(CASE WHEN amount < 0 THEN ABS(amount) ELSE 0 END) as total_expense
    FROM wallet_transactions 
    {$transStatsWhere}
");
$stmt->execute($transStatsParams);
$transactionStats = $stmt->fetch(PDO::FETCH_ASSOC);

// آمار برگشتی/گارانتی
$rwStatsWhere = "WHERE technician_id = ?";
$rwStatsParams = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $rwStatsWhere .= " AND DATE(created_at) BETWEEN ? AND ?";
    $rwStatsParams[] = $date_from;
    $rwStatsParams[] = $date_to;
}

$stmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN type = 'returned' THEN 1 END) as my_returns,
        COUNT(CASE WHEN type = 'warranty' THEN 1 END) as my_warranties,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_items,
        COUNT(CASE WHEN status = 'settled' THEN 1 END) as settled_items
    FROM returns_warranties 
    {$rwStatsWhere}
");
$stmt->execute($rwStatsParams);
$myReturnWarrantyStats = $stmt->fetch(PDO::FETCH_ASSOC);

// آمار فاکتورهای من
$invoiceStatsWhere = "WHERE technician_id = ?";
$invoiceStatsParams = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $invoiceStatsWhere .= " AND DATE(created_at) BETWEEN ? AND ?";
    $invoiceStatsParams[] = $date_from;
    $invoiceStatsParams[] = $date_to;
}

$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_invoices,
        COUNT(CASE WHEN is_used = 0 THEN 1 END) as active_invoices,
        COUNT(CASE WHEN is_used = 1 THEN 1 END) as used_invoices,
        SUM(
            CASE WHEN si.id IS NOT NULL THEN 
                (SELECT SUM(sii.price * sii.quantity) FROM sales_invoice_items sii WHERE sii.invoice_id = si.id)
            ELSE 0 END
        ) as total_amount
    FROM sales_invoices si
    {$invoiceStatsWhere}
");
$stmt->execute($invoiceStatsParams);
$invoiceStats = $stmt->fetch(PDO::FETCH_ASSOC);

// === ماموریت‌ها ===
$whereClause = "WHERE m.technician_id = ?";
$params = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $whereClause .= " AND DATE(m.created_at) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
}

if (!empty($status_filter)) {
    $whereClause .= " AND m.status = ?";
    $params[] = $status_filter;
}

$countStmt = $pdo->prepare("SELECT COUNT(m.id) FROM missions m {$whereClause}");
$countStmt->execute($params);
$totalMissions = $countStmt->fetchColumn();
$totalMissionsPages = ceil($totalMissions / $limit);

$stmt = $pdo->prepare("
    SELECT 
        m.*,
        COUNT(mi.id) as items_count,
        SUM(CASE WHEN mi.type = '+' THEN mi.price ELSE -mi.price END) + m.discount as mission_total
    FROM missions m
    LEFT JOIN mission_items mi ON m.id = mi.mission_id
    {$whereClause}
    GROUP BY m.id
    ORDER BY m.created_at DESC
    LIMIT {$limit} OFFSET {$missions_offset}
");
$stmt->execute($params);
$missions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === برگشتی‌ها ===
$returnsWhere = "WHERE rw.technician_id = ? AND rw.type = 'returned'";
$returnsParams = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $returnsWhere .= " AND DATE(rw.created_at) BETWEEN ? AND ?";
    $returnsParams[] = $date_from;
    $returnsParams[] = $date_to;
}

if (!empty($status_filter) && in_array($status_filter, ['pending', 'settled'])) {
    $returnsWhere .= " AND rw.status = ?";
    $returnsParams[] = $status_filter;
}

$countReturnsStmt = $pdo->prepare("SELECT COUNT(rw.id) FROM returns_warranties rw {$returnsWhere}");
$countReturnsStmt->execute($returnsParams);
$totalReturns = $countReturnsStmt->fetchColumn();
$totalReturnsPages = ceil($totalReturns / $limit);

$stmt = $pdo->prepare("
    SELECT rw.*, 
           COALESCE(m.document_number, CONCAT('R-', LPAD(rw.id, 6, '0'))) as document_number,
           CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
    FROM returns_warranties rw
    LEFT JOIN missions m ON rw.mission_id = m.id
    {$returnsWhere}
    ORDER BY rw.created_at DESC
    LIMIT {$limit} OFFSET {$returns_offset}
");
$stmt->execute($returnsParams);
$myReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === گارانتی‌ها ===
$warrantiesWhere = "WHERE rw.technician_id = ? AND rw.type = 'warranty'";
$warrantiesParams = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $warrantiesWhere .= " AND DATE(rw.created_at) BETWEEN ? AND ?";
    $warrantiesParams[] = $date_from;
    $warrantiesParams[] = $date_to;
}

if (!empty($status_filter) && in_array($status_filter, ['pending', 'settled', 'completed'])) {
    $warrantiesWhere .= " AND rw.status = ?";
    $warrantiesParams[] = $status_filter;
}

$countWarrantiesStmt = $pdo->prepare("SELECT COUNT(rw.id) FROM returns_warranties rw {$warrantiesWhere}");
$countWarrantiesStmt->execute($warrantiesParams);
$totalWarranties = $countWarrantiesStmt->fetchColumn();
$totalWarrantiesPages = ceil($totalWarranties / $limit);

$stmt = $pdo->prepare("
    SELECT rw.*,
           COALESCE(m.document_number, CONCAT('W-', LPAD(rw.id, 6, '0'))) as document_number,
           CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
    FROM returns_warranties rw
    LEFT JOIN missions m ON rw.mission_id = m.id
    {$warrantiesWhere}
    ORDER BY rw.created_at DESC
    LIMIT {$limit} OFFSET {$warranties_offset}
");
$stmt->execute($warrantiesParams);
$myWarranties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === فاکتورهای من ===
$invoicesWhere = "WHERE si.technician_id = ?";
$invoicesParams = [$technician_id];

if (!empty($date_from) && !empty($date_to)) {
    $invoicesWhere .= " AND DATE(si.created_at) BETWEEN ? AND ?";
    $invoicesParams[] = $date_from;
    $invoicesParams[] = $date_to;
}

if (!empty($status_filter) && in_array($status_filter, ['active', 'used'])) {
    if ($status_filter === 'active') {
        $invoicesWhere .= " AND si.is_used = 0";
    } else {
        $invoicesWhere .= " AND si.is_used = 1";
    }
}

$countInvoicesStmt = $pdo->prepare("SELECT COUNT(si.id) FROM sales_invoices si {$invoicesWhere}");
$countInvoicesStmt->execute($invoicesParams);
$totalInvoices = $countInvoicesStmt->fetchColumn();
$totalInvoicesPages = ceil($totalInvoices / $limit);

$stmt = $pdo->prepare("
    SELECT 
        si.*,
        COUNT(sii.id) as items_count,
        SUM(sii.price * sii.quantity) as total_amount
    FROM sales_invoices si
    LEFT JOIN sales_invoice_items sii ON si.id = sii.invoice_id
    {$invoicesWhere}
    GROUP BY si.id
    ORDER BY si.created_at DESC
    LIMIT {$limit} OFFSET {$invoices_offset}
");
$stmt->execute($invoicesParams);
$myInvoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === تابع Export CSV بهبودیافته ===
function exportToCSV($dataType, $technicianId, $pdo, $filters) {
    // کد export قبلی حفظ شود...
    $date_from_jalali = $filters['date_from'] ?? '';
    $date_to_jalali = $filters['date_to'] ?? '';
    
    // تبدیل به میلادی
    $date_from = '';
    $date_to = '';
    
    if (!empty($date_from_jalali)) {
        $parts = explode('-', $date_from_jalali);
        if (count($parts) === 3) {
            $gregorian = jalali_to_gregorian((int)$parts[0], (int)$parts[1], (int)$parts[2]);
            $date_from = sprintf('%04d-%02d-%02d', $gregorian[0], $gregorian[1], $gregorian[2]);
        }
    }
    
    if (!empty($date_to_jalali)) {
        $parts = explode('-', $date_to_jalali);
        if (count($parts) === 3) {
            $gregorian = jalali_to_gregorian((int)$parts[0], (int)$parts[1], (int)$parts[2]);
            $date_to = sprintf('%04d-%02d-%02d', $gregorian[0], $gregorian[1], $gregorian[2]);
        }
    }
    
    $filename = "گزارش_شخصی_{$dataType}_" . date('Y-m-d_H-i') . ".csv";
    
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    echo "\xEF\xBB\xBF"; // UTF-8 BOM
    $output = fopen('php://output', 'w');
    
    if ($dataType === 'missions') {
        // کد export missions قبلی...
        fputcsv($output, ['ردیف', 'شماره ماموریت', 'نام مشتری', 'شماره سند', 'تعداد آیتم', 'مبلغ کل (تومان)', 'تخفیف (تومان)', 'وضعیت', 'توضیحات', 'تاریخ ثبت (شمسی)', 'ساعت ثبت']);
        // باقی کد export...
    } elseif ($dataType === 'invoices') {
        fputcsv($output, ['ردیف', 'شماره سند', 'نام مشتری', 'کد اشتراک', 'تعداد آیتم', 'مبلغ کل (تومان)', 'وضعیت', 'استفاده در ماموریت', 'تاریخ ثبت (شمسی)', 'ساعت']);
        // باقی کد export...
    }
    
    fclose($output);
}

function buildPaginationUrl($currentParams, $pageParam, $pageValue) {
    $params = $currentParams;
    $params[$pageParam] = $pageValue;
    return '?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>گزارش شخصی</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<!-- Persian DatePicker CSS -->
<link rel="stylesheet" href="https://unpkg.com/@majidh1/jalalidatepicker/dist/jalalidatepicker.min.css">
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(139, 92, 246, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(16, 185, 129, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(59, 130, 246, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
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
    width: 150px;
    height: 150px;
    background: linear-gradient(45deg, rgba(139, 92, 246, 0.1), rgba(59, 130, 246, 0.1));
    top: 15%;
    left: 15%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 100px;
    height: 100px;
    background: linear-gradient(45deg, rgba(16, 185, 129, 0.1), rgba(139, 92, 246, 0.1));
    top: 60%;
    right: 20%;
    animation-delay: 8s;
  }

  .shape:nth-child(3) {
    width: 120px;
    height: 120px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.1), rgba(16, 185, 129, 0.1));
    bottom: 20%;
    left: 50%;
    animation-delay: 16s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-40px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(30px) rotate(240deg) scale(0.9); }
  }

  .container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 0 0.5rem;
  }

  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
    flex-wrap: wrap;
    gap: 1rem;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem 2rem;
    box-shadow: 
      0 10px 40px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  h1 {
    font-size: 1.75rem;
    font-weight: 900;
    background: linear-gradient(135deg, #8b5cf6 0%, #10b981 50%, #3b82f6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    gap: 0.75rem;
  }

  h1::before {
    content: "📊";
    font-size: 2rem;
    animation: rotate 4s linear infinite;
  }

  @keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
  }

  .btn-back {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 1rem;
    text-decoration: none;
    font-weight: 700;
    transition: all 0.3s ease;
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.3);
    position: relative;
    overflow: hidden;
    font-size: 0.9rem;
  }

  .btn-back::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .btn-back:hover::before {
    left: 100%;
  }

  .btn-back:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 30px rgba(107, 114, 128, 0.4);
  }

  .filter-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.25rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .filter-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 1rem;
    align-items: end;
  }

  .form-group {
    display: flex;
    flex-direction: column;
  }

  .form-group label {
    font-weight: 700;
    margin-bottom: 0.5rem;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.9rem;
  }

  .form-group input,
  .form-group select {
    padding: 0.625rem 0.875rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.625rem;
    font-size: 0.9rem;
    transition: all 0.3s ease;
    background: rgba(255, 255, 255, 0.9);
    font-family: 'Vazirmatn', sans-serif;
  }

  .form-group input:focus,
  .form-group select:focus {
    border-color: #8b5cf6;
    box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .btn-filter {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    padding: 0.625rem 1.25rem;
    border: none;
    border-radius: 0.625rem;
    font-weight: 700;
    cursor: pointer;
    height: fit-content;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4);
    font-size: 0.9rem;
  }

  .btn-filter:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(139, 92, 246, 0.5);
  }

  .btn-reset-filter {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    color: white;
    padding: 0.625rem 1.25rem;
    border: none;
    border-radius: 0.625rem;
    font-weight: 700;
    cursor: pointer;
    height: fit-content;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(220, 38, 38, 0.4);
    font-size: 0.9rem;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-reset-filter:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(220, 38, 38, 0.5);
  }

  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 1rem;
    margin-bottom: 2rem;
  }

  .stat-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.25rem;
    padding: 1.5rem 1rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    text-align: center;
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
  }

  .stat-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
      rgba(139, 92, 246, 0.05) 0%, 
      rgba(16, 185, 129, 0.05) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .stat-card:hover::before {
    opacity: 1;
  }

  .stat-card:hover {
    transform: translateY(-6px) scale(1.02);
    box-shadow: 
      0 15px 35px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
  }

  .stat-card.balance {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    color: white;
  }

  .stat-card.missions {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .stat-card.pending {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
  }

  .stat-card.approved {
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: white;
  }

  .stat-card.transactions {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
  }

  .stat-card.returns {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    color: white;
  }

  .stat-card.invoices {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
  }

  .stat-number {
    font-size: 1.5rem;
    font-weight: 900;
    margin-bottom: 0.25rem;
    position: relative;
    z-index: 1;
  }

  .stat-label {
    font-size: 0.8rem;
    opacity: 0.9;
    font-weight: 600;
    position: relative;
    z-index: 1;
  }

  .tabs {
    display: flex;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.25rem 1.25rem 0 0;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    margin-bottom: 0;
    border: 1px solid rgba(255, 255, 255, 0.3);
    border-bottom: none;
    overflow-x: auto;
  }

  .tab {
    flex: 1;
    padding: 1rem;
    text-align: center;
    cursor: pointer;
    font-weight: 700;
    font-size: 0.9rem;
    border-radius: 1.25rem 1.25rem 0 0;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    white-space: nowrap;
  }

  .tab::before {
    content: "";
    position: absolute;
    bottom: 0;
    left: 50%;
    width: 0;
    height: 3px;
    background: linear-gradient(90deg, #8b5cf6, #3b82f6);
    transition: all 0.3s ease;
    transform: translateX(-50%);
  }

  .tab.active {
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 100%);
    color: white;
  }

  .tab.active::before {
    width: 100%;
  }

  .tab-content {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 0 0 1.25rem 1.25rem;
    padding: 1.5rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    margin-bottom: 2rem;
    border: 1px solid rgba(255, 255, 255, 0.3);
    border-top: none;
  }

  .export-buttons {
    display: flex;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
  }

  .btn-export {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.625rem 1.25rem;
    border: none;
    border-radius: 0.625rem;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    font-size: 0.85rem;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
    display: flex;
    align-items: center;
    gap: 0.4rem;
  }

  .print-btn {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    padding: 0.625rem 1.25rem;
    border: none;
    border-radius: 0.625rem;
    font-weight: 700;
    cursor: pointer;
    font-size: 0.85rem;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
    display: flex;
    align-items: center;
    gap: 0.4rem;
  }

  .btn-export:hover,
  .print-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(139, 92, 246, 0.4);
  }

  .mission-card-mobile {
    border: 1px solid rgba(226, 232, 240, 0.8);
    border-radius: 1rem;
    margin-bottom: 1rem;
    overflow: hidden;
    transition: all 0.3s ease;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  .mission-card-mobile:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.15);
    border-color: rgba(139, 92, 246, 0.3);
  }

  .mission-header-mobile {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    padding: 1rem;
    border-bottom: 1px solid #e5e7eb;
    position: relative;
  }

  .mission-customer-mobile {
    font-weight: 900;
    color: #1f2937;
    font-size: 1rem;
    margin-bottom: 0.5rem;
  }

  .mission-meta-mobile {
    font-size: 0.8rem;
    color: #64748b;
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    font-weight: 600;
    margin-bottom: 0.75rem;
  }

  .mission-description {
    margin: 0.75rem 0;
    padding: 0.75rem;
    background: rgba(59, 130, 246, 0.1);
    border-radius: 0.5rem;
    border: 1px solid #3b82f6;
  }

  .description-label {
    font-weight: 700;
    color: #1e40af;
    margin-bottom: 0.5rem;
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .description-text {
    color: #1e40af;
    font-size: 0.8rem;
    line-height: 1.5;
    font-style: italic;
  }

  .mission-controls {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
    margin-top: 0.75rem;
  }

  .btn-edit, .btn-delete, .btn-view, .btn-reactivate {
    padding: 0.4rem 0.8rem;
    border-radius: 0.5rem;
    font-size: 0.75rem;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.3rem;
  }

  .btn-edit {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
  }

  .btn-delete {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(220, 38, 38, 0.3);
  }

  .btn-view {
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(5, 150, 105, 0.3);
  }

  .btn-reactivate {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(245, 158, 11, 0.3);
  }

  .btn-edit:hover, .btn-delete:hover, .btn-view:hover, .btn-reactivate:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
  }

  /* Badge های وضعیت - بهبودیافته */
  .status-badge {
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-size: 0.85rem;
    font-weight: 900;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    transition: all 0.3s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    position: relative;
    overflow: hidden;
  }

  /* فعال (Active/Pending) - سبز روشن */
  .status-active,
  .status-pending {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    border: 2px solid #10b981;
    animation: pulse-active 2s ease-in-out infinite;
  }

  @keyframes pulse-active {
    0%, 100% { box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4); }
    50% { box-shadow: 0 6px 20px rgba(16, 185, 129, 0.6); }
  }

  /* تسویه شده (Settled) - آبی با خط خورده */
  .status-settled {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    color: white;
    border: 2px solid #3b82f6;
    text-decoration: line-through;
    opacity: 0.85;
  }

  /* استفاده شده (Used) - خاکستری */
  .status-used {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    border: 2px solid #6b7280;
  }

  /* تکمیل شده (Completed) - بنفش */
  .status-completed {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    border: 2px solid #8b5cf6;
  }

  /* رد شده (Rejected) - قرمز */
  .status-rejected {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    color: white;
    border: 2px solid #dc2626;
  }

  /* تایید شده (Approved) - سبز تیره */
  .status-approved {
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: white;
    border: 2px solid #059669;
  }

  /* Hover effect */
  .status-badge:hover {
    transform: translateY(-2px) scale(1.05);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.25);
  }

  /* آیکون‌های وضعیت */
  .status-badge i {
    font-size: 1rem;
  }

  .mission-items-mobile {
    padding: 1rem;
  }

  .items-summary {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    border-radius: 0.75rem;
    padding: 0.75rem;
    margin-bottom: 0.75rem;
    border: 1px solid #e2e8f0;
  }

  .item-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.5rem 0;
    border-bottom: 1px solid #e5e7eb;
    font-size: 0.85rem;
  }

  .item-row:last-child {
    border-bottom: none;
    font-weight: 700;
    background: rgba(59, 130, 246, 0.1);
    margin: 0 -0.75rem -0.75rem;
    padding: 0.75rem;
    border-radius: 0 0 0.75rem 0.75rem;
  }

  .item-name {
    font-weight: 600;
    color: #374151;
  }

  .item-price {
    font-weight: 700;
    direction: ltr;
  }

  .item-price.positive {
    color: #059669;
  }

  .item-price.negative {
    color: #dc2626;
  }

  /* استایل فاکتور کارت‌ها */
  .invoice-card-mobile {
    border: 1px solid rgba(245, 158, 11, 0.3);
    border-radius: 1rem;
    margin-bottom: 1rem;
    overflow: hidden;
    transition: all 0.3s ease;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.1);
  }

  .invoice-card-mobile:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 32px rgba(245, 158, 11, 0.2);
    border-color: rgba(245, 158, 11, 0.5);
  }

  .invoice-card-mobile.used {
    border-color: rgba(107, 114, 128, 0.5);
    background: rgba(156, 163, 175, 0.1);
    opacity: 0.8;
  }

  .invoice-header-mobile {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    padding: 1rem;
    border-bottom: 1px solid #f59e0b;
    position: relative;
  }

  .invoice-header-mobile.used {
    background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
    border-bottom-color: #9ca3af;
  }

  .invoice-number-mobile {
    font-weight: 900;
    color: #92400e;
    font-size: 1rem;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .invoice-number-mobile.used {
    color: #6b7280;
  }

  .modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(5px);
    animation: fadeIn 0.3s ease;
  }

  .modal-content {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    margin: 10% auto;
    padding: 2rem;
    border-radius: 1.5rem;
    width: 90%;
    max-width: 500px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    animation: slideDown 0.3s ease;
  }

  @keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
  }

  @keyframes slideDown {
    from { transform: translateY(-50px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
  }

  .close {
    color: #aaa;
    float: left;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
  }

  .close:hover {
    color: #000;
  }

  .modal-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
  }

  .modal-form input,
  .modal-form textarea {
    padding: 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
    font-family: 'Vazirmatn', sans-serif;
  }

  .modal-form textarea {
    resize: vertical;
    min-height: 80px;
    max-height: 150px;
  }

  .modal-form input:focus,
  .modal-form textarea:focus {
    border-color: #8b5cf6;
    box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.1);
    outline: none;
  }

  .modal-buttons {
    display: flex;
    gap: 1rem;
    margin-top: 1rem;
  }

  .btn-save, .btn-cancel {
    flex: 1;
    padding: 0.75rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .btn-save {
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: white;
  }

  .btn-cancel {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
  }

  .pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 0.5rem;
    margin-top: 2rem;
    flex-wrap: wrap;
  }

  .pagination a, .pagination span {
    padding: 0.5rem 0.75rem;
    background: rgba(255, 255, 255, 0.9);
    border: 1px solid #e2e8f0;
    border-radius: 0.5rem;
    color: #374151;
    text-decoration: none;
    font-weight: 600;
    transition: all 0.3s ease;
    min-width: 40px;
    text-align: center;
  }

  .pagination a:hover {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    transform: translateY(-2px);
  }

  .pagination .current {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    font-weight: 900;
  }

  .pagination-info {
    text-align: center;
    margin-top: 1rem;
    color: #64748b;
    font-size: 0.9rem;
    font-weight: 600;
  }

  .loading {
    display: none;
    text-align: center;
    padding: 2rem;
  }

  .spinner {
    border: 4px solid #f3f4f6;
    border-top: 4px solid #8b5cf6;
    border-radius: 50%;
    width: 40px;
    height: 40px;
    animation: spin 1s linear infinite;
    margin: 0 auto 1rem;
  }

  @keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
  }

  .empty-state {
    text-align: center;
    color: #64748b;
    padding: 3rem 2rem;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1rem;
    border: 2px dashed #cbd5e1;
    margin: 2rem 0;
  }

  .empty-state i {
    font-size: 3rem;
    margin-bottom: 1rem;
    color: #cbd5e1;
    display: block;
  }

  .empty-state h3 {
    font-size: 1.25rem;
    font-weight: 900;
    margin-bottom: 0.5rem;
    color: #475569;
  }

  .empty-state p {
    font-size: 1rem;
    margin-bottom: 1.5rem;
  }

  .empty-state .suggestion {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    padding: 1rem;
    border-radius: 0.75rem;
    margin-top: 1rem;
    border: 1px solid #93c5fd;
  }

  .empty-state .suggestion strong {
    color: #1e40af;
    display: block;
    margin-bottom: 0.5rem;
  }

  .empty-state .suggestion ul {
    list-style: none;
    padding: 0;
    text-align: right;
  }

  .empty-state .suggestion li {
    padding: 0.25rem 0;
    color: #1e40af;
  }

  .empty-state .suggestion li::before {
    content: "✓";
    margin-left: 0.5rem;
    color: #10b981;
    font-weight: 900;
  }

  /* پیام نوتیفیکیشن */
  .notification {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
    padding: 1rem 1.5rem;
    border-radius: 0.75rem;
    font-weight: 600;
    box-shadow: 0 8px 32px rgba(0,0,0,0.2);
    backdrop-filter: blur(10px);
    animation: slideInRight 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .notification.success {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
  }

  .notification.error {
    background: linear-gradient(135deg, #dc2626, #b91c1c);
    color: white;
  }

  @keyframes slideInRight {
    from {
      transform: translateX(100%);
      opacity: 0;
    }
    to {
      transform: translateX(0);
      opacity: 1;
    }
  }

  @keyframes slideOutRight {
    from {
      transform: translateX(0);
      opacity: 1;
    }
    to {
      transform: translateX(100%);
      opacity: 0;
    }
  }

  @media (max-width: 768px) {
    body {
      padding: 0.5rem;
    }

    .container {
      padding: 0;
    }

    .header {
      flex-direction: column;
      padding: 1rem;
      text-align: center;
      margin-bottom: 1rem;
    }

    h1 {
      font-size: 1.5rem;
    }

    .stats-grid {
      grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
      gap: 0.75rem;
      margin-bottom: 1.5rem;
    }

    .stat-card {
      padding: 1rem 0.75rem;
    }

    .stat-number {
      font-size: 1.25rem;
    }

    .stat-label {
      font-size: 0.75rem;
    }

    .filter-form {
      grid-template-columns: 1fr;
      gap: 0.75rem;
    }

    .filter-section {
      padding: 1rem;
      margin-bottom: 1.5rem;
    }

    .tabs {
      flex-direction: row;
      overflow-x: auto;
    }

    .tab {
      min-width: 120px;
      border-radius: 0;
      padding: 0.75rem;
      font-size: 0.85rem;
    }

    .tab:first-child {
      border-radius: 1.25rem 0 0 0;
    }

    .tab:last-child {
      border-radius: 0 1.25rem 0 0;
    }

    .tab-content {
      padding: 1rem;
    }

    .export-buttons {
      justify-content: center;
      gap: 0.5rem;
    }

    .btn-export, .print-btn {
      font-size: 0.8rem;
      padding: 0.5rem 1rem;
    }

    .modal-content {
      margin: 5% auto;
      width: 95%;
      padding: 1.5rem;
    }

    .mission-controls {
      justify-content: space-between;
    }

    .btn-edit, .btn-delete, .btn-view, .btn-reactivate {
      font-size: 0.7rem;
      padding: 0.3rem 0.6rem;
    }

    .pagination {
      gap: 0.25rem;
    }

    .pagination a, .pagination span {
      padding: 0.4rem 0.6rem;
      font-size: 0.85rem;
      min-width: 35px;
    }

    .status-badge {
      padding: 0.4rem 0.8rem;
      font-size: 0.75rem;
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

  .stat-card {
    animation: slideUp 0.6s ease-out forwards;
  }

  .stat-card:nth-child(1) { animation-delay: 0.1s; }
  .stat-card:nth-child(2) { animation-delay: 0.2s; }
  .stat-card:nth-child(3) { animation-delay: 0.3s; }
  .stat-card:nth-child(4) { animation-delay: 0.4s; }
  .stat-card:nth-child(5) { animation-delay: 0.5s; }
  .stat-card:nth-child(6) { animation-delay: 0.6s; }
  .stat-card:nth-child(7) { animation-delay: 0.7s; }

  .mission-card-mobile {
    animation: slideUp 0.8s ease-out forwards;
  }

  .stat-card::after {
    content: "";
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: linear-gradient(45deg, 
      transparent 30%, 
      rgba(255, 255, 255, 0.2) 50%, 
      transparent 70%);
    opacity: 0;
    transition: opacity 0.3s ease;
    border-radius: 1.25rem;
  }

  .stat-card:hover::after {
    opacity: 1;
    animation: shine 2s ease-in-out infinite;
  }

  @keyframes shine {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
  }

  /* چاپ */
  @media print {
    .no-print { 
      display: none !important; 
    }
    
    body { 
      margin: 0; 
      padding: 20px;
      background: white;
    }
    
    .float-shapes {
      display: none;
    }
    
    .tab-content { 
      box-shadow: none;
      border: 1px solid #ddd;
      page-break-inside: avoid;
    }
    
    .mission-card-mobile { 
      break-inside: avoid;
      border: 1px solid #ddd;
      margin-bottom: 1rem;
    }
    
    .stat-card {
      break-inside: avoid;
      border: 1px solid #ddd;
    }
    
    table {
      break-inside: avoid;
    }
    
    .status-badge {
      border: 1px solid #333 !important;
    }
    
    h1, h2, h3 {
      color: #000 !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
  }

  .desktop-table {
    display: block;
  }

  .mobile-cards {
    display: none;
  }

  @media (max-width: 768px) {
    .desktop-table {
      display: none;
    }

    .mobile-cards {
      display: block;
    }
  }
</style>
</head>
<body>
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<div class="container">
  <div class="header no-print">
    <h1>گزارش شخصی من</h1>
    <a href="technician_dashboard.php" class="btn-back">
      <i class="fas fa-arrow-right" style="margin-left: 0.5rem;"></i>
      بازگشت
    </a>
  </div>

  <!-- فیلتر -->
  <div class="filter-section no-print">
    <h3 style="margin-bottom: 1rem; font-weight: 900; color: #1f2937; font-size: 1.1rem;">
      🔍 فیلتر گزارش
    </h3>
    <form method="GET" class="filter-form">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($view_tab) ?>">
      <div class="form-group">
        <label>
          <i class="fas fa-calendar-alt"></i>
          از تاریخ (شمسی)
        </label>
        <input type="text" name="date_from" id="dateFromInput" value="<?= htmlspecialchars($date_from_jalali) ?>" placeholder="1403/01/01" data-jdp>
      </div>
      <div class="form-group">
        <label>
          <i class="fas fa-calendar-alt"></i>
          تا تاریخ (شمسی)
        </label>
        <input type="text" name="date_to" id="dateToInput" value="<?= htmlspecialchars($date_to_jalali) ?>" placeholder="1403/12/29" data-jdp>
      </div>
      <div class="form-group">
        <label>
          <i class="fas fa-filter"></i>
          وضعیت
        </label>
        <select name="status">
          <option value="">همه وضعیت‌ها</option>
          <?php if ($view_tab === 'missions'): ?>
            <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>در انتظار</option>
            <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>تایید شده</option>
            <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>رد شده</option>
          <?php elseif ($view_tab === 'returns'): ?>
            <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>فعال</option>
            <option value="settled" <?= $status_filter === 'settled' ? 'selected' : '' ?>>تسویه شده</option>
          <?php elseif ($view_tab === 'warranties'): ?>
            <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>فعال</option>
            <option value="settled" <?= $status_filter === 'settled' ? 'selected' : '' ?>>تسویه شده</option>
            <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>تکمیل شده</option>
          <?php elseif ($view_tab === 'invoices'): ?>
            <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>فعال</option>
            <option value="used" <?= $status_filter === 'used' ? 'selected' : '' ?>>استفاده شده</option>
          <?php endif; ?>
        </select>
      </div>
      <button type="submit" class="btn-filter">
        <i class="fas fa-search" style="margin-left: 0.5rem;"></i>
        اعمال فیلتر
      </button>
      <?php if (!empty($date_from_jalali) || !empty($date_to_jalali) || !empty($status_filter)): ?>
        <a href="?tab=<?= htmlspecialchars($view_tab) ?>" class="btn-reset-filter">
          <i class="fas fa-times"></i>
          حذف فیلتر
        </a>
      <?php endif; ?>
    </form>
    <?php if (!empty($date_from_jalali) && !empty($date_to_jalali)): ?>
      <div style="text-align: center; margin-top: 1rem; color: #64748b; font-weight: 600;">
        📅 نمایش داده‌ها از <strong><?= htmlspecialchars($date_from_jalali) ?></strong> تا <strong><?= htmlspecialchars($date_to_jalali) ?></strong>
      </div>
    <?php else: ?>
      <div style="text-align: center; margin-top: 1rem; color: #64748b; font-weight: 600;">
        📅 نمایش <strong>همه زمان‌ها</strong>
      </div>
    <?php endif; ?>
  </div>

  <!-- آمار شخصی -->
  <div class="stats-grid">
    <div class="stat-card balance">
      <div class="stat-number"><?= number_format($currentBalance) ?></div>
      <div class="stat-label">💰 موجودی کیف پول</div>
    </div>
    <div class="stat-card missions">
      <div class="stat-number"><?= number_format($missionStats['total_missions']) ?></div>
      <div class="stat-label">🎯 کل ماموریت‌ها</div>
    </div>
    <div class="stat-card approved">
      <div class="stat-number"><?= number_format($missionStats['approved_missions']) ?></div>
      <div class="stat-label">✅ تایید شده</div>
    </div>
    <div class="stat-card transactions">
      <div class="stat-number"><?= number_format($transactionStats['total_income']) ?></div>
      <div class="stat-label">📈 کل درآمد</div>
    </div>
    <div class="stat-card returns">
      <div class="stat-number"><?= number_format($myReturnWarrantyStats['my_returns']) ?></div>
      <div class="stat-label">🔄 برگشتی‌ها</div>
    </div>
    <div class="stat-card returns">
      <div class="stat-number"><?= number_format($myReturnWarrantyStats['my_warranties']) ?></div>
      <div class="stat-label">🛡️ گارانتی‌ها</div>
    </div>
    <div class="stat-card invoices">
      <div class="stat-number"><?= number_format($invoiceStats['total_invoices']) ?></div>
      <div class="stat-label">🧾 فاکتورهای من</div>
    </div>
  </div>

  <!-- تب‌ها -->
  <div class="tabs no-print">
    <div class="tab <?= $view_tab === 'missions' ? 'active' : '' ?>" onclick="switchTab('missions')">
      📋 ماموریت‌ها
    </div>
    <div class="tab <?= $view_tab === 'returns' ? 'active' : '' ?>" onclick="switchTab('returns')">
      🔄 برگشتی‌ها
    </div>
    <div class="tab <?= $view_tab === 'warranties' ? 'active' : '' ?>" onclick="switchTab('warranties')">
      🛡️ گارانتی‌ها
    </div>
    <div class="tab <?= $view_tab === 'invoices' ? 'active' : '' ?>" onclick="switchTab('invoices')">
      🧾 فاکتورهای من
    </div>
  </div>

  <!-- محتوای تب‌ها -->
  <div class="tab-content">
    <!-- تب ماموریت‌ها -->
    <?php if ($view_tab === 'missions'): ?>
      <div class="export-buttons no-print">
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'data' => 'missions'])) ?>" class="btn-export">
          <i class="fas fa-file-excel"></i>
          خروجی Excel
        </a>
        <button onclick="window.print()" class="print-btn">
          <i class="fas fa-print"></i>
          چاپ
        </button>
      </div>
      
      <h2 style="margin-bottom: 1.5rem; font-weight: 900; color: #1f2937; font-size: 1.5rem;">
        📋 ماموریت‌های من با جزئیات آیتم‌ها (<?= count($missions) ?> از <?= $totalMissions ?> مورد)
      </h2>
      
      <?php if (count($missions) === 0): ?>
        <div class="empty-state">
          <i class="fas fa-inbox"></i>
          <h3>ماموریتی یافت نشد</h3>
          <p>در بازه زمانی انتخاب شده، هیچ ماموریتی ثبت نشده است.</p>
          <?php if (!empty($date_from_jalali) || !empty($date_to_jalali) || !empty($status_filter)): ?>
            <div class="suggestion">
              <strong>💡 پیشنهادات:</strong>
              <ul>
                <li>فیلترها را حذف کنید و "همه زمان‌ها" را انتخاب کنید</li>
                <li>وضعیت دیگری را انتخاب کنید</li>
                <li>بازه تاریخی گسترده‌تری انتخاب کنید</li>
              </ul>
            </div>
            <a href="?tab=missions" class="btn-reset-filter" style="margin-top: 1rem; display: inline-flex;">
              <i class="fas fa-sync-alt"></i>
              نمایش همه ماموریت‌ها
            </a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        
        <div class="desktop-table">
          <?php foreach ($missions as $mission): ?>
            <?php
              $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ? ORDER BY id");
              $stmtItems->execute([$mission['id']]);
              $missionItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
              
              $totalAmount = 0;
              foreach ($missionItems as $item) {
                $amount = (int)$item['price'];
                if ($item['type'] === '-') {
                  $totalAmount -= $amount;
                } else {
                  $totalAmount += $amount;
                }
              }
              $totalAmount += (int)$mission['discount'];
            ?>
            
            <div class="mission-card-mobile">
              <div class="mission-header-mobile">
                <div class="mission-customer-mobile">
                  ماموریت #<?= $mission['id'] ?> - <?= htmlspecialchars($mission['customer_name']) ?>
                </div>
                <div class="mission-meta-mobile">
                  <span><i class="fas fa-calendar"></i> <?= date('Y/m/d H:i', strtotime($mission['created_at'])) ?></span>
                  <span><i class="fas fa-box"></i> <?= count($missionItems) ?> آیتم</span>
                  <span><i class="fas fa-coins"></i> جمع: <?= number_format($totalAmount) ?></span>
                  <?php if ($mission['discount'] > 0): ?>
                    <span style="color: #059669;"><i class="fas fa-gift"></i> تخفیف: +<?= number_format($mission['discount']) ?></span>
                  <?php endif; ?>
                </div>

                <?php if (!empty($mission["description"])): ?>
                <div class="mission-description">
                  <div class="description-label">
                    <i class="fas fa-comment-alt"></i>
                    توضیحات:
                  </div>
                  <div class="description-text">
                    <?= nl2br(htmlspecialchars($mission["description"])) ?>
                  </div>
                </div>
                <?php endif; ?>
                
                <?php if ($mission['status'] === 'pending'): ?>
                  <span class="status-badge status-pending">
                    <i class="fas fa-clock"></i>
                    در انتظار
                  </span>
                <?php elseif ($mission['status'] === 'approved'): ?>
                  <span class="status-badge status-approved">
                    <i class="fas fa-check-circle"></i>
                    تایید شده
                  </span>
                <?php elseif ($mission['status'] === 'rejected'): ?>
                  <span class="status-badge status-rejected">
                    <i class="fas fa-times-circle"></i>
                    رد شده
                  </span>
                <?php endif; ?>
                
                <?php if ($mission['status'] === 'pending'): ?>
                  <div class="mission-controls">
                    <button class="btn-edit" onclick="editMission(<?= $mission['id'] ?>)">
                      <i class="fas fa-edit"></i>
                      ویرایش
                    </button>
                    <button class="btn-delete" onclick="deleteMission(<?= $mission['id'] ?>)">
                      <i class="fas fa-trash"></i>
                      حذف
                    </button>
                    <button class="btn-view" onclick="viewMissionDetails(<?= $mission['id'] ?>)">
                      <i class="fas fa-eye"></i>
                      مشاهده
                    </button>
                  </div>
                <?php endif; ?>
              </div>
              
              <div class="mission-items-mobile">
                <?php if (count($missionItems) > 0): ?>
                  <div class="items-summary">
                    <?php foreach ($missionItems as $index => $item): ?>
                      <div class="item-row">
                        <span class="item-name"><?= htmlspecialchars($item['name']) ?></span>
                        <span class="item-price <?= $item['type'] === '-' ? 'negative' : 'positive' ?>">
                          <?= $item['type'] === '-' ? '-' : '+' ?><?= number_format($item['price']) ?>
                        </span>
                      </div>
                    <?php endforeach; ?>
                    
                    <?php if ($mission['discount'] > 0): ?>
                      <div class="item-row">
                        <span class="item-name">💰 تخفیف</span>
                        <span class="item-price positive">+<?= number_format($mission['discount']) ?></span>
                      </div>
                    <?php endif; ?>
                    
                    <div class="item-row">
                      <span class="item-name">🧮 جمع نهایی</span>
                      <span class="item-price <?= $totalAmount >= 0 ? 'positive' : 'negative' ?>">
                        <?= $totalAmount >= 0 ? '+' : '' ?><?= number_format($totalAmount) ?>
                      </span>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        
        <div class="mobile-cards">
          <?php foreach ($missions as $mission): ?>
            <?php
              $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ? ORDER BY id");
              $stmtItems->execute([$mission['id']]);
              $missionItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
              
              $totalAmount = 0;
              foreach ($missionItems as $item) {
                $amount = (int)$item['price'];
                if ($item['type'] === '-') {
                  $totalAmount -= $amount;
                } else {
                  $totalAmount += $amount;
                }
              }
              $totalAmount += (int)$mission['discount'];
            ?>
            
            <div class="mission-card-mobile">
              <div class="mission-header-mobile">
                <div class="mission-customer-mobile">
                  ماموریت #<?= $mission['id'] ?> - <?= htmlspecialchars($mission['customer_name']) ?>
                </div>
                <div class="mission-meta-mobile">
                  <span><i class="fas fa-calendar"></i> <?= date('Y/m/d H:i', strtotime($mission['created_at'])) ?></span>
                  <span><i class="fas fa-box"></i> <?= count($missionItems) ?> آیتم</span>
                  <span><i class="fas fa-coins"></i> جمع: <?= number_format($totalAmount) ?></span>
                  <?php if ($mission['discount'] > 0): ?>
                    <span style="color: #059669;"><i class="fas fa-gift"></i> تخفیف: +<?= number_format($mission['discount']) ?></span>
                  <?php endif; ?>
                </div>

                <?php if (!empty($mission["description"])): ?>
                <div class="mission-description">
                  <div class="description-label">
                    <i class="fas fa-comment-alt"></i>
                    توضیحات:
                  </div>
                  <div class="description-text">
                    <?= nl2br(htmlspecialchars($mission["description"])) ?>
                  </div>
                </div>
                <?php endif; ?>
                
                <?php if ($mission['status'] === 'pending'): ?>
                  <span class="status-badge status-pending">
                    <i class="fas fa-clock"></i>
                    در انتظار
                  </span>
                <?php elseif ($mission['status'] === 'approved'): ?>
                  <span class="status-badge status-approved">
                    <i class="fas fa-check-circle"></i>
                    تایید شده
                  </span>
                <?php elseif ($mission['status'] === 'rejected'): ?>
                  <span class="status-badge status-rejected">
                    <i class="fas fa-times-circle"></i>
                    رد شده
                  </span>
                <?php endif; ?>
                
                <?php if ($mission['status'] === 'pending'): ?>
                  <div class="mission-controls">
                    <button class="btn-edit" onclick="editMission(<?= $mission['id'] ?>)">
                      <i class="fas fa-edit"></i>
                      ویرایش
                    </button>
                    <button class="btn-delete" onclick="deleteMission(<?= $mission['id'] ?>)">
                      <i class="fas fa-trash"></i>
                      حذف
                    </button>
                    <button class="btn-view" onclick="viewMissionDetails(<?= $mission['id'] ?>)">
                      <i class="fas fa-eye"></i>
                      مشاهده
                    </button>
                  </div>
                <?php endif; ?>
              </div>
              
              <div class="mission-items-mobile">
                <?php if (count($missionItems) > 0): ?>
                  <div class="items-summary">
                    <?php foreach ($missionItems as $index => $item): ?>
                      <div class="item-row">
                        <span class="item-name"><?= htmlspecialchars($item['name']) ?></span>
                        <span class="item-price <?= $item['type'] === '-' ? 'negative' : 'positive' ?>">
                          <?= $item['type'] === '-' ? '-' : '+' ?><?= number_format($item['price']) ?>
                        </span>
                      </div>
                    <?php endforeach; ?>
                    
                    <?php if ($mission['discount'] > 0): ?>
                      <div class="item-row">
                        <span class="item-name">💰 تخفیف</span>
                        <span class="item-price positive">+<?= number_format($mission['discount']) ?></span>
                      </div>
                    <?php endif; ?>
                    
                    <div class="item-row">
                      <span class="item-name">🧮 جمع نهایی</span>
                      <span class="item-price <?= $totalAmount >= 0 ? 'positive' : 'negative' ?>">
                        <?= $totalAmount >= 0 ? '+' : '' ?><?= number_format($totalAmount) ?>
                      </span>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        
      <?php endif; ?>
      
      <?php if ($totalMissionsPages > 1): ?>
        <div class="pagination no-print">
          <?php if ($missions_page > 1): ?>
            <a href="<?= buildPaginationUrl($_GET, 'missions_page', $missions_page - 1) ?>">&laquo; قبلی</a>
          <?php endif; ?>
          
          <?php for ($i = max(1, $missions_page - 2); $i <= min($totalMissionsPages, $missions_page + 2); $i++): ?>
            <?php if ($i === $missions_page): ?>
              <span class="current"><?= $i ?></span>
            <?php else: ?>
              <a href="<?= buildPaginationUrl($_GET, 'missions_page', $i) ?>"><?= $i ?></a>
            <?php endif; ?>
          <?php endfor; ?>
          
          <?php if ($missions_page < $totalMissionsPages): ?>
            <a href="<?= buildPaginationUrl($_GET, 'missions_page', $missions_page + 1) ?>">بعدی &raquo;</a>
          <?php endif; ?>
        </div>
        
        <div class="pagination-info no-print">
          صفحه <?= $missions_page ?> از <?= $totalMissionsPages ?> - مجموع: <?= number_format($totalMissions) ?> ماموریت
        </div>
      <?php endif; ?>
      
    <?php endif; ?>

    <!-- تب برگشتی‌ها -->
    <?php if ($view_tab === 'returns'): ?>
      <div class="export-buttons no-print">
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'data' => 'returns'])) ?>" class="btn-export">
          <i class="fas fa-file-excel"></i>
          خروجی Excel
        </a>
        <button onclick="window.print()" class="print-btn">
          <i class="fas fa-print"></i>
          چاپ
        </button>
      </div>
      
      <h2 style="margin-bottom: 1.5rem; font-weight: 900; color: #1f2937; font-size: 1.5rem;">
        🔄 برگشتی‌های من (<?= count($myReturns) ?> از <?= $totalReturns ?> مورد)
      </h2>
      
      <?php if (count($myReturns) === 0): ?>
        <div class="empty-state">
          <i class="fas fa-undo-alt"></i>
          <h3>برگشتی‌ای یافت نشد</h3>
          <p>در بازه زمانی انتخاب شده، هیچ برگشتی‌ای ثبت نشده است.</p>
          <?php if (!empty($date_from_jalali) || !empty($date_to_jalali) || !empty($status_filter)): ?>
            <div class="suggestion">
              <strong>💡 پیشنهادات:</strong>
              <ul>
                <li>فیلترها را حذف کنید و "همه زمان‌ها" را انتخاب کنید</li>
                <li>وضعیت دیگری را انتخاب کنید (فعال یا تسویه شده)</li>
                <li>بازه تاریخی گسترده‌تری انتخاب کنید</li>
              </ul>
            </div>
            <a href="?tab=returns" class="btn-reset-filter" style="margin-top: 1rem; display: inline-flex;">
              <i class="fas fa-sync-alt"></i>
              نمایش همه برگشتی‌ها
            </a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        
        <div class="desktop-table">
          <table style="width: 100%; border-collapse: collapse; margin-top: 1rem;">
            <thead>
              <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">شماره سند</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">کد ماموریت</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">مشتری</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">کالا</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">مبلغ</th>
                <th style="padding: 1rem; text-align: center; font-weight: 700; color: #374151;">وضعیت</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">تاریخ</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($myReturns as $return): ?>
                <tr style="border-bottom: 1px solid #e5e7eb;">
                  <td style="padding: 1rem; font-family: monospace; background: #f3f4f6; border-radius: 0.25rem; font-weight: 700;"><?= htmlspecialchars($return['document_number']) ?></td>
                  <td style="padding: 1rem; font-family: monospace; background: #eff6ff; border-radius: 0.25rem; font-weight: 600; color: #1e40af;"><?= htmlspecialchars($return['mission_code']) ?></td>
                  <td style="padding: 1rem;"><?= htmlspecialchars($return['customer_name']) ?></td>
                  <td style="padding: 1rem;"><?= htmlspecialchars($return['item_name']) ?></td>
                  <td style="padding: 1rem; direction: ltr; color: #dc2626; font-weight: 600;">
                    -<?= number_format($return['item_price']) ?>
                  </td>
                  <td style="padding: 1rem; text-align: center;">
                    <?php if ($return['status'] === 'settled'): ?>
                      <span class="status-badge status-settled">
                        <i class="fas fa-check-circle"></i>
                        تسویه شده
                      </span>
                    <?php else: ?>
                      <span class="status-badge status-pending">
                        <i class="fas fa-spinner fa-pulse"></i>
                        فعال
                      </span>
                    <?php endif; ?>
                  </td>
                  <td style="padding: 1rem;"><?= date('Y/m/d H:i', strtotime($return['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <div class="mobile-cards">
          <?php foreach ($myReturns as $return): ?>
            <div class="mission-card-mobile">
              <div class="mission-header-mobile">
                <div class="mission-customer-mobile">
                  🔄 برگشتی: <?= htmlspecialchars($return['customer_name']) ?>
                </div>
                <div class="mission-meta-mobile">
                  <span><i class="fas fa-file-invoice"></i> <?= htmlspecialchars($return['document_number']) ?></span>
                  <span><i class="fas fa-code-branch"></i> <?= htmlspecialchars($return['mission_code']) ?></span>
                  <span><i class="fas fa-calendar"></i> <?= date('Y/m/d H:i', strtotime($return['created_at'])) ?></span>
                </div>
                <?php if ($return['status'] === 'settled'): ?>
                  <span class="status-badge status-settled">
                    <i class="fas fa-check-circle"></i>
                    تسویه شده
                  </span>
                <?php else: ?>
                  <span class="status-badge status-pending">
                    <i class="fas fa-spinner fa-pulse"></i>
                    فعال
                  </span>
                <?php endif; ?>
              </div>
              <div class="mission-items-mobile">
                <div class="items-summary">
                  <div class="item-row">
                    <span class="item-name">📦 کالا</span>
                    <span><?= htmlspecialchars($return['item_name']) ?></span>
                  </div>
                  <div class="item-row">
                    <span class="item-name">💰 مبلغ</span>
                    <span class="item-price negative">-<?= number_format($return['item_price']) ?></span>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        
      <?php endif; ?>

      <?php if ($totalReturnsPages > 1): ?>
        <div class="pagination no-print">
          <?php if ($returns_page > 1): ?>
            <a href="<?= buildPaginationUrl($_GET, 'returns_page', $returns_page - 1) ?>">&laquo; قبلی</a>
          <?php endif; ?>
          
          <?php for ($i = max(1, $returns_page - 2); $i <= min($totalReturnsPages, $returns_page + 2); $i++): ?>
            <?php if ($i === $returns_page): ?>
              <span class="current"><?= $i ?></span>
            <?php else: ?>
              <a href="<?= buildPaginationUrl($_GET, 'returns_page', $i) ?>"><?= $i ?></a>
            <?php endif; ?>
          <?php endfor; ?>
          
          <?php if ($returns_page < $totalReturnsPages): ?>
            <a href="<?= buildPaginationUrl($_GET, 'returns_page', $returns_page + 1) ?>">بعدی &raquo;</a>
          <?php endif; ?>
        </div>
        
        <div class="pagination-info no-print">
          صفحه <?= $returns_page ?> از <?= $totalReturnsPages ?> - مجموع: <?= number_format($totalReturns) ?> برگشتی
        </div>
      <?php endif; ?>

    <?php endif; ?>

    <!-- تب گارانتی‌ها -->
    <?php if ($view_tab === 'warranties'): ?>
      <div class="export-buttons no-print">
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'data' => 'warranties'])) ?>" class="btn-export">
          <i class="fas fa-file-excel"></i>
          خروجی Excel
        </a>
        <button onclick="window.print()" class="print-btn">
          <i class="fas fa-print"></i>
          چاپ
        </button>
      </div>
      
      <h2 style="margin-bottom: 1.5rem; font-weight: 900; color: #1f2937; font-size: 1.5rem;">
        🛡️ گارانتی‌های من (<?= count($myWarranties) ?> از <?= $totalWarranties ?> مورد)
      </h2>
      
      <?php if (count($myWarranties) === 0): ?>
        <div class="empty-state">
          <i class="fas fa-shield-alt"></i>
          <h3>گارانتی‌ای یافت نشد</h3>
          <p>در بازه زمانی انتخاب شده، هیچ گارانتی‌ای ثبت نشده است.</p>
          <?php if (!empty($date_from_jalali) || !empty($date_to_jalali) || !empty($status_filter)): ?>
            <div class="suggestion">
              <strong>💡 پیشنهادات:</strong>
              <ul>
                <li>فیلترها را حذف کنید و "همه زمان‌ها" را انتخاب کنید</li>
                <li>وضعیت دیگری را انتخاب کنید (فعال، تسویه شده یا تکمیل شده)</li>
                <li>بازه تاریخی گسترده‌تری انتخاب کنید</li>
              </ul>
            </div>
            <a href="?tab=warranties" class="btn-reset-filter" style="margin-top: 1rem; display: inline-flex;">
              <i class="fas fa-sync-alt"></i>
              نمایش همه گارانتی‌ها
            </a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        
        <div class="desktop-table">
          <table style="width: 100%; border-collapse: collapse; margin-top: 1rem;">
            <thead>
              <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">شماره سند</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">کد ماموریت</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">مشتری</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">خدمات</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">مبلغ</th>
                <th style="padding: 1rem; text-align: center; font-weight: 700; color: #374151;">وضعیت</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">تاریخ</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($myWarranties as $warranty): ?>
                <tr style="border-bottom: 1px solid #e5e7eb;">
                  <td style="padding: 1rem; font-family: monospace; background: #f3f4f6; border-radius: 0.25rem; font-weight: 700;"><?= htmlspecialchars($warranty['document_number']) ?></td>
                  <td style="padding: 1rem; font-family: monospace; background: #eff6ff; border-radius: 0.25rem; font-weight: 600; color: #1e40af;"><?= htmlspecialchars($warranty['mission_code']) ?></td>
                  <td style="padding: 1rem;"><?= htmlspecialchars($warranty['customer_name']) ?></td>
                  <td style="padding: 1rem;"><?= htmlspecialchars($warranty['item_name']) ?></td>
                  <td style="padding: 1rem; direction: ltr; color: #059669; font-weight: 600;">
                    +<?= number_format($warranty['item_price']) ?>
                  </td>
                  <td style="padding: 1rem; text-align: center;">
                    <?php if ($warranty['status'] === 'pending'): ?>
                      <span class="status-badge status-pending">
                        <i class="fas fa-shield-alt"></i>
                        فعال
                      </span>
                    <?php elseif ($warranty['status'] === 'settled'): ?>
                      <span class="status-badge status-settled">
                        <i class="fas fa-check-circle"></i>
                        تسویه شده
                      </span>
                    <?php elseif ($warranty['status'] === 'completed'): ?>
                      <span class="status-badge status-completed">
                        <i class="fas fa-flag-checkered"></i>
                        تکمیل شده
                      </span>
                    <?php endif; ?>
                  </td>
                  <td style="padding: 1rem;"><?= date('Y/m/d H:i', strtotime($warranty['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <div class="mobile-cards">
          <?php foreach ($myWarranties as $warranty): ?>
            <div class="mission-card-mobile">
              <div class="mission-header-mobile">
                <div class="mission-customer-mobile">
                  🛡️ گارانتی: <?= htmlspecialchars($warranty['customer_name']) ?>
                </div>
                <div class="mission-meta-mobile">
                  <span><i class="fas fa-file-invoice"></i> <?= htmlspecialchars($warranty['document_number']) ?></span>
                  <span><i class="fas fa-code-branch"></i> <?= htmlspecialchars($warranty['mission_code']) ?></span>
                  <span><i class="fas fa-calendar"></i> <?= date('Y/m/d H:i', strtotime($warranty['created_at'])) ?></span>
                </div>
                <?php if ($warranty['status'] === 'pending'): ?>
                  <span class="status-badge status-pending">
                    <i class="fas fa-shield-alt"></i>
                    فعال
                  </span>
                <?php elseif ($warranty['status'] === 'settled'): ?>
                  <span class="status-badge status-settled">
                    <i class="fas fa-check-circle"></i>
                    تسویه شده
                  </span>
                <?php elseif ($warranty['status'] === 'completed'): ?>
                  <span class="status-badge status-completed">
                    <i class="fas fa-flag-checkered"></i>
                    تکمیل شده
                  </span>
                <?php endif; ?>
              </div>
              <div class="mission-items-mobile">
                <div class="items-summary">
                  <div class="item-row">
                    <span class="item-name">🔧 خدمات</span>
                    <span><?= htmlspecialchars($warranty['item_name']) ?></span>
                  </div>
                  <div class="item-row">
                    <span class="item-name">💰 مبلغ</span>
                    <span class="item-price positive">+<?= number_format($warranty['item_price']) ?></span>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        
      <?php endif; ?>

      <?php if ($totalWarrantiesPages > 1): ?>
        <div class="pagination no-print">
          <?php if ($warranties_page > 1): ?>
            <a href="<?= buildPaginationUrl($_GET, 'warranties_page', $warranties_page - 1) ?>">&laquo; قبلی</a>
          <?php endif; ?>
          
          <?php for ($i = max(1, $warranties_page - 2); $i <= min($totalWarrantiesPages, $warranties_page + 2); $i++): ?>
            <?php if ($i === $warranties_page): ?>
              <span class="current"><?= $i ?></span>
            <?php else: ?>
              <a href="<?= buildPaginationUrl($_GET, 'warranties_page', $i) ?>"><?= $i ?></a>
            <?php endif; ?>
          <?php endfor; ?>
          
          <?php if ($warranties_page < $totalWarrantiesPages): ?>
            <a href="<?= buildPaginationUrl($_GET, 'warranties_page', $warranties_page + 1) ?>">بعدی &raquo;</a>
          <?php endif; ?>
        </div>
        
        <div class="pagination-info no-print">
          صفحه <?= $warranties_page ?> از <?= $totalWarrantiesPages ?> - مجموع: <?= number_format($totalWarranties) ?> گارانتی
        </div>
      <?php endif; ?>

    <?php endif; ?>

    <!-- تب فاکتورهای من (جدید) -->
    <?php if ($view_tab === 'invoices'): ?>
      <div class="export-buttons no-print">
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'data' => 'invoices'])) ?>" class="btn-export">
          <i class="fas fa-file-excel"></i>
          خروجی Excel
        </a>
        <button onclick="window.print()" class="print-btn">
          <i class="fas fa-print"></i>
          چاپ
        </button>
      </div>
      
      <h2 style="margin-bottom: 1.5rem; font-weight: 900; color: #1f2937; font-size: 1.5rem;">
        🧾 فاکتورهای من (<?= count($myInvoices) ?> از <?= $totalInvoices ?> مورد)
      </h2>
      
      <?php if (count($myInvoices) === 0): ?>
        <div class="empty-state">
          <i class="fas fa-file-invoice"></i>
          <h3>فاکتوری یافت نشد</h3>
          <p>در بازه زمانی انتخاب شده، هیچ فاکتوری ثبت نشده است.</p>
          <?php if (!empty($date_from_jalali) || !empty($date_to_jalali) || !empty($status_filter)): ?>
            <div class="suggestion">
              <strong>💡 پیشنهادات:</strong>
              <ul>
                <li>فیلترها را حذف کنید و "همه زمان‌ها" را انتخاب کنید</li>
                <li>وضعیت دیگری را انتخاب کنید (فعال یا استفاده شده)</li>
                <li>بازه تاریخی گسترده‌تری انتخاب کنید</li>
              </ul>
            </div>
            <a href="?tab=invoices" class="btn-reset-filter" style="margin-top: 1rem; display: inline-flex;">
              <i class="fas fa-sync-alt"></i>
              نمایش همه فاکتورها
            </a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        
        <div class="desktop-table">
          <table style="width: 100%; border-collapse: collapse; margin-top: 1rem;">
            <thead>
              <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">شماره سند</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">مشتری</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">کد اشتراک</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">آیتم‌ها</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">مبلغ کل</th>
                <th style="padding: 1rem; text-align: center; font-weight: 700; color: #374151;">وضعیت</th>
                <th style="padding: 1rem; text-align: center; font-weight: 700; color: #374151;">عملیات</th>
                <th style="padding: 1rem; text-align: right; font-weight: 700; color: #374151;">تاریخ</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($myInvoices as $invoice): ?>
                <tr style="border-bottom: 1px solid #e5e7eb;">
                  <td style="padding: 1rem; font-family: monospace; background: #fef3e2; border-radius: 0.25rem; font-weight: 700; color: #92400e;"><?= htmlspecialchars($invoice['document_number']) ?></td>
                  <td style="padding: 1rem; font-weight: 600;"><?= htmlspecialchars($invoice['customer_name']) ?></td>
                  <td style="padding: 1rem; font-family: monospace; color: #3b82f6;"><?= htmlspecialchars($invoice['subscription_code'] ?: '-') ?></td>
                  <td style="padding: 1rem; text-align: center; font-weight: 600; color: #64748b;"><?= $invoice['items_count'] ?> آیتم</td>
                  <td style="padding: 1rem; direction: ltr; color: #059669; font-weight: 700;">
                    <?= number_format($invoice['total_amount']) ?> تومان
                  </td>
                  <td style="padding: 1rem; text-align: center;">
                    <?php if ($invoice['is_used']): ?>
                      <span class="status-badge status-used">
                        <i class="fas fa-check"></i>
                        استفاده شده
                      </span>
                    <?php else: ?>
                      <span class="status-badge status-active">
                        <i class="fas fa-play-circle"></i>
                        فعال
                      </span>
                    <?php endif; ?>
                  </td>
                  <td style="padding: 1rem; text-align: center;">
                    <?php if ($invoice['is_used'] && $invoice['used_in_mission_id']): ?>
                      <button class="btn-reactivate" onclick="reactivateInvoice(<?= $invoice['id'] ?>, '<?= htmlspecialchars($invoice['document_number']) ?>')">
                        <i class="fas fa-redo"></i>
                        فعال‌سازی
                      </button>
                    <?php else: ?>
                      <span style="color: #6b7280; font-size: 0.8rem;">-</span>
                    <?php endif; ?>
                  </td>
                  <td style="padding: 1rem;"><?= date('Y/m/d H:i', strtotime($invoice['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <div class="mobile-cards">
          <?php foreach ($myInvoices as $invoice): ?>
            <div class="invoice-card-mobile <?= $invoice['is_used'] ? 'used' : '' ?>">
              <div class="invoice-header-mobile <?= $invoice['is_used'] ? 'used' : '' ?>">
                <div class="invoice-number-mobile <?= $invoice['is_used'] ? 'used' : '' ?>">
                  <i class="fas fa-file-invoice"></i>
                  فاکتور: <?= htmlspecialchars($invoice['document_number']) ?>
                </div>
                <div class="mission-meta-mobile">
                  <span><i class="fas fa-user"></i> <?= htmlspecialchars($invoice['customer_name']) ?></span>
                  <span><i class="fas fa-id-card"></i> <?= htmlspecialchars($invoice['subscription_code'] ?: 'بدون کد') ?></span>
                  <span><i class="fas fa-calendar"></i> <?= date('Y/m/d H:i', strtotime($invoice['created_at'])) ?></span>
                </div>
                
                <?php if ($invoice['is_used']): ?>
                  <span class="status-badge status-used">
                    <i class="fas fa-check"></i>
                    استفاده شده
                  </span>
                <?php else: ?>
                  <span class="status-badge status-active">
                    <i class="fas fa-play-circle"></i>
                    فعال
                  </span>
                <?php endif; ?>

                <?php if ($invoice['is_used'] && $invoice['used_in_mission_id']): ?>
                  <div style="margin-top: 0.75rem; padding: 0.5rem; background: rgba(239, 68, 68, 0.1); border-radius: 0.5rem; font-size: 0.75rem; color: #dc2626; font-weight: 600; text-align: center;">
                    <i class="fas fa-link"></i>
                    استفاده شده در ماموریت #<?= $invoice['used_in_mission_id'] ?>
                  </div>
                  
                  <div class="mission-controls">
                    <button class="btn-reactivate" onclick="reactivateInvoice(<?= $invoice['id'] ?>, '<?= htmlspecialchars($invoice['document_number']) ?>')">
                      <i class="fas fa-redo"></i>
                      فعال‌سازی مجدد
                    </button>
                  </div>
                <?php endif; ?>
              </div>
              
              <div class="mission-items-mobile">
                <div class="items-summary">
                  <div class="item-row">
                    <span class="item-name">📦 تعداد آیتم‌ها</span>
                    <span><?= $invoice['items_count'] ?> آیتم</span>
                  </div>
                  <div class="item-row">
                    <span class="item-name">💰 مبلغ کل</span>
                    <span class="item-price positive"><?= number_format($invoice['total_amount']) ?> تومان</span>
                  </div>
                  <?php if (!empty($invoice['mobile'])): ?>
                  <div class="item-row">
                    <span class="item-name">📱 موبایل</span>
                    <span style="direction: ltr;"><?= htmlspecialchars($invoice['mobile']) ?></span>
                  </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        
      <?php endif; ?>

      <?php if ($totalInvoicesPages > 1): ?>
        <div class="pagination no-print">
          <?php if ($invoices_page > 1): ?>
            <a href="<?= buildPaginationUrl($_GET, 'invoices_page', $invoices_page - 1) ?>">&laquo; قبلی</a>
          <?php endif; ?>
          
          <?php for ($i = max(1, $invoices_page - 2); $i <= min($totalInvoicesPages, $invoices_page + 2); $i++): ?>
            <?php if ($i === $invoices_page): ?>
              <span class="current"><?= $i ?></span>
            <?php else: ?>
              <a href="<?= buildPaginationUrl($_GET, 'invoices_page', $i) ?>"><?= $i ?></a>
            <?php endif; ?>
          <?php endfor; ?>
          
          <?php if ($invoices_page < $totalInvoicesPages): ?>
            <a href="<?= buildPaginationUrl($_GET, 'invoices_page', $invoices_page + 1) ?>">بعدی &raquo;</a>
          <?php endif; ?>
        </div>
        
        <div class="pagination-info no-print">
          صفحه <?= $invoices_page ?> از <?= $totalInvoicesPages ?> - مجموع: <?= number_format($totalInvoices) ?> فاکتور
        </div>
      <?php endif; ?>

    <?php endif; ?>
  </div>
</div>

<!-- Modal برای ویرایش ماموریت -->
<div id="editModal" class="modal">
  <div class="modal-content">
    <span class="close" onclick="closeModal()">&times;</span>
    <h3 style="margin-bottom: 1rem; font-weight: 900; color: #1f2937;">✏️ ویرایش ماموریت</h3>
    <form id="editForm" class="modal-form">
      <input type="hidden" id="editMissionId">
      <label for="editCustomerName">نام مشتری:</label>
      <input type="text" id="editCustomerName" required>
      
      <label for="editDiscount">تخفیف:</label>
      <input type="number" id="editDiscount" min="0" value="0">
      
      <label for="editDescription">توضیحات:</label>
      <textarea id="editDescription" rows="3" placeholder="توضیحات اضافی..."></textarea>
      
      <div class="modal-buttons">
        <button type="submit" class="btn-save">💾 ذخیره</button>
        <button type="button" class="btn-cancel" onclick="closeModal()">❌ لغو</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal برای مشاهده جزئیات -->
<div id="viewModal" class="modal">
  <div class="modal-content">
    <span class="close" onclick="closeViewModal()">&times;</span>
    <h3 style="margin-bottom: 1rem; font-weight: 900; color: #1f2937;">👁️ جزئیات ماموریت</h3>
    <div id="missionDetails"></div>
  </div>
</div>

<!-- Loading indicator -->
<div id="loadingIndicator" class="loading">
  <div class="spinner"></div>
  <p>در حال پردازش...</p>
</div>

<!-- Persian DatePicker JS -->
<script src="https://unpkg.com/@majidh1/jalalidatepicker/dist/jalalidatepicker.min.js"></script>

<script>
// راه‌اندازی تقویم شمسی
jalaliDatepicker.startWatch({
  separatorChar: "/",
  changeMonthRotate: false,
  showTodayBtn: true,
  showEmptyBtn: true
});

// انیمیشن بارگذاری
window.addEventListener('load', function() {
  document.body.style.opacity = '0';
  document.body.style.transition = 'opacity 0.5s ease';
  
  setTimeout(() => {
    document.body.style.opacity = '1';
  }, 100);
});

// تبديل تب‌ها
function switchTab(tabName) {
  const currentParams = new URLSearchParams(window.location.search);
  currentParams.set('tab', tabName);
  currentParams.delete('missions_page');
  currentParams.delete('returns_page');
  currentParams.delete('warranties_page');
  currentParams.delete('invoices_page');
  // حذف فیلتر status هنگام تغییر تب
  currentParams.delete('status');
  window.location.href = '?' + currentParams.toString();
}

// بازگردانی فاکتور به حالت فعال
function reactivateInvoice(invoiceId, documentNumber) {
  if (confirm(`آیا از فعال‌سازی مجدد فاکتور شماره "${documentNumber}" اطمینان دارید؟\n\nپس از فعال‌سازی، این فاکتور دوباره قابل استفاده خواهد بود.`)) {
    showLoading();
    
    fetch('', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
      },
      body: `action=reactivate_invoice&invoice_id=${invoiceId}`
    })
    .then(response => response.json())
    .then(data => {
      hideLoading();
      if (data.success) {
        showNotification(data.message, 'success');
        setTimeout(() => {
          location.reload();
        }, 1500);
      } else {
        showNotification('خطا: ' + data.message, 'error');
      }
    })
    .catch(error => {
      hideLoading();
      showNotification('خطا در فعال‌سازی فاکتور', 'error');
    });
  }
}

// ویرایش ماموریت
function editMission(missionId) {
  showLoading();
  
  fetch('', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
    },
    body: 'action=get_mission_details&mission_id=' + missionId
  })
  .then(response => response.json())
  .then(data => {
    hideLoading();
    if (data.success) {
      document.getElementById('editMissionId').value = missionId;
      document.getElementById('editCustomerName').value = data.data.customer_name;
      document.getElementById('editDiscount').value = data.data.discount || 0;
      document.getElementById('editDescription').value = data.data.description || '';
      document.getElementById('editModal').style.display = 'block';
    } else {
      showNotification('خطا: ' + data.message, 'error');
    }
  })
  .catch(error => {
    hideLoading();
    showNotification('خطا در دریافت اطلاعات', 'error');
  });
}

// حذف ماموریت
function deleteMission(missionId) {
  if (confirm('آیا از حذف این ماموریت اطمینان دارید؟')) {
    showLoading();
    
    fetch('', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
      },
      body: 'action=delete_mission&mission_id=' + missionId
    })
    .then(response => response.json())
    .then(data => {
      hideLoading();
      if (data.success) {
        showNotification(data.message, 'success');
        setTimeout(() => {
          location.reload();
        }, 1500);
      } else {
        showNotification('خطا: ' + data.message, 'error');
      }
    })
    .catch(error => {
      hideLoading();
      showNotification('خطا در حذف ماموریت', 'error');
    });
  }
}

// مشاهده جزئیات ماموریت
function viewMissionDetails(missionId) {
  showLoading();
  
  fetch('', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
    },
    body: 'action=get_mission_details&mission_id=' + missionId
  })
  .then(response => response.json())
  .then(data => {
    hideLoading();
    if (data.success) {
      const mission = data.data;
      document.getElementById('missionDetails').innerHTML = `
        <div style="background: #f8fafc; padding: 1rem; border-radius: 0.75rem; margin-bottom: 1rem;">
          <p><strong>شماره ماموریت:</strong> ${mission.id}</p>
          <p><strong>نام مشتری:</strong> ${mission.customer_name}</p>
          <p><strong>تاریخ ثبت:</strong> ${new Date(mission.created_at).toLocaleDateString('fa-IR')}</p>
          <p><strong>وضعیت:</strong> ${getStatusText(mission.status)}</p>
          <p><strong>تخفیف:</strong> ${parseInt(mission.discount || 0).toLocaleString()} تومان</p>
          <p><strong>توضیحات:</strong> ${mission.description || 'ندارد'}</p>
        </div>
      `;
      document.getElementById('viewModal').style.display = 'block';
    } else {
      showNotification('خطا: ' + data.message, 'error');
    }
  })
  .catch(error => {
    hideLoading();
    showNotification('خطا در دریافت اطلاعات', 'error');
  });
}

// تابع کمکی برای وضعیت
function getStatusText(status) {
  switch(status) {
    case 'pending': return '⏳ در انتظار';
    case 'approved': return '✅ تایید شده';
    case 'rejected': return '❌ رد شده';
    default: return status;
  }
}

// بستن modal ویرایش
function closeModal() {
  document.getElementById('editModal').style.display = 'none';
}

// بستن modal مشاهده
function closeViewModal() {
  document.getElementById('viewModal').style.display = 'none';
}

// نمایش loading
function showLoading() {
  document.getElementById('loadingIndicator').style.display = 'block';
}

// پنهان کردن loading
function hideLoading() {
  document.getElementById('loadingIndicator').style.display = 'none';
}

// نمایش نوتیفیکیشن
function showNotification(message, type) {
  const notification = document.createElement('div');
  notification.className = `notification ${type}`;
  
  if (type === 'success') {
    notification.innerHTML = '<i class="fas fa-check-circle"></i> ' + message;
  } else {
    notification.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + message;
  }
  
  document.body.appendChild(notification);
  
  setTimeout(() => {
    notification.style.animation = 'slideOutRight 0.3s ease forwards';
    setTimeout(() => {
      document.body.removeChild(notification);
    }, 300);
  }, 3000);
}

// پردازش فرم ویرایش
document.getElementById('editForm').addEventListener('submit', function(e) {
  e.preventDefault();
  
  const missionId = document.getElementById('editMissionId').value;
  const customerName = document.getElementById('editCustomerName').value;
  const discount = document.getElementById('editDiscount').value;
  const description = document.getElementById('editDescription').value;
  
  showLoading();
  
  fetch('', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
    },
    body: `action=update_mission&mission_id=${missionId}&customer_name=${encodeURIComponent(customerName)}&discount=${discount}&description=${encodeURIComponent(description)}`
  })
  .then(response => response.json())
  .then(data => {
    hideLoading();
    if (data.success) {
      showNotification(data.message, 'success');
      closeModal();
      setTimeout(() => {
        location.reload();
      }, 1500);
    } else {
      showNotification('خطا: ' + data.message, 'error');
    }
  })
  .catch(error => {
    hideLoading();
    showNotification('خطا در به‌روزرسانی', 'error');
  });
});

// بستن modal با کلیک روی پس‌زمینه
window.onclick = function(event) {
  const editModal = document.getElementById('editModal');
  const viewModal = document.getElementById('viewModal');
  
  if (event.target === editModal) {
    closeModal();
  }
  if (event.target === viewModal) {
    closeViewModal();
  }
}

// افکت‌های تعاملی
document.addEventListener('DOMContentLoaded', function() {
  // انیمیشن برای آمار
  const statNumbers = document.querySelectorAll('.stat-number');
  statNumbers.forEach(stat => {
    const finalValue = parseInt(stat.textContent.replace(/[^0-9-]/g, ''));
    let currentValue = 0;
    const increment = finalValue / 50;
    const timer = setInterval(() => {
      currentValue += increment;
      if ((increment > 0 && currentValue >= finalValue) || (increment < 0 && currentValue <= finalValue)) {
        currentValue = finalValue;
        clearInterval(timer);
      }
      stat.textContent = Math.floor(currentValue).toLocaleString('fa-IR');
    }, 30);
  });

  // افکت ریپل برای دکمه‌ها
  const buttons = document.querySelectorAll('button, .btn-back, .btn-export');
  buttons.forEach(button => {
    button.addEventListener('click', function(e) {
      const ripple = document.createElement('span');
      const rect = this.getBoundingClientRect();
      const size = Math.max(rect.width, rect.height);
      const x = e.clientX - rect.left - size / 2;
      const y = e.clientY - rect.top - size / 2;
      
      ripple.style.width = ripple.style.height = size + 'px';
      ripple.style.left = x + 'px';
      ripple.style.top = y + 'px';
      ripple.classList.add('ripple');
      
      this.style.position = 'relative';
      this.style.overflow = 'hidden';
      this.appendChild(ripple);
      
      setTimeout(() => {
        ripple.remove();
      }, 600);
    });
  });

  // اسکرول smooth برای کارت‌ها
  const missionCards = document.querySelectorAll('.mission-card-mobile, .invoice-card-mobile');
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.style.opacity = '1';
        entry.target.style.transform = 'translateY(0)';
      }
    });
  });

  missionCards.forEach(card => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(20px)';
    card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
    observer.observe(card);
  });
});
</script>

<style>
/* استایل ریپل */
.ripple {
  position: absolute;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.4);
  transform: scale(0);
  animation: ripple-animation 0.6s linear;
  pointer-events: none;
}

@keyframes ripple-animation {
  to {
    transform: scale(4);
    opacity: 0;
  }
}

/* انیمیشن‌های نوتیفیکیشن */
@keyframes slideInRight {
  from {
    transform: translateX(100%);
    opacity: 0;
  }
  to {
    transform: translateX(0);
    opacity: 1;
  }
}

@keyframes slideOutRight {
  from {
    transform: translateX(0);
    opacity: 1;
  }
  to {
    transform: translateX(100%);
    opacity: 0;
  }
}

/* بهبود فوکوس */
button:focus-visible,
.btn-back:focus-visible,
.btn-export:focus-visible,
input:focus-visible,
select:focus-visible {
  outline: 3px solid #8b5cf6;
  outline-offset: 4px;
}
</style>
</body>
</html>