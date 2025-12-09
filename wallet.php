<?php
// wallet.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// پردازش عملیات
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    
    if ($action === "add_transaction") {
        $technician_id = (int)($_POST["technician_id"] ?? 0);
        $amount = (int)($_POST["amount"] ?? 0);
        $description = trim($_POST["description"] ?? "");
        
        if ($technician_id > 0 && $amount != 0 && !empty($description)) {
            try {
                $pdo->beginTransaction();
                
                // بررسی وجود کیف پول قبل از هر کاری
                $stmtCheckWallet = $pdo->prepare("SELECT id, balance FROM wallets WHERE technician_id = ?");
                $stmtCheckWallet->execute([$technician_id]);
                $existingWallet = $stmtCheckWallet->fetch(PDO::FETCH_ASSOC);
                
                // اضافه کردن تراکنش
                $stmt = $pdo->prepare("INSERT INTO wallet_transactions (wallet_id, amount, description, created_at) VALUES (?, ?, ?, NOW())");
                $stmt->execute([$technician_id, $amount, "مدیر: " . $description]);
                
                if ($existingWallet) {
                    // کیف پول موجود است - بروزرسانی موجودی
                    $newBalance = $existingWallet['balance'] + $amount;
                    $stmtUpdateWallet = $pdo->prepare("UPDATE wallets SET balance = ?, updated_at = NOW() WHERE technician_id = ?");
                    $stmtUpdateWallet->execute([$newBalance, $technician_id]);
                } else {
                    // کیف پول وجود ندارد - ایجاد جدید
                    $stmtCreateWallet = $pdo->prepare("INSERT INTO wallets (technician_id, balance) VALUES (?, ?)");
                    $stmtCreateWallet->execute([$technician_id, $amount]);
                }
                
                $pdo->commit();
                
                // پیام موفقیت با جزئیات
                $actionType = $amount > 0 ? "واریز" : "برداشت";
                $_SESSION["message"] = "تراکنش با موفقیت انجام شد: {$actionType} مبلغ " . number_format(abs($amount));
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $_SESSION["error"] = "خطا در اضافه کردن تراکنش: " . $e->getMessage();
            }
        } else {
            $_SESSION["error"] = "لطفاً تمام فیلدها را صحیح پر کنید.";
        }
    }
    
    if ($action === "delete_transaction") {
        $transaction_id = (int)($_POST["transaction_id"] ?? 0);
        
        if ($transaction_id > 0) {
            try {
                $pdo->beginTransaction();
                
                // دریافت اطلاعات تراکنش
                $stmt = $pdo->prepare("SELECT * FROM wallet_transactions WHERE id = ?");
                $stmt->execute([$transaction_id]);
                $transaction = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($transaction) {
                    // حذف تراکنش
                    $stmt = $pdo->prepare("DELETE FROM wallet_transactions WHERE id = ?");
                    $stmt->execute([$transaction_id]);
                    
                    // بروزرسانی موجودی (کسر معکوس مبلغ)
                    $stmtCheckWallet = $pdo->prepare("SELECT balance FROM wallets WHERE technician_id = ?");
                    $stmtCheckWallet->execute([$transaction['wallet_id']]);
                    $currentWallet = $stmtCheckWallet->fetch(PDO::FETCH_ASSOC);
                    
                    if ($currentWallet) {
                        $newBalance = $currentWallet['balance'] - $transaction['amount'];
                        $stmt = $pdo->prepare("UPDATE wallets SET balance = ?, updated_at = NOW() WHERE technician_id = ?");
                        $stmt->execute([$newBalance, $transaction['wallet_id']]);
                    }
                    
                    $pdo->commit();
                    $_SESSION["message"] = "تراکنش حذف و موجودی بروزرسانی شد.";
                } else {
                    $_SESSION["error"] = "تراکنش یافت نشد.";
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                $_SESSION["error"] = "خطا در حذف تراکنش: " . $e->getMessage();
            }
        }
    }
    
    header("Location: wallet.php");
    exit;
}

