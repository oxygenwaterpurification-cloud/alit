<?php
// reports.php - نسخه کامل و اصلاح شده
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// پردازش export
if (isset($_GET['export'])) {
    $export_type = $_GET['export'];
    $export_data = $_GET['data'] ?? 'missions';
    
    $date_from = $_GET['date_from'] ?? date('Y-m-01');
    $date_to = $_GET['date_to'] ?? date('Y-m-d');
    $selected_technician = $_GET['technician'] ?? '';
    
    // دریافت داده‌ها
    $exportMissions = [];
    $exportReturns = [];
    $exportWarranties = [];
    
    if ($export_data === 'missions') {
        $whereClause = "WHERE DATE(m.created_at) BETWEEN ? AND ?";
        $params = [$date_from, $date_to];
        
        if (!empty($selected_technician)) {
            $whereClause .= " AND m.technician_id = ?";
            $params[] = $selected_technician;
        }
        
        $stmt = $pdo->prepare("
            SELECT 
                m.*,
                u.first_name as technician_name,
                COUNT(mi.id) as items_count,
                SUM(CASE WHEN mi.type = '+' THEN mi.price ELSE -mi.price END) + m.discount as mission_total
            FROM missions m
            JOIN users u ON m.technician_id = u.id
            LEFT JOIN mission_items mi ON m.id = mi.mission_id
            {$whereClause}
            GROUP BY m.id
            ORDER BY m.created_at DESC
        ");
        $stmt->execute($params);
        $exportMissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } elseif ($export_data === 'returns') {
        $whereClause = "WHERE rw.type = 'returned' AND DATE(rw.created_at) BETWEEN ? AND ?";
        $params = [$date_from, $date_to];
        
        if (!empty($selected_technician)) {
            $whereClause .= " AND rw.technician_id = ?";
            $params[] = $selected_technician;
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
        $exportReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } elseif ($export_data === 'warranties') {
        $whereClause = "WHERE rw.type = 'warranty' AND DATE(rw.created_at) BETWEEN ? AND ?";
        $params = [$date_from, $date_to];
        
        if (!empty($selected_technician)) {
            $whereClause .= " AND rw.technician_id = ?";
            $params[] = $selected_technician;
        }
        
        $stmt = $pdo->prepare("
            SELECT rw.*, u.first_name as technician_name,
                   COALESCE(m.document_number, CONCAT('W-', LPAD(rw.id, 6, '0'))) as document_number,
                   CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
            FROM returns_warranties rw
            JOIN users u ON rw.technician_id = u.id
            LEFT JOIN missions m ON rw.mission_id = m.id
            {$whereClause}
            ORDER BY rw.created_at DESC
        ");
        $stmt->execute($params);
        $exportWarranties = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($export_type === 'csv') {
        exportToCSV($export_data, $exportMissions, $exportReturns, $exportWarranties);
    } elseif ($export_type === 'excel') {
        exportToExcel($export_data, $exportMissions, $exportReturns, $exportWarranties);
    } elseif ($export_type === 'pdf') {
        exportToPDF($export_data, $exportMissions, $exportReturns, $exportWarranties);
    }
    exit;
}

// API برای جستجوی زنده با آیتم‌ها
if (isset($_GET['api']) && $_GET['api'] === 'search') {
    header('Content-Type: application/json; charset=utf-8');
    
    $searchType = $_GET['type'] ?? 'mission_id';
    $searchTerm = $_GET['term'] ?? '';
    $tab = $_GET['tab'] ?? 'missions';
    $date_from = $_GET['date_from'] ?? date('Y-m-01');
    $date_to = $_GET['date_to'] ?? date('Y-m-d');
    $selected_technician = $_GET['technician'] ?? '';
    
    $results = performSearch($searchType, $searchTerm, $tab, $date_from, $date_to, $selected_technician);
    echo json_encode($results, JSON_UNESCAPED_UNICODE);
    exit;
}

// دریافت فیلترها
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$selected_technician = $_GET['technician'] ?? '';
$view_tab = $_GET['tab'] ?? 'missions';

// دریافت لیست تکنسین‌ها
$stmtTechnicians = $pdo->query("SELECT id, first_name FROM users WHERE role = 'technician' ORDER BY first_name");
$technicians = $stmtTechnicians->fetchAll(PDO::FETCH_ASSOC);

// آمار کلی سیستم
$stmt = $pdo->query("
    SELECT 
        COUNT(DISTINCT u.id) as total_technicians,
        COUNT(DISTINCT c.id) as total_customers,
        COUNT(DISTINCT i.id) as total_inventory_items
    FROM users u
    LEFT JOIN customers c ON 1=1
    LEFT JOIN inventory i ON 1=1
    WHERE u.role = 'technician'
");
$systemStats = $stmt->fetch(PDO::FETCH_ASSOC);

// آمار ماموریت‌ها
$whereClause = "WHERE DATE(m.created_at) BETWEEN ? AND ?";
$params = [$date_from, $date_to];

if (!empty($selected_technician)) {
    $whereClause .= " AND m.technician_id = ?";
    $params[] = $selected_technician;
}

$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_missions,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_missions,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_missions,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_missions
    FROM missions m
    {$whereClause}
");
$stmt->execute($params);
$missionStats = $stmt->fetch(PDO::FETCH_ASSOC);

// آمار مالی
$walletWhereClause = "";
$walletParams = [];
if (!empty($selected_technician)) {
    $walletWhereClause = "WHERE technician_id = ?";
    $walletParams = [$selected_technician];
}

$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_wallets,
        SUM(COALESCE(balance, 0)) as total_balance,
        COUNT(CASE WHEN balance > 0 THEN 1 END) as positive_wallets,
        COUNT(CASE WHEN balance < 0 THEN 1 END) as negative_wallets
    FROM wallets {$walletWhereClause}
");
$stmt->execute($walletParams);
$walletStats = $stmt->fetch(PDO::FETCH_ASSOC);

// آمار برگشتی‌ها و گارانتی‌ها
$returnWhereClause = "WHERE DATE(rw.created_at) BETWEEN ? AND ?";
$returnParams = [$date_from, $date_to];
if (!empty($selected_technician)) {
    $returnWhereClause .= " AND rw.technician_id = ?";
    $returnParams[] = $selected_technician;
}

$stmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN type = 'returned' THEN 1 END) as total_returns,
        COUNT(CASE WHEN type = 'warranty' THEN 1 END) as total_warranties,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_items,
        COUNT(CASE WHEN status = 'settled' THEN 1 END) as settled_items,
        SUM(CASE WHEN type = 'returned' THEN item_price ELSE 0 END) as returns_value,
        SUM(CASE WHEN type = 'warranty' THEN item_price ELSE 0 END) as warranty_value
    FROM returns_warranties rw
    {$returnWhereClause}
");
$stmt->execute($returnParams);
$returnWarrantyStats = $stmt->fetch(PDO::FETCH_ASSOC);

// دریافت ماموریت‌ها
$stmt = $pdo->prepare("
    SELECT 
        m.*,
        u.first_name as technician_name,
        COUNT(mi.id) as items_count,
        SUM(CASE WHEN mi.type = '+' THEN mi.price ELSE -mi.price END) + m.discount as mission_total
    FROM missions m
    JOIN users u ON m.technician_id = u.id
    LEFT JOIN mission_items mi ON m.id = mi.mission_id
    {$whereClause}
    GROUP BY m.id
    ORDER BY m.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$missions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// دریافت برگشتی‌ها
$returnWhereClause = "WHERE rw.type = 'returned' AND DATE(rw.created_at) BETWEEN ? AND ?";
$returnParams = [$date_from, $date_to];
if (!empty($selected_technician)) {
    $returnWhereClause .= " AND rw.technician_id = ?";
    $returnParams[] = $selected_technician;
}

$stmt = $pdo->prepare("
    SELECT rw.*, u.first_name as technician_name,
           COALESCE(m.document_number, CONCAT('R-', LPAD(rw.id, 6, '0'))) as document_number,
           CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
    FROM returns_warranties rw
    JOIN users u ON rw.technician_id = u.id
    LEFT JOIN missions m ON rw.mission_id = m.id
    {$returnWhereClause}
    ORDER BY rw.created_at DESC
    LIMIT 100
");
$stmt->execute($returnParams);
$returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

// دریافت گارانتی‌ها
$warrantyWhereClause = "WHERE rw.type = 'warranty' AND DATE(rw.created_at) BETWEEN ? AND ?";
$warrantyParams = [$date_from, $date_to];
if (!empty($selected_technician)) {
    $warrantyWhereClause .= " AND rw.technician_id = ?";
    $warrantyParams[] = $selected_technician;
}

$stmt = $pdo->prepare("
    SELECT rw.*, u.first_name as technician_name,
           COALESCE(m.document_number, CONCAT('W-', LPAD(rw.id, 6, '0'))) as document_number,
           CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
    FROM returns_warranties rw
    JOIN users u ON rw.technician_id = u.id
    LEFT JOIN missions m ON rw.mission_id = m.id
    {$warrantyWhereClause}
    ORDER BY rw.created_at DESC
    LIMIT 100
");
$stmt->execute($warrantyParams);
$warranties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ⭐⭐⭐ تابع جستجوی بهبود یافته با آیتم‌ها
function performSearch($searchType, $searchTerm, $tab, $date_from, $date_to, $selected_technician) {
    global $pdo;
    
    if (empty($searchTerm)) {
        return ['success' => true, 'data' => [], 'total' => 0];
    }
    
    $results = [];
    
    try {
        if ($tab === 'missions') {
            $whereClause = "WHERE DATE(m.created_at) BETWEEN ? AND ?";
            $params = [$date_from, $date_to];
            
            if ($searchType === 'mission_id') {
                $whereClause .= " AND m.id = ?";
                $params[] = intval($searchTerm);
            } elseif ($searchType === 'customer_name') {
                $whereClause .= " AND m.customer_name LIKE ?";
                $params[] = "%{$searchTerm}%";
            } elseif ($searchType === 'document_number') {
                $whereClause .= " AND m.document_number LIKE ?";
                $params[] = "%{$searchTerm}%";
            }
            
            if (!empty($selected_technician)) {
                $whereClause .= " AND m.technician_id = ?";
                $params[] = $selected_technician;
            }
            
            $stmt = $pdo->prepare("
                SELECT 
                    m.*,
                    u.first_name as technician_name,
                    COUNT(mi.id) as items_count,
                    SUM(CASE WHEN mi.type = '+' THEN mi.price ELSE -mi.price END) + m.discount as mission_total
                FROM missions m
                JOIN users u ON m.technician_id = u.id
                LEFT JOIN mission_items mi ON m.id = mi.mission_id
                {$whereClause}
                GROUP BY m.id
                ORDER BY m.created_at DESC
                LIMIT 100
            ");
            $stmt->execute($params);
            $missions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // ⭐ دریافت آیتم‌ها برای هر ماموریت
            foreach ($missions as &$mission) {
                $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ? ORDER BY id");
                $stmtItems->execute([$mission['id']]);
                $mission['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            }
            
            $results = $missions;
            
        } elseif ($tab === 'returns' || $tab === 'warranties') {
            $type = $tab === 'returns' ? 'returned' : 'warranty';
            $whereClause = "WHERE rw.type = ? AND DATE(rw.created_at) BETWEEN ? AND ?";
            $params = [$type, $date_from, $date_to];
            
            if ($searchType === 'mission_id') {
                $whereClause .= " AND rw.mission_id = ?";
                $params[] = intval($searchTerm);
            } elseif ($searchType === 'customer_name') {
                $whereClause .= " AND rw.customer_name LIKE ?";
                $params[] = "%{$searchTerm}%";
            } elseif ($searchType === 'document_number') {
                $whereClause .= " AND m.document_number LIKE ?";
                $params[] = "%{$searchTerm}%";
            }
            
            if (!empty($selected_technician)) {
                $whereClause .= " AND rw.technician_id = ?";
                $params[] = $selected_technician;
            }
            
            $stmt = $pdo->prepare("
                SELECT rw.*, u.first_name as technician_name,
                       COALESCE(m.document_number, CONCAT(?, LPAD(rw.id, 6, '0'))) as document_number,
                       CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
                FROM returns_warranties rw
                JOIN users u ON rw.technician_id = u.id
                LEFT JOIN missions m ON rw.mission_id = m.id
                {$whereClause}
                ORDER BY rw.created_at DESC
                LIMIT 100
            ");
            
            array_splice($params, 3, 0, [$tab === 'returns' ? 'R-' : 'W-']);
            
            $stmt->execute($params);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        return [
            'success' => true,
            'data' => $results,
            'total' => count($results)
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

// ⭐⭐⭐ تابع Export CSV اصلاح شده
function exportToCSV($dataType, $missions, $returns, $warranties) {
    $filename = "Report_{$dataType}_" . date('Y-m-d_H-i') . ".csv";
    
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'w');
    
    if ($dataType === 'missions' && !empty($missions)) {
        fputcsv($output, ['شماره', 'تکنسین', 'مشتری', 'سند', 'مبلغ', 'وضعیت', 'تاریخ']);
        foreach ($missions as $mission) {
            fputcsv($output, [
                $mission['id'],
                $mission['technician_name'] ?? '',
                $mission['customer_name'] ?? '',
                $mission['document_number'] ?? '-',
                number_format($mission['mission_total'] ?? 0),
                $mission['status'] ?? '',
                date('Y/m/d H:i', strtotime($mission['created_at']))
            ]);
        }
    } elseif ($dataType === 'returns' && !empty($returns)) {
        fputcsv($output, ['سند', 'تکنسین', 'مشتری', 'کالا', 'مبلغ', 'وضعیت', 'تاریخ']);
        foreach ($returns as $return) {
            fputcsv($output, [
                $return['document_number'] ?? '',
                $return['technician_name'] ?? '',
                $return['customer_name'] ?? '',
                $return['item_name'] ?? '',
                number_format($return['item_price'] ?? 0),
                $return['status'] ?? '',
                date('Y/m/d', strtotime($return['created_at']))
            ]);
        }
    } elseif ($dataType === 'warranties' && !empty($warranties)) {
        fputcsv($output, ['سند', 'تکنسین', 'مشتری', 'خدمات', 'مبلغ', 'وضعیت', 'تاریخ']);
        foreach ($warranties as $warranty) {
            fputcsv($output, [
                $warranty['document_number'] ?? '',
                $warranty['technician_name'] ?? '',
                $warranty['customer_name'] ?? '',
                $warranty['item_name'] ?? '',
                number_format($warranty['item_price'] ?? 0),
                $warranty['status'] ?? '',
                date('Y/m/d', strtotime($warranty['created_at']))
            ]);
        }
    }
    
    fclose($output);
}

// ⭐⭐⭐ تابع Export Excel اصلاح شده
function exportToExcel($dataType, $missions, $returns, $warranties) {
    global $pdo;
    
    $filename = "Report_{$dataType}_" . date('Y-m-d_H-i') . ".xls";
    
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="UTF-8"></head><body>';
    echo '<table border="1" style="border-collapse: collapse; font-family: Tahoma;">';
    
    if ($dataType === 'missions' && !empty($missions)) {
        echo '<tr style="background: #4472C4; color: white; font-weight: bold;">';
        echo '<th>شماره</th><th>تکنسین</th><th>مشتری</th><th>سند</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th>';
        echo '</tr>';
        
        foreach ($missions as $mission) {
            $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ?");
            $stmtItems->execute([$mission['id']]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            
            echo '<tr>';
            echo '<td>' . ($mission['id'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($mission['technician_name'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($mission['customer_name'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($mission['document_number'] ?? '-') . '</td>';
            echo '<td style="text-align: left;">' . number_format($mission['mission_total'] ?? 0) . '</td>';
            echo '<td>' . ($mission['status'] ?? '') . '</td>';
            echo '<td>' . date('Y/m/d H:i', strtotime($mission['created_at'])) . '</td>';
            echo '</tr>';
            
            if (!empty($items)) {
                echo '<tr><td colspan="7" style="background: #F2F2F2; padding: 10px;">';
                echo '<table border="1" style="width: 100%; border-collapse: collapse;">';
                echo '<tr style="background: #D9E2F3;"><th>آیتم</th><th>قیمت</th><th>نوع</th><th>دسته</th></tr>';
                
                foreach ($items as $item) {
                    echo '<tr>';
                    echo '<td>' . htmlspecialchars($item['name'] ?? '') . '</td>';
                    echo '<td style="text-align: left; color: ' . (($item['type'] ?? '') === '-' ? '#C00000' : '#00B050') . ';">';
                    echo (($item['type'] ?? '') === '-' ? '-' : '+') . number_format($item['price'] ?? 0);
                    echo '</td>';
                    echo '<td>' . (($item['type'] ?? '') === '+' ? 'واریز' : 'کسر') . '</td>';
                    echo '<td>' . ($item['category'] ?? '') . '</td>';
                    echo '</tr>';
                }
                
                echo '</table></td></tr>';
            }
        }
        
    } elseif ($dataType === 'returns' && !empty($returns)) {
        echo '<tr style="background: #F4B084; color: white; font-weight: bold;">';
        echo '<th>سند</th><th>تکنسین</th><th>مشتری</th><th>کالا</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th>';
        echo '</tr>';
        
        foreach ($returns as $return) {
            echo '<tr>';
            echo '<td>' . htmlspecialchars($return['document_number'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($return['technician_name'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($return['customer_name'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($return['item_name'] ?? '') . '</td>';
            echo '<td style="text-align: left; color: #C00000;">' . number_format($return['item_price'] ?? 0) . '</td>';
            echo '<td>' . ($return['status'] ?? '') . '</td>';
            echo '<td>' . date('Y/m/d', strtotime($return['created_at'])) . '</td>';
            echo '</tr>';
        }
        
    } elseif ($dataType === 'warranties' && !empty($warranties)) {
        echo '<tr style="background: #8EA9DB; color: white; font-weight: bold;">';
        echo '<th>سند</th><th>تکنسین</th><th>مشتری</th><th>خدمات</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th>';
        echo '</tr>';
        
        foreach ($warranties as $warranty) {
            echo '<tr>';
            echo '<td>' . htmlspecialchars($warranty['document_number'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($warranty['technician_name'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($warranty['customer_name'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($warranty['item_name'] ?? '') . '</td>';
            echo '<td style="text-align: left; color: #00B050;">' . number_format($warranty['item_price'] ?? 0) . '</td>';
            echo '<td>' . ($warranty['status'] ?? '') . '</td>';
            echo '<td>' . date('Y/m/d', strtotime($warranty['created_at'])) . '</td>';
            echo '</tr>';
        }
    }
    
    echo '</table></body></html>';
}

// ⭐⭐⭐ تابع Export PDF اصلاح شده (بدون exec)
function exportToPDF($dataType, $missions, $returns, $warranties) {
    global $pdo;
    
    $filename = "Report_{$dataType}_" . date('Y-m-d_H-i') . ".html";
    
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    
    ?>
    <!DOCTYPE html>
    <html lang="fa" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <title>گزارش <?= $dataType ?></title>
        <style>
            @page { margin: 15mm; }
            body { 
                font-family: Tahoma, Arial, sans-serif; 
                font-size: 10pt;
                direction: rtl;
            }
            h1 { 
                text-align: center; 
                color: #1f2937;
                border-bottom: 2pt solid #3b82f6;
                padding-bottom: 10px;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-top: 10px;
            }
            th { 
                background: #3b82f6; 
                color: white; 
                padding: 8px;
                border: 1pt solid #2563eb;
            }
            td { 
                padding: 6px; 
                border: 1pt solid #d1d5db;
            }
            tr:nth-child(even) { background: #f9fafb; }
            .items-table { 
                margin: 5px 0; 
                background: #fef3e2; 
            }
            .items-table th { 
                background: #f59e0b; 
                padding: 4px; 
            }
            .positive { color: #059669; font-weight: bold; }
            .negative { color: #dc2626; font-weight: bold; }
        </style>
    </head>
    <body>
        <h1>گزارش <?= $dataType === 'missions' ? 'ماموریت‌ها' : ($dataType === 'returns' ? 'برگشتی‌ها' : 'گارانتی‌ها') ?></h1>
        
        <?php if ($dataType === 'missions' && !empty($missions)): ?>
            <table>
                <tr>
                    <th>شماره</th>
                    <th>تکنسین</th>
                    <th>مشتری</th>
                    <th>سند</th>
                    <th>مبلغ</th>
                    <th>وضعیت</th>
                    <th>تاریخ</th>
                </tr>
                <?php foreach ($missions as $mission): 
                    $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ?");
                    $stmtItems->execute([$mission['id']]);
                    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
                ?>
                    <tr>
                        <td><?= $mission['id'] ?? '' ?></td>
                        <td><?= htmlspecialchars($mission['technician_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($mission['customer_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($mission['document_number'] ?? '-') ?></td>
                        <td class="<?= ($mission['mission_total'] ?? 0) >= 0 ? 'positive' : 'negative' ?>">
                            <?= number_format($mission['mission_total'] ?? 0) ?>
                        </td>
                        <td><?= $mission['status'] ?? '' ?></td>
                        <td><?= date('Y/m/d', strtotime($mission['created_at'])) ?></td>
                    </tr>
                    <?php if (!empty($items)): ?>
                        <tr>
                            <td colspan="7" style="padding: 0;">
                                <table class="items-table">
                                    <tr>
                                        <th>آیتم</th>
                                        <th>قیمت</th>
                                        <th>نوع</th>
                                        <th>دسته</th>
                                    </tr>
                                    <?php foreach ($items as $item): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($item['name'] ?? '') ?></td>
                                            <td class="<?= ($item['type'] ?? '') === '-' ? 'negative' : 'positive' ?>">
                                                <?= ($item['type'] ?? '') === '-' ? '-' : '+' ?><?= number_format($item['price'] ?? 0) ?>
                                            </td>
                                            <td><?= ($item['type'] ?? '') === '+' ? 'واریز' : 'کسر' ?></td>
                                            <td><?= $item['category'] ?? '' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </table>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </table>
            
        <?php elseif ($dataType === 'returns' && !empty($returns)): ?>
            <table>
                <tr>
                    <th>سند</th>
                    <th>تکنسین</th>
                    <th>مشتری</th>
                    <th>کالا</th>
                    <th>مبلغ</th>
                    <th>وضعیت</th>
                    <th>تاریخ</th>
                </tr>
                <?php foreach ($returns as $return): ?>
                    <tr>
                        <td><?= htmlspecialchars($return['document_number'] ?? '') ?></td>
                        <td><?= htmlspecialchars($return['technician_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($return['customer_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($return['item_name'] ?? '') ?></td>
                        <td class="negative"><?= number_format($return['item_price'] ?? 0) ?></td>
                        <td><?= $return['status'] ?? '' ?></td>
                        <td><?= date('Y/m/d', strtotime($return['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
            
        <?php elseif ($dataType === 'warranties' && !empty($warranties)): ?>
            <table>
                <tr>
                    <th>سند</th>
                    <th>تکنسین</th>
                    <th>مشتری</th>
                    <th>خدمات</th>
                    <th>مبلغ</th>
                    <th>وضعیت</th>
                    <th>تاریخ</th>
                </tr>
                <?php foreach ($warranties as $warranty): ?>
                    <tr>
                        <td><?= htmlspecialchars($warranty['document_number'] ?? '') ?></td>
                        <td><?= htmlspecialchars($warranty['technician_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($warranty['customer_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($warranty['item_name'] ?? '') ?></td>
                        <td class="positive"><?= number_format($warranty['item_price'] ?? 0) ?></td>
                        <td><?= $warranty['status'] ?? '' ?></td>
                        <td><?= date('Y/m/d', strtotime($warranty['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
        
        <p style="text-align: center; margin-top: 30px; color: #666; border-top: 1px solid #ddd; padding-top: 10px;">
            تولید شده در <?= date('Y/m/d H:i:s') ?>
        </p>
    </body>
    </html>
    <?php
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>گزارش کلی سیستم</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
}

.container {
    max-width: 1600px;
    margin: 0 auto;
}

.back-btn {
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

.back-btn:hover {
    transform: translateY(-3px);
}

.header {
    text-align: center;
    margin-bottom: 2rem;
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
}

h1 {
    font-weight: 900;
    font-size: 2rem;
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 50%, #10b981 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.filter-section {
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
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
    margin-bottom: 0.5rem;
    color: #374151;
}

.form-group input,
.form-group select {
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
    font-weight: 600;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #8b5cf6;
    box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.1);
    outline: none;
}

.btn-filter {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
}

.btn-filter:hover {
    transform: translateY(-2px);
}

.search-section {
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
}

.search-type-buttons {
    display: flex;
    gap: 1rem;
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
}

.search-type-btn {
    padding: 0.75rem 1.5rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    background: white;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
}

.search-type-btn.active {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
    border-color: #8b5cf6;
}

.search-input-wrapper {
    position: relative;
}

.search-input {
    width: 100%;
    padding: 1rem 3rem 1rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1.1rem;
    font-weight: 600;
}

.search-input:focus {
    border-color: #8b5cf6;
    box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.1);
    outline: none;
}

.search-clear {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 50%;
    width: 2rem;
    height: 2rem;
    cursor: pointer;
    display: none;
}

.search-clear.active {
    display: flex;
    align-items: center;
    justify-content: center;
}

.search-loading {
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    display: none;
}

.search-loading.active {
    display: block;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.stat-card {
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    text-align: center;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card.missions { background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%); color: white; }
.stat-card.wallet { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; }
.stat-card.returns { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; }
.stat-card.system { background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); color: white; }

.stat-number {
    font-size: 1.8rem;
    font-weight: 900;
    margin-bottom: 0.5rem;
}

.stat-label {
    font-size: 1rem;
    opacity: 0.9;
    font-weight: 600;
}

.tabs {
    display: flex;
    background: white;
    border-radius: 1.5rem 1.5rem 0 0;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    margin-bottom: 0;
}

.tab {
    flex: 1;
    padding: 1.5rem;
    text-align: center;
    cursor: pointer;
    font-weight: 700;
    font-size: 1.1rem;
    border-radius: 1.5rem 1.5rem 0 0;
    transition: all 0.3s ease;
}

.tab.active {
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 100%);
    color: white;
}

.tab-content {
    background: white;
    border-radius: 0 0 1.5rem 1.5rem;
    padding: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    margin-bottom: 2rem;
    min-height: 400px;
}

.export-buttons {
    display: flex;
    gap: 1rem;
    margin-bottom: 2rem;
    flex-wrap: wrap;
}

.btn-export {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.btn-export.excel {
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
}

.btn-export.pdf {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
}

.btn-export:hover {
    transform: translateY(-2px);
}

.mission-card {
    border: 1px solid #e2e8f0;
    border-radius: 1rem;
    margin-bottom: 1.5rem;
    overflow: hidden;
    transition: all 0.3s ease;
    background: white;
}

.mission-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.15);
}

.mission-header {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    padding: 1.5rem;
    border-bottom: 1px solid #e5e7eb;
}

.mission-body {
    padding: 1.5rem;
}

.items-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1rem;
}

.items-table th,
.items-table td {
    padding: 0.75rem;
    border-bottom: 1px solid #e5e7eb;
    text-align: right;
}

.items-table th {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    font-weight: 900;
    color: #374151;
}

.simple-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1rem;
}

.simple-table th,
.simple-table td {
    padding: 1rem 0.75rem;
    border-bottom: 1px solid #e5e7eb;
    text-align: right;
}

.simple-table th {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    font-weight: 900;
    color: #374151;
}

.simple-table tbody tr:hover {
    background: rgba(139, 92, 246, 0.05);
}

.status-badge {
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-size: 0.875rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.status-pending {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    color: #92400e;
}

.status-approved {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
}

.status-rejected {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c;
}

.status-settled {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
}

.empty-state {
    text-align: center;
    padding: 4rem 2rem;
    color: #64748b;
}

.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 9999;
}

.loading-overlay.active {
    display: flex;
}

.loading-spinner {
    width: 50px;
    height: 50px;
    border: 5px solid #f3f4f6;
    border-top: 5px solid #8b5cf6;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

@media (max-width: 768px) {
    .filter-form {
        grid-template-columns: 1fr;
    }
    
    .tabs {
        flex-direction: column;
    }
}

@media print {
    .no-print { display: none !important; }
}
</style>
</head>
<body>

<div class="loading-overlay" id="loadingOverlay">
    <div class="loading-spinner"></div>
</div>

<a href="admin_dashboard.php" class="back-btn no-print">
    <i class="fas fa-arrow-right"></i>
    بازگشت
</a>

<div class="container">
    <div class="header no-print">
        <h1>📊 گزارش کلی سیستم</h1>
    </div>

    <!-- فیلتر -->
    <div class="filter-section no-print">
        <h3 style="margin-bottom: 1.5rem; font-weight: 900;">
            <i class="fas fa-filter"></i> فیلتر
        </h3>
        <form method="GET" class="filter-form">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($view_tab) ?>">
            <div class="form-group">
                <label><i class="fas fa-calendar-alt"></i> از تاریخ</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" id="dateFrom">
            </div>
            <div class="form-group">
                <label><i class="fas fa-calendar-alt"></i> تا تاریخ</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" id="dateTo">
            </div>
            <div class="form-group">
                <label><i class="fas fa-user-tie"></i> تکنسین</label>
                <select name="technician" id="technicianSelect">
                    <option value="">همه</option>
                    <?php foreach ($technicians as $tech): ?>
                        <option value="<?= $tech['id'] ?>" <?= $selected_technician == $tech['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tech['first_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-filter">
                <i class="fas fa-search"></i> اعمال
            </button>
        </form>
    </div>

    <!-- جستجو -->
    <div class="search-section no-print">
        <h3 style="margin-bottom: 1.5rem; font-weight: 900;">
            <i class="fas fa-search"></i> جستجوی سریع
        </h3>
        
        <div class="search-type-buttons">
            <button class="search-type-btn active" data-type="mission_id">
                <i class="fas fa-hashtag"></i> شماره ماموریت
            </button>
            <button class="search-type-btn" data-type="customer_name">
                <i class="fas fa-user"></i> نام مشتری
            </button>
            <button class="search-type-btn" data-type="document_number">
                <i class="fas fa-file-invoice"></i> شماره سند
            </button>
        </div>
        
        <div class="search-input-wrapper">
            <input 
                type="text" 
                class="search-input" 
                id="searchInput" 
                placeholder="جستجو..."
                autocomplete="off"
            >
            <button class="search-clear" id="searchClear">
                <i class="fas fa-times"></i>
            </button>
            <div class="search-loading" id="searchLoading">
                <i class="fas fa-spinner fa-spin" style="font-size: 1.5rem; color: #8b5cf6;"></i>
            </div>
        </div>
    </div>

    <!-- آمار -->
    <div class="stats-grid no-print">
        <div class="stat-card system">
            <div class="stat-number"><?= number_format($systemStats['total_technicians']) ?></div>
            <div class="stat-label">👥 تکنسین‌ها</div>
        </div>
        <div class="stat-card missions">
            <div class="stat-number"><?= number_format($missionStats['total_missions']) ?></div>
            <div class="stat-label">🎯 ماموریت‌ها</div>
        </div>
        <div class="stat-card missions">
            <div class="stat-number"><?= number_format($missionStats['approved_missions']) ?></div>
            <div class="stat-label">✅ تایید شده</div>
        </div>
        <div class="stat-card wallet">
            <div class="stat-number"><?= number_format($walletStats['total_balance']) ?></div>
            <div class="stat-label">💰 موجودی</div>
        </div>
        <div class="stat-card returns">
            <div class="stat-number"><?= number_format($returnWarrantyStats['total_returns']) ?></div>
            <div class="stat-label">🔄 برگشتی</div>
        </div>
        <div class="stat-card returns">
            <div class="stat-number"><?= number_format($returnWarrantyStats['total_warranties']) ?></div>
            <div class="stat-label">🛡️ گارانتی</div>
        </div>
    </div>

    <!-- تب‌ها -->
    <div class="tabs no-print">
        <div class="tab <?= $view_tab === 'missions' ? 'active' : '' ?>" data-tab="missions">
            <i class="fas fa-clipboard-list"></i> ماموریت‌ها
        </div>
        <div class="tab <?= $view_tab === 'returns' ? 'active' : '' ?>" data-tab="returns">
            <i class="fas fa-undo"></i> برگشتی‌ها
        </div>
        <div class="tab <?= $view_tab === 'warranties' ? 'active' : '' ?>" data-tab="warranties">
            <i class="fas fa-shield-alt"></i> گارانتی‌ها
        </div>
    </div>

    <!-- محتوای تب -->
    <div class="tab-content" id="tabContent">
        <?php if ($view_tab === 'missions'): ?>
            <div class="export-buttons no-print">
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'data' => 'missions'])) ?>" class="btn-export">
                    <i class="fas fa-file-csv"></i> CSV
                </a>
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'data' => 'missions'])) ?>" class="btn-export excel">
                    <i class="fas fa-file-excel"></i> Excel
                </a>
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'data' => 'missions'])) ?>" class="btn-export pdf">
                    <i class="fas fa-file-pdf"></i> PDF
                </a>
            </div>
            
            <h2 style="margin-bottom: 1.5rem; font-weight: 900;">
                <i class="fas fa-list-alt" style="color: #3b82f6;"></i>
                ماموریت‌ها (<?= count($missions) ?> مورد)
            </h2>
            
            <div id="missionsContainer">
                <?php if (count($missions) === 0): ?>
                    <div class="empty-state">
                        <h3 style="font-size: 1.5rem; font-weight: 900;">ماموریتی یافت نشد</h3>
                    </div>
                <?php else: ?>
                    <?php foreach ($missions as $mission): 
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
                        <div class="mission-card">
                            <div class="mission-header">
                                <div>
                                    <div style="font-weight: 900; font-size: 1.1rem;">
                                        <i class="fas fa-clipboard-check" style="color: #3b82f6;"></i>
                                        ماموریت #<?= $mission['id'] ?> - <?= htmlspecialchars($mission['technician_name']) ?>
                                    </div>
                                    <div style="font-size: 0.9rem; color: #64748b; margin-top: 0.5rem;">
                                        مشتری: <?= htmlspecialchars($mission['customer_name']) ?> | 
                                        سند: <?= htmlspecialchars($mission['document_number'] ?: '-') ?> |
                                        جمع: <?= number_format($totalAmount) ?>
                                    </div>
                                    
                                    <?php if (!empty($mission['description'])): ?>
                                        <div style="margin: 0.75rem 0; padding: 0.75rem; background: rgba(245, 158, 11, 0.1); border-radius: 0.5rem;">
                                            <div style="font-weight: 700; color: #92400e; margin-bottom: 0.5rem;">
                                                <i class="fas fa-comment-alt"></i> توضیحات:
                                            </div>
                                            <div style="color: #92400e;">
                                                <?= nl2br(htmlspecialchars($mission['description'])) ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div style="text-align: left;">
                                    <span class="status-badge status-<?= $mission['status'] ?>">
                                        <?php
                                            switch($mission['status']) {
                                                case 'pending': echo '⏳ در انتظار'; break;
                                                case 'approved': echo '✅ تایید'; break;
                                                case 'rejected': echo '❌ رد'; break;
                                            }
                                        ?>
                                    </span>
                                    <div style="font-size: 0.8rem; color: #64748b; margin-top: 0.5rem;">
                                        <?= date('Y/m/d H:i', strtotime($mission['created_at'])) ?>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if (count($missionItems) > 0): ?>
                                <div class="mission-body">
                                    <table class="items-table">
                                        <thead>
                                            <tr>
                                                <th>ردیف</th>
                                                <th>نام</th>
                                                <th>قیمت</th>
                                                <th>نوع</th>
                                                <th>دسته</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($missionItems as $index => $item): ?>
                                                <tr>
                                                    <td><?= $index + 1 ?></td>
                                                    <td><?= htmlspecialchars($item['name']) ?></td>
                                                    <td style="<?= $item['type'] === '-' ? 'color: #dc2626;' : 'color: #16a34a;' ?>">
                                                        <?= $item['type'] === '-' ? '-' : '+' ?><?= number_format($item['price']) ?>
                                                    </td>
                                                    <td><?= $item['type'] === '+' ? 'واریز' : 'کسر' ?></td>
                                                    <td><?= $item['category'] ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            
                                            <?php if ($mission['discount'] > 0): ?>
                                                <tr style="background: #f0fdf4;">
                                                    <td><?= count($missionItems) + 1 ?></td>
                                                    <td style="font-weight: 900;">💰 تخفیف</td>
                                                    <td style="color: #059669; font-weight: 900;">+<?= number_format($mission['discount']) ?></td>
                                                    <td>واریز</td>
                                                    <td>تخفیف</td>
                                                </tr>
                                            <?php endif; ?>
                                            
                                            <tr style="background: #e0e7ff; font-weight: 900;">
                                                <td colspan="2" style="text-align: center;">🧮 جمع</td>
                                                <td style="color: <?= $totalAmount >= 0 ? '#059669' : '#dc2626' ?>;">
                                                    <?= $totalAmount >= 0 ? '+' : '' ?><?= number_format($totalAmount) ?>
                                                </td>
                                                <td><?= $totalAmount >= 0 ? 'واریز' : 'کسر' ?></td>
                                                <td>-</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
        <?php elseif ($view_tab === 'returns'): ?>
            <div class="export-buttons no-print">
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'data' => 'returns'])) ?>" class="btn-export">
                    <i class="fas fa-file-csv"></i> CSV
                </a>
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'data' => 'returns'])) ?>" class="btn-export excel">
                    <i class="fas fa-file-excel"></i> Excel
                </a>
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'data' => 'returns'])) ?>" class="btn-export pdf">
                    <i class="fas fa-file-pdf"></i> PDF
                </a>
            </div>
            
            <h2 style="margin-bottom: 1.5rem; font-weight: 900;">
                <i class="fas fa-undo" style="color: #f59e0b;"></i>
                برگشتی‌ها (<?= count($returns) ?> مورد)
            </h2>
            
            <div id="returnsContainer">
                <?php if (count($returns) === 0): ?>
                    <div class="empty-state">
                        <h3 style="font-size: 1.5rem; font-weight: 900;">برگشتی‌ای یافت نشد</h3>
                    </div>
                <?php else: ?>
                    <table class="simple-table">
                        <thead>
                            <tr>
                                <th>سند</th>
                                <th>تکنسین</th>
                                <th>مشتری</th>
                                <th>کالا</th>
                                <th>مبلغ</th>
                                <th>وضعیت</th>
                                <th>تاریخ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($returns as $return): ?>
                                <tr>
                                    <td><?= htmlspecialchars($return['document_number']) ?></td>
                                    <td><?= htmlspecialchars($return['technician_name']) ?></td>
                                    <td><?= htmlspecialchars($return['customer_name']) ?></td>
                                    <td><?= htmlspecialchars($return['item_name']) ?></td>
                                    <td style="color: #dc2626; font-weight: 700;">
                                        <?= number_format($return['item_price']) ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $return['status'] === 'settled' ? 'settled' : 'pending' ?>">
                                            <?= $return['status'] === 'settled' ? '💰 تسویه' : '🔄 فعال' ?>
                                        </span>
                                    </td>
                                    <td><?= date('Y/m/d', strtotime($return['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            
        <?php elseif ($view_tab === 'warranties'): ?>
            <div class="export-buttons no-print">
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'data' => 'warranties'])) ?>" class="btn-export">
                    <i class="fas fa-file-csv"></i> CSV
                </a>
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'data' => 'warranties'])) ?>" class="btn-export excel">
                    <i class="fas fa-file-excel"></i> Excel
                </a>
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'data' => 'warranties'])) ?>" class="btn-export pdf">
                    <i class="fas fa-file-pdf"></i> PDF
                </a>
            </div>
            
            <h2 style="margin-bottom: 1.5rem; font-weight: 900;">
                <i class="fas fa-shield-alt" style="color: #6366f1;"></i>
                گارانتی‌ها (<?= count($warranties) ?> مورد)
            </h2>
            
            <div id="warrantiesContainer">
                <?php if (count($warranties) === 0): ?>
                    <div class="empty-state">
                        <h3 style="font-size: 1.5rem; font-weight: 900;">گارانتی‌ای یافت نشد</h3>
                    </div>
                <?php else: ?>
                    <table class="simple-table">
                        <thead>
                            <tr>
                                <th>سند</th>
                                <th>تکنسین</th>
                                <th>مشتری</th>
                                <th>خدمات</th>
                                <th>مبلغ</th>
                                <th>وضعیت</th>
                                <th>تاریخ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($warranties as $warranty): ?>
                                <tr>
                                    <td><?= htmlspecialchars($warranty['document_number']) ?></td>
                                    <td><?= htmlspecialchars($warranty['technician_name']) ?></td>
                                    <td><?= htmlspecialchars($warranty['customer_name']) ?></td>
                                    <td><?= htmlspecialchars($warranty['item_name']) ?></td>
                                    <td style="color: #059669; font-weight: 700;">
                                        <?= number_format($warranty['item_price']) ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $warranty['status'] ?>">
                                            <?php
                                                switch($warranty['status']) {
                                                    case 'pending': echo '🛡️ فعال'; break;
                                                    case 'settled': echo '💰 تسویه'; break;
                                                    case 'completed': echo '🏁 تکمیل'; break;
                                                }
                                            ?>
                                        </span>
                                    </td>
                                    <td><?= date('Y/m/d', strtotime($warranty['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
let searchTimeout = null;
let currentSearchType = 'mission_id';
let currentTab = '<?= $view_tab ?>';
const dateFrom = document.getElementById('dateFrom').value;
const dateTo = document.getElementById('dateTo').value;
const technicianId = document.getElementById('technicianSelect').value;

const searchInput = document.getElementById('searchInput');
const searchClear = document.getElementById('searchClear');
const searchLoading = document.getElementById('searchLoading');
const searchTypeBtns = document.querySelectorAll('.search-type-btn');

searchTypeBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        searchTypeBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        currentSearchType = this.dataset.type;
        
        if (searchInput.value.trim()) {
            performLiveSearch();
        }
    });
});

searchInput.addEventListener('input', function() {
    const value = this.value.trim();
    
    if (value) {
        searchClear.classList.add('active');
        searchLoading.classList.add('active');
        
        clearTimeout(searchTimeout);
        
        searchTimeout = setTimeout(() => {
            performLiveSearch();
        }, 300);
    } else {
        searchClear.classList.remove('active');
        searchLoading.classList.remove('active');
        restoreInitialData();
    }
});

searchClear.addEventListener('click', function() {
    searchInput.value = '';
    this.classList.remove('active');
    searchLoading.classList.remove('active');
    restoreInitialData();
});

async function performLiveSearch() {
    const searchTerm = searchInput.value.trim();
    
    if (!searchTerm) {
        searchLoading.classList.remove('active');
        return;
    }
    
    try {
        const params = new URLSearchParams({
            api: 'search',
            type: currentSearchType,
            term: searchTerm,
            tab: currentTab,
            date_from: dateFrom,
            date_to: dateTo,
            technician: technicianId
        });
        
        const response = await fetch(`?${params.toString()}`);
        
        if (!response.ok) {
            throw new Error('خطا در جستجو');
        }
        
        const result = await response.json();
        
        searchLoading.classList.remove('active');
        
        if (result.success) {
            displaySearchResults(result.data, result.total);
        }
        
    } catch (error) {
        console.error('خطا:', error);
        searchLoading.classList.remove('active');
    }
}

function displaySearchResults(data, total) {
    let container;
    
    if (currentTab === 'missions') {
        container = document.getElementById('missionsContainer');
    } else if (currentTab === 'returns') {
        container = document.getElementById('returnsContainer');
    } else if (currentTab === 'warranties') {
        container = document.getElementById('warrantiesContainer');
    }
    
    if (!container) return;
    
    if (data.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <h3 style="font-size: 1.5rem; font-weight: 900;">نتیجه‌ای یافت نشد</h3>
            </div>
        `;
        return;
    }
    
    if (currentTab === 'missions') {
        displayMissionsResults(container, data);
    } else if (currentTab === 'returns' || currentTab === 'warranties') {
        displayTableResults(container, data, currentTab);
    }
}

function displayMissionsResults(container, missions) {
    let html = '';
    
    missions.forEach(mission => {
        const items = mission.items || [];
        let totalAmount = parseInt(mission.discount || 0);
        
        items.forEach(item => {
            const price = parseInt(item.price || 0);
            if (item.type === '-') {
                totalAmount -= price;
            } else {
                totalAmount += price;
            }
        });
        
        html += `
            <div class="mission-card">
                <div class="mission-header">
                    <div>
                        <div style="font-weight: 900; font-size: 1.1rem;">
                            <i class="fas fa-clipboard-check" style="color: #3b82f6;"></i>
                            ماموریت #${mission.id} - ${escapeHtml(mission.technician_name)}
                        </div>
                        <div style="font-size: 0.9rem; color: #64748b; margin-top: 0.5rem;">
                            مشتری: ${escapeHtml(mission.customer_name)} | 
                            سند: ${escapeHtml(mission.document_number || '-')} |
                            جمع: ${numberFormat(totalAmount)}
                        </div>
                        ${mission.description ? `
                            <div style="margin: 0.75rem 0; padding: 0.75rem; background: rgba(245, 158, 11, 0.1); border-radius: 0.5rem;">
                                <div style="font-weight: 700; color: #92400e; margin-bottom: 0.5rem;">
                                    <i class="fas fa-comment-alt"></i> توضیحات:
                                </div>
                                <div style="color: #92400e;">
                                    ${escapeHtml(mission.description)}
                                </div>
                            </div>
                        ` : ''}
                    </div>
                    <div style="text-align: left;">
                        <span class="status-badge status-${mission.status}">
                            ${getStatusText(mission.status)}
                        </span>
                        <div style="font-size: 0.8rem; color: #64748b; margin-top: 0.5rem;">
                            ${formatDate(mission.created_at)}
                        </div>
                    </div>
                </div>
        `;
        
        if (items.length > 0) {
            html += `
                <div class="mission-body">
                    <table class="items-table">
                        <thead>
                            <tr>
                                <th>ردیف</th>
                                <th>نام</th>
                                <th>قیمت</th>
                                <th>نوع</th>
                                <th>دسته</th>
                            </tr>
                        </thead>
                        <tbody>
            `;
            
            items.forEach((item, index) => {
                html += `
                    <tr>
                        <td>${index + 1}</td>
                        <td>${escapeHtml(item.name)}</td>
                        <td style="color: ${item.type === '-' ? '#dc2626' : '#16a34a'};">
                            ${item.type === '-' ? '-' : '+'}${numberFormat(item.price)}
                        </td>
                        <td>${item.type === '+' ? 'واریز' : 'کسر'}</td>
                        <td>${item.category}</td>
                    </tr>
                `;
            });
            
            if (mission.discount > 0) {
                html += `
                    <tr style="background: #f0fdf4;">
                        <td>${items.length + 1}</td>
                        <td style="font-weight: 900;">💰 تخفیف</td>
                        <td style="color: #059669; font-weight: 900;">+${numberFormat(mission.discount)}</td>
                        <td>واریز</td>
                        <td>تخفیف</td>
                    </tr>
                `;
            }
            
            html += `
                            <tr style="background: #e0e7ff; font-weight: 900;">
                                <td colspan="2" style="text-align: center;">🧮 جمع</td>
                                <td style="color: ${totalAmount >= 0 ? '#059669' : '#dc2626'};">
                                    ${totalAmount >= 0 ? '+' : ''}${numberFormat(totalAmount)}
                                </td>
                                <td>${totalAmount >= 0 ? 'واریز' : 'کسر'}</td>
                                <td>-</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            `;
        }
        
        html += `</div>`;
    });
    
    container.innerHTML = html;
}

function displayTableResults(container, data, type) {
    let html = '<table class="simple-table"><thead><tr>';
    
    html += `
        <th>سند</th>
        <th>تکنسین</th>
        <th>مشتری</th>
        <th>${type === 'returns' ? 'کالا' : 'خدمات'}</th>
        <th>مبلغ</th>
        <th>وضعیت</th>
        <th>تاریخ</th>
    `;
    
    html += '</tr></thead><tbody>';
    
    data.forEach(item => {
        html += `
            <tr>
                <td>${escapeHtml(item.document_number)}</td>
                <td>${escapeHtml(item.technician_name)}</td>
                <td>${escapeHtml(item.customer_name)}</td>
                <td>${escapeHtml(item.item_name)}</td>
                <td style="color: ${type === 'returns' ? '#dc2626' : '#059669'}; font-weight: 700;">
                    ${numberFormat(item.item_price)}
                </td>
                <td>
                    <span class="status-badge status-${item.status}">
                        ${getStatusText(item.status)}
                    </span>
                </td>
                <td>${formatDate(item.created_at)}</td>
            </tr>
        `;
    });
    
    html += '</tbody></table>';
    
    container.innerHTML = html;
}

function restoreInitialData() {
    window.location.href = window.location.pathname + '?tab=' + currentTab + 
                          '&date_from=' + dateFrom + 
                          '&date_to=' + dateTo + 
                          (technicianId ? '&technician=' + technicianId : '');
}

document.querySelectorAll('.tab').forEach(tab => {
    tab.addEventListener('click', function() {
        const tabName = this.dataset.tab;
        const params = new URLSearchParams(window.location.search);
        params.set('tab', tabName);
        window.location.href = '?' + params.toString();
    });
});

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function numberFormat(num) {
    return new Intl.NumberFormat('fa-IR').format(num);
}

function formatDate(dateString) {
    const date = new Date(dateString);
    return new Intl.DateTimeFormat('fa-IR', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date);
}

function getStatusText(status) {
    const statusMap = {
        'pending': '⏳ در انتظار',
        'approved': '✅ تایید',
        'rejected': '❌ رد',
        'settled': '💰 تسویه',
        'completed': '🏁 تکمیل'
    };
    return statusMap[status] || status;
}

console.log('✅ سیستم آماده است');
</script>
</body>
</html>