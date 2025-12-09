<?php
// missions.php - نسخه بهبود یافته با سرچ زنده و تایید بدون رفرش
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// پردازش AJAX برای تایید/رد
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    $mission_id = (int)($_POST["mission_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($mission_id > 0 && in_array($action, ["approve", "reject"])) {
        $stmt = $pdo->prepare("SELECT * FROM missions WHERE id = ? AND status = 'pending'");
        $stmt->execute([$mission_id]);
        $mission = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($mission) {
            if ($action === "approve") {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("UPDATE missions SET status = 'approved' WHERE id = ?");
                    $stmt->execute([$mission_id]);

                    $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ?");
                    $stmtItems->execute([$mission_id]);
                    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

                    $totalAmount = 0;
                    $itemsDescription = [];
                    $returnedCount = 0;
                    $warrantyCount = 0;

                    error_log("=== شروع پردازش ماموریت {$mission_id} ===");
                    error_log("تعداد آیتم‌ها: " . count($items));

                    foreach ($items as $item) {
                        $quantity = isset($item["quantity"]) ? (int)$item["quantity"] : 1;
                        error_log("آیتم: " . $item['name'] . " - تعداد: {$quantity} - دسته: " . $item['category'] . " - قیمت: " . $item['price'] . " - نوع: " . $item['type']);
                        
                        $amount = (int)$item["price"] * $quantity;
                        if ($item["type"] === "-") {
                            $amount = -$amount;
                        }
                        
                        if (in_array($item["category"], ['returned', 'warranty'])) {
                            error_log("🔍 آیتم برگشتی/گارانتی پیدا شد: " . $item['name'] . " - نوع: " . $item['category']);
                            
                            try {
                                $itemPrice = abs($amount);
                                if ($itemPrice == 0) {
                                    $itemPrice = 1 * $quantity;
                                }
                                
                                $testStmt = $pdo->prepare("
                                    INSERT INTO returns_warranties 
                                    (mission_id, technician_id, customer_name, customer_phone, item_name, item_price, type, status, description, created_at) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW())
                                ");
                                
                                $result = $testStmt->execute([
                                    $mission_id,
                                    $mission["technician_id"], 
                                    $mission["customer_name"], 
                                    $mission["mobile"] ?? '',
                                    $item['name'] . ($quantity > 1 ? " (تعداد: {$quantity})" : ''), 
                                    $itemPrice,
                                    $item["category"],
                                    "از ماموریت شماره {$mission_id} - " . ($item["category"] === 'returned' ? 'کالای برگشتی' : 'خدمات گارانتی') . ($quantity > 1 ? " - تعداد: {$quantity}" : '')
                                ]);
                                
                                if ($result) {
                                    error_log("✅ آیتم با موفقیت در returns_warranties ثبت شد - ID: " . $pdo->lastInsertId());
                                    if ($item["category"] === 'returned') {
                                        $returnedCount += $quantity;
                                    } else {
                                        $warrantyCount += $quantity;
                                    }
                                }
                                
                            } catch (Exception $e) {
                                error_log("❌ Exception در ثبت returns_warranties: " . $e->getMessage());
                            }
                        }
                        
                        if ($amount !== 0) {
                            $totalAmount += $amount;
                            $itemsDescription[] = $item['name'] . ($quantity > 1 ? " (×{$quantity})" : '') . ' (' . ($item["type"] === "+" ? "+" : "") . number_format($amount) . ')';
                        }
                    }

                    $discountAmount = (int)$mission["discount"];
                    if ($discountAmount > 0) {
                        $totalAmount += $discountAmount;
                        $itemsDescription[] = "تخفیف (+" . number_format($discountAmount) . ")";
                        error_log("💰 تخفیف {$discountAmount} به عنوان واریز اضافه شد");
                    }

                    if ($totalAmount !== 0) {
                        $description = "ماموریت شماره {$mission_id} - " . implode(', ', $itemsDescription);

                        $stmtInsert = $pdo->prepare("INSERT INTO wallet_transactions (wallet_id, amount, description, created_at) VALUES (?, ?, ?, NOW())");
                        $stmtInsert->execute([$mission["technician_id"], $totalAmount, $description]);

                        $stmtCheckWallet = $pdo->prepare("SELECT id, balance FROM wallets WHERE technician_id = ?");
                        $stmtCheckWallet->execute([$mission["technician_id"]]);
                        $existingWallet = $stmtCheckWallet->fetch(PDO::FETCH_ASSOC);
                        
                        if ($existingWallet) {
                            $stmtUpdateWallet = $pdo->prepare("UPDATE wallets SET balance = balance + ?, updated_at = NOW() WHERE technician_id = ?");
                            $stmtUpdateWallet->execute([$totalAmount, $mission["technician_id"]]);
                        } else {
                            $stmtCreateWallet = $pdo->prepare("INSERT INTO wallets (technician_id, balance) VALUES (?, ?)");
                            $stmtCreateWallet->execute([$mission["technician_id"], $totalAmount]);
                        }
                    }

                    if (!empty($mission['document_number'])) {
                        try {
                            $stmtInvoice = $pdo->prepare("SELECT * FROM sales_invoices WHERE document_number = ?");
                            $stmtInvoice->execute([$mission['document_number']]);
                            $sourceInvoice = $stmtInvoice->fetch(PDO::FETCH_ASSOC);
                            
                            if ($sourceInvoice) {
                                $stmtMissionItems = $pdo->prepare("SELECT name FROM mission_items WHERE mission_id = ?");
                                $stmtMissionItems->execute([$mission_id]);
                                $missionItemNames = $stmtMissionItems->fetchAll(PDO::FETCH_COLUMN);
                                
                                if (count($missionItemNames) > 0) {
                                    $placeholders = str_repeat('?,', count($missionItemNames) - 1) . '?';
                                    $deleteParams = array_merge([$sourceInvoice['id']], $missionItemNames);
                                    
                                    $stmtDeleteItems = $pdo->prepare("
                                        DELETE FROM sales_invoice_items 
                                        WHERE invoice_id = ? AND name NOT IN ($placeholders)
                                    ");
                                    $stmtDeleteItems->execute($deleteParams);
                                    
                                    $deletedCount = $stmtDeleteItems->rowCount();
                                    if ($deletedCount > 0) {
                                        error_log("🗑️ {$deletedCount} آیتم از فاکتور حذف شد");
                                    }
                                }
                                
                                $stmtSettleInvoice = $pdo->prepare("
                                    UPDATE sales_invoices 
                                    SET 
                                        is_used = 1, 
                                        used_in_mission_id = ?,
                                        is_fully_paid = 1,
                                        settlement_status = 'settled',
                                        settled_by = ?,
                                        settled_at = NOW()
                                    WHERE document_number = ?
                                ");
                                $stmtSettleInvoice->execute([$mission_id, $_SESSION["user_id"], $mission['document_number']]);
                                
                                if ($stmtSettleInvoice->rowCount() > 0) {
                                    error_log("✅ فاکتور شماره {$mission['document_number']} تسویه شد");
                                }
                            }
                        } catch (Exception $e) {
                            error_log("⚠️ خطا در تسویه فاکتور: " . $e->getMessage());
                        }
                    }

                    $pdo->commit();
                    
                    $successMessage = "ماموریت شماره {$mission_id} تایید شد.";
                    if ($totalAmount !== 0) {
                        $successMessage .= " مبلغ نهایی " . number_format($totalAmount) . " به کیف پول " . ($totalAmount >= 0 ? "واریز" : "کسر") . " شد.";
                    }
                    if ($discountAmount > 0) {
                        $successMessage .= " تخفیف " . number_format($discountAmount) . " واریز شد.";
                    }
                    if ($returnedCount > 0) {
                        $successMessage .= " {$returnedCount} آیتم برگشتی ثبت شد.";
                    }
                    if ($warrantyCount > 0) {
                        $successMessage .= " {$warrantyCount} آیتم گارانتی ثبت شد.";
                    }
                    if (!empty($mission['document_number'])) {
                        $successMessage .= " فاکتور تسویه شد.";
                    }
                    
                    error_log("=== پایان موفق ===");
                    
                    echo json_encode([
                        'success' => true,
                        'message' => $successMessage,
                        'mission_id' => $mission_id
                    ]);
                    exit;
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    error_log("❌ خطا: " . $e->getMessage());
                    echo json_encode([
                        'success' => false,
                        'message' => "خطا: " . $e->getMessage()
                    ]);
                    exit;
                }
            } elseif ($action === "reject") {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("UPDATE missions SET status = 'rejected' WHERE id = ?");
                    $stmt->execute([$mission_id]);

                    if (!empty($mission['document_number'])) {
                        try {
                            $stmtResetInvoice = $pdo->prepare("
                                UPDATE sales_invoices 
                                SET 
                                    is_used = 0, 
                                    used_in_mission_id = NULL,
                                    is_fully_paid = 0,
                                    settlement_status = CASE 
                                        WHEN paid_amount > 0 THEN 'partial'
                                        ELSE 'unsettled'
                                    END,
                                    settled_by = NULL,
                                    settled_at = NULL
                                WHERE document_number = ? AND used_in_mission_id = ?
                            ");
                            $stmtResetInvoice->execute([$mission['document_number'], $mission_id]);
                            
                            if ($stmtResetInvoice->rowCount() > 0) {
                                error_log("🔄 فاکتور بازگردانی شد");
                            }
                        } catch (Exception $e) {
                            error_log("⚠️ خطا در بازگردانی: " . $e->getMessage());
                        }
                    }

                    $pdo->commit();
                    
                    $rejectMessage = "ماموریت رد شد.";
                    if (!empty($mission['document_number'])) {
                        $rejectMessage .= " فاکتور به حالت فعال برگشت.";
                    }
                    
                    echo json_encode([
                        'success' => true,
                        'message' => $rejectMessage,
                        'mission_id' => $mission_id
                    ]);
                    exit;
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    error_log("❌ خطا: " . $e->getMessage());
                    echo json_encode([
                        'success' => false,
                        'message' => "خطا: " . $e->getMessage()
                    ]);
                    exit;
                }
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'ماموریت یافت نشد.'
            ]);
            exit;
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'درخواست نامعتبر.'
        ]);
        exit;
    }
}