// دریافت فیلترها
$selected_technician = $_GET["technician"] ?? "";
$transaction_type = $_GET["type"] ?? "";

// دریافت لیست تکنسین‌ها
$stmt = $pdo->query("
    SELECT u.id, u.first_name, COALESCE(w.balance, 0) as balance
    FROM users u
    LEFT JOIN wallets w ON u.id = w.technician_id
    WHERE u.role = 'technician'
    ORDER BY u.first_name
");
$technicians = $stmt->fetchAll(PDO::FETCH_ASSOC);

// دریافت تراکنش‌ها با فیلتر - تصحیح شده
$whereClause = "WHERE 1=1";
$params = [];

if ($selected_technician !== "") {
    $whereClause .= " AND wt.wallet_id = ?";
    $params[] = $selected_technician;
}

if ($transaction_type === 'positive') {
    $whereClause .= " AND wt.amount > 0";
} elseif ($transaction_type === 'negative') {
    $whereClause .= " AND wt.amount < 0";
}

$stmt = $pdo->prepare("
    SELECT wt.*, u.first_name as technician_name, mi.name as item_name
    FROM wallet_transactions wt
    JOIN users u ON wt.wallet_id = u.id
    LEFT JOIN mission_items mi ON wt.mission_item_id = mi.id
    {$whereClause}
    ORDER BY wt.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// آمار کلی
$stmt = $pdo->query("
    SELECT 
        COUNT(DISTINCT u.id) as total_technicians,
        COUNT(wt.id) as total_transactions,
        SUM(CASE WHEN wt.amount > 0 THEN wt.amount ELSE 0 END) as total_income,
        SUM(CASE WHEN wt.amount < 0 THEN ABS(wt.amount) ELSE 0 END) as total_expense,
        SUM(COALESCE(w.balance, 0)) as total_balance
    FROM users u
    LEFT JOIN wallets w ON u.id = w.technician_id
    LEFT JOIN wallet_transactions wt ON u.id = wt.wallet_id
    WHERE u.role = 'technician'
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت کیف پول</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<!-- FontAwesome for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(16, 185, 129, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(59, 130, 246, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(139, 92, 246, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
    overflow-x: hidden;
  }

  /* اشکال شناور پس‌زمینه */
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
    animation: float 30s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 160px;
    height: 160px;
    background: linear-gradient(45deg, rgba(16, 185, 129, 0.1), rgba(59, 130, 246, 0.1));
    top: 10%;
    left: 10%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 120px;
    height: 120px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.1), rgba(139, 92, 246, 0.1));
    top: 70%;
    right: 15%;
    animation-delay: 10s;
  }

  .shape:nth-child(3) {
    width: 140px;
    height: 140px;
    background: linear-gradient(45deg, rgba(139, 92, 246, 0.1), rgba(16, 185, 129, 0.1));
    bottom: 20%;
    left: 50%;
    animation-delay: 20s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-50px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(40px) rotate(240deg) scale(0.9); }
  }

  /* دکمه برگشت به داشبورد - بالا چپ */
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

  .back-dashboard::before {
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

  .back-dashboard:hover::before {
    left: 100%;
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
    background: linear-gradient(135deg, #10b981 0%, #059669 50%, #3b82f6 100%);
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
    content: "💰";
    font-size: 3rem;
    animation: bounce 2s infinite;
  }

  @keyframes bounce {
    0%, 20%, 60%, 100% { transform: translateY(0); }
    40% { transform: translateY(-12px); }
    80% { transform: translateY(-6px); }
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

  .stat-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
      rgba(16, 185, 129, 0.05) 0%, 
      rgba(59, 130, 246, 0.05) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .stat-card:hover::before {
    opacity: 1;
  }

  .stat-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 
      0 20px 40px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
  }

  .stat-card.total {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
  }

  .stat-card.balance {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    color: white;
  }

  .stat-card.income {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .stat-card.expense {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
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

  .main-grid {
    display: grid;
    grid-template-columns: 1fr 1.5fr;
    gap: 2rem;
  }

  @media (max-width: 1024px) {
    .main-grid {
      grid-template-columns: 1fr;
      gap: 1.5rem;
    }
  }

  .section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    height: fit-content;
    border: 1px solid rgba(255, 255, 255, 0.3);
    position: relative;
    overflow: hidden;
  }

  .section::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
      rgba(16, 185, 129, 0.02) 0%, 
      rgba(59, 130, 246, 0.02) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .section:hover::before {
    opacity: 1;
  }

  .section h2 {
    font-size: 1.5rem;
    font-weight: 900;
    margin-bottom: 1.5rem;
    color: #1f2937;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    position: relative;
    z-index: 1;
  }

  .technician-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1.25rem;
    border: 2px solid #e5e7eb;
    border-radius: 1rem;
    margin-bottom: 0.75rem;
    transition: all 0.3s ease;
    background: rgba(248, 250, 252, 0.8);
    position: relative;
    z-index: 1;
  }

  .technician-item:hover {
    background: rgba(59, 130, 246, 0.05);
    border-color: #3b82f6;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
  }

  .technician-name {
    font-weight: 700;
    color: #1f2937;
    font-size: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .technician-name::before {
    content: "\f2c0";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #3b82f6;
  }

  .technician-balance {
    font-weight: 900;
    font-size: 1.2rem;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    direction: ltr;
  }

  .balance-positive {
    color: #065f46;
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    border: 1px solid #6ee7b7;
  }

  .balance-negative {
    color: #b91c1c;
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    border: 1px solid #fca5a5;
  }

  .balance-zero {
    color: #4b5563;
    background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
    border: 1px solid #d1d5db;
  }

  .add-transaction-form {
    display: grid;
    gap: 1.5rem;
    margin-bottom: 2rem;
    position: relative;
    z-index: 1;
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

  .form-group input,
  .form-group select,
  .form-group textarea {
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: rgba(255, 255, 255, 0.9);
  }

  .form-group input:focus,
  .form-group select:focus,
  .form-group textarea:focus {
    border-color: #10b981;
    box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .btn-add {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 1rem 1.5rem;
    border: none;
    border-radius: 1rem;
    font-weight: 900;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 1.1rem;
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    position: relative;
    overflow: hidden;
  }

  .btn-add::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .btn-add:hover::before {
    left: 100%;
  }

  .btn-add:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 30px rgba(16, 185, 129, 0.5);
  }

  .filter-section {
    margin-bottom: 2rem;
    display: flex;
    gap: 1.5rem;
    align-items: end;
    flex-wrap: wrap;
    position: relative;
    z-index: 1;
  }

  .filter-group {
    display: flex;
    flex-direction: column;
  }

  .filter-group label {
    font-weight: 700;
    margin-bottom: 0.5rem;
    color: #374151;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .filter-group select {
    padding: 0.75rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 0.95rem;
    min-width: 180px;
    transition: all 0.3s ease;
    background: white;
    font-weight: 600;
  }

  .filter-group select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    outline: none;
  }

  .btn-reset {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    text-decoration: none;
    font-weight: 700;
    text-align: center;
    height: fit-content;
    font-size: 0.95rem;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-reset:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .transaction-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1.25rem;
    border-bottom: 1px solid #e5e7eb;
    position: relative;
    transition: all 0.3s ease;
    border-radius: 0.75rem;
    margin-bottom: 0.5rem;
    background: rgba(248, 250, 252, 0.5);
  }

  .transaction-item:hover {
    background: rgba(16, 185, 129, 0.05);
    transform: translateX(-5px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  .transaction-item:last-child {
    border-bottom: none;
  }

  .transaction-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .transaction-desc {
    font-weight: 700;
    color: #1f2937;
    font-size: 1rem;
    line-height: 1.4;
  }

  .transaction-meta {
    font-size: 0.875rem;
    color: #64748b;
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    font-weight: 600;
  }

  .transaction-meta span {
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .transaction-amount {
    font-size: 1.3rem;
    font-weight: 900;
    text-align: left;
    direction: ltr;
    margin-left: 1rem;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    position: relative;
    min-width: 120px;
  }

  .amount-positive {
    color: #065f46;
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    border: 1px solid #6ee7b7;
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.2);
  }

  .amount-negative {
    color: #b91c1c;
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    border: 1px solid #fca5a5;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.2);
  }

  .btn-delete {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-size: 0.8rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .btn-delete:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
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

  .form-helper {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 1px solid #0ea5e9;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-top: 0.5rem;
    font-size: 0.85rem;
    color: #0c4a6e;
    font-weight: 600;
  }

  .counter-display {
    background: rgba(59, 130, 246, 0.1);
    border: 1px solid #93c5fd;
    border-radius: 1rem;
    padding: 1rem;
    text-align: center;
    font-weight: 700;
    color: #1e40af;
    margin-bottom: 1rem;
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
    content: "\f53a";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    font-size: 4rem;
    display: block;
    margin-bottom: 1rem;
    color: #cbd5e1;
  }

  /* ریسپانسیو */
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

    .filter-section {
      flex-direction: column;
      gap: 1rem;
    }

    .filter-group select {
      width: 100%;
      min-width: auto;
    }

    .transaction-item {
      flex-direction: column;
      gap: 1rem;
      text-align: center;
      padding: 1rem;
    }

    .transaction-amount {
      text-align: center;
      min-width: auto;
      width: 100%;
      margin-left: 0;
    }

    .transaction-meta {
      justify-content: center;
    }
  }

  /* انیمیشن ورود */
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
  .stat-card:nth-child(4) { animation-delay: 0.4s; }

  .section {
    animation: slideUp 0.8s ease-out forwards;
    animation-delay: 0.5s;
  }

  /* Loading state */
  .loading {
    opacity: 0.7;
    pointer-events: none;
    animation: pulse 1.5s ease-in-out infinite;
  }

  @keyframes pulse {
    0%, 100% { opacity: 0.7; }
    50% { opacity: 0.4; }
  }
</style>
</head>
<body>
<!-- شکل‌های شناور پس‌زمینه -->
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<!-- دکمه برگشت به داشبورد - بالا چپ -->
<a href="admin_dashboard.php" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت به داشبورد
</a>

<div class="container">
  <div class="header">
    <h1>مدیریت کیف پول تکنسین‌ها</h1>
    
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

  <!-- آمار کلی -->
  <div class="stats-grid">
    <div class="stat-card total">
      <div class="stat-number"><?= number_format($stats['total_technicians']) ?></div>
      <div class="stat-label">👥 تکنسین‌ها</div>
    </div>
    <div class="stat-card balance">
      <div class="stat-number"><?= number_format($stats['total_balance']) ?></div>
      <div class="stat-label">💰 کل موجودی</div>
    </div>
    <div class="stat-card income">
      <div class="stat-number"><?= number_format($stats['total_income'] ?? 0) ?></div>
      <div class="stat-label">📈 کل واریزی‌ها</div>
    </div>
    <div class="stat-card expense">
      <div class="stat-number"><?= number_format($stats['total_expense'] ?? 0) ?></div>
      <div class="stat-label">📉 کل برداشت‌ها</div>
    </div>
  </div>

  <div class="main-grid">
    <!-- سمت چپ: لیست تکنسین‌ها و افزودن تراکنش -->
    <div>
      <!-- لیست تکنسین‌ها و موجودی -->
      <div class="section">
        <h2>
          <i class="fas fa-users"></i>
          موجودی تکنسین‌ها
        </h2>
        <?php foreach ($technicians as $tech): ?>
          <div class="technician-item">
            <div class="technician-name"><?= htmlspecialchars($tech['first_name']) ?></div>
            <div class="technician-balance <?= $tech['balance'] > 0 ? 'balance-positive' : ($tech['balance'] < 0 ? 'balance-negative' : 'balance-zero') ?>">
              <?= $tech['balance'] >= 0 ? '+' : '' ?><?= number_format($tech['balance']) ?> تومان
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- فرم افزودن تراکنش -->
      <div class="section" style="margin-top: 2rem;">
        <h2>
          <i class="fas fa-plus-circle"></i>
          افزودن تراکنش جدید
        </h2>
        <form method="POST" class="add-transaction-form">
          <input type="hidden" name="action" value="add_transaction">
          
          <div class="form-group">
            <label>
              <i class="fas fa-user-tie"></i>
              تکنسین
            </label>
            <select name="technician_id" required>
              <option value="">انتخاب تکنسین</option>
              <?php foreach ($technicians as $tech): ?>
                <option value="<?= $tech['id'] ?>">
                  <?= htmlspecialchars($tech['first_name']) ?> 
                  (موجودی: <?= number_format($tech['balance']) ?> تومان)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label>
              <i class="fas fa-coins"></i>
              مبلغ
            </label>
            <input 
              type="number" 
              name="amount" 
              required 
              placeholder="مثال: +50000 برای واریز یا -20000 برای برداشت"
              step="1000"
            >
            <div class="form-helper">
              <i class="fas fa-lightbulb" style="margin-left: 0.25rem;"></i>
              <strong>راهنما:</strong> برای واریز عدد مثبت (+50000) و برای برداشت عدد منفی (-20000) وارد کنید
            </div>
          </div>

          <div class="form-group">
            <label>
              <i class="fas fa-comment-alt"></i>
              توضیحات
            </label>
            <textarea 
              name="description" 
              required 
              placeholder="دلیل و توضیح تراکنش را وارد کنید..." 
              rows="3"
            ></textarea>
          </div>

          <button type="submit" class="btn-add">
            <i class="fas fa-save"></i>
            ثبت تراکنش
          </button>
        </form>
      </div>
    </div>

    <!-- سمت راست: لیست تراکنش‌ها -->
    <div>
      <div class="section">
        <h2>
          <i class="fas fa-history"></i>
          تاریخچه تراکنش‌ها
        </h2>
        
        <!-- فیلترها -->
        <div class="filter-section">
          <form method="GET" style="display: contents;">
            <div class="filter-group">
              <label>
                <i class="fas fa-user"></i>
                تکنسین
              </label>
              <select name="technician" onchange="this.form.submit()">
                <option value="">همه تکنسین‌ها</option>
                <?php foreach ($technicians as $tech): ?>
                  <option value="<?= $tech['id'] ?>" <?= $selected_technician == $tech['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($tech['first_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="filter-group">
              <label>
                <i class="fas fa-filter"></i>
                نوع
              </label>
              <select name="type" onchange="this.form.submit()">
                <option value="">همه تراکنش‌ها</option>
                <option value="positive" <?= $transaction_type === 'positive' ? 'selected' : '' ?>>💰 واریز</option>
                <option value="negative" <?= $transaction_type === 'negative' ? 'selected' : '' ?>>💸 برداشت</option>
              </select>
            </div>

            <?php if (!empty($selected_technician) || !empty($transaction_type)): ?>
              <a href="wallet.php" class="btn-reset">
                <i class="fas fa-times"></i>
                حذف فیلتر
              </a>
            <?php endif; ?>
          </form>
        </div>

        <div class="counter-display">
          <i class="fas fa-list-ol" style="margin-left: 0.5rem;"></i>
          نمایش <?= count($transactions) ?> تراکنش از جدیدترین
        </div>

        <!-- لیست تراکنش‌ها -->
        <?php if (count($transactions) === 0): ?>
          <div class="empty-state">
            <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
              هیچ تراکنشی یافت نشد
            </h3>
            <p style="font-size: 1rem;">
              لطفاً فیلترهای مختلف را امتحان کنید یا تراکنش جدیدی اضافه کنید.
            </p>
          </div>
        <?php else: ?>
          <?php foreach ($transactions as $transaction): ?>
            <div class="transaction-item">
              <div class="transaction-info">
                <div class="transaction-desc">
                  <?= htmlspecialchars($transaction['description']) ?>
                  <?php if (!empty($transaction['item_name'])): ?>
                    <span style="opacity: 0.7; font-weight: 600; color: #3b82f6;">
                      - <?= htmlspecialchars($transaction['item_name']) ?>
                    </span>
                  <?php endif; ?>
                </div>
                <div class="transaction-meta">
                  <span>
                    <i class="fas fa-user"></i>
                    <?= htmlspecialchars($transaction['technician_name']) ?>
                  </span>
                  <span>
                    <i class="fas fa-calendar"></i>
                    <?= date('Y/m/d H:i', strtotime($transaction['created_at'])) ?>
                  </span>
                  <span>
                    <?= $transaction['amount'] > 0 ? '<i class="fas fa-arrow-up" style="color: #10b981;"></i> واریز' : '<i class="fas fa-arrow-down" style="color: #ef4444;"></i> برداشت' ?>
                  </span>
                </div>
              </div>
              <div style="display: flex; align-items: center; gap: 1rem;">
                <div class="transaction-amount <?= $transaction['amount'] >= 0 ? 'amount-positive' : 'amount-negative' ?>">
                  <?= $transaction['amount'] >= 0 ? '+' : '' ?><?= number_format($transaction['amount']) ?> تومان
                </div>
                <form method="POST" style="display: inline;" onsubmit="return confirm('⚠️ حذف تراکنش؟\n\nاین عمل مبلغ را از موجودی کیف پول معکوس خواهد کرد.\n\n❌ این عمل غیرقابل برگشت است!')">
                  <input type="hidden" name="action" value="delete_transaction">
                  <input type="hidden" name="transaction_id" value="<?= $transaction['id'] ?>">
                  <button type="submit" class="btn-delete">
                    <i class="fas fa-trash"></i>
                    حذف
                  </button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
// انیمیشن بارگذاری
window.addEventListener('load', function() {
  document.body.style.opacity = '0';
  document.body.style.transition = 'opacity 0.5s ease';
  
  setTimeout(() => {
    document.body.style.opacity = '1';
  }, 100);
});

// افکت‌های تعاملی
document.addEventListener('DOMContentLoaded', function() {
  // انیمیشن برای آمار
  const statNumbers = document.querySelectorAll('.stat-number');
  statNumbers.forEach(stat => {
    const finalValue = parseInt(stat.textContent.replace(/[^0-9-]/g, ''));
    let currentValue = 0;
    const increment = finalValue / 60;
    const timer = setInterval(() => {
      currentValue += increment;
      if ((increment > 0 && currentValue >= finalValue) || (increment < 0 && currentValue <= finalValue)) {
        currentValue = finalValue;
        clearInterval(timer);
      }
      stat.textContent = Math.floor(currentValue).toLocaleString('fa-IR');
    }, 25);
  });

  // افکت ریپل برای دکمه‌ها
  const buttons = document.querySelectorAll('.btn-add, .btn-delete, .back-dashboard');
  buttons.forEach(button => {
    button.addEventListener('click', function(e) {
      const ripple = document.createElement('span');
      const rect = this.getBoundingClientRect();
      const size = Math.max(rect.width, rect.height);
      const x = e.clientX - rect.left - size / 2;
      const y = e.clientY - rect.top - size / 2;
      
      ripple.style.width = ripple.style.height = size + 'px';
      ripple.style.left = x + 'px';
      ripple.style.top = y + 'px';
      ripple.classList.add('ripple');
      
      this.style.position = 'relative';
      this.style.overflow = 'hidden';
      this.appendChild(ripple);
      
      setTimeout(() => {
        ripple.remove();
      }, 600);
    });
  });

  // اسکرول smooth برای تراکنش‌ها
  const transactionItems = document.querySelectorAll('.transaction-item');
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.style.opacity = '1';
        entry.target.style.transform = 'translateY(0)';
      }
    });
  });

  transactionItems.forEach(item => {
    item.style.opacity = '0';
    item.style.transform = 'translateY(20px)';
    item.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
    observer.observe(item);
  });

  // validation فرم
  const amountInput = document.querySelector('input[name="amount"]');
  const form = document.querySelector('.add-transaction-form');

  if (amountInput) {
    amountInput.addEventListener('input', function() {
      const value = parseInt(this.value);
      const helper = this.nextElementSibling;
      
      if (value > 0) {
        helper.style.background = 'linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%)';
        helper.style.borderColor = '#10b981';
        helper.style.color = '#065f46';
        helper.innerHTML = '<i class="fas fa-arrow-up" style="margin-left: 0.25rem; color: #10b981;"></i><strong>واریز:</strong> مبلغ ' + value.toLocaleString() + ' تومان به کیف پول اضافه خواهد شد';
      } else if (value < 0) {
        helper.style.background = 'linear-gradient(135deg, #fee2e2 0%, #fecaca 100%)';
        helper.style.borderColor = '#ef4444';
        helper.style.color = '#b91c1c';
        helper.innerHTML = '<i class="fas fa-arrow-down" style="margin-left: 0.25rem; color: #ef4444;"></i><strong>برداشت:</strong> مبلغ ' + Math.abs(value).toLocaleString() + ' تومان از کیف پول کسر خواهد شد';
      } else {
        helper.style.background = 'linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%)';
        helper.style.borderColor = '#0ea5e9';
        helper.style.color = '#0c4a6e';
        helper.innerHTML = '<i class="fas fa-lightbulb" style="margin-left: 0.25rem;"></i><strong>راهنما:</strong> برای واریز عدد مثبت (+50000) و برای برداشت عدد منفی (-20000) وارد کنید';
      }
    });
  }

  // loading state برای فرم
  if (form) {
    form.addEventListener('submit', function() {
      const submitBtn = this.querySelector('.btn-add');
      submitBtn.classList.add('loading');
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال پردازش...';
      
      setTimeout(() => {
        submitBtn.innerHTML = '<i class="fas fa-save"></i> ثبت تراکنش';
        submitBtn.classList.remove('loading');
      }, 2000);
    });
  }

  // کیبورد shortcuts
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      window.location.href = 'admin_dashboard.php';
    }
    if (e.ctrlKey && e.key === 'n') {
      e.preventDefault();
      document.querySelector('select[name="technician_id"]').focus();
    }
  });
});
</script>

