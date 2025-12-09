<?php
// edit_invoice.php
session_start();
require "config.php";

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

// دریافت ID فاکتور
$invoice_id = (int)($_GET['id'] ?? 0);
if ($invoice_id <= 0) {
    $_SESSION["error"] = "شناسه فاکتور نامعتبر است.";
    header("Location: view_sales_invoices.php");
    exit;
}

// دریافت اطلاعات فاکتور
$stmt = $pdo->prepare("SELECT * FROM sales_invoices WHERE id = ?");
$stmt->execute([$invoice_id]);
$invoice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$invoice) {
    $_SESSION["error"] = "فاکتور یافت نشد.";
    header("Location: view_sales_invoices.php");
    exit;
}

// دریافت آیتم‌های فاکتور
$stmt = $pdo->prepare("SELECT * FROM sales_invoice_items WHERE invoice_id = ? ORDER BY id");
$stmt->execute([$invoice_id]);
$invoiceItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// دریافت آلارم‌های موجود فاکتور
$stmt = $pdo->prepare("SELECT * FROM customer_alarms WHERE invoice_id = ? ORDER BY alarm_date ASC");
$stmt->execute([$invoice_id]);
$existingAlarms = $stmt->fetchAll(PDO::FETCH_ASSOC);

// دریافت آیتم‌های موجودی انبار
$stmtInventory = $pdo->query("SELECT id, name, price FROM inventory ORDER BY name");
$inventoryItems = $stmtInventory->fetchAll(PDO::FETCH_ASSOC);

// بررسی گروه همکار
$partnerGroupId = null;
try {
    $stmtPartnerGroup = $pdo->query("SELECT id FROM customer_groups WHERE name LIKE '%همکار%' LIMIT 1");
    $partnerGroup = $stmtPartnerGroup->fetch(PDO::FETCH_ASSOC);
    if ($partnerGroup) {
        $partnerGroupId = $partnerGroup['id'];
    }
} catch (Exception $e) {}