// تشخیص ستون نام کاربر
try {
    $checkStmt = $pdo->query("DESCRIBE users");
    $columns = $checkStmt->fetchAll(PDO::FETCH_ASSOC);
    
    $nameColumn = 'username';
    foreach ($columns as $column) {
        if (in_array($column['Field'], ['full_name', 'name', 'display_name', 'real_name', 'first_name'])) {
            $nameColumn = $column['Field'];
            break;
        }
    }
} catch (Exception $e) {
    $nameColumn = 'username';
}

// دریافت فیلتر تکنسین از GET یا SESSION
if (isset($_GET['technician'])) {
    $_SESSION['selected_technician'] = $_GET['technician'];
} elseif (isset($_GET['reset_filter'])) {
    unset($_SESSION['selected_technician']);
}

$selected_technician = $_SESSION['selected_technician'] ?? "";

// دریافت لیست تکنسین‌ها
$techniciansQuery = "
    SELECT DISTINCT u.id, COALESCE(u.{$nameColumn}, u.username) as display_name
    FROM users u
    JOIN missions m ON u.id = m.technician_id
    WHERE m.status = 'pending'
    ORDER BY display_name
";

try {
    $stmtTechnicians = $pdo->query($techniciansQuery);
    $technicians = $stmtTechnicians->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $stmtTechnicians = $pdo->query("
        SELECT DISTINCT u.id, u.username as display_name
        FROM users u
        JOIN missions m ON u.id = m.technician_id
        WHERE m.status = 'pending'
        ORDER BY username
    ");
    $technicians = $stmtTechnicians->fetchAll(PDO::FETCH_ASSOC);
}

// دریافت ماموریت‌ها با فیلتر
$whereClause = "WHERE m.status = 'pending'";
$params = [];

if ($selected_technician !== "") {
    $whereClause .= " AND m.technician_id = ?";
    $params[] = $selected_technician;
}

$stmt = $pdo->prepare("
    SELECT m.*, COALESCE(u.{$nameColumn}, u.username) AS technician_name
    FROM missions m
    JOIN users u ON m.technician_id = u.id
    {$whereClause}
    ORDER BY m.created_at DESC
");
$stmt->execute($params);
$missions = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت ماموریت‌ها</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(59, 130, 246, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(16, 185, 129, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(139, 92, 246, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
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
    animation: float 25s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 150px;
    height: 150px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.1), rgba(16, 185, 129, 0.1));
    top: 10%;
    left: 10%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 120px;
    height: 120px;
    background: linear-gradient(45deg, rgba(16, 185, 129, 0.1), rgba(139, 92, 246, 0.1));
    top: 70%;
    right: 15%;
    animation-delay: 8s;
  }

  .shape:nth-child(3) {
    width: 100px;
    height: 100px;
    background: linear-gradient(45deg, rgba(139, 92, 246, 0.1), rgba(59, 130, 246, 0.1));
    bottom: 20%;
    left: 60%;
    animation-delay: 16s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-40px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(30px) rotate(240deg) scale(0.9); }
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
      0 10px 40px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  h1 {
    font-weight: 900;
    font-size: 2.5rem;
    margin-bottom: 1rem;
    background: linear-gradient(135deg, #3b82f6 0%, #10b981 50%, #8b5cf6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
  }

  .search-box {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .search-input-wrapper {
    position: relative;
    max-width: 500px;
    margin: 0 auto;
  }

  .search-input {
    width: 100%;
    padding: 1rem 3rem 1rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 1rem;
    font-size: 1.1rem;
    font-weight: 600;
    transition: all 0.3s ease;
    background: white;
    direction: ltr;
    text-align: center;
  }

  .search-input:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    outline: none;
  }

  .search-input::placeholder {
    direction: rtl;
    text-align: center;
  }

  .search-icon {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #3b82f6;
    font-size: 1.2rem;
    pointer-events: none;
  }

  .clear-search {
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.4rem 0.6rem;
    cursor: pointer;
    font-size: 0.9rem;
    transition: all 0.3s ease;
    display: none;
  }

  .clear-search.active {
    display: block;
  }

  .clear-search:hover {
    background: #dc2626;
    transform: translateY(-50%) scale(1.05);
  }

  .filter-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .filter-form {
    display: flex;
    align-items: center;
    gap: 1.5rem;
    flex-wrap: wrap;
    justify-content: center;
  }

  .filter-form label {
    font-weight: 900;
    font-size: 1.1rem;
    color: #1f2937;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .filter-form select {
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    min-width: 200px;
    transition: all 0.3s ease;
    background: white;
    font-weight: 600;
  }

  .filter-form select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    outline: none;
  }

  .reset-btn {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-weight: 700;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
  }

  .reset-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .mission-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    overflow: hidden;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    margin-bottom: 2rem;
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
  }

  .mission-card:hover {
    transform: translateY(-8px) scale(1.01);
    box-shadow: 
      0 20px 40px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
  }

  .mission-card.hidden {
    display: none;
  }

  .mission-header {
    background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
    padding: 1.5rem;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1rem;
  }

  .mission-header h2 {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 900;
    color: #1f2937;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .mission-header .date {
    font-size: 0.9rem;
    color: #64748b;
    font-weight: 600;
  }

  .mission-body {
    padding: 1.5rem;
  }

  .customer-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 1rem;
    margin-bottom: 1.5rem;
    padding: 1rem;
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    border-radius: 1rem;
    border: 1px solid #e2e8f0;
  }

  .info-item {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
  }

  .info-label {
    font-weight: 700;
    color: #3b82f6;
    font-size: 0.8rem;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .info-value {
    color: #1f2937;
    font-size: 0.9rem;
    font-weight: 600;
  }

  .description-display {
    background: rgba(245, 158, 11, 0.1);
    padding: 0.75rem;
    border-radius: 0.5rem;
    border: 1px solid #f59e0b;
    line-height: 1.6;
    color: #92400e;
    font-weight: 600;
    margin-top: 0.5rem;
  }

  .items-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 1rem;
    border-radius: 1rem;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  .items-table th, 
  .items-table td {
    padding: 0.75rem;
    border-bottom: 1px solid #e5e7eb;
    text-align: center;
    vertical-align: middle;
  }

  .items-table th {
    background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
    font-weight: 900;
    font-size: 0.85rem;
    color: #374151;
  }

  .items-table td {
    font-size: 0.85rem;
    background: rgba(255, 255, 255, 0.8);
  }

  .category-returned {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    font-weight: 700;
    color: #92400e;
    font-size: 0.75rem;
    padding: 0.25rem 0.5rem;
    border-radius: 0.5rem;
  }

  .category-warranty {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    font-weight: 700;
    color: #1e40af;
    font-size: 0.75rem;
    padding: 0.25rem 0.5rem;
    border-radius: 0.5rem;
  }

  .total-sum {
    font-weight: 900;
    font-size: 1.2rem;
    text-align: center;
    padding: 1rem;
    background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
    border-radius: 1rem;
    direction: ltr;
    margin: 1rem 0;
    border: 2px solid #a5b4fc;
    box-shadow: 0 4px 12px rgba(99, 102, 241, 0.2);
  }

  .btn-approve {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    font-weight: 900;
    cursor: pointer;
    border: none;
    margin: 0 0.5rem;
    transition: all 0.3s ease;
    font-size: 1rem;
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.4);
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-approve:hover:not(:disabled) {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(34, 197, 94, 0.5);
  }

  .btn-approve:disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }

  .btn-reject {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    font-weight: 900;
    cursor: pointer;
    border: none;
    margin: 0 0.5rem;
    transition: all 0.3s ease;
    font-size: 1rem;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-reject:hover:not(:disabled) {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(239, 68, 68, 0.5);
  }

  .btn-reject:disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }

  .actions-container {
    text-align: center;
    padding: 1.5rem;
    background: linear-gradient(135deg, #f9fafb 0%, #f3f4f6 100%);
    border-top: 1px solid #e5e7eb;
  }

  .message {
    max-width: 1200px;
    margin: 0 auto 1.5rem;
    padding: 1.25rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    text-align: center;
    font-size: 1rem;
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

  .items-header {
    font-size: 1rem;
    font-weight: 900;
    margin: 0 0 1rem 0;
    color: #1f2937;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .wallet-impact {
    background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
    border: 2px solid #10b981;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1rem 0;
    font-size: 1rem;
    text-align: center;
    color: #065f46;
    font-weight: 700;
  }

  .wallet-impact.negative {
    background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
    border-color: #ef4444;
    color: #b91c1c;
  }

  .special-items-alert {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1rem 0;
    font-size: 0.95rem;
    text-align: center;
    color: #92400e;
    font-weight: 700;
  }

  .special-items-alert.warranty {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    border-color: #3b82f6;
    color: #1e40af;
  }

  .debug-info {
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1rem 0;
    font-size: 0.85rem;
    color: #92400e;
    font-weight: 600;
  }

  .invoice-warning {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1rem 0;
    font-size: 0.95rem;
    text-align: center;
    color: #92400e;
    font-weight: 700;
  }

  .settlement-notice {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border: 2px solid #22c55e;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1rem 0;
    font-size: 0.95rem;
    text-align: center;
    color: #166534;
    font-weight: 700;
  }

  .reactivation-notice {
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    border: 2px solid #3b82f6;
    border-radius: 1rem;
    padding: 1rem;
    margin: 1rem 0;
    font-size: 0.95rem;
    text-align: center;
    color: #1e40af;
    font-weight: 700;
  }

  .counter-display {
    background: rgba(59, 130, 246, 0.1);
    border: 1px solid #93c5fd;
    border-radius: 1rem;
    padding: 1rem;
    text-align: center;
    font-weight: 700;
    color: #1e40af;
    margin-top: 1rem;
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

  .toast {
    position: fixed;
    top: 100px;
    left: 50%;
    transform: translateX(-50%) translateY(-100px);
    padding: 1.25rem 2rem;
    border-radius: 1rem;
    font-weight: 700;
    font-size: 1rem;
    z-index: 9999;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
    opacity: 0;
    transition: all 0.5s ease;
  }

  .toast.show {
    transform: translateX(-50%) translateY(0);
    opacity: 1;
  }

  .toast.success {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    border: 2px solid #10b981;
  }

  .toast.error {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c;
    border: 2px solid #ef4444;
  }

  @media (max-width: 768px) {
    .filter-form {
      flex-direction: column;
      gap: 1rem;
    }

    .filter-form select {
      width: 100%;
    }

    .actions-container {
      padding: 1rem;
    }

    .btn-approve,
    .btn-reject {
      width: 100%;
      margin: 0.25rem 0;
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

  .mission-card {
    animation: slideUp 0.8s ease-out forwards;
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
  بازگشت
</a>

<div class="container">
  <div class="header">
    <h1><i class="fas fa-tasks"></i> مدیریت ماموریت‌ها</h1>
  </div>

  <!-- جعبه جستجو -->
  <div class="search-box">
    <div class="search-input-wrapper">
      <input 
        type="text" 
        id="searchInput" 
        class="search-input" 
        placeholder="🔍 جستجو بر اساس شماره ماموریت..."
        autocomplete="off"
      />
      <i class="fas fa-search search-icon"></i>
      <button class="clear-search" id="clearSearch">
        <i class="fas fa-times"></i>
      </button>
    </div>
  </div>

  <div class="filter-section">
    <form method="GET" class="filter-form">
      <label>
        <i class="fas fa-user-tie"></i>
        فیلتر تکنسین:
      </label>
      <select name="technician" onchange="this.form.submit()">
        <option value="">همه تکنسین‌ها</option>
        <?php foreach ($technicians as $tech): ?>
          <option value="<?= $tech['id'] ?>" <?= $selected_technician == $tech['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($tech['display_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if ($selected_technician !== ""): ?>
        <a href="?reset_filter=1" class="reset-btn">
          <i class="fas fa-times"></i>
          حذف فیلتر
        </a>
      <?php endif; ?>
    </form>
    
    <div class="counter-display">
      <i class="fas fa-list-ol"></i>
      <span id="visibleCount"><?= count($missions) ?></span> / <?= count($missions) ?> ماموریت منتظر
    </div>
  </div>

  <div id="missionsContainer">
    <?php if (count($missions) === 0): ?>
      <div class="empty-state">
        <i class="fas fa-clipboard-list" style="font-size: 4rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
        <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
          ماموریتی یافت نشد
        </h3>
        <p>
          <?= $selected_technician ? 'برای این تکنسین ماموریتی وجود ندارد.' : 'همه ماموریت‌ها بررسی شده‌اند.' ?>
        </p>
      </div>
    <?php else: ?>
      
      <?php foreach ($missions as $mission): ?>
        <?php
          $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ?");
          $stmtItems->execute([$mission["id"]]);
          $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
          
          $total = 0;
          $returnedCount = 0;
          $warrantyCount = 0;
          $totalItemsCount = 0;
          
          foreach ($items as $item) {
            $quantity = isset($item["quantity"]) ? (int)$item["quantity"] : 1;
            $amount = (int)$item["price"] * $quantity;
            
            if ($item["type"] === "-") {
              $total -= $amount;
            } else {
              $total += $amount;
            }
            
            $totalItemsCount += $quantity;
            
            if ($item["category"] === "returned") {
              $returnedCount += $quantity;
            } elseif ($item["category"] === "warranty") {
              $warrantyCount += $quantity;
            }
          }
          
          $discountAmount = (int)$mission["discount"];
          if ($discountAmount > 0) {
            $total += $discountAmount;
          }
          
          $invoiceInfo = null;
          if (!empty($mission['document_number'])) {
            $stmtInvoice = $pdo->prepare("SELECT * FROM sales_invoices WHERE document_number = ?");
            $stmtInvoice->execute([$mission['document_number']]);
            $invoiceInfo = $stmtInvoice->fetch(PDO::FETCH_ASSOC);
          }
        ?>
        
        <div class="mission-card" data-mission-id="<?= $mission["id"] ?>">
          <div class="mission-header">
            <h2>
              <i class="fas fa-clipboard-list"></i>
              ماموریت #<?= $mission["id"] ?> - <?= htmlspecialchars($mission["technician_name"]) ?>
            </h2>
            <span class="date"><i class="fas fa-clock"></i> <?= date("Y/m/d H:i", strtotime($mission["created_at"])) ?></span>
          </div>
          
          <div class="mission-body">
            <div class="debug-info">
              <i class="fas fa-bug"></i>
              کل تعداد: <?= $totalItemsCount ?> | برگشتی: <?= $returnedCount ?> | گارانتی: <?= $warrantyCount ?> | آیتم‌ها: <?= count($items) ?>
              <?php if (!empty($mission["document_number"])): ?>
                | فاکتور: <?= htmlspecialchars($mission["document_number"]) ?>
              <?php endif; ?>
            </div>

            <?php if (!empty($mission["document_number"])): ?>
              <div class="invoice-warning">
                <i class="fas fa-info-circle"></i>
                🧾 فاکتور شماره <strong><?= htmlspecialchars($mission["document_number"]) ?></strong>
                <?php if ($invoiceInfo): ?>
                  <br>
                  <small>
                    وضعیت: 
                    <?php
                    if ($invoiceInfo['is_fully_paid']) {
                      echo '✅ تسویه شده';
                    } elseif ($invoiceInfo['settlement_status'] === 'partial') {
                      echo '🔸 جزئی (باقی: ' . number_format($invoiceInfo['remaining_amount']) . ')';
                    } else {
                      echo '❌ تسویه نشده';
                    }
                    ?>
                  </small>
                <?php endif; ?>
              </div>
              
              <div class="settlement-notice">
                <i class="fas fa-check-circle"></i>
                <?php if ($invoiceInfo && $invoiceInfo['is_fully_paid']): ?>
                  ✅ فاکتور قبلاً تسویه شده
                <?php else: ?>
                  ✅ تایید = تسویه فاکتور
                <?php endif; ?>
              </div>
              
              <div class="reactivation-notice">
                <i class="fas fa-redo"></i>
                🔄 رد = بازگردانی فاکتور
              </div>
            <?php endif; ?>

            <div class="customer-info">
              <div class="info-item">
                <span class="info-label"><i class="fas fa-user"></i> مشتری</span>
                <span class="info-value"><?= htmlspecialchars($mission["customer_name"]) ?></span>
              </div>
              
              <?php if (!empty($mission["subscription_code"])): ?>
              <div class="info-item">
                <span class="info-label"><i class="fas fa-id-card"></i> کد اشتراک</span>
                <span class="info-value"><?= htmlspecialchars($mission["subscription_code"]) ?></span>
              </div>
              <?php endif; ?>
              
              <?php if (!empty($mission["mobile"])): ?>
              <div class="info-item">
                <span class="info-label"><i class="fas fa-mobile-alt"></i> موبایل</span>
                <span class="info-value"><?= htmlspecialchars($mission["mobile"]) ?></span>
              </div>
              <?php endif; ?>
              
              <?php if (!empty($mission["address"])): ?>
              <div class="info-item">
                <span class="info-label"><i class="fas fa-map-marker-alt"></i> آدرس</span>
                <span class="info-value"><?= htmlspecialchars($mission["address"]) ?></span>
              </div>
              <?php endif; ?>
              
              <?php if ($mission["discount"] > 0): ?>
              <div class="info-item">
                <span class="info-label"><i class="fas fa-gift"></i> تخفیف</span>
                <span class="info-value" style="color: #059669;">+<?= number_format($mission["discount"]) ?></span>
              </div>
              <?php endif; ?>

              <?php if (!empty($mission["description"])): ?>
              <div class="info-item" style="grid-column: 1 / -1;">
                <span class="info-label"><i class="fas fa-comment-alt"></i> توضیحات</span>
                <div class="description-display">
                  <?= nl2br(htmlspecialchars($mission["description"])) ?>
                </div>
              </div>
              <?php endif; ?>
            </div>
            
            <h3 class="items-header"><i class="fas fa-list"></i> آیتم‌ها (<?= count($items) ?> - مجموع: <?= $totalItemsCount ?>)</h3>
            
            <table class="items-table">
              <thead>
                <tr>
                  <th>ردیف</th>
                  <th>نام کالا</th>
                  <th>تعداد</th>
                  <th>قیمت واحد</th>
                  <th>مبلغ کل</th>
                  <th>نوع</th>
                  <th>دسته</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $index => $item): ?>
                  <?php 
                    $quantity = isset($item["quantity"]) ? (int)$item["quantity"] : 1;
                    $unitPrice = (int)$item["price"];
                    $totalPrice = $unitPrice * $quantity;
                  ?>
                  <tr>
                    <td style="font-weight: 700;"><?= $index + 1 ?></td>
                    <td style="text-align: right; font-weight: 600;"><?= htmlspecialchars($item["name"]) ?></td>
                    <td style="font-weight: 700; color: #3b82f6;">×<?= $quantity ?></td>
                    <td style="direction: ltr; font-weight: 600;"><?= number_format($unitPrice) ?></td>
                    <td style="direction: ltr; font-weight: 900; <?= $item['type'] === '-' ? 'color: #dc2626;' : 'color: #16a34a;' ?>">
                      <?= $item["type"] === "-" ? "-" : "+" ?><?= number_format($totalPrice) ?>
                    </td>
                    <td style="<?= $item['type'] === '-' ? 'color: #dc2626;' : 'color: #16a34a;' ?> font-weight: 700; font-size: 0.8rem;">
                      <?= $item["type"] === "+" ? "💰 واریز" : "💸 کسر" ?>
                    </td>
                    <td>
                      <?php
                        switch ($item["category"]) {
                          case "manual": 
                            echo '<span style="color: #374151; font-size: 0.8rem; font-weight: 600;">📝 دستی</span>'; 
                            break;
                          case "inventory": 
                            echo '<span style="color: #059669; font-size: 0.8rem; font-weight: 600;">📦 انبار</span>'; 
                            break;
                          case "returned": 
                            echo '<span class="category-returned">🔄 برگشتی</span>'; 
                            break;
                          case "warranty": 
                            echo '<span class="category-warranty">🛡️ گارانتی</span>'; 
                            break;
                          default: 
                            echo '<span style="color: #6b7280; font-size: 0.8rem;">' . htmlspecialchars($item["category"]) . '</span>';
                        }
                      ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
                
                <?php if ($mission["discount"] > 0): ?>
                  <tr style="background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
                    <td style="font-weight: 700;"><?= count($items) + 1 ?></td>
                    <td style="text-align: right; font-weight: 900;">🎁 تخفیف</td>
                    <td style="font-weight: 700; color: #3b82f6;">×1</td>
                    <td style="direction: ltr; font-weight: 600;"><?= number_format($mission["discount"]) ?></td>
                    <td style="direction: ltr; font-weight: 900; color: #059669;">+<?= number_format($mission["discount"]) ?></td>
                    <td style="color: #059669; font-weight: 900; font-size: 0.8rem;">💰 واریز</td>
                    <td><span style="color: #059669; font-size: 0.8rem; font-weight: 700;">🎁 تخفیف</span></td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
            
            <div class="total-sum" style="color: <?= $total >= 0 ? '#065f46' : '#b91c1c' ?>">
              <i class="fas fa-calculator"></i>
              جمع نهایی: <?= $total >= 0 ? '+' : '' ?><?= number_format($total) ?> تومان
              <?php if ($mission["discount"] > 0): ?>
                <br><small style="opacity: 0.8; color: #059669;">(شامل تخفیف: +<?= number_format($mission["discount"]) ?>)</small>
              <?php endif; ?>
              <br><small style="opacity: 0.9; color: #3b82f6; margin-top: 0.5rem; display: block;">
                مجموع تعداد: <?= $totalItemsCount ?> عدد
              </small>
            </div>

            <div class="wallet-impact <?= $total < 0 ? 'negative' : '' ?>">
              <i class="fas fa-wallet"></i>
              مبلغ <?= number_format(abs($total)) ?> تومان <?= $total >= 0 ? '💰 واریز' : '💸 کسر' ?>
            </div>

            <?php if ($returnedCount > 0): ?>
              <div class="special-items-alert">
                <i class="fas fa-undo"></i>
                🔄 <?= $returnedCount ?> آیتم برگشتی
              </div>
            <?php endif; ?>

            <?php if ($warrantyCount > 0): ?>
              <div class="special-items-alert warranty">
                <i class="fas fa-shield-alt"></i>
                🛡️ <?= $warrantyCount ?> آیتم گارانتی
              </div>
            <?php endif; ?>
          </div>
          
          <div class="actions-container">
            <button 
              class="btn-approve" 
              data-mission-id="<?= $mission["id"] ?>" 
              data-action="approve"
              onclick="handleMissionAction(this, '<?= $mission["id"] ?>', 'approve')"
            >
              <i class="fas fa-check"></i>
              تایید (<?= $total >= 0 ? '+' : '' ?><?= number_format($total) ?>)
            </button>
            
            <button 
              class="btn-reject" 
              data-mission-id="<?= $mission["id"] ?>" 
              data-action="reject"
              onclick="handleMissionAction(this, '<?= $mission["id"] ?>', 'reject')"
            >
              <i class="fas fa-times"></i>
              رد
            </button>
          </div>
        </div>
        
      <?php endforeach; ?>
      
    <?php endif; ?>
  </div>
</div>

<script>
// جستجوی زنده
const searchInput = document.getElementById('searchInput');
const clearSearch = document.getElementById('clearSearch');
const missionCards = document.querySelectorAll('.mission-card');
const visibleCount = document.getElementById('visibleCount');

searchInput.addEventListener('input', function() {
  const searchValue = this.value.trim();
  
  if (searchValue) {
    clearSearch.classList.add('active');
  } else {
    clearSearch.classList.remove('active');
  }
  
  let visibleMissions = 0;
  
  missionCards.forEach(card => {
    const missionId = card.getAttribute('data-mission-id');
    
    if (missionId.includes(searchValue)) {
      card.classList.remove('hidden');
      visibleMissions++;
    } else {
      card.classList.add('hidden');
    }
  });
  
  if (visibleCount) {
    visibleCount.textContent = visibleMissions;
  }
});

clearSearch.addEventListener('click', function() {
  searchInput.value = '';
  clearSearch.classList.remove('active');
  
  missionCards.forEach(card => {
    card.classList.remove('hidden');
  });
  
  if (visibleCount) {
    visibleCount.textContent = missionCards.length;
  }
  
  searchInput.focus();
});

// تایید/رد بدون رفرش
function handleMissionAction(button, missionId, action) {
  const actionText = action === 'approve' ? 'تایید' : 'رد';
  
  if (!confirm(`آیا از ${actionText} ماموریت مطمئن هستید؟`)) {
    return;
  }
  
  // غیرفعال کردن دکمه‌ها
  const card = button.closest('.mission-card');
  const approveBtn = card.querySelector('.btn-approve');
  const rejectBtn = card.querySelector('.btn-reject');
  
  approveBtn.disabled = true;
  rejectBtn.disabled = true;
  
  button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال پردازش...';
  
  // ارسال درخواست AJAX
  const formData = new FormData();
  formData.append('mission_id', missionId);
  formData.append('action', action);
  formData.append('ajax', '1');
  
  fetch('missions.php', {
    method: 'POST',
    body: formData
  })
  .then(response => response.json())
  .then(data => {
    if (data.success) {
      showToast(data.message, 'success');
      
      // حذف کارت با انیمیشن
      setTimeout(() => {
        card.style.transition = 'all 0.5s ease';
        card.style.opacity = '0';
        card.style.transform = 'translateX(100%)';
        
        setTimeout(() => {
          card.remove();
          
          // بروزرسانی شمارنده
          const remainingCards = document.querySelectorAll('.mission-card:not(.hidden)').length;
          if (visibleCount) {
            visibleCount.textContent = remainingCards;
          }
          
          // نمایش پیام خالی اگر ماموریتی نمانده
          if (remainingCards === 0) {
            const container = document.getElementById('missionsContainer');
            container.innerHTML = `
              <div class="empty-state">
                <i class="fas fa-clipboard-list" style="font-size: 4rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
                <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
                  ماموریتی یافت نشد
                </h3>
                <p>همه ماموریت‌ها بررسی شده‌اند.</p>
              </div>
            `;
          }
        }, 500);
      }, 300);
      
    } else {
      showToast(data.message, 'error');
      
      // فعال‌سازی مجدد دکمه‌ها
      approveBtn.disabled = false;
      rejectBtn.disabled = false;
      
      if (action === 'approve') {
        approveBtn.innerHTML = '<i class="fas fa-check"></i> تایید';
      } else {
        rejectBtn.innerHTML = '<i class="fas fa-times"></i> رد';
      }
    }
  })
  .catch(error => {
    showToast('خطا در اتصال به سرور', 'error');
    console.error('Error:', error);
    
    // فعال‌سازی مجدد دکمه‌ها
    approveBtn.disabled = false;
    rejectBtn.disabled = false;
    
    if (action === 'approve') {
      approveBtn.innerHTML = '<i class="fas fa-check"></i> تایید';
    } else {
      rejectBtn.innerHTML = '<i class="fas fa-times"></i> رد';
    }
  });
}

// نمایش Toast
function showToast(message, type) {
  const toast = document.createElement('div');
  toast.className = `toast ${type}`;
  toast.innerHTML = `
    <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'}"></i>
    ${message}
  `;
  
  document.body.appendChild(toast);
  
  setTimeout(() => {
    toast.classList.add('show');
  }, 100);
  
  setTimeout(() => {
    toast.classList.remove('show');
    setTimeout(() => {
      toast.remove();
    }, 500);
  }, 4000);
}
</script>
</body>
</html>