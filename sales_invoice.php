<?php
// sales_invoice.php - نسخه کامل با پشتیبانی کامپوننت‌ها و کنترل وضعیت آلارم
session_start();
require "config.php";

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// بررسی دسترسی برای تکنسین و ادمین
if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ["technician", "admin"])) {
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

function get_persian_date($date = null) {
    if ($date === null) {
        $date = date('Y-m-d');
    }
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    
    $persian_months = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر',
        5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان',
        9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'
    ];
    
    return $jd . ' ' . $persian_months[$jm] . ' ' . $jy;
}

function get_persian_weekday($date = null) {
    if ($date === null) {
        $date = date('Y-m-d');
    }
    $weekday = date('w', strtotime($date));
    $persian_weekdays = [
        0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه',
        4 => 'پنج‌شنبه', 5 => 'جمعه', 6 => 'شنبه'
    ];
    return $persian_weekdays[$weekday];
}

function get_jalali_date_formatted($date) {
    list($year, $month, $day) = explode('-', $date);
    list($jy, $jm, $jd) = gregorian_to_jalali($year, $month, $day);
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

function add_months_to_date($date, $months) {
    return date('Y-m-d', strtotime("$date +$months months"));
}

// تابع تبدیل تاریخ شمسی به میلادی
function jalali_to_gregorian($j_y, $j_m, $j_d) {
    $g_days_in_month = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;
    
    $j_day_no = 365 * $jy + ((int)($jy / 33)) * 8 + (int)((($jy % 33) + 3) / 4);
    for ($i = 0; $i < $jm; ++$i)
        $j_day_no += ($i < 6) ? 31 : 30;
    
    $j_day_no += $jd;
    
    $g_day_no = $j_day_no + 79;
    
    $gy = 1600 + 400 * ((int)($g_day_no / 146097));
    $g_day_no %= 146097;
    
    $flag = true;
    if ($g_day_no >= 36525) {
        $g_day_no--;
        $gy += 100 * ((int)($g_day_no / 36524));
        $g_day_no %= 36524;
        
        if ($g_day_no >= 365) $g_day_no++;
        else $flag = false;
    }
    
    if ($flag) {
        $gy += 4 * ((int)($g_day_no / 1461));
        $g_day_no %= 1461;
        if ($g_day_no >= 366) {
            $flag = false;
            $g_day_no--;
            $gy += (int)($g_day_no / 365);
            $g_day_no = ($g_day_no % 365);
        }
    }
    
    if ($flag) $gm = 0;
    else {
        for ($gm = 0; $gm < 13; $gm++) {
            $v = ($gm == 1) ? (($gy % 4 == 0 && $gy % 100 != 0) || $gy % 400 == 0) ? 29 : 28 : $g_days_in_month[$gm];
            if ($g_day_no <= $v) break;
            $g_day_no -= $v;
        }
    }
    return [$gy, $gm + 1, $g_day_no];
}

// دریافت آیتم‌های موجودی انبار
$stmtInventory = $pdo->query("SELECT id, name, price FROM inventory ORDER BY name");
$inventoryItems = $stmtInventory->fetchAll(PDO::FETCH_ASSOC);

// API برای بررسی وضعیت شماره سند
if (isset($_GET['check_document']) && !empty($_GET['document_number'])) {
    header('Content-Type: application/json');
    $document_number = trim($_GET['document_number']);
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM sales_invoices WHERE document_number = ?");
    $stmt->execute([$document_number]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result['count'] > 0) {
        echo json_encode(['exists' => true, 'message' => 'این شماره سند قبلاً استفاده شده است']);
    } else {
        echo json_encode(['exists' => false, 'message' => 'این شماره سند قابل استفاده است']);
    }
    exit;
}

// ⭐ بررسی وضعیت سیستم آلارم
$stmt = $pdo->query("SELECT is_alarm_system_active FROM alarm_system_settings LIMIT 1");
$alarmSystemActive = $stmt ? (bool)$stmt->fetchColumn() : true;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $customer_name = trim($_POST["customer_name"] ?? "");
    $subscription_code = trim($_POST["subscription_code"] ?? "");
    $mobile = trim($_POST["mobile"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $document_number = trim($_POST["document_number"] ?? "");
    $invoice_date_jalali = trim($_POST["invoice_date_jalali"] ?? "");
    $print_copies = (int)($_POST["print_copies"] ?? 1);
    $action = $_POST["action"] ?? "save";
    
    // تبدیل تاریخ فاکتور شمسی به میلادی
    $invoice_date = date('Y-m-d');
    if (!empty($invoice_date_jalali) && preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $invoice_date_jalali, $matches)) {
        list($jy, $jm, $jd) = [(int)$matches[1], (int)$matches[2], (int)$matches[3]];
        list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
        $invoice_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }
    
    // دریافت اطلاعات پرداخت و تخفیف
    $discount_amount = (float)($_POST["discount_amount"] ?? 0);
    $is_fully_paid = isset($_POST["is_fully_paid"]) ? 1 : 0;
    $payments = $_POST["payments"] ?? [];

    $items = $_POST["items"] ?? [];
    $item_alarms = $_POST["item_alarms"] ?? [];

    error_log("=== شروع پردازش فاکتور ===");
    error_log("📦 تعداد آیتم‌های دریافتی: " . count($items));
    error_log("👤 مشتری: {$customer_name}");
    error_log("📅 تاریخ فاکتور: {$invoice_date_jalali} -> {$invoice_date}");
    error_log("💰 تخفیف: {$discount_amount}");
    error_log("✅ تسویه کامل: " . ($is_fully_paid ? 'بله' : 'خیر'));
    error_log("💳 تعداد پرداخت‌ها: " . count($payments));
    error_log("🔔 وضعیت سیستم آلارم: " . ($alarmSystemActive ? 'فعال ✓' : 'غیرفعال ✗'));

    if ($customer_name === "" || $document_number === "" || count($items) === 0) {
        $_SESSION["error"] = "لطفا نام مشتری، شماره سند و حداقل یک آیتم را وارد کنید.";
        header("Location: sales_invoice.php");
        exit;
    }

    // بررسی گروه مشتری (آیا همکار است؟)
    $stmtCustomer = $pdo->prepare("SELECT group_id FROM customers WHERE subscription_code = ? OR mobile = ? LIMIT 1");
    $stmtCustomer->execute([$subscription_code, $mobile]);
    $customerData = $stmtCustomer->fetch(PDO::FETCH_ASSOC);
    
    $isPartnerGroup = false;
    if ($customerData && $customerData['group_id']) {
        $stmtGroup = $pdo->prepare("SELECT name FROM customer_groups WHERE id = ?");
        $stmtGroup->execute([$customerData['group_id']]);
        $groupData = $stmtGroup->fetch(PDO::FETCH_ASSOC);
        if ($groupData && strtolower($groupData['name']) === 'همکار') {
            $isPartnerGroup = true;
            error_log("🤝 مشتری از گروه همکار است - آلارم ثبت نمی‌شود");
        }
    }

    $filteredItems = [];
    foreach ($items as $key => $item) {
        $name = trim($item["name"] ?? "");
        if ($name === "") {
            continue;
        }
        
        if ((isset($item['selected']) && $item['selected'] == '1') || (isset($item['manual']) && $item['manual'] == '1')) {
            $filteredItems[] = $item;
        }
    }

    if (count($filteredItems) === 0) {
        $_SESSION["error"] = "لطفا حداقل یک آیتم را انتخاب یا اضافه کنید.";
        header("Location: sales_invoice.php");
        exit;
    }

    try {
        $pdo->beginTransaction();

        // بررسی تکراری نبودن شماره سند
        $stmtCheck = $pdo->prepare("SELECT id FROM sales_invoices WHERE document_number = ?");
        $stmtCheck->execute([$document_number]);
        if ($stmtCheck->fetch()) {
            throw new Exception("شماره سند تکراری است. این شماره قبلاً استفاده شده است.");
        }

        // محاسبه جمع کل آیتم‌ها
        $total_amount = 0;
        foreach ($filteredItems as $item) {
            $price = (int)($item["price"] ?? 0);
            $quantity = (int)($item["quantity"] ?? 1);
            $total_amount += ($price * $quantity);
        }

        // محاسبه مبالغ پرداخت
        $paid_amount = 0;
        foreach ($payments as $payment) {
            if (!empty($payment['amount']) && $payment['amount'] > 0) {
                $paid_amount += (float)$payment['amount'];
            }
        }

        $payable_amount = $total_amount - $discount_amount;
        $remaining_amount = $payable_amount - $paid_amount;

        // تعیین وضعیت تسویه
        if ($is_fully_paid || $remaining_amount <= 0) {
            $settlement_status = 'settled';
            $is_fully_paid = 1;
            $settled_by = $_SESSION["user_id"];
            $settled_at = date('Y-m-d H:i:s');
        } elseif ($paid_amount > 0) {
            $settlement_status = 'partial';
            $settled_by = null;
            $settled_at = null;
        } else {
            $settlement_status = 'unsettled';
            $settled_by = null;
            $settled_at = null;
        }

        // درج فاکتور جدید با تاریخ فاکتور
        $stmt = $pdo->prepare("
            INSERT INTO sales_invoices 
            (technician_id, document_number, invoice_date, invoice_date_jalali, customer_name, subscription_code, mobile, address, 
             total_amount, discount_amount, paid_amount, remaining_amount, 
             is_fully_paid, settlement_status, settled_by, settled_at, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $_SESSION["user_id"], 
            $document_number,
            $invoice_date,
            $invoice_date_jalali,
            $customer_name, 
            $subscription_code, 
            $mobile, 
            $address,
            $total_amount,
            $discount_amount,
            $paid_amount,
            $remaining_amount,
            $is_fully_paid,
            $settlement_status,
            $settled_by,
            $settled_at
        ]);
        $invoice_id = $pdo->lastInsertId();

        error_log("✅ فاکتور ثبت شد با ID: {$invoice_id}");

        // آماده‌سازی Statement ها
        $stmtItem = $pdo->prepare("INSERT INTO sales_invoice_items (invoice_id, name, price, quantity, category) VALUES (?, ?, ?, ?, ?)");
        $stmtPayment = $pdo->prepare("
            INSERT INTO invoice_payments 
            (invoice_id, payment_type, amount, payment_date, payment_date_jalali, 
             check_number, check_bank_name, check_branch, check_account_number, check_amount_rial,
             status, is_received, received_at, notes, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        // ⭐ Statement آلارم فقط در صورت فعال بودن سیستم
        $stmtAlarm = null;
        if ($alarmSystemActive) {
            $stmtAlarm = $pdo->prepare("INSERT INTO customer_alarms (invoice_id, customer_name, subscription_code, mobile, address, product_name, product_category, quantity, alarm_date, alarm_date_jalali, alarm_config_index, status, sms_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'پیگیری نشده', 'pending', NOW())");
        }
        
        $stmtWarranty = $pdo->prepare("INSERT INTO customer_product_warranties (invoice_id, customer_name, subscription_code, mobile, product_name, warranty_start_date, warranty_end_date, warranty_start_jalali, warranty_end_jalali, warranty_months, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");

        $alarmCount = 0;
        $warrantyCount = 0;
        $hasCheckPayment = false;
        $hasInstallmentPayment = false;

        // ثبت آیتم‌های فاکتور
        foreach ($filteredItems as $idx => $item) {
            $name = trim($item["name"] ?? "");
            $price = (int)($item["price"] ?? 0);
            $quantity = (int)($item["quantity"] ?? 1);
            $category = $item["category"] ?? "manual";
            
            $product_id = null;
            if (isset($item["product_id"]) && $item["product_id"] !== '' && $item["product_id"] !== 'undefined' && $item["product_id"] !== 'null') {
                $product_id = (int)$item["product_id"];
            }

            if ($name === "") continue;

            // ثبت آیتم فاکتور
            $stmtItem->execute([$invoice_id, $name, $price, $quantity, $category]);

            // ⭐⭐⭐ بررسی آلارم و گارانتی (فقط اگر سیستم فعال و مشتری همکار نباشد)
            if ($alarmSystemActive && !$isPartnerGroup && $product_id && $product_id > 0) {
                error_log("🔍 پردازش آلارم برای محصول ID: {$product_id} (سیستم فعال است)");
                
                $stmtProduct = $pdo->prepare("SELECT alarm_configs, warranty_months, category_id FROM products WHERE id = ?");
                $stmtProduct->execute([$product_id]);
                $productData = $stmtProduct->fetch(PDO::FETCH_ASSOC);

                if ($productData) {
                    // دریافت نام دسته‌بندی
                    $categoryId = $productData['category_id'];
                    $stmtCat = $pdo->prepare("SELECT name FROM categories WHERE id = ?");
                    $stmtCat->execute([$categoryId]);
                    $categoryName = $stmtCat->fetchColumn();

                    // ⭐ پردازش آلارم‌های محصول اصلی
                    $alarmConfigs = [];
                    if (!empty($productData['alarm_configs'])) {
                        $decoded = json_decode($productData['alarm_configs'], true);
                        if (is_array($decoded)) {
                            $alarmConfigs = $decoded;
                        }
                    }

                    // دریافت تنظیمات آلارم از فرم (اگر ارسال شده باشد)
                    $itemAlarmData = $item_alarms[$idx] ?? [];
                    
                    if (!empty($alarmConfigs)) {
                        foreach ($alarmConfigs as $configIndex => $alarmConfig) {
                            $isAlarmEnabled = true;
                            $alarmMonths = $alarmConfig['months'];
                            
                            // اگر از فرم ارسال شده، از مقادیر فرم استفاده کن
                            if (isset($itemAlarmData[$configIndex])) {
                                $isAlarmEnabled = ($itemAlarmData[$configIndex]['enabled'] == '1');
                                $alarmMonths = (int)($itemAlarmData[$configIndex]['months'] ?? $alarmConfig['months']);
                            }
                            
                            if ($isAlarmEnabled && $alarmMonths > 0) {
                                $today = date('Y-m-d');
                                $alarm_date = add_months_to_date($today, $alarmMonths);
                                $alarm_date_jalali = get_jalali_date_formatted($alarm_date);

                                // منطق تجمیع برای تعداد >= 2
                                if ($quantity >= 2) {
                                    $stmtCheckExisting = $pdo->prepare("
                                        SELECT id, product_name, quantity FROM customer_alarms 
                                        WHERE subscription_code = ? 
                                        AND product_category = ? 
                                        AND alarm_config_index = ?
                                        AND is_replaced = 0
                                        LIMIT 1
                                    ");
                                    $stmtCheckExisting->execute([$subscription_code, $categoryName, $configIndex]);
                                    $existingAlarm = $stmtCheckExisting->fetch(PDO::FETCH_ASSOC);

                                    if ($existingAlarm) {
                                        $stmtUpdate = $pdo->prepare("
                                            UPDATE customer_alarms 
                                            SET product_name = ?, 
                                                alarm_date = ?, 
                                                alarm_date_jalali = ?,
                                                quantity = ?,
                                                notes = CONCAT(IFNULL(notes, ''), ' | بروزرسانی شده از فاکتور ', ?),
                                                updated_at = NOW()
                                            WHERE id = ?
                                        ");
                                        $stmtUpdate->execute([$name, $alarm_date, $alarm_date_jalali, $quantity, $document_number, $existingAlarm['id']]);
                                        error_log("🔄 آلارم بروزرسانی شد: {$name} (تعداد: {$quantity})");
                                    } else {
                                        $notes = "تعداد: {$quantity}";
                                        $stmtAlarm->execute([
                                            $invoice_id,
                                            $customer_name,
                                            $subscription_code,
                                            $mobile,
                                            $address,
                                            $name,
                                            $categoryName,
                                            $quantity,
                                            $alarm_date,
                                            $alarm_date_jalali,
                                            $configIndex
                                        ]);
                                        $alarm_id = $pdo->lastInsertId();
                                        $pdo->prepare("UPDATE customer_alarms SET notes = ? WHERE id = ?")->execute([$notes, $alarm_id]);
                                        error_log("✅ آلارم جدید ثبت شد: {$name} (تعداد: {$quantity})");
                                    }
                                } else {
                                    $stmtCheckExisting = $pdo->prepare("
                                        SELECT id, product_name FROM customer_alarms 
                                        WHERE subscription_code = ? 
                                        AND product_category = ? 
                                        AND alarm_config_index = ?
                                        AND is_replaced = 0
                                        LIMIT 1
                                    ");
                                    $stmtCheckExisting->execute([$subscription_code, $categoryName, $configIndex]);
                                    $existingAlarm = $stmtCheckExisting->fetch(PDO::FETCH_ASSOC);

                                    if ($existingAlarm && $name !== $existingAlarm['product_name']) {
                                        $stmtUpdate = $pdo->prepare("
                                            UPDATE customer_alarms 
                                            SET product_name = ?, 
                                                alarm_date = ?, 
                                                alarm_date_jalali = ?,
                                                quantity = ?,
                                                notes = CONCAT(IFNULL(notes, ''), ' | جایگزین شده از فاکتور ', ?),
                                                updated_at = NOW()
                                            WHERE id = ?
                                        ");
                                        $stmtUpdate->execute([$name, $alarm_date, $alarm_date_jalali, $quantity, $document_number, $existingAlarm['id']]);
                                        error_log("🔄 آلارم جایگزین شد: {$existingAlarm['product_name']} → {$name}");
                                    } else {
                                        $stmtAlarm->execute([
                                            $invoice_id,
                                            $customer_name,
                                            $subscription_code,
                                            $mobile,
                                            $address,
                                            $name,
                                            $categoryName,
                                            $quantity,
                                            $alarm_date,
                                            $alarm_date_jalali,
                                            $configIndex
                                        ]);
                                        error_log("✅ آلارم جدید ثبت شد: {$name}");
                                    }
                                }
                                
                                $alarmCount++;
                            }
                        }
                    }

                    // ⭐⭐ پردازش کامپوننت‌ها و آلارم‌های آنها
                    $stmtComponents = $pdo->prepare("
                        SELECT pc.quantity as comp_quantity, p.id as comp_id, p.name as comp_name, 
                               p.alarm_configs as comp_alarm_configs, c.name as comp_category
                        FROM product_components pc
                        JOIN products p ON pc.component_product_id = p.id
                        LEFT JOIN categories c ON p.category_id = c.id
                        WHERE pc.parent_product_id = ?
                    ");
                    $stmtComponents->execute([$product_id]);
                    $components = $stmtComponents->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($components as $component) {
                        $compAlarmConfigs = [];
                        if (!empty($component['comp_alarm_configs'])) {
                            $decoded = json_decode($component['comp_alarm_configs'], true);
                            if (is_array($decoded)) {
                                $compAlarmConfigs = $decoded;
                            }
                        }

                        if (!empty($compAlarmConfigs)) {
                            foreach ($compAlarmConfigs as $compConfigIndex => $compAlarmConfig) {
                                $compAlarmMonths = $compAlarmConfig['months'];
                                if ($compAlarmMonths > 0) {
                                    $today = date('Y-m-d');
                                    $comp_alarm_date = add_months_to_date($today, $compAlarmMonths);
                                    $comp_alarm_date_jalali = get_jalali_date_formatted($comp_alarm_date);
                                    
                                    $compQuantity = $component['comp_quantity'] * $quantity;

                                    // منطق تجمیع برای کامپوننت‌ها
                                    if ($compQuantity >= 2) {
                                        $stmtCheckExisting = $pdo->prepare("
                                            SELECT id, product_name, quantity FROM customer_alarms 
                                            WHERE subscription_code = ? 
                                            AND product_category = ? 
                                            AND alarm_config_index = ?
                                            AND is_replaced = 0
                                            LIMIT 1
                                        ");
                                        $stmtCheckExisting->execute([$subscription_code, $component['comp_category'], $compConfigIndex]);
                                        $existingAlarm = $stmtCheckExisting->fetch(PDO::FETCH_ASSOC);

                                        if ($existingAlarm) {
                                            $stmtUpdate = $pdo->prepare("
                                                UPDATE customer_alarms 
                                                SET product_name = ?, 
                                                    alarm_date = ?, 
                                                    alarm_date_jalali = ?,
                                                    quantity = ?,
                                                    notes = CONCAT(IFNULL(notes, ''), ' | بروزرسانی از کامپوننت فاکتور ', ?),
                                                    updated_at = NOW()
                                                WHERE id = ?
                                            ");
                                            $stmtUpdate->execute([$component['comp_name'], $comp_alarm_date, $comp_alarm_date_jalali, $compQuantity, $document_number, $existingAlarm['id']]);
                                            error_log("🔧🔄 آلارم کامپوننت بروزرسانی شد: {$component['comp_name']} (تعداد: {$compQuantity})");
                                        } else {
                                            $comp_notes = "کامپوننت {$name} - تعداد: {$compQuantity}";
                                            $stmtAlarm->execute([
                                                $invoice_id,
                                                $customer_name,
                                                $subscription_code,
                                                $mobile,
                                                $address,
                                                $component['comp_name'],
                                                $component['comp_category'],
                                                $compQuantity,
                                                $comp_alarm_date,
                                                $comp_alarm_date_jalali,
                                                $compConfigIndex
                                            ]);
                                            $alarm_id = $pdo->lastInsertId();
                                            $pdo->prepare("UPDATE customer_alarms SET notes = ? WHERE id = ?")->execute([$comp_notes, $alarm_id]);
                                            error_log("🔧✅ آلارم کامپوننت جدید ثبت شد: {$component['comp_name']} (تعداد: {$compQuantity})");
                                        }
                                    } else {
                                        $stmtCheckExisting = $pdo->prepare("
                                            SELECT id, product_name FROM customer_alarms 
                                            WHERE subscription_code = ? 
                                            AND product_category = ? 
                                            AND alarm_config_index = ?
                                            AND is_replaced = 0
                                            LIMIT 1
                                        ");
                                        $stmtCheckExisting->execute([$subscription_code, $component['comp_category'], $compConfigIndex]);
                                        $existingAlarm = $stmtCheckExisting->fetch(PDO::FETCH_ASSOC);

                                        if ($existingAlarm && $component['comp_name'] !== $existingAlarm['product_name']) {
                                            $stmtUpdate = $pdo->prepare("
                                                UPDATE customer_alarms 
                                                SET product_name = ?, 
                                                    alarm_date = ?, 
                                                    alarm_date_jalali = ?,
                                                    quantity = ?,
                                                    notes = CONCAT(IFNULL(notes, ''), ' | جایگزین از کامپوننت فاکتور ', ?),
                                                    updated_at = NOW()
                                                WHERE id = ?
                                            ");
                                            $stmtUpdate->execute([$component['comp_name'], $comp_alarm_date, $comp_alarm_date_jalali, $compQuantity, $document_number, $existingAlarm['id']]);
                                            error_log("🔧🔄 آلارم کامپوننت جایگزین شد: {$existingAlarm['product_name']} → {$component['comp_name']}");
                                        } else {
                                            $comp_notes = "کامپوننت {$name}";
                                            $stmtAlarm->execute([
                                                $invoice_id,
                                                $customer_name,
                                                $subscription_code,
                                                $mobile,
                                                $address,
                                                $component['comp_name'],
                                                $component['comp_category'],
                                                $compQuantity,
                                                $comp_alarm_date,
                                                $comp_alarm_date_jalali,
                                                $compConfigIndex
                                            ]);
                                            $alarm_id = $pdo->lastInsertId();
                                            $pdo->prepare("UPDATE customer_alarms SET notes = ? WHERE id = ?")->execute([$comp_notes, $alarm_id]);
                                            error_log("🔧✅ آلارم کامپوننت جدید ثبت شد: {$component['comp_name']}");
                                        }
                                    }
                                    
                                    $alarmCount++;
                                }
                            }
                        }
                    }

                    // ثبت گارانتی
                    $warranty_months = $productData['warranty_months'];
                    if ($warranty_months && $warranty_months > 0) {
                        $today = date('Y-m-d');
                        $warranty_start = $today;
                        $warranty_end = add_months_to_date($today, $warranty_months);
                        $warranty_start_jalali = get_jalali_date_formatted($warranty_start);
                        $warranty_end_jalali = get_jalali_date_formatted($warranty_end);

                        try {
                            $stmtWarranty->execute([
                                $invoice_id,
                                $customer_name,
                                $subscription_code,
                                $mobile,
                                $name,
                                $warranty_start,
                                $warranty_end,
                                $warranty_start_jalali,
                                $warranty_end_jalali,
                                $warranty_months
                            ]);

                            $warrantyCount++;
                        } catch (Exception $e) {
                            error_log("❌ خطا در ثبت گارانتی: " . $e->getMessage());
                        }
                    }
                }
            } else {
                if (!$alarmSystemActive) {
                    error_log("⚠️ سیستم آلارم غیرفعال است - آلارم ثبت نمی‌شود");
                }
            }
        }

        // ثبت پرداخت‌ها
        $paymentCount = 0;
        foreach ($payments as $payment) {
            if (empty($payment['amount']) || $payment['amount'] <= 0) {
                continue;
            }

            $payment_type = $payment['type'] ?? 'cash';
            $amount = (float)$payment['amount'];
            $payment_date_jalali = trim($payment['date_jalali'] ?? '');
            
            // بررسی نوع پرداخت برای انتقال
            if ($payment_type === 'check') {
                $hasCheckPayment = true;
            } elseif ($payment_type === 'installment') {
                $hasInstallmentPayment = true;
            }
            
            // تبدیل تاریخ شمسی به میلادی
            $payment_date = date('Y-m-d');
            if (!empty($payment_date_jalali) && preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $payment_date_jalali, $matches)) {
                list($jy, $jm, $jd) = [(int)$matches[1], (int)$matches[2], (int)$matches[3]];
                list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
                $payment_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
            }

            $check_number = null;
            $check_bank_name = null;
            $check_branch = null;
            $check_account_number = null;
            $check_amount_rial = null;

            if ($payment_type === 'check') {
                $check_number = trim($payment['check_number'] ?? '');
                $check_bank_name = trim($payment['check_bank_name'] ?? '');
                $check_branch = trim($payment['check_branch'] ?? '');
                $check_account_number = trim($payment['check_account_number'] ?? '');
                $check_amount_rial = !empty($payment['check_amount_rial']) ? (float)$payment['check_amount_rial'] : null;
            }

            $is_received = isset($payment['is_received']) ? 1 : 0;
            $received_at = $is_received ? date('Y-m-d H:i:s') : null;
            $status = $is_received ? 'paid' : 'pending';
            $notes = trim($payment['notes'] ?? '');

            try {
                $stmtPayment->execute([
                    $invoice_id,
                    $payment_type,
                    $amount,
                    $payment_date,
                    $payment_date_jalali,
                    $check_number,
                    $check_bank_name,
                    $check_branch,
                    $check_account_number,
                    $check_amount_rial,
                    $status,
                    $is_received,
                    $received_at,
                    $notes
                ]);

                $paymentCount++;
                error_log("✅ پرداخت ثبت شد: نوع={$payment_type}, مبلغ={$amount}");
            } catch (Exception $e) {
                error_log("❌ خطا در ثبت پرداخت: " . $e->getMessage());
                throw $e;
            }
        }

        $pdo->commit();

        $successMessage = "فاکتور فروش شماره {$document_number} با موفقیت ثبت شد.";
        if ($paymentCount > 0) {
            $successMessage .= " ({$paymentCount} پرداخت ثبت شد)";
        }
        
        // ⭐ پیام موفقیت با توجه به وضعیت آلارم
        if ($alarmSystemActive) {
            if (!$isPartnerGroup && $alarmCount > 0) {
                $successMessage .= " ({$alarmCount} آلارم ثبت شد)";
            }
            if ($isPartnerGroup) {
                $successMessage .= " (مشتری همکار - بدون آلارم)";
            }
        } else {
            $successMessage .= " (سیستم آلارم غیرفعال - آلارمی ثبت نشد)";
        }
        
        if ($warrantyCount > 0) {
            $successMessage .= " ({$warrantyCount} گارانتی ثبت شد)";
        }

        $_SESSION["message"] = $successMessage;
        
        // انتقال به صفحه مدیریت چک/قسط
        if ($hasCheckPayment || $hasInstallmentPayment) {
            header("Location: manage_payments.php?invoice_id={$invoice_id}");
            exit;
        }
        
        if ($action === "save_and_print") {
            header("Location: print_invoice_pdf.php?id={$invoice_id}&copies={$print_copies}");
        } else {
            header("Location: sales_invoice.php");
        }
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("❌ خطا در ثبت فاکتور: " . $e->getMessage());
        $_SESSION["error"] = "خطا در ثبت فاکتور: " . $e->getMessage();
        header("Location: sales_invoice.php");
        exit;
    }
}

$dashboard_link = $_SESSION["role"] === "admin" ? "admin_dashboard.php" : "technician_dashboard.php";
$persian_date = get_persian_date();
$persian_weekday = get_persian_weekday();
$current_time = date('H:i');

// تاریخ امروز شمسی برای پیش‌فرض
list($current_jy, $current_jm, $current_jd) = gregorian_to_jalali(date('Y'), date('m'), date('d'));
$today_jalali = sprintf('%04d/%02d/%02d', $current_jy, $current_jm, $current_jd);

// دریافت محصولات با آلارم‌های JSON
$stmtProducts = $pdo->query("SELECT p.id, p.name, p.alarm_configs, p.warranty_months, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.name");
$productsWithAlarms = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ایجاد فاکتور فروش</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  /* تاریخچه تخفیف‌ها */
.discount-history-section {
  background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
  border: 2px solid #f59e0b;
  border-radius: 1rem;
  padding: 1rem;
  margin-bottom: 1.5rem;
  animation: slideIn 0.3s ease;
}

.discount-history-header {
  font-weight: 900;
  color: #92400e;
  font-size: 1.1rem;
  margin-bottom: 1rem;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding-bottom: 0.75rem;
  border-bottom: 2px dashed #f59e0b;
}

.discount-badge {
  background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
  color: white;
  padding: 0.25rem 0.75rem;
  border-radius: 1rem;
  font-size: 0.85rem;
  font-weight: 900;
  margin-right: auto;
}

.discount-stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 0.75rem;
  margin-bottom: 1rem;
}

.stat-box {
  background: white;
  border: 1px solid #fcd34d;
  border-radius: 0.75rem;
  padding: 0.75rem;
  text-align: center;
}

.stat-box-value {
  font-size: 1.1rem;
  font-weight: 900;
  color: #92400e;
}

.stat-box-label {
  font-size: 0.75rem;
  color: #a16207;
  font-weight: 600;
}

.discount-history-list {
  max-height: 200px;
  overflow-y: auto;
}

.discount-item {
  background: white;
  border: 1px solid #fcd34d;
  border-radius: 0.75rem;
  padding: 0.75rem;
  margin-bottom: 0.5rem;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.5rem;
  transition: all 0.2s ease;
}

.discount-item:hover {
  border-color: #f59e0b;
  box-shadow: 0 2px 8px rgba(245, 158, 11, 0.2);
}

.discount-item:last-child {
  margin-bottom: 0;
}

.discount-item-info {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.discount-item-doc {
  font-weight: 700;
  color: #1e293b;
  font-size: 0.9rem;
}

.discount-item-date {
  font-size: 0.8rem;
  color: #64748b;
}

.discount-item-amount {
  font-weight: 900;
  color: #dc2626;
  font-size: 1rem;
  background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
  padding: 0.35rem 0.75rem;
  border-radius: 0.5rem;
}

.no-discount-message {
  text-align: center;
  color: #a16207;
  font-weight: 600;
  padding: 1rem;
}

@keyframes slideIn {
  from {
    opacity: 0;
    transform: translateY(-10px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
  }

  .alarm-system-status {
    position: fixed;
    top: 1rem;
    left: 1rem;
    z-index: 1000;
    background: <?= $alarmSystemActive ? 'linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%)' : 'linear-gradient(135deg, #fee2e2 0%, #fecaca 100%)' ?>;
    color: <?= $alarmSystemActive ? '#065f46' : '#991b1b' ?>;
    padding: 0.75rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  /* دکمه بازگشت Freeze شده */
  .back-dashboard-freeze {
    position: fixed;
    top: 1rem;
    right: 1rem;
    z-index: 1001;
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
  }

  .back-dashboard-freeze:hover {
    transform: translateY(-2px);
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

  h1 {
    text-align: center;
    font-weight: 900;
    font-size: 2rem;
    margin-bottom: 2rem;
    background: linear-gradient(90deg, #f59e0b, #d97706);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    user-select: none;
  }

  .document-number-section {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border: 2px solid #10b981;
    border-radius: 1rem;
    padding: 1rem;
    margin-bottom: 1.5rem;
    position: relative;
  }

  .document-status {
    position: absolute;
    top: 0.5rem;
    left: 0.5rem;
    padding: 0.25rem 0.75rem;
    border-radius: 1rem;
    font-size: 0.7rem;
    font-weight: 700;
    transition: all 0.3s ease;
  }

  .status-available {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    border: 1px solid #6ee7b7;
  }

  .status-taken {
    background: linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%);
    color: #991b1b;
    border: 1px solid #f87171;
  }

  .status-checking {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    color: #92400e;
    border: 1px solid #f59e0b;
  }

  /* تاریخ فاکتور */
  .invoice-date-section {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1rem;
    margin-bottom: 1.5rem;
  }

  .invoice-date-section label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 900;
    color: #92400e;
    font-size: 1rem;
  }

  .datepicker-input {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #f59e0b;
    border-radius: 0.75rem;
    font-size: 1rem;
    font-weight: 700;
    color: #92400e;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .datepicker-input:focus {
    border-color: #d97706;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.2);
    outline: none;
  }

  .datepicker-wrapper {
    position: relative;
  }

  .datepicker-calendar {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: white;
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
    z-index: 1000;
    padding: 1rem;
    display: none;
    margin-top: 0.5rem;
  }

  .datepicker-calendar.active {
    display: block;
  }

  .datepicker-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    padding-bottom: 0.75rem;
    border-bottom: 2px solid #fed7aa;
  }

  .datepicker-nav-btn {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    cursor: pointer;
    transition: all 0.3s ease;
    font-weight: 700;
  }

  .datepicker-nav-btn:hover {
    background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
    transform: scale(1.05);
  }

  .datepicker-month-year {
    font-weight: 900;
    color: #92400e;
    font-size: 1rem;
  }

  .datepicker-weekdays {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 0.25rem;
    margin-bottom: 0.5rem;
  }

  .datepicker-weekday {
    text-align: center;
    font-weight: 700;
    color: #64748b;
    font-size: 0.75rem;
    padding: 0.25rem;
  }

  .datepicker-days {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 0.25rem;
  }

  .datepicker-day {
    padding: 0.5rem;
    text-align: center;
    border-radius: 0.5rem;
    cursor: pointer;
    transition: all 0.2s ease;
    font-weight: 600;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
  }

  .datepicker-day:hover {
    background: #fed7aa;
    border-color: #f59e0b;
    transform: scale(1.05);
  }

  .datepicker-day.today {
    background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
    color: white;
    border-color: #0ea5e9;
    font-weight: 900;
  }

  .datepicker-day.selected {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    border-color: #f59e0b;
    font-weight: 900;
  }

  .datepicker-day.disabled {
    color: #cbd5e1;
    cursor: not-allowed;
    background: #f1f5f9;
  }

  .datepicker-day.disabled:hover {
    background: #f1f5f9;
    border-color: #e2e8f0;
    transform: none;
  }

  form {
    max-width: 100%;
    margin: 0 auto;
    background: white;
    padding: 1.5rem;
    border-radius: 1.5rem;
    box-shadow:
      0 20px 40px rgba(245, 158, 11, 0.15),
      0 8px 16px rgba(217, 119, 6, 0.1);
    position: relative;
    overflow: hidden;
    animation: slideUpFade 0.8s ease forwards;
  }

  @keyframes slideUpFade {
    from {
      opacity: 0;
      transform: translateY(40px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 700;
    color: #334155;
  }

  input[type="text"],
  input[type="number"],
  select {
    width: 100%;
    padding: 0.75rem 1rem;
    margin-bottom: 1rem;
    border: 1.5px solid #cbd5e1;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: border-color 0.3s ease, box-shadow 0.3s ease;
    outline-offset: 2px;
  }

  input[type="text"]:focus,
  input[type="number"]:focus,
  select:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 8px 3px rgba(245, 158, 11, 0.3);
    outline: none;
  }

  .btn-primary {
    background: linear-gradient(90deg, #f59e0b, #d97706);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 1rem;
    font-weight: 900;
    font-size: 1rem;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(245, 158, 11, 0.4);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    user-select: none;
  }

  .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px rgba(245, 158, 11, 0.5);
  }

  .btn-primary:active {
    transform: translateY(0);
  }

  .btn-save {
    background: linear-gradient(90deg, #10b981, #059669);
    box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
  }

  .btn-save:hover {
    box-shadow: 0 12px 28px rgba(16, 185, 129, 0.5);
  }

  .btn-print {
    background: linear-gradient(90deg, #3b82f6, #2563eb);
    box-shadow: 0 8px 20px rgba(59, 130, 246, 0.4);
  }

  .btn-print:hover {
    box-shadow: 0 12px 28px rgba(59, 130, 246, 0.5);
  }

  .button-container {
    display: flex;
    gap: 1rem;
    margin-top: 1.5rem;
    flex-wrap: wrap;
  }

  .button-container button {
    flex: 1;
    min-width: 200px;
  }

  .print-copies-section {
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    border: 2px solid #3b82f6;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1.5rem 0;
    display: flex;
    align-items: center;
    gap: 1rem;
    flex-wrap: wrap;
  }

  .print-copies-section label {
    margin: 0;
    color: #1e40af;
    font-weight: 800;
    flex-shrink: 0;
  }

  .print-copies-section input[type="number"] {
    width: 100px;
    margin: 0;
    text-align: center;
    font-weight: 700;
    color: #1e40af;
    border: 2px solid #3b82f6;
  }

  .print-copies-section input[type="number"]:focus {
    border-color: #2563eb;
    box-shadow: 0 0 8px 3px rgba(59, 130, 246, 0.3);
  }

  button {
    background: linear-gradient(90deg, #f59e0b, #d97706);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 1rem;
    font-weight: 900;
    font-size: 1rem;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(245, 158, 11, 0.4);
    transition: background-position 0.4s ease, transform 0.2s ease;
    background-size: 200% 100%;
    position: relative;
    overflow: hidden;
    user-select: none;
    width: 100%;
    margin-bottom: 1rem;
  }

  button::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
    border-radius: 1rem;
  }

  button:hover::before {
    left: 100%;
  }

  button:hover {
    background-position: 100% 0;
    transform: translateY(-2px);
  }

  button:active {
    transform: translateY(0);
  }

  .message {
    max-width: 100%;
    margin: 0 auto 1.5rem;
    padding: 1rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    text-align: center;
    user-select: none;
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

  .items-container {
    margin-bottom: 1.5rem;
  }

  .item-row {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin-bottom: 1rem;
    padding: 1rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    background: #f8fafc;
  }

  .item-row-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
  }

  .item-row-body {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  /* ⭐ استایل کامپوننت‌ها در فاکتور */
  .item-components-section {
    background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
    border: 2px solid #0ea5e9;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-top: 0.75rem;
  }

  .components-title {
    font-weight: 900;
    color: #0c4a6e;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.9rem;
  }

  .component-alarm-item {
    background: white;
    padding: 0.5rem;
    border-radius: 0.5rem;
    margin-bottom: 0.5rem;
    border: 1px solid #7dd3fc;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.5rem;
  }

  .component-alarm-item:last-child {
    margin-bottom: 0;
  }

  .component-alarm-info {
    flex: 1;
    font-weight: 700;
    color: #0c4a6e;
    font-size: 0.85rem;
  }

  .component-alarm-controls {
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .item-alarms-section {
    background: linear-gradient(135deg, #ffedd5 0%, #fed7aa 100%);
    border: 2px solid #fb923c;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-top: 0.75rem;
  }

  .alarms-title {
    font-weight: 900;
    color: #9a3412;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.9rem;
  }

  .alarm-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: white;
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    margin-bottom: 0.5rem;
    border: 1px solid #fed7aa;
  }

  .alarm-item-info {
    flex: 1;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
  }

  .alarm-checkbox {
    width: 20px;
    height: 20px;
    cursor: pointer;
    accent-color: #fb923c;
  }

  .alarm-months-input {
    width: 80px;
    padding: 0.25rem 0.5rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.5rem;
    text-align: center;
    font-weight: 700;
  }

  .alarm-date-display {
    font-size: 0.85rem;
    color: #9a3412;
    font-weight: 600;
  }

  .btn-remove-alarm {
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.25rem 0.5rem;
    font-size: 0.75rem;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .btn-remove-alarm:hover {
    background: #dc2626;
  }

  .item-meta-info {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 1px solid #f59e0b;
    border-radius: 0.5rem;
    padding: 0.5rem;
    margin-top: 0.5rem;
    font-size: 0.8rem;
    color: #92400e;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
  }

  .meta-info-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-weight: 600;
  }

  .item-row input[type="text"],
  .item-row input[type="number"],
  .item-row select {
    font-size: 0.9rem;
    padding: 0.5rem;
    border-radius: 0.5rem;
    border: 1px solid #cbd5e1;
    transition: border-color 0.3s ease;
    margin-bottom: 0.5rem;
  }

  .item-row input[type="text"]:focus,
  .item-row input[type="number"]:focus,
  .item-row select:focus {
    border-color: #f59e0b;
    outline: none;
  }

  .checkbox-center {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 0.5rem;
  }

  .price-wrapper {
    position: relative;
    width: 100%;
  }

  .price-unit-selector {
    display: flex;
    gap: 0.5rem;
    margin-top: 0.5rem;
  }

  .unit-btn {
    flex: 1;
    padding: 0.5rem 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.5rem;
    background: white;
    color: #64748b;
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    user-select: none;
  }

  .unit-btn:hover {
    border-color: #f59e0b;
    transform: translateY(-1px);
  }

  .unit-btn.active {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    border-color: #f59e0b;
    box-shadow: 0 2px 8px rgba(245, 158, 11, 0.3);
  }

  .price-display {
    font-size: 0.75rem;
    color: #64748b;
    margin-top: 0.25rem;
    font-weight: 600;
  }

  .autocomplete-suggestions {
    border: 1.5px solid #cbd5e1;
    max-height: 400px;
    overflow-y: auto;
    background: white;
    position: absolute;
    z-index: 1000;
    width: 100%;
    border-radius: 0.5rem;
    box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
  }

  .autocomplete-suggestion {
    padding: 0.75rem 1rem;
    cursor: pointer;
    font-size: 0.9rem;
    transition: background-color 0.2s ease;
    border-bottom: 1px solid #f1f5f9;
  }

  .autocomplete-suggestion:last-child {
    border-bottom: none;
  }

  .autocomplete-suggestion:hover {
    background-color: #f0fdf4;
  }

  .relative {
    position: relative;
  }

  .inventory-select-btn,
  #add-manual-item {
    background: #f59e0b;
    color: white;
    padding: 0.75rem 1rem;
    border: none;
    border-radius: 0.75rem;
    cursor: pointer;
    font-weight: 700;
    margin-bottom: 1rem;
    transition: background 0.3s ease;
    user-select: none;
    width: 100%;
    font-size: 0.9rem;
  }

  .inventory-select-btn:hover,
  #add-manual-item:hover {
    background: #d97706;
  }

  .remove-manual-item {
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 1rem;
    font-weight: 700;
    cursor: pointer;
    user-select: none;
    transition: background 0.3s ease;
    font-size: 0.8rem;
    align-self: flex-start;
  }

  .remove-manual-item:hover {
    background: #b91c1c;
  }

  #total-sum {
    font-weight: 900;
    font-size: 1.2rem;
    text-align: center;
    margin-top: 1rem;
    padding: 0.75rem 1rem;
    background: #fef3e2;
    border-radius: 0.75rem;
    color: #f59e0b;
    user-select: none;
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
  }

  .back-link {
    display: block;
    text-align: center;
    margin-top: 1rem;
    color: #f59e0b;
    font-weight: 700;
    text-decoration: none;
    user-select: none;
    transition: color 0.3s ease;
  }

  .back-link:hover {
    color: #d97706;
    text-decoration: underline;
  }

  .quantity-input {
    width: 80px !important;
    display: inline-block !important;
    margin-left: 0.5rem;
  }

  .payment-section {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 2px solid #0ea5e9;
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin: 2rem 0;
  }

  .payment-section h3 {
    font-size: 1.5rem;
    font-weight: 900;
    color: #0c4a6e;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .payment-item {
    background: white;
    border: 2px solid #e2e8f0;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1rem;
    transition: all 0.3s ease;
  }

  .payment-item:hover {
    border-color: #0ea5e9;
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.1);
  }

  .payment-item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
  }

  .payment-type-badge {
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-weight: 700;
    font-size: 0.9rem;
  }

  .payment-type-cash {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
  }

  .payment-type-card {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
  }

  .payment-type-check {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    color: #92400e;
  }

  .payment-type-installment {
    background: linear-gradient(135deg, #fce7f3 0%, #fbcfe8 100%);
    color: #9f1239;
  }

  .remove-payment-btn {
    background: linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%);
    color: #991b1b;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 1rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.85rem;
  }

  .remove-payment-btn:hover {
    background: linear-gradient(135deg, #fca5a5 0%, #f87171 100%);
    transform: translateY(-2px);
  }

  .payment-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1rem;
  }

  .add-payment-btns {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
  }

  .add-payment-btn {
    background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
    color: white;
    padding: 0.75rem 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    font-size: 0.9rem;
    flex: 1;
    min-width: 140px;
  }

  .add-payment-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
  }

  .transactions-display {
    background: white;
    border: 2px solid #e2e8f0;
    border-radius: 1rem;
    padding: 1rem;
    margin-top: 1.5rem;
  }

  .transactions-display h4 {
    font-weight: 900;
    color: #0c4a6e;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .transaction-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.75rem;
    border-bottom: 1px solid #e2e8f0;
    transition: background 0.2s ease;
  }

  .transaction-row:hover {
    background: #f8fafc;
  }

  .transaction-row:last-child {
    border-bottom: none;
  }

  .transaction-info {
    flex: 1;
  }

  .transaction-type {
    font-weight: 700;
    font-size: 0.85rem;
  }

  .transaction-amount {
    font-weight: 900;
    color: #0c4a6e;
    font-size: 1.1rem;
  }

  .transaction-date {
    font-size: 0.8rem;
    color: #64748b;
  }

  .receive-btn {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 1rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.85rem;
  }

  .receive-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
  }

  .receive-btn.received {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    cursor: default;
  }

  .financial-summary {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1.5rem 0;
  }

  .financial-summary h4 {
    font-weight: 900;
    color: #92400e;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 1.1rem;
  }

  .summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 0.75rem;
  }

  .summary-item {
    background: rgba(255, 255, 255, 0.7);
    padding: 0.75rem;
    border-radius: 0.5rem;
    border: 1px dashed #f59e0b;
  }

  .summary-label {
    font-weight: 600;
    font-size: 0.85rem;
    color: #92400e;
    margin-bottom: 0.25rem;
  }

  .summary-value {
    font-weight: 900;
    font-size: 1rem;
    color: #92400e;
  }

  .summary-item.final {
    background: rgba(245, 158, 11, 0.2);
    border: 2px solid #f59e0b;
  }

  .summary-item.final .summary-value {
    font-size: 1.2rem;
  }

  .discount-section {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1.5rem 0;
  }

  .discount-section label {
    color: #92400e;
    font-weight: 900;
  }

  .settlement-checkbox {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    border: 2px solid #10b981;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1.5rem 0;
    display: flex;
    align-items: center;
    gap: 1rem;
  }

  .settlement-checkbox input[type="checkbox"] {
    width: 24px;
    height: 24px;
    cursor: pointer;
    accent-color: #10b981;
  }

  .settlement-checkbox label {
    margin: 0;
    color: #065f46;
    font-weight: 900;
    font-size: 1.1rem;
    cursor: pointer;
    user-select: none;
  }

  @media (min-width: 768px) {
    body {
      padding: 2rem;
    }
    
    form {
      max-width: 960px;
      padding: 2rem 2.5rem;
    }
    
    h1 {
      font-size: 2.25rem;
    }
    
    .item-row {
      flex-direction: row;
      align-items: flex-start;
      padding: 1rem;
    }
    
    .item-row-header {
      flex: 0 0 auto;
      margin-bottom: 0;
    }
    
    .item-row-body {
      flex-direction: row;
      flex: 1;
      align-items: center;
    }
    
    .item-row-body > * {
      flex: 1;
      margin: 0 0.25rem;
    }
    
    .item-row input[type="text"],
    .item-row input[type="number"],
    .item-row select {
      margin-bottom: 0;
    }
    
    .inventory-select-btn,
    #add-manual-item {
      width: auto;
      display: inline-block;
      margin-left: 1rem;
    }
    
    .button-container button {
      min-width: 250px;
    }

    .summary-grid {
      grid-template-columns: repeat(5, 1fr);
    }
  }

  @media (max-width: 768px) {
    .date-display {
      font-size: 1.25rem;
      flex-direction: column;
      gap: 0.25rem;
    }
    
    .weekday-display {
      font-size: 1rem;
    }
    
    .time-display {
      font-size: 0.9rem;
    }

    .button-container {
      flex-direction: column;
    }

    .button-container button {
      width: 100%;
      min-width: auto;
    }

    .print-copies-section {
      flex-direction: column;
      align-items: stretch;
    }

    .print-copies-section input[type="number"] {
      width: 100%;
    }

    .add-payment-btns {
      flex-direction: column;
    }

    .add-payment-btn {
      min-width: auto;
    }

    .payment-fields {
      grid-template-columns: 1fr;
    }

    .summary-grid {
      grid-template-columns: 1fr;
    }
  }

  ::-webkit-scrollbar { width: 6px; }
  ::-webkit-scrollbar-track { background: rgba(226, 232, 240, 0.5); border-radius: 3px; }
  ::-webkit-scrollbar-thumb { background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 3px; }
  ::-webkit-scrollbar-thumb:hover { background: linear-gradient(135deg, #d97706, #b45309); }
</style>
</head>
<body>
  <!-- ⭐ نمایش وضعیت سیستم آلارم -->
  <div class="alarm-system-status">
    <i class="fas fa-<?= $alarmSystemActive ? 'check-circle' : 'times-circle' ?>"></i>
    سیستم آلارم: <?= $alarmSystemActive ? 'فعال ✓' : 'غیرفعال ✗' ?>
  </div>

  <!-- دکمه بازگشت Freeze شده -->
  <a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-dashboard-freeze">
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

  <h1>ایجاد فاکتور فروش</h1>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success"><?= htmlspecialchars($_SESSION["message"]) ?></div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>
  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <form method="POST" action="sales_invoice.php" autocomplete="off" id="invoiceForm">
    <div class="relative">
      <label for="customer_name">نام مشتری</label>
      <input type="text" id="customer_name" name="customer_name" required class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_customer_name" style="display:none;"></div>
    </div>

    <div class="relative">
      <label for="subscription_code">کد اشتراک</label>
      <input type="text" id="subscription_code" name="subscription_code" class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_subscription_code" style="display:none;"></div>
    </div>

    <div class="relative">
      <label for="mobile">شماره موبایل</label>
      <input type="text" id="mobile" name="mobile" class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_mobile" style="display:none;"></div>
    </div>

    <div class="relative">
      <label for="address">آدرس</label>
      <input type="text" id="address" name="address" class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_address" style="display:none;"></div>
    </div>
    
    <!-- تاریخچه تخفیف‌های مشتری -->
<div class="discount-history-section" id="discountHistorySection" style="display: none;">
  <div class="discount-history-header">
    <i class="fas fa-history"></i>
    تاریخچه تخفیف‌های این مشتری
    <span class="discount-badge" id="discountCount">0</span>
  </div>
  
  <div class="discount-stats" id="discountStats">
    <!-- آمار کلی -->
  </div>
  
  <div class="discount-history-list" id="discountHistoryList">
    <!-- لیست تخفیف‌ها -->
  </div>
</div>

    <!-- تاریخچه تخفیف‌های مشتری -->
<div class="discount-history-section" id="discountHistorySection" style="display: none;">
  <div class="discount-history-header">
    <i class="fas fa-history"></i>
    تاریخچه تخفیف‌های این مشتری
    <span class="discount-badge" id="discountCount">0</span>
  </div>
  
  <div class="discount-stats" id="discountStats">
    <!-- آمار کلی -->
  </div>
  
  <div class="discount-history-list" id="discountHistoryList">
    <!-- لیست تخفیف‌ها -->
  </div>
</div>

<!-- بخش شماره سند -->
<div class="document-number-section">
    <!-- بخش شماره سند -->
    <div class="document-number-section">
      <div class="document-status" id="documentStatus">بررسی...</div>
      <label for="document_number">شماره سند (الزامی)</label>
      <input type="text" id="document_number" name="document_number" required placeholder="شماره سند را وارد کنید" />
    </div>

    <!-- بخش تاریخ فاکتور با تقویم شمسی -->
    <div class="invoice-date-section">
      <label for="invoice_date_jalali">
        <i class="fas fa-calendar-day"></i>
        تاریخ فاکتور (شمسی)
      </label>
      <div class="datepicker-wrapper">
        <input type="text" id="invoice_date_jalali" name="invoice_date_jalali" class="datepicker-input" value="<?= $today_jalali ?>" readonly required />
        <div class="datepicker-calendar" id="jalaliDatepicker">
          <div class="datepicker-header">
            <button type="button" class="datepicker-nav-btn" id="prevMonth">
              <i class="fas fa-chevron-right"></i>
            </button>
            <div class="datepicker-month-year" id="currentMonthYear"></div>
            <button type="button" class="datepicker-nav-btn" id="nextMonth">
              <i class="fas fa-chevron-left"></i>
            </button>
          </div>
          <div class="datepicker-weekdays">
            <div class="datepicker-weekday">ش</div>
            <div class="datepicker-weekday">ی</div>
            <div class="datepicker-weekday">د</div>
            <div class="datepicker-weekday">س</div>
            <div class="datepicker-weekday">چ</div>
            <div class="datepicker-weekday">پ</div>
            <div class="datepicker-weekday">ج</div>
          </div>
          <div class="datepicker-days" id="daysGrid"></div>
        </div>
      </div>
    </div>

    <label>آیتم‌های موجودی انبار</label>
    <div id="inventory-container" class="items-container"></div>

    <button type="button" id="open-inventory-select" class="inventory-select-btn">
      انتخاب از موجودی انبار
    </button>

    <label>آیتم‌های اضافه شده</label>
    <div id="manual-items-container" class="items-container"></div>
    <button type="button" id="add-manual-item" class="inventory-select-btn" style="background:#f59e0b;">
      افزودن آیتم دستی
    </button>

    <!-- بخش تخفیف -->
    <div class="discount-section">
      <label for="discount_amount">
        <i class="fas fa-gift"></i>
        تخفیف (تومان)
      </label>
      <input type="number" id="discount_amount" name="discount_amount" value="0" min="0" step="1000" placeholder="مبلغ تخفیف را وارد کنید" />
    </div>

    <!-- خلاصه مالی فشرده -->
    <div class="financial-summary">
      <h4>
        <i class="fas fa-calculator"></i>
        خلاصه مالی
      </h4>
      <div class="summary-grid">
        <div class="summary-item">
          <div class="summary-label">جمع کل کالاها</div>
          <div class="summary-value" id="total-items-amount">0 تومان</div>
        </div>
        <div class="summary-item">
          <div class="summary-label">تخفیف</div>
          <div class="summary-value" id="discount-display">0 تومان</div>
        </div>
        <div class="summary-item">
          <div class="summary-label">قابل پرداخت</div>
          <div class="summary-value" id="payable-amount">0 تومان</div>
        </div>
        <div class="summary-item">
          <div class="summary-label">دریافتی</div>
          <div class="summary-value" id="paid-display">0 تومان</div>
        </div>
        <div class="summary-item final">
          <div class="summary-label">باقیمانده</div>
          <div class="summary-value" id="remaining-display">0 تومان</div>
        </div>
      </div>
    </div>

    <!-- بخش پرداخت -->
    <div class="payment-section">
      <h3>
        <i class="fas fa-money-bill-wave"></i>
        گزینه‌های پرداخت
      </h3>

      <div class="add-payment-btns">
        <button type="button" class="add-payment-btn" onclick="addPayment('cash')">
          <i class="fas fa-money-bill"></i>
          وجه نقد
        </button>
        <button type="button" class="add-payment-btn" onclick="addPayment('card')">
          <i class="fas fa-credit-card"></i>
          کارت بانکی
        </button>
        <button type="button" class="add-payment-btn" onclick="addPayment('check')">
          <i class="fas fa-file-invoice"></i>
          چک
        </button>
        <button type="button" class="add-payment-btn" onclick="addPayment('installment')">
          <i class="fas fa-calendar-alt"></i>
          اقساط
        </button>
      </div>

      <div id="payments-container"></div>

      <div class="transactions-display" id="transactions-display" style="display:none;">
        <h4>
          <i class="fas fa-list"></i>
          تراکنش‌های ثبت شده
        </h4>
        <div id="transactions-list"></div>
      </div>
    </div>

    <!-- چک باکس تسویه شده -->
    <div class="settlement-checkbox">
      <input type="checkbox" id="is_fully_paid" name="is_fully_paid" />
      <label for="is_fully_paid">
        <i class="fas fa-check-circle"></i>
        تسویه کامل (فاکتور کاملاً پرداخت شده است)
      </label>
    </div>

    <!-- بخش تعداد چاپ -->
    <div class="print-copies-section">
      <label for="print_copies">تعداد چاپ:</label>
      <input type="number" id="print_copies" name="print_copies" value="1" min="1" max="10" />
      <span style="color: #1e40af; font-size: 0.85rem; font-weight: 600;">
        (فقط برای گزینه ثبت و پرینت اعمال می‌شود)
      </span>
    </div>

    <!-- دکمه‌های ثبت -->
    <div class="button-container">
      <button type="submit" name="action" value="save" class="btn-primary btn-save">
        ثبت فاکتور
      </button>
      <button type="submit" name="action" value="save_and_print" class="btn-primary btn-print">
        ثبت و پرینت
      </button>
    </div>
  </form>

<script>
const productsData = <?= json_encode($productsWithAlarms) ?>;
// ⭐ دریافت وضعیت سیستم آلارم از سرور
const alarmSystemActive = <?= json_encode($alarmSystemActive) ?>;

document.addEventListener("DOMContentLoaded", function() {
  console.log('=== sales_invoice.php بارگذاری شد ===');
  console.log('📊 وضعیت سیستم آلارم:', alarmSystemActive ? 'فعال ✓' : 'غیرفعال ✗');
  
  let paymentCounter = 0;
  
  // بروزرسانی زمان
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
  
  setInterval(updateTime, 1000);
  updateTime();

  // تقویم شمسی
  const jalaliMonths = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
  let currentJalaliYear = <?= $current_jy ?>;
  let currentJalaliMonth = <?= $current_jm ?>;
  let selectedJalaliDate = { year: <?= $current_jy ?>, month: <?= $current_jm ?>, day: <?= $current_jd ?> };

  const datepickerInput = document.getElementById('invoice_date_jalali');
  const datepicker = document.getElementById('jalaliDatepicker');
  const prevMonthBtn = document.getElementById('prevMonth');
  const nextMonthBtn = document.getElementById('nextMonth');
  const currentMonthYearDisplay = document.getElementById('currentMonthYear');
  const daysGrid = document.getElementById('daysGrid');

  datepickerInput.addEventListener('click', function() {
    datepicker.classList.toggle('active');
  });

  document.addEventListener('click', function(e) {
    if (!datepicker.contains(e.target) && e.target !== datepickerInput) {
      datepicker.classList.remove('active');
    }
  });

  prevMonthBtn.addEventListener('click', function() {
    currentJalaliMonth--;
    if (currentJalaliMonth < 1) {
      currentJalaliMonth = 12;
      currentJalaliYear--;
    }
    renderCalendar();
  });

  nextMonthBtn.addEventListener('click', function() {
    currentJalaliMonth++;
    if (currentJalaliMonth > 12) {
      currentJalaliMonth = 1;
      currentJalaliYear++;
    }
    renderCalendar();
  });

  function getDaysInJalaliMonth(year, month) {
    if (month >= 1 && month <= 6) return 31;
    if (month >= 7 && month <= 11) return 30;
    return isJalaliLeapYear(year) ? 30 : 29;
  }

  function isJalaliLeapYear(year) {
    const breaks = [1, 5, 9, 13, 17, 22, 26, 30];
    const gy = year + 621;
    let jump = 0;
    for (let i = 0; i < breaks.length; i++) {
      const jm = breaks[i];
      jump = jm - jump;
      if (year < jm) break;
    }
    return jump === 5;
  }

  function getJalaliWeekday(year, month, day) {
    const [gy, gm, gd] = jalaliToGregorian(year, month, day);
    const date = new Date(gy, gm - 1, gd);
    const weekday = date.getDay();
    return (weekday + 1) % 7;
  }

  function jalaliToGregorian(jy, jm, jd) {
    const gDaysInMonth = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    let gy = (jy <= 979) ? 621 : 1600;
    jy -= (jy <= 979) ? 0 : 979;
    let days = (365 * jy) + (Math.floor(jy / 33) * 8) + Math.floor(((jy % 33) + 3) / 4) + 78 + jd;
    
    if (jm < 7) days += (jm - 1) * 31;
    else days += ((jm - 7) * 30) + 186;
    
    gy += 400 * Math.floor(days / 146097);
    days %= 146097;
    
    if (days > 36524) {
      gy += 100 * Math.floor(--days / 36524);
      days %= 36524;
      if (days >= 365) days++;
    }
    
    gy += 4 * Math.floor(days / 1461);
    days %= 1461;
    
    if (days > 365) {
      gy += Math.floor((days - 1) / 365);
      days = (days - 1) % 365;
    }
    
    let gm = 0;
    for (let i = 0; i < 12; i++) {
      const v = (i === 1 && ((gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0)) ? 29 : gDaysInMonth[i];
      if (days < v) {
        gm = i + 1;
        break;
      }
      days -= v;
    }
    
    return [gy, gm, days + 1];
  }

  function renderCalendar() {
    currentMonthYearDisplay.textContent = `${jalaliMonths[currentJalaliMonth - 1]} ${currentJalaliYear}`;
    
    daysGrid.innerHTML = '';
    
    const daysInMonth = getDaysInJalaliMonth(currentJalaliYear, currentJalaliMonth);
    const firstDayWeekday = getJalaliWeekday(currentJalaliYear, currentJalaliMonth, 1);
    
    // روزهای خالی قبل از اول ماه
    for (let i = 0; i < firstDayWeekday; i++) {
      const emptyDay = document.createElement('div');
      emptyDay.className = 'datepicker-day disabled';
      daysGrid.appendChild(emptyDay);
    }
    
    // روزهای ماه
    const today = { year: <?= $current_jy ?>, month: <?= $current_jm ?>, day: <?= $current_jd ?> };
    
    for (let day = 1; day <= daysInMonth; day++) {
      const dayElem = document.createElement('div');
      dayElem.className = 'datepicker-day';
      dayElem.textContent = day;
      
      if (currentJalaliYear === today.year && currentJalaliMonth === today.month && day === today.day) {
        dayElem.classList.add('today');
      }
      
      if (selectedJalaliDate && currentJalaliYear === selectedJalaliDate.year && currentJalaliMonth === selectedJalaliDate.month && day === selectedJalaliDate.day) {
        dayElem.classList.add('selected');
      }
      
      dayElem.addEventListener('click', function() {
        selectedJalaliDate = { year: currentJalaliYear, month: currentJalaliMonth, day: day };
        datepickerInput.value = `${currentJalaliYear}/${String(currentJalaliMonth).padStart(2, '0')}/${String(day).padStart(2, '0')}`;
        datepicker.classList.remove('active');
        renderCalendar();
      });
      
      daysGrid.appendChild(dayElem);
    }
  }

  renderCalendar();

  // بررسی وضعیت شماره سند
  let documentCheckTimeout;
  const documentInput = document.getElementById('document_number');
  const documentStatus = document.getElementById('documentStatus');

  function checkDocumentNumber(documentNumber) {
    if (!documentNumber.trim()) {
      documentStatus.textContent = 'شماره سند را وارد کنید';
      documentStatus.className = 'document-status status-checking';
      return;
    }

    documentStatus.textContent = 'در حال بررسی...';
    documentStatus.className = 'document-status status-checking';

    fetch(`sales_invoice.php?check_document=1&document_number=${encodeURIComponent(documentNumber)}`)
      .then(response => response.json())
      .then(data => {
        if (data.exists) {
          documentStatus.textContent = 'تکراری';
          documentStatus.className = 'document-status status-taken';
          documentStatus.title = data.message;
        } else {
          documentStatus.textContent = 'قابل استفاده';
          documentStatus.className = 'document-status status-available';
          documentStatus.title = data.message;
        }
      })
      .catch(error => {
        console.error('خطا در بررسی شماره سند:', error);
        documentStatus.textContent = 'خطا';
        documentStatus.className = 'document-status status-checking';
      });
  }

  documentInput.addEventListener('input', function() {
    clearTimeout(documentCheckTimeout);
    documentCheckTimeout = setTimeout(() => {
      checkDocumentNumber(this.value);
    }, 500);
  });

  if (documentInput.value) {
    checkDocumentNumber(documentInput.value);
  }

  // Autocomplete
  const inputs = document.querySelectorAll('.customer-autocomplete');

  inputs.forEach(input => {
    const suggestionsBox = document.getElementById('suggestions_' + input.id);
    let debounceTimer;

    input.addEventListener('input', function() {
      const term = this.value.trim();
      clearTimeout(debounceTimer);
      
      if (term.length < 2) {
        suggestionsBox.innerHTML = '';
        suggestionsBox.style.display = 'none';
        return;
      }
      
      debounceTimer = setTimeout(() => {
        fetch('get_customers.php?term=' + encodeURIComponent(term))
          .then(res => res.json())
          .then(data => {
            if (!Array.isArray(data) || data.length === 0) {
              suggestionsBox.innerHTML = '<div class="autocomplete-suggestion" style="color: #64748b; text-align: center;">موردی یافت نشد</div>';
              suggestionsBox.style.display = 'block';
              return;
            }
            
            suggestionsBox.innerHTML = '';
            data.forEach(cust => {
              const div = document.createElement('div');
              div.className = 'autocomplete-suggestion';
              
              const displayHTML = `
                <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                  <div style="font-weight: 700; color: #1e293b;">
                    <i class="fas fa-user" style="color: #10b981; margin-left: 0.5rem;"></i>
                    ${cust.name}
                  </div>
                  <div style="font-size: 0.85rem; color: #64748b; display: flex; gap: 1rem; flex-wrap: wrap;">
                    ${cust.subscription_code ? `<span><i class="fas fa-id-card" style="margin-left: 0.25rem;"></i>${cust.subscription_code}</span>` : ''}
                    ${cust.mobile ? `<span><i class="fas fa-mobile-alt" style="margin-left: 0.25rem;"></i>${cust.mobile}</span>` : ''}
                  </div>
                  ${cust.address ? `<div style="font-size: 0.8rem; color: #94a3b8;"><i class="fas fa-map-marker-alt" style="margin-left: 0.25rem;"></i>${cust.address}</div>` : ''}
                </div>
              `;
              
              div.innerHTML = displayHTML;
              div.dataset.name = cust.name;
              div.dataset.subscription = cust.subscription_code || '';
              div.dataset.mobile = cust.mobile || '';
              div.dataset.address = cust.address || '';
              
              div.addEventListener('click', () => {
                document.getElementById('customer_name').value = div.dataset.name;
                document.getElementById('subscription_code').value = div.dataset.subscription;
                document.getElementById('mobile').value = div.dataset.mobile;
                document.getElementById('address').value = div.dataset.address;
                
                inputs.forEach(i => {
                  const box = document.getElementById('suggestions_' + i.id);
                  box.innerHTML = '';
                  box.style.display = 'none';
                });
              });
              
              suggestionsBox.appendChild(div);
            });
            suggestionsBox.style.display = 'block';
          })
          .catch(error => {
            console.error('خطا در autocomplete:', error);
            suggestionsBox.innerHTML = '<div class="autocomplete-suggestion" style="color: #ef4444; text-align: center;">خطا در بارگذاری</div>';
            suggestionsBox.style.display = 'block';
          });
      }, 300);
    });

    document.addEventListener('click', function(e) {
      if (e.target !== input && !suggestionsBox.contains(e.target)) {
        suggestionsBox.innerHTML = '';
        suggestionsBox.style.display = 'none';
      }
    });
  });

  const inventoryItems = <?= json_encode($inventoryItems, JSON_UNESCAPED_UNICODE) ?>;
  
  function createPriceUnitButtons(priceInput, initialValue = 0) {
    const wrapper = priceInput.closest('.price-wrapper');
    
    const unitSelector = document.createElement('div');
    unitSelector.className = 'price-unit-selector';
    
    const thousandBtn = document.createElement('button');
    thousandBtn.type = 'button';
    thousandBtn.className = 'unit-btn active';
    thousandBtn.textContent = 'هزار تومان';
    thousandBtn.dataset.multiplier = '1000';
    
    const millionBtn = document.createElement('button');
    millionBtn.type = 'button';
    millionBtn.className = 'unit-btn';
    millionBtn.textContent = 'میلیون تومان';
    millionBtn.dataset.multiplier = '1000000';
    
    unitSelector.appendChild(thousandBtn);
    unitSelector.appendChild(millionBtn);
    
    [thousandBtn, millionBtn].forEach(btn => {
      btn.addEventListener('click', function() {
        unitSelector.querySelectorAll('.unit-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        updatePriceDisplay(priceInput, unitSelector);
      });
    });
    
    priceInput.addEventListener('input', function() {
      updatePriceDisplay(priceInput, unitSelector);
    });
    
    return unitSelector;
  }
  
  function updatePriceDisplay(priceInput, unitSelector) {
    const activeBtn = unitSelector.querySelector('.unit-btn.active');
    const multiplier = parseInt(activeBtn.dataset.multiplier);
    const rawValue = parseInt(priceInput.value) || 0;
    const finalPrice = rawValue * multiplier;
    
    let displayElem = unitSelector.querySelector('.price-display');
    if (!displayElem) {
      displayElem = document.createElement('div');
      displayElem.className = 'price-display';
      unitSelector.appendChild(displayElem);
    }
    displayElem.textContent = `قیمت نهایی: ${finalPrice.toLocaleString()} تومان`;
  }
  
  function getFinalPrice(priceInput) {
    const wrapper = priceInput.closest('.price-wrapper');
    if (!wrapper) return parseInt(priceInput.value) || 0;
    
    const unitSelector = wrapper.querySelector('.price-unit-selector');
    if (!unitSelector) return parseInt(priceInput.value) || 0;
    
    const activeBtn = unitSelector.querySelector('.unit-btn.active');
    const multiplier = parseInt(activeBtn?.dataset.multiplier || 1000);
    const rawValue = parseInt(priceInput.value) || 0;
    
    return rawValue * multiplier;
  }
  
  function renderInventoryItems() {
    const inventoryContainer = document.getElementById('inventory-container');
    inventoryContainer.innerHTML = '';
    inventoryItems.forEach((item, index) => {
      const div = document.createElement('div');
      div.className = 'item-row';
      div.innerHTML = `
        <div class="item-row-header">
          <div class="checkbox-center">
            <input type="checkbox" id="inv_item_${index}" name="items[inv_${index}][selected]" value="1" checked />
            <label for="inv_item_${index}">${item.name}</label>
          </div>
        </div>
        <div class="item-row-body">
          <input type="text" name="items[inv_${index}][name]" value="${item.name}" readonly hidden />
          <input type="hidden" name="items[inv_${index}][category]" value="inventory" />
          <div>
            <label>تعداد</label>
            <input type="number" class="quantity-input" name="items[inv_${index}][quantity]" value="1" min="1" required />
          </div>
          <div class="price-wrapper">
            <label>قیمت</label>
            <input type="number" class="price-input" name="items[inv_${index}][price]" value="${Math.floor(item.price / 1000)}" min="0" required />
          </div>
          <div>
            <label>دسته</label>
            <select disabled>
              <option value="inventory" selected>موجودی انبار</option>
            </select>
          </div>
        </div>
      `;
      inventoryContainer.appendChild(div);
      
      const priceInput = div.querySelector('.price-input');
      const priceWrapper = div.querySelector('.price-wrapper');
      const unitButtons = createPriceUnitButtons(priceInput, item.price);
      priceWrapper.appendChild(unitButtons);
      updatePriceDisplay(priceInput, unitButtons);

      const quantityInput = div.querySelector('.quantity-input');
      quantityInput.addEventListener('change', updateFinancialSummary);
    });
  }
  renderInventoryItems();

  const addManualBtn = document.getElementById('add-manual-item');
  addManualBtn.addEventListener('click', function(e) {
    e.preventDefault();
    const manualItemsContainer = document.getElementById('manual-items-container');
    const index = manualItemsContainer.children.length;
    const div = document.createElement('div');
    div.className = 'item-row';
    div.innerHTML = `
      <div class="item-row-header">
        <div class="checkbox-center">
          <input type="checkbox" id="manual_item_${index}" name="items[manual_${index}][selected]" value="1" checked />
          <label for="manual_item_${index}">آیتم ${index + 1}</label>
        </div>
        <button type="button" class="remove-manual-item" title="حذف">حذف</button>
      </div>
      <div class="item-row-body">
        <div>
          <label>نام آیتم</label>
          <input type="text" name="items[manual_${index}][name]" placeholder="نام آیتم" required />
        </div>
        <div>
          <label>تعداد</label>
          <input type="number" class="quantity-input" name="items[manual_${index}][quantity]" value="1" min="1" required />
        </div>
        <div class="price-wrapper">
          <label>قیمت</label>
          <input type="number" class="price-input" name="items[manual_${index}][price]" placeholder="قیمت" min="0" value="0" />
        </div>
        <div>
          <label>دسته</label>
          <select name="items[manual_${index}][category]">
            <option value="manual" selected>دستی</option>
            <option value="inventory">موجودی انبار</option>
          </select>
        </div>
      </div>
    `;
    manualItemsContainer.appendChild(div);

    const priceInput = div.querySelector('.price-input');
    const priceWrapper = div.querySelector('.price-wrapper');
    const unitButtons = createPriceUnitButtons(priceInput, 0);
    priceWrapper.appendChild(unitButtons);

    div.querySelector('.remove-manual-item').addEventListener('click', () => {
      div.remove();
      updateFinancialSummary();
    });

    const inputsToWatch = div.querySelectorAll('input[type="number"], input[type="checkbox"][name$="[selected]"]');
    inputsToWatch.forEach(input => {
      input.addEventListener('change', updateFinancialSummary);
    });

    updateFinancialSummary();
  });

const openInventorySelectBtn = document.getElementById('open-inventory-select');
openInventorySelectBtn.addEventListener('click', () => {
  const w = screen.availWidth;
  const h = screen.availHeight;
  const newWindow = window.open(
    'inventory_select_sales.php', 
    '_blank', 
    `width=${w},height=${h},top=0,left=0,toolbar=no,menubar=no,location=no,status=no,scrollbars=yes,resizable=yes`
  );
  if (newWindow) {
    newWindow.moveTo(0, 0);
    newWindow.resizeTo(w, h);
    newWindow.focus();
  }
});

  // ⭐⭐ تابع اصلی اضافه کردن آیتم با پشتیبانی کامل کامپوننت‌ها
  window.addInventoryItem = function(item) {
    console.log('=== window.addInventoryItem فراخوانی شد ===');
    console.log('📦 آیتم دریافتی:', JSON.parse(JSON.stringify(item)));
    console.log('🔔 وضعیت آلارم:', alarmSystemActive ? 'فعال - آلارم‌ها نمایش داده می‌شوند' : 'غیرفعال - آلارم‌ها نمایش داده نمی‌شوند');
    
    const container = document.getElementById('manual-items-container');
    const index = container.children.length;

    const priceValue = item.price || 0;
    const categoryLabel = item.category || 'موجودی انبار';
    const productId = (item.product_id && item.product_id !== 'undefined' && item.product_id !== 'null') ? String(item.product_id) : '';
    
    let productAlarms = [];
    let warrantyMonths = null;
    let categoryName = '';
    let components = [];
    
    if (productId) {
      const productInfo = productsData.find(p => p.id == productId);
      if (productInfo) {
        categoryName = productInfo.category_name || '';
        
        // ⭐ فقط در صورت فعال بودن سیستم آلارم، آلارم‌ها را بارگذاری کن
        if (alarmSystemActive) {
          if (productInfo.alarm_configs) {
            try {
              const configs = JSON.parse(productInfo.alarm_configs);
              if (Array.isArray(configs)) {
                productAlarms = configs;
              }
            } catch(e) {
              productAlarms = productInfo.alarm_configs;
            }
          }
        }
        
        warrantyMonths = productInfo.warranty_months;
      }
    }
    
    // ⭐ دریافت کامپوننت‌ها از آیتم
    if (item.components && Array.isArray(item.components)) {
      components = item.components;
      console.log('🔧 تعداد کامپوننت‌ها:', components.length);
    }

    // ⭐ ساخت HTML آلارم‌های محصول اصلی (فقط اگر سیستم فعال باشد)
    let alarmsHTML = '';
    if (alarmSystemActive && productAlarms.length > 0) {
      alarmsHTML = '<div class="item-alarms-section"><div class="alarms-title"><i class="fas fa-bell"></i>آلارم‌های محصول (قابل تغییر)</div>';
      
      productAlarms.forEach((alarm, aIndex) => {
        const alarmDate = calculateAlarmDate(alarm.months);
        alarmsHTML += `
          <div class="alarm-item">
            <div class="alarm-item-info">
              <input type="checkbox" class="alarm-checkbox" checked 
                     name="item_alarms[${index}][${aIndex}][enabled]" value="1" />
              <input type="number" class="alarm-months-input" 
                     name="item_alarms[${index}][${aIndex}][months]" 
                     value="${alarm.months}" min="1" 
                     onchange="updateAlarmDate(this, ${index}, ${aIndex})" />
              <span>ماه</span>
              <span class="alarm-date-display" id="alarm-date-${index}-${aIndex}">موعد: ${alarmDate}</span>
            </div>
            <button type="button" class="btn-remove-alarm" onclick="this.closest('.alarm-item').remove()">
              <i class="fas fa-times"></i>
            </button>
          </div>
        `;
      });
      alarmsHTML += '</div>';
    }

    // ⭐⭐ ساخت HTML کامپوننت‌ها و آلارم‌های آنها (فقط اگر سیستم فعال باشد)
    let componentsHTML = '';
    if (alarmSystemActive && components.length > 0) {
      const componentsWithAlarms = components.filter(c => c.alarm_configs && c.alarm_configs.length > 0);
      
      if (componentsWithAlarms.length > 0) {
        componentsHTML = '<div class="item-components-section"><div class="components-title"><i class="fas fa-cubes"></i>کامپوننت‌های دستگاه با آلارم:</div>';
        
        componentsWithAlarms.forEach((comp, cIndex) => {
          comp.alarm_configs.forEach((alarm, aIndex) => {
            const compAlarmDate = calculateAlarmDate(alarm.months);
            componentsHTML += `
              <div class="component-alarm-item">
                <div class="component-alarm-info">
                  <i class="fas fa-filter" style="color: #0ea5e9;"></i>
                  <strong>${comp.quantity}×</strong> ${comp.name}
                </div>
                <div class="component-alarm-controls">
                  <input type="checkbox" class="alarm-checkbox" checked 
                         name="component_alarms[${index}][${cIndex}][${aIndex}][enabled]" value="1" />
                  <input type="number" class="alarm-months-input" 
                         name="component_alarms[${index}][${cIndex}][${aIndex}][months]" 
                         value="${alarm.months}" min="1" 
                         onchange="updateComponentAlarmDate(this, ${index}, ${cIndex}, ${aIndex})" />
                  <span>ماه</span>
                  <span class="alarm-date-display" id="comp-alarm-date-${index}-${cIndex}-${aIndex}">موعد: ${compAlarmDate}</span>
                  <input type="hidden" name="component_alarms[${index}][${cIndex}][${aIndex}][name]" value="${comp.name}" />
                  <input type="hidden" name="component_alarms[${index}][${cIndex}][${aIndex}][quantity]" value="${comp.quantity}" />
                  <input type="hidden" name="component_alarms[${index}][${cIndex}][${aIndex}][product_id]" value="${comp.product_id || ''}" />
                </div>
              </div>
            `;
          });
        });
        componentsHTML += '</div>';
      } else if (components.length > 0) {
        // نمایش کامپوننت‌های بدون آلارم
        componentsHTML = '<div class="item-meta-info">';
        componentsHTML += '<div class="meta-info-row"><i class="fas fa-info-circle" style="color: #0ea5e9;"></i><span>این دستگاه دارای ' + components.length + ' کامپوننت بدون آلارم است</span></div>';
        componentsHTML += '</div>';
      }
    } else if (!alarmSystemActive && components.length > 0) {
      // اگر سیستم آلارم غیرفعال است، فقط تعداد کامپوننت‌ها را نمایش بده
      componentsHTML = '<div class="item-meta-info">';
      componentsHTML += '<div class="meta-info-row"><i class="fas fa-info-circle" style="color: #94a3b8;"></i><span>این دستگاه دارای ' + components.length + ' کامپوننت است (سیستم آلارم غیرفعال)</span></div>';
      componentsHTML += '</div>';
    }

    let warrantyHTML = '';
    if (warrantyMonths) {
      const warrantyDate = calculateAlarmDate(warrantyMonths);
      warrantyHTML = `
        <div class="item-meta-info">
          <div class="meta-info-row">
            <i class="fas fa-shield-alt" style="color: #8b5cf6;"></i>
            <span>گارانتی تا: <strong>${warrantyDate}</strong> (${warrantyMonths} ماه)</span>
          </div>
        </div>
      `;
    }

    const div = document.createElement('div');
    div.className = 'item-row';
    div.dataset.itemIndex = index;

    div.innerHTML = `
      <div class="item-row-header">
        <div class="checkbox-center">
          <input type="checkbox" id="inv_item_${index}" name="items[inv_${index}][selected]" value="1" checked />
          <label for="inv_item_${index}">${item.name}</label>
        </div>
        <button type="button" class="remove-manual-item" title="حذف">حذف</button>
      </div>
      <div class="item-row-body">
        <input type="hidden" name="items[inv_${index}][name]" value="${item.name}" />
        <input type="hidden" name="items[inv_${index}][category]" value="inventory" />
        <input type="hidden" name="items[inv_${index}][product_id]" value="${productId}" />
        <div>
          <label>تعداد</label>
          <input type="number" class="quantity-input" name="items[inv_${index}][quantity]" value="1" min="1" required />
        </div>
        <div class="price-wrapper">
          <label>قیمت</label>
          <input type="number" class="price-input" name="items[inv_${index}][price]" value="${Math.floor(Math.abs(priceValue) / 1000)}" min="0" required />
        </div>
        <div>
          <label>دسته</label>
          <span style="font-weight:600; color: #f59e0b;">${categoryLabel}</span>
        </div>
      </div>
      ${alarmsHTML}
      ${componentsHTML}
      ${warrantyHTML}
    `;

    const removeBtn = div.querySelector('.remove-manual-item');
    removeBtn.addEventListener('click', () => {
      div.remove();
      updateFinancialSummary();
    });

    container.appendChild(div);
    
    const priceInput = div.querySelector('.price-input');
    const priceWrapper = div.querySelector('.price-wrapper');
    const unitButtons = createPriceUnitButtons(priceInput, priceValue);
    priceWrapper.appendChild(unitButtons);

    const inputsToWatch = div.querySelectorAll('input[type="number"], input[type="checkbox"][name$="[selected]"]');
    inputsToWatch.forEach(input => {
      input.addEventListener('change', updateFinancialSummary);
    });

    updateFinancialSummary();
    
    console.log('✅ آیتم با موفقیت اضافه شد');
  };

  function calculateAlarmDate(months) {
    const today = new Date();
    const futureDate = new Date(today);
    futureDate.setMonth(futureDate.getMonth() + parseInt(months));
    
    const jDate = gregorianToJalali(futureDate.getFullYear(), futureDate.getMonth() + 1, futureDate.getDate());
    return `${jDate[0]}/${String(jDate[1]).padStart(2, '0')}/${String(jDate[2]).padStart(2, '0')}`;
  }

  window.updateAlarmDate = function(input, itemIndex, alarmIndex) {
    const months = parseInt(input.value) || 0;
    if (months > 0) {
      const newDate = calculateAlarmDate(months);
      const displayElem = document.getElementById(`alarm-date-${itemIndex}-${alarmIndex}`);
      if (displayElem) {
        displayElem.textContent = `موعد: ${newDate}`;
      }
    }
  };

  // ⭐ تابع بروزرسانی تاریخ آلارم کامپوننت
  window.updateComponentAlarmDate = function(input, itemIndex, compIndex, alarmIndex) {
    const months = parseInt(input.value) || 0;
    if (months > 0) {
      const newDate = calculateAlarmDate(months);
      const displayElem = document.getElementById(`comp-alarm-date-${itemIndex}-${compIndex}-${alarmIndex}`);
      if (displayElem) {
        displayElem.textContent = `موعد: ${newDate}`;
      }
    }
  };

  function gregorianToJalali(gy, gm, gd) {
    const g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    let jy = (gy <= 1600) ? 0 : 979;
    gy -= (gy <= 1600) ? 621 : 1600;
    const gy2 = (gm > 2) ? (gy + 1) : gy;
    let days = (365 * gy) + (Math.floor((gy2 + 3) / 4)) - (Math.floor((gy2 + 99) / 100)) + (Math.floor((gy2 + 399) / 400)) - 80 + gd + g_d_m[gm - 1];
    jy += 33 * (Math.floor(days / 12053));
    days %= 12053;
    jy += 4 * (Math.floor(days / 1461));
    days %= 1461;
    jy += Math.floor((days - 1) / 365);
    if (days > 365) days = (days - 1) % 365;
    const jm = (days < 186) ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30);
    const jd = 1 + ((days < 186) ? (days % 31) : ((days - 186) % 30));
    return [jy, jm, jd];
  }

  window.addPayment = function(type) {
    const paymentsContainer = document.getElementById('payments-container');
    const paymentItem = document.createElement('div');
    paymentItem.className = 'payment-item';
    paymentItem.dataset.paymentIndex = paymentCounter;
    
    const typeLabels = {
      'cash': 'وجه نقد',
      'card': 'کارت بانکی',
      'check': 'چک',
      'installment': 'اقساط'
    };
    
    const typeClasses = {
      'cash': 'payment-type-cash',
      'card': 'payment-type-card',
      'check': 'payment-type-check',
      'installment': 'payment-type-installment'
    };

    let fieldsHTML = `
      <div class="payment-item-header">
        <span class="payment-type-badge ${typeClasses[type]}">${typeLabels[type]}</span>
        <button type="button" class="remove-payment-btn" onclick="removePayment(${paymentCounter})">
          <i class="fas fa-trash"></i>
          حذف
        </button>
      </div>
      <input type="hidden" name="payments[${paymentCounter}][type]" value="${type}" />
      <div class="payment-fields">
        <div>
          <label>مبلغ (تومان)</label>
          <input type="number" name="payments[${paymentCounter}][amount]" class="payment-amount" min="0" step="1000" required />
        </div>
        <div>
          <label>تاریخ</label>
          <input type="text" name="payments[${paymentCounter}][date_jalali]" placeholder="YYYY/MM/DD" required />
        </div>
    `;

    if (type === 'check') {
      fieldsHTML += `
        <div>
          <label>شماره چک (الزامی)</label>
          <input type="text" name="payments[${paymentCounter}][check_number]" required />
        </div>
        <div>
          <label>نام بانک</label>
          <input type="text" name="payments[${paymentCounter}][check_bank_name]" />
        </div>
        <div>
          <label>شعبه</label>
          <input type="text" name="payments[${paymentCounter}][check_branch]" />
        </div>
        <div>
          <label>شماره حساب</label>
          <input type="text" name="payments[${paymentCounter}][check_account_number]" />
        </div>
        <div>
          <label>مبلغ به ریال</label>
          <input type="number" name="payments[${paymentCounter}][check_amount_rial]" min="0" />
        </div>
      `;
    }

    fieldsHTML += `
        <div style="grid-column: 1 / -1;">
          <label>
            <input type="checkbox" name="payments[${paymentCounter}][is_received]" class="payment-received-checkbox" style="width: auto; display: inline; margin-left: 0.5rem;" />
            دریافت شده
          </label>
        </div>
        <div style="grid-column: 1 / -1;">
          <label>یادداشت</label>
          <input type="text" name="payments[${paymentCounter}][notes]" placeholder="یادداشت اختیاری..." />
        </div>
      </div>
    `;

    paymentItem.innerHTML = fieldsHTML;
    paymentsContainer.appendChild(paymentItem);

    const today = new Date();
    const jToday = gregorianToJalali(today.getFullYear(), today.getMonth() + 1, today.getDate());
    const dateInput = paymentItem.querySelector('input[name*="date_jalali"]');
    dateInput.value = `${jToday[0]}/${String(jToday[1]).padStart(2, '0')}/${String(jToday[2]).padStart(2, '0')}`;

    const amountInput = paymentItem.querySelector('.payment-amount');
    amountInput.addEventListener('input', updateFinancialSummary);

    const receivedCheckbox = paymentItem.querySelector('.payment-received-checkbox');
    receivedCheckbox.addEventListener('change', updateTransactionsDisplay);

    paymentCounter++;
    updateFinancialSummary();
    updateTransactionsDisplay();
  };

  window.removePayment = function(index) {
    const paymentItem = document.querySelector(`[data-payment-index="${index}"]`);
    if (paymentItem) {
      paymentItem.remove();
      updateFinancialSummary();
      updateTransactionsDisplay();
    }
  };

  function updateFinancialSummary() {
    const manualContainer = document.getElementById('manual-items-container');
    const inventoryContainer = document.getElementById('inventory-container');
    let totalItems = 0;

    function processContainer(container) {
      const rows = container.querySelectorAll('.item-row');
      rows.forEach(row => {
        const checkbox = row.querySelector('input[type="checkbox"][name$="[selected]"]');
        if (!checkbox || !checkbox.checked) return;

        const priceInput = row.querySelector('input[type="number"][name$="[price]"]');
        const quantityInput = row.querySelector('input[type="number"][name$="[quantity]"]');
        
        if (!priceInput) return;

        const finalPrice = getFinalPrice(priceInput);
        const quantity = quantityInput ? parseInt(quantityInput.value) || 1 : 1;
        
        totalItems += Math.abs(finalPrice * quantity);
      });
    }

    processContainer(manualContainer);
    processContainer(inventoryContainer);

    const discountAmount = parseInt(document.getElementById('discount_amount').value) || 0;
    const payableAmount = totalItems - discountAmount;

    let paidAmount = 0;
    const paymentItems = document.querySelectorAll('.payment-item');
    paymentItems.forEach(item => {
      const amountInput = item.querySelector('.payment-amount');
      if (amountInput) {
        paidAmount += parseInt(amountInput.value) || 0;
      }
    });

    const remainingAmount = payableAmount - paidAmount;

    document.getElementById('total-items-amount').textContent = totalItems.toLocaleString() + ' تومان';
    document.getElementById('discount-display').textContent = discountAmount.toLocaleString() + ' تومان';
    document.getElementById('payable-amount').textContent = payableAmount.toLocaleString() + ' تومان';
    document.getElementById('paid-display').textContent = paidAmount.toLocaleString() + ' تومان';
    document.getElementById('remaining-display').textContent = remainingAmount.toLocaleString() + ' تومان';

    const remainingDisplay = document.getElementById('remaining-display');
    if (remainingAmount === 0) {
      remainingDisplay.style.color = '#059669';
    } else if (remainingAmount > 0) {
      remainingDisplay.style.color = '#dc2626';
    } else {
      remainingDisplay.style.color = '#92400e';
    }
  }

  function updateTransactionsDisplay() {
    const transactionsContainer = document.getElementById('transactions-display');
    const transactionsList = document.getElementById('transactions-list');
    
    const paymentItems = document.querySelectorAll('.payment-item');
    
    if (paymentItems.length === 0) {
      transactionsContainer.style.display = 'none';
      return;
    }

    transactionsContainer.style.display = 'block';
    transactionsList.innerHTML = '';

    paymentItems.forEach((item, index) => {
      const type = item.querySelector('input[name$="[type]"]').value;
      const amount = item.querySelector('.payment-amount').value;
      const dateJalali = item.querySelector('input[name*="date_jalali"]').value;
      const isReceived = item.querySelector('.payment-received-checkbox').checked;

      const typeLabels = {
        'cash': 'نقد',
        'card': 'کارت',
        'check': 'چک',
        'installment': 'قسط'
      };

      const row = document.createElement('div');
      row.className = 'transaction-row';
      row.innerHTML = `
        <div class="transaction-info">
          <div class="transaction-type">${typeLabels[type]}</div>
          <div class="transaction-amount">${parseInt(amount || 0).toLocaleString()} تومان</div>
          <div class="transaction-date">${dateJalali}</div>
        </div>
        <button type="button" class="receive-btn ${isReceived ? 'received' : ''}" 
                onclick="toggleReceived(${item.dataset.paymentIndex})" 
                ${isReceived ? 'disabled' : ''}>
          ${isReceived ? 'دریافت شده' : 'دریافت'}
        </button>
      `;

      transactionsList.appendChild(row);
    });
  }

  window.toggleReceived = function(index) {
    const paymentItem = document.querySelector(`[data-payment-index="${index}"]`);
    if (paymentItem) {
      const checkbox = paymentItem.querySelector('.payment-received-checkbox');
      checkbox.checked = true;
      updateTransactionsDisplay();
    }
  };

  document.getElementById('manual-items-container').addEventListener('change', updateFinancialSummary);
  document.getElementById('inventory-container').addEventListener('change', updateFinancialSummary);
  document.getElementById('discount_amount').addEventListener('input', updateFinancialSummary);

  document.getElementById('invoiceForm').addEventListener('submit', function(e) {
    console.log('=== ارسال فرم ===');
    
    const documentStatus = document.getElementById('documentStatus');
    if (documentStatus.textContent === 'تکراری') {
      e.preventDefault();
      alert('شماره سند تکراری است. لطفا شماره دیگری انتخاب کنید.');
      document.getElementById('document_number').focus();
      return false;
    }
    
    const allPriceInputs = document.querySelectorAll('input[type="number"][name$="[price]"]');
    allPriceInputs.forEach(priceInput => {
      const finalPrice = getFinalPrice(priceInput);
      priceInput.value = finalPrice;
    });
  });

  updateFinancialSummary();
  
  console.log('✅ تمام event listener ها آماده شدند');
  console.log('🎯 سیستم آماده دریافت محصولات با کامپوننت‌ها');
});

// ⭐⭐⭐ کد جدید رو اینجا اضافه کنید ⭐⭐⭐

// ⭐ دریافت و نمایش تاریخچه تخفیف‌های مشتری
function loadCustomerDiscounts() {
  const customerName = document.getElementById('customer_name').value.trim();
  const subscriptionCode = document.getElementById('subscription_code').value.trim();
  const mobile = document.getElementById('mobile').value.trim();
  const historySection = document.getElementById('discountHistorySection');
  
  console.log('🔍 بررسی تخفیف برای:', customerName, subscriptionCode, mobile);
  
  if (!customerName && !subscriptionCode && !mobile) {
    historySection.style.display = 'none';
    return;
  }
  
  const params = new URLSearchParams();
  if (customerName) params.append('customer_name', customerName);
  if (subscriptionCode) params.append('subscription_code', subscriptionCode);
  if (mobile) params.append('mobile', mobile);
  
  fetch('get_customer_discounts.php?' + params.toString())
    .then(response => response.json())
    .then(data => {
      console.log('📦 پاسخ دریافتی:', data);
      if (data.success && data.discounts && data.discounts.length > 0) {
        displayDiscountHistory(data.discounts, data.stats);
      } else {
        historySection.style.display = 'none';
      }
    })
    .catch(error => {
      console.error('❌ خطا در دریافت تاریخچه تخفیف:', error);
      historySection.style.display = 'none';
    });
}

function displayDiscountHistory(discounts, stats) {
  const historySection = document.getElementById('discountHistorySection');
  const discountCount = document.getElementById('discountCount');
  const statsDiv = document.getElementById('discountStats');
  const listDiv = document.getElementById('discountHistoryList');
  
  if (!discounts || discounts.length === 0) {
    historySection.style.display = 'none';
    return;
  }
  
  historySection.style.display = 'block';
  discountCount.textContent = stats.total_invoices;
  
  statsDiv.innerHTML = `
    <div class="stat-box">
      <div class="stat-box-value">${stats.total_invoices}</div>
      <div class="stat-box-label">تعداد فاکتور</div>
    </div>
    <div class="stat-box">
      <div class="stat-box-value">${Math.round(stats.total_discounts).toLocaleString()}</div>
      <div class="stat-box-label">مجموع تخفیف</div>
    </div>
    <div class="stat-box">
      <div class="stat-box-value">${Math.round(stats.avg_discount).toLocaleString()}</div>
      <div class="stat-box-label">میانگین تخفیف</div>
    </div>
    <div class="stat-box">
      <div class="stat-box-value">${Math.round(stats.max_discount).toLocaleString()}</div>
      <div class="stat-box-label">بیشترین تخفیف</div>
    </div>
  `;
  
  listDiv.innerHTML = discounts.map(d => `
    <div class="discount-item">
      <div class="discount-item-info">
        <div class="discount-item-doc">
          <i class="fas fa-file-invoice" style="color: #f59e0b; margin-left: 0.25rem;"></i>
          فاکتور ${d.document_number}
        </div>
        <div class="discount-item-date">
          <i class="fas fa-calendar" style="margin-left: 0.25rem;"></i>
          ${d.invoice_date_jalali || '-'}
        </div>
      </div>
      <div class="discount-item-amount">
        🎁 ${parseInt(d.discount_amount).toLocaleString()} تومان
      </div>
    </div>
  `).join('');
  
  console.log('✅ تاریخچه تخفیف نمایش داده شد');
}

// ⭐ اصلاح autocomplete برای فراخوانی تاریخچه تخفیف
const originalAutocompleteClick = function(div) {
  document.getElementById('customer_name').value = div.dataset.name;
  document.getElementById('subscription_code').value = div.dataset.subscription;
  document.getElementById('mobile').value = div.dataset.mobile;
  document.getElementById('address').value = div.dataset.address;
  
  // بستن همه suggestion ها
  document.querySelectorAll('.autocomplete-suggestions').forEach(box => {
    box.innerHTML = '';
    box.style.display = 'none';
  });
  
  // فراخوانی تاریخچه تخفیف
  setTimeout(loadCustomerDiscounts, 200);
};

// جایگزینی event listener های autocomplete
document.addEventListener('click', function(e) {
  if (e.target.closest('.autocomplete-suggestion')) {
    const div = e.target.closest('.autocomplete-suggestion');
    originalAutocompleteClick(div);
  }
});

// فراخوانی با blur هم
document.getElementById('customer_name').addEventListener('blur', function() {
  setTimeout(loadCustomerDiscounts, 300);
  
});
</script>
</body>
</html>