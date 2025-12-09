<?php
// financial_management.php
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

function get_jalali_date_formatted($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

// پردازش دریافت پرداخت
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['receive_payment'])) {
    $payment_id = (int)$_POST['payment_id'];
    
    try {
        $pdo->beginTransaction();
        
        // بروزرسانی وضعیت پرداخت
        $stmt = $pdo->prepare("UPDATE invoice_payments SET is_received = 1, received_at = NOW(), status = 'paid' WHERE id = ?");
        $stmt->execute([$payment_id]);
        
        $pdo->commit();
        $_SESSION['message'] = "پرداخت با موفقیت دریافت شد.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "خطا در دریافت پرداخت: " . $e->getMessage();
    }
    
    header("Location: financial_management.php");
    exit;
}

// دریافت فیلترها
$filter_status = $_GET['status'] ?? '';
$filter_payment_type = $_GET['payment_type'] ?? '';
$filter_search = $_GET['search'] ?? '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';

// ساخت Query با فیلترها
$whereConditions = [];
$params = [];

if ($filter_status !== '') {
    switch ($filter_status) {
        case 'settled':
            $whereConditions[] = "si.is_fully_paid = 1";
            break;
        case 'partial':
            $whereConditions[] = "si.settlement_status = 'partial'";
            break;
        case 'unsettled':
            $whereConditions[] = "si.settlement_status = 'unsettled'";
            break;
        case 'overdue_warning':
            $whereConditions[] = "si.remaining_amount > 0 AND DATEDIFF(NOW(), si.created_at) > 30 AND DATEDIFF(NOW(), si.created_at) <= 90";
            break;
        case 'overdue_critical':
            $whereConditions[] = "si.remaining_amount > 0 AND DATEDIFF(NOW(), si.created_at) > 90";
            break;
    }
}

