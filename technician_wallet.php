<?php
// technician_wallet.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "technician") {
    header("Location: login.php");
    exit;
}

$technician_id = $_SESSION["user_id"];

// دریافت موجودی کیف پول - تصحیح شده
$stmt = $pdo->prepare("SELECT balance FROM wallets WHERE technician_id = ?");
$stmt->execute([$technician_id]);
$wallet = $stmt->fetch(PDO::FETCH_ASSOC);
$current_balance = $wallet ? $wallet['balance'] : 0;

// دریافت فیلترها
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$transaction_type = $_GET['type'] ?? '';

// ساخت کوئری تراکنش‌ها با فیلتر - تصحیح شده
$whereClause = "WHERE wallet_id = ?";
$params = [$technician_id];

if (!empty($date_from)) {
    $whereClause .= " AND DATE(created_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $whereClause .= " AND DATE(created_at) <= ?";
    $params[] = $date_to;
}

if ($transaction_type === 'positive') {
    $whereClause .= " AND amount > 0";
} elseif ($transaction_type === 'negative') {
    $whereClause .= " AND amount < 0";
}

// دریافت تراکنش‌ها - تصحیح شده
$stmt = $pdo->prepare("
    SELECT wt.*, mi.name as item_name
    FROM wallet_transactions wt 
    LEFT JOIN mission_items mi ON wt.mission_item_id = mi.id
    {$whereClause}
    ORDER BY wt.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// محاسبه آمار - تصحیح شده
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_transactions,
        SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as total_income,
        SUM(CASE WHEN amount < 0 THEN ABS(amount) ELSE 0 END) as total_expense
    FROM wallet_transactions 
    WHERE wallet_id = ?
");
$stmt->execute([$technician_id]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// دریافت آخرین تراکنش‌ها برای نمودار - تصحیح شده
$stmt = $pdo->prepare("
    SELECT DATE(created_at) as date, SUM(amount) as daily_amount
    FROM wallet_transactions 
    WHERE wallet_id = ? 
    AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date ASC
");
$stmt->execute([$technician_id]);
$chartData = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>کیف پول تکنسین</title>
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
      linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    min-height: 100vh;
    padding: 1.5rem;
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
    animation: float 20s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 120px;
    height: 120px;
    background: linear-gradient(45deg, rgba(16, 185, 129, 0.1), rgba(59, 130, 246, 0.1));
    top: 10%;
    left: 10%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 80px;
    height: 80px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.1), rgba(139, 92, 246, 0.1));
    top: 70%;
    right: 20%;
    animation-delay: 7s;
  }

  .shape:nth-child(3) {
    width: 100px;
    height: 100px;
    background: linear-gradient(45deg, rgba(139, 92, 246, 0.1), rgba(16, 185, 129, 0.1));
    bottom: 20%;
    left: 60%;
    animation-delay: 14s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-30px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(20px) rotate(240deg) scale(0.9); }
  }

  .container {
    max-width: 1200px;
    margin: 0 auto;
  }

  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 3rem;
    flex-wrap: wrap;
    gap: 1rem;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(15px);
    border-radius: 2rem;
    padding: 1.5rem 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  h1 {
    font-size: 2rem;
    font-weight: 900;
    background: linear-gradient(135deg, #10b981 0%, #059669 50%, #3b82f6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  h1::before {
    content: "💰";
    font-size: 2.5rem;
    animation: bounce 2s infinite;
  }

  @keyframes bounce {
    0%, 20%, 60%, 100% { transform: translateY(0); }
    40% { transform: translateY(-10px); }
    80% { transform: translateY(-5px); }
  }

  .btn-back {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 1rem;
    text-decoration: none;
    font-weight: 700;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    position: relative;
    overflow: hidden;
  }

  .btn-back::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .btn-back:hover::before {
    left: 100%;
  }

  .btn-back:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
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
      rgba(59, 130, 246, 0.05) 0%, 
      rgba(16, 185, 129, 0.05) 100%);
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

  .stat-card.transactions {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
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

  .filter-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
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
    color: #334155;
  }

  .form-group input,
  .form-group select {
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: rgba(255, 255, 255, 0.9);
  }

  .form-group input:focus,
  .form-group select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .btn-filter {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    height: fit-content;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
  }

  .btn-filter:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(59, 130, 246, 0.5);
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
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
  }

  .btn-reset:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .transactions-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .transactions-section h3 {
    margin-bottom: 1.5rem;
    font-weight: 900;
    color: #1f2937;
    font-size: 1.5rem;
  }

  .transaction-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1.25rem;
    border-bottom: 1px solid #e5e7eb;
    transition: all 0.3s ease;
    border-radius: 0.75rem;
    margin-bottom: 0.5rem;
    background: rgba(248, 250, 252, 0.5);
  }

  .transaction-item:hover {
    background: rgba(59, 130, 246, 0.05);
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

  .transaction-date {
    font-size: 0.875rem;
    color: #64748b;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .transaction-date::before {
    content: "📅";
    font-size: 0.875rem;
  }

  .transaction-amount {
    font-size: 1.25rem;
    font-weight: 900;
    text-align: left;
    direction: ltr;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    position: relative;
    min-width: 120px;
  }

  .amount-positive {
    color: #059669;
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    border: 1px solid #6ee7b7;
  }

  .amount-negative {
    color: #dc2626;
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    border: 1px solid #fca5a5;
  }

  .amount-positive::before {
    content: "💰";
    position: absolute;
    right: -0.5rem;
    top: -0.5rem;
    font-size: 1rem;
  }

  .amount-negative::before {
    content: "💸";
    position: absolute;
    right: -0.5rem;
    top: -0.5rem;
    font-size: 1rem;
  }

  .no-transactions {
    text-align: center;
    color: #64748b;
    font-weight: 600;
    padding: 4rem 2rem;
    font-size: 1.1rem;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1rem;
    border: 2px dashed #cbd5e1;
  }

  .no-transactions::before {
    content: "📭";
    display: block;
    font-size: 3rem;
    margin-bottom: 1rem;
  }

  /* ریسپانسیو */
  @media (max-width: 768px) {
    body {
      padding: 1rem;
    }

    .header {
      flex-direction: column;
      padding: 1.5rem;
      text-align: center;
    }

    h1 {
      font-size: 1.5rem;
    }

    .stats-grid {
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
    }

    .stat-card {
      padding: 1.5rem;
    }

    .filter-form {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .transaction-item {
      flex-direction: column;
      gap: 1rem;
      text-align: center;
    }

    .transaction-amount {
      text-align: center;
      min-width: auto;
      width: 100%;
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

  .filter-section {
    animation: slideUp 0.8s ease-out forwards;
    animation-delay: 0.5s;
  }

  .transactions-section {
    animation: slideUp 0.8s ease-out forwards;
    animation-delay: 0.6s;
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

<div class="container">
  <div class="header">
    <h1>کیف پول من</h1>
    <a href="technician_dashboard.php" class="btn-back">
      <i class="fas fa-arrow-right" style="margin-left: 0.5rem;"></i>
      بازگشت
    </a>
  </div>

  <!-- آمار کلی -->
  <div class="stats-grid">
    <div class="stat-card balance">
      <div class="stat-number"><?= number_format($current_balance) ?></div>
      <div class="stat-label">💰 موجودی فعلی</div>
    </div>
    <div class="stat-card income">
      <div class="stat-number"><?= number_format($stats['total_income'] ?? 0) ?></div>
      <div class="stat-label">📈 کل واریزی‌ها</div>
    </div>
    <div class="stat-card expense">
      <div class="stat-number"><?= number_format($stats['total_expense'] ?? 0) ?></div>
      <div class="stat-label">📉 کل برداشت‌ها</div>
    </div>
    <div class="stat-card transactions">
      <div class="stat-number"><?= number_format($stats['total_transactions'] ?? 0) ?></div>
      <div class="stat-label">📊 کل تراکنش‌ها</div>
    </div>
  </div>

  <!-- فیلترها -->
  <div class="filter-section">
    <h3 style="margin-bottom: 1.5rem; font-weight: 900; color: #1f2937; font-size: 1.25rem;">
      🔍 فیلتر تراکنش‌ها
    </h3>
    <form method="GET" class="filter-form">
      <div class="form-group">
        <label>📅 از تاریخ</label>
        <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
      </div>
      <div class="form-group">
        <label>📅 تا تاریخ</label>
        <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
      </div>
      <div class="form-group">
        <label>🔄 نوع تراکنش</label>
        <select name="type">
          <option value="">همه تراکنش‌ها</option>
          <option value="positive" <?= $transaction_type === 'positive' ? 'selected' : '' ?>>💰 واریز</option>
          <option value="negative" <?= $transaction_type === 'negative' ? 'selected' : '' ?>>💸 برداشت</option>
        </select>
      </div>
      <button type="submit" class="btn-filter">
        <i class="fas fa-search" style="margin-left: 0.5rem;"></i>
        اعمال فیلتر
      </button>
      <?php if (!empty($date_from) || !empty($date_to) || !empty($transaction_type)): ?>
        <a href="technician_wallet.php" class="btn-reset">
          <i class="fas fa-times" style="margin-left: 0.5rem;"></i>
          حذف فیلتر
        </a>
      <?php endif; ?>
    </form>
  </div>

  <!-- لیست تراکنش‌ها -->
  <div class="transactions-section">
    <h3 style="margin-bottom: 1.5rem; font-weight: 900; color: #1f2937; font-size: 1.25rem;">
      📋 تراکنش‌ها (<?= count($transactions) ?> مورد)
    </h3>
    
    <?php if (count($transactions) === 0): ?>
      <div class="no-transactions">
        هیچ تراکنشی یافت نشد
        <div style="margin-top: 0.5rem; font-size: 0.9rem; opacity: 0.7;">
          لطفاً فیلترهای مختلف را امتحان کنید
        </div>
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
            <div class="transaction-date">
              <?= date('Y/m/d H:i', strtotime($transaction['created_at'])) ?>
            </div>
          </div>
          <div class="transaction-amount <?= $transaction['amount'] >= 0 ? 'amount-positive' : 'amount-negative' ?>">
            <?= $transaction['amount'] >= 0 ? '+' : '' ?><?= number_format($transaction['amount']) ?> تومان
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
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
    const increment = finalValue / 50;
    const timer = setInterval(() => {
      currentValue += increment;
      if ((increment > 0 && currentValue >= finalValue) || (increment < 0 && currentValue <= finalValue)) {
        currentValue = finalValue;
        clearInterval(timer);
      }
      stat.textContent = Math.floor(currentValue).toLocaleString('fa-IR');
    }, 30);
  });

  // افکت ریپل برای دکمه‌ها
  const buttons = document.querySelectorAll('button, .btn-back, .btn-reset');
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
});
</script>

<style>
/* استایل ریپل */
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
.btn-back:focus-visible,
.btn-reset:focus-visible {
  outline: 3px solid #3b82f6;
  outline-offset: 4px;
}

/* افکت loading برای فرم */
.filter-form.loading {
  opacity: 0.7;
  pointer-events: none;
}

.filter-form.loading::after {
  content: "⏳ در حال بارگذاری...";
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  background: rgba(255, 255, 255, 0.9);
  padding: 1rem 2rem;
  border-radius: 0.75rem;
  font-weight: 700;
  color: #374151;
}
</style>
</body>
</html>