<?php
// technician_dashboard.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "technician") {
    header("Location: login.php");
    exit;
}

$stmtPending = $pdo->prepare("SELECT COUNT(*) FROM missions WHERE technician_id = ? AND status = 'awaiting_payment'");
$stmtPending->execute([$_SESSION["user_id"]]);
$pendingPaymentsCount = $stmtPending->fetchColumn();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>داشبورد تکنسین</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');
  
  * {
    scroll-behavior: smooth;
  }
  
  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(120, 119, 198, 0.3) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(255, 107, 107, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(120, 206, 181, 0.2) 0%, transparent 50%),
      linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    min-height: 100vh;
    padding: 1.5rem;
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
    background: linear-gradient(45deg, rgba(99, 102, 241, 0.1), rgba(168, 85, 247, 0.1));
    border-radius: 50%;
    animation: float 15s infinite ease-in-out;
  }
  
  .shape:nth-child(1) {
    width: 80px;
    height: 80px;
    top: 10%;
    left: 10%;
    animation-delay: 0s;
  }
  
  .shape:nth-child(2) {
    width: 120px;
    height: 120px;
    top: 70%;
    right: 10%;
    animation-delay: 5s;
  }
  
  .shape:nth-child(3) {
    width: 60px;
    height: 60px;
    top: 40%;
    right: 30%;
    animation-delay: 10s;
  }
  
  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg); }
    33% { transform: translateY(-30px) rotate(120deg); }
    66% { transform: translateY(20px) rotate(240deg); }
  }
  
  header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 3rem;
    flex-wrap: wrap;
    gap: 1rem;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    border-radius: 2rem;
    padding: 1.5rem 2rem;
    box-shadow: 
      0 4px 6px rgb(0 0 0 / 0.05),
      0 10px 15px rgb(0 0 0 / 0.1),
      inset 0 1px 0 rgb(255 255 255 / 0.6);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }
  
  h1 {
    font-size: 2rem;
    font-weight: 900;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
    letter-spacing: -0.025em;
  }
  
  .btn-logout {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    padding: 1rem 2rem;
    border-radius: 1rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 
      0 4px 12px rgba(239, 68, 68, 0.4),
      inset 0 1px 0 rgba(255, 255, 255, 0.3);
    transition: 
      transform 0.2s cubic-bezier(0.4, 0, 0.2, 1),
      box-shadow 0.3s ease;
    position: relative;
    overflow: hidden;
  }
  
  .btn-logout::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }
  
  .btn-logout:hover::before {
    left: 100%;
  }
  
  .btn-logout:hover {
    transform: translateY(-2px);
    box-shadow: 
      0 6px 20px rgba(220, 38, 38, 0.5),
      inset 0 1px 0 rgba(255, 255, 255, 0.4);
  }
  
  main {
    max-width: 1400px;
    margin: 0 auto;
  }
  
  .grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 2.5rem;
    padding: 1rem 0;
  }
  
  .card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 2rem;
    padding: 2.5rem 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    cursor: pointer;
    transition: 
      transform 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94),
      box-shadow 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94),
      background 0.3s ease;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.4);
  }
  
  .card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
      rgba(99, 102, 241, 0.05) 0%, 
      rgba(139, 92, 246, 0.05) 50%,
      rgba(59, 130, 246, 0.05) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
    border-radius: 2rem;
  }
  
  .card:hover::before {
    opacity: 1;
  }
  
  .card:hover {
    transform: translateY(-12px) scale(1.02);
    box-shadow: 
      0 20px 40px rgba(0, 0, 0, 0.15),
      0 5px 15px rgba(0, 0, 0, 0.08),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
    background: rgba(255, 255, 255, 1);
  }
  
  .card i {
    font-size: 4rem;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin-bottom: 1.5rem;
    transition: transform 0.3s ease;
    z-index: 1;
    position: relative;
  }
  
  .card:hover i {
    transform: scale(1.1) rotate(5deg);
  }
  
  .card.register i {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }

  .card.view-invoices i {
    background: linear-gradient(135deg, #ea580c 0%, #dc2626 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }
  
  .card.wallet i {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }
  
  .card.reports i {
    background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }
  
  .card.missions i {
    background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }
  
  .card.inventory i {
    background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }
  
  .card.payments i {
    background: linear-gradient(135deg, #ffeaa7 0%, #fab1a0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }

  .card.attendance i {
    background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }
  
  .card h2 {
    font-size: 1.5rem;
    font-weight: 900;
    margin-bottom: 0.75rem;
    color: #1e293b;
    z-index: 1;
    position: relative;
    line-height: 1.2;
  }
  
  .card p {
    color: #64748b;
    font-size: 1rem;
    line-height: 1.6;
    z-index: 1;
    position: relative;
    font-weight: 500;
  }
  
  .badge {
    position: absolute;
    top: -8px;
    right: -8px;
    background: linear-gradient(135deg, #ff6b6b 0%, #ee5a52 100%);
    color: white;
    border-radius: 50%;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.8rem;
    font-weight: 900;
    box-shadow: 0 4px 12px rgba(255, 107, 107, 0.4);
    z-index: 10;
    animation: pulse-badge 2s infinite;
  }
  
  @keyframes pulse-badge {
    0%, 100% {
      transform: scale(1);
    }
    50% {
      transform: scale(1.1);
    }
  }
  
  .card.has-notification {
    border: 2px solid rgba(255, 107, 107, 0.3);
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      0 0 0 4px rgba(255, 107, 107, 0.1),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
  }
  
  .card i {
    position: relative;
  }
  
  .card i::after {
    content: "";
    position: absolute;
    top: 50%;
    left: 50%;
    width: 120%;
    height: 120%;
    background: radial-gradient(circle, rgba(99, 102, 241, 0.1) 0%, transparent 70%);
    border-radius: 50%;
    transform: translate(-50%, -50%) scale(0);
    transition: transform 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
  }
  
  .card:hover i::after {
    transform: translate(-50%, -50%) scale(1);
  }
  
  .card:focus-visible {
    outline: 3px solid #6366f1;
    outline-offset: 4px;
    transform: translateY(-4px);
  }
  
  .card {
    position: relative;
  }
  
  .card::after {
    content: "";
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    background: radial-gradient(circle, rgba(99, 102, 241, 0.3) 0%, transparent 70%);
    border-radius: 50%;
    transform: translate(-50%, -50%);
    transition: width 0.6s ease, height 0.6s ease;
  }
  
  .card:active::after {
    width: 300px;
    height: 300px;
  }
  
  @media (prefers-color-scheme: dark) {
    .card {
      background: rgba(30, 41, 59, 0.95);
      color: #e2e8f0;
    }
    .card h2 {
      color: #f1f5f9;
    }
    .card p {
      color: #94a3b8;
    }
  }
  
  @media (max-width: 768px) {
    body {
      padding: 1rem;
    }
    
    header {
      flex-direction: column;
      align-items: flex-start;
      gap: 1rem;
      padding: 1.5rem;
    }
    
    h1 {
      font-size: 1.75rem;
      text-align: center;
      width: 100%;
    }
    
    .btn-logout {
      width: 100%;
      text-align: center;
      padding: 1rem 1.5rem;
    }
    
    .grid {
      grid-template-columns: 1fr;
      gap: 1.5rem;
    }
    
    .card {
      padding: 2rem 1.5rem;
    }
    
    .card i {
      font-size: 3.5rem;
    }
    
    .card h2 {
      font-size: 1.25rem;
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
  
  .card {
    animation: slideUp 0.6s ease-out forwards;
  }
  
  .card:nth-child(1) { animation-delay: 0.1s; }
  .card:nth-child(2) { animation-delay: 0.2s; }
  .card:nth-child(3) { animation-delay: 0.3s; }
  .card:nth-child(4) { animation-delay: 0.4s; }
  .card:nth-child(5) { animation-delay: 0.5s; }
  .card:nth-child(6) { animation-delay: 0.6s; }
  .card:nth-child(7) { animation-delay: 0.7s; }
  .card:nth-child(8) { animation-delay: 0.8s; }
  
  .card.primary {
    background: linear-gradient(135deg, 
      rgba(99, 102, 241, 0.1) 0%, 
      rgba(255, 255, 255, 0.95) 100%);
    border: 2px solid rgba(99, 102, 241, 0.2);
  }
  
  .card.primary:hover {
    border-color: rgba(99, 102, 241, 0.4);
    background: linear-gradient(135deg, 
      rgba(99, 102, 241, 0.15) 0%, 
      rgba(255, 255, 255, 1) 100%);
  }

  .card.view-invoices {
    background: linear-gradient(135deg, 
      rgba(234, 88, 12, 0.1) 0%, 
      rgba(255, 255, 255, 0.95) 100%);
    border: 2px solid rgba(234, 88, 12, 0.2);
  }
  
  .card.view-invoices:hover {
    border-color: rgba(234, 88, 12, 0.4);
    background: linear-gradient(135deg, 
      rgba(234, 88, 12, 0.15) 0%, 
      rgba(255, 255, 255, 1) 100%);
  }
  
  .card::before {
    content: "";
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: linear-gradient(45deg, 
      transparent 30%, 
      rgba(255, 255, 255, 0.1) 50%, 
      transparent 70%);
    opacity: 0;
    transition: opacity 0.3s ease;
    border-radius: 2rem;
  }
  
  .card:hover::before {
    opacity: 1;
    animation: shine 2s ease-in-out infinite;
  }
  
  @keyframes shine {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
  }
  
  .btn-logout {
    position: relative;
    overflow: hidden;
  }
  
  .btn-logout::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, 
      transparent, 
      rgba(255, 255, 255, 0.4), 
      transparent);
    transition: left 0.6s ease;
  }
  
  .btn-logout:hover::before {
    left: 100%;
  }
</style>
</head>
<body>
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<header>
  <h1>🚀 داشبورد تکنسین - سلام <?= htmlspecialchars($_SESSION["first_name"]) ?></h1>
  <a href="logout.php" class="btn-logout" aria-label="خروج از حساب کاربری">
    <i class="fas fa-sign-out-alt" style="margin-left: 0.5rem;"></i>
    خروج
  </a>
</header>

<main>
  <div class="grid" role="list">
    <a href="technician_mission_register.php" class="card primary" title="ثبت ماموریت جدید" role="listitem" tabindex="0">
      <i class="fas fa-plus-circle" aria-hidden="true"></i>
      <h2>🎯 ثبت ماموریت</h2>
      <p>ثبت ماموریت جدید و ارسال اطلاعات به مدیر برای بررسی و تایید</p>
    </a>

    <a href="view_sales_invoices.php" class="card view-invoices" title="مشاهده فاکتورهای فروش" role="listitem" tabindex="0">
      <i class="fas fa-receipt" aria-hidden="true"></i>
      <h2>📋 مشاهده فاکتورها</h2>
      <p>مشاهده، جستجو و مدیریت فاکتورهای فروش ثبت شده</p>
    </a>
    
    <a href="awaiting_payments.php" class="card payments <?= $pendingPaymentsCount > 0 ? 'has-notification' : '' ?>" title="ماموریت‌های در انتظار پرداخت" role="listitem" tabindex="0">
      <?php if ($pendingPaymentsCount > 0): ?>
        <div class="badge"><?= $pendingPaymentsCount ?></div>
      <?php endif; ?>
      <i class="fas fa-credit-card" aria-hidden="true"></i>
      <h2>⏳ در انتظار پرداخت</h2>
      <p>مدیریت ماموریت‌هایی که هنوز پرداخت نشده‌اند و منتظر تایید پرداخت هستند</p>
    </a>
    
    <a href="technician_wallet.php" class="card wallet" title="مشاهده کیف پول شخصی" role="listitem" tabindex="0">
      <i class="fas fa-wallet" aria-hidden="true"></i>
      <h2>💰 کیف پول</h2>
      <p>مشاهده موجودی فعلی، تاریخچه تراکنش‌ها و مدیریت حساب مالی</p>
    </a>
    
    <a href="technician_reports.php" class="card reports" title="گزارش عملکرد شخصی" role="listitem" tabindex="0">
      <i class="fas fa-chart-bar" aria-hidden="true"></i>
      <h2>📊 گزارش شخصی</h2>
      <p>آمار کامل ماموریت‌ها، عملکرد و گزارش‌های تفصیلی شخصی</p>
    </a>
    
    <a href="technician_missions_report.php" class="card missions" title="گزارش و ویرایش ماموریت‌ها" role="listitem" tabindex="0">
      <i class="fas fa-file-alt" aria-hidden="true"></i>
      <h2>📋 گزارش ماموریت‌ها</h2>
      <p>مشاهده، ویرایش و گزارش‌گیری از تمامی ماموریت‌های ثبت شده</p>
    </a>
    
    <a href="inventory.php" class="card inventory" title="مشاهده موجودی انبار" role="listitem" tabindex="0">
      <i class="fas fa-warehouse" aria-hidden="true"></i>
      <h2>📦 موجودی انبار</h2>
      <p>مشاهده، جستجو و مدیریت اقلام موجود در انبار</p>
    </a>

    <a href="technician_attendance.php" class="card attendance" title="سیستم حضور و غیاب" role="listitem" tabindex="0">
      <i class="fas fa-clock" aria-hidden="true"></i>
      <h2>⏰ حضور و غیاب</h2>
      <p>ثبت حضور روزانه، درخواست مرخصی و مشاهده وضعیت حضور</p>
    </a>
  </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const cards = document.querySelectorAll('.card');
  
  cards.forEach(card => {
    card.addEventListener('click', function(e) {
      const ripple = document.createElement('span');
      const rect = this.getBoundingClientRect();
      const size = Math.max(rect.width, rect.height);
      const x = e.clientX - rect.left - size / 2;
      const y = e.clientY - rect.top - size / 2;
      
      ripple.style.width = ripple.style.height = size + 'px';
      ripple.style.left = x + 'px';
      ripple.style.top = y + 'px';
      ripple.classList.add('ripple');
      
      this.appendChild(ripple);
      
      setTimeout(() => {
        ripple.remove();
      }, 600);
    });
  });
});

window.addEventListener('load', function() {
  document.body.style.opacity = '0';
  document.body.style.transition = 'opacity 0.5s ease';
  
  setTimeout(() => {
    document.body.style.opacity = '1';
  }, 100);
});

setInterval(function() {
  fetch('get_pending_payments_count.php')
    .then(response => response.json())
    .then(data => {
      const badge = document.querySelector('.card.payments .badge');
      const card = document.querySelector('.card.payments');
      
      if (data.count > 0) {
        if (badge) {
          badge.textContent = data.count;
        } else {
          const newBadge = document.createElement('div');
          newBadge.className = 'badge';
          newBadge.textContent = data.count;
          card.appendChild(newBadge);
        }
        card.classList.add('has-notification');
      } else {
        if (badge) {
          badge.remove();
        }
        card.classList.remove('has-notification');
      }
    })
    .catch(error => console.error('خطا در بروزرسانی شمارش:', error));
}, 30000);
</script>

<style>
.ripple {
  position: absolute;
  border-radius: 50%;
  background: rgba(99, 102, 241, 0.3);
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

.card:focus {
  outline: none;
}

.card:focus-visible {
  outline: 3px solid #6366f1;
  outline-offset: 4px;
}

@keyframes pulse {
  0%, 100% {
    opacity: 1;
  }
  50% {
    opacity: 0.5;
  }
}

.loading {
  animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
}
</style>
</body>
</html>