if ($filter_search !== '') {
    $whereConditions[] = "(si.customer_name LIKE ? OR si.document_number LIKE ? OR si.mobile LIKE ?)";
    $searchTerm = '%' . $filter_search . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if ($filter_date_from !== '') {
    $whereConditions[] = "DATE(si.created_at) >= ?";
    $params[] = $filter_date_from;
}

if ($filter_date_to !== '') {
    $whereConditions[] = "DATE(si.created_at) <= ?";
    $params[] = $filter_date_to;
}

$whereClause = count($whereConditions) > 0 ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// دریافت فاکتورها
$query = "
    SELECT 
        si.*,
        u.username as settled_by_name,
        DATEDIFF(NOW(), si.created_at) as days_since_creation,
        COUNT(DISTINCT ip.id) as payment_count
    FROM sales_invoices si
    LEFT JOIN users u ON si.settled_by = u.id
    LEFT JOIN invoice_payments ip ON si.id = ip.invoice_id
    {$whereClause}
    GROUP BY si.id
    ORDER BY si.created_at DESC
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// محاسبه آمار کلی
$statsQuery = "
    SELECT 
        COUNT(*) as total_invoices,
        SUM(total_amount) as total_sales,
        SUM(discount_amount) as total_discounts,
        SUM(paid_amount) as total_received,
        SUM(remaining_amount) as total_remaining,
        SUM(CASE WHEN is_fully_paid = 1 THEN 1 ELSE 0 END) as settled_count,
        SUM(CASE WHEN settlement_status = 'partial' THEN 1 ELSE 0 END) as partial_count,
        SUM(CASE WHEN settlement_status = 'unsettled' THEN 1 ELSE 0 END) as unsettled_count,
        SUM(CASE WHEN remaining_amount > 0 AND DATEDIFF(NOW(), created_at) > 30 AND DATEDIFF(NOW(), created_at) <= 90 THEN 1 ELSE 0 END) as warning_count,
        SUM(CASE WHEN remaining_amount > 0 AND DATEDIFF(NOW(), created_at) > 90 THEN 1 ELSE 0 END) as critical_count
    FROM sales_invoices
";

$stmtStats = $pdo->query($statsQuery);
$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

// دریافت پرداخت‌های سررسید گذشته
$overduePaymentsQuery = "
    SELECT 
        ip.*,
        si.document_number,
        si.customer_name,
        si.mobile,
        DATEDIFF(NOW(), ip.payment_date) as days_overdue
    FROM invoice_payments ip
    JOIN sales_invoices si ON ip.invoice_id = si.id
    WHERE ip.is_received = 0 
      AND ip.payment_date < CURDATE()
      AND ip.payment_type IN ('check', 'installment')
    ORDER BY days_overdue DESC
    LIMIT 10
";

$stmtOverdue = $pdo->query($overduePaymentsQuery);
$overduePayments = $stmtOverdue->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت مالی و پرداخت</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(16, 185, 129, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(59, 130, 246, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(245, 158, 11, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    min-height: 100vh;
    padding: 1.5rem;
    color: #1e293b;
  }

  h1 {
    text-align: center;
    font-weight: 900;
    font-size: 2.5rem;
    margin-bottom: 2rem;
    background: linear-gradient(90deg, #10b981, #059669);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
  }

  .back-dashboard {
    position: fixed;
    top: 1.5rem;
    left: 1.5rem;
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
  }

  .back-dashboard:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 30px rgba(107, 114, 128, 0.5);
  }

  .container {
    max-width: 1600px;
    margin: 0 auto;
    padding-top: 1rem;
  }

  .message {
    max-width: 1400px;
    margin: 0 auto 1.5rem;
    padding: 1.25rem 1.5rem;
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

  /* کارت‌های آمار */
  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
  }

  .stat-card {
    background: white;
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
    border: 2px solid;
    transition: all 0.3s ease;
  }

  .stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
  }

  .stat-card.total {
    border-color: #3b82f6;
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
  }

  .stat-card.receivable {
    border-color: #f59e0b;
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
  }

  .stat-card.received {
    border-color: #10b981;
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
  }

  .stat-card.remaining {
    border-color: #ef4444;
    background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
  }

  .stat-icon {
    font-size: 2.5rem;
    margin-bottom: 0.5rem;
  }

  .stat-label {
    font-size: 0.9rem;
    font-weight: 600;
    color: #64748b;
    margin-bottom: 0.5rem;
  }

  .stat-value {
    font-size: 1.8rem;
    font-weight: 900;
    direction: ltr;
  }

  .stat-card.total .stat-value { color: #1e40af; }
  .stat-card.receivable .stat-value { color: #d97706; }
  .stat-card.received .stat-value { color: #059669; }
  .stat-card.remaining .stat-value { color: #dc2626; }

  /* فیلترها */
  .filters-section {
    background: white;
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
  }

  .filters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1rem;
    margin-bottom: 1rem;
  }

  .filter-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .filter-group label {
    font-weight: 700;
    color: #334155;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .filter-group select,
  .filter-group input {
    padding: 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-weight: 600;
    transition: all 0.3s ease;
  }

  .filter-group select:focus,
  .filter-group input:focus {
    border-color: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
    outline: none;
  }

  .filter-actions {
    display: flex;
    gap: 0.75rem;
    justify-content: center;
    margin-top: 1rem;
  }

  .btn-filter {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-filter:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .btn-reset {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .btn-reset:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  /* هشدارهای سررسید */
  .overdue-alerts {
    background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
    border: 2px solid #ef4444;
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
  }

  .overdue-alerts h3 {
    font-weight: 900;
    color: #991b1b;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .overdue-item {
    background: white;
    border: 1px solid #fca5a5;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-bottom: 0.75rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1rem;
  }

  .overdue-info {
    flex: 1;
  }

  .overdue-customer {
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 0.25rem;
  }

  .overdue-details {
    font-size: 0.85rem;
    color: #64748b;
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
  }

  .overdue-badge {
    background: linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%);
    color: #991b1b;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-weight: 700;
    font-size: 0.9rem;
  }

  /* جدول فاکتورها */
  .invoices-table-wrapper {
    background: white;
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
    overflow-x: auto;
  }

  .invoices-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1000px;
  }

  .invoices-table thead {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .invoices-table th {
    padding: 1rem;
    text-align: center;
    font-weight: 900;
    font-size: 0.9rem;
    white-space: nowrap;
  }

  .invoices-table td {
    padding: 1rem;
    border-bottom: 1px solid #e5e7eb;
    text-align: center;
    font-weight: 600;
    font-size: 0.85rem;
  }

  .invoices-table tbody tr {
    transition: all 0.3s ease;
  }

  .invoices-table tbody tr:hover {
    background: #f8fafc;
    transform: scale(1.01);
  }

  /* رنگ‌بندی ردیف‌ها بر اساس وضعیت */
  .invoices-table tbody tr.status-settled {
    background: linear-gradient(135deg, rgba(209, 250, 229, 0.3) 0%, rgba(167, 243, 208, 0.3) 100%);
  }

  .invoices-table tbody tr.status-partial {
    background: linear-gradient(135deg, rgba(254, 243, 199, 0.3) 0%, rgba(253, 230, 138, 0.3) 100%);
  }

  .invoices-table tbody tr.status-overdue-warning {
    background: linear-gradient(135deg, rgba(254, 243, 199, 0.5) 0%, rgba(252, 211, 77, 0.5) 100%);
  }

  .invoices-table tbody tr.status-overdue-critical {
    background: linear-gradient(135deg, rgba(254, 226, 226, 0.5) 0%, rgba(252, 165, 165, 0.5) 100%);
  }

  .status-badge {
    display: inline-block;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-weight: 700;
    font-size: 0.85rem;
    white-space: nowrap;
  }

  .status-settled {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
  }

  .status-partial {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    color: #92400e;
  }

  .status-unsettled {
    background: linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%);
    color: #991b1b;
  }

  .status-overdue-warning {
    background: linear-gradient(135deg, #fed7aa 0%, #fdba74 100%);
    color: #9a3412;
  }

  .status-overdue-critical {
    background: linear-gradient(135deg, #fca5a5 0%, #f87171 100%);
    color: #7f1d1d;
    animation: pulse-warning 2s ease-in-out infinite;
  }

  @keyframes pulse-warning {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.8; }
  }

  .btn-view {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    text-decoration: none;
    font-weight: 700;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s ease;
  }

  .btn-view:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
  }

  .amount-cell {
    direction: ltr;
    font-weight: 900;
  }

  .amount-positive {
    color: #059669;
  }

  .amount-negative {
    color: #dc2626;
  }

  .empty-state {
    text-align: center;
    padding: 4rem 2rem;
    color: #64748b;
  }

  .empty-state i {
    font-size: 4rem;
    margin-bottom: 1rem;
    color: #cbd5e1;
  }

  /* Modal جزئیات فاکتور */
  .modal {
    display: none;
    position: fixed;
    z-index: 2000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.7);
    overflow-y: auto;
  }

  .modal.active {
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .modal-content {
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    max-width: 900px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    position: relative;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
  }

  .modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid #e5e7eb;
  }

  .modal-title {
    font-weight: 900;
    font-size: 1.5rem;
    color: #1f2937;
  }

  .modal-close {
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 1rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .modal-close:hover {
    background: #dc2626;
    transform: scale(1.05);
  }

  .modal-body {
    padding: 1rem 0;
  }

  .payments-list {
    display: flex;
    flex-direction: column;
    gap: 1rem;
  }

  .payment-card {
    background: #f8fafc;
    border: 2px solid #e2e8f0;
    border-radius: 1rem;
    padding: 1.5rem;
    transition: all 0.3s ease;
  }

  .payment-card:hover {
    border-color: #10b981;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.1);
  }

  .payment-card.received {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border-color: #10b981;
  }

  .payment-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
  }

  .payment-type-label {
    font-weight: 900;
    font-size: 1.1rem;
    color: #1f2937;
  }

  .payment-amount-large {
    font-weight: 900;
    font-size: 1.3rem;
    color: #10b981;
    direction: ltr;
  }

  .payment-details-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .detail-item {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
  }

  .detail-label {
    font-size: 0.8rem;
    color: #64748b;
    font-weight: 600;
  }

  .detail-value {
    font-size: 0.9rem;
    color: #1f2937;
    font-weight: 700;
  }

  .receive-payment-btn {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    border: none;
    border-radius: 0.75rem;
    padding: 0.75rem 1.5rem;
    font-weight: 900;
    cursor: pointer;
    width: 100%;
    transition: all 0.3s ease;
    font-size: 1rem;
  }

  .receive-payment-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .receive-payment-btn.received {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    cursor: default;
  }

  /* ریسپانسیو */
  @media (max-width: 768px) {
    h1 {
      font-size: 1.75rem;
      flex-direction: column;
    }

    .stats-grid {
      grid-template-columns: 1fr;
    }

    .filters-grid {
      grid-template-columns: 1fr;
    }

    .filter-actions {
      flex-direction: column;
    }

    .invoices-table-wrapper {
      padding: 1rem;
    }

    .modal-content {
      width: 95%;
      padding: 1.5rem;
    }

    .payment-details-grid {
      grid-template-columns: 1fr;
    }
  }

  /* انیمیشن‌ها */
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
</style>
</head>
<body>

<a href="admin_dashboard.php" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت به داشبورد
</a>

<div class="container">
  <h1>
    <i class="fas fa-chart-line"></i>
    مدیریت مالی و پرداخت
  </h1>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success">
      <i class="fas fa-check-circle" style="margin-left: 0.5rem;"></i>
      <?= htmlspecialchars($_SESSION["message"]) ?>
    </div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>

  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error">
      <i class="fas fa-exclamation-triangle" style="margin-left: 0.5rem;"></i>
      <?= htmlspecialchars($_SESSION["error"]) ?>
    </div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <!-- کارت‌های آمار -->
  <div class="stats-grid">
    <div class="stat-card total">
      <div class="stat-icon">📊</div>
      <div class="stat-label">کل فاکتورها</div>
      <div class="stat-value"><?= number_format($stats['total_invoices']) ?></div>
    </div>

    <div class="stat-card receivable">
      <div class="stat-icon">💰</div>
      <div class="stat-label">مبلغ قابل دریافت</div>
      <div class="stat-value"><?= number_format($stats['total_remaining']) ?></div>
      <div style="font-size: 0.8rem; color: #92400e; margin-top: 0.5rem;">تومان</div>
    </div>

    <div class="stat-card received">
      <div class="stat-icon">✅</div>
      <div class="stat-label">مبلغ دریافتی</div>
      <div class="stat-value"><?= number_format($stats['total_received']) ?></div>
      <div style="font-size: 0.8rem; color: #065f46; margin-top: 0.5rem;">تومان</div>
    </div>

    <div class="stat-card remaining">
      <div class="stat-icon">⏳</div>
      <div class="stat-label">باقیمانده</div>
      <div class="stat-value"><?= number_format($stats['total_remaining']) ?></div>
      <div style="font-size: 0.8rem; color: #991b1b; margin-top: 0.5rem;">تومان</div>
    </div>
  </div>

  <!-- هشدارهای سررسید گذشته -->
  <?php if (count($overduePayments) > 0): ?>
  <div class="overdue-alerts">
    <h3>
      <i class="fas fa-exclamation-triangle"></i>
      پرداخت‌های سررسید گذشته (<?= count($overduePayments) ?>)
    </h3>
    
    <?php foreach ($overduePayments as $overdue): ?>
      <div class="overdue-item">
        <div class="overdue-info">
          <div class="overdue-customer">
            <?= htmlspecialchars($overdue['customer_name']) ?>
            <span style="font-size: 0.85rem; color: #64748b;"> - سند: <?= htmlspecialchars($overdue['document_number']) ?></span>
          </div>
          <div class="overdue-details">
            <span>
              <i class="fas fa-money-bill"></i>
              مبلغ: <?= number_format($overdue['amount']) ?> تومان
            </span>
            <span>
              <i class="fas fa-calendar"></i>
              سررسید: <?= htmlspecialchars($overdue['payment_date_jalali']) ?>
            </span>
            <?php if ($overdue['payment_type'] === 'check' && !empty($overdue['check_number'])): ?>
            <span>
              <i class="fas fa-file-invoice"></i>
              چک: <?= htmlspecialchars($overdue['check_number']) ?>
            </span>
            <?php endif; ?>
            <span>
              <i class="fas fa-phone"></i>
              <?= htmlspecialchars($overdue['mobile']) ?>
            </span>
          </div>
        </div>
        <div class="overdue-badge">
          ⚠️ <?= $overdue['days_overdue'] ?> روز تاخیر
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- فیلترها -->
  <div class="filters-section">
    <form method="GET" action="financial_management.php">
      <div class="filters-grid">
        <div class="filter-group">
          <label>
            <i class="fas fa-filter"></i>
            وضعیت تسویه
          </label>
          <select name="status">
            <option value="">همه</option>
            <option value="settled" <?= $filter_status === 'settled' ? 'selected' : '' ?>>✅ تسویه شده</option>
            <option value="partial" <?= $filter_status === 'partial' ? 'selected' : '' ?>>🔸 پرداخت جزئی</option>
            <option value="unsettled" <?= $filter_status === 'unsettled' ? 'selected' : '' ?>>❌ تسویه نشده</option>
            <option value="overdue_warning" <?= $filter_status === 'overdue_warning' ? 'selected' : '' ?>>🟠 1 ماه تاخیر</option>
            <option value="overdue_critical" <?= $filter_status === 'overdue_critical' ? 'selected' : '' ?>>🔴 3 ماه تاخیر</option>
          </select>
        </div>

        <div class="filter-group">
          <label>
            <i class="fas fa-search"></i>
            جستجو
          </label>
          <input type="text" name="search" value="<?= htmlspecialchars($filter_search) ?>" placeholder="نام، شماره سند، موبایل..." />
        </div>

        <div class="filter-group">
          <label>
            <i class="fas fa-calendar"></i>
            از تاریخ
          </label>
          <input type="date" name="date_from" value="<?= htmlspecialchars($filter_date_from) ?>" />
        </div>

        <div class="filter-group">
          <label>
            <i class="fas fa-calendar"></i>
            تا تاریخ
          </label>
          <input type="date" name="date_to" value="<?= htmlspecialchars($filter_date_to) ?>" />
        </div>
      </div>

      <div class="filter-actions">
        <button type="submit" class="btn-filter">
          <i class="fas fa-search"></i>
          اعمال فیلتر
        </button>
        <a href="financial_management.php" class="btn-reset">
          <i class="fas fa-redo"></i>
          پاک کردن فیلتر
        </a>
      </div>
    </form>
  </div>

  <!-- جدول فاکتورها -->
  <div class="invoices-table-wrapper">
    <?php if (count($invoices) === 0): ?>
      <div class="empty-state">
        <i class="fas fa-inbox"></i>
        <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
          فاکتوری یافت نشد
        </h3>
        <p>با فیلتر انتخابی، هیچ فاکتوری وجود ندارد.</p>
      </div>
    <?php else: ?>
      <table class="invoices-table">
        <thead>
          <tr>
            <th>شماره سند</th>
            <th>مشتری</th>
            <th>تاریخ</th>
            <th>جمع کل</th>
            <th>تخفیف</th>
            <th>قابل پرداخت</th>
            <th>دریافتی</th>
            <th>باقیمانده</th>
            <th>وضعیت</th>
            <th>عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($invoices as $inv): ?>
            <?php
              // تعیین کلاس رنگ‌بندی
              $rowClass = '';
              if ($inv['is_fully_paid']) {
                $rowClass = 'status-settled';
              } elseif ($inv['remaining_amount'] > 0 && $inv['days_since_creation'] > 90) {
                $rowClass = 'status-overdue-critical';
              } elseif ($inv['remaining_amount'] > 0 && $inv['days_since_creation'] > 30) {
                $rowClass = 'status-overdue-warning';
              } elseif ($inv['settlement_status'] === 'partial') {
                $rowClass = 'status-partial';
              }
              
              $invoice_date_jalali = get_jalali_date_formatted(date('Y-m-d', strtotime($inv['created_at'])));
            ?>
            <tr class="<?= $rowClass ?>">
              <td style="font-weight: 900; color: #1f2937;">
                <?= htmlspecialchars($inv['document_number']) ?>
              </td>
              <td style="text-align: right;">
                <div style="font-weight: 700;"><?= htmlspecialchars($inv['customer_name']) ?></div>
                <?php if (!empty($inv['mobile'])): ?>
                  <div style="font-size: 0.8rem; color: #64748b;">📱 <?= htmlspecialchars($inv['mobile']) ?></div>
                <?php endif; ?>
              </td>
              <td style="direction: ltr;">
                <?= $invoice_date_jalali ?>
                <div style="font-size: 0.75rem; color: #64748b;"><?= $inv['days_since_creation'] ?> روز</div>
              </td>
              <td class="amount-cell">
                <?= number_format($inv['total_amount']) ?>
              </td>
              <td class="amount-cell" style="color: #059669;">
                <?= number_format($inv['discount_amount']) ?>
              </td>
              <td class="amount-cell" style="font-weight: 900; color: #1f2937;">
                <?= number_format($inv['total_amount'] - $inv['discount_amount']) ?>
              </td>
              <td class="amount-cell amount-positive">
                <?= number_format($inv['paid_amount']) ?>
              </td>
              <td class="amount-cell amount-negative">
                <?= number_format($inv['remaining_amount']) ?>
              </td>
              <td>
                <?php
                  if ($inv['is_fully_paid']) {
                    echo '<span class="status-badge status-settled">✅ تسویه شده</span>';
                  } elseif ($inv['days_since_creation'] > 90 && $inv['remaining_amount'] > 0) {
                    echo '<span class="status-badge status-overdue-critical">🔴 3 ماه تاخیر</span>';
                  } elseif ($inv['days_since_creation'] > 30 && $inv['remaining_amount'] > 0) {
                    echo '<span class="status-badge status-overdue-warning">🟠 1 ماه تاخیر</span>';
                  } elseif ($inv['settlement_status'] === 'partial') {
                    echo '<span class="status-badge status-partial">🔸 پرداخت جزئی</span>';
                  } else {
                    echo '<span class="status-badge status-unsettled">❌ تسویه نشده</span>';
                  }
                ?>
              </td>
              <td>
                <button type="button" class="btn-view" onclick="viewInvoiceDetails(<?= $inv['id'] ?>)">
                  <i class="fas fa-eye"></i>
                  جزئیات
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<!-- Modal جزئیات فاکتور -->
<div id="invoiceModal" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title">
        <i class="fas fa-file-invoice"></i>
        جزئیات فاکتور
      </h2>
      <button class="modal-close" onclick="closeModal()">
        <i class="fas fa-times"></i>
        بستن
      </button>
    </div>
    <div class="modal-body" id="modalBody">
      <div style="text-align: center; padding: 2rem;">
        <i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: #10b981;"></i>
        <p style="margin-top: 1rem; color: #64748b;">در حال بارگذاری...</p>
      </div>
    </div>
  </div>
</div>

<script>
// بستن modal با کلیک خارج از آن
window.onclick = function(event) {
  const modal = document.getElementById('invoiceModal');
  if (event.target === modal) {
    closeModal();
  }
};

// بستن با ESC
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    closeModal();
  }
});

function closeModal() {
  document.getElementById('invoiceModal').classList.remove('active');
}

function viewInvoiceDetails(invoiceId) {
  const modal = document.getElementById('invoiceModal');
  const modalBody = document.getElementById('modalBody');
  
  modal.classList.add('active');
  modalBody.innerHTML = '<div style="text-align: center; padding: 2rem;"><i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: #10b981;"></i><p style="margin-top: 1rem; color: #64748b;">در حال بارگذاری...</p></div>';
  
  fetch(`get_invoice_details.php?id=${invoiceId}`)
    .then(response => response.json())
    .then(data => {
      if (data.error) {
        modalBody.innerHTML = `<div style="text-align: center; padding: 2rem; color: #ef4444;"><i class="fas fa-exclamation-triangle" style="font-size: 3rem;"></i><p style="margin-top: 1rem;">${data.error}</p></div>`;
        return;
      }
      
      let paymentsHTML = '';
      if (data.payments && data.payments.length > 0) {
        data.payments.forEach(payment => {
          const typeLabels = {
            'cash': '💵 وجه نقد',
            'card': '💳 کارت بانکی',
            'check': '🧾 چک',
            'installment': '📅 اقساط'
          };
          
          paymentsHTML += `
            <div class="payment-card ${payment.is_received ? 'received' : ''}">
              <div class="payment-card-header">
                <span class="payment-type-label">${typeLabels[payment.payment_type]}</span>
                <span class="payment-amount-large">${parseInt(payment.amount).toLocaleString()} تومان</span>
              </div>
              
              <div class="payment-details-grid">
                <div class="detail-item">
                  <span class="detail-label">تاریخ</span>
                  <span class="detail-value">${payment.payment_date_jalali}</span>
                </div>
                
                <div class="detail-item">
                  <span class="detail-label">وضعیت</span>
                  <span class="detail-value" style="color: ${payment.is_received ? '#059669' : '#d97706'};">
                    ${payment.is_received ? '✓ دریافت شده' : '⏳ در انتظار'}
                  </span>
                </div>
          `;
          
          if (payment.payment_type === 'check') {
            if (payment.check_number) {
              paymentsHTML += `
                <div class="detail-item">
                  <span class="detail-label">شماره چک</span>
                  <span class="detail-value">${payment.check_number}</span>
                </div>
              `;
            }
            if (payment.check_bank_name) {
              paymentsHTML += `
                <div class="detail-item">
                  <span class="detail-label">بانک</span>
                  <span class="detail-value">${payment.check_bank_name}</span>
                </div>
              `;
            }
            if (payment.check_branch) {
              paymentsHTML += `
                <div class="detail-item">
                  <span class="detail-label">شعبه</span>
                  <span class="detail-value">${payment.check_branch}</span>
                </div>
              `;
            }
            if (payment.check_account_number) {
              paymentsHTML += `
                <div class="detail-item">
                  <span class="detail-label">شماره حساب</span>
                  <span class="detail-value">${payment.check_account_number}</span>
                </div>
              `;
            }
            if (payment.check_amount_rial) {
              paymentsHTML += `
                <div class="detail-item">
                  <span class="detail-label">مبلغ (ریال)</span>
                  <span class="detail-value">${parseInt(payment.check_amount_rial).toLocaleString()}</span>
                </div>
              `;
            }
          }
          
          if (payment.notes) {
            paymentsHTML += `
              <div class="detail-item" style="grid-column: 1 / -1;">
                <span class="detail-label">یادداشت</span>
                <span class="detail-value">${payment.notes}</span>
              </div>
            `;
          }
          
          paymentsHTML += `</div>`;
          
          if (!payment.is_received) {
            paymentsHTML += `
              <form method="POST" action="financial_management.php" style="margin-top: 1rem;">
                <input type="hidden" name="payment_id" value="${payment.id}" />
                <button type="submit" name="receive_payment" class="receive-payment-btn" onclick="return confirm('آیا این پرداخت دریافت شده است؟')">
                  <i class="fas fa-check-circle"></i>
                  تایید دریافت
                </button>
              </form>
            `;
          } else {
            paymentsHTML += `
              <div style="text-align: center; margin-top: 1rem;">
                <span class="receive-payment-btn received">
                  <i class="fas fa-check-circle"></i>
                  دریافت شده در ${payment.received_at}
                </span>
              </div>
            `;
          }
          
          paymentsHTML += `</div>`;
        });
      } else {
        paymentsHTML = '<div style="text-align: center; padding: 2rem; color: #64748b;"><i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 0.5rem;"></i><p>هیچ پرداختی ثبت نشده است</p></div>';
      }
      
      modalBody.innerHTML = `
        <div style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border: 2px solid #10b981; border-radius: 1rem; padding: 1.5rem; margin-bottom: 1.5rem;">
          <h3 style="font-weight: 900; color: #065f46; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem;">
            <i class="fas fa-file-invoice-dollar"></i>
            اطلاعات فاکتور
          </h3>
          <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">شماره سند</div>
              <div style="font-size: 1.1rem; font-weight: 900; color: #065f46;">${data.invoice.document_number}</div>
            </div>
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">مشتری</div>
              <div style="font-size: 1.1rem; font-weight: 900; color: #065f46;">${data.invoice.customer_name}</div>
            </div>
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">جمع کل</div>
              <div style="font-size: 1.1rem; font-weight: 900; color: #065f46; direction: ltr;">${parseInt(data.invoice.total_amount).toLocaleString()} تومان</div>
            </div>
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">تخفیف</div>
              <div style="font-size: 1.1rem; font-weight: 900; color: #059669; direction: ltr;">${parseInt(data.invoice.discount_amount).toLocaleString()} تومان</div>
            </div>
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">قابل پرداخت</div>
              <div style="font-size: 1.1rem; font-weight: 900; color: #065f46; direction: ltr;">${parseInt(data.invoice.total_amount - data.invoice.discount_amount).toLocaleString()} تومان</div>
            </div>
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">دریافتی</div>
              <div style="font-size: 1.1rem; font-weight: 900; color: #059669; direction: ltr;">${parseInt(data.invoice.paid_amount).toLocaleString()} تومان</div>
            </div>
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">باقیمانده</div>
              <div style="font-size: 1.1rem; font-weight: 900; color: ${data.invoice.remaining_amount > 0 ? '#dc2626' : '#059669'}; direction: ltr;">
                ${parseInt(data.invoice.remaining_amount).toLocaleString()} تومان
              </div>
            </div>
            <div>
              <div style="font-size: 0.8rem; color: #064e3b; font-weight: 600;">وضعیت</div>
              <div style="font-size: 1rem; font-weight: 900;">
                ${data.invoice.is_fully_paid ? '✅ تسویه شده' : (data.invoice.settlement_status === 'partial' ? '🔸 پرداخت جزئی' : '❌ تسویه نشده')}
              </div>
            </div>
          </div>
        </div>
        
        <h3 style="font-weight: 900; color: #0c4a6e; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem;">
          <i class="fas fa-money-bill-wave"></i>
          پرداخت‌ها (${data.payments.length})
        </h3>
        <div class="payments-list">
          ${paymentsHTML}
        </div>
      `;
    })
    .catch(error => {
      console.error('خطا در بارگذاری جزئیات:', error);
      modalBody.innerHTML = '<div style="text-align: center; padding: 2rem; color: #ef4444;"><i class="fas fa-exclamation-triangle" style="font-size: 3rem;"></i><p style="margin-top: 1rem;">خطا در بارگذاری اطلاعات</p></div>';
    });
}

// حذف پیام‌ها بعد از 7 ثانیه
setTimeout(() => {
  const messages = document.querySelectorAll('.message');
  messages.forEach(msg => {
    msg.style.transition = 'all 0.5s ease';
    msg.style.opacity = '0';
    msg.style.transform = 'translateY(-20px)';
    setTimeout(() => msg.remove(), 500);
  });
}, 7000);

// انیمیشن بارگذاری
window.addEventListener('load', function() {
  document.body.style.opacity = '0';
  document.body.style.transition = 'opacity 0.5s ease';
  setTimeout(() => {
    document.body.style.opacity = '1';
  }, 100);
});
</script>

</body>
</html>