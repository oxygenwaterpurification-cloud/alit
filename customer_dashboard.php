<?php
// customer_dashboard.php - پیشخوان کامل با Modal‌های داخلی
session_start();
require "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$dashboard_link = $_SESSION["role"] === "admin" ? "admin_dashboard.php" : "technician_dashboard.php";
$user_id = $_SESSION["user_id"];

// تابع تبدیل تاریخ میلادی به شمسی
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

function jalali_to_gregorian($j_y, $j_m, $j_d) {
    $g_days_in_month = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $j_days_in_month = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];
    
    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;
    
    $j_day_no = 365 * $jy + floor($jy / 33) * 8 + floor(($jy % 33 + 3) / 4);
    for ($i = 0; $i < $jm; ++$i) $j_day_no += $j_days_in_month[$i];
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
    
    return [$gy, $gm, $gd];
}

function getCurrentJalaliDate() {
    $g = explode('-', date('Y-m-d'));
    $j = gregorian_to_jalali($g[0], $g[1], $g[2]);
    return sprintf('%04d/%02d/%02d', $j[0], $j[1], $j[2]);
}

function get_persian_date($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    
    $persian_months = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر',
        5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان',
        9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'
    ];
    
    return $jd . ' ' . $persian_months[$jm] . ' ' . $jy;
}

function get_jalali_date_formatted($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

function add_months_to_date($date, $months) {
    return date('Y-m-d', strtotime("$date +$months months"));
}

// AJAX: افزودن مشتری
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_customer') {
    header('Content-Type: application/json');
    
    $full_name = trim($_POST['full_name'] ?? '');
    $gender = trim($_POST['gender'] ?? 'male');
    $subscription_code = trim($_POST['subscription_code'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $phone2 = trim($_POST['phone2'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $neighborhood = trim($_POST['neighborhood'] ?? '');
    $referral_code = trim($_POST['referral_code'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $device_id = (int)($_POST['device_id'] ?? 0) ?: null;
    $brand_id = (int)($_POST['brand_id'] ?? 0) ?: null;
    $group_id = (int)($_POST['group_id'] ?? 0) ?: null;
    $registration_date_jalali = trim($_POST['registration_date_jalali'] ?? getCurrentJalaliDate());
    $purchase_date_jalali = trim($_POST['purchase_date_jalali'] ?? '');

    if ($full_name === '' || $subscription_code === '' || $mobile === '' || $address === '') {
        echo json_encode(['success' => false, 'error' => 'فیلدهای الزامی را پر کنید']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO customers 
            (full_name, gender, subscription_code, mobile, phone2, address, neighborhood, 
             referral_code, notes, device_id, brand_id, group_id, registration_date_jalali, purchase_date_jalali) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$full_name, $gender, $subscription_code, $mobile, $phone2, 
                       $address, $neighborhood, $referral_code, $notes, $device_id, 
                       $brand_id, $group_id, $registration_date_jalali, $purchase_date_jalali]);
        
        echo json_encode(['success' => true, 'message' => 'مشتری اضافه شد']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'خطا: ' . $e->getMessage()]);
    }
    exit;
}

// AJAX: افزودن آلارم دستی
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_manual_alarm') {
    header('Content-Type: application/json');
    
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    $product_name = trim($_POST['product_name'] ?? '');
    $alarm_date_jalali = trim($_POST['alarm_date_jalali'] ?? '');
    
    if ($customer_id <= 0 || $product_name === '' || $alarm_date_jalali === '') {
        echo json_encode(['success' => false, 'error' => 'فیلدهای الزامی را پر کنید']);
        exit;
    }
    
    // دریافت اطلاعات مشتری
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$customer) {
        echo json_encode(['success' => false, 'error' => 'مشتری یافت نشد']);
        exit;
    }
    
    // تبدیل تاریخ شمسی به میلادی
    if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $alarm_date_jalali, $matches)) {
        list($jy, $jm, $jd) = [(int)$matches[1], (int)$matches[2], (int)$matches[3]];
        list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
        $alarm_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO customer_alarms (invoice_id, customer_name, subscription_code, mobile, address, product_name, alarm_date, alarm_date_jalali, quantity, status, sms_status, created_at) VALUES (0, ?, ?, ?, ?, ?, ?, ?, 1, 'پیگیری نشده', 'pending', NOW())");
            $stmt->execute([$customer['full_name'], $customer['subscription_code'], $customer['mobile'], $customer['address'], $product_name, $alarm_date, $alarm_date_jalali]);
            
            echo json_encode(['success' => true, 'message' => 'آلارم دستی اضافه شد']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'خطا: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'فرمت تاریخ نامعتبر است']);
    }
    exit;
}

// AJAX: ویرایش مشتری
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_customer') {
    header('Content-Type: application/json');
    
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    $full_name = trim($_POST['full_name'] ?? '');
    $gender = trim($_POST['gender'] ?? 'male');
    $subscription_code = trim($_POST['subscription_code'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $phone2 = trim($_POST['phone2'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $neighborhood = trim($_POST['neighborhood'] ?? '');
    $referral_code = trim($_POST['referral_code'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $device_id = (int)($_POST['device_id'] ?? 0) ?: null;
    $brand_id = (int)($_POST['brand_id'] ?? 0) ?: null;
    $group_id = (int)($_POST['group_id'] ?? 0) ?: null;
    $registration_date_jalali = trim($_POST['registration_date_jalali'] ?? '');
    $purchase_date_jalali = trim($_POST['purchase_date_jalali'] ?? '');

    if ($full_name === '' || $subscription_code === '' || $mobile === '' || $address === '') {
        echo json_encode(['success' => false, 'error' => 'فیلدهای الزامی']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE customers SET 
            full_name = ?, gender = ?, subscription_code = ?, mobile = ?, phone2 = ?, 
            address = ?, neighborhood = ?, referral_code = ?, notes = ?, 
            device_id = ?, brand_id = ?, group_id = ?,
            registration_date_jalali = ?, purchase_date_jalali = ?
            WHERE id = ?");
        $stmt->execute([$full_name, $gender, $subscription_code, $mobile, $phone2, 
                       $address, $neighborhood, $referral_code, $notes, $device_id, 
                       $brand_id, $group_id, $registration_date_jalali, $purchase_date_jalali, $customer_id]);
        
        echo json_encode(['success' => true, 'message' => 'بروز شد']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'خطا']);
    }
    exit;
}

// AJAX: حذف مشتری
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_customer') {
    header('Content-Type: application/json');
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    
    if ($customer_id > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
            $stmt->execute([$customer_id]);
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'خطا']);
        }
    }
    exit;
}
// AJAX: تغییر وضعیت حساب مشتری (خنثی/بدحساب/خوش‌حساب)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_account_status') {
    header('Content-Type: application/json');
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    $status = (int)($_POST['status'] ?? 0); // 0=خنثی, 1=بدحساب, 2=خوش‌حساب
    
    if ($customer_id > 0 && in_array($status, [0, 1, 2])) {
        try {
            $stmt = $pdo->prepare("UPDATE customers SET is_bad_debtor = ? WHERE id = ?");
            $stmt->execute([$status, $customer_id]);
            
            $statusMessages = [
                0 => 'وضعیت مشتری: خنثی',
                1 => 'وضعیت مشتری: بدحساب',
                2 => 'وضعیت مشتری: خوش‌حساب'
            ];
            
            echo json_encode([
                'success' => true, 
                'status' => $status,
                'message' => $statusMessages[$status]
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'خطا']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'پارامتر نامعتبر']);
    }
    exit;
}
// AJAX: دریافت مشتری
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_customer') {
    header('Content-Type: application/json');
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    
    if ($customer_id > 0) {
        $stmt = $pdo->prepare("SELECT c.* FROM customers c WHERE c.id = ?");
        $stmt->execute([$customer_id]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => !!$customer, 'customer' => $customer]);
    }
    exit;
}

// AJAX: جستجو
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_search'])) {
    header('Content-Type: application/json');
    $search = trim($_GET['q'] ?? '');
    $searchType = $_GET['type'] ?? 'mobile';
    
    if (strlen($search) < 1) {
        echo json_encode(['customers' => []]);
        exit;
    }
    
    $whereClause = '';
    switch ($searchType) {
        case 'name': $whereClause = "c.full_name LIKE ?"; break;
        case 'code': $whereClause = "c.subscription_code LIKE ?"; break;
        case 'address': $whereClause = "c.address LIKE ?"; break;
        case 'mobile':
        default: $whereClause = "c.mobile LIKE ?"; break;
    }
    
    $stmt = $pdo->prepare("
        SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name 
        FROM customers c 
        LEFT JOIN devices d ON c.device_id = d.id 
        LEFT JOIN brands b ON c.brand_id = b.id 
        LEFT JOIN customer_groups g ON c.group_id = g.id 
        WHERE $whereClause
        ORDER BY CAST(c.subscription_code AS UNSIGNED) DESC
        LIMIT 50
    ");
    $stmt->execute(["%$search%"]);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['customers' => $customers]);
    exit;
}

