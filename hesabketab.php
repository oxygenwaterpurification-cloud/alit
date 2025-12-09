<?php
// Start the session
session_start();
// Initialize services and transactions if not set
if (!isset($_SESSION['services'])) {
    $_SESSION['services'] = [
        ['id' => 1, 'name' => 'تعویض روغن موتور', 'price' => 150000],
        ['id' => 2, 'name' => 'تعویض فیلتر هوا', 'price' => 50000],
        ['id' => 3, 'name' => 'سرویس کامل', 'price' => 300000],
        ['id' => 4, 'name' => 'لاستیک جدید', 'price' => 800000],
        ['id' => 5, 'name' => 'ترمیم رنگ', 'price' => 250000],
        ['id' => 6, 'name' => 'تعویض تسمه تایم', 'price' => 400000],
    ];
}
if (!isset($_SESSION['transactions'])) {
    $_SESSION['transactions'] = [];
}
if (!isset($_SESSION['selected_items'])) {
    $_SESSION['selected_items'] = [];
}
if (!isset($_SESSION['balance'])) {
    $_SESSION['balance'] = 0;
}
// Function to generate Excel content
function generateExcelContent($transactions, $balance) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="transaction_report.xls"');
    header('Cache-Control: max-age=0');
    
    echo "\xEF\xBB\xBF"; // UTF-8 BOM for Persian characters
    
    echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
        <style>
            table {border-collapse: collapse; width: 100%; direction: rtl; font-family: Tahoma;}
            th {background-color: #4CAF50; color: white; text-align: center;}
            td, th {border: 1px solid #ddd; padding: 8px; text-align: right;}
            tr:nth-child(even) {background-color: #f2f2f2;}
            .positive {color: #008000;}
            .negative {color: #FF0000;}
        </style>
    </head>
    <body>
        <table>
            <tr><th colspan="6" style="font-size:18px; text-align:center;">گزارش تراکنش‌ها</th></tr>
            <tr><td colspan="2">تاریخ تهیه گزارش:</td><td colspan="4">'.date('Y-m-d H:i:s').'</td></tr>
            <tr><td colspan="2">موجودی فعلی:</td><td colspan="4">'.number_format($balance).' تومان</td></tr>
            <tr>
                <th>تاریخ</th>
                <th>نام مشتری</th>
                <th>شماره سند</th>
                <th>شرح</th>
                <th>مبلغ (تومان)</th>
                <th>نوع</th>
            </tr>';
    
    if (empty($transactions)) {
        echo '<tr><td colspan="6" style="text-align:center;">هیچ تراکنشی یافت نشد</td></tr>';
    } else {
        foreach (array_reverse($transactions) as $transaction) {
            echo '<tr>
                <td>' . $transaction['date'] . '</td>
                <td>' . ($transaction['customer_name'] ? htmlspecialchars($transaction['customer_name']) : '-') . '</td>
                <td>' . ($transaction['document_number'] ? htmlspecialchars($transaction['document_number']) : '-') . '</td>
                <td>' . implode('، ', array_map(function($item) {
                        return $item['name'] . ' (' . ($item['operation'] === '+' ? '+' : '-') . $item['quantity'] . ')';
                    }, $transaction['items'])) . '</td>
                <td class="' . ($transaction['amount'] >= 0 ? 'positive' : 'negative') . '">' . number_format(abs($transaction['amount'])) . '</td>
                <td>' . $transaction['type'] . '</td>
            </tr>';
        }
    }
    
    echo '</table>
    </body>
    </html>';
    exit;
}

// Function to generate PDF content
function generatePDFContent($transactions, $balance) {
    require('fpdf/fpdf.php');
    
    class PDF extends FPDF {
        function Header() {
            $this->SetFont('DejaVu','B',15);
            $this->Cell(0,10,'گزارش تراکنش‌ها',0,1,'C');
            $this->SetFont('DejaVu','',12);
            $this->Cell(0,10,'تاریخ تهیه گزارش: ' . date('Y-m-d H:i:s'),0,1,'C');
            $this->Cell(0,10,'موجودی فعلی: ' . number_format($GLOBALS['balance']) . ' تومان',0,1,'C');
            $this->Ln(10);
        }
        
        function Footer() {
            $this->SetY(-15);
            $this->SetFont('DejaVu','I',8);
            $this->Cell(0,10,'صفحه '.$this->PageNo().'/{nb}',0,0,'C');
        }
    }

    $pdf = new PDF();
    $pdf->SetDirection('RTL');
    $pdf->AddFont('DejaVu','','DejaVuSansCondensed.ttf',true);
    $pdf->AddFont('DejaVu','B','DejaVuSansCondensed-Bold.ttf',true);
    $pdf->AliasNbPages();
    $pdf->AddPage();
    $pdf->SetFont('DejaVu','',12);
    
    // Column widths
    $w = array(40, 40, 30, 60, 30, 30);
    
    // Header
    $pdf->SetFont('DejaVu','B');
    $pdf->Cell($w[0],7,'تاریخ',1,0,'C');
    $pdf->Cell($w[1],7,'نام مشتری',1,0,'C');
    $pdf->Cell($w[2],7,'شماره سند',1,0,'C');
    $pdf->Cell($w[3],7,'شرح',1,0,'C');
    $pdf->Cell($w[4],7,'مبلغ',1,0,'C');
    $pdf->Cell($w[5],7,'نوع',1,0,'C');
    $pdf->Ln();
    
    // Data
    $pdf->SetFont('DejaVu','');
    if (empty($transactions)) {
        $pdf->Cell(array_sum($w),7,'هیچ تراکنشی یافت نشد','LRB',0,'C');
        $pdf->Ln();
    } else {
        foreach (array_reverse($transactions) as $transaction) {
            $pdf->Cell($w[0],7,$transaction['date'],'LR',0,'C');
            $pdf->Cell($w[1],7,$transaction['customer_name'] ?: '-','LR',0,'C');
            $pdf->Cell($w[2],7,$transaction['document_number'] ?: '-','LR',0,'C');
            
            $items = array_map(function($item) { 
                return $item['name'] . ' (' . ($item['operation'] === '+' ? '+' : '-') . $item['quantity'] . ')';
            }, $transaction['items']);
            
            $pdf->Cell($w[3],7,implode('، ', $items),'LR',0,'R');
            $pdf->Cell($w[4],7,number_format(abs($transaction['amount'])),'LR',0,'R');
            $pdf->Cell($w[5],7,$transaction['type'],'LR',0,'C');
            $pdf->Ln();
        }
        $pdf->Cell(array_sum($w),0,'','T');
    }
    
    $pdf->Output('transaction_report.pdf', 'D');
    exit;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_service'])) {
        // Add new service
        $name = trim($_POST['new_service_name']);
        $price = (float)$_POST['new_service_price'];
        
        if (!empty($name) && $price > 0) {
            $new_id = count($_SESSION['services']) + 1;
            $_SESSION['services'][] = ['id' => $new_id, 'name' => $name, 'price' => $price];
        }
    } 
    elseif (isset($_POST['add_to_selected'])) {
        // Add item to selected items
        $service_id = (int)$_POST['service_id'];
        $operation = $_POST['operation'];
        
        // Find the service
        $service = null;
        foreach ($_SESSION['services'] as $s) {
            if ($s['id'] == $service_id) {
                $service = $s;
                break;
            }
        }
        
        if ($service) {
            // Check if already selected with same operation
            $found = false;
// Calculate total amount
$transaction_amount = 0; // مقدار اولیه باید صفر باشد

foreach ($_SESSION['selected_items'] as $item) {
    $amount = $item['price'] * $item['quantity'];
    if ($item['operation'] === '+') {
        $transaction_amount += $amount;
    } else {
        $transaction_amount -= $amount;
    }
}

            
            if (!$found) {
                $_SESSION['selected_items'][] = [
                    'service_id' => $service_id,
                    'name' => $service['name'],
                    'price' => $service['price'],
                    'operation' => $operation,
                    'quantity' => 1
                ];
            }
        }
    }
    elseif (isset($_POST['remove_selected'])) {
        // Remove item from selected
        $index = (int)$_POST['item_index'];
        if (isset($_SESSION['selected_items'][$index])) {
            array_splice($_SESSION['selected_items'], $index, 1);
        }
    }
    elseif (isset($_POST['delete_service'])) {
        // Delete service
        $service_id = (int)$_POST['service_id'];
        $_SESSION['services'] = array_filter($_SESSION['services'], function($s) use ($service_id) {
            return $s['id'] != $service_id;
        });
    }
    elseif (isset($_POST['submit_transaction'])) {
        // Submit transaction
        if (!empty($_SESSION['selected_items'])) {
            $customer_name = trim($_POST['customer_name']);
            $document_number = trim($_POST['document_number']);
            $transaction_amount = 0;
            
            // Calculate total amount
            foreach ($_SESSION['selected_items'] as $item) {
                $item_total = $item['price'] * $item['quantity']; // Calculate total for the item
                $transaction_amount += ($item['operation'] === '+' ? $item_total : -$item_total); // Add or subtract based on operation
            }
            
            // Update balance
            $_SESSION['balance'] += $transaction_amount;
            
            // Add to transactions
            $_SESSION['transactions'][] = [
                'date' => date('Y-m-d H:i:s'),
                'customer_name' => $customer_name,
                'document_number' => $document_number,
                'amount' => $transaction_amount,
                'type' => $transaction_amount >= 0 ? 'افزایش' : 'کاهش',
                'items' => $_SESSION['selected_items']
            ];
            
            // Clear selected items
            $_SESSION['selected_items'] = [];
        }
    }
elseif (isset($_POST['delete_transaction'])) {
    // Delete transaction and update balance
    $index = (int)$_POST['transaction_index'];
    if (isset($_SESSION['transactions'][$index])) {
        // Subtract the transaction amount from balance
        $_SESSION['balance'] -= $_SESSION['transactions'][$index]['amount'];
        // Remove the transaction
        array_splice($_SESSION['transactions'], $index, 1);
    }
}
    elseif (isset($_POST['clear_selection'])) {
        // Clear selection
        $_SESSION['selected_items'] = [];
    }
    elseif (isset($_POST['generate_pdf'])) {
        // Generate PDF report
        generatePDFContent($_SESSION['transactions'], $_SESSION['balance']);
    }
    elseif (isset($_POST['generate_excel'])) {
        // Generate Excel report
        generateExcelContent($_SESSION['transactions'], $_SESSION['balance']);
    }
}

