<?php
// admin_dashboard.php - نسخه نهایی با کارت آپلود PDF فاکتورها
session_start();
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>داشبورد مدیر</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');
  
  * {
    scroll-behavior: smooth;
  }
  
  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(168, 85, 247, 0.3) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(34, 197, 94, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(59, 130, 246, 0.2) 0%, transparent 50%),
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
    background: linear-gradient(45deg, rgba(139, 92, 246, 0.1), rgba(34, 197, 94, 0.1));
    border-radius: 50%;
    animation: float 20s infinite ease-in-out;
  }
  
  .shape:nth-child(1) {
    width: 100px;
    height: 100px;
    top: 15%;
    left: 15%;
    animation-delay: 0s;
  }
  
  .shape:nth-child(2) {
    width: 150px;
    height: 150px;
    top: 60%;
    right: 15%;
    animation-delay: 7s;
  }
  
  .shape:nth-child(3) {
    width: 80px;
    height: 80px;
    top: 30%;
    right: 40%;
    animation-delay: 14s;
  }
  
  .shape:nth-child(4) {
    width: 120px;
    height: 120px;
    bottom: 20%;
    left: 30%;
    animation-delay: 3s;
  }
  
  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg); }
    33% { transform: translateY(-40px) rotate(120deg); }
    66% { transform: translateY(30px) rotate(240deg); }
  }
  
  header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 3rem;
    flex-wrap: wrap;
    gap: 1rem;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(15px);
    border-radius: 2rem;
    padding: 2rem 2.5rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }
  
  h1 {
    font-size: 2.25rem;
    font-weight: 900;
    background: linear-gradient(135deg, #8b5cf6 0%, #22c55e 50%, #3b82f6 100%);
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
      rgba(139, 92, 246, 0.05) 0%, 
      rgba(34, 197, 94, 0.05) 50%,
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
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 100%);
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

  .card.dashboard i {
    background: linear-gradient(135deg, #22c55e 0%, #059669 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.technician i {
    background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.missions i {
    background: linear-gradient(135deg, #f59e0b 0%, #f97316 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.admin-mission-register i {
    background: linear-gradient(135deg, #06b6d4 0%, #0284c7 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.sales-invoice i {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.view-invoices i {
    background: linear-gradient(135deg, #ea580c 0%, #dc2626 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  /* ⭐ استایل کارت جدید آپلود PDF */
  .card.upload-pdf i {
    background: linear-gradient(135deg, #ef4444 0%, #f97316 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.wallet i {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.returns i {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.warranty i {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.reports i {
    background: linear-gradient(135deg, #8b5cf6 0%, #a855f7 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.inventory i {
    background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  
  .card.customers i {
    background: linear-gradient(135deg, #ec4899 0%, #be185d 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.alarms i {
    background: linear-gradient(135deg, #f59e0b 0%, #ea580c 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.sms i {
    background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.alarm-panel i {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
 }
 
  .card.financial i {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.calculator i {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.purchase i {
    background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.attendance i {
    background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.attendance-report i {
    background: linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .card.attendance-approvals i {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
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

  .card.dashboard {
    background: linear-gradient(135deg, 
      rgba(34, 197, 94, 0.1) 0%, 
      rgba(255, 255, 255, 0.95) 100%);
    border: 2px solid rgba(34, 197, 94, 0.3);
  }
  
  .card.dashboard:hover {
    border-color: rgba(34, 197, 94, 0.5);
    background: linear-gradient(135deg, 
      rgba(34, 197, 94, 0.15) 0%, 
      rgba(255, 255, 255, 1) 100%);
  }

  /* ⭐ استایل ویژه کارت آپلود PDF */
  .card.upload-pdf {
    background: linear-gradient(135deg, 
      rgba(239, 68, 68, 0.1) 0%, 
      rgba(255, 255, 255, 0.95) 100%);
    border: 2px solid rgba(239, 68, 68, 0.3);
  }
  
  .card.upload-pdf:hover {
    border-color: rgba(239, 68, 68, 0.5);
    background: linear-gradient(135deg, 
      rgba(239, 68, 68, 0.15) 0%, 
      rgba(255, 255, 255, 1) 100%);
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
  .card:nth-child(9) { animation-delay: 0.9s; }
  .card:nth-child(10) { animation-delay: 1.0s; }
  .card:nth-child(11) { animation-delay: 1.1s; }
  .card:nth-child(12) { animation-delay: 1.2s; }
  .card:nth-child(13) { animation-delay: 1.3s; }
  .card:nth-child(14) { animation-delay: 1.4s; }
  .card:nth-child(15) { animation-delay: 1.5s; }
  .card:nth-child(16) { animation-delay: 1.6s; }
  .card:nth-child(17) { animation-delay: 1.7s; }
  .card:nth-child(18) { animation-delay: 1.8s; }
  .card:nth-child(19) { animation-delay: 1.9s; }
  .card:nth-child(20) { animation-delay: 2.0s; }
  .card:nth-child(21) { animation-delay: 2.1s; }
  
  .card:focus-visible {
    outline: 3px solid #8b5cf6;
    outline-offset: 4px;
    transform: translateY(-4px);
  }
  
  .ripple {
    position: absolute;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(139, 92, 246, 0.3) 0%, transparent 70%);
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

  @keyframes bounce {
    0%, 20%, 60%, 100% {
      transform: translateY(0) scale(1);
    }
    40% {
      transform: translateY(-10px) scale(1.05);
    }
    80% {
      transform: translateY(-5px) scale(1.02);
    }
  }
</style>
</head>
<body>
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<header>
  <h1>👑 داشبورد مدیر - سلام <?= htmlspecialchars($_SESSION["first_name"]) ?></h1>
  <a href="logout.php" class="btn-logout" aria-label="خروج از حساب کاربری">
    <i class="fas fa-sign-out-alt" style="margin-left: 0.5rem;"></i>
    خروج
  </a>
</header>

<main>
  <div class="grid" role="list">
    <!-- کارت اول: پیشخوان مدیریت مشتری -->
    <a href="customer_dashboard.php" class="card dashboard" title="پیشخوان جامع مدیریت مشتری" role="listitem" tabindex="0">
      <i class="fas fa-users-cog" aria-hidden="true"></i>
      <h2>🎛️ پیشخوان مدیریت مشتری</h2>
      <p>پنل جامع مدیریت مشتریان، فاکتورها، آلارم‌ها و کل سوابق مشتری</p>
    </a>

    <a href="register_technician.php" class="card primary technician" title="ثبت تکنسین جدید" role="listitem" tabindex="0">
      <i class="fas fa-user-plus" aria-hidden="true"></i>
      <h2>👨‍🔧 ثبت تکنسین</h2>
      <p>ایجاد حساب کاربری جدید برای تکنسین‌ها و مدیریت دسترسی‌ها</p>
    </a>

    <a href="sales_invoice.php" class="card sales-invoice" title="ایجاد فاکتور فروش" role="listitem" tabindex="0">
      <i class="fas fa-file-invoice-dollar" aria-hidden="true"></i>
      <h2>🧾 فاکتور فروش</h2>
      <p>ایجاد فاکتور فروش جدید و ثبت اطلاعات آیتم‌های فروخته شده</p>
    </a>

    <a href="view_sales_invoices.php" class="card view-invoices" title="مشاهده فاکتورهای فروش" role="listitem" tabindex="0">
      <i class="fas fa-receipt" aria-hidden="true"></i>
      <h2>📋 مشاهده فاکتورها</h2>
      <p>مشاهده، جستجو و مدیریت تمامی فاکتورهای فروش ثبت شده</p>
    </a>

    <!-- ⭐⭐⭐ کارت جدید: آپلود PDF فاکتورها -->
    <a href="upload_invoice_pdf.php" class="card upload-pdf" title="آپلود خودکار فاکتورهای PDF" role="listitem" tabindex="0">
      <i class="fas fa-file-pdf" aria-hidden="true"></i>
      <h2>📄 آپلود PDF فاکتورها</h2>
      <p>آپلود نامحدود فاکتورهای PDF و ثبت خودکار با هوش مصنوعی</p>
    </a>

    <a href="admin_mission_register.php" class="card admin-mission-register" title="ثبت ماموریت از فاکتورها" role="listitem" tabindex="0">
      <i class="fas fa-clipboard-check" aria-hidden="true"></i>
      <h2>📋 ثبت ماموریت از فاکتورها</h2>
      <p>ثبت سریع ماموریت از روی فاکتورهای فروش با تایید خودکار</p>
    </a>
    
    <a href="missions.php" class="card missions" title="مشاهده و تایید ماموریت‌ها" role="listitem" tabindex="0">
      <i class="fas fa-tasks" aria-hidden="true"></i>
      <h2>🎯 ماموریت‌ها</h2>
      <p>بررسی، تایید و مدیریت تمامی ماموریت‌های ارسالی تکنسین‌ها</p>
    </a>
    
    <a href="wallet.php" class="card wallet" title="مدیریت کیف پول تکنسین‌ها" role="listitem" tabindex="0">
      <i class="fas fa-wallet" aria-hidden="true"></i>
      <h2>💰 مدیریت کیف پول</h2>
      <p>مدیریت موجودی کیف پول تکنسین‌ها و پردازش تراکنش‌های مالی</p>
    </a>
    
    <a href="returns_management.php" class="card returns" title="مدیریت برگشتی‌ها" role="listitem" tabindex="0">
      <i class="fas fa-undo" aria-hidden="true"></i>
      <h2>🔄 برگشتی‌ها</h2>
      <p>مدیریت کالاهای برگشتی، تسویه حساب و پردازش درخواست‌ها</p>
    </a>
    
    <a href="warranty_management.php" class="card warranty" title="مدیریت گارانتی‌ها" role="listitem" tabindex="0">
      <i class="fas fa-shield-alt" aria-hidden="true"></i>
      <h2>🛡️ گارانتی‌ها</h2>
      <p>مدیریت خدمات گارانتی، تسویه و پیگیری وضعیت خدمات</p>
    </a>
    
    <a href="reports.php" class="card reports" title="گزارش کلی سیستم" role="listitem" tabindex="0">
      <i class="fas fa-chart-line" aria-hidden="true"></i>
      <h2>📊 گزارش کلی</h2>
      <p>گزارشات جامع، آمار سیستم و تحلیل عملکرد کلی</p>
    </a>
    
    <a href="inventory.php" class="card inventory" title="مدیریت موجودی انبار" role="listitem" tabindex="0">
      <i class="fas fa-warehouse" aria-hidden="true"></i>
      <h2>📦 موجودی انبار</h2>
      <p>مدیریت کامل موجودی، افزودن محصولات و کنترل انبار</p>
    </a>
    
    <a href="customers.php" class="card customers" title="مدیریت مشتریان" role="listitem" tabindex="0">
      <i class="fas fa-users" aria-hidden="true"></i>
      <h2>👥 مدیریت مشتریان</h2>
      <p>افزودن، ویرایش، حذف و مدیریت کامل اطلاعات مشتریان</p>
    </a>

    <a href="customer_alarms.php" class="card alarms" title="مدیریت آلارم‌های مشتریان" role="listitem" tabindex="0">
      <i class="fas fa-bell" aria-hidden="true"></i>
      <h2>🔔 آلارم‌های مشتریان</h2>
      <p>مدیریت آلارم‌ها، پیگیری و ارسال پیامک یادآوری به مشتریان</p>
    </a>

    <a href="sms_panel.php" class="card sms" title="پنل تنظیمات پیامک" role="listitem" tabindex="0">
      <i class="fas fa-sms" aria-hidden="true"></i>
      <h2>📱 پنل پیامک</h2>
      <p>تنظیمات متن پیامک، فعال/غیرفعال سازی و مدیریت ارسال</p>
    </a>

    <a href="alarm_panel.php" class="card alarm-panel" title="پنل آلارم پیشرفته" role="listitem" tabindex="0">
   <i class="fas fa-paper-plane" aria-hidden="true"></i>
   <h2>🚀 پنل آلارم پیشرفته</h2>
    <p>ارسال پیامک گروهی، فیلتر مشتریان، زمان‌بندی و گزارش ارسال</p>
    </a>
    
    <a href="financial_management.php" class="card financial" title="مدیریت مالی و پرداخت" role="listitem" tabindex="0">
      <i class="fas fa-chart-line" aria-hidden="true"></i>
      <h2>💰 مالی و پرداخت</h2>
      <p>مدیریت پرداخت‌ها، تسویه حساب‌ها و پیگیری وضعیت مالی فاکتورها</p>
    </a>

    <a href="calculator.php" class="card calculator" title="ماشین حساب هوشمند انبار" role="listitem" tabindex="0">
      <i class="fas fa-calculator" aria-hidden="true"></i>
      <h2>🧮 ماشین حساب</h2>
      <p>محاسبه سریع قیمت محصولات با اتصال مستقیم به موجودی انبار</p>
    </a>

    <a href="purchase_orders.php" class="card purchase" title="پنل خرید کالا و کمبود انبار" role="listitem" tabindex="0">
      <i class="fas fa-shopping-cart" aria-hidden="true"></i>
      <h2>🛒 پنل خرید کالا</h2>
      <p>مدیریت کمبود انبار، ثبت سفارشات خرید و ارسال به تامین کننده</p>
    </a>

    <a href="admin_attendance_view.php" class="card attendance-report" title="گزارش حضور و غیاب" role="listitem" tabindex="0">
      <i class="fas fa-chart-bar" aria-hidden="true"></i>
      <h2>📊 گزارش حضور</h2>
      <p>مشاهده گزارشات حضور و غیاب تکنسین‌ها و خروجی PDF/Excel</p>
    </a>

    <a href="admin_attendance_approvals.php" class="card attendance-approvals" title="تایید درخواست‌های حضور" role="listitem" tabindex="0">
      <i class="fas fa-check-circle" aria-hidden="true"></i>
      <h2>✅ تایید درخواست‌ها</h2>
      <p>بررسی و تایید/رد درخواست‌های ثبت فراموش شده و مرخصی</p>
    </a>
  </div>
</main>

<script>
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
  
  card.addEventListener('mouseenter', function() {
    const icon = this.querySelector('i');
    if (icon) {
      icon.style.animation = 'bounce 0.6s ease';
    }
  });
  
  card.addEventListener('mouseleave', function() {
    const icon = this.querySelector('i');
    if (icon) {
      icon.style.animation = '';
    }
  });
});

window.addEventListener('load', function() {
  document.body.style.opacity = '0';
  document.body.style.transition = 'opacity 0.5s ease';
  
  setTimeout(() => {
    document.body.style.opacity = '1';
  }, 100);
});

document.addEventListener('keydown', function(e) {
  const cards = document.querySelectorAll('.card');
  const currentFocus = document.activeElement;
  const currentIndex = Array.from(cards).indexOf(currentFocus);
  
  if (e.key === 'ArrowRight' && currentIndex > 0) {
    e.preventDefault();
    cards[currentIndex - 1].focus();
  } else if (e.key === 'ArrowLeft' && currentIndex < cards.length - 1) {
    e.preventDefault();
    cards[currentIndex + 1].focus();
  } else if (e.key === 'Enter' && currentFocus.classList.contains('card')) {
    e.preventDefault();
    currentFocus.click();
  }
});
</script>
</body>
</html>