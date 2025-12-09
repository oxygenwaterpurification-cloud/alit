<?php
session_start();

// تنظیمات سشن سالانه - تاریخ آخرین بازنشانی
$currentYear = date('Y');
if (!isset($_SESSION['last_reset_year']) || $_SESSION['last_reset_year'] != $currentYear) {
    session_unset();
    $_SESSION['last_reset_year'] = $currentYear;
    
    // مقداردهی اولیه متغیرهای سشن با لیست خالی از خدمات
    $_SESSION['services'] = [];
    $_SESSION['transactions'] = [];
    $_SESSION['general_report'] = [];
    $_SESSION['selected_items'] = [];
    $_SESSION['warranty_items'] = [];
    $_SESSION['return_items'] = [];
    $_SESSION['balance'] = 0;
}

// مقداردهی اولیه متغیرهای سشن اگر وجود ندارند
$_SESSION['services'] = $_SESSION['services'] ?? [];
$_SESSION['transactions'] = $_SESSION['transactions'] ?? [];
$_SESSION['general_report'] = $_SESSION['general_report'] ?? [];
$_SESSION['selected_items'] = $_SESSION['selected_items'] ?? [];
$_SESSION['warranty_items'] = $_SESSION['warranty_items'] ?? [];
$_SESSION['return_items'] = $_SESSION['return_items'] ?? [];
$_SESSION['balance'] = $_SESSION['balance'] ?? 0;
$_SESSION['selected_technician'] = $_SESSION['selected_technician'] ?? '';