// AJAX: سوابق کامل
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_customer_details') {
    header('Content-Type: application/json');
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    
    if ($customer_id > 0) {
        try {
            $stmtCustomer = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
            $stmtCustomer->execute([$customer_id]);
            $customer = $stmtCustomer->fetch(PDO::FETCH_ASSOC);
            
            if (!$customer) {
                echo json_encode(['success' => false]);
                exit;
            }
            
            // آخرین فاکتور
            $stmtLastInvoice = $pdo->prepare("
                SELECT si.*, SUM(sii.price * sii.quantity) as total_amount, COUNT(sii.id) as items_count,
                       u.username as technician_name
                FROM sales_invoices si
                LEFT JOIN sales_invoice_items sii ON si.id = sii.invoice_id
                LEFT JOIN users u ON si.technician_id = u.id
                WHERE si.subscription_code = ?
                GROUP BY si.id
                ORDER BY si.created_at DESC
                LIMIT 1
            ");
            $stmtLastInvoice->execute([$customer['subscription_code']]);
            $lastInvoice = $stmtLastInvoice->fetch(PDO::FETCH_ASSOC);
            
            // گارانتی‌ها
            $stmtWarranties = $pdo->prepare("SELECT * FROM customer_product_warranties WHERE subscription_code = ? ORDER BY warranty_end_date ASC");
            $stmtWarranties->execute([$customer['subscription_code']]);
            $warranties = $stmtWarranties->fetchAll(PDO::FETCH_ASSOC);
            
            // آلارم‌ها
            $stmtAlarms = $pdo->prepare("SELECT * FROM customer_alarms WHERE subscription_code = ? ORDER BY alarm_date DESC");
            $stmtAlarms->execute([$customer['subscription_code']]);
            $alarms = $stmtAlarms->fetchAll(PDO::FETCH_ASSOC);
            
            // همه فاکتورها با ریز آیتم‌ها + تکنسین
            $stmtAllInvoices = $pdo->prepare("
                SELECT si.*, u.username as technician_name
                FROM sales_invoices si
                LEFT JOIN users u ON si.technician_id = u.id
                WHERE si.subscription_code = ?
                ORDER BY si.created_at DESC
            ");
            $stmtAllInvoices->execute([$customer['subscription_code']]);
            $allInvoices = $stmtAllInvoices->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($allInvoices as &$invoice) {
                $stmtItems = $pdo->prepare("SELECT * FROM sales_invoice_items WHERE invoice_id = ?");
                $stmtItems->execute([$invoice['id']]);
                $invoice['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
                
                $invoice['total_amount'] = array_sum(array_map(function($item) {
                    return $item['price'] * $item['quantity'];
                }, $invoice['items']));
            }
            
            // پرداخت‌ها
            $stmtPayments = $pdo->prepare("
                SELECT ip.*, si.document_number
                FROM invoice_payments ip
                JOIN sales_invoices si ON ip.invoice_id = si.id
                WHERE si.subscription_code = ?
                ORDER BY ip.payment_date DESC
            ");
            $stmtPayments->execute([$customer['subscription_code']]);
            $payments = $stmtPayments->fetchAll(PDO::FETCH_ASSOC);
            
            // اقساط
            $stmtInstallments = $pdo->prepare("
                SELECT ip.*, si.document_number
                FROM invoice_payments ip
                JOIN sales_invoices si ON ip.invoice_id = si.id
                WHERE si.subscription_code = ? AND ip.payment_type IN ('check', 'installment')
                ORDER BY ip.payment_date ASC
            ");
            $stmtInstallments->execute([$customer['subscription_code']]);
            $installments = $stmtInstallments->fetchAll(PDO::FETCH_ASSOC);
            
            // پیامک‌ها (جدول جدید sms_logs)
            $smsLogs = [];
            try {
                $stmtSMS = $pdo->prepare("SELECT * FROM sms_logs WHERE customer_mobile = ? OR customer_code = ? ORDER BY sent_at DESC");
                $stmtSMS->execute([$customer['mobile'], $customer['subscription_code']]);
                $smsLogs = $stmtSMS->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {}
            
            echo json_encode([
                'success' => true,
                'customer' => $customer,
                'last_invoice' => $lastInvoice,
                'warranties' => $warranties,
                'alarms' => $alarms,
                'all_invoices' => $allInvoices,
                'payments' => $payments,
                'installments' => $installments,
                'sms_logs' => $smsLogs
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'خطا']);
        }
    }
    exit;
}

// (ادامه از بخش قبل...)

// AJAX: دریافت فاکتور برای ویرایش
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_invoice') {
    header('Content-Type: application/json');
    $invoice_id = (int)($_POST['invoice_id'] ?? 0);
    
    if ($invoice_id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM sales_invoices WHERE id = ?");
        $stmt->execute([$invoice_id]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($invoice) {
            $stmtItems = $pdo->prepare("SELECT * FROM sales_invoice_items WHERE invoice_id = ? ORDER BY id");
            $stmtItems->execute([$invoice_id]);
            $invoice['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(['success' => true, 'invoice' => $invoice]);
        } else {
            echo json_encode(['success' => false, 'error' => 'یافت نشد']);
        }
    }
    exit;
}

// AJAX: ویرایش فاکتور
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_invoice') {
    header('Content-Type: application/json');
    
    $invoice_id = (int)($_POST['invoice_id'] ?? 0);
    $customer_name = trim($_POST['customer_name'] ?? '');
    $subscription_code = trim($_POST['subscription_code'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $document_number = trim($_POST['document_number'] ?? '');
    $items = json_decode($_POST['items'] ?? '[]', true);
    
    if (!$customer_name || !$document_number || empty($items)) {
        echo json_encode(['success' => false, 'error' => 'فیلدها را پر کنید']);
        exit;
    }
    
    try {
        $pdo->beginTransaction();
        
        // بررسی تکراری نبودن سند
        $stmtCheck = $pdo->prepare("SELECT id FROM sales_invoices WHERE document_number = ? AND id != ?");
        $stmtCheck->execute([$document_number, $invoice_id]);
        if ($stmtCheck->fetch()) {
            throw new Exception("شماره سند تکراری است");
        }
        
        // بروزرسانی فاکتور
        $stmt = $pdo->prepare("UPDATE sales_invoices SET document_number = ?, customer_name = ?, subscription_code = ?, mobile = ?, address = ? WHERE id = ?");
        $stmt->execute([$document_number, $customer_name, $subscription_code, $mobile, $address, $invoice_id]);
        
        // حذف آیتم‌های قبلی
        $stmt = $pdo->prepare("DELETE FROM sales_invoice_items WHERE invoice_id = ?");
        $stmt->execute([$invoice_id]);
        
        // حذف آلارم‌ها و گارانتی‌ها
        $pdo->prepare("DELETE FROM customer_alarms WHERE invoice_id = ?")->execute([$invoice_id]);
        $pdo->prepare("DELETE FROM customer_product_warranties WHERE invoice_id = ?")->execute([$invoice_id]);
        
        $stmtItem = $pdo->prepare("INSERT INTO sales_invoice_items (invoice_id, name, price, quantity, category) VALUES (?, ?, ?, ?, ?)");
        $stmtAlarm = $pdo->prepare("INSERT INTO customer_alarms (invoice_id, customer_name, subscription_code, mobile, address, product_name, alarm_date, alarm_date_jalali, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'پیگیری نشده', NOW())");
        $stmtWarranty = $pdo->prepare("INSERT INTO customer_product_warranties (invoice_id, customer_name, subscription_code, mobile, product_name, warranty_start_date, warranty_end_date, warranty_start_jalali, warranty_end_jalali, warranty_months, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        
        $alarmCount = 0;
        $warrantyCount = 0;
        
        foreach ($items as $item) {
            $name = trim($item['name'] ?? '');
            $price = (int)($item['price'] ?? 0);
            $quantity = (int)($item['quantity'] ?? 1);
            $category = $item['category'] ?? 'manual';
            $product_id = isset($item['product_id']) && $item['product_id'] ? (int)$item['product_id'] : null;
            
            if (!$name) continue;
            
            $stmtItem->execute([$invoice_id, $name, $price, $quantity, $category]);
            
            if ($product_id) {
                $stmtProduct = $pdo->prepare("SELECT alarm_months, warranty_months FROM products WHERE id = ?");
                $stmtProduct->execute([$product_id]);
                $productData = $stmtProduct->fetch(PDO::FETCH_ASSOC);
                
                if ($productData) {
                    $today = date('Y-m-d');
                    
                    if ($productData['alarm_months']) {
                        $alarm_date = add_months_to_date($today, $productData['alarm_months']);
                        $alarm_date_jalali = get_jalali_date_formatted($alarm_date);
                        $stmtAlarm->execute([$invoice_id, $customer_name, $subscription_code, $mobile, $address, $name, $alarm_date, $alarm_date_jalali]);
                        $alarmCount++;
                    }
                    
                    if ($productData['warranty_months']) {
                        $warranty_end = add_months_to_date($today, $productData['warranty_months']);
                        $warranty_start_jalali = get_jalali_date_formatted($today);
                        $warranty_end_jalali = get_jalali_date_formatted($warranty_end);
                        $stmtWarranty->execute([$invoice_id, $customer_name, $subscription_code, $mobile, $name, $today, $warranty_end, $warranty_start_jalali, $warranty_end_jalali, $productData['warranty_months']]);
                        $warrantyCount++;
                    }
                }
            }
        }
        
        $pdo->commit();
        
        $message = "فاکتور بروز شد.";
        if ($alarmCount > 0) $message .= " ({$alarmCount} آلارم)";
        if ($warrantyCount > 0) $message .= " ({$warrantyCount} گارانتی)";
        
        echo json_encode(['success' => true, 'message' => $message]);
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// AJAX: حذف فاکتور
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_invoice') {
    header('Content-Type: application/json');
    $invoice_id = (int)($_POST['invoice_id'] ?? 0);
    
    if ($invoice_id > 0) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM sales_invoice_items WHERE invoice_id = ?")->execute([$invoice_id]);
            $pdo->prepare("DELETE FROM customer_alarms WHERE invoice_id = ?")->execute([$invoice_id]);
            $pdo->prepare("DELETE FROM customer_product_warranties WHERE invoice_id = ?")->execute([$invoice_id]);
            $pdo->prepare("DELETE FROM sales_invoices WHERE id = ?")->execute([$invoice_id]);
            $pdo->commit();
            
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'خطا']);
        }
    }
    exit;
}

$today = date('Y-m-d');
$stmtTodayInvoices = $pdo->prepare("
    SELECT si.*, SUM(sii.price * sii.quantity) as total_amount, COUNT(sii.id) as items_count
    FROM sales_invoices si
    LEFT JOIN sales_invoice_items sii ON si.id = sii.invoice_id
    WHERE DATE(si.created_at) = ?
    GROUP BY si.id
    ORDER BY si.created_at DESC
    LIMIT 10
");
$stmtTodayInvoices->execute([$today]);
$todayInvoices = $stmtTodayInvoices->fetchAll(PDO::FETCH_ASSOC);

$stmtRecentAlarms = $pdo->query("SELECT * FROM customer_alarms WHERE sms_sent = 1 ORDER BY created_at DESC LIMIT 10");
$recentAlarms = $stmtRecentAlarms->fetchAll(PDO::FETCH_ASSOC);

$stmtCustomers = $pdo->prepare("
    SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name 
    FROM customers c 
    LEFT JOIN devices d ON c.device_id = d.id 
    LEFT JOIN brands b ON c.brand_id = b.id 
    LEFT JOIN customer_groups g ON c.group_id = g.id 
    ORDER BY CAST(c.subscription_code AS UNSIGNED) DESC
    LIMIT 50
");
$stmtCustomers->execute();
$customers = $stmtCustomers->fetchAll(PDO::FETCH_ASSOC);

$devices = $pdo->query("SELECT * FROM devices ORDER BY name")->fetchAll();
$brands = $pdo->query("SELECT * FROM brands ORDER BY name")->fetchAll();
$groups = $pdo->query("SELECT * FROM customer_groups ORDER BY name")->fetchAll();
$inventoryItems = $pdo->query("SELECT id, name, price FROM inventory ORDER BY name")->fetchAll();

// For Sales Invoice Modal - from sales_invoice.php
$stmtProducts = $pdo->query("SELECT p.id, p.name, p.alarm_configs, p.warranty_months, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.name");
$productsWithAlarms = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);
$stmtAlarmSettings = $pdo->query("SELECT is_alarm_system_active FROM alarm_system_settings LIMIT 1");
$alarmSystemActive = $stmtAlarmSettings ? (bool)$stmtAlarmSettings->fetchColumn() : true;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>پیشخوان مدیریت مشتری</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;900&display=swap');

  * { box-sizing: border-box; margin: 0; padding: 0; }
  
  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
    min-height: 100vh;
    color: #1e293b;
    padding: 1rem;
  }

  .main-container { max-width: 1800px; margin: 0 auto; }

  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
  }

  .header h1 {
    font-size: 2rem;
    font-weight: 900;
    background: linear-gradient(135deg, #22c55e 0%, #059669 50%, #3b82f6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .back-btn {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 1rem 2rem;
    border-radius: 1rem;
    text-decoration: none;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
  }

  .back-btn:hover { transform: translateY(-2px); }

  .toolbar {
    display: flex;
    gap: 1rem;
    margin-bottom: 2rem;
    flex-wrap: wrap;
  }

  .toolbar-btn {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    padding: 1rem 1.5rem;
    border: none;
    border-radius: 1rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .toolbar-btn:hover { transform: translateY(-2px); }
  .toolbar-btn:disabled { opacity: 0.5; cursor: not-allowed; }
  
  .toolbar-btn.edit { background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); }
  .toolbar-btn.delete { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }
  .toolbar-btn.history { background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); }
  .toolbar-btn.scroll { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
  .toolbar-btn.invoice { background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%); }
  .toolbar-btn.alarm { background: linear-gradient(135deg, #ec4899 0%, #db2777 100%); }
  /* دکمه‌های وضعیت حساب */
.account-status-btns {
  display: flex;
  gap: 0.5rem;
}

.toolbar-btn.good-account { 
  background: linear-gradient(135deg, #10b981 0%, #059669 100%);
  box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
}

.toolbar-btn.neutral-account { 
  background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
  box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
}

.toolbar-btn.bad-account { 
  background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
  box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
}

/* ردیف بدحساب - قرمز */
tbody tr.bad-debtor-row {
  background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%) !important;
  border-right: 4px solid #dc2626;
}

tbody tr.bad-debtor-row:hover {
  background: linear-gradient(135deg, #fecaca 0%, #fca5a5 100%) !important;
}

tbody tr.bad-debtor-row td {
  color: #991b1b;
}

/* ردیف خوش‌حساب - سبز */
tbody tr.good-debtor-row {
  background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%) !important;
  border-right: 4px solid #10b981;
}

tbody tr.good-debtor-row:hover {
  background: linear-gradient(135deg, #a7f3d0 0%, #6ee7b7 100%) !important;
}

tbody tr.good-debtor-row td {
  color: #065f46;
}

/* بج‌های وضعیت */
.status-badge {
  padding: 0.25rem 0.5rem;
  border-radius: 0.5rem;
  font-size: 0.7rem;
  font-weight: 700;
  margin-right: 0.5rem;
}

.status-badge.bad {
  background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
  color: white;
}

.status-badge.good {
  background: linear-gradient(135deg, #10b981 0%, #059669 100%);
  color: white;
}

  .search-section {
    background: rgba(255, 255, 255, 0.95);
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
  }

  .search-filters {
    display: flex;
    gap: 0.5rem;
    margin-bottom: 1rem;
    justify-content: center;
    flex-wrap: wrap;
  }

  .filter-btn {
    padding: 0.75rem 1.5rem;
    border: 2px solid #e5e7eb;
    background: white;
    color: #64748b;
    border-radius: 0.75rem;
    font-weight: 600;
    cursor: pointer;
  }

  .filter-btn.active {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    border-color: #22c55e;
  }

  .search-input {
    width: 100%;
    padding: 1rem 1.5rem;
    font-size: 1.1rem;
    border-radius: 1.25rem;
    border: 2px solid #e2e8f0;
  }

  .search-input:focus {
    border-color: #22c55e;
    box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.1);
    outline: none;
  }

  .customers-table {
    background: white;
    border-radius: 1rem;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    margin-bottom: 2rem;
  }

  table { width: 100%; border-collapse: collapse; }
  thead { background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); color: white; }
  th { padding: 1rem; text-align: right; font-weight: 700; white-space: nowrap; font-size: 0.9rem; }
  tbody tr { border-bottom: 1px solid #e5e7eb; cursor: pointer; transition: background 0.2s; }
  tbody tr:hover { background: #f9fafb; }
  tbody tr.selected { background: #d1fae5 !important; }
  td { padding: 0.75rem 1rem; font-size: 0.9rem; }

  .info-panels {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1.5rem;
    margin-bottom: 2rem;
  }

  .info-panel {
    background: rgba(255, 255, 255, 0.95);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
  }

  .panel-title {
    font-size: 1.25rem;
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .invoice-item {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border: 1px solid #fbbf24;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-bottom: 0.75rem;
  }

  .alarm-item {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    border: 1px solid #ef4444;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-bottom: 0.75rem;
  }

  .modal {
    display: none;
    position: fixed;
    z-index: 2000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.6);
    backdrop-filter: blur(5px);
  }

  .modal-content {
    background: white;
    margin: 2% auto;
    padding: 0;
    border-radius: 1.5rem;
    width: 95%;
    max-width: 1400px;
    max-height: 95vh;
    overflow-y: auto;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
  }

  .modal-header {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    padding: 1.5rem 2rem;
    border-radius: 1.5rem 1.5rem 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .modal-header h2 {
    font-weight: 900;
    font-size: 1.5rem;
    margin: 0;
  }

  .btn-close {
    background: rgba(255, 255, 255, 0.2);
    color: white;
    border: none;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
  }

  .tabs {
    display: flex;
    gap: 0.5rem;
    padding: 1.5rem 2rem 0;
    background: #f9fafb;
    overflow-x: auto;
  }

  .tab-btn {
    padding: 0.75rem 1.5rem;
    border: none;
    background: white;
    color: #64748b;
    border-radius: 0.75rem 0.75rem 0 0;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
  }

  .tab-btn.active {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
  }

  .tab-content {
    display: none;
    padding: 2rem;
  }

  .tab-content.active { display: block; }

  .form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1rem;
    margin-bottom: 1.5rem;
  }

  .form-group { margin-bottom: 1rem; }
  .form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 700;
    color: #374151;
  }

  .form-input, .form-select, .form-textarea {
    width: 100%;
    padding: 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
  }

  .form-input:focus, .form-select:focus, .form-textarea:focus {
    border-color: #22c55e;
    box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.1);
    outline: none;
  }

  .modal-actions {
    display: flex;
    gap: 1rem;
    margin-top: 2rem;
  }

  .btn-save, .btn-cancel {
    flex: 1;
    padding: 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
  }

  .btn-save {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
  }

  .btn-cancel {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
  }

  .invoice-card {
    background: linear-gradient(135deg, #fff7ed 0%, #fed7aa 100%);
    border: 2px solid #fbbf24;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    position: relative;
  }

  .invoice-card.used {
    background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
    border-color: #9ca3af;
    opacity: 0.7;
  }

  .invoice-header {
    display: flex;
    justify-content: space-between;
    margin-bottom: 1rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid rgba(180, 83, 9, 0.2);
  }

  .invoice-number {
    font-size: 1.25rem;
    font-weight: 900;
    color: #92400e;
  }

  .invoice-date {
    color: #b45309;
    font-weight: 600;
    font-size: 0.9rem;
  }

  .invoice-info {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .info-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.85rem;
    color: #92400e;
  }

  .invoice-items {
    background: white;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-bottom: 1rem;
  }

  .item-row {
    display: flex;
    justify-content: space-between;
    padding: 0.5rem;
    border-bottom: 1px solid #f3f4f6;
  }

  .item-row:last-child { border-bottom: none; }

  .invoice-actions {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
  }

  .action-btn {
    flex: 1;
    min-width: 100px;
    padding: 0.5rem 1rem;
    border: none;
    border-radius: 0.5rem;
    font-weight: 700;
    cursor: pointer;
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
  }

  .btn-print {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
  }

  .btn-edit-invoice {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
  }

  .btn-delete-invoice {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
  }

  #bottomSection {
    scroll-margin-top: 2rem;
  }

  .message {
    position: fixed;
    top: 2rem;
    left: 50%;
    transform: translateX(-50%);
    z-index: 9999;
    padding: 1rem 2rem;
    border-radius: 1rem;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
  }

  .success { background: #d1fae5; color: #065f46; }
  .error { background: #fee2e2; color: #b91c1c; }

  @media (max-width: 768px) {
    .info-panels { grid-template-columns: 1fr; }
    .toolbar { flex-direction: column; }
  }
</style>
</head>
<body>
<div class="main-container">
  <div class="header">
    <h1>
      <i class="fas fa-users-cog"></i>
      پیشخوان مدیریت مشتری
    </h1>
    <a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-btn">
      <i class="fas fa-arrow-right"></i>
      بازگشت
    </a>
  </div>

  <div class="toolbar">
    <button class="toolbar-btn" onclick="openAddCustomerModal()">
      <i class="fas fa-user-plus"></i>
      ایجاد مشتری
    </button>
    <button class="toolbar-btn invoice" onclick="openSalesInvoiceModal()" id="btnNewInvoice" disabled>
      <i class="fas fa-file-invoice-dollar"></i>
      فاکتور جدید
    </button>
    <button class="toolbar-btn edit" onclick="openEditModal()" id="btnEdit" disabled>
      <i class="fas fa-edit"></i>
      ویرایش
    </button>
    <button class="toolbar-btn delete" onclick="deleteCustomer()" id="btnDelete" disabled>
      <i class="fas fa-trash"></i>
      حذف
    </button>
    <button class="toolbar-btn history" onclick="openHistory()" id="btnHistory" disabled>
      <i class="fas fa-history"></i>
      کل سوابق
    </button>
<button class="toolbar-btn alarm" onclick="openAddAlarmModal()" id="btnAddAlarm" disabled>
  <i class="fas fa-bell-plus"></i>
  افزودن آلارم دستی
</button>

<!-- ⭐ کد جدید اینجا ⭐ -->
<div class="account-status-btns" id="accountStatusBtns" style="display: none;">
  <button class="toolbar-btn good-account" onclick="setAccountStatus(2)" title="خوش‌حساب">
    <i class="fas fa-user-check"></i>
    خوش‌حساب
  </button>
  <button class="toolbar-btn neutral-account" onclick="setAccountStatus(0)" title="خنثی">
    <i class="fas fa-user"></i>
    خنثی
  </button>
  <button class="toolbar-btn bad-account" onclick="setAccountStatus(1)" title="بدحساب">
    <i class="fas fa-user-slash"></i>
    بدحساب
  </button>
</div>

<button class="toolbar-btn scroll" onclick="scrollToBottom()">
  <i class="fas fa-arrow-down"></i>
  برو به انتها
</button>
  </div>

  <div class="search-section">
    <div class="search-filters">
      <button class="filter-btn" data-filter="name" onclick="setSearchFilter('name')">
        <i class="fas fa-user"></i> نام
      </button>
      <button class="filter-btn" data-filter="code" onclick="setSearchFilter('code')">
        <i class="fas fa-id-card"></i> کد اشتراک
      </button>
      <button class="filter-btn" data-filter="address" onclick="setSearchFilter('address')">
        <i class="fas fa-map-marker-alt"></i> آدرس
      </button>
      <button class="filter-btn active" data-filter="mobile" onclick="setSearchFilter('mobile')">
        <i class="fas fa-mobile-alt"></i> موبایل
      </button>
    </div>
    <input type="text" id="searchInput" class="search-input" placeholder="جستجو براساس شماره موبایل...">
  </div>

  <div class="customers-table">
    <table id="customersTable">
      <thead>
        <tr>
          <th style="width: 50px;">انتخاب</th>
          <th>نام</th>
          <th>کد اشتراک</th>
          <th>موبایل</th>
          <th>محله</th>
          <th>آدرس</th>
          <th>دستگاه</th>
          <th>تاریخ ثبت</th>
          <th>تاریخ خرید</th>
        </tr>
      </thead>
      <tbody id="customersBody"></tbody>
    </table>
  </div>

  <div id="bottomSection" class="info-panels">
    <div class="info-panel">
      <div class="panel-title">
        <i class="fas fa-file-invoice"></i>
        فاکتورهای امروز (<?= count($todayInvoices) ?>)
      </div>
      <?php if (count($todayInvoices) === 0): ?>
        <p style="text-align: center; color: #64748b; padding: 2rem;">فاکتوری ثبت نشده</p>
      <?php else: ?>
        <?php foreach ($todayInvoices as $inv): ?>
          <div class="invoice-item">
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
              <strong><?= htmlspecialchars($inv['customer_name']) ?></strong>
              <span style="color: #92400e; font-weight: 700;"><?= number_format($inv['total_amount']) ?> تومان</span>
            </div>
            <div style="font-size: 0.85rem; color: #b45309;">
              سند: <?= htmlspecialchars($inv['document_number']) ?> | <?= $inv['items_count'] ?> آیتم
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <div class="info-panel">
      <div class="panel-title">
        <i class="fas fa-bell"></i>
        آلارم‌های ارسال شده (<?= count($recentAlarms) ?>)
      </div>
      <?php if (count($recentAlarms) === 0): ?>
        <p style="text-align: center; color: #64748b; padding: 2rem;">آلارمی ارسال نشده</p>
      <?php else: ?>
        <?php foreach ($recentAlarms as $alarm): ?>
          <div class="alarm-item">
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
              <strong><?= htmlspecialchars($alarm['customer_name']) ?></strong>
              <span style="color: #b91c1c; font-weight: 700;"><?= htmlspecialchars($alarm['alarm_date_jalali']) ?></span>
            </div>
            <div style="font-size: 0.85rem; color: #dc2626;">
              محصول: <?= htmlspecialchars($alarm['product_name']) ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Modal فاکتور فروش -->
<div id="salesInvoiceModal" class="modal">
  <div class="modal-content" style="max-width: 1200px;">
    <div class="modal-header" style="background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);">
      <h2>ایجاد فاکتور فروش</h2>
      <button class="btn-close" onclick="closeModal('salesInvoice')">
        <i class="fas fa-times"></i>
      </button>
    </div>
    <div id="salesInvoiceContent" style="padding: 2rem;">
      <form id="salesInvoiceForm" onsubmit="submitSalesInvoice(event)" autocomplete="off">
        <div class="form-grid">
            <div>
                <label for="invoice_customer_name">نام مشتری</label>
                <input type="text" id="invoice_customer_name" name="customer_name" required class="form-input" readonly />
            </div>
            <div>
                <label for="invoice_subscription_code">کد اشتراک</label>
                <input type="text" id="invoice_subscription_code" name="subscription_code" class="form-input" readonly />
            </div>
            <div>
                <label for="invoice_mobile">شماره موبایل</label>
                <input type="text" id="invoice_mobile" name="mobile" class="form-input" readonly />
            </div>
            <div>
                <label for="invoice_address">آدرس</label>
                <input type="text" id="invoice_address" name="address" class="form-input" readonly />
            </div>
            <div>
                <label for="invoice_document_number">شماره سند (الزامی)</label>
                <input type="text" id="invoice_document_number" name="document_number" required class="form-input" />
            </div>
            <div>
                <label for="invoice_date_jalali">تاریخ فاکتور (شمسی)</label>
                <input type="text" id="invoice_date_jalali" name="invoice_date_jalali" class="form-input" value="<?= get_jalali_date_formatted(date('Y-m-d')) ?>" required />
            </div>
        </div>

        <div class="my-4 flex gap-4">
            <button type="button" id="invoice-add-manual-item" class="toolbar-btn" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);">
              <i class="fas fa-plus"></i> افزودن آیتم دستی
            </button>
        </div>

        <div id="invoice-items-container" class="space-y-4 mb-4"></div>

        <div class="form-grid">
            <div>
                <label for="invoice_discount_amount">تخفیف (تومان)</label>
                <input type="number" id="invoice_discount_amount" name="discount_amount" value="0" min="0" class="form-input" oninput="updateInvoiceFinancialSummary()" />
            </div>
        </div>
        
        <div id="invoice-financial-summary" class="p-4 my-4 rounded-lg bg-gray-100 text-center font-bold text-lg">خلاصه مالی</div>

        <div class="modal-actions">
          <button type="submit" name="action" value="save" class="btn-save">
            <i class="fas fa-save"></i> ثبت فاکتور
          </button>
          <button type="submit" name="action" value="save_and_print" class="btn-print" style="background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); color: white;">
            <i class="fas fa-print"></i> ثبت و پرینت
          </button>
        </div>
      </form>
    </div>
  </div>
</div>


<!-- Modal افزودن مشتری -->
<div id="addCustomerModal" class="modal">
  <div class="modal-content" style="max-width: 900px;">
    <div class="modal-header">
      <h2>افزودن مشتری جدید</h2>
      <button class="btn-close" onclick="closeModal('addCustomer')">
        <i class="fas fa-times"></i>
      </button>
    </div>
    <div style="padding: 2rem;">
      <form id="addCustomerForm" onsubmit="submitAddCustomer(event)">
        <div class="form-grid">
          <div class="form-group">
            <label>نام کامل *</label>
            <input type="text" name="full_name" class="form-input" required>
          </div>
          <div class="form-group">
            <label>جنسیت *</label>
            <select name="gender" class="form-select" required>
              <option value="male">آقا</option>
              <option value="female">خانم</option>
            </select>
          </div>
          <div class="form-group">
            <label>کد اشتراک *</label>
            <input type="text" name="subscription_code" class="form-input" required>
          </div>
          <div class="form-group">
            <label>موبایل *</label>
            <input type="tel" name="mobile" class="form-input" required pattern="09\d{9}">
          </div>
          <div class="form-group">
            <label>موبایل 2</label>
            <input type="tel" name="phone2" class="form-input" pattern="09\d{9}">
          </div>
          <div class="form-group">
            <label>محله</label>
            <input type="text" name="neighborhood" class="form-input">
          </div>
          <div class="form-group">
            <label>کد معرف</label>
            <input type="text" name="referral_code" class="form-input">
          </div>
          <div class="form-group">
            <label>دستگاه</label>
            <select name="device_id" class="form-select">
              <option value="">انتخاب</option>
              <?php foreach ($devices as $device): ?>
                <option value="<?= $device['id'] ?>"><?= htmlspecialchars($device['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>مارک</label>
            <select name="brand_id" class="form-select">
              <option value="">انتخاب</option>
              <?php foreach ($brands as $brand): ?>
                <option value="<?= $brand['id'] ?>"><?= htmlspecialchars($brand['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>گروه</label>
            <select name="group_id" class="form-select">
              <option value="">انتخاب</option>
              <?php foreach ($groups as $group): ?>
                <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>تاریخ ثبت‌نام</label>
            <input type="text" name="registration_date_jalali" class="form-input" value="<?= getCurrentJalaliDate() ?>">
          </div>
          <div class="form-group">
            <label>تاریخ خرید</label>
            <input type="text" name="purchase_date_jalali" class="form-input">
          </div>
        </div>
        <div class="form-group">
          <label>آدرس *</label>
          <input type="text" name="address" class="form-input" required>
        </div>
        <div class="form-group">
          <label>توضیحات</label>
          <textarea name="notes" class="form-input form-textarea" rows="3"></textarea>
        </div>
        <div class="modal-actions">
          <button type="submit" class="btn-save">ذخیره</button>
          <button type="button" class="btn-cancel" onclick="closeModal('addCustomer')">انصراف</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal ویرایش مشتری -->
<div id="editCustomerModal" class="modal">
  <div class="modal-content" style="max-width: 900px;">
    <div class="modal-header" style="background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);">
      <h2>ویرایش مشتری</h2>
      <button class="btn-close" onclick="closeModal('editCustomer')">
        <i class="fas fa-times"></i>
      </button>
    </div>
    <div style="padding: 2rem;">
      <form id="editCustomerForm" onsubmit="submitEditCustomer(event)">
        <input type="hidden" name="customer_id" id="edit_customer_id">
        <div class="form-grid">
          <div class="form-group">
            <label>نام کامل *</label>
            <input type="text" name="full_name" id="edit_full_name" class="form-input" required>
          </div>
          <div class="form-group">
            <label>جنسیت *</label>
            <select name="gender" id="edit_gender" class="form-select" required>
              <option value="male">آقا</option>
              <option value="female">خانم</option>
            </select>
          </div>
          <div class="form-group">
            <label>کد اشتراک *</label>
            <input type="text" name="subscription_code" id="edit_subscription_code" class="form-input" required>
          </div>
          <div class="form-group">
            <label>موبایل *</label>
            <input type="tel" name="mobile" id="edit_mobile" class="form-input" required pattern="09\d{9}">
          </div>
          <div class="form-group">
            <label>موبایل 2</label>
            <input type="tel" name="phone2" id="edit_phone2" class="form-input" pattern="09\d{9}">
          </div>
          <div class="form-group">
            <label>محله</label>
            <input type="text" name="neighborhood" id="edit_neighborhood" class="form-input">
          </div>
          <div class="form-group">
            <label>کد معرف</label>
            <input type="text" name="referral_code" id="edit_referral_code" class="form-input">
          </div>
          <div class="form-group">
            <label>دستگاه</label>
            <select name="device_id" id="edit_device_id" class="form-select">
              <option value="">انتخاب</option>
              <?php foreach ($devices as $device): ?>
                <option value="<?= $device['id'] ?>"><?= htmlspecialchars($device['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>مارک</label>
            <select name="brand_id" id="edit_brand_id" class="form-select">
              <option value="">انتخاب</option>
              <?php foreach ($brands as $brand): ?>
                <option value="<?= $brand['id'] ?>"><?= htmlspecialchars($brand['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>گروه</label>
            <select name="group_id" id="edit_group_id" class="form-select">
              <option value="">انتخاب</option>
              <?php foreach ($groups as $group): ?>
                <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>تاریخ ثبت‌نام</label>
            <input type="text" name="registration_date_jalali" id="edit_registration_date_jalali" class="form-input">
          </div>
          <div class="form-group">
            <label>تاریخ خرید</label>
            <input type="text" name="purchase_date_jalali" id="edit_purchase_date_jalali" class="form-input">
          </div>
        </div>
        <div class="form-group">
          <label>آدرس *</label>
          <input type="text" name="address" id="edit_address" class="form-input" required>
        </div>
        <div class="form-group">
          <label>توضیحات</label>
          <textarea name="notes" id="edit_notes" class="form-input form-textarea" rows="3"></textarea>
        </div>
        <div class="modal-actions">
          <button type="submit" class="btn-save">بروزرسانی</button>
          <button type="button" class="btn-cancel" onclick="closeModal('editCustomer')">انصراف</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal افزودن آلارم دستی -->
<div id="addAlarmModal" class="modal">
  <div class="modal-content" style="max-width: 600px;">
    <div class="modal-header" style="background: linear-gradient(135deg, #ec4899 0%, #db2777 100%);">
      <h2>افزودن آلارم دستی</h2>
      <button class="btn-close" onclick="closeModal('addAlarm')">
        <i class="fas fa-times"></i>
      </button>
    </div>
    <div style="padding: 2rem;">
      <form id="addAlarmForm" onsubmit="submitAddAlarm(event)">
        <input type="hidden" name="customer_id" id="alarm_customer_id">
        
        <div class="form-group">
          <label>نام محصول *</label>
          <input type="text" name="product_name" id="alarm_product_name" class="form-input" required placeholder="مثال: فیلتر کوکونات">
        </div>
        
        <div class="form-group">
          <label>تاریخ موعد آلارم (شمسی) *</label>
          <input type="text" name="alarm_date_jalali" id="alarm_date_jalali" class="form-input" required placeholder="1404/08/05" pattern="\d{4}\/\d{1,2}\/\d{1,2}">
          <small style="color: #64748b; font-size: 0.85rem;">فرمت: سال/ماه/روز (مثال: 1404/08/05)</small>
        </div>
        
        <div class="modal-actions">
          <button type="submit" class="btn-save">ذخیره آلارم</button>
          <button type="button" class="btn-cancel" onclick="closeModal('addAlarm')">انصراف</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal ویرایش فاکتور -->
<div id="editInvoiceModal" class="modal">
  <div class="modal-content" style="max-width: 1200px;">
    <div class="modal-header" style="background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);">
      <h2 id="editInvoiceTitle">ویرایش فاکتور</h2>
      <button class="btn-close" onclick="closeModal('editInvoice')">
        <i class="fas fa-times"></i>
      </button>
    </div>
    <div style="padding: 2rem;" id="editInvoiceContent">
      <!-- محتوا با AJAX لود می‌شه -->
    </div>
  </div>
</div>

<!-- Modal کل سوابق -->
<div id="historyModal" class="modal">
  <div class="modal-content">
    <div class="modal-header" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);">
      <h2 id="historyCustomerName">کل سوابق</h2>
      <button class="btn-close" onclick="closeModal('history')">
        <i class="fas fa-times"></i>
      </button>
    </div>

    <div class="tabs">
      <button class="tab-btn active" onclick="switchTab('tab1')">
        <i class="fas fa-file-invoice"></i> آخرین فاکتور
      </button>
      <button class="tab-btn" onclick="switchTab('tab2')">
        <i class="fas fa-bell"></i> آلارم‌ها
      </button>
      <button class="tab-btn" onclick="switchTab('tab3')">
        <i class="fas fa-receipt"></i> همه فاکتورها
      </button>
      <button class="tab-btn" onclick="switchTab('tab4')">
        <i class="fas fa-money-bill-wave"></i> پرداخت‌ها
      </button>
      <button class="tab-btn" onclick="switchTab('tab5')">
        <i class="fas fa-calendar-alt"></i> اقساط
      </button>
      <button class="tab-btn" onclick="switchTab('tab6')">
        <i class="fas fa-sms"></i> پیامک‌ها
      </button>
    </div>

    <div id="tab1" class="tab-content active"><div id="tab1Content"></div></div>
    <div id="tab2" class="tab-content"><div id="tab2Content"></div></div>
    <div id="tab3" class="tab-content"><div id="tab3Content"></div></div>
    <div id="tab4" class="tab-content"><div id="tab4Content"></div></div>
    <div id="tab5" class="tab-content"><div id="tab5Content"></div></div>
    <div id="tab6" class="tab-content"><div id="tab6Content"></div></div>
  </div>
</div>

<script>
let currentCustomers = <?= json_encode($customers) ?>;
let selectedCustomerId = null;
let currentSearchType = 'mobile';
let searchTimeout;

function renderCustomers(customers) {
  const tbody = document.getElementById('customersBody');
  
  if (!customers || customers.length === 0) {
    tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; padding: 2rem; color: #64748b;">نتیجه‌ای یافت نشد</td></tr>';
    return;
  }

  tbody.innerHTML = customers.map(c => {
    let rowClass = '';
    let badgeHTML = '';
    
    if (c.is_bad_debtor == 1) {
      rowClass = 'bad-debtor-row';
      badgeHTML = '<span class="status-badge bad">بدحساب</span>';
    } else if (c.is_bad_debtor == 2) {
      rowClass = 'good-debtor-row';
      badgeHTML = '<span class="status-badge good">خوش‌حساب</span>';
    }
    
    return `
      <tr onclick="selectCustomer(${c.id}, this)" data-customer-id="${c.id}" data-status="${c.is_bad_debtor || 0}" class="${rowClass}">
        <td><input type="radio" name="selected_customer" value="${c.id}" onclick="event.stopPropagation(); selectCustomer(${c.id}, this.closest('tr'))"></td>
        <td>
          ${c.full_name || ''}
          ${badgeHTML}
        </td>
        <td>${c.subscription_code || ''}</td>
        <td>${c.mobile || ''}</td>
        <td>${c.neighborhood || '-'}</td>
        <td>${c.address || ''}</td>
        <td>${c.device_name || '-'}</td>
        <td>${c.registration_date_jalali || '-'}</td>
        <td>${c.purchase_date_jalali || '-'}</td>
      </tr>
    `;
  }).join('');
}

function selectCustomer(customerId, row) {
  document.querySelectorAll('#customersTable tbody tr').forEach(tr => tr.classList.remove('selected'));
  row.classList.add('selected');
  row.querySelector('input[type="radio"]').checked = true;
  
  selectedCustomerId = customerId;
  
  document.getElementById('btnEdit').disabled = false;
  document.getElementById('btnDelete').disabled = false;
  document.getElementById('btnHistory').disabled = false;
  document.getElementById('btnAddAlarm').disabled = false;
  
  // نمایش دکمه‌های وضعیت حساب
  document.getElementById('accountStatusBtns').style.display = 'flex';
}

function setSearchFilter(type) {
  currentSearchType = type;
  
  document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
  document.querySelector(`[data-filter="${type}"]`).classList.add('active');
  
  const placeholders = {
    'name': 'جستجو براساس نام...',
    'code': 'جستجو براساس کد اشتراک...',
    'address': 'جستجو براساس آدرس...',
    'mobile': 'جستجو براساس شماره موبایل...'
  };
  document.getElementById('searchInput').placeholder = placeholders[type];
  
  if (document.getElementById('searchInput').value.trim()) {
    performSearch();
  }
}

function performSearch() {
  const query = document.getElementById('searchInput').value.trim();
  
  if (query.length === 0) {
    renderCustomers(currentCustomers);
    return;
  }
  
  fetch(`customer_dashboard.php?ajax_search=1&q=${encodeURIComponent(query)}&type=${currentSearchType}`)
    .then(response => response.json())
    .then(data => renderCustomers(data.customers));
}

document.getElementById('searchInput').addEventListener('input', function() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(performSearch, 300);
});

function scrollToBottom() {
  document.getElementById('bottomSection').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function openAddCustomerModal() {
  document.getElementById('addCustomerModal').style.display = 'block';
}

function openAddAlarmModal() {
  if (!selectedCustomerId) {
    alert('لطفاً ابتدا یک مشتری را انتخاب کنید');
    return;
  }
  
  document.getElementById('alarm_customer_id').value = selectedCustomerId;
  document.getElementById('addAlarmModal').style.display = 'block';
}

async function submitAddAlarm(e) {
  e.preventDefault();
  
  const formData = new FormData(e.target);
  formData.append('action', 'add_manual_alarm');
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();
  
  if (data.success) {
    showMessage(data.message, 'success');
    closeModal('addAlarm');
    e.target.reset();
    location.reload();
  } else {
    showMessage(data.error, 'error');
  }
}

async function openEditModal() {
  if (!selectedCustomerId) {
    alert('مشتری را انتخاب کنید');
    return;
  }

  const formData = new FormData();
  formData.append('action', 'get_customer');
  formData.append('customer_id', selectedCustomerId);
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();
  
  if (data.success && data.customer) {
    const c = data.customer;
    document.getElementById('edit_customer_id').value = c.id;
    document.getElementById('edit_full_name').value = c.full_name || '';
    document.getElementById('edit_gender').value = c.gender || 'male';
    document.getElementById('edit_subscription_code').value = c.subscription_code || '';
    document.getElementById('edit_mobile').value = c.mobile || '';
    document.getElementById('edit_phone2').value = c.phone2 || '';
    document.getElementById('edit_neighborhood').value = c.neighborhood || '';
    document.getElementById('edit_referral_code').value = c.referral_code || '';
    document.getElementById('edit_address').value = c.address || '';
    document.getElementById('edit_notes').value = c.notes || '';
    document.getElementById('edit_device_id').value = c.device_id || '';
    document.getElementById('edit_brand_id').value = c.brand_id || '';
    document.getElementById('edit_group_id').value = c.group_id || '';
    document.getElementById('edit_registration_date_jalali').value = c.registration_date_jalali || '';
    document.getElementById('edit_purchase_date_jalali').value = c.purchase_date_jalali || '';
    
    document.getElementById('editCustomerModal').style.display = 'block';
  }
}

async function deleteCustomer() {
  if (!selectedCustomerId) {
    alert('مشتری را انتخاب کنید');
    return;
  }

  if (!confirm('حذف شود؟')) return;

  const password = prompt('رمز عبور را وارد کنید:');
  if (password !== 'ALireza12380@@') {
    alert('رمز عبور اشتباه است');
    return;
  }

  const formData = new FormData();
  formData.append('action', 'delete_customer');
  formData.append('customer_id', selectedCustomerId);

  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();

  if (data.success) {
    showMessage('حذف شد', 'success');
    location.reload();
  } else {
    showMessage('خطا', 'error');
  }
}

async function submitAddCustomer(e) {
  e.preventDefault();
  
  const formData = new FormData(e.target);
  formData.append('action', 'add_customer');
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();
  
  if (data.success) {
    showMessage(data.message, 'success');
    closeModal('addCustomer');
    location.reload();
  } else {
    showMessage(data.error, 'error');
  }
}

async function submitEditCustomer(e) {
  e.preventDefault();
  
  const formData = new FormData(e.target);
  formData.append('action', 'edit_customer');
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();
  
  if (data.success) {
    showMessage(data.message, 'success');
    closeModal('editCustomer');
    location.reload();
  } else {
    showMessage(data.error, 'error');
  }
}

async function openHistory() {
  if (!selectedCustomerId) {
    alert('مشتری را انتخاب کنید');
    return;
  }

  const formData = new FormData();
  formData.append('action', 'get_customer_details');
  formData.append('customer_id', selectedCustomerId);
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();
  
  if (data.success) {
    document.getElementById('historyCustomerName').textContent = `کل سوابق: ${data.customer.full_name}`;
    
    renderTab1(data);
    renderTab2(data.alarms);
    renderTab3(data.all_invoices);
    renderTab4(data.payments);
    renderTab5(data.installments);
    renderTab6(data.sms_logs);
    
    document.getElementById('historyModal').style.display = 'block';
  }
}

function renderTab1(data) {
  let html = '';
  
  if (data.last_invoice) {
    html += `
      <div style="background: #fef3c7; padding: 1.5rem; border-radius: 1rem; margin-bottom: 1rem;">
        <h4 style="font-weight: 900; margin-bottom: 1rem;">📄 آخرین فاکتور</h4>
        <p><strong>شماره سند:</strong> ${data.last_invoice.document_number}</p>
        <p><strong>تکنسین:</strong> ${data.last_invoice.technician_name || '-'}</p>
        <p><strong>تاریخ:</strong> ${data.last_invoice.created_at}</p>
        <p><strong>مبلغ:</strong> ${parseInt(data.last_invoice.total_amount).toLocaleString('fa-IR')} تومان</p>
        <p><strong>تعداد:</strong> ${data.last_invoice.items_count}</p>
      </div>
    `;
  }
  
  if (data.warranties && data.warranties.length > 0) {
    html += '<h4 style="font-weight: 900; margin: 1.5rem 0 1rem;">🛡️ گارانتی‌ها</h4>';
    data.warranties.forEach(w => {
      html += `
        <div style="background: #dbeafe; padding: 1rem; border-radius: 0.75rem; margin-bottom: 0.75rem;">
          <p><strong>${w.product_name}</strong></p>
          <p style="font-size: 0.9rem; color: #1e40af;">شروع: ${w.warranty_start_jalali} | پایان: ${w.warranty_end_jalali}</p>
        </div>
      `;
    });
  }
  
  // نمایش آلارم‌های مرتبط با فاکتور
  if (data.alarms && data.alarms.length > 0) {
    html += '<h4 style="font-weight: 900; margin: 1.5rem 0 1rem;">🔔 آلارم‌های فاکتور</h4>';
    data.alarms.forEach(a => {
      const statusColor = a.sms_sent ? '#059669' : '#dc2626';
      const statusText = a.sms_sent ? '✓ پیامک ارسال شده' : '✗ پیامک ارسال نشده';
      html += `
        <div style="background: #fee2e2; padding: 1rem; border-radius: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #ef4444;">
          <p><strong>${a.product_name}</strong></p>
          <p style="font-size: 0.9rem; color: #b91c1c;">تاریخ: ${a.alarm_date_jalali} | وضعیت: ${a.status}</p>
          <p style="font-size: 0.85rem; color: ${statusColor}; font-weight: 600;">${statusText}</p>
          ${a.notes ? `<p style="font-size: 0.85rem; color: #dc2626; margin-top: 0.5rem;">${a.notes}</p>` : ''}
        </div>
      `;
    });
  }
  
  document.getElementById('tab1Content').innerHTML = html || '<p style="text-align: center; padding: 2rem; color: #64748b;">اطلاعاتی موجود نیست</p>';
}

function renderTab2(alarms) {
  let html = '';
  if (alarms && alarms.length > 0) {
    alarms.forEach(a => {
      const statusColor = a.sms_sent ? '#059669' : '#dc2626';
      const statusText = a.sms_sent ? '✓ پیامک ارسال شده' : '✗ پیامک ارسال نشده';
      html += `
        <div style="background: #fee2e2; padding: 1rem; border-radius: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #ef4444;">
          <p><strong>${a.product_name}</strong></p>
          <p style="font-size: 0.9rem; color: #b91c1c;">تاریخ: ${a.alarm_date_jalali} | وضعیت: ${a.status}</p>
          <p style="font-size: 0.85rem; color: ${statusColor}; font-weight: 600;">${statusText}</p>
          ${a.notes ? `<p style="font-size: 0.85rem; color: #dc2626; margin-top: 0.5rem;">${a.notes}</p>` : ''}
        </div>
      `;
    });
  } else {
    html = '<p style="text-align: center; padding: 2rem; color: #64748b;">آلارمی ثبت نشده</p>';
  }
  document.getElementById('tab2Content').innerHTML = html;
}

function renderTab3(invoices) {
  let html = '';
  
  if (invoices && invoices.length > 0) {
    invoices.forEach(inv => {
      const isUsed = inv.is_used == 1;
      
      html += `
        <div class="invoice-card ${isUsed ? 'used' : ''}">
          ${isUsed ? '<div style="position: absolute; top: 1rem; left: 1rem; background: #ef4444; color: white; padding: 0.25rem 0.75rem; border-radius: 1rem; font-size: 0.7rem; font-weight: 700;">استفاده شده</div>' : ''}
          
          <div class="invoice-header">
            <div class="invoice-number">
              <i class="fas fa-file-alt"></i>
              سند: ${inv.document_number}
            </div>
            <div class="invoice-date">
              <i class="fas fa-calendar"></i>
              ${inv.created_at}
            </div>
          </div>
          
          <div class="invoice-info">
            <div class="info-row">
              <i class="fas fa-user-tie" style="color: #3b82f6;"></i>
              تکنسین: ${inv.technician_name || '-'}
            </div>
            <div class="info-row">
              <i class="fas fa-mobile-alt" style="color: #10b981;"></i>
              ${inv.mobile}
            </div>
          </div>
          
          ${inv.items && inv.items.length > 0 ? `
            <div class="invoice-items">
              <h5 style="font-weight: 700; margin-bottom: 0.75rem; color: #92400e;">
                <i class="fas fa-list"></i> آیتم‌ها (${inv.items.length})
              </h5>
              ${inv.items.map(item => `
                <div class="item-row">
                  <span style="font-weight: 600;">${item.name} ${item.quantity > 1 ? `×${item.quantity}` : ''}</span>
                  <span style="color: #059669; font-weight: 700;">${parseInt(item.price * item.quantity).toLocaleString('fa-IR')} تومان</span>
                </div>
              `).join('')}
            </div>
          ` : ''}
          
          <div style="background: white; border-radius: 0.75rem; padding: 1rem; text-align: center; margin-bottom: 1rem;">
            <strong style="font-size: 1.1rem; color: #b45309;">
              جمع: ${parseInt(inv.total_amount).toLocaleString('fa-IR')} تومان
            </strong>
          </div>
          
          ${!isUsed ? `
            <div class="invoice-actions">
              <button class="action-btn btn-print" onclick="window.open('print_invoice.php?id=${inv.id}', '_blank')">
                <i class="fas fa-print"></i> پرینت
              </button>
              <button class="action-btn btn-edit-invoice" onclick="openEditInvoiceModal(${inv.id})">
                <i class="fas fa-edit"></i> ویرایش
              </button>
              <button class="action-btn btn-delete-invoice" onclick="deleteInvoice(${inv.id})">
                <i class="fas fa-trash"></i> حذف
              </button>
            </div>
          ` : `
            <div class="invoice-actions">
              <button class="action-btn btn-print" onclick="window.open('print_invoice.php?id=${inv.id}', '_blank')">
                <i class="fas fa-print"></i> پرینت
              </button>
            </div>
          `}
        </div>
      `;
    });
  } else {
    html = '<p style="text-align: center; padding: 2rem; color: #64748b;">فاکتوری ثبت نشده</p>';
  }
  
  document.getElementById('tab3Content').innerHTML = html;
}

function renderTab4(payments) {
  let html = '<table style="width: 100%; border-collapse: collapse;">';
  html += '<thead><tr style="background: #22c55e; color: white;"><th style="padding: 0.75rem;">سند</th><th>نوع</th><th>مبلغ</th><th>تاریخ</th><th>وضعیت</th></tr></thead><tbody>';
  
  if (payments && payments.length > 0) {
    const paymentTypes = { cash: 'نقد', card: 'کارت', check: 'چک', installment: 'قسط' };
    payments.forEach(p => {
      html += `
        <tr style="border-bottom: 1px solid #e5e7eb;">
          <td style="padding: 0.75rem;">${p.document_number}</td>
          <td>${paymentTypes[p.payment_type] || p.payment_type}</td>
          <td>${parseInt(p.amount).toLocaleString('fa-IR')}</td>
          <td>${p.payment_date_jalali || p.payment_date}</td>
          <td>${p.is_received ? '✅ دریافت شده' : '⏳ در انتظار'}</td>
        </tr>
      `;
    });
  } else {
    html += '<tr><td colspan="5" style="text-align: center; padding: 2rem; color: #64748b;">پرداختی ثبت نشده</td></tr>';
  }
  
  html += '</tbody></table>';
  document.getElementById('tab4Content').innerHTML = html;
}

function renderTab5(installments) {
  let html = '<table style="width: 100%; border-collapse: collapse;">';
  html += '<thead><tr style="background: #22c55e; color: white;"><th style="padding: 0.75rem;">سند</th><th>نوع</th><th>مبلغ</th><th>سررسید</th><th>وضعیت</th></tr></thead><tbody>';
  
  if (installments && installments.length > 0) {
    const paymentTypes = { check: 'چک', installment: 'قسط' };
    installments.forEach(i => {
      html += `
        <tr style="border-bottom: 1px solid #e5e7eb;">
          <td style="padding: 0.75rem;">${i.document_number}</td>
          <td>${paymentTypes[i.payment_type]}</td>
          <td>${parseInt(i.amount).toLocaleString('fa-IR')}</td>
          <td>${i.payment_date_jalali || i.payment_date}</td>
          <td>${i.is_received ? '✅ دریافت شده' : '⏳ معوق'}</td>
        </tr>
      `;
    });
  } else {
    html += '<tr><td colspan="5" style="text-align: center; padding: 2rem; color: #64748b;">قسطی ثبت نشده</td></tr>';
  }
  
  html += '</tbody></table>';
  document.getElementById('tab5Content').innerHTML = html;
}

function renderTab6(smsLogs) {
  let html = '';
  if (smsLogs && smsLogs.length > 0) {
    smsLogs.forEach(sms => {
      const statusColor = sms.status === 'sent' ? '#059669' : '#dc2626';
      const statusIcon = sms.status === 'sent' ? '✓' : '✗';
      const statusText = sms.status === 'sent' ? 'موفق' : 'ناموفق';
      
      html += `
        <div style="background: #f0f9ff; padding: 1rem; border-radius: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #0ea5e9;">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
            <p style="font-weight: 700; margin: 0;">${sms.message_title || 'پیامک'}</p>
            <span style="color: ${statusColor}; font-weight: 700; font-size: 0.9rem;">${statusIcon} ${statusText}</span>
          </div>
          <p style="font-size: 0.9rem; color: #0369a1; margin-bottom: 0.5rem;">تاریخ: ${sms.sent_at}</p>
          <p style="font-size: 0.85rem; color: #64748b; margin: 0; padding: 0.5rem; background: white; border-radius: 0.5rem;">${sms.message_text}</p>
        </div>
      `;
    });
  } else {
    html = '<p style="text-align: center; padding: 2rem; color: #64748b;">پیامکی ارسال نشده</p>';
  }
  
  document.getElementById('tab6Content').innerHTML = html;
}

// (ادامه از بخش قبل...)

async function openEditInvoiceModal(invoiceId) {
  const formData = new FormData();
  formData.append('action', 'get_invoice');
  formData.append('invoice_id', invoiceId);
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();
  
  if (data.success && data.invoice) {
    const inv = data.invoice;
    document.getElementById('editInvoiceTitle').textContent = `ویرایش فاکتور: ${inv.document_number}`;
    
    // ساخت فرم ویرایش (ساده‌شده)
    let html = `
      <form id="editInvoiceForm" onsubmit="submitEditInvoice(event, ${invoiceId})">
        <div class="form-group">
          <label>نام مشتری</label>
          <input type="text" name="customer_name" class="form-input" value="${inv.customer_name}" required>
        </div>
        <div class="form-grid">
          <div class="form-group">
            <label>کد اشتراک</label>
            <input type="text" name="subscription_code" class="form-input" value="${inv.subscription_code || ''}">
          </div>
          <div class="form-group">
            <label>موبایل</label>
            <input type="text" name="mobile" class="form-input" value="${inv.mobile || ''}">
          </div>
        </div>
        <div class="form-group">
          <label>آدرس</label>
          <input type="text" name="address" class="form-input" value="${inv.address || ''}">
        </div>
        <div class="form-group">
          <label>شماره سند</label>
          <input type="text" name="document_number" class="form-input" value="${inv.document_number}" required>
        </div>
        
        <h4 style="font-weight: 900; margin: 1.5rem 0 1rem;">آیتم‌ها</h4>
        <div id="editInvoiceItems">
          ${inv.items.map((item, idx) => `
            <div style="background: #f9fafb; padding: 1rem; border-radius: 0.75rem; margin-bottom: 0.75rem;">
              <div style="display: flex; gap: 1rem; align-items: center;">
                <input type="text" value="${item.name}" readonly style="flex: 2; padding: 0.5rem; border: 1px solid #e2e8f0; border-radius: 0.5rem;">
                <input type="number" name="items[${idx}][quantity]" value="${item.quantity}" min="1" required style="width: 80px; padding: 0.5rem; border: 1px solid #e2e8f0; border-radius: 0.5rem;">
                <input type="number" name="items[${idx}][price]" value="${item.price}" min="0" required style="flex: 1; padding: 0.5rem; border: 1px solid #e2e8f0; border-radius: 0.5rem;">
                <input type="hidden" name="items[${idx}][name]" value="${item.name}">
                <input type="hidden" name="items[${idx}][category]" value="${item.category}">
              </div>
            </div>
          `).join('')}
        </div>
        
        <div class="modal-actions">
          <button type="submit" class="btn-save">ذخیره</button>
          <button type="button" class="btn-cancel" onclick="closeModal('editInvoice')">انصراف</button>
        </div>
      </form>
    `;
    
    document.getElementById('editInvoiceContent').innerHTML = html;
    document.getElementById('editInvoiceModal').style.display = 'block';
  }
}

async function submitEditInvoice(e, invoiceId) {
  e.preventDefault();
  
  const form = e.target;
  const formData = new FormData(form);
  
  const items = [];
  const itemInputs = document.querySelectorAll('#editInvoiceItems > div');
  itemInputs.forEach((div, idx) => {
    items.push({
      name: form.elements[`items[${idx}][name]`].value,
      price: parseInt(form.elements[`items[${idx}][price]`].value),
      quantity: parseInt(form.elements[`items[${idx}][quantity]`].value),
      category: form.elements[`items[${idx}][category]`].value
    });
  });
  
  const data = {
    action: 'edit_invoice',
    invoice_id: invoiceId,
    customer_name: formData.get('customer_name'),
    subscription_code: formData.get('subscription_code'),
    mobile: formData.get('mobile'),
    address: formData.get('address'),
    document_number: formData.get('document_number'),
    items: JSON.stringify(items)
  };
  
  const postData = new FormData();
  Object.keys(data).forEach(key => postData.append(key, data[key]));
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: postData });
  const result = await response.json();
  
  if (result.success) {
    showMessage(result.message, 'success');
    closeModal('editInvoice');
    location.reload();
  } else {
    showMessage(result.error, 'error');
  }
}

async function deleteInvoice(invoiceId) {
  if (!confirm('حذف فاکتور؟')) return;

  const password = prompt('رمز عبور را وارد کنید:');
  if (password !== 'ALireza12380@@') {
    alert('رمز عبور اشتباه است');
    return;
  }

  const formData = new FormData();
  formData.append('action', 'delete_invoice');
  formData.append('invoice_id', invoiceId);

  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();

  if (data.success) {
    showMessage('فاکتور حذف شد', 'success');
    location.reload();
  } else {
    showMessage('خطا', 'error');
  }
}

function switchTab(tabId) {
  document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
  document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
  
  event.target.classList.add('active');
  document.getElementById(tabId).classList.add('active');
}

function closeModal(type) {
  document.getElementById(type + 'Modal').style.display = 'none';
}

function showMessage(text, type) {
  const msg = document.createElement('div');
  msg.className = `message ${type}`;
  msg.textContent = text;
  document.body.appendChild(msg);
  
  setTimeout(() => {
    msg.style.opacity = '0';
    setTimeout(() => msg.remove(), 500);
  }, 3000);
}

window.onclick = e => {
  if (e.target.classList.contains('modal')) {
    e.target.style.display = 'none';
  }
}
async function setAccountStatus(status) {
  if (!selectedCustomerId) {
    alert('مشتری را انتخاب کنید');
    return;
  }

  const formData = new FormData();
  formData.append('action', 'set_account_status');
  formData.append('customer_id', selectedCustomerId);
  formData.append('status', status);
  
  const response = await fetch('customer_dashboard.php', { method: 'POST', body: formData });
  const data = await response.json();
  
  if (data.success) {
    showMessage(data.message, 'success');
    
    // بروزرسانی ظاهر ردیف
    const row = document.querySelector(`tr[data-customer-id="${selectedCustomerId}"]`);
    row.classList.remove('bad-debtor-row', 'good-debtor-row');
    row.dataset.status = status;
    
    // حذف بج قبلی
    const oldBadge = row.querySelector('.status-badge');
    if (oldBadge) oldBadge.remove();
    
    const nameCell = row.querySelector('td:nth-child(2)');
    
    if (status == 1) {
      row.classList.add('bad-debtor-row');
      nameCell.innerHTML += '<span class="status-badge bad">بدحساب</span>';
    } else if (status == 2) {
      row.classList.add('good-debtor-row');
      nameCell.innerHTML += '<span class="status-badge good">خوش‌حساب</span>';
    }
  } else {
    showMessage(data.error, 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  renderCustomers(currentCustomers);
});
</script>
</body>
</html>
