<?php
// register_technician.php
session_start();
require "config.php";

// فقط ادمین اجازه دسترسی دارد
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $first_name = trim($_POST["first_name"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $phone = trim($_POST["phone"] ?? "");

    if (empty($first_name) || empty($username) || empty($password)) {
        $error = "لطفا نام تکنسین، نام کاربری و رمز عبور را وارد کنید.";
    } else {
        // بررسی وجود نام کاربری
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->rowCount() > 0) {
            $error = "نام کاربری قبلا استفاده شده است.";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, password, first_name, phone, role) VALUES (?, ?, ?, ?, 'technician')");
            $stmt->execute([$username, $hashed_password, $first_name, $phone]);
            $success = "تکنسین با موفقیت ثبت شد.";
            // پاک کردن مقادیر فرم
            $first_name = $username = $password = $phone = "";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ثبت تکنسین جدید</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<!-- FontAwesome for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');
  
  * {
    scroll-behavior: smooth;
  }
  
  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 25% 25%, rgba(139, 92, 246, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 75% 75%, rgba(59, 130, 246, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 50% 50%, rgba(16, 185, 129, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    min-height: 100vh;
    padding: 2rem;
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
    animation: float 18s infinite ease-in-out;
  }
  
  .shape:nth-child(1) {
    width: 120px;
    height: 120px;
    background: linear-gradient(45deg, rgba(139, 92, 246, 0.1), rgba(59, 130, 246, 0.1));
    top: 10%;
    left: 10%;
    animation-delay: 0s;
  }
  
  .shape:nth-child(2) {
    width: 80px;
    height: 80px;
    background: linear-gradient(45deg, rgba(16, 185, 129, 0.1), rgba(139, 92, 246, 0.1));
    top: 70%;
    right: 20%;
    animation-delay: 6s;
  }
  
  .shape:nth-child(3) {
    width: 100px;
    height: 100px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.1), rgba(16, 185, 129, 0.1));
    bottom: 15%;
    left: 40%;
    animation-delay: 12s;
  }
  
  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-30px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(20px) rotate(240deg) scale(0.9); }
  }
  
  /* کانتینر اصلی */
  .container {
    max-width: 520px;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    padding: 3rem 2.5rem;
    border-radius: 2rem;
    box-shadow: 
      0 20px 40px rgba(0, 0, 0, 0.1),
      0 8px 16px rgba(0, 0, 0, 0.06),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.4);
    position: relative;
    overflow: hidden;
    animation: slideUp 0.8s ease-out;
  }
  
  .container::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #8b5cf6, #3b82f6, #10b981, #8b5cf6);
    background-size: 200% 100%;
    animation: gradient-slide 3s ease infinite;
  }
  
  @keyframes gradient-slide {
    0% { background-position: 200% 0; }
    100% { background-position: -200% 0; }
  }
  
  @keyframes slideUp {
    from {
      opacity: 0;
      transform: translateY(50px) scale(0.95);
    }
    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }
  
  /* عنوان اصلی */
  h1 {
    font-size: 2rem;
    font-weight: 900;
    margin-bottom: 2rem;
    text-align: center;
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 50%, #10b981 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    position: relative;
  }
  
  h1::after {
    content: "👨‍🔧";
    position: absolute;
    right: -3rem;
    top: 50%;
    transform: translateY(-50%);
    font-size: 2.5rem;
    animation: bounce 2s infinite;
  }
  
  @keyframes bounce {
    0%, 20%, 60%, 100% {
      transform: translateY(-50%);
    }
    40% {
      transform: translateY(-70%);
    }
    80% {
      transform: translateY(-60%);
    }
  }
  
  /* لیبل‌ها */
  label {
    display: block;
    margin-bottom: 0.75rem;
    font-weight: 700;
    color: #374151;
    font-size: 1rem;
    position: relative;
  }
  
  label .required {
    color: #ef4444;
    font-weight: 900;
    margin-right: 0.25rem;
  }
  
  /* فیلدهای ورودی */
  .input-group {
    position: relative;
    margin-bottom: 1.5rem;
  }
  
  input[type="text"],
  input[type="password"] {
    width: 100%;
    padding: 1rem 1.25rem;
    border-radius: 1rem;
    border: 2px solid #e5e7eb;
    font-size: 1rem;
    outline: none;
    transition: 
      border-color 0.3s ease,
      box-shadow 0.3s ease,
      transform 0.2s ease;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
  }
  
  input[type="text"]:focus,
  input[type="password"]:focus {
    border-color: #8b5cf6;
    box-shadow: 
      0 0 0 4px rgba(139, 92, 246, 0.1),
      0 4px 12px rgba(139, 92, 246, 0.15);
    transform: translateY(-2px);
  }
  
  input[type="text"]:hover,
  input[type="password"]:hover {
    border-color: #c7d2fe;
    transform: translateY(-1px);
  }
  
  /* آیکون‌های داخل فیلدها */
  .input-group::before {
    content: "";
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    width: 20px;
    height: 20px;
    background-size: contain;
    opacity: 0.5;
    transition: opacity 0.3s ease;
    z-index: 1;
  }
  
  .input-group.name::before {
    content: "👤";
    font-size: 1.2rem;
  }
  
  .input-group.username::before {
    content: "🆔";
    font-size: 1.2rem;
  }
  
  .input-group.password::before {
    content: "🔒";
    font-size: 1.2rem;
  }
  
  .input-group.phone::before {
    content: "📱";
    font-size: 1.2rem;
  }
  
  .input-group:focus-within::before {
    opacity: 0.8;
    animation: pulse 1s infinite;
  }
  
  @keyframes pulse {
    0%, 100% { transform: translateY(-50%) scale(1); }
    50% { transform: translateY(-50%) scale(1.1); }
  }
  
  /* دکمه ثبت */
  button {
    width: 100%;
    padding: 1.25rem;
    border-radius: 1rem;
    border: none;
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 50%, #10b981 100%);
    background-size: 200% 200%;
    font-weight: 900;
    font-size: 1.2rem;
    color: white;
    cursor: pointer;
    transition: 
      transform 0.3s cubic-bezier(0.4, 0, 0.2, 1),
      box-shadow 0.3s ease,
      background-position 0.3s ease;
    box-shadow: 
      0 4px 12px rgba(139, 92, 246, 0.4),
      inset 0 1px 0 rgba(255, 255, 255, 0.3);
    position: relative;
    overflow: hidden;
    margin-top: 1rem;
  }
  
  button::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, 
      transparent, 
      rgba(255, 255, 255, 0.3), 
      transparent);
    transition: left 0.6s ease;
  }
  
  button:hover::before {
    left: 100%;
  }
  
  button:hover {
    transform: translateY(-3px);
    background-position: 100% 0;
    box-shadow: 
      0 8px 24px rgba(139, 92, 246, 0.5),
      inset 0 1px 0 rgba(255, 255, 255, 0.4);
  }
  
  button:active {
    transform: translateY(0);
  }
  
  /* پیام‌های خطا و موفقیت */
  .message {
    padding: 1.25rem 1.5rem;
    border-radius: 1rem;
    margin-bottom: 2rem;
    text-align: center;
    font-weight: 700;
    position: relative;
    animation: messageSlide 0.5s ease-out;
  }
  
  @keyframes messageSlide {
    from {
      opacity: 0;
      transform: translateX(-20px);
    }
    to {
      opacity: 1;
      transform: translateX(0);
    }
  }
  
  .error {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c;
    border: 1px solid #fca5a5;
    box-shadow: 0 4px 12px rgba(185, 28, 28, 0.2);
  }
  
  .error::before {
    content: "⚠️";
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    font-size: 1.5rem;
    animation: shake 0.5s ease-in-out;
  }
  
  @keyframes shake {
    0%, 100% { transform: translateY(-50%) translateX(0); }
    25% { transform: translateY(-50%) translateX(-5px); }
    75% { transform: translateY(-50%) translateX(5px); }
  }
  
  .success {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    border: 1px solid #6ee7b7;
    box-shadow: 0 4px 12px rgba(6, 95, 70, 0.2);
  }
  
  .success::before {
    content: "✅";
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    font-size: 1.5rem;
    animation: checkmark 0.6s ease-out;
  }
  
  @keyframes checkmark {
    0% { transform: translateY(-50%) scale(0) rotate(-180deg); }
    100% { transform: translateY(-50%) scale(1) rotate(0deg); }
  }
  
  /* لینک بازگشت */
  a.back-link {
    display: inline-flex;
    align-items: center;
    margin-top: 2rem;
    color: #8b5cf6;
    font-weight: 700;
    text-decoration: none;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    background: rgba(139, 92, 246, 0.1);
    border: 1px solid rgba(139, 92, 246, 0.2);
    transition: 
      background 0.3s ease,
      transform 0.2s ease,
      box-shadow 0.3s ease;
    gap: 0.5rem;
  }
  
  a.back-link:hover {
    background: rgba(139, 92, 246, 0.15);
    transform: translateX(-5px);
    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.2);
  }
  
  a.back-link::before {
    content: "←";
    font-size: 1.2rem;
    font-weight: 900;
    transition: transform 0.3s ease;
  }
  
  a.back-link:hover::before {
    transform: translateX(-3px);
  }
  
  /* انیمیشن loading برای دکمه */
  button.loading {
    pointer-events: none;
    opacity: 0.7;
  }
  
  button.loading::after {
    content: "";
    position: absolute;
    top: 50%;
    left: 50%;
    width: 20px;
    height: 20px;
    margin-top: -10px;
    margin-left: -10px;
    border: 2px solid rgba(255, 255, 255, 0.3);
    border-top: 2px solid white;
    border-radius: 50%;
    animation: spin 1s linear infinite;
  }
  
  @keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
  }
  
  /* ریسپانسیو */
  @media (max-width: 640px) {
    body {
      padding: 1rem;
    }
    
    .container {
      padding: 2rem 1.5rem;
    }
    
    h1 {
      font-size: 1.75rem;
    }
    
    h1::after {
      right: -2rem;
      font-size: 2rem;
    }
  }
  
  /* فوکوس و accessibility */
  input:focus-visible {
    outline: none;
  }
  
  button:focus-visible {
    outline: 3px solid #a855f7;
    outline-offset: 4px;
  }
  
  /* استایل placeholder */
  input::placeholder {
    color: #9ca3af;
    font-style: italic;
  }
  
  /* انیمیشن برای validation */
  .input-error {
    border-color: #ef4444 !important;
    animation: shake-input 0.4s ease-in-out;
  }
  
  @keyframes shake-input {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-5px); }
    75% { transform: translateX(5px); }
  }
  
  /* افکت ripple برای دکمه */
  button {
    position: relative;
    overflow: hidden;
  }
  
  .button-ripple {
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.5);
    transform: scale(0);
    animation: button-ripple-animation 0.6s linear;
    pointer-events: none;
  }
  
  @keyframes button-ripple-animation {
    to {
      transform: scale(4);
      opacity: 0;
    }
  }
  
  /* نمایش قدرت رمز عبور */
  .password-strength {
    height: 4px;
    background: #e5e7eb;
    border-radius: 2px;
    margin-bottom: 0.5rem;
    overflow: hidden;
  }
  
  .password-strength-bar {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg, #ef4444, #f59e0b, #10b981);
    transition: width 0.3s ease;
    border-radius: 2px;
  }
  
  /* متن راهنما */
  .helper-text {
    font-size: 0.875rem;
    color: #6b7280;
    margin-top: 0.25rem;
    transition: color 0.3s ease;
  }
  
  input:focus + .helper-text {
    color: #8b5cf6;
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
  <h1>ثبت تکنسین جدید</h1>
  
  <?php if ($error): ?>
    <div class="message error"><?= htmlspecialchars($error) ?></div>
  <?php elseif ($success): ?>
    <div class="message success"><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>
  
  <form method="POST" action="" id="registerForm" novalidate>
    <div class="input-group name">
      <label for="first_name">
        نام تکنسین 
        <span class="required">*</span>
      </label>
      <input 
        type="text" 
        id="first_name" 
        name="first_name" 
        required 
        value="<?= htmlspecialchars($first_name ?? '') ?>" 
        placeholder="نام کامل تکنسین را وارد کنید"
        autocomplete="name"
      />
      <div class="helper-text">نام کامل تکنسین را به فارسی وارد کنید</div>
    </div>
    
    <div class="input-group username">
      <label for="username">
        نام کاربری 
        <span class="required">*</span>
      </label>
      <input 
        type="text" 
        id="username" 
        name="username" 
        required 
        value="<?= htmlspecialchars($username ?? '') ?>" 
        placeholder="نام کاربری منحصر به فرد"
        autocomplete="username"
      />
      <div class="helper-text">فقط حروف انگلیسی، اعداد و _ مجاز است</div>
    </div>
    
    <div class="input-group password">
      <label for="password">
        رمز عبور 
        <span class="required">*</span>
      </label>
      <div class="password-strength">
        <div class="password-strength-bar" id="strengthBar"></div>
      </div>
      <input 
        type="password" 
        id="password" 
        name="password" 
        required 
        placeholder="رمز عبور قوی وارد کنید"
        autocomplete="new-password"
      />
      <div class="helper-text" id="passwordHelper">حداقل 6 کاراکتر، ترکیب حروف و اعداد</div>
    </div>
    
    <div class="input-group phone">
      <label for="phone">شماره تماس (اختیاری)</label>
      <input 
        type="text" 
        id="phone" 
        name="phone" 
        value="<?= htmlspecialchars($phone ?? '') ?>" 
        placeholder="09123456789"
        pattern="09[0-9]{9}"
        autocomplete="tel"
      />
      <div class="helper-text">شماره موبایل معتبر (اختیاری)</div>
    </div>
    
    <button type="submit" id="submitBtn">
      <i class="fas fa-user-plus" style="margin-left: 0.5rem;"></i>
      ثبت تکنسین جدید
    </button>
  </form>
  
  <a href="admin_dashboard.php" class="back-link">
    بازگشت به داشبورد مدیر
  </a>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const form = document.getElementById('registerForm');
  const submitBtn = document.getElementById('submitBtn');
  const passwordInput = document.getElementById('password');
  const strengthBar = document.getElementById('strengthBar');
  const passwordHelper = document.getElementById('passwordHelper');
  
  // بررسی قدرت رمز عبور
  passwordInput.addEventListener('input', function() {
    const password = this.value;
    let strength = 0;
    
    if (password.length >= 6) strength += 25;
    if (password.match(/[a-z]/)) strength += 25;
    if (password.match(/[A-Z]/)) strength += 25;
    if (password.match(/[0-9]/)) strength += 25;
    
    strengthBar.style.width = strength + '%';
    
    if (strength < 50) {
      passwordHelper.textContent = 'رمز عبور ضعیف - حداقل 6 کاراکتر';
      passwordHelper.style.color = '#ef4444';
    } else if (strength < 75) {
      passwordHelper.textContent = 'رمز عبور متوسط - اضافه کردن حروف بزرگ بهتر است';
      passwordHelper.style.color = '#f59e0b';
    } else {
      passwordHelper.textContent = 'رمز عبور قوی - عالی!';
      passwordHelper.style.color = '#10b981';
    }
  });
  
  // افکت ریپل برای دکمه
  submitBtn.addEventListener('click', function(e) {
    const ripple = document.createElement('span');
    const rect = this.getBoundingClientRect();
    const size = Math.max(rect.width, rect.height);
    const x = e.clientX - rect.left - size / 2;
    const y = e.clientY - rect.top - size / 2;
    
    ripple.style.width = ripple.style.height = size + 'px';
    ripple.style.left = x + 'px';
    ripple.style.top = y + 'px';
    ripple.classList.add('button-ripple');
    
    this.appendChild(ripple);
    
    setTimeout(() => {
      ripple.remove();
    }, 600);
  });
  
  // Validation در real-time
  const inputs = form.querySelectorAll('input[required]');
  inputs.forEach(input => {
    input.addEventListener('blur', function() {
      if (this.value.trim() === '') {
        this.classList.add('input-error');
        setTimeout(() => {
          this.classList.remove('input-error');
        }, 400);
      }
    });
    
    input.addEventListener('input', function() {
      this.classList.remove('input-error');
    });
  });
  
  // Loading state برای فرم
  form.addEventListener('submit', function() {
    submitBtn.classList.add('loading');
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin" style="margin-left: 0.5rem;"></i>در حال ثبت...';
    
    // اگر خطایی باشد، loading را متوقف کن
    setTimeout(() => {
      if (document.querySelector('.message.error')) {
        submitBtn.classList.remove('loading');
        submitBtn.innerHTML = '<i class="fas fa-user-plus" style="margin-left: 0.5rem;"></i>ثبت تکنسین جدید';
      }
    }, 1000);
  });
  
  // انیمیشن بارگذاری صفحه
  window.addEventListener('load', function() {
    document.body.style.opacity = '0';
    document.body.style.transition = 'opacity 0.5s ease';
    
    setTimeout(() => {
      document.body.style.opacity = '1';
    }, 100);
  });
  
  // تأیید شماره تلفن
  const phoneInput = document.getElementById('phone');
  phoneInput.addEventListener('input', function() {
    let value = this.value.replace(/\D/g, '');
    if (value.length > 11) {
      value = value.slice(0, 11);
    }
    if (value.length > 0 && !value.startsWith('09')) {
      if (value.startsWith('9')) {
        value = '0' + value;
      }
    }
    this.value = value;
  });
});

// کیبورد shortcuts
document.addEventListener('keydown', function(e) {
  // Ctrl + Enter برای submit
  if (e.ctrlKey && e.key === 'Enter') {
    e.preventDefault();
    document.getElementById('submitBtn').click();
  }
  
  // Escape برای بازگشت
  if (e.key === 'Escape') {
    window.location.href = 'admin_dashboard.php';
  }
});
</script>
</body>
</html>