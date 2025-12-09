<?php
// اتصال به دیتابیس
$db = new mysqli('localhost', 'lntghmma_alireza', 'ALireza12380@@', 'lntghmma_alireza');
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

// تابع اجرای کوئری
function db_query($sql, $params = []) {
    global $db;
    $stmt = $db->prepare($sql);
    
    if (!empty($params)) {
        $types = '';
        $values = [];
        foreach ($params as $param) {
            if (is_int($param)) {
                $types .= 'i';
            } elseif (is_float($param)) {
                $types .= 'd';
            } else {
                $types .= 's';
            }
            $values[] = $param;
        }
        $stmt->bind_param($types, ...$values);
    }
    
    $stmt->execute();
    return $stmt;
}

// مقداردهی اولیه سشن برای موارد انتخابی
session_start();
if (!isset($_SESSION['selected_items'])) {
    $_SESSION['selected_items'] = [];
}

// توابع گزارش‌گیری
function generateExcelContent($transactions, $title, $filename) {
    global $db;
    
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'.xls"');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM
    
    $html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
        <style>
            table {border-collapse: collapse; width: 100%; direction: rtl; font-family: Tahoma;}
            th {background-color: #4CAF50; color: white; text-align: center; padding: 8px;}
            td {border: 1px solid #ddd; padding: 8px; text-align: right;}
            tr:nth-child(even) {background-color: #f2f2f2;}
            .positive {color: green;}
            .negative {color: red;}
        </style>
    </head>
    <body>
        <table>
            <tr><th colspan="10" style="font-size:18px;">'.$title.'</th></tr>
            <tr>
                <th>تاریخ</th>
                <th>نام مشتری</th>
                <th>شماره سند</th>
                <th>تکنسین</th>
                <th>مبلغ دستی</th>
                <th>برگشتی</th>
                <th>گارانتی</th>
                <th>شرح کامل تراکنش</th>
                <th>مبلغ</th>
                <th>نوع</th>
            </tr>';

    if (!empty($transactions)) {
        foreach (array_reverse($transactions) as $t) {
            // دریافت آیتم‌های تراکنش از دیتابیس
            $items = [];
            $stmt = db_query("SELECT s.name, ti.operation, ti.quantity, s.price 
                            FROM transaction_items ti
                            JOIN services s ON ti.service_id = s.id
                            WHERE ti.transaction_id = ?", [$t['id']]);
            $result = $stmt->get_result();
            
            while ($item = $result->fetch_assoc()) {
                $items[] = $item;
            }
            
            $html .= '<tr>
                <td>'.htmlspecialchars($t['date']).'</td>
                <td>'.htmlspecialchars($t['customer_name'] ?? '-').'</td>
                <td>'.htmlspecialchars($t['document_number'] ?? '-').'</td>
                <td>'.htmlspecialchars($t['technician'] ?? '-').'</td>
                <td>'.number_format($t['manual_amount']).'</td>
                <td>'.($t['is_return'] ? 'بله' : 'خیر').'</td>
                <td>'.($t['is_warranty'] ? 'بله' : 'خیر').'</td>
                <td>';
            
            foreach ($items as $item) {
                $html .= htmlspecialchars($item['name'].' ('.$item['operation'].$item['quantity'].' - '.number_format($item['price']).' تومان)').'، ';
            }
            
            if ($t['manual_amount'] > 0) {
                $html .= htmlspecialchars('مبلغ دستی: '.($t['manual_operation'] ?? '+').number_format($t['manual_amount']).' تومان').'، ';
            }
            
            $html .= '</td>
                <td class="'.($t['amount'] >= 0 ? 'positive' : 'negative').'">'.number_format(abs($t['amount'])).'</td>
                <td>'.$t['type'].'</td>
            </tr>';
        }
    } else {
        $html .= '<tr><td colspan="10" style="text-align:center;">هیچ تراکنشی وجود ندارد</td></tr>';
    }
    
    $html .= '</table></body></html>';
    echo $html;
    exit;
}

// پردازش فرم‌ها
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // افزودن خدمت جدید
    if (isset($_POST['add_service'])) {
        $name = trim($_POST['new_service_name']);
        $price = (float)$_POST['new_service_price'];
        
        if (!empty($name) && $price > 0) {
            db_query("INSERT INTO services (name, price) VALUES (?, ?)", [$name, $price]);
        }
    } 
    
    // حذف خدمت
    elseif (isset($_POST['delete_service'])) {
        $service_id = (int)$_POST['service_id'];
        db_query("DELETE FROM services WHERE id = ?", [$service_id]);
    }
    
    // افزودن به لیست انتخابی
    elseif (isset($_POST['add_to_selected'])) {
        $service_id = (int)$_POST['service_id'];
        $operation = $_POST['operation'];
        
        $stmt = db_query("SELECT * FROM services WHERE id = ?", [$service_id]);
        $service = $stmt->get_result()->fetch_assoc();
        
        if ($service) {
            $_SESSION['selected_items'][] = [
                'service_id' => $service_id,
                'name' => $service['name'],
                'price' => $service['price'],
                'operation' => $operation,
                'quantity' => 1
            ];
        }
    }
    
    // حذف از لیست انتخابی
    elseif (isset($_POST['remove_selected'])) {
        $index = (int)$_POST['item_index'];
        if (isset($_SESSION['selected_items'][$index])) {
            array_splice($_SESSION['selected_items'], $index, 1);
        }
    }
    // ثبت تراکنش
    elseif (isset($_POST['submit_transaction'])) {
        if (!empty($_SESSION['selected_items'])) {
            $amount = 0;
            
            // محاسبه مبلغ
            foreach ($_SESSION['selected_items'] as $item) {
                $item_amount = $item['price'] * $item['quantity'];
                $amount += ($item['operation'] === '+' ? $item_amount : -$item_amount);
            }
            
            // اضافه کردن مبلغ دستی
            $manual_amount = (float)($_POST['manual_amount'] ?? 0);
            if ($manual_amount > 0) {
                $manual_op = $_POST['manual_operation'] ?? '+'; // مقدار پیش‌فرض اضافه شد
                $amount += ($manual_op === '+' ? $manual_amount : -$manual_amount);
            }
            
            // ثبت تراکنش
            db_query("INSERT INTO transactions (date, customer_name, document_number, technician, manual_amount, manual_operation, is_return, is_warranty, amount, type) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", 
                     [date('Y-m-d H:i:s'), $_POST['customer_name'], $_POST['document_number'], $_POST['technician'], 
                      $manual_amount, $manual_op, isset($_POST['is_return']) ? 1 : 0, isset($_POST['is_warranty']) ? 1 : 0, 
                      $amount, ($amount >= 0 ? 'افزایش' : 'کاهش')]);
            
            $transaction_id = $db->insert_id;
            
            // ثبت آیتم‌های تراکنش
            foreach ($_SESSION['selected_items'] as $item) {
                db_query("INSERT INTO transaction_items (transaction_id, service_id, operation, quantity) VALUES (?, ?, ?, ?)", 
                         [$transaction_id, $item['service_id'], $item['operation'], $item['quantity']]);
            }
            
            // پاک کردن لیست انتخابی
            $_SESSION['selected_items'] = [];
        }
    }
    
    // حذف تراکنش
    elseif (isset($_POST['delete_transaction'])) {
        $index = (int)$_POST['transaction_index'];
        
        $stmt = db_query("SELECT * FROM transactions ORDER BY date ASC LIMIT 1 OFFSET ?", [$index]);
        if ($transaction = $stmt->get_result()->fetch_assoc()) {
            db_query("DELETE FROM transactions WHERE id = ?", [$transaction['id']]);
        }
    }
    
    // انتقال به گزارش کلی
    elseif (isset($_POST['transfer_to_general_report'])) {
        $stmt = db_query("SELECT id FROM transactions WHERE id NOT IN (SELECT transaction_id FROM general_report)");
        $result = $stmt->get_result();
        
        while ($transaction = $result->fetch_assoc()) {
            db_query("INSERT INTO general_report (transaction_id) VALUES (?)", [$transaction['id']]);
        }
    }
    
    // حذف از گزارش کلی
    elseif (isset($_POST['delete_general_transaction'])) {
        $index = (int)$_POST['transaction_index'];
        
        $stmt = db_query("SELECT gr.id FROM general_report gr JOIN transactions t ON gr.transaction_id = t.id ORDER BY t.date ASC LIMIT 1 OFFSET ?", [$index]);
        if ($report = $stmt->get_result()->fetch_assoc()) {
            db_query("DELETE FROM general_report WHERE id = ?", [$report['id']]);
        }
    }
    
    // تولید گزارش Excel
    elseif (isset($_POST['generate_excel'])) {
        $transactions = [];
        $stmt = db_query("SELECT * FROM transactions WHERE id NOT IN (SELECT transaction_id FROM general_report) ORDER BY date ASC");
        $result = $stmt->get_result();
        
        while ($t = $result->fetch_assoc()) {
            $transactions[] = $t;
        }
        
        generateExcelContent($transactions, 'گزارش نهایی تراکنش‌ها', 'final_report');
    }
    
    elseif (isset($_POST['generate_general_excel'])) {
        $transactions = [];
        $stmt = db_query("SELECT t.* FROM transactions t JOIN general_report gr ON t.id = gr.transaction_id ORDER BY t.date ASC");
        $result = $stmt->get_result();
        
        while ($t = $result->fetch_assoc()) {
            $transactions[] = $t;
        }
        
        generateExcelContent($transactions, 'گزارش کلی تراکنش‌ها', 'general_report');
    }
}

// اعمال فیلترها
$filter_technician = $_GET['technician'] ?? '';
$filter_from = $_GET['from_date'] ?? '';
$filter_to = $_GET['to_date'] ?? '';
$search_term = $_GET['search'] ?? '';

// محاسبه موجودی
$balance_stmt = db_query("
    SELECT (
        SELECT COALESCE(SUM(CASE WHEN type = 'افزایش' THEN amount ELSE 0 END), 0) FROM transactions 
        WHERE id NOT IN (SELECT transaction_id FROM general_report)
    ) - (
        SELECT COALESCE(SUM(CASE WHEN type = 'کاهش' THEN ABS(amount) ELSE 0 END), 0) FROM transactions 
        WHERE id NOT IN (SELECT transaction_id FROM general_report)
    ) AS balance
");
$balance = $balance_stmt->get_result()->fetch_assoc()['balance'];
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سیستم حساب‌کمال تکنسین‌ها</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;700&display=swap');
        body { font-family: 'Vazirmatn', sans-serif; }
        .transaction-item:hover { background-color: #f3f4f6; }
        .positive { color: #10b981; }
        .negative { color: #ef4444; }
        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="container mx-auto px-4 py-8">
        <div class="bg-white rounded-lg shadow-lg overflow-hidden">
            <!-- Header -->
            <div class="bg-blue-600 px-6 py-4">
                <h1 class="text-2xl font-bold text-white">سیستم حساب‌کمال تکنسین‌ها</h1>
                <p class="text-blue-100">ثبت خدمات و لوازم مصرفی با علامت + و -</p>
            </div>

            <!-- Filters -->
            <div class="bg-gray-100 px-6 py-4">
                <form method="get" class="flex flex-wrap gap-4 items-end">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">تکنسین:</label>
                        <select name="technician" class="border border-gray-300 rounded-md px-4 py-2">
                            <option value="">همه</option>
                            <option value="رضا" <?= $filter_technician === 'رضا' ? 'selected' : '' ?>>رضا</option>
                            <option value="حسین" <?= $filter_technician === 'حسین' ? 'selected' : '' ?>>حسین</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">از تاریخ:</label>
                        <input type="date" name="from_date" class="border border-gray-300 rounded-md px-4 py-2" 
                               value="<?= htmlspecialchars($filter_from) ?>">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">تا تاریخ:</label>
                        <input type="date" name="to_date" class="border border-gray-300 rounded-md px-4 py-2" 
                               value="<?= htmlspecialchars($filter_to) ?>">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">جستجو:</label>
                        <input type="text" name="search" placeholder="جستجو در خدمات..." 
                               class="border border-gray-300 rounded-md px-4 py-2" 
                               value="<?= htmlspecialchars($search_term) ?>">
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" name="filter" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">فیلتر</button>
                        <a href="?" class="bg-gray-300 hover:bg-gray-400 text-gray-800 px-4 py-2 rounded-lg">حذف فیلتر</a>
                    </div>
                </form>

                <div class="flex gap-4 mt-4">
                    <form method="post">
                        <button type="submit" name="generate_excel" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg">
                            دانلود Excel گزارش نهایی
                        </button>
                    </form>
                    <form method="post">
                        <button type="submit" name="generate_general_excel" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">
                            دانلود Excel گزارش کلی
                        </button>
                    </form>
                </div>
            </div>

            <!-- Main Content -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 p-6">
                <!-- Add Service Section -->
                <div class="md:col-span-2 bg-gray-50 p-4 rounded-lg border border-gray-200 mb-4">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">افزودن خدمت/محصول جدید</h2>
                    <form method="post" class="flex flex-col space-y-4">
                        <input name="new_service_name" type="text" placeholder="نام خدمت/محصول" class="border border-gray-300 rounded-md px-4 py-2 w-full" required>
                        <input name="new_service_price" type="number" placeholder="قیمت (تومان)" class="border border-gray-300 rounded-md px-4 py-2 w-full" required min="1000">
                        <button name="add_service" type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">افزودن</button>
                    </form>
                </div>
                