<style>
/* افکت ریپل */
.ripple {
  position: absolute;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.4);
  transform: scale(0);
  animation: ripple-animation 0.6s linear;
  pointer-events: none;
}

@keyframes ripple-animation {
  to {
    transform: scale(4);
    opacity: 0;
  }
}

/* بهبود فوکوس */
button:focus-visible,
.back-dashboard:focus-visible,
input:focus-visible,
select:focus-visible,
textarea:focus-visible {
  outline: 3px solid #10b981;
  outline-offset: 4px;
}

/* اسکرول بار سفارشی */
::-webkit-scrollbar {
  width: 10px;
}

::-webkit-scrollbar-track {
  background: rgba(226, 232, 240, 0.5);
  border-radius: 5px;
}

::-webkit-scrollbar-thumb {
  background: linear-gradient(135deg, #10b981, #059669);
  border-radius: 5px;
}

::-webkit-scrollbar-thumb:hover {
  background: linear-gradient(135deg, #059669, #047857);
}

/* افکت درخشش برای کارت‌های آمار */
.stat-card::after {
  content: "";
  position: absolute;
  top: -50%;
  left: -50%;
  width: 200%;
  height: 200%;
  background: linear-gradient(45deg, 
    transparent 30%, 
    rgba(255, 255, 255, 0.2) 50%, 
    transparent 70%);
  opacity: 0;
  transition: opacity 0.3s ease;
  border-radius: 1.5rem;
}

.stat-card:hover::after {
  opacity: 1;
  animation: shine 2s ease-in-out infinite;
}

@keyframes shine {
  0% { transform: rotate(0deg); }
  100% { transform: rotate(360deg); }
}

/* انیمیشن برای موجودی‌ها */
.technician-balance {
  position: relative;
  overflow: hidden;
}

.technician-balance::before {
  content: "";
  position: absolute;
  top: 0;
  left: -100%;
  width: 100%;
  height: 100%;
  background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
  transition: left 0.8s ease;
}

.technician-item:hover .technician-balance::before {
  left: 100%;
}
</style>
</body>
</html>