// پردازش درخواست ویرایش
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $customer_name = trim($_POST["customer_name"] ?? "");
    $subscription_code = trim($_POST["subscription_code"] ?? "");
    $mobile = trim($_POST["mobile"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $document_number = trim($_POST["document_number"] ?? "");
    $items = $_POST["items"] ?? [];
    $action = $_POST["action"] ?? "save";
    
    // دریافت آلارم‌های حذف شده
    $deleted_alarms = isset($_POST["deleted_alarms"]) ? json_decode($_POST["deleted_alarms"], true) : [];

    if ($customer_name === "" || $document_number === "" || count($items) === 0) {
        $_SESSION["error"] = "لطفا نام مشتری، شماره سند و حداقل یک آیتم را وارد کنید.";
        header("Location: edit_invoice.php?id={$invoice_id}");
        exit;
    }

    // فیلتر کردن آیتم‌های انتخاب شده
    $filteredItems = [];
    foreach ($items as $key => $item) {
        $name = trim($item["name"] ?? "");
        if ($name === "") continue;
        
        if ((isset($item['selected']) && $item['selected'] == '1') || (isset($item['manual']) && $item['manual'] == '1')) {
            $filteredItems[] = $item;
        }
    }

    if (count($filteredItems) === 0) {
        $_SESSION["error"] = "لطفا حداقل یک آیتم را انتخاب یا اضافه کنید.";
        header("Location: edit_invoice.php?id={$invoice_id}");
        exit;
    }

    try {
        $pdo->beginTransaction();

        // بررسی تکراری نبودن شماره سند (جز فاکتور فعلی)
        $stmtCheck = $pdo->prepare("SELECT id FROM sales_invoices WHERE document_number = ? AND id != ?");
        $stmtCheck->execute([$document_number, $invoice_id]);
        if ($stmtCheck->fetch()) {
            throw new Exception("شماره سند تکراری است. لطفا شماره سند دیگری وارد کنید.");
        }

        // بروزرسانی فاکتور
        $stmt = $pdo->prepare("UPDATE sales_invoices SET document_number = ?, customer_name = ?, subscription_code = ?, mobile = ?, address = ? WHERE id = ?");
        $stmt->execute([$document_number, $customer_name, $subscription_code, $mobile, $address, $invoice_id]);

        // حذف آیتم‌های قبلی
        $stmt = $pdo->prepare("DELETE FROM sales_invoice_items WHERE invoice_id = ?");
        $stmt->execute([$invoice_id]);

        // بررسی گروه مشتری
        $isPartnerGroup = false;
        if ($subscription_code) {
            $stmtCustomer = $pdo->prepare("SELECT group_id FROM customers WHERE subscription_code = ? LIMIT 1");
            $stmtCustomer->execute([$subscription_code]);
            $customerData = $stmtCustomer->fetch(PDO::FETCH_ASSOC);
            if ($customerData && $partnerGroupId && $customerData['group_id'] == $partnerGroupId) {
                $isPartnerGroup = true;
            }
        }

        // حذف آلارم‌های مشخص شده
        if (!empty($deleted_alarms)) {
            $placeholders = implode(',', array_fill(0, count($deleted_alarms), '?'));
            $stmt = $pdo->prepare("DELETE FROM customer_alarms WHERE id IN ($placeholders)");
            $stmt->execute($deleted_alarms);
        }

        // حذف گارانتی‌های قبلی
        $stmt = $pdo->prepare("DELETE FROM customer_product_warranties WHERE invoice_id = ?");
        $stmt->execute([$invoice_id]);

        // آماده‌سازی Statement ها
        $stmtItem = $pdo->prepare("INSERT INTO sales_invoice_items (invoice_id, name, price, quantity, category) VALUES (?, ?, ?, ?, ?)");
        $stmtWarranty = $pdo->prepare("INSERT INTO customer_product_warranties (invoice_id, customer_name, subscription_code, mobile, product_name, warranty_start_date, warranty_end_date, warranty_start_jalali, warranty_end_jalali, warranty_months, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");

        $alarmCount = 0;
        $warrantyCount = 0;
        $today = date('Y-m-d');

        // پردازش آیتم‌های جدید
        foreach ($filteredItems as $item) {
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

            // بررسی آلارم و گارانتی (فقط اگر گروه همکار نباشد)
            if ($product_id && $product_id > 0 && !$isPartnerGroup) {
                $stmtProduct = $pdo->prepare("SELECT category_id, alarm_configs, warranty_months FROM products WHERE id = ?");
                $stmtProduct->execute([$product_id]);
                $productData = $stmtProduct->fetch(PDO::FETCH_ASSOC);

                if ($productData) {
                    $category_id = $productData['category_id'];
                    $alarm_configs = $productData['alarm_configs'] ? json_decode($productData['alarm_configs'], true) : [];
                    $warranty_months = $productData['warranty_months'];

                    // **منطق جایگزینی هوشمند آلارم‌ها**
                    if (!empty($alarm_configs)) {
                        // دریافت آلارم‌های قدیمی با همان دسته‌بندی
                        $stmtOldAlarms = $pdo->prepare("
                            SELECT ca.* FROM customer_alarms ca
                            JOIN sales_invoices si ON ca.invoice_id = si.id
                            JOIN sales_invoice_items sii ON si.id = sii.invoice_id
                            JOIN products p ON sii.name = p.name
                            WHERE si.subscription_code = ? AND p.category_id = ? AND ca.is_replaced = 0
                            ORDER BY ca.alarm_date ASC
                        ");
                        $stmtOldAlarms->execute([$subscription_code, $category_id]);
                        $oldAlarms = $stmtOldAlarms->fetchAll(PDO::FETCH_ASSOC);

                        foreach ($alarm_configs as $index => $config) {
                            $alarm_months = (int)($config['months'] ?? 0);
                            if ($alarm_months <= 0) continue;

                            $alarm_date = add_months_to_date($today, $alarm_months);
                            $alarm_date_jalali = get_jalali_date_formatted($alarm_date);

                            // اگر آلارم قدیمی وجود دارد
                            if (!empty($oldAlarms)) {
                                $oldAlarm = array_shift($oldAlarms); // گرفتن اولین آلارم قدیمی

                                // بروزرسانی آلارم قدیمی
                                if ($quantity >= 2) {
                                    // بروزرسانی quantity و تاریخ
                                    $stmtUpdateAlarm = $pdo->prepare("UPDATE customer_alarms SET product_name = ?, quantity = ?, alarm_date = ?, alarm_date_jalali = ?, is_replaced = 1, replaced_at = NOW() WHERE id = ?");
                                    $stmtUpdateAlarm->execute([$name, $quantity, $alarm_date, $alarm_date_jalali, $oldAlarm['id']]);
                                } else {
                                    // جایگزینی نام و تاریخ
                                    $stmtUpdateAlarm = $pdo->prepare("UPDATE customer_alarms SET product_name = ?, alarm_date = ?, alarm_date_jalali = ?, is_replaced = 1, replaced_at = NOW() WHERE id = ?");
                                    $stmtUpdateAlarm->execute([$name, $alarm_date, $alarm_date_jalali, $oldAlarm['id']]);
                                }
                                $alarmCount++;
                            } else {
                                // ایجاد آلارم جدید
                                $stmtAlarm = $pdo->prepare("INSERT INTO customer_alarms (invoice_id, customer_name, subscription_code, mobile, address, product_name, alarm_date, alarm_date_jalali, alarm_config_index, product_category, quantity, status, sms_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'پیگیری نشده', 'pending', NOW())");
                                $stmtAlarm->execute([$invoice_id, $customer_name, $subscription_code, $mobile, $address, $name, $alarm_date, $alarm_date_jalali, $index, $category_id, $quantity]);
                                $alarmCount++;
                            }
                        }
                    }

                    // ثبت گارانتی
                    if ($warranty_months && $warranty_months > 0) {
                        $warranty_start = $today;
                        $warranty_end = add_months_to_date($today, $warranty_months);
                        $warranty_start_jalali = get_jalali_date_formatted($warranty_start);
                        $warranty_end_jalali = get_jalali_date_formatted($warranty_end);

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
                    }
                }
            }
        }

        $pdo->commit();

        $successMessage = "فاکتور فروش شماره {$document_number} با موفقیت بروزرسانی شد.";
        if ($alarmCount > 0) {
            $successMessage .= " ({$alarmCount} آلارم بروز/ایجاد شد)";
        }
        if ($warrantyCount > 0) {
            $successMessage .= " ({$warrantyCount} گارانتی ثبت شد)";
        }

        $_SESSION["message"] = $successMessage;
        
        if ($action === "save_and_print") {
            header("Location: print_invoice.php?id={$invoice_id}");
        } else {
            header("Location: view_sales_invoices.php");
        }
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION["error"] = "خطا در بروزرسانی فاکتور: " . $e->getMessage();
        header("Location: edit_invoice.php?id={$invoice_id}");
        exit;
    }
}

// دریافت تاریخ فارسی امروز
$persian_date = get_persian_date();
$persian_weekday = get_persian_weekday();
$current_time = date('H:i');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ویرایش فاکتور فروش - <?= htmlspecialchars($invoice['document_number']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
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
    background: linear-gradient(90deg, #3b82f6, #2563eb);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }

  h1::before {
    content: "✏️";
    font-size: 2.5rem;
  }

  .admin-badge {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 1rem;
    font-size: 0.8rem;
    font-weight: 700;
    position: fixed;
    top: 1rem;
    left: 1rem;
    z-index: 1000;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .back-link {
    position: fixed;
    top: 1rem;
    right: 1rem;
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

  .back-link:hover {
    transform: translateY(-3px) scale(1.05);
  }

  form {
    max-width: 100%;
    margin: 0 auto;
    background: white;
    padding: 1.5rem;
    border-radius: 1.5rem;
    box-shadow:
      0 20px 40px rgba(59, 130, 246, 0.15),
      0 8px 16px rgba(37, 99, 235, 0.1);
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

  .invoice-info-header {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    border: 2px solid #3b82f6;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    text-align: center;
  }

  .invoice-info-header h2 {
    font-size: 1.5rem;
    font-weight: 900;
    color: #1e40af;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }

  .invoice-info-header p {
    color: #1d4ed8;
    font-weight: 600;
    margin: 0.25rem 0;
  }

  /* بخش آلارم‌های موجود */
  .alarms-section {
    background: linear-gradient(135deg, #fff7ed 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
  }

  .alarms-section h3 {
    font-size: 1.25rem;
    font-weight: 900;
    color: #92400e;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .alarm-item {
    background: white;
    border: 2px solid #fbbf24;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-bottom: 1rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: all 0.3s ease;
  }

  .alarm-item:hover {
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
    transform: translateY(-2px);
  }

  .alarm-info {
    flex: 1;
  }

  .alarm-product {
    font-weight: 700;
    font-size: 1.1rem;
    color: #92400e;
    margin-bottom: 0.5rem;
  }

  .alarm-date {
    color: #b45309;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .alarm-months-input {
    width: 80px;
    padding: 0.5rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.5rem;
    font-size: 0.9rem;
    text-align: center;
    margin-right: 1rem;
  }

  .alarm-months-input:focus {
    border-color: #f59e0b;
    outline: none;
  }

  .btn-delete-alarm {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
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
    transition: all 0.3s ease;
  }

  .btn-delete-alarm:hover {
    transform: scale(1.1);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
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
    border-color: #3b82f6;
    box-shadow: 0 0 8px 3px rgba(59, 130, 246, 0.3);
    outline: none;
  }

  .btn-primary {
    background: linear-gradient(90deg, #3b82f6, #2563eb);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 1rem;
    font-weight: 900;
    font-size: 1rem;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(59, 130, 246, 0.4);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    user-select: none;
  }

  .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px rgba(59, 130, 246, 0.5);
  }

  .btn-save {
    background: linear-gradient(90deg, #10b981, #059669);
    box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
  }

  .btn-save:hover {
    box-shadow: 0 12px 28px rgba(16, 185, 129, 0.5);
  }

  .btn-print {
    background: linear-gradient(90deg, #8b5cf6, #7c3aed);
    box-shadow: 0 8px 20px rgba(139, 92, 246, 0.4);
  }

  .btn-print:hover {
    box-shadow: 0 12px 28px rgba(139, 92, 246, 0.5);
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

  .message {
    max-width: 100%;
    margin: 0 auto 1.5rem;
    padding: 1rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    text-align: center;
    user-select: none;
    position: fixed;
    top: 2rem;
    left: 50%;
    transform: translateX(-50%);
    z-index: 9999;
    min-width: 300px;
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

  .items-section {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    border: 2px solid #e2e8f0;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
  }

  .section-title {
    font-size: 1.25rem;
    font-weight: 900;
    color: #475569;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .existing-items {
    background: linear-gradient(135deg, #fff7ed 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
  }

  .existing-items .section-title {
    color: #92400e;
  }

  .item-row {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin-bottom: 1rem;
    padding: 1rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    background: white;
    position: relative;
  }

  .existing-item-row {
    border: 2px solid #f59e0b;
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
  }

  .existing-item-badge {
    position: absolute;
    top: -0.5rem;
    right: 1rem;
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: 1rem;
    font-size: 0.7rem;
    font-weight: 700;
    z-index: 1;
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
    border-color: #3b82f6;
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
    border-color: #3b82f6;
    transform: translateY(-1px);
  }

  .unit-btn.active {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    border-color: #3b82f6;
    box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
  }

  .price-display {
    font-size: 0.75rem;
    color: #64748b;
    margin-top: 0.25rem;
    font-weight: 600;
  }

  .inventory-select-btn,
  #add-manual-item {
    background: #3b82f6;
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
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }

  .inventory-select-btn:hover,
  #add-manual-item:hover {
    background: #2563eb;
  }

  .remove-item {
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

  .remove-item:hover {
    background: #dc2626;
  }

  #total-sum {
    font-weight: 900;
    font-size: 1.2rem;
    text-align: center;
    margin-top: 1rem;
    padding: 0.75rem 1rem;
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    border: 2px solid #3b82f6;
    border-radius: 0.75rem;
    color: #1e40af;
    user-select: none;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
  }

  .deleted-items-info {
    background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
    border: 2px solid #ef4444;
    border-radius: 1rem;
    padding: 1rem;
    margin-bottom: 1.5rem;
    font-size: 0.9rem;
    color: #dc2626;
    font-weight: 600;
    text-align: center;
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

    .admin-badge,
    .back-link {
      position: static;
      margin: 0.5rem auto;
      width: fit-content;
    }

    .button-container {
      flex-direction: column;
    }

    .button-container button {
      width: 100%;
      min-width: auto;
    }
  }
</style>
</head>
<body>
  <div class="admin-badge">
    <i class="fas fa-user-shield"></i>
    حالت مدیر
  </div>

  <a href="view_sales_invoices.php" class="back-link">
    <i class="fas fa-arrow-right"></i>
    بازگشت
  </a>

  <div class="date-calendar-section">
    <div class="date-display">
      <i class="fas fa-calendar-alt"></i>
      📅 <?= $persian_date ?>
    </div>
    <div class="weekday-display">
      <?= $persian_weekday ?>
    </div>
    <div class="time-display">
      <i class="fas fa-clock"></i>
      ساعت: <span id="current-time"><?= $current_time ?></span>
    </div>
  </div>

  <h1>ویرایش فاکتور فروش</h1>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success">
      <i class="fas fa-check-circle"></i>
      <?= htmlspecialchars($_SESSION["message"]) ?>
    </div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>

  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error">
      <i class="fas fa-exclamation-circle"></i>
      <?= htmlspecialchars($_SESSION["error"]) ?>
    </div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <form method="POST" action="edit_invoice.php?id=<?= $invoice_id ?>" autocomplete="off" id="invoiceForm">
    <div class="invoice-info-header">
      <h2>
        <i class="fas fa-file-invoice"></i>
        اطلاعات فاکتور فعلی
      </h2>
      <p><strong>شماره سند فعلی:</strong> <?= htmlspecialchars($invoice['document_number']) ?></p>
      <p><strong>تاریخ ایجاد:</strong> <?= get_persian_date(date('Y-m-d', strtotime($invoice['created_at']))) ?> - <?= date('H:i', strtotime($invoice['created_at'])) ?></p>
      <p><strong>تعداد آیتم‌های فعلی:</strong> <?= count($invoiceItems) ?> آیتم</p>
    </div>

    <!-- نمایش آلارم‌های موجود -->
    <?php if (count($existingAlarms) > 0): ?>
    <div class="alarms-section">
      <h3>
        <i class="fas fa-bell"></i>
        آلارم‌های موجود فاکتور (<?= count($existingAlarms) ?>)
      </h3>
      <p style="font-size: 0.9rem; color: #b45309; margin-bottom: 1rem;">
        <i class="fas fa-info-circle"></i>
        می‌توانید تعداد ماه آلارم را تغییر دهید یا آلارم‌ها را حذف کنید
      </p>
      <div id="existing-alarms-container">
        <?php foreach ($existingAlarms as $alarm): ?>
          <div class="alarm-item" data-alarm-id="<?= $alarm['id'] ?>">
            <div class="alarm-info">
              <div class="alarm-product">
                <i class="fas fa-box"></i>
                <?= htmlspecialchars($alarm['product_name']) ?>
                <?php if ($alarm['quantity'] > 1): ?>
                  <span style="background: #fbbf24; color: white; padding: 0.25rem 0.5rem; border-radius: 0.5rem; font-size: 0.75rem; margin-right: 0.5rem;">
                    ×<?= $alarm['quantity'] ?>
                  </span>
                <?php endif; ?>
              </div>
              <div class="alarm-date">
                <i class="fas fa-calendar"></i>
                تاریخ موعد: <strong><?= htmlspecialchars($alarm['alarm_date_jalali']) ?></strong>
                <?php if ($alarm['sms_sent']): ?>
                  <span style="color: #059669; font-weight: 700; margin-right: 0.5rem;">
                    <i class="fas fa-check-circle"></i> پیامک ارسال شده
                  </span>
                <?php endif; ?>
              </div>
            </div>
            <div style="display: flex; align-items: center; gap: 0.5rem;">
              <div style="display: flex; flex-direction: column; align-items: center;">
                <label style="font-size: 0.75rem; color: #64748b; margin-bottom: 0.25rem;">ماه‌ها</label>
                <input type="number" 
                       class="alarm-months-input" 
                       value="6" 
                       min="1" 
                       max="120"
                       data-alarm-id="<?= $alarm['id'] ?>"
                       title="تعداد ماه">
              </div>
              <button type="button" 
                      class="btn-delete-alarm" 
                      onclick="deleteAlarm(<?= $alarm['id'] ?>)" 
                      title="حذف آلارم">
                <i class="fas fa-times"></i>
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- فیلد مخفی برای ذخیره آلارم‌های حذف شده -->
    <input type="hidden" name="deleted_alarms" id="deleted_alarms" value="[]">

    <div class="relative">
      <label for="customer_name">نام مشتری</label>
      <input type="text" id="customer_name" name="customer_name" value="<?= htmlspecialchars($invoice['customer_name']) ?>" required class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_customer_name" style="display:none;"></div>
    </div>

    <div class="relative">
      <label for="subscription_code">کد اشتراک</label>
      <input type="text" id="subscription_code" name="subscription_code" value="<?= htmlspecialchars($invoice['subscription_code']) ?>" class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_subscription_code" style="display:none;"></div>
    </div>

    <div class="relative">
      <label for="mobile">شماره موبایل</label>
      <input type="text" id="mobile" name="mobile" value="<?= htmlspecialchars($invoice['mobile']) ?>" class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_mobile" style="display:none;"></div>
    </div>

    <div class="relative">
      <label for="address">آدرس</label>
      <input type="text" id="address" name="address" value="<?= htmlspecialchars($invoice['address']) ?>" class="customer-autocomplete" />
      <div class="autocomplete-suggestions" id="suggestions_address" style="display:none;"></div>
    </div>

    <label for="document_number">شماره سند (الزامی)</label>
    <input type="text" id="document_number" name="document_number" value="<?= htmlspecialchars($invoice['document_number']) ?>" required />

    <!-- آیتم‌های موجود فاکتور -->
    <div class="items-section existing-items">
      <div class="section-title">
        <i class="fas fa-list-ul"></i>
        آیتم‌های موجود فاکتور
      </div>
      <div class="deleted-items-info">
        <i class="fas fa-info-circle"></i>
        توجه: با حذف تیک آیتم‌ها یا حذف کامل آن‌ها، از فاکتور حذف خواهند شد.
      </div>
      <div id="existing-items-container" class="items-container">
        <?php foreach ($invoiceItems as $index => $item): ?>
          <div class="item-row existing-item-row">
            <div class="existing-item-badge">موجود</div>
            <div class="item-row-header">
              <div class="checkbox-center">
                <input type="checkbox" id="existing_item_<?= $index ?>" name="items[existing_<?= $index ?>][selected]" value="1" checked />
                <label for="existing_item_<?= $index ?>"><?= htmlspecialchars($item['name']) ?></label>
              </div>
              <button type="button" class="remove-item" title="حذف" onclick="removeItem(this)">
                <i class="fas fa-trash"></i> حذف
              </button>
            </div>
            <div class="item-row-body">
              <input type="hidden" name="items[existing_<?= $index ?>][name]" value="<?= htmlspecialchars($item['name']) ?>" />
              <input type="hidden" name="items[existing_<?= $index ?>][category]" value="<?= htmlspecialchars($item['category']) ?>" />
              <div>
                <label>تعداد</label>
                <input type="number" class="quantity-input" name="items[existing_<?= $index ?>][quantity]" value="<?= $item['quantity'] ?>" min="1" required />
              </div>
              <div class="price-wrapper">
                <label>قیمت</label>
                <input type="number" class="price-input" name="items[existing_<?= $index ?>][price]" value="<?= floor($item['price'] / 1000) ?>" min="0" required />
              </div>
              <div>
                <label>دسته</label>
                <span style="font-weight: 600; color: #f59e0b;">
                  <?= $item['category'] === 'inventory' ? 'موجودی انبار' : 'دستی' ?>
                </span>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- افزودن آیتم‌های جدید از انبار -->
    <div class="items-section">
      <div class="section-title">
        <i class="fas fa-plus-circle"></i>
        افزودن آیتم‌های جدید از انبار
      </div>
      <button type="button" id="open-inventory-select" class="inventory-select-btn">
        <i class="fas fa-warehouse"></i>
        انتخاب از موجودی انبار
      </button>
      <div id="new-inventory-container" class="items-container"></div>
    </div>

    <!-- افزودن آیتم‌های دستی -->
    <div class="items-section">
      <div class="section-title">
        <i class="fas fa-edit"></i>
        افزودن آیتم‌های دستی
      </div>
      <button type="button" id="add-manual-item" class="inventory-select-btn">
        <i class="fas fa-plus"></i>
        افزودن آیتم دستی
      </button>
      <div id="manual-items-container" class="items-container"></div>
    </div>

    <div id="total-sum">0 تومان</div>

    <div class="button-container">
      <button type="submit" name="action" value="save" class="btn-primary btn-save">
        <i class="fas fa-save"></i>
        ذخیره تغییرات
      </button>
      <button type="submit" name="action" value="save_and_print" class="btn-primary btn-print">
        <i class="fas fa-save"></i>
        <i class="fas fa-print"></i>
        ذخیره و پرینت
      </button>
    </div>
  </form>

<script>
// آرایه برای ذخیره آلارم‌های حذف شده
let deletedAlarms = [];

// تابع حذف آلارم
function deleteAlarm(alarmId) {
  if (!confirm('آیا از حذف این آلارم اطمینان دارید؟')) return;
  
  // افزودن به لیست حذف شده‌ها
  deletedAlarms.push(alarmId);
  document.getElementById('deleted_alarms').value = JSON.stringify(deletedAlarms);
  
  // حذف از UI
  const alarmItem = document.querySelector(`.alarm-item[data-alarm-id="${alarmId}"]`);
  if (alarmItem) {
    alarmItem.style.opacity = '0';
    alarmItem.style.transform = 'translateX(-100%)';
    setTimeout(() => alarmItem.remove(), 300);
  }
  
  console.log('✅ آلارم برای حذف علامت‌گذاری شد:', alarmId);
}

document.addEventListener("DOMContentLoaded", function() {
  console.log('=== edit_invoice.php بارگذاری شد ===');
  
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

  // Autocomplete
  const inputs = document.querySelectorAll('.customer-autocomplete');

  inputs.forEach(input => {
    const suggestionsBox = document.getElementById('suggestions_' + input.id);
    let debounceTimer;

    input.addEventListener('input', function() {
      const term = this.value.trim();
      clearTimeout(debounceTimer);
      if (term.length < 1) {
        suggestionsBox.innerHTML = '';
        suggestionsBox.style.display = 'none';
        return;
      }
      debounceTimer = setTimeout(() => {
        fetch('get_customers.php?term=' + encodeURIComponent(term))
          .then(res => res.json())
          .then(data => {
            if (!Array.isArray(data) || data.length === 0) {
              suggestionsBox.innerHTML = '<div class="autocomplete-suggestion">موردی یافت نشد</div>';
              suggestionsBox.style.display = 'block';
              return;
            }
            suggestionsBox.innerHTML = '';
            data.forEach(cust => {
              const div = document.createElement('div');
              div.className = 'autocomplete-suggestion';
              div.style.padding = '0.5rem 1rem';
              div.style.cursor = 'pointer';
              div.style.transition = 'background-color 0.2s ease';
              div.textContent = cust.name + ' - ' + cust.subscription_code + ' - ' + cust.mobile;
              div.dataset.name = cust.name;
              div.dataset.subscription = cust.subscription_code;
              div.dataset.mobile = cust.mobile;
              div.dataset.address = cust.address;
              
              div.addEventListener('mouseenter', () => {
                div.style.backgroundColor = '#fef3e2';
              });
              div.addEventListener('mouseleave', () => {
                div.style.backgroundColor = 'white';
              });
              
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
          .catch(() => {
            suggestionsBox.innerHTML = '<div style="padding: 0.5rem 1rem;">خطا در بارگذاری</div>';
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
  
  // ایجاد دکمه‌های واحد قیمت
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

  // اضافه کردن دکمه‌های واحد قیمت به آیتم‌های موجود
  document.querySelectorAll('#existing-items-container .price-wrapper').forEach(wrapper => {
    const priceInput = wrapper.querySelector('.price-input');
    const unitButtons = createPriceUnitButtons(priceInput);
    wrapper.appendChild(unitButtons);
    updatePriceDisplay(priceInput, unitButtons);
  });

  // افزودن آیتم دستی
  let manualItemIndex = 0;
  const addManualBtn = document.getElementById('add-manual-item');
  addManualBtn.addEventListener('click', function(e) {
    e.preventDefault();
    const manualItemsContainer = document.getElementById('manual-items-container');
    const index = manualItemIndex++;
    const div = document.createElement('div');
    div.className = 'item-row';
    div.innerHTML = `
      <div class="item-row-header">
        <div class="checkbox-center">
          <input type="checkbox" id="manual_item_${index}" name="items[manual_${index}][selected]" value="1" checked />
          <label for="manual_item_${index}">آیتم جدید ${index + 1}</label>
        </div>
        <button type="button" class="remove-item" title="حذف" onclick="removeItem(this)">
          <i class="fas fa-trash"></i> حذف
        </button>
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

    const inputsToWatch = div.querySelectorAll('input[type="number"], input[type="checkbox"][name$="[selected]"]');
    inputsToWatch.forEach(input => {
      input.addEventListener('change', updateTotalSum);
    });

    updateTotalSum();
  });

  // انتخاب از انبار
  let inventoryItemIndex = 0;
  const openInventorySelectBtn = document.getElementById('open-inventory-select');
  openInventorySelectBtn.addEventListener('click', () => {
    window.open('inventory_select_sales.php', 'inventorySelect', 'width=800,height=600');
  });

  // تابع دریافت آیتم از popup
  window.addInventoryItem = function(item) {
    console.log('=== addInventoryItem در ویرایش فراخوانی شد ===');
    console.log('📦 آیتم دریافتی:', JSON.parse(JSON.stringify(item)));
    
    const container = document.getElementById('new-inventory-container');
    const index = inventoryItemIndex++;

    const priceValue = item.price || 0;
    const categoryLabel = item.category || 'موجودی انبار';
    const productId = (item.product_id && item.product_id !== 'undefined' && item.product_id !== 'null') ? String(item.product_id) : '';
    const alarmMonths = (item.alarm_months && item.alarm_months !== 'null' && item.alarm_months !== '') ? String(item.alarm_months) : '';
    const warrantyMonths = (item.warranty_months && item.warranty_months !== 'null' && item.warranty_months !== '') ? String(item.warranty_months) : '';
    const alarmDate = (item.alarm_date && item.alarm_date !== 'null' && item.alarm_date !== '') ? String(item.alarm_date) : '';
    const warrantyDate = (item.warranty_date && item.warranty_date !== 'null' && item.warranty_date !== '') ? String(item.warranty_date) : '';

    let metaInfo = '';
    if (alarmDate && alarmDate !== '') {
      metaInfo += `<div class="meta-info-row">
        <i class="fas fa-bell" style="color: #f59e0b;"></i>
        <span>🔔 آلارم برای: <strong>${alarmDate}</strong> (${alarmMonths} ماه)</span>
      </div>`;
    }
    
    if (warrantyDate && warrantyDate !== '') {
      metaInfo += `<div class="meta-info-row">
        <i class="fas fa-shield-alt" style="color: #8b5cf6;"></i>
        <span>🛡️ گارانتی تا: <strong>${warrantyDate}</strong> (${warrantyMonths} ماه)</span>
      </div>`;
    }

    const div = document.createElement('div');
    div.className = 'item-row';

    div.innerHTML = `
      <div class="item-row-header">
        <div class="checkbox-center">
          <input type="checkbox" id="new_inv_item_${index}" name="items[new_inv_${index}][selected]" value="1" checked />
          <label for="new_inv_item_${index}">${item.name}</label>
        </div>
        <button type="button" class="remove-item" title="حذف" onclick="removeItem(this)">
          <i class="fas fa-trash"></i> حذف
        </button>
      </div>
      <div class="item-row-body">
        <input type="hidden" name="items[new_inv_${index}][name]" value="${item.name}" />
        <input type="hidden" name="items[new_inv_${index}][category]" value="inventory" />
        <input type="hidden" name="items[new_inv_${index}][product_id]" value="${productId}" />
        <div>
          <label>تعداد</label>
          <input type="number" class="quantity-input" name="items[new_inv_${index}][quantity]" value="1" min="1" required />
        </div>
        <div class="price-wrapper">
          <label>قیمت</label>
          <input type="number" class="price-input" name="items[new_inv_${index}][price]" value="${Math.floor(Math.abs(priceValue) / 1000)}" min="0" required />
        </div>
        <div>
          <label>دسته</label>
          <span style="font-weight:600; color: #3b82f6;">${categoryLabel}</span>
        </div>
      </div>
      ${metaInfo ? `<div class="item-meta-info">${metaInfo}</div>` : ''}
    `;

    container.appendChild(div);
    
    const priceInput = div.querySelector('.price-input');
    const priceWrapper = div.querySelector('.price-wrapper');
    const unitButtons = createPriceUnitButtons(priceInput, priceValue);
    priceWrapper.appendChild(unitButtons);

    const inputsToWatch = div.querySelectorAll('input[type="number"], input[type="checkbox"][name$="[selected]"]');
    inputsToWatch.forEach(input => {
      input.addEventListener('change', updateTotalSum);
    });

    updateTotalSum();
  };

  // حذف آیتم
  window.removeItem = function(btn) {
    const itemRow = btn.closest('.item-row');
    itemRow.remove();
    updateTotalSum();
  };

  // محاسبه مجموع
  function updateTotalSum() {
    const allContainers = [
      document.getElementById('existing-items-container'),
      document.getElementById('new-inventory-container'),
      document.getElementById('manual-items-container')
    ];
    
    let total = 0;

    allContainers.forEach(container => {
      if (!container) return;
      
      const rows = container.querySelectorAll('.item-row');
      rows.forEach(row => {
        const checkbox = row.querySelector('input[type="checkbox"][name$="[selected]"]');
        if (!checkbox || !checkbox.checked) return;

        const priceInput = row.querySelector('input[type="number"][name$="[price]"]');
        const quantityInput = row.querySelector('input[type="number"][name$="[quantity]"]');
        
        if (!priceInput) return;

        const finalPrice = getFinalPrice(priceInput);
        const quantity = quantityInput ? parseInt(quantityInput.value) || 1 : 1;
        
        total += Math.abs(finalPrice * quantity);
      });
    });

    const totalSumElem = document.getElementById('total-sum');
    if (totalSumElem) {
      totalSumElem.textContent = total.toLocaleString() + ' تومان';
    }
  }

  // Handle form submission
  document.getElementById('invoiceForm').addEventListener('submit', function(e) {
    console.log('=== ارسال فرم ویرایش ===');
    
    const allPriceInputs = document.querySelectorAll('input[type="number"][name$="[price]"]');
    allPriceInputs.forEach(priceInput => {
      const finalPrice = getFinalPrice(priceInput);
      priceInput.value = finalPrice;
    });
  });

  // Event listeners
  document.getElementById('existing-items-container').addEventListener('change', updateTotalSum);
  document.getElementById('new-inventory-container').addEventListener('change', updateTotalSum);
  document.getElementById('manual-items-container').addEventListener('change', updateTotalSum);

  updateTotalSum();

  // حذف پیام‌ها پس از 5 ثانیه
  setTimeout(() => {
    const messages = document.querySelectorAll('.message');
    messages.forEach(msg => {
      msg.style.transition = 'all 0.5s ease';
      msg.style.opacity = '0';
      msg.style.transform = 'translateY(-20px)';
      setTimeout(() => msg.remove(), 500);
    });
  }, 5000);
  
  console.log('✅ تمام event listener های ویرایش آماده شدند');
});
</script>
</body>
</html>