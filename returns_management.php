<?php
// returns_management.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// پردازش عملیات
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    
    if ($action === "settle_items") {
        $item_ids = $_POST["item_ids"] ?? [];
        
        if (!empty($item_ids)) {
            try {
                $pdo->beginTransaction();
                
                // تسویه آیتم‌های انتخاب شده - فقط آیتم‌های تسویه‌نشده
                $placeholders = str_repeat('?,', count($item_ids) - 1) . '?';
                $stmt = $pdo->prepare("UPDATE returns_warranties SET status = 'settled', settled_at = NOW(), settled_by = ? WHERE id IN ($placeholders) AND status != 'settled'");
                $params = array_merge([$_SESSION["user_id"]], $item_ids);
                $stmt->execute($params);
                
                $affected = $stmt->rowCount();
                $pdo->commit();
                
                $_SESSION["message"] = "تعداد {$affected} آیتم برگشتی تسویه شد.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $_SESSION["error"] = "خطا در تسویه: " . $e->getMessage();
            }
        }
    }
    
    header("Location: returns_management.php");
    exit;
}

// AJAX جستجو
if (isset($_GET['ajax_search'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    $search_term = $_GET['search'] ?? '';
    $selected_technician = $_GET["technician"] ?? "";
    $status_filter = $_GET["status"] ?? "";
    
    $whereClause = "WHERE rw.type = 'returned'";
    $params = [];
    
    if (!empty($search_term)) {
        $whereClause .= " AND rw.item_name LIKE ?";
        $params[] = "%{$search_term}%";
    }
    
    if ($selected_technician !== "") {
        $whereClause .= " AND rw.technician_id = ?";
        $params[] = $selected_technician;
    }
    
    if ($status_filter !== "") {
        $whereClause .= " AND rw.status = ?";
        $params[] = $status_filter;
    }
    
    $stmt = $pdo->prepare("
        SELECT rw.*, u.first_name as technician_name,
               COALESCE(m.document_number, CONCAT('R-', LPAD(rw.id, 6, '0'))) as document_number,
               CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
        FROM returns_warranties rw
        JOIN users u ON rw.technician_id = u.id
        LEFT JOIN missions m ON rw.mission_id = m.id
        {$whereClause}
        ORDER BY rw.created_at DESC
    ");
    $stmt->execute($params);
    $returns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true, 
        'data' => $returns, 
        'count' => count($returns)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// تولید PDF
if (isset($_GET['export_pdf'])) {
    $selected_technician = $_GET["technician"] ?? "";
    $status_filter = $_GET["status"] ?? "";
    $search_term = $_GET["search"] ?? "";
    
    $whereClause = "WHERE rw.type = 'returned'";
    $params = [];
    
    if (!empty($search_term)) {
        $whereClause .= " AND rw.item_name LIKE ?";
        $params[] = "%{$search_term}%";
    }
    
    if ($selected_technician !== "") {
        $whereClause .= " AND rw.technician_id = ?";
        $params[] = $selected_technician;
    }
    
    if ($status_filter !== "") {
        $whereClause .= " AND rw.status = ?";
        $params[] = $status_filter;
    }
    
    $stmt = $pdo->prepare("
        SELECT rw.*, u.first_name as technician_name,
               COALESCE(m.document_number, CONCAT('R-', LPAD(rw.id, 6, '0'))) as document_number,
               CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
        FROM returns_warranties rw
        JOIN users u ON rw.technician_id = u.id
        LEFT JOIN missions m ON rw.mission_id = m.id
        {$whereClause}
        ORDER BY rw.created_at DESC
    ");
    $stmt->execute($params);
    $pdf_returns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // محاسبه مجموع
    $total_amount = array_sum(array_column($pdf_returns, 'item_price'));
    
    // تنظیمات PDF
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html dir="rtl" lang="fa">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>گزارش برگشتی‌ها</title>
<style>
@page {
    size: A4;
    margin: 15mm;
}

@media print {
    body { margin: 0; }
    .page-break { page-break-after: always; }
    .no-print { display: none; }
}

body {
    font-family: Tahoma, Arial, sans-serif;
    font-size: 9pt;
    line-height: 1.3;
    color: #000;
    direction: rtl;
}

.pdf-container {
    width: 100%;
    max-width: 210mm;
    margin: 0 auto;
    background: white;
}

.pdf-header {
    text-align: center;
    border-bottom: 3px solid #333;
    padding-bottom: 10px;
    margin-bottom: 15px;
}

.pdf-header h1 {
    font-size: 18pt;
    font-weight: bold;
    margin: 0 0 5px 0;
    color: #1a1a1a;
}

.pdf-header .date {
    font-size: 10pt;
    color: #555;
}

.pdf-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 10px;
}

.pdf-table thead th {
    background: #f0f0f0;
    border: 1px solid #999;
    padding: 6px 4px;
    font-size: 9pt;
    font-weight: bold;
    text-align: center;
}

.pdf-table tbody td {
    border: 1px solid #ccc;
    padding: 5px 4px;
    font-size: 8.5pt;
    text-align: center;
}

.pdf-table tbody tr:nth-child(even) {
    background: #fafafa;
}

.pdf-footer {
    margin-top: 10px;
    padding-top: 8px;
    border-top: 2px solid #333;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 10pt;
}

.total-box {
    background: #f8f8f8;
    border: 1px solid #999;
    padding: 8px 12px;
    border-radius: 4px;
    font-weight: bold;
}

.page-number {
    color: #666;
    font-size: 9pt;
}

.status-active {
    color: #d32f2f;
    font-weight: bold;
}

.status-settled {
    color: #1976d2;
    text-decoration: line-through;
    opacity: 0.7;
}

.btn-print {
    position: fixed;
    top: 20px;
    left: 20px;
    background: #2196F3;
    color: white;
    border: none;
    padding: 12px 24px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
    z-index: 1000;
}

.btn-print:hover {
    background: #1976D2;
}
</style>
</head>
<body>
<button onclick="window.print()" class="btn-print no-print">🖨️ چاپ / ذخیره PDF</button>

<div class="pdf-container">
<?php
$items_per_page = 25;
$total_items = count($pdf_returns);
$total_pages = ceil($total_items / $items_per_page);

for ($page = 0; $page < $total_pages; $page++) {
    $start_index = $page * $items_per_page;
    $page_items = array_slice($pdf_returns, $start_index, $items_per_page);
    
    if ($page > 0) echo '<div class="page-break"></div>';
?>

<div class="pdf-header">
    <h1>📋 گزارش برگشتی‌ها</h1>
    <div class="date">تاریخ: <?php echo date('Y/m/d H:i'); ?></div>
</div>

<table class="pdf-table">
<thead>
<tr>
    <th style="width: 6%;">ردیف</th>
    <th style="width: 12%;">شماره سند</th>
    <th style="width: 10%;">کد ماموریت</th>
    <th style="width: 12%;">تکنسین</th>
    <th style="width: 14%;">مشتری</th>
    <th style="width: 18%;">کالا</th>
    <th style="width: 12%;">مبلغ</th>
    <th style="width: 8%;">وضعیت</th>
    <th style="width: 8%;">تاریخ</th>
</tr>
</thead>
<tbody>
<?php 
$row_num = $start_index + 1;
foreach ($page_items as $item): 
?>
<tr>
    <td><?php echo $row_num++; ?></td>
    <td><?php echo htmlspecialchars($item['document_number']); ?></td>
    <td><?php echo htmlspecialchars($item['mission_code']); ?></td>
    <td><?php echo htmlspecialchars($item['technician_name']); ?></td>
    <td><?php echo htmlspecialchars($item['customer_name']); ?></td>
    <td><?php echo htmlspecialchars($item['item_name']); ?></td>
    <td><?php echo number_format($item['item_price']); ?></td>
    <td class="status-<?php echo $item['status'] === 'settled' ? 'settled' : 'active'; ?>">
        <?php echo $item['status'] === 'settled' ? 'تسویه' : 'فعال'; ?>
    </td>
    <td><?php echo date('Y/m/d', strtotime($item['created_at'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<div class="pdf-footer">
    <div class="total-box">
        💰 مجموع: <?php echo number_format($total_amount); ?> تومان
    </div>
    <div class="page-number">
        صفحه <?php echo $page + 1; ?> از <?php echo $total_pages; ?>
    </div>
</div>

<?php } ?>
</div>

<script>
// چاپ خودکار هنگام باز شدن (اختیاری)
// window.onload = function() { window.print(); }
</script>
</body>
</html>
    <?php
    exit;
}

// دریافت فیلترها
$selected_technician = $_GET["technician"] ?? "";
$status_filter = $_GET["status"] ?? "";

// دریافت لیست تکنسین‌ها
$stmtTechnicians = $pdo->query("
    SELECT DISTINCT u.id, u.first_name
    FROM users u
    JOIN returns_warranties rw ON u.id = rw.technician_id
    WHERE rw.type = 'returned'
    ORDER BY u.first_name
");
$technicians = $stmtTechnicians->fetchAll(PDO::FETCH_ASSOC);

// دریافت برگشتی‌ها با فیلتر
$whereClause = "WHERE rw.type = 'returned'";
$params = [];

if ($selected_technician !== "") {
    $whereClause .= " AND rw.technician_id = ?";
    $params[] = $selected_technician;
}

if ($status_filter !== "") {
    $whereClause .= " AND rw.status = ?";
    $params[] = $status_filter;
}

$stmt = $pdo->prepare("
    SELECT rw.*, u.first_name as technician_name,
           COALESCE(m.document_number, CONCAT('R-', LPAD(rw.id, 6, '0'))) as document_number,
           CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
    FROM returns_warranties rw
    JOIN users u ON rw.technician_id = u.id
    LEFT JOIN missions m ON rw.mission_id = m.id
    {$whereClause}
    ORDER BY rw.created_at DESC
");
$stmt->execute($params);
$returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

// محاسبه آمار
$stmt = $pdo->query("
    SELECT 
        COUNT(*) as total_returns,
        COUNT(CASE WHEN status != 'settled' THEN 1 END) as active_returns,
        COUNT(CASE WHEN status = 'settled' THEN 1 END) as settled_returns,
        SUM(CASE WHEN status != 'settled' THEN item_price ELSE 0 END) as total_active_amount
    FROM returns_warranties 
    WHERE type = 'returned'
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت برگشتی‌ها</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(245, 158, 11, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(239, 68, 68, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(59, 130, 246, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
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
    animation: float 28s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 140px;
    height: 140px;
    background: linear-gradient(45deg, rgba(245, 158, 11, 0.15), rgba(239, 68, 68, 0.1));
    top: 15%;
    left: 10%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 110px;
    height: 110px;
    background: linear-gradient(45deg, rgba(239, 68, 68, 0.1), rgba(59, 130, 246, 0.1));
    top: 65%;
    right: 20%;
    animation-delay: 9s;
  }

  .shape:nth-child(3) {
    width: 130px;
    height: 130px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.1), rgba(245, 158, 11, 0.15));
    bottom: 25%;
    left: 55%;
    animation-delay: 18s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-45px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(35px) rotate(240deg) scale(0.9); }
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
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
  }

  .back-dashboard:hover {
    transform: translateY(-3px) scale(1.05);
    box-shadow: 0 8px 30px rgba(107, 114, 128, 0.5);
  }

  .container {
    max-width: 1400px;
    margin: 0 auto;
    padding-top: 1rem;
  }

  .header {
    text-align: center;
    margin-bottom: 3rem;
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
    background: linear-gradient(135deg, #f59e0b 0%, #dc2626 50%, #3b82f6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
  }

  h1::before {
    content: "🔄";
    font-size: 3rem;
    animation: spin 4s linear infinite;
  }

  @keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
  }

  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.5rem;
    margin-bottom: 3rem;
  }

  .stat-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    text-align: center;
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
  }

  .stat-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 
      0 20px 40px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
  }

  .stat-card.total {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
  }

  .stat-card.active {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    color: white;
  }

  .stat-card.settled {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    color: white;
  }

  .stat-number {
    font-size: 2rem;
    font-weight: 900;
    margin-bottom: 0.5rem;
    position: relative;
    z-index: 1;
  }

  .stat-label {
    font-size: 1rem;
    opacity: 0.9;
    font-weight: 600;
    position: relative;
    z-index: 1;
  }

  .filter-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .filter-section h3 {
    margin-bottom: 1.5rem;
    font-weight: 900;
    color: #1f2937;
    font-size: 1.25rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .filter-section h3::before {
    content: "\f0b0";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #f59e0b;
  }

  .filter-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    align-items: end;
  }

  .form-group {
    display: flex;
    flex-direction: column;
  }

  .form-group label {
    font-weight: 700;
    margin-bottom: 0.75rem;
    color: #374151;
    font-size: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .form-group select, .form-group input {
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: white;
    font-weight: 600;
  }

  .form-group input[type="text"] {
    font-family: 'Vazirmatn', sans-serif;
  }

  .form-group select:focus, .form-group input:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .btn-reset, .btn-pdf {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    text-decoration: none;
    font-weight: 700;
    text-align: center;
    height: fit-content;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    display: flex;
    align-items: center;
    gap: 0.5rem;
    border: none;
    cursor: pointer;
  }

  .btn-pdf {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
  }

  .btn-reset:hover, .btn-pdf:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .btn-pdf:hover {
    box-shadow: 0 6px 20px rgba(220, 38, 38, 0.4);
  }

  .returns-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
    position: relative;
    overflow: hidden;
  }

  .returns-section h3 {
    font-weight: 900;
    color: #1f2937;
    font-size: 1.25rem;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    position: relative;
    z-index: 1;
  }

  .returns-section h3::before {
    content: "\f0cb";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #dc2626;
  }

  .returns-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1rem;
    border-radius: 1rem;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    position: relative;
    z-index: 1;
  }

  .returns-table th,
  .returns-table td {
    padding: 1rem 0.75rem;
    border-bottom: 1px solid #e5e7eb;
    text-align: right;
  }

  .returns-table th {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    font-weight: 900;
    color: #374151;
    font-size: 0.9rem;
    position: relative;
  }

  .returns-table td {
    font-size: 0.9rem;
    background: rgba(255, 255, 255, 0.8);
    transition: all 0.3s ease;
  }

  .returns-table tbody tr:hover td {
    background: rgba(245, 158, 11, 0.05);
    transform: translateX(-3px);
  }

  .status-badge {
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-size: 0.8rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
  }

  .status-active {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c;
    border: 1px solid #fca5a5;
  }

  .status-settled {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
    border: 1px solid #93c5fd;
    text-decoration: line-through;
    opacity: 0.7;
  }

  .btn-settle {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    padding: 1rem 2rem;
    border: none;
    border-radius: 1rem;
    font-weight: 900;
    cursor: pointer;
    margin-top: 2rem;
    font-size: 1.1rem;
    transition: all 0.3s ease;
    box-shadow: 0 6px 20px rgba(245, 158, 11, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    width: 100%;
    max-width: 400px;
    margin-left: auto;
    margin-right: auto;
    position: relative;
    overflow: hidden;
  }

  .btn-settle:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 30px rgba(245, 158, 11, 0.5);
  }

  .message {
    padding: 1.25rem 1.5rem;
    border-radius: 1rem;
    margin-bottom: 1.5rem;
    font-weight: 700;
    text-align: center;
    font-size: 1rem;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    position: relative;
    z-index: 1;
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

  .document-number {
    font-weight: 700;
    color: #374151;
    background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    font-family: 'Courier New', monospace;
    font-size: 0.85rem;
    border: 1px solid #d1d5db;
  }

  .mission-code {
    font-weight: 700;
    color: #1e40af;
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    font-family: 'Courier New', monospace;
    font-size: 0.85rem;
    border: 1px solid #93c5fd;
  }

  .counter-display {
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.1) 0%, rgba(239, 68, 68, 0.1) 100%);
    border: 2px solid #fed7aa;
    border-radius: 1rem;
    padding: 1rem;
    text-align: center;
    font-weight: 700;
    color: #92400e;
    margin-bottom: 1.5rem;
    position: relative;
    z-index: 1;
  }

  .empty-state {
    text-align: center;
    padding: 4rem 2rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1.5rem;
    border: 2px dashed #cbd5e1;
    margin: 2rem 0;
  }

  .empty-state::before {
    content: "\f2ed";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    font-size: 4rem;
    display: block;
    margin-bottom: 1rem;
    color: #cbd5e1;
  }

  input[type="checkbox"] {
    appearance: none;
    width: 1.25rem;
    height: 1.25rem;
    border: 2px solid #d1d5db;
    border-radius: 0.375rem;
    position: relative;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  input[type="checkbox"]:checked {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    border-color: #f59e0b;
  }

  input[type="checkbox"]:checked::after {
    content: "\f00c";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    color: white;
    font-size: 0.7rem;
  }

  input[type="checkbox"]:hover {
    border-color: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.1);
  }

  .search-wrapper {
    position: relative;
  }

  .search-wrapper .search-icon {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
    pointer-events: none;
  }

  .search-wrapper input {
    padding-left: 3rem;
  }

  .loading-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255, 255, 255, 0.7);
    backdrop-filter: blur(2px);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 10;
    border-radius: 1.5rem;
  }

  .loading-spinner {
    width: 40px;
    height: 40px;
    border: 4px solid #f3f4f6;
    border-top-color: #f59e0b;
    border-radius: 50%;
    animation: spin-fast 0.6s linear infinite;
  }

  @keyframes spin-fast {
    to { transform: rotate(360deg); }
  }

  @media (max-width: 768px) {
    .back-dashboard {
      top: 1rem;
      left: 1rem;
      padding: 0.5rem 1rem;
      font-size: 0.85rem;
    }

    .header {
      padding: 1.5rem 1rem;
    }

    h1 {
      font-size: 1.75rem;
      flex-direction: column;
      gap: 0.5rem;
    }

    .stats-grid {
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 1rem;
    }

    .stat-card {
      padding: 1.5rem 1rem;
    }

    .filter-form {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .returns-table {
      font-size: 0.8rem;
    }

    .returns-table th,
    .returns-table td {
      padding: 0.75rem 0.5rem;
    }

    .returns-table thead {
      display: none;
    }

    .returns-table tbody tr {
      display: block;
      margin-bottom: 1rem;
      background: rgba(255, 255, 255, 0.9);
      border-radius: 1rem;
      padding: 1rem;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .returns-table td {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0.5rem 0;
      border-bottom: 1px solid #e5e7eb;
    }

    .returns-table td:last-child {
      border-bottom: none;
    }

    .returns-table td::before {
      content: attr(data-label);
      font-weight: 700;
      color: #374151;
      min-width: 100px;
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

  .filter-section {
    animation: slideUp 0.8s ease-out forwards;
    animation-delay: 0.4s;
  }

  .returns-section {
    animation: slideUp 0.8s ease-out forwards;
    animation-delay: 0.5s;
  }
</style>
</head>
<body>
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<a href="admin_dashboard.php" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت به داشبورد
</a>

<div class="container">
  <div class="header">
    <h1>مدیریت برگشتی‌ها</h1>
    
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
  </div>

  <div class="stats-grid">
    <div class="stat-card total">
      <div class="stat-number"><?= number_format($stats['total_returns']) ?></div>
      <div class="stat-label">🔄 کل برگشتی‌ها</div>
    </div>
    <div class="stat-card active">
      <div class="stat-number"><?= number_format($stats['active_returns']) ?></div>
      <div class="stat-label">🔥 فعال</div>
    </div>
    <div class="stat-card settled">
      <div class="stat-number"><?= number_format($stats['settled_returns']) ?></div>
      <div class="stat-label">💰 تسویه شده</div>
    </div>
  </div>

  <div class="filter-section">
    <h3>فیلتر و جستجو</h3>
    <form method="GET" class="filter-form" id="filterForm">
      <div class="form-group">
        <label>
          <i class="fas fa-search"></i>
          جستجوی نام کالا
        </label>
        <div class="search-wrapper">
          <input 
            type="text" 
            id="searchInput" 
            name="search" 
            placeholder="نام کالا را وارد کنید..."
            autocomplete="off"
          />
          <i class="fas fa-search search-icon"></i>
        </div>
      </div>
      
      <div class="form-group">
        <label>
          <i class="fas fa-user-tie"></i>
          تکنسین
        </label>
        <select name="technician" id="technicianSelect">
          <option value="">همه تکنسین‌ها</option>
          <?php foreach ($technicians as $tech): ?>
            <option value="<?= $tech['id'] ?>" <?= $selected_technician == $tech['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($tech['first_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      
      <div class="form-group">
        <label>
          <i class="fas fa-filter"></i>
          وضعیت
        </label>
        <select name="status" id="statusSelect">
          <option value="">همه وضعیت‌ها</option>
          <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>🔥 فعال</option>
          <option value="settled" <?= $status_filter === 'settled' ? 'selected' : '' ?>>💰 تسویه شده</option>
        </select>
      </div>
      
      <button type="button" onclick="exportPDF()" class="btn-pdf">
        <i class="fas fa-file-pdf"></i>
        دانلود PDF
      </button>
      
      <?php if (!empty($selected_technician) || !empty($status_filter)): ?>
        <a href="returns_management.php" class="btn-reset">
          <i class="fas fa-times"></i>
          حذف فیلتر
        </a>
      <?php endif; ?>
    </form>
    
    <div class="counter-display" id="counterDisplay">
      <i class="fas fa-list-ol" style="margin-left: 0.5rem;"></i>
      نمایش <?= count($returns) ?> برگشتی یافت شده
    </div>
  </div>

  <div class="returns-section" style="position: relative;">
    <h3>لیست برگشتی‌ها</h3>
    
    <div id="loadingOverlay" style="display: none;" class="loading-overlay">
      <div class="loading-spinner"></div>
    </div>
    
    <div id="tableContainer">
      <?php if (count($returns) === 0): ?>
        <div class="empty-state">
          <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
            هیچ برگشتی‌ای یافت نشد
          </h3>
          <p style="font-size: 1rem;">
            لطفاً فیلترهای مختلف را امتحان کنید یا منتظر ثبت برگشتی‌های جدید باشید.
          </p>
        </div>
      <?php else: ?>
        <form method="POST" id="settleForm">
          <input type="hidden" name="action" value="settle_items">
          <table class="returns-table">
            <thead>
              <tr>
                <th style="text-align: center;">
                  <input type="checkbox" id="selectAll" onclick="toggleAll(this)" style="margin: 0;">
                </th>
                <th>شماره سند</th>
                <th>کد ماموریت</th>
                <th>تکنسین</th>
                <th>مشتری</th>
                <th>تلفن</th>
                <th>کالا</th>
                <th>مبلغ</th>
                <th>وضعیت</th>
                <th>تاریخ ثبت</th>
              </tr>
            </thead>
            <tbody id="tableBody">
              <?php foreach ($returns as $return): ?>
                <tr>
                  <td style="text-align: center;" data-label="انتخاب">
                    <?php if ($return['status'] !== 'settled'): ?>
                      <input type="checkbox" name="item_ids[]" value="<?= $return['id'] ?>" class="return-checkbox">
                    <?php endif; ?>
                  </td>
                  <td data-label="شماره سند">
                    <span class="document-number">
                      <?= htmlspecialchars($return['document_number']) ?>
                    </span>
                  </td>
                  <td data-label="کد ماموریت">
                    <span class="mission-code">
                      <?= htmlspecialchars($return['mission_code']) ?>
                    </span>
                  </td>
                  <td data-label="تکنسین">
                    <span style="font-weight: 600; color: #1f2937;">
                      <i class="fas fa-user" style="margin-left: 0.25rem; color: #3b82f6;"></i>
                      <?= htmlspecialchars($return['technician_name']) ?>
                    </span>
                  </td>
                  <td data-label="مشتری">
                    <span style="font-weight: 600; color: #1f2937;">
                      <i class="fas fa-user-friends" style="margin-left: 0.25rem; color: #10b981;"></i>
                      <?= htmlspecialchars($return['customer_name']) ?>
                    </span>
                  </td>
                  <td data-label="تلفن">
                    <span style="direction: ltr; font-family: monospace;">
                      <?= htmlspecialchars($return['customer_phone'] ?: '-') ?>
                    </span>
                  </td>
                  <td data-label="کالا">
                    <span style="font-weight: 600; color: #374151;">
                      <i class="fas fa-box" style="margin-left: 0.25rem; color: #f59e0b;"></i>
                      <?= htmlspecialchars($return['item_name']) ?>
                    </span>
                  </td>
                  <td data-label="مبلغ" style="direction: ltr; color: #dc2626; font-weight: 700; font-size: 1rem;">
                    <i class="fas fa-minus-circle" style="margin-left: 0.25rem;"></i>
                    <?= number_format($return['item_price']) ?> تومان
                  </td>
                  <td data-label="وضعیت">
                    <span class="status-badge status-<?= $return['status'] === 'settled' ? 'settled' : 'active' ?>">
                      <?= $return['status'] === 'settled' ? '💰 تسویه شده' : '🔥 فعال' ?>
                    </span>
                  </td>
                  <td data-label="تاریخ">
                    <span style="font-weight: 600; color: #64748b;">
                      <i class="fas fa-calendar" style="margin-left: 0.25rem;"></i>
                      <?= date('Y/m/d H:i', strtotime($return['created_at'])) ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          
          <button type="submit" class="btn-settle" onclick="return confirm('⚠️ تسویه آیتم‌های انتخاب شده؟\n\n💰 آیتم‌های تسویه شده خط خورده و چند روز بعد حذف خواهند شد.\n\n❌ این عمل غیرقابل برگشت است!')">
            <i class="fas fa-money-check-alt"></i>
            تسویه حساب آیتم‌های انتخاب شده
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
let searchTimeout;
let isSearching = false;

// جستجوی زنده
document.getElementById('searchInput').addEventListener('input', function(e) {
  clearTimeout(searchTimeout);
  const searchTerm = e.target.value.trim();
  
  searchTimeout = setTimeout(() => {
    performSearch(searchTerm);
  }, 300);
});

// فیلتر تکنسین و وضعیت
document.getElementById('technicianSelect').addEventListener('change', function() {
  performSearch();
});

document.getElementById('statusSelect').addEventListener('change', function() {
  performSearch();
});

function showLoading() {
  document.getElementById('loadingOverlay').style.display = 'flex';
  isSearching = true;
}

function hideLoading() {
  document.getElementById('loadingOverlay').style.display = 'none';
  isSearching = false;
}

function performSearch(searchTerm = null) {
  if (isSearching) return;
  
  const tableContainer = document.getElementById('tableContainer');
  const counterDisplay = document.getElementById('counterDisplay');
  
  if (searchTerm === null) {
    searchTerm = document.getElementById('searchInput').value.trim();
  }
  
  const technician = document.getElementById('technicianSelect').value;
  const status = document.getElementById('statusSelect').value;
  
  showLoading();
  
  // ارسال درخواست AJAX
  const url = `?ajax_search=1&search=${encodeURIComponent(searchTerm)}&technician=${encodeURIComponent(technician)}&status=${encodeURIComponent(status)}&t=${Date.now()}`;
  
  fetch(url, {
    method: 'GET',
    headers: {
      'X-Requested-With': 'XMLHttpRequest'
    }
  })
    .then(response => {
      if (!response.ok) {
        throw new Error('Network response was not ok');
      }
      return response.json();
    })
    .then(data => {
      console.log('Search results:', data);
      
      if (data.success) {
        // بروزرسانی شمارنده
        counterDisplay.innerHTML = `<i class="fas fa-list-ol" style="margin-left: 0.5rem;"></i> نمایش ${data.count} برگشتی یافت شده`;
        
        // بروزرسانی جدول
        updateTable(data.data);
      } else {
        console.error('Search failed:', data);
      }
      
      hideLoading();
    })
    .catch(error => {
      console.error('خطا در جستجو:', error);
      hideLoading();
      
      // نمایش پیام خطا
      counterDisplay.innerHTML = `<i class="fas fa-exclamation-triangle" style="margin-left: 0.5rem; color: #dc2626;"></i> خطا در جستجو. لطفا دوباره تلاش کنید.`;
    });
}

function updateTable(returns) {
  const tableContainer = document.getElementById('tableContainer');
  
  if (returns.length === 0) {
    tableContainer.innerHTML = `
      <div class="empty-state">
        <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
          هیچ برگشتی‌ای یافت نشد
        </h3>
        <p style="font-size: 1rem;">
          لطفاً فیلترهای مختلف را امتحان کنید یا منتظر ثبت برگشتی‌های جدید باشید.
        </p>
      </div>
    `;
    return;
  }
  
  let tableHTML = `
    <form method="POST" id="settleForm">
      <input type="hidden" name="action" value="settle_items">
      <table class="returns-table">
        <thead>
          <tr>
            <th style="text-align: center;">
              <input type="checkbox" id="selectAll" onclick="toggleAll(this)" style="margin: 0;">
            </th>
            <th>شماره سند</th>
            <th>کد ماموریت</th>
            <th>تکنسین</th>
            <th>مشتری</th>
            <th>تلفن</th>
            <th>کالا</th>
            <th>مبلغ</th>
            <th>وضعیت</th>
            <th>تاریخ ثبت</th>
          </tr>
        </thead>
        <tbody id="tableBody">
  `;
  
  returns.forEach(item => {
    const isSettled = item.status === 'settled';
    const statusClass = isSettled ? 'settled' : 'active';
    const statusText = isSettled ? '💰 تسویه شده' : '🔥 فعال';
    const date = new Date(item.created_at);
    const formattedDate = date.toLocaleDateString('fa-IR') + ' ' + date.toLocaleTimeString('fa-IR', {hour: '2-digit', minute: '2-digit'});
    
    tableHTML += `
      <tr>
        <td style="text-align: center;" data-label="انتخاب">
          ${!isSettled ? `<input type="checkbox" name="item_ids[]" value="${item.id}" class="return-checkbox">` : ''}
        </td>
        <td data-label="شماره سند">
          <span class="document-number">${escapeHtml(item.document_number)}</span>
        </td>
        <td data-label="کد ماموریت">
          <span class="mission-code">${escapeHtml(item.mission_code)}</span>
        </td>
        <td data-label="تکنسین">
          <span style="font-weight: 600; color: #1f2937;">
            <i class="fas fa-user" style="margin-left: 0.25rem; color: #3b82f6;"></i>
            ${escapeHtml(item.technician_name)}
          </span>
        </td>
        <td data-label="مشتری">
          <span style="font-weight: 600; color: #1f2937;">
            <i class="fas fa-user-friends" style="margin-left: 0.25rem; color: #10b981;"></i>
            ${escapeHtml(item.customer_name)}
          </span>
        </td>
        <td data-label="تلفن">
          <span style="direction: ltr; font-family: monospace;">
            ${escapeHtml(item.customer_phone || '-')}
          </span>
        </td>
        <td data-label="کالا">
          <span style="font-weight: 600; color: #374151;">
            <i class="fas fa-box" style="margin-left: 0.25rem; color: #f59e0b;"></i>
            ${escapeHtml(item.item_name)}
          </span>
        </td>
        <td data-label="مبلغ" style="direction: ltr; color: #dc2626; font-weight: 700; font-size: 1rem;">
          <i class="fas fa-minus-circle" style="margin-left: 0.25rem;"></i>
          ${parseInt(item.item_price).toLocaleString('fa-IR')} تومان
        </td>
        <td data-label="وضعیت">
          <span class="status-badge status-${statusClass}">
            ${statusText}
          </span>
        </td>
        <td data-label="تاریخ">
          <span style="font-weight: 600; color: #64748b;">
            <i class="fas fa-calendar" style="margin-left: 0.25rem;"></i>
            ${formattedDate}
          </span>
        </td>
      </tr>
    `;
  });
  
  tableHTML += `
        </tbody>
      </table>
      
      <button type="submit" class="btn-settle" onclick="return confirm('⚠️ تسویه آیتم‌های انتخاب شده؟\\n\\n💰 آیتم‌های تسویه شده خط خورده و چند روز بعد حذف خواهند شد.\\n\\n❌ این عمل غیرقابل برگشت است!')">
        <i class="fas fa-money-check-alt"></i>
        تسویه حساب آیتم‌های انتخاب شده
      </button>
    </form>
  `;
  
  tableContainer.innerHTML = tableHTML;
  
  // اتصال دوباره event listeners
  attachCheckboxListeners();
}

function escapeHtml(text) {
  const map = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  };
  return text ? text.toString().replace(/[&<>"']/g, m => map[m]) : '';
}

function attachCheckboxListeners() {
  const checkboxes = document.querySelectorAll('.return-checkbox');
  const settleBtn = document.querySelector('.btn-settle');
  
  if (checkboxes.length > 0 && settleBtn) {
    checkboxes.forEach(checkbox => {
      checkbox.addEventListener('change', updateSelectedCount);
      checkbox.addEventListener('change', function() {
        this.style.transform = 'scale(1.3)';
        setTimeout(() => {
          this.style.transform = 'scale(1)';
        }, 150);
      });
    });
  }
}

function updateSelectedCount() {
  const selectedCount = document.querySelectorAll('.return-checkbox:checked').length;
  const settleBtn = document.querySelector('.btn-settle');
  
  if (!settleBtn) return;
  
  if (selectedCount > 0) {
    settleBtn.innerHTML = `<i class="fas fa-money-check-alt"></i> تسویه ${selectedCount} آیتم انتخاب شده`;
    settleBtn.style.background = 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)';
    settleBtn.style.transform = 'scale(1.02)';
  } else {
    settleBtn.innerHTML = '<i class="fas fa-money-check-alt"></i> تسویه حساب آیتم‌های انتخاب شده';
    settleBtn.style.background = 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)';
    settleBtn.style.transform = 'scale(1)';
  }
}

function exportPDF() {
  const searchTerm = document.getElementById('searchInput').value.trim();
  const technician = document.getElementById('technicianSelect').value;
  const status = document.getElementById('statusSelect').value;
  
  const url = `?export_pdf=1&search=${encodeURIComponent(searchTerm)}&technician=${encodeURIComponent(technician)}&status=${encodeURIComponent(status)}`;
  window.open(url, '_blank');
}

function toggleAll(source) {
  const checkboxes = document.querySelectorAll('.return-checkbox');
  checkboxes.forEach(checkbox => {
    checkbox.checked = source.checked;
  });
  
  source.style.transform = 'scale(1.2)';
  setTimeout(() => {
    source.style.transform = 'scale(1)';
  }, 200);
  
  updateSelectedCount();
}

window.addEventListener('load', function() {
  document.body.style.opacity = '0';
  document.body.style.transition = 'opacity 0.5s ease';
  
  setTimeout(() => {
    document.body.style.opacity = '1';
  }, 100);
});

document.addEventListener('DOMContentLoaded', function() {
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

  // اتصال event listeners اولیه
  attachCheckboxListeners();

  const settleForm = document.getElementById('settleForm');
  if (settleForm) {
    settleForm.addEventListener('submit', function() {
      const settleBtn = document.querySelector('.btn-settle');
      settleBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال تسویه...';
    });
  }

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      window.location.href = 'admin_dashboard.php';
    }
    if (e.ctrlKey && e.key === 'a') {
      e.preventDefault();
      const selectAllCheckbox = document.getElementById('selectAll');
      if (selectAllCheckbox) {
        selectAllCheckbox.checked = !selectAllCheckbox.checked;
        toggleAll(selectAllCheckbox);
      }
    }
  });
});
</script>
</body>
</html>