// توابع گزارش‌گیری
function generateExcelContent($transactions, $title, $filename) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'.xls"');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM
    
    $html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
        <style>
            table {border-collapse: collapse; width: 100%; direction: rtl; font-family: Tahoma; font-size: 14px;}
            th {background-color: #4CAF50; color: white; text-align: center; padding: 8px; border: 1px solid #000;}
            td {border: 1px solid #000; padding: 8px; text-align: right;}
            tr:nth-child(even) {background-color: #f2f2f2;}
            .positive {color: green; font-weight: bold;}
            .negative {color: red; font-weight: bold;}
            .note-item {background-color: #fffde7;}
        </style>
    </head>
    <body>
        <table>
            <tr><th colspan="10" style="font-size:18px; background-color: #2196F3; color: white;">'.$title.'</th></tr>
            <tr>
                <th>تاریخ</th>
                <th>نام مشتری</th>
                <th>شماره سند</th>
                <th>تکنسین</th>
                <th>مبلغ دستی</th>
                <th>توضیحات مبلغ دستی</th>
                <th>شرح کامل تراکنش</th>
                <th>یادداشت‌ها</th>
                <th>مبلغ</th>
                <th>نوع</th>
            </tr>';

    if (!empty($transactions)) {
        foreach (array_reverse($transactions) as $t) {
            $html .= '<tr>';
            $html .= '<td>'.htmlspecialchars($t['date']).'</td>';
            $html .= '<td>'.htmlspecialchars($t['customer_name'] ?? '-').'</td>';
            $html .= '<td>'.htmlspecialchars($t['document_number'] ?? '-').'</td>';
            $html .= '<td>'.htmlspecialchars($t['technician'] ?? '-').'</td>';
            $html .= '<td>'.number_format($t['manual_amount']).'</td>';
            $html .= '<td>'.htmlspecialchars($t['manual_description'] ?? '-').'</td>';
            $html .= '<td>';
            
            // نمایش اقلام عادی
            foreach ($t['items'] as $item) {
                $html .= htmlspecialchars($item['name'].' ('.$item['operation'].$item['quantity'].' - '.number_format($item['price']).' تومان)').'، ';
            }
            
            $html .= '</td>';
            
            // نمایش یادداشت‌ها (اقلام گارانتی و برگشتی)
            $html .= '<td class="note-item">';
            
            // نمایش اقلام گارانتی
            if (!empty($t['warranty_items'])) {
                $html .= '<strong>خدمات گارانتی:</strong> ';
                foreach ($t['warranty_items'] as $item) {
                    $html .= htmlspecialchars($item['name'].' ('.$item['quantity'].')').'، ';
                }
                $html .= '<br>';
            }
            
            // نمایش اقلام برگشتی
            if (!empty($t['return_items'])) {
                $html .= '<strong>خدمات برگشتی:</strong> ';
                foreach ($t['return_items'] as $item) {
                    $html .= htmlspecialchars($item['name'].' ('.$item['quantity'].')').'، ';
                }
            }
            
            if (empty($t['warranty_items']) && empty($t['return_items'])) {
                $html .= '-';
            }
            
            $html .= '</td>';
            
            $html .= '<td class="'.($t['amount'] >= 0 ? 'positive' : 'negative').'">'.number_format(abs($t['amount'])).'</td>';
            $html .= '<td>'.$t['type'].'</td>';
            $html .= '</tr>';
        }
    } else {
        $html .= '<tr><td colspan="10" style="text-align:center;">هیچ تراکنشی وجود ندارد</td></tr>';
    }
    
    // نمایش موجودی
    $html .= '<tr><td colspan="8" style="text-align:right; font-weight:bold;">موجودی فعلی:</td><td colspan="2" class="'.($_SESSION['balance'] >= 0 ? 'positive' : 'negative').'" style="font-weight:bold;">'.number_format($_SESSION['balance']).' تومان</td></tr>';
    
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
            $new_id = count($_SESSION['services']) + 1;
            $_SESSION['services'][] = ['id' => $new_id, 'name' => $name, 'price' => $price];
        }
    } 
    
    // حذف خدمت
    elseif (isset($_POST['delete_service'])) {
        $service_id = (int)$_POST['service_id'];
        $_SESSION['services'] = array_filter($_SESSION['services'], function($s) use ($service_id) {
            return $s['id'] !== $service_id;
        });
    }
    
    // افزودن به لیست انتخابی
    elseif (isset($_POST['add_to_selected'])) {
        $service_id = (int)$_POST['service_id'];
        $operation = $_POST['operation'];
        
        foreach ($_SESSION['services'] as $s) {
            if ($s['id'] === $service_id) {
                $_SESSION['selected_items'][] = [
                    'service_id' => $service_id,
                    'name' => $s['name'],
                    'price' => $s['price'],
                    'operation' => $operation,
                    'quantity' => 1
                ];
                break;
            }
        }
    }
    
    // حذف از لیست انتخابی
    elseif (isset($_POST['remove_selected'])) {
        $index = (int)$_POST['item_index'];
        if (isset($_SESSION['selected_items'][$index])) {
            array_splice($_SESSION['selected_items'], $index, 1);
        }
    }
    
    // به‌روزرسانی قیمت آیتم در لیست انتخابی
    elseif (isset($_POST['update_item_price'])) {
        $index = (int)$_POST['item_index'];
        $new_price = (float)$_POST['new_price'];
        
        if (isset($_SESSION['selected_items'][$index]) && $new_price > 0) {
            $_SESSION['selected_items'][$index]['price'] = $new_price;
        }
    }
    
    // به‌روزرسانی تعداد آیتم در لیست انتخابی
    elseif (isset($_POST['update_item_quantity'])) {
        $index = (int)$_POST['item_index'];
        $new_quantity = (int)$_POST['new_quantity'];
        
        if (isset($_SESSION['selected_items'][$index]) && $new_quantity > 0) {
            $_SESSION['selected_items'][$index]['quantity'] = $new_quantity;
        }
    }
    
    // حذف از لیست گارانتی
    elseif (isset($_POST['remove_warranty'])) {
        $index = (int)$_POST['item_index'];
        if (isset($_SESSION['warranty_items'][$index])) {
            array_splice($_SESSION['warranty_items'], $index, 1);
        }
    }
    
    // حذف از لیست برگشتی
    elseif (isset($_POST['remove_return'])) {
        $index = (int)$_POST['item_index'];
        if (isset($_SESSION['return_items'][$index])) {
            array_splice($_SESSION['return_items'], $index, 1);
        }
    }
    
    // ثبت تراکنش
    elseif (isset($_POST['submit_transaction'])) {
        if (!empty($_SESSION['selected_items'])) {
            $amount = 0;
            
            // محاسبه مبلغ اقلام عادی (فقط این موارد در محاسبه مالی تاثیر دارند)
            foreach ($_SESSION['selected_items'] as $item) {
                $item_amount = $item['price'] * $item['quantity'];
                $amount += ($item['operation'] === '+' ? $item_amount : -$item_amount);
            }
            
            // اضافه کردن مبلغ دستی
            $manual_amount = (float)($_POST['manual_amount'] ?? 0);
            $manual_description = '';
            
            if ($manual_amount > 0) {
                $manual_op = $_POST['manual_operation'] ?? '+';
                $manual_description = trim($_POST['manual_description'] ?? '');
                
                if (empty($manual_description)) {
                    die('لطفاً توضیحات مبلغ دستی را وارد کنید');
                }
                
                $amount += ($manual_op === '+' ? $manual_amount : -$manual_amount);
            }
            
            // ثبت تراکنش
            $_SESSION['transactions'][] = [
                'date' => date('Y-m-d H:i:s'),
                'customer_name' => trim($_POST['customer_name'] ?? ''),
                'document_number' => trim($_POST['document_number'] ?? ''),
                'technician' => $_SESSION['selected_technician'] = trim($_POST['technician'] ?? ''),
                'manual_amount' => $manual_amount,
                'manual_operation' => $_POST['manual_operation'] ?? '+',
                'manual_description' => $manual_description,
                'amount' => $amount,
                'type' => $amount >= 0 ? 'افزایش' : 'کاهش',
                'items' => $_SESSION['selected_items'],
                'warranty_items' => $_SESSION['warranty_items'],
                'return_items' => $_SESSION['return_items']
            ];
            
            // بروزرسانی موجودی
            $_SESSION['balance'] += $amount;
            
            // پاک کردن لیست‌های انتخابی
            $_SESSION['selected_items'] = [];
            $_SESSION['warranty_items'] = [];
            $_SESSION['return_items'] = [];
        }
    }
    
    // حذف تراکنش
    elseif (isset($_POST['delete_transaction'])) {
        $index = (int)$_POST['transaction_index'];
        if (isset($_SESSION['transactions'][$index])) {
            $_SESSION['balance'] -= $_SESSION['transactions'][$index]['amount'];
            array_splice($_SESSION['transactions'], $index, 1);
        }
    }
    
    // انتقال به گزارش کلی
    elseif (isset($_POST['transfer_to_general_report'])) {
        $_SESSION['general_report'] = array_merge($_SESSION['general_report'], $_SESSION['transactions']);
        $_SESSION['transactions'] = [];
        $_SESSION['balance'] = 0;
    }
    
    // حذف از گزارش کلی
    elseif (isset($_POST['delete_general_transaction'])) {
        $index = (int)$_POST['transaction_index'];
        if (isset($_SESSION['general_report'][$index])) {
            array_splice($_SESSION['general_report'], $index, 1);
        }
    }
    
    // تولید گزارش Excel
    elseif (isset($_POST['generate_excel'])) {
        generateExcelContent($_SESSION['transactions'], 'گزارش نهایی تراکنش‌ها', 'final_report');
    }
    
    elseif (isset($_POST['generate_general_excel'])) {
        generateExcelContent($_SESSION['general_report'], 'گزارش کلی تراکنش‌ها', 'general_report');
    }
    
    // افزودن به لیست گارانتی (یادداشت)
    elseif (isset($_POST['add_to_warranty'])) {
        $service_ids = $_POST['warranty_services'] ?? [];
        foreach ($service_ids as $service_id) {
            foreach ($_SESSION['services'] as $s) {
                if ($s['id'] == $service_id) {
                    $_SESSION['warranty_items'][] = [
                        'service_id' => $s['id'],
                        'name' => $s['name'],
                        'quantity' => 1
                    ];
                    break;
                }
            }
        }
    }
    
    // افزودن به لیست برگشتی (یادداشت)
    elseif (isset($_POST['add_to_return'])) {
        $service_ids = $_POST['return_services'] ?? [];
        foreach ($service_ids as $service_id) {
            foreach ($_SESSION['services'] as $s) {
                if ($s['id'] == $service_id) {
                    $_SESSION['return_items'][] = [
                        'service_id' => $s['id'],
                        'name' => $s['name'],
                        'quantity' => 1
                    ];
                    break;
                }
            }
        }
    }
}

// اعمال فیلترها
$filter_technician = $_SESSION['selected_technician'] ?? ($_GET['technician'] ?? '');
$filter_from = $_GET['from_date'] ?? '';
$filter_to = $_GET['to_date'] ?? '';
$search_term = $_GET['search'] ?? '';

$filtered_transactions = array_filter($_SESSION['transactions'], function($t) use ($filter_technician, $filter_from, $filter_to, $search_term) {
    $date_match = empty($filter_from) || (substr($t['date'], 0, 10) >= $filter_from);
    $date_match = $date_match && (empty($filter_to) || (substr($t['date'], 0, 10) <= $filter_to));
    $tech_match = empty($filter_technician) || ($t['technician'] === $filter_technician);
    
    $search_match = true;
    if (!empty($search_term)) {
        $search_match = false;
        
        // جستجو در اقلام عادی
        foreach ($t['items'] as $item) {
            if (stripos($item['name'], $search_term) !== false) {
                $search_match = true;
                break;
            }
        }
        
        // جستجو در یادداشت‌های گارانتی
        if (!$search_match && !empty($t['warranty_items'])) {
            foreach ($t['warranty_items'] as $item) {
                if (stripos($item['name'], $search_term) !== false) {
                    $search_match = true;
                    break;
                }
            }
        }
        
        // جستجو در یادداشت‌های برگشتی
        if (!$search_match && !empty($t['return_items'])) {
            foreach ($t['return_items'] as $item) {
                if (stripos($item['name'], $search_term) !== false) {
                    $search_match = true;
                    break;
                }
            }
        }
    }
    
    return $date_match && $tech_match && $search_match;
});

$filtered_general_report = array_filter($_SESSION['general_report'], function($t) use ($filter_technician, $filter_from, $filter_to, $search_term) {
    $date_match = empty($filter_from) || (substr($t['date'], 0, 10) >= $filter_from);
    $date_match = $date_match && (empty($filter_to) || (substr($t['date'], 0, 10) <= $filter_to));
    $tech_match = empty($filter_technician) || ($t['technician'] === $filter_technician);
    
    $search_match = true;
    if (!empty($search_term)) {
        $search_match = false;
        
        // جستجو در اقلام عادی
        foreach ($t['items'] as $item) {
            if (stripos($item['name'], $search_term) !== false) {
                $search_match = true;
                break;
            }
        }
        
        // جستجو در یادداشت‌های گارانتی
        if (!$search_match && !empty($t['warranty_items'])) {
            foreach ($t['warranty_items'] as $item) {
                if (stripos($item['name'], $search_term) !== false) {
                    $search_match = true;
                    break;
                }
            }
        }
        
        // جستجو در یادداشت‌های برگشتی
        if (!$search_match && !empty($t['return_items'])) {
            foreach ($t['return_items'] as $item) {
                if (stripos($item['name'], $search_term) !== false) {
                    $search_match = true;
                    break;
                }
            }
        }
    }
    
    return $date_match && $tech_match && $search_match;
});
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
        .warranty-item { background-color: #fffde7; }
        .return-item { background-color: #ffebee; }
        .note-item { background-color: #f0fdf4; }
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
                               value="<?= htmlspecialchars($search_term) ?>" oninput="this.form.submit()">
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

                <!-- Services List -->
                <div class="md:col-span-2 bg-gray-50 p-4 rounded-lg border border-gray-200">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">لیست خدمات و لوازم</h2>
                    <div class="relative mb-4">
                        <input type="text" id="live-search" placeholder="جستجوی زنده..." 
                               class="border border-gray-300 rounded-md px-4 py-2 w-full pr-10"
                               onkeyup="filterServices()">
                        <div class="absolute left-3 top-2 text-gray-500">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd" />
                            </svg>
                        </div>
                    </div>
                    <div class="overflow-auto max-h-96" id="services-container">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">نام خدمت/محصول</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">قیمت (تومان)</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عملیات</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200" id="services-list">
                                <?php foreach ($_SESSION['services'] as $service): ?>
                                <tr class="service-row hover:bg-gray-50">
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900"><?= htmlspecialchars($service['name']) ?></td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= number_format($service['price']) ?></td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                                        <form method="post" class="inline">
                                            <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                            <input type="hidden" name="operation" value="+">
                                            <button name="add_to_selected" type="submit" class="bg-green-100 text-green-800 px-2 py-1 rounded-md text-xs ml-2">+ افزودن</button>
                                        </form>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                            <input type="hidden" name="operation" value="-">
                                            <button name="add_to_selected" type="submit" class="bg-red-100 text-red-800 px-2 py-1 rounded-md text-xs">- کسر</button>
                                        </form>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                            <button name="delete_service" type="submit" class="bg-red-800 text-white px-2 py-1 rounded-md text-xs" onclick="return confirm('آیا مطمئن هستید؟')">حذف</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Transaction Form -->
                <div class="bg-gray-50 p-4 rounded-lg border border-gray-200">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">ثبت تراکنش جدید</h2>
                    
                    <!-- Selected Items -->
                    <div class="mb-4 space-y-2">
                        <?php if (empty($_SESSION['selected_items']) && empty($_SESSION['warranty_items']) && empty($_SESSION['return_items'])): ?>
                            <p class="text-gray-500 text-center py-4">هیچ آیتمی انتخاب نشده است</p>
                        <?php else: ?>
                            <!-- نمایش اقلام عادی -->
                            <?php foreach ($_SESSION['selected_items'] as $index => $item): ?>
                            <div class="flex flex-col p-2 bg-white rounded border border-gray-200">
                                <div class="flex justify-between items-center">
                                    <div>
                                        <span class="font-medium"><?= htmlspecialchars($item['name']) ?></span>
                                    </div>
                                    <div class="flex items-center">
                                        <span class="<?= $item['operation'] === '+' ? 'positive' : 'negative' ?> font-bold mx-2">
                                            <?= $item['operation'] ?>
                                        </span>
                                        <form method="post" style="display: inline;">
                                            <input type="hidden" name="item_index" value="<?= $index ?>">
                                            <button type="submit" name="remove_selected" class="text-red-500 hover:text-red-700">
                                                حذف
                                            </button>
                                        </form>
                                    </div>
                                </div>
                                <div class="flex justify-between items-center mt-2">
                                    <!-- ویرایش قیمت -->
                                    <form method="post" class="flex items-center">
                                        <input type="hidden" name="item_index" value="<?= $index ?>">
                                        <label class="text-sm text-gray-600 ml-1">قیمت:</label>
                                        <input type="number" name="new_price" value="<?= $item['price'] ?>" 
                                               class="border border-gray-300 rounded px-2 py-1 w-24 text-sm" min="1">
                                        <button type="submit" name="update_item_price" class="bg-blue-100 text-blue-700 px-2 py-1 rounded text-xs mr-1">
                                            ویرایش
                                        </button>
                                    </form>
                                    
                                    <!-- ویرایش تعداد -->
                                    <form method="post" class="flex items-center">
                                        <input type="hidden" name="item_index" value="<?= $index ?>">
                                        <label class="text-sm text-gray-600 ml-1">تعداد:</label>
                                        <input type="number" name="new_quantity" value="<?= $item['quantity'] ?>" 
                                               class="border border-gray-300 rounded px-2 py-1 w-16 text-sm" min="1">
                                        <button type="submit" name="update_item_quantity" class="bg-blue-100 text-blue-700 px-2 py-1 rounded text-xs mr-1">
                                            ویرایش
                                        </button>
                                    </form>
                                </div>
                                <div class="text-xs text-gray-500 mt-1">
                                    مبلغ کل: <?= number_format($item['price'] * $item['quantity']) ?> تومان
                                </div>
                            </div>
                            <?php endforeach; ?>
                            
                            <!-- نمایش یادداشت‌های گارانتی -->
                            <?php foreach ($_SESSION['warranty_items'] as $index => $item): ?>
                            <div class="flex justify-between items-center p-2 bg-white rounded border border-gray-200 warranty-item">
                                <div class="text-yellow-800">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 inline mr-1" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2h-1V9z" clip-rule="evenodd" />
                                    </svg>
                                    <span class="font-medium"><?= htmlspecialchars($item['name']) ?></span>
                                    <span class="text-sm text-yellow-600 mr-2">(یادداشت گارانتی)</span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-yellow-700"><?= $item['quantity'] ?></span>
                                    <form method="post" style="display: inline;">
                                        <input type="hidden" name="item_index" value="<?= $index ?>">
                                        <button type="submit" name="remove_warranty" class="text-red-500 hover:text-red-700 ml-2">
                                            حذف
                                        </button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            
                            <!-- نمایش یادداشت‌های برگشتی -->
                            <?php foreach ($_SESSION['return_items'] as $index => $item): ?>
                            <div class="flex justify-between items-center p-2 bg-white rounded border border-gray-200 return-item">
                                <div class="text-red-800">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 inline mr-1" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                                    </svg>
                                    <span class="font-medium"><?= htmlspecialchars($item['name']) ?></span>
                                    <span class="text-sm text-red-600 mr-2">(یادداشت برگشتی)</span>
                                </div>
                                <div class="flex items-center">
                                    <span class="text-red-700"><?= $item['quantity'] ?></span>
                                    <form method="post" style="display: inline;">
                                        <input type="hidden" name="item_index" value="<?= $index ?>">
                                        <button type="submit" name="remove_return" class="text-red-500 hover:text-red-700 ml-2">
                                            حذف
                                        </button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($_SESSION['selected_items']) || !empty($_SESSION['warranty_items']) || !empty($_SESSION['return_items'])): ?>
                    <!-- Excel Buttons -->
                    <div class="mb-4">
                        <form method="post" class="mb-2">
                            <button name="generate_excel" type="submit" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg w-full">
                                ذخیره به گزارش نهایی
                            </button>
                        </form>
                        <form method="post">
                            <button name="generate_general_excel" type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg w-full">
                                ذخیره به گزارش کلی
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>

                    <!-- Transaction Details -->
                    <form method="post">
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700">نام مشتری (اختیاری):</label>
                            <input name="customer_name" type="text" class="border border-gray-300 rounded-md px-4 py-2 w-full">
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700">شماره سند (اختیاری):</label>
                            <input name="document_number" type="text" class="border border-gray-300 rounded-md px-4 py-2 w-full">
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700">تکنسین:</label>
                            <select name="technician" class="border border-gray-300 rounded-md px-4 py-2 w-full">
                                <option value="رضا" <?= ($_SESSION['selected_technician'] ?? '') === 'رضا' ? 'selected' : '' ?>>رضا</option>
                                <option value="حسین" <?= ($_SESSION['selected_technician'] ?? '') === 'حسین' ? 'selected' : '' ?>>حسین</option>
                            </select>
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700">مبلغ دستی:</label>
                            <input type="number" name="manual_amount" placeholder="مبلغ" min="0" class="border border-gray-300 rounded-md px-4 py-2 w-full">
                            <select name="manual_operation" class="border border-gray-300 rounded-md px-4 py-2 w-full mt-2">
                                <option value="+">+ (افزایش)</option>
                                <option value="-">- (کاهش)</option>
                            </select>
                            <label class="block text-sm font-medium text-gray-700 mt-2">توضیحات مبلغ دستی:</label>
                            <textarea name="manual_description" class="border border-gray-300 rounded-md px-4 py-2 w-full" 
                                placeholder="علت تغییر مبلغ دستی را شرح دهید"></textarea>
                        </div>
                        <div class="mb-4">
                            <button type="button" onclick="openModal('warranty')" class="bg-yellow-100 hover:bg-yellow-200 text-yellow-800 px-4 py-2 rounded-lg w-full mb-2">
                                افزودن یادداشت گارانتی
                            </button>
                            <button type="button" onclick="openModal('return')" class="bg-red-100 hover:bg-red-200 text-red-800 px-4 py-2 rounded-lg w-full">
                                افزودن یادداشت برگشتی
                            </button>
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700">توضیحات:</label>
                            <textarea name="description" class="border border-gray-300 rounded-md px-4 py-2 w-full"></textarea>
                        </div>
                        <div class="flex justify-between mt-6">
                            <button name="submit_transaction" type="submit" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg" 
                                <?= empty($_SESSION['selected_items']) ? 'disabled' : '' ?>>
                                ثبت تراکنش
                            </button>
                            <button name="clear_selection" type="submit" class="bg-gray-200 hover:bg-gray-300 text-gray-800 px-4 py-2 rounded-lg" 
                                <?= (empty($_SESSION['selected_items']) && empty($_SESSION['warranty_items']) && empty($_SESSION['return_items'])) ? 'disabled' : '' ?>>
                                پاک کردن
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Final Report -->
            <div class="px-6 pb-6">
                <div class="bg-white border border-gray-200 rounded-lg p-4">
                    <div class="flex justify-between items-center mb-4">
                        <h2 class="text-xl font-semibold text-gray-800">گزارش حساب نهایی</h2>
                        <div class="text-lg font-medium">
                            موجودی: 
                            <span class="<?= $_SESSION['balance'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                <?= number_format($_SESSION['balance']) ?> تومان
                            </span>
                        </div>
                    </div>

                    <div class="overflow-auto max-h-96">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">تاریخ</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مشتری</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">تکنسین</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مبلغ دستی</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">توضیحات مبلغ</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">شرح کامل تراکنش</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">یادداشت‌ها</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مبلغ</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عملیات</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($filtered_transactions)): ?>
                                    <tr>
                                        <td colspan="10" class="px-4 py-3 text-center text-sm text-gray-500">هیچ تراکنشی وجود ندارد</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($filtered_transactions as $index => $t): ?>
                                    <tr class="transaction-item">
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= $t['date'] ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($t['customer_name'] ?: '-') ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($t['technician'] ?: '-') ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= number_format($t['manual_amount']) ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($t['manual_description'] ?? '-') ?></td>
                                        <td class="px-4 py-3 text-sm text-gray-500">
                                            <?php 
                                            $items_desc = [];
                                            foreach ($t['items'] as $item) {
                                                $items_desc[] = $item['name'].' ('.$item['operation'].$item['quantity'].' - '.number_format($item['price']).' تومان)';
                                            }
                                            
                                            echo implode('، ', $items_desc);
                                            ?>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-500 note-item">
                                            <?php if (!empty($t['warranty_items'])): ?>
                                                <div class="text-yellow-800 mb-1">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 inline mr-1" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2h-1V9z" clip-rule="evenodd" />
                                                    </svg>
                                                    <strong>خدمات گارانتی:</strong>
                                                    <?php
                                                    $warranty_desc = [];
                                                    foreach ($t['warranty_items'] as $item) {
                                                        $warranty_desc[] = $item['name'].' ('.$item['quantity'].')';
                                                    }
                                                    echo implode('، ', $warranty_desc);
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($t['return_items'])): ?>
                                                <div class="text-red-800">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 inline mr-1" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                                                    </svg>
                                                    <strong>خدمات برگشتی:</strong>
                                                    <?php
                                                    $return_desc = [];
                                                    foreach ($t['return_items'] as $item) {
                                                        $return_desc[] = $item['name'].' ('.$item['quantity'].')';
                                                    }
                                                    echo implode('، ', $return_desc);
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if (empty($t['warranty_items']) && empty($t['return_items'])): ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm <?= $t['amount'] >= 0 ? 'positive' : 'negative' ?>">
                                            <?= number_format(abs($t['amount'])) ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm">
                                            <form method="post">
                                                <input type="hidden" name="transaction_index" value="<?= $index ?>">
                                                <button name="delete_transaction" type="submit" class="text-red-600 hover:text-red-900">
                                                    حذف
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex justify-between mt-4 no-print">
                        <button type="button" onclick="window.print()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">
                            پرینت گزارش
                        </button>
                        <form method="post">
                            <button name="transfer_to_general_report" type="submit" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg" <?= empty($_SESSION['transactions']) ? 'disabled' : '' ?>>
                                انتقال به گزارش کلی
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- General Report -->
            <div class="px-6 pb-6">
                <div class="bg-white border border-gray-200 rounded-lg p-4">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">گزارش کلی تراکنش‌ها</h2>

                    <div class="overflow-auto max-h-96">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">تاریخ</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مشتری</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">تکنسین</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مبلغ دستی</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">توضیحات مبلغ</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">شرح کامل تراکنش</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">یادداشت‌ها</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مبلغ</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عملیات</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($filtered_general_report)): ?>
                                    <tr>
                                        <td colspan="10" class="px-4 py-3 text-center text-sm text-gray-500">هیچ تراکنشی در گزارش کلی وجود ندارد</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($filtered_general_report as $index => $t): ?>
                                    <tr class="transaction-item">
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= $t['date'] ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($t['customer_name'] ?: '-') ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($t['technician'] ?: '-') ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= number_format($t['manual_amount']) ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($t['manual_description'] ?? '-') ?></td>
                                        <td class="px-4 py-3 text-sm text-gray-500">
                                            <?php 
                                            $items_desc = [];
                                            foreach ($t['items'] as $item) {
                                                $items_desc[] = $item['name'].' ('.$item['operation'].$item['quantity'].' - '.number_format($item['price']).' تومان)';
                                            }
                                            echo implode('، ', $items_desc);
                                            ?>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-500 note-item">
                                            <?php if (!empty($t['warranty_items'])): ?>
                                                <div class="text-yellow-800 mb-1">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 inline mr-1" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2h-1V9z" clip-rule="evenodd" />
                                                    </svg>
                                                    <strong>خدمات گارانتی:</strong>
                                                    <?php
                                                    $warranty_desc = [];
                                                    foreach ($t['warranty_items'] as $item) {
                                                        $warranty_desc[] = $item['name'].' ('.$item['quantity'].')';
                                                    }
                                                    echo implode('، ', $warranty_desc);
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($t['return_items'])): ?>
                                                <div class="text-red-800">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 inline mr-1" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                                                    </svg>
                                                    <strong>خدمات برگشتی:</strong>
                                                    <?php
                                                    $return_desc = [];
                                                    foreach ($t['return_items'] as $item) {
                                                        $return_desc[] = $item['name'].' ('.$item['quantity'].')';
                                                    }
                                                    echo implode('، ', $return_desc);
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if (empty($t['warranty_items']) && empty($t['return_items'])): ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm <?= $t['amount'] >= 0 ? 'positive' : 'negative' ?>">
                                            <?= number_format(abs($t['amount'])) ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm">
                                            <form method="post">
                                                <input type="hidden" name="transaction_index" value="<?= $index ?>">
                                                <button name="delete_general_transaction" type="submit" class="text-red-600 hover:text-red-900">
                                                    حذف
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex justify-end mt-4 no-print">
                        <button type="button" onclick="window.print()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">
                            پرینت گزارش
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal for warranty/return notes -->
    <div id="items-modal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden">
        <div class="bg-white rounded-lg p-6 w-full max-w-2xl">
            <h3 class="text-xl font-semibold mb-4">انتخاب خدمات برای <span id="modal-type"></span></h3>
            <div class="max-h-96 overflow-y-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">انتخاب</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">نام خدمت/محصول</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200" id="modal-items-list">
                        <?php foreach ($_SESSION['services'] as $service): ?>
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                                <input type="checkbox" name="selected_services" value="<?= $service['id'] ?>" class="mr-2">
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900"><?= htmlspecialchars($service['name']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end mt-4">
                <button onclick="closeModal()" class="bg-gray-300 hover:bg-gray-400 text-gray-800 px-4 py-2 rounded-lg">بستن</button>
                <button onclick="confirmSelection()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg mr-2">تایید</button>
            </div>
        </div>
    </div>

    <script>
        // Live search functionality
        function filterServices() {
            const input = document.getElementById('live-search');
            const filter = input.value.toUpperCase();
            const rows = document.querySelectorAll('.service-row');
            
            rows.forEach(row => {
                const name = row.querySelector('td:first-child').textContent.toUpperCase();
                if (name.includes(filter)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        // Modal functions
        let currentModalType = '';
        
        function openModal(type) {
            currentModalType = type;
            document.getElementById('modal-type').textContent = type === 'warranty' ? 'یادداشت گارانتی' : 'یادداشت برگشتی';
            document.getElementById('items-modal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('items-modal').classList.add('hidden');
        }

        function confirmSelection() {
            const selected = [];
            document.querySelectorAll('input[name="selected_services"]:checked').forEach(checkbox => {
                selected.push(checkbox.value);
            });
            
            if (selected.length > 0) {
                // Create a hidden form and submit it
                const form = document.createElement('form');
                form.method = 'post';
                
                selected.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = currentModalType + '_services[]';
                    input.value = id;
                    form.appendChild(input);
                });
                
                const submitInput = document.createElement('input');
                submitInput.type = 'hidden';
                submitInput.name = 'add_to_' + currentModalType;
                submitInput.value = '1';
                form.appendChild(submitInput);
                
                document.body.appendChild(form);
                form.submit();
            } else {
                alert('لطفاً حداقل یک خدمت را انتخاب کنید');
            }
        }

        // Handle Enter key in search
        document.getElementById('live-search').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                this.form.submit();
            }
        });
    </script>
</body>
</html>