// Filter transactions based on date range if set
$display_transactions = $_SESSION['transactions'];
if (isset($_GET['filter']) && !empty($_GET['from_date']) && !empty($_GET['to_date'])) {
    $from_date = $_GET['from_date'];
    $to_date = $_GET['to_date'];
    
    $display_transactions = array_filter($display_transactions, function($t) use ($from_date, $to_date) {
        $transaction_date = substr($t['date'], 0, 10); // Extract just the date part
        return ($transaction_date >= $from_date && $transaction_date <= $to_date);
    });
}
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
        body {
            font-family: 'Vazirmatn', sans-serif;
        }
        .transaction-item:hover {
            background-color: #f3f4f6;
        }
        .positive {
            color: #10b981;
        }
        .negative {
            color: #ef4444;
        }
        @media print {
            body {
                -webkit-print-color-adjust: exact;
            }
            .no-print {
                display: none;
            }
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

            <!-- Date Filter Section -->
            <div class="bg-gray-100 px-6 py-4">
                <form method="get" class="flex flex-wrap items-end gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">از تاریخ:</label>
                        <input type="date" name="from_date" class="border border-gray-300 rounded-md px-4 py-2" 
                               value="<?= isset($_GET['from_date']) ? htmlspecialchars($_GET['from_date']) : '' ?>">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">تا تاریخ:</label>
                        <input type="date" name="to_date" class="border border-gray-300 rounded-md px-4 py-2" 
                               value="<?= isset($_GET['to_date']) ? htmlspecialchars($_GET['to_date']) : '' ?>">
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" name="filter" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">فیلتر</button>
                        <a href="?" class="bg-gray-300 hover:bg-gray-400 text-gray-800 px-4 py-2 rounded-lg">حذف فیلتر</a>
                    </div>
                </form>
                <div class="flex gap-4 mt-4">
                    <form method="post" class="flex-1">
                        <input type="hidden" name="from_date" value="<?= isset($_GET['from_date']) ? htmlspecialchars($_GET['from_date']) : '' ?>">
                        <input type="hidden" name="to_date" value="<?= isset($_GET['to_date']) ? htmlspecialchars($_GET['to_date']) : '' ?>">
                        <button type="submit" name="generate_pdf" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg flex items-center gap-2 w-full justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5 4v1h10V4a1 1 0 00-1-1H6a1 1 0 00-1 1zm2 3a1 1 0 011-1h4a1 1 0 110 2H8a1 1 0 01-1-1zm5 4a1 1 0 100-2H8a1 1 0 100 2h4z" clip-rule="evenodd" />
                            </svg>
                            دانلود PDF
                        </button>
                    </form>
                    <form method="post" class="flex-1">
                        <input type="hidden" name="from_date" value="<?= isset($_GET['from_date']) ? htmlspecialchars($_GET['from_date']) : '' ?>">
                        <input type="hidden" name="to_date" value="<?= isset($_GET['to_date']) ? htmlspecialchars($_GET['to_date']) : '' ?>">
                        <button type="submit" name="generate_excel" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center gap-2 w-full justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5 4v1h10V4a1 1 0 00-1-1H6a1 1 0 00-1 1zm2 3a1 1 0 011-1h4a1 1 0 110 2H8a1 1 0 01-1-1zm5 4a1 1 0 100-2H8a1 1 0 100 2h4z" clip-rule="evenodd" />
                            </svg>
                            دانلود Excel
                        </button>
                    </form>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 p-6">
                <!-- Add Service Section -->
                <div class="md:col-span-2 bg-gray-50 p-4 rounded-lg border border-gray-200 mb-4">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">افزودن خدمت/محصول جدید</h2>
                    <form method="post" class="flex flex-col space-y-4">
                        <input name="new_service_name" type="text" placeholder="نام خدمت/محصول" class="border border-gray-300 rounded-md px-4 py-2 w-full" required>
                        <input name="new_service_price" type="number" placeholder="قیمت (تومان)" class="border border-gray-300 rounded-md px-4 py-2 w-full" required min="0">
                        <button name="add_service" type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">افزودن</button>
                    </form>
                </div>

                <!-- Services List Section -->
                <div class="md:col-span-2 bg-gray-50 p-4 rounded-lg border border-gray-200">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">لیست خدمات و لوازم</h2>
                    <div class="overflow-auto max-h-96">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">نام خدمت/محصول</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">قیمت (تومان)</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">عملیات</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($_SESSION['services'] as $service): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900"><?= htmlspecialchars($service['name']) ?></td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= number_format($service['price']) ?></td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                                        <form method="post" style="display: inline;">
                                            <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                            <input type="hidden" name="operation" value="+">
                                            <button name="add_to_selected" type="submit" class="bg-green-100 text-green-800 px-2 py-1 rounded-md text-xs ml-2">+ افزودن</button>
                                        </form>
                                        <form method="post" style="display: inline;">
                                            <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                            <input type="hidden" name="operation" value="-">
                                            <button name="add_to_selected" type="submit" class="bg-red-100 text-red-800 px-2 py-1 rounded-md text-xs">- کسر</button>
                                        </form>
                                        <form method="post" style="display: inline;">
                                            <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                            <button name="delete_service" type="submit" class="bg-red-600 text-white px-2 py-1 rounded-md text-xs" 
                                                    onclick="return confirm('آیا از حذف این خدمت/محصول مطمئن هستید؟')">
                                                حذف
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Transaction Section -->
                <div class="bg-gray-50 p-4 rounded-lg border border-gray-200">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">ثبت تراکنش جدید</h2>
                    <div class="mb-4 space-y-2">
                        <?php if (empty($_SESSION['selected_items'])): ?>
                            <p class="text-gray-500 text-center py-4">هیچ آیتمی انتخاب نشده است</p>
                        <?php else: ?>
                            <?php foreach ($_SESSION['selected_items'] as $index => $item): ?>
                            <div class="flex justify-between items-center p-2 bg-white rounded border border-gray-200">
                                <div>
                                    <span class="font-medium"><?= htmlspecialchars($item['name']) ?></span>
                                    <span class="text-sm text-gray-500 mr-2">(<?= number_format($item['price']) ?> تومان)</span>
                                </div>
                                <div class="flex items-center">
                                    <span class="<?= $item['operation'] === '+' ? 'positive' : 'negative' ?> font-bold mx-2">
                                        <?= $item['operation'] ?><?= $item['quantity'] ?>
                                    </span>
                                    <form method="post" style="display: inline;">
                                        <input type="hidden" name="item_index" value="<?= $index ?>">
                                        <button type="submit" name="remove_selected" class="text-red-500 hover:text-red-700">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                                <path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <form method="post">
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700">نام مشتری (اختیاری):</label>
                            <input name="customer_name" type="text" placeholder="نام مشتری" class="border border-gray-300 rounded-md px-4 py-2 w-full">
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700">شماره سند (اختیاری):</label>
                            <input name="document_number" type="text" placeholder="شماره سند" class="border border-gray-300 rounded-md px-4 py-2 w-full">
                        </div>
                        <div class="flex justify-between mt-6">
                            <button name="submit_transaction" type="submit" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg">
                                ثبت تراکنش
                            </button>
                            <button name="clear_selection" type="submit" class="bg-gray-200 hover:bg-gray-300 text-gray-800 px-4 py-2 rounded-lg">
                                پاک کردن انتخاب‌ها
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Final Report Section -->
            <div class="px-6 pb-6">
                <div class="bg-white border border-gray-200 rounded-lg p-4">
                    <h2 class="text-xl font-semibold mb-4 text-gray-800">گزارش حساب نهایی</h2>
                    <div class="flex justify-between items-center mb-4">
                        <div class="text-lg font-medium">موجودی فعلی:</div>
                        <div class="text-2xl font-bold <?= $_SESSION['balance'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                            <?= number_format($_SESSION['balance']) ?> تومان
                        </div>
                    </div>
                    <div class="overflow-auto max-h-64">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">تاریخ</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">نام مشتری</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">شماره سند</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">شرح</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">مبلغ (تومان)</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">نوع</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider"></th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($display_transactions)): ?>
                                    <tr>
                                        <td colspan="7" class="px-4 py-3 text-center text-sm text-gray-500">هیچ تراکنشی یافت نشد</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($display_transactions as $index => $transaction): ?>
                                    <tr class="transaction-item">
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= $transaction['date'] ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= $transaction['customer_name'] ? htmlspecialchars($transaction['customer_name']) : '-' ?></td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?= $transaction['document_number'] ? htmlspecialchars($transaction['document_number']) : '-' ?></td>
                                        <td class="px-4 py-3 text-sm text-gray-500">
                                            <?= implode('، ', array_map(function($item) { 
                                                return $item['name'] . ' (' . ($item['operation'] === '+' ? '+' : '-') . $item['quantity'] . ')';
                                            }, $transaction['items'])) ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm <?= $transaction['amount'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= number_format(abs($transaction['amount'])) ?>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm">
                                            <span class="px-2 py-1 rounded-full <?= $transaction['amount'] >= 0 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                                                <?= $transaction['type'] ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm">
                                            <form method="post">
                                            <input type="hidden" name="transaction_index" value="<?= $index ?>">
                                            <button name="delete_transaction" type="submit"  
                                                        class="text-red-600 hover:text-red-900"
                                                        onclick="return confirm('آیا از حذف این تراکنش مطمئن هستید؟')">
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
                        <button onclick="window.print()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">پرینت گزارش</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>