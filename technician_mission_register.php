<?php
// technician_mission_register.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "technician") {
    header("Location: login.php");
    exit;
}

// دریافت آیتم‌های موجودی انبار
$stmtInventory = $pdo->query("SELECT id, name, price FROM inventory ORDER BY name");
$inventoryItems = $stmtInventory->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $customer_name = trim($_POST["customer_name"] ?? "");
    $subscription_code = trim($_POST["subscription_code"] ?? "");
    $mobile = trim($_POST["mobile"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $document_number = trim($_POST["document_number"] ?? "");
    $discount = (int)($_POST["discount"] ?? 0);
    $payment_status = $_POST["payment_status"] ?? "pending";
    $description = trim($_POST["description"] ?? "");

    $items = $_POST["items"] ?? [];

    if ($customer_name === "" || count($items) === 0) {
        $_SESSION["error"] = "لطفا نام مشتری و حداقل یک آیتم را وارد کنید.";
        header("Location: technician_mission_register.php");
        exit;
    }

    $filteredItems = [];
    foreach ($items as $item) {
        $name = trim($item["name"] ?? "");
        if ($name === "") continue;
        if ((isset($item['selected']) && $item['selected'] == '1') || (isset($item['manual']) && $item['manual'] == '1')) {
            $filteredItems[] = $item;
        }
    }

    if (count($filteredItems) === 0) {
        $_SESSION["error"] = "لطفا حداقل یک آیتم را انتخاب یا اضافه کنید.";
        header("Location: technician_mission_register.php");
        exit;
    }

    try {
        $pdo->beginTransaction();

        $mission_status = ($payment_status === 'paid') ? 'pending' : 'awaiting_payment';

        $stmt = $pdo->prepare("INSERT INTO missions (technician_id, customer_name, subscription_code, mobile, address, document_number, discount, payment_status, status, description, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$_SESSION["user_id"], $customer_name, $subscription_code, $mobile, $address, $document_number, $discount, $payment_status, $mission_status, $description]);
        $mission_id = $pdo->lastInsertId();

        $stmtItem = $pdo->prepare("INSERT INTO mission_items (mission_id, name, price, quantity, type, category, status_open) VALUES (?, ?, ?, ?, ?, ?, ?)");

        foreach ($filteredItems as $item) {
            $name = trim($item["name"] ?? "");
            $price = (int)($item["price"] ?? 0);
            $quantity = (int)($item["quantity"] ?? 1);
            $type = ($item["type"] ?? "+") === "-" ? "-" : "+";
            $category = $item["category"] ?? "manual";
            $status_open = isset($item["status_open"]) && $item["status_open"] == "1" ? 1 : 0;

            if ($name === "") continue;

            if (in_array($category, ['returned', 'warranty']) && $price == 0) {
                $price = 1;
            }

            error_log("📝 ثبت آیتم: نام={$name}, قیمت={$price}, تعداد={$quantity}, نوع={$type}, دسته={$category}");

            $stmtItem->execute([$mission_id, $name, $price, $quantity, $type, $category, $status_open]);
        }

        if (!empty($document_number)) {
            try {
                $stmtUpdateInvoice = $pdo->prepare("UPDATE sales_invoices SET is_used = TRUE, used_in_mission_id = ? WHERE document_number = ?");
                $stmtUpdateInvoice->execute([$mission_id, $document_number]);
                error_log("✅ فاکتور شماره {$document_number} به عنوان استفاده شده علامت‌گذاری شد");
            } catch (Exception $e) {
                error_log("⚠️ خطا در علامت‌گذاری فاکتور: " . $e->getMessage());
            }
        }

        $pdo->commit();

        if ($payment_status === 'paid') {
            $_SESSION["message"] = "ماموریت شماره {$mission_id} با موفقیت ثبت شد و برای تایید مدیر ارسال شد.";
        } else {
            $_SESSION["message"] = "ماموریت شماره {$mission_id} ثبت شد و در انتظار پرداخت قرار گرفت.";
        }
        
        error_log("✅ ماموریت {$mission_id} ثبت شد با وضعیت {$mission_status}");
        
        header("Location: technician_mission_register.php");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("❌ خطا در ثبت ماموریت: " . $e->getMessage());
        $_SESSION["error"] = "خطا در ثبت ماموریت: " . $e->getMessage();
        header("Location: technician_mission_register.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ثبت ماموریت جدید</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
  }

  h1 {
    text-align: center;
    font-weight: 900;
    font-size: 1.75rem;
    margin-bottom: 1.5rem;
    background: linear-gradient(90deg, #3b82f6, #2563eb);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    user-select: none;
  }

  form {
    max-width: 100%;
    margin: 0 auto;
    background: white;
    padding: 1rem;
    border-radius: 1.5rem;
    box-shadow:
      0 20px 40px rgba(59, 130, 246, 0.15),
      0 8px 16px rgba(99, 102, 241, 0.1);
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
    margin-bottom: 0.35rem;
    font-weight: 700;
    color: #334155;
    font-size: 0.85rem;
  }

  input[type="text"],
  input[type="number"],
  select,
  textarea {
    width: 100%;
    padding: 0.5rem 0.75rem;
    margin-bottom: 0.75rem;
    border: 1.5px solid #cbd5e1;
    border-radius: 0.5rem;
    font-size: 0.9rem;
    transition: border-color 0.3s ease, box-shadow 0.3s ease;
    outline-offset: 2px;
    font-family: 'Vazirmatn', sans-serif;
  }

  textarea {
    resize: vertical;
    min-height: 50px;
    max-height: 90px;
  }

  input[type="text"]:focus,
  input[type="number"]:focus,
  select:focus,
  textarea:focus {
    border-color: #2563eb;
    box-shadow: 0 0 8px 3px rgba(37, 99, 235, 0.3);
    outline: none;
  }

  button {
    background: linear-gradient(90deg, #2563eb, #3b82f6);
    color: white;
    padding: 0.65rem 1.25rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 900;
    font-size: 0.95rem;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(37, 99, 235, 0.4);
    transition: background-position 0.4s ease, transform 0.2s ease;
    background-size: 200% 100%;
    position: relative;
    overflow: hidden;
    user-select: none;
    width: 100%;
    margin-bottom: 0.75rem;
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
    border-radius: 0.75rem;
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
    margin: 0 auto 1rem;
    padding: 0.85rem 1.25rem;
    border-radius: 0.75rem;
    font-weight: 700;
    text-align: center;
    user-select: none;
    font-size: 0.9rem;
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
    margin-bottom: 1rem;
  }

  .item-row {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin-bottom: 0.75rem;
    padding: 0.75rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.5rem;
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

  .item-row input[type="text"],
  .item-row input[type="number"],
  .item-row select {
    font-size: 0.85rem;
    padding: 0.45rem;
    border-radius: 0.5rem;
    border: 1px solid #cbd5e1;
    transition: border-color 0.3s ease;
    margin-bottom: 0.5rem;
  }

  .item-row input[type="text"]:focus,
  .item-row input[type="number"]:focus,
  .item-row select:focus {
    border-color: #2563eb;
    outline: none;
  }

  .item-row label {
    margin: 0;
    font-weight: 600;
    color: #334155;
    user-select: none;
    font-size: 0.8rem;
  }

  .checkbox-center {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 0.5rem;
  }

  .autocomplete-suggestions {
    border: 1.5px solid #cbd5e1;
    max-height: 180px;
    overflow-y: auto;
    background: white;
    position: absolute;
    z-index: 1000;
    width: 100%;
    border-radius: 0.5rem;
    box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
  }

  .autocomplete-suggestion {
    padding: 0.5rem 0.75rem;
    cursor: pointer;
    font-size: 0.85rem;
    transition: background-color 0.2s ease;
  }

  .autocomplete-suggestion:hover {
    background-color: #bfdbfe;
  }

  .relative {
    position: relative;
  }

  .inventory-select-btn,
  .warranty-return-btn,
  #add-manual-item {
    background: #2563eb;
    color: white;
    padding: 0.65rem 0.85rem;
    border: none;
    border-radius: 0.5rem;
    cursor: pointer;
    font-weight: 700;
    margin-bottom: 0.75rem;
    transition: background 0.3s ease;
    user-select: none;
    width: 100%;
    font-size: 0.85rem;
  }

  .inventory-select-btn:hover,
  .warranty-return-btn:hover,
  #add-manual-item:hover {
    background: #1e40af;
  }

  .load-invoice-btn {
    background: #f59e0b;
    color: white;
    padding: 0.45rem 0.75rem;
    border: none;
    border-radius: 0.5rem;
    cursor: pointer;
    font-weight: 700;
    transition: background 0.3s ease;
    user-select: none;
    font-size: 0.8rem;
    width: 100%;
    margin: 0;
    white-space: nowrap;
  }

  .load-invoice-btn:hover {
    background: #d97706;
  }

  .remove-manual-item {
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.4rem 0.75rem;
    font-weight: 700;
    cursor: pointer;
    user-select: none;
    transition: background 0.3s ease;
    font-size: 0.75rem;
    align-self: flex-start;
  }

  .remove-manual-item:hover {
    background: #b91c1c;
  }

  .remove-invoice-item {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.35rem 0.65rem;
    font-weight: 700;
    cursor: pointer;
    user-select: none;
    transition: all 0.3s ease;
    font-size: 0.7rem;
    display: flex;
    align-items: center;
    gap: 0.25rem;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
  }

  .remove-invoice-item:hover {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
  }

  #total-sum {
    font-weight: 900;
    font-size: 1.1rem;
    text-align: center;
    margin-top: 0.75rem;
    padding: 0.65rem 0.85rem;
    background: #dbeafe;
    border-radius: 0.5rem;
    color: #2563eb;
    user-select: none;
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
  }

  .category-returned {
    background-color: #fef3c7;
    border: 1.5px solid #f59e0b;
  }

  .category-warranty {
    background-color: #dbeafe;
    border: 1.5px solid #3b82f6;
  }

  .special-item-notice {
    background: #fef3c7;
    border: 1.5px solid #f59e0b;
    border-radius: 0.5rem;
    padding: 0.45rem;
    margin-top: 0.5rem;
    font-size: 0.75rem;
    color: #92400e;
    font-weight: 700;
    user-select: none;
  }

  .special-item-notice.warranty {
    background: #dbeafe;
    border-color: #3b82f6;
    color: #1e40af;
  }

  .discount-notice {
    background: #ecfdf5;
    border: 1.5px solid #10b981;
    border-radius: 0.5rem;
    padding: 0.65rem;
    margin: 0.75rem 0;
    font-size: 0.85rem;
    color: #065f46;
    font-weight: 700;
    text-align: center;
    user-select: none;
  }

  .payment-status-section {
    background: #f0f9ff;
    border: 2px solid #0ea5e9;
    border-radius: 0.75rem;
    padding: 0.85rem;
    margin-bottom: 1rem;
  }

  .payment-status-section h3 {
    margin: 0 0 0.65rem 0;
    color: #0c4a6e;
    font-weight: 700;
    font-size: 0.95rem;
  }

  .payment-options-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.65rem;
  }

  .payment-option {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.65rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.5rem;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .payment-option:hover {
    border-color: #3b82f6;
    background: #f8fafc;
  }

  .payment-option input[type="radio"] {
    margin: 0;
  }

  .payment-option label {
    margin: 0;
    cursor: pointer;
    font-weight: 600;
    flex: 1;
    font-size: 0.85rem;
  }

  .payment-description {
    font-size: 0.7rem;
    color: #64748b;
    margin-top: 0.15rem;
  }

  .invoice-loaded-item {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 0.75rem;
    padding: 0.85rem;
    margin-bottom: 0.85rem;
    animation: slideUp 0.6s ease-out forwards;
  }

  .invoice-loaded-item .item-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.65rem;
    font-weight: 700;
    color: #92400e;
    flex-wrap: wrap;
    gap: 0.5rem;
    font-size: 0.9rem;
  }

  .price-edit-input,
  .quantity-edit-input {
    background: white;
    border: 2px solid #f59e0b;
    border-radius: 0.5rem;
    padding: 0.35rem 0.5rem;
    font-weight: 700;
    color: #92400e;
    font-size: 0.85rem;
    width: 85px;
    text-align: center;
  }

  .quantity-edit-input {
    border-color: #3b82f6;
    color: #1e40af;
    width: 65px;
  }

  .price-edit-input:focus,
  .quantity-edit-input:focus {
    border-color: #d97706;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  .quantity-edit-input:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
  }

  .quantity-input {
    width: 70px !important;
    display: inline-block !important;
    margin-left: 0.5rem;
  }

  .action-buttons {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 0.65rem;
    margin-top: 0.65rem;
  }

  .action-btn {
    padding: 0.65rem 0.45rem;
    border: none;
    border-radius: 0.5rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.75rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
    position: relative;
    overflow: hidden;
  }

  .action-btn::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.4s ease;
  }

  .action-btn:hover::before {
    left: 100%;
  }

  .action-btn.positive {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
  }

  .action-btn.negative {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
  }

  .action-btn.returned {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(245, 158, 11, 0.3);
  }

  .action-btn.warranty {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
  }

  .action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
  }

  .action-btn.selected {
    transform: scale(1.05);
    box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.8), 0 4px 12px rgba(0, 0, 0, 0.3);
    z-index: 2;
  }

  .description-section {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 2px solid #0ea5e9;
    border-radius: 0.75rem;
    padding: 0.85rem;
    margin-bottom: 1rem;
  }

  .description-section h3 {
    margin: 0 0 0.6rem 0;
    color: #0c4a6e;
    font-weight: 700;
    font-size: 0.95rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .two-column-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem;
    margin-bottom: 0.75rem;
  }

  .field-with-button {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .field-with-button > div {
    flex: 1;
  }

  .field-with-button input {
    margin-bottom: 0;
  }

  .back-link {
    display: block;
    text-align: center;
    margin-top: 0.75rem;
    color: #2563eb;
    font-weight: 700;
    text-decoration: none;
    user-select: none;
    transition: color 0.3s ease;
    font-size: 0.9rem;
  }

  .back-link:hover {
    color: #1e40af;
    text-decoration: underline;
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
      margin-bottom: 2rem;
    }

    label {
      font-size: 0.9rem;
      margin-bottom: 0.5rem;
    }

    input[type="text"],
    input[type="number"],
    select,
    textarea {
      padding: 0.6rem 0.8rem;
      margin-bottom: 1rem;
      font-size: 0.95rem;
    }

    button {
      padding: 0.75rem 1.5rem;
      margin-bottom: 1rem;
      font-size: 1rem;
    }

    .message {
      margin-bottom: 1.5rem;
      padding: 1rem 1.5rem;
      font-size: 1rem;
    }

    .items-container {
      margin-bottom: 1.5rem;
    }
    
    .item-row {
      flex-direction: row;
      align-items: center;
      padding: 1rem;
      margin-bottom: 1rem;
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
      font-size: 0.9rem;
      padding: 0.5rem;
    }

    .item-row label {
      font-size: 0.9rem;
    }
    
    .inventory-select-btn,
    .warranty-return-btn,
    #add-manual-item {
      width: auto;
      display: inline-block;
      margin-left: 1rem;
      padding: 0.75rem 1rem;
      font-size: 0.9rem;
    }
    
    button {
      width: auto;
      display: inline-block;
    }

    .action-buttons {
      grid-template-columns: repeat(4, 1fr);
    }

    .action-btn {
      padding: 0.5rem;
      font-size: 0.8rem;
    }

    .invoice-loaded-item {
      padding: 1rem;
      margin-bottom: 1rem;
    }

    .invoice-loaded-item .item-info {
      flex-wrap: nowrap;
      margin-bottom: 0.75rem;
      font-size: 1rem;
    }

    .price-edit-input {
      width: 100px;
      font-size: 0.9rem;
      padding: 0.4rem 0.6rem;
    }

    .quantity-edit-input {
      width: 70px;
      font-size: 0.9rem;
      padding: 0.4rem 0.6rem;
    }

    .payment-status-section {
      padding: 1rem;
      margin-bottom: 1.5rem;
    }

    .payment-status-section h3 {
      margin-bottom: 0.75rem;
      font-size: 1rem;
    }

    .payment-options-row {
      gap: 0.75rem;
    }

    .payment-option {
      padding: 0.75rem;
    }

    .payment-option label {
      font-size: 0.9rem;
    }

    .payment-description {
      font-size: 0.75rem;
    }

    .description-section {
      padding: 1rem;
      margin-bottom: 1.5rem;
    }

    .description-section h3 {
      margin-bottom: 0.75rem;
      font-size: 1rem;
    }

    textarea {
      min-height: 60px;
      max-height: 100px;
    }

    #total-sum {
      font-size: 1.2rem;
      padding: 0.75rem 1rem;
      margin-top: 1rem;
    }

    .discount-notice {
      padding: 0.75rem;
      margin: 1rem 0;
      font-size: 0.9rem;
    }

    .special-item-notice {
      padding: 0.5rem;
      font-size: 0.8rem;
    }

    .load-invoice-btn {
      width: auto;
      display: inline-block;
      margin: 0 0 0 0.5rem;
      padding: 0.5rem 1rem;
      font-size: 0.85rem;
    }

    .field-with-button {
      flex-direction: row;
      align-items: flex-end;
    }

    .two-column-row {
      gap: 1rem;
      margin-bottom: 1rem;
    }

    .back-link {
      margin-top: 1rem;
      font-size: 1rem;
    }

    .autocomplete-suggestions {
      max-height: 200px;
    }

    .autocomplete-suggestion {
      padding: 0.5rem 1rem;
      font-size: 0.9rem;
    }
  }

  @keyframes fadeOut {
    from {
      opacity: 1;
      transform: scale(1) translateY(0);
    }
    to {
      opacity: 0;
      transform: scale(0.8) translateY(-20px);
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
</style>
<script>
document.addEventListener("DOMContentLoaded", function() {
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
              div.textContent = cust.name + ' - ' + cust.subscription_code + ' - ' + cust.mobile + ' - ' + cust.address;
              div.dataset.name = cust.name;
              div.dataset.subscription = cust.subscription_code;
              div.dataset.mobile = cust.mobile;
              div.dataset.address = cust.address;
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
            suggestionsBox.innerHTML = '<div class="autocomplete-suggestion">خطا در بارگذاری</div>';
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
          <div>
            <label>تعداد</label>
            <input type="number" class="quantity-input" name="items[inv_${index}][quantity]" value="1" min="1" required />
          </div>
          <div>
            <label>قیمت</label>
            <input type="number" name="items[inv_${index}][price]" value="${item.price}" min="0" required />
          </div>
          <div>
            <label>نوع</label>
            <select name="items[inv_${index}][type]">
              <option value="+">واریز (+)</option>
              <option value="-">کسر (-)</option>
            </select>
          </div>
          <div>
            <label>دسته</label>
            <select name="items[inv_${index}][category]" disabled>
              <option value="inventory" selected>موجودی انبار</option>
            </select>
          </div>
          <div class="checkbox-center">
            <input type="checkbox" name="items[inv_${index}][status_open]" value="1" checked />
            <label>باز</label>
          </div>
        </div>
      `;
      inventoryContainer.appendChild(div);

      const quantityInput = div.querySelector('.quantity-input');
      quantityInput.addEventListener('change', updateTotalSum);
      
      const priceInput = div.querySelector('input[type="number"][name$="[price]"]');
      priceInput.addEventListener('change', updateTotalSum);
      
      const typeSelect = div.querySelector('select[name$="[type]"]');
      typeSelect.addEventListener('change', updateTotalSum);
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
        <button type="button" class="remove-manual-item" title="حذف">✖ حذف</button>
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
        <div>
          <label>قیمت</label>
          <input type="number" name="items[manual_${index}][price]" placeholder="قیمت" min="0" />
        </div>
        <div>
          <label>نوع</label>
          <select name="items[manual_${index}][type]">
            <option value="+">واریز (+)</option>
            <option value="-">کسر (-)</option>
          </select>
        </div>
        <div>
          <label>دسته</label>
          <select name="items[manual_${index}][category]" onchange="handleCategoryChange(this)">
            <option value="manual" selected>دستی</option>
            <option value="inventory">موجودی انبار</option>
            <option value="returned">🔄 برگشتی</option>
            <option value="warranty">🛡️ گارانتی</option>
          </select>
        </div>
        <div class="checkbox-center">
          <input type="checkbox" name="items[manual_${index}][status_open]" value="1" checked />
          <label>باز</label>
        </div>
      </div>
    `;
    manualItemsContainer.appendChild(div);

    div.querySelector('.remove-manual-item').addEventListener('click', () => {
      div.remove();
      updateTotalSum();
    });

    const inputsToWatch = div.querySelectorAll('input[type="number"], select[name$="[type]"], input[type="checkbox"][name$="[selected]"]');
    inputsToWatch.forEach(input => {
      input.addEventListener('change', updateTotalSum);
    });

    updateTotalSum();
  });

  const openInventorySelectBtn = document.getElementById('open-inventory-select');
  openInventorySelectBtn.addEventListener('click', () => {
    window.open('inventory_select.php', 'inventorySelect', 'width=800,height=600');
  });

  const openWarrantyReturnBtn = document.getElementById('open-warranty-return-select');
  openWarrantyReturnBtn.addEventListener('click', () => {
    window.open('warranty_return_select.php', 'warrantyReturnSelect', 'width=900,height=700');
  });

  const loadInvoiceBtn = document.getElementById('load-invoice-btn');
  loadInvoiceBtn.addEventListener('click', function() {
    const documentNumber = document.getElementById('document_number').value.trim();
    if (!documentNumber) {
      alert('⚠️ ابتدا شماره سند را وارد کنید.');
      document.getElementById('document_number').focus();
      return;
    }

    loadInvoiceBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    loadInvoiceBtn.disabled = true;

    fetch('get_invoice_items.php?document_number=' + encodeURIComponent(documentNumber))
      .then(response => response.json())
      .then(data => {
        if (data.error) {
          alert('❌ ' + data.error);
          return;
        }

        if (data.success && data.invoice && data.items) {
          loadInvoiceData(data.invoice, data.items);
        }
      })
      .catch(error => {
        console.error('خطا در بارگذاری فاکتور:', error);
        alert('❌ خطا در بارگذاری فاکتور');
      })
      .finally(() => {
        loadInvoiceBtn.innerHTML = '📥 بارگذاری';
        loadInvoiceBtn.disabled = false;
      });
  });

  function loadInvoiceData(invoice, items) {
    document.getElementById('customer_name').value = invoice.customer_name || '';
    document.getElementById('subscription_code').value = invoice.subscription_code || '';
    document.getElementById('mobile').value = invoice.mobile || '';
    document.getElementById('address').value = invoice.address || '';

    const invoiceItemsContainer = document.getElementById('invoice-items-container');
    invoiceItemsContainer.innerHTML = '';
    
    items.forEach((item, index) => {
      addInvoiceItem(item, index);
    });

    alert('✅ فاکتور با موفقیت بارگذاری شد.');
    updateTotalSum();
  }

  function addInvoiceItem(item, index) {
    const container = document.getElementById('invoice-items-container');
    const div = document.createElement('div');
    div.className = 'invoice-loaded-item';
    div.dataset.invoiceItemId = item.id;

    div.innerHTML = `
      <div class="item-info">
        <span><strong>${item.name}</strong></span>
        <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
          <input type="number" class="quantity-edit-input" value="${item.quantity || 1}" min="1" 
                 onchange="updateInvoiceItemQuantity(${index}, this.value)" 
                 placeholder="تعداد" />
          <span style="font-size: 0.75rem; color: #64748b;">عدد</span>
          <input type="number" class="price-edit-input" value="${item.price}" min="0" 
                 onchange="updateInvoiceItemPrice(${index}, this.value)" 
                 placeholder="قیمت" />
          <button type="button" class="remove-invoice-item" title="حذف آیتم فاکتور">
            <i class="fas fa-trash"></i>
            حذف
          </button>
        </div>
      </div>
      <div class="action-buttons">
        <button type="button" class="action-btn positive" data-type="+" data-category="manual" data-price="${item.price}">
          <i class="fas fa-plus"></i>
          واریز (+)
        </button>
        <button type="button" class="action-btn negative" data-type="-" data-category="manual" data-price="${item.price}">
          <i class="fas fa-minus"></i>
          کسر (-)
        </button>
        <button type="button" class="action-btn returned" data-type="-" data-category="returned" data-price="1">
          <i class="fas fa-undo"></i>
          برگشتی
        </button>
        <button type="button" class="action-btn warranty" data-type="-" data-category="warranty" data-price="1">
          <i class="fas fa-shield-alt"></i>
          گارانتی
        </button>
      </div>
      <input type="hidden" name="items[invoice_${index}][name]" value="${item.name}" />
      <input type="hidden" name="items[invoice_${index}][quantity]" value="${item.quantity || 1}" id="invoice-quantity-${index}" />
      <input type="hidden" name="items[invoice_${index}][price]" value="0" id="invoice-price-${index}" />
      <input type="hidden" name="items[invoice_${index}][type]" value="+" id="invoice-type-${index}" />
      <input type="hidden" name="items[invoice_${index}][category]" value="manual" id="invoice-category-${index}" />
      <input type="hidden" name="items[invoice_${index}][selected]" value="0" id="invoice-selected-${index}" />
      <input type="hidden" name="items[invoice_${index}][status_open]" value="1" />
    `;

    const removeInvoiceBtn = div.querySelector('.remove-invoice-item');
    removeInvoiceBtn.addEventListener('click', function() {
      if (confirm('❓ آیا از حذف این آیتم فاکتور مطمئن هستید؟')) {
        div.style.animation = 'fadeOut 0.4s ease-out';
        setTimeout(() => {
          div.remove();
          updateTotalSum();
        }, 400);
      }
    });

    const actionButtons = div.querySelectorAll('.action-btn');
    actionButtons.forEach(btn => {
      btn.addEventListener('click', function() {
        actionButtons.forEach(b => b.classList.remove('selected'));
        this.classList.add('selected');
        
        const type = this.dataset.type;
        const category = this.dataset.category;
        const priceInput = div.querySelector('.price-edit-input');
        const price = category === 'returned' || category === 'warranty' ? 
                     this.dataset.price : priceInput.value;
        
        document.getElementById(`invoice-price-${index}`).value = price;
        document.getElementById(`invoice-type-${index}`).value = type;
        document.getElementById(`invoice-category-${index}`).value = category;
        document.getElementById(`invoice-selected-${index}`).value = '1';
        
        updateTotalSum();
        
        this.style.transform = 'scale(0.95)';
        setTimeout(() => {
          this.style.transform = '';
        }, 150);
      });
    });

    container.appendChild(div);
  }

  window.updateInvoiceItemQuantity = function(index, newQuantity) {
    document.getElementById(`invoice-quantity-${index}`).value = newQuantity;
    updateTotalSum();
  };

  window.updateInvoiceItemPrice = function(index, newPrice) {
    const containers = document.querySelectorAll('.invoice-loaded-item');
    const container = containers[index];
    
    if (container) {
      const positiveBtn = container.querySelector('.action-btn.positive');
      const negativeBtn = container.querySelector('.action-btn.negative');
      
      if (positiveBtn) positiveBtn.dataset.price = newPrice;
      if (negativeBtn) negativeBtn.dataset.price = newPrice;
      
      const selectedBtn = container.querySelector('.action-btn.selected');
      if (selectedBtn && (selectedBtn.classList.contains('positive') || selectedBtn.classList.contains('negative'))) {
        document.getElementById(`invoice-price-${index}`).value = newPrice;
        updateTotalSum();
      }
    }
  };

  window.handleCategoryChange = function(selectElement) {
    const row = selectElement.closest('.item-row');
    const priceInput = row.querySelector('input[type="number"][name$="[price]"]');
    const category = selectElement.value;
    
    if (category === 'returned') {
      row.classList.add('category-returned');
      priceInput.placeholder = 'قیمت برگشتی (اختیاری - پیش‌فرض: 1)';
      showSpecialItemNotice(row, 'returned');
    } else if (category === 'warranty') {
      row.classList.add('category-warranty');
      priceInput.placeholder = 'قیمت گارانتی (اختیاری - پیش‌فرض: 1)';
      showSpecialItemNotice(row, 'warranty');
    } else {
      row.classList.remove('category-returned', 'category-warranty');
      priceInput.placeholder = 'قیمت';
      removeSpecialItemNotice(row);
    }
  };

  function showSpecialItemNotice(row, type) {
    removeSpecialItemNotice(row);
    
    const notice = document.createElement('div');
    notice.className = `special-item-notice ${type}`;
    
    if (type === 'returned') {
      notice.innerHTML = '🔄 این آیتم به صفحه مدیریت برگشتی‌ها ارسال خواهد شد';
    } else if (type === 'warranty') {
      notice.innerHTML = '🛡️ این آیتم به صفحه مدیریت گارانتی‌ها ارسال خواهد شد';
    }
    
    row.appendChild(notice);
  }

  function removeSpecialItemNotice(row) {
    const existingNotice = row.querySelector('.special-item-notice');
    if (existingNotice) {
      existingNotice.remove();
    }
  }

  window.addInventoryItem = function(item) {
    console.log('🔍 دریافت آیتم:', item);
    
    const container = document.getElementById('manual-items-container');
        const index = container.children.length;

    let priceValue = item.price || 0;
    let categoryLabel = item.category;
    let categoryClass = '';

    if (item.category === 'returned') {
      categoryLabel = '🔄 برگشتی';
      categoryClass = 'category-returned';
      if (priceValue == 0) priceValue = 1;
    } else if (item.category === 'warranty') {
      categoryLabel = '🛡️ گارانتی';
      categoryClass = 'category-warranty';
      if (priceValue == 0) priceValue = 1;
    } else {
      categoryLabel = 'موجودی انبار';
    }

    const div = document.createElement('div');
    div.className = `item-row ${categoryClass}`;

    div.innerHTML = `
      <div class="item-row-header">
        <div class="checkbox-center">
          <input type="checkbox" id="inv_item_${index}" name="items[inv_${index}][selected]" value="1" checked />
          <label for="inv_item_${index}">${item.name}</label>
        </div>
        <button type="button" class="remove-manual-item" title="حذف">✖ حذف</button>
      </div>
      <div class="item-row-body">
        <input type="hidden" name="items[inv_${index}][name]" value="${item.name}" />
        <input type="hidden" name="items[inv_${index}][category]" value="${item.category}" />
        <div>
          <label>تعداد</label>
          <input type="number" class="quantity-input" name="items[inv_${index}][quantity]" value="1" min="1" required />
        </div>
        <div>
          <label>قیمت</label>
          <input type="number" name="items[inv_${index}][price]" value="${Math.abs(priceValue)}" min="0" required />
        </div>
        <div>
          <label>نوع</label>
          <select name="items[inv_${index}][type]">
            <option value="+">واریز (+)</option>
            <option value="-">کسر (-)</option>
          </select>
        </div>
        <div>
          <label>دسته</label>
          <span style="font-weight:600; color: ${item.category === 'returned' ? '#92400e' : '#1e40af'};">${categoryLabel}</span>
        </div>
        <div class="checkbox-center">
          <input type="checkbox" name="items[inv_${index}][status_open]" value="1" checked />
          <label>باز</label>
        </div>
      </div>
    `;

    const typeSelect = div.querySelector(`select[name="items[inv_${index}][type]"]`);
    if (item.type === '-' || item.type === '+') {
      typeSelect.value = item.type;
    } else {
      typeSelect.value = item.category === 'returned' ? '-' : '+';
    }

    const removeBtn = div.querySelector('.remove-manual-item');
    removeBtn.addEventListener('click', () => {
      div.remove();
      updateTotalSum();
    });

    const inputsToWatch = div.querySelectorAll('input[type="number"], select[name$="[type]"], input[type="checkbox"][name$="[selected]"]');
    inputsToWatch.forEach(input => {
      input.addEventListener('change', updateTotalSum);
    });

    container.appendChild(div);
    updateTotalSum();
  };

  function updateTotalSum() {
    const manualContainer = document.getElementById('manual-items-container');
    const inventoryContainer = document.getElementById('inventory-container');
    const invoiceContainer = document.getElementById('invoice-items-container');
    const discountInput = document.getElementById('discount');
    let total = 0;

    function processContainer(container) {
      const rows = container.querySelectorAll('.item-row');
      rows.forEach(row => {
        const checkbox = row.querySelector('input[type="checkbox"][name$="[selected]"]');
        if (!checkbox || !checkbox.checked) return;

        const priceInput = row.querySelector('input[type="number"][name$="[price]"]');
        const quantityInput = row.querySelector('input[type="number"][name$="[quantity]"]');
        const typeSelect = row.querySelector('select[name$="[type]"]');
        if (!priceInput || !typeSelect) return;

        const rawPrice = parseInt(priceInput.value) || 0;
        const quantity = quantityInput ? parseInt(quantityInput.value) || 1 : 1;
        const type = typeSelect.value;
        
        if (type === '-') {
          total -= Math.abs(rawPrice * quantity);
        } else {
          total += Math.abs(rawPrice * quantity);
        }
      });
    }

    function processInvoiceContainer(container) {
      const items = container.querySelectorAll('.invoice-loaded-item');
      items.forEach(item => {
        const selectedInput = item.querySelector('input[name$="[selected]"]');
        if (!selectedInput || selectedInput.value !== '1') return;

        const priceInput = item.querySelector('input[name$="[price]"]');
        const quantityInput = item.querySelector('input[name$="[quantity]"]');
        const typeInput = item.querySelector('input[name$="[type]"]');
        
        if (!priceInput || !typeInput) return;

        const rawPrice = parseInt(priceInput.value) || 0;
        const quantity = quantityInput ? parseInt(quantityInput.value) || 1 : 1;
        const type = typeInput.value;
        
        if (type === '-') {
          total -= Math.abs(rawPrice * quantity);
        } else {
          total += Math.abs(rawPrice * quantity);
        }
      });
    }

    processContainer(manualContainer);
    processContainer(inventoryContainer);
    processInvoiceContainer(invoiceContainer);

    const discountAmount = parseInt(discountInput.value) || 0;
    if (discountAmount > 0) {
      total += discountAmount;
    }

    const totalSumElem = document.getElementById('total-sum');
    if (totalSumElem) {
      totalSumElem.textContent = (total >= 0 ? '+' : '') + total.toLocaleString() + ' تومان';
      totalSumElem.style.color = total >= 0 ? '#065f46' : '#b91c1c';
    }

    updateDiscountNotice(discountAmount);
  }

  function updateDiscountNotice(discountAmount) {
    const existingNotice = document.getElementById('discount-notice');
    if (existingNotice) {
      existingNotice.remove();
    }

    if (discountAmount > 0) {
      const notice = document.createElement('div');
      notice.id = 'discount-notice';
      notice.className = 'discount-notice';
      notice.innerHTML = `💰 تخفیف ${discountAmount.toLocaleString()} تومان به عنوان واریز به کیف پول اضافه خواهد شد`;
      
      const totalSumElem = document.getElementById('total-sum');
      totalSumElem.parentNode.insertBefore(notice, totalSumElem);
    }
  }

  document.getElementById('discount').addEventListener('input', updateTotalSum);
  document.getElementById('manual-items-container').addEventListener('change', updateTotalSum);
  document.getElementById('inventory-container').addEventListener('change', updateTotalSum);

  updateTotalSum();
});
</script>
</head>
<body>
  <h1>ثبت ماموریت جدید</h1>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success"><?= htmlspecialchars($_SESSION["message"]) ?></div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>
  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <form method="POST" action="technician_mission_register.php" autocomplete="off">
    <!-- اطلاعات مشتری - دوتا دوتا -->
    <div class="two-column-row">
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
    </div>

    <div class="two-column-row">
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
    </div>

    <!-- شماره سند و تخفیف - دوتا یه خط -->
    <div class="two-column-row">
      <div class="field-with-button">
        <div>
          <label for="document_number">شماره سند</label>
          <input type="text" id="document_number" name="document_number" />
        </div>
        <button type="button" id="load-invoice-btn" class="load-invoice-btn">
          📥 بارگذاری
        </button>
      </div>

      <div>
        <label for="discount">تخفیف (تومان)</label>
        <input type="number" id="discount" name="discount" value="0" min="0" />
      </div>
    </div>

    <!-- توضیحات -->
    <div class="description-section">
      <h3>
        <i class="fas fa-comment-alt"></i>
        توضیحات
      </h3>
      <textarea id="description" name="description" placeholder="توضیحات اضافی..."></textarea>
    </div>

    <!-- آیتم‌های بارگذاری شده از فاکتور -->
    <div id="invoice-items-container" style="margin-bottom: 1rem;"></div>

    <!-- وضعیت پرداخت - دوتا یه خط -->
    <div class="payment-status-section">
      <h3>💳 وضعیت پرداخت</h3>
      
      <div class="payment-options-row">
        <div class="payment-option">
          <input type="radio" id="payment_paid" name="payment_status" value="paid" checked />
          <div>
            <label for="payment_paid">✅ پرداخت شده</label>
            <div class="payment-description">ارسال به مدیر</div>
          </div>
        </div>
        
        <div class="payment-option">
          <input type="radio" id="payment_pending" name="payment_status" value="pending" />
          <div>
            <label for="payment_pending">⏳ انتظار پرداخت</label>
            <div class="payment-description">در صف انتظار</div>
          </div>
        </div>
      </div>
    </div>

    <label>آیتم‌های موجودی انبار</label>
    <div id="inventory-container" class="items-container"></div>

    <button type="button" id="open-inventory-select" class="inventory-select-btn">
      📦 انتخاب از موجودی انبار
    </button>

    <button type="button" id="open-warranty-return-select" class="warranty-return-btn">
      🔄 انتخاب برگشتی و گارانتی
    </button>

    <label>آیتم‌های اضافه شده</label>
    <div id="manual-items-container" class="items-container"></div>
    <button id="add-manual-item" class="inventory-select-btn" style="background:#4f46e5;">
      ➕ افزودن آیتم دستی
    </button>

    <div id="total-sum">0 تومان</div>

    <button type="submit">📝 ثبت ماموریت</button>

    <a href="technician_dashboard.php" class="back-link">
      ← بازگشت به داشبورد
    </a>
  </form>
</body>
</html>