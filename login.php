<?php
// login.php
session_start();
require "config.php";

$error = "";

// اگر کوکی‌ها وجود داشتند، مقداردهی اولیه متغیرها
$cookie_username = $_COOKIE['username'] ?? '';
$cookie_password = $_COOKIE['password'] ?? '';
$cookie_role = $_COOKIE['role'] ?? '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST["username"]);
    $password = $_POST["password"];
    $role = $_POST["role"] ?? '';

    if (empty($username) || empty($password) || empty($role)) {
        $error = "لطفا همه فیلدها را پر کنید.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role = ?");
        $stmt->execute([$username, $role]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user["password"])) {
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["username"] = $user["username"];
            $_SESSION["role"] = $user["role"];
            $_SESSION["first_name"] = $user["first_name"];

            // اگر گزینه "مرا به خاطر بسپار" انتخاب شده بود، کوکی‌ها را تنظیم کن
            if (!empty($_POST['remember'])) {
                setcookie('username', $username, time() + 60*60*24*30, "/"); // 30 روز
                setcookie('password', $password, time() + 60*60*24*30, "/"); // 30 روز
                setcookie('role', $role, time() + 60*60*24*30, "/"); // 30 روز
            } else {
                // حذف کوکی‌ها اگر تیک نخورده بود
                setcookie('username', '', time() - 3600, "/");
                setcookie('password', '', time() - 3600, "/");
                setcookie('role', '', time() - 3600, "/");
            }

            if ($user["role"] == "admin") {
                header("Location: admin_dashboard.php");
                exit;
            } elseif ($user["role"] == "technician") {
                header("Location: technician_dashboard.php");
                exit;
            }
        } else {
            $error = "نام کاربری، رمز عبور یا نقش اشتباه است.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ورود به سیستم حسابداری فروشگاه اکسیژن</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<!-- FontAwesome for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap');

  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }

  body {
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0d1b2a 100%);
    min-height: 100vh;
    font-family: 'Vazirmatn', sans-serif;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 1rem;
    color: #e0e7ff;
    position: relative;
    overflow: hidden;
  }

  /* Animated background elements */
  .float-shapes {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    z-index: 0;
  }
  
  .shape {
    position: absolute;
    border-radius: 50%;
    opacity: 0.08;
    filter: blur(40px);
  }
  
  .shape1 {
    width: 300px;
    height: 300px;
    background: linear-gradient(135deg, #8b5cf6, #a78bfa);
    top: -50px;
    left: -100px;
    animation: float 25s ease-in-out infinite;
  }
  
  .shape2 {
    width: 250px;
    height: 250px;
    background: linear-gradient(135deg, #3b82f6, #60a5fa);
    bottom: -75px;
    right: -50px;
    animation: float 30s ease-in-out infinite reverse;
    animation-delay: 5s;
  }
  
  .shape3 {
    width: 200px;
    height: 200px;
    background: linear-gradient(135deg, #10b981, #34d399);
    top: 50%;
    right: 10%;
    animation: float 28s ease-in-out infinite;
    animation-delay: 10s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0) translateX(0) scale(1); }
    50% { transform: translateY(-40px) translateX(30px) scale(1.1); }
  }

  @keyframes slideInDown {
    from {
      opacity: 0;
      transform: translateY(-60px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  @keyframes slideInUp {
    from {
      opacity: 0;
      transform: translateY(60px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  @keyframes scaleIn {
    from {
      opacity: 0;
      transform: scale(0.9);
    }
    to {
      opacity: 1;
      transform: scale(1);
    }
  }

  main {
    position: relative;
    z-index: 10;
  }

  .login-container {
    background: rgba(15, 23, 42, 0.85);
    backdrop-filter: blur(30px);
    border: 1px solid rgba(148, 163, 184, 0.15);
    border-radius: 2rem;
    box-shadow: 0 25px 50px rgba(0, 0, 0, 0.5), 
                0 0 100px rgba(99, 102, 241, 0.1);
    width: 480px;
    max-width: 100%;
    padding: 3.5rem;
    color: #e0e7ff;
    position: relative;
    animation: slideInUp 0.9s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
  }

  .login-header {
    text-align: center;
    margin-bottom: 3rem;
    animation: slideInDown 0.9s ease 0.1s forwards;
    opacity: 0;
  }

  .logo-icon {
    width: 80px;
    height: 80px;
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 50%, #10b981 100%);
    border-radius: 1.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1.5rem;
    font-size: 2.5rem;
    color: white;
    box-shadow: 0 10px 30px rgba(99, 102, 241, 0.4);
    animation: scaleIn 0.8s cubic-bezier(0.34, 1.56, 0.64, 1) 0.2s backwards;
  }

  h1 {
    font-weight: 900;
    font-size: 2rem;
    margin-bottom: 0.5rem;
    background: linear-gradient(135deg, #a78bfa 0%, #60a5fa 50%, #34d399 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    text-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
  }

  .subtitle {
    color: #cbd5e1;
    font-size: 0.95rem;
    font-weight: 500;
    user-select: none;
  }

  .form-group {
    margin-bottom: 1.75rem;
    animation: slideInUp 0.8s ease backwards;
  }

  .form-group:nth-child(1) { animation-delay: 0.25s; }
  .form-group:nth-child(2) { animation-delay: 0.35s; }
  .form-group:nth-child(3) { animation-delay: 0.45s; }
  .form-group:nth-child(4) { animation-delay: 0.55s; }

  label {
    display: block;
    margin-bottom: 0.75rem;
    font-weight: 700;
    color: #cbd5e1;
    font-size: 0.95rem;
    text-transform: capitalize;
    letter-spacing: 0.5px;
  }

  .input-wrapper {
    position: relative;
  }

  .input-icon {
    position: absolute;
    left: 1.25rem;
    top: 50%;
    transform: translateY(-50%);
    color: #a78bfa;
    font-size: 1rem;
    pointer-events: none;
    transition: color 0.3s ease;
  }

  input[type="text"],
  input[type="password"],
  select {
    width: 100%;
    padding: 1rem 1.25rem 1rem 3rem;
    border-radius: 1.25rem;
    border: 2px solid rgba(148, 163, 184, 0.2);
    font-size: 1rem;
    outline: none;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    background: rgba(255, 255, 255, 0.08);
    color: #e0e7ff;
    box-shadow: inset 0 0 10px rgba(0, 0, 0, 0.2);
    font-family: 'Vazirmatn', sans-serif;
  }

  input[type="text"]::placeholder,
  input[type="password"]::placeholder {
    color: rgba(226, 232, 240, 0.5);
  }

  input[type="text"]:focus,
  input[type="password"]:focus,
  select:focus {
    border-color: #a78bfa;
    background: rgba(255, 255, 255, 0.12);
    box-shadow: 0 0 20px 2px rgba(167, 139, 250, 0.3), 
                inset 0 0 10px rgba(0, 0, 0, 0.2);
    transform: translateY(-2px);
  }

  input[type="text"]:focus ~ .input-icon,
  input[type="password"]:focus ~ .input-icon {
    color: #60a5fa;
  }

  select {
    cursor: pointer;
    appearance: none;
    padding-left: 1.25rem;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23a78bfa' d='M6 9L1 4h10z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: left 1.25rem center;
    padding-left: 3rem;
  }

  .remember-container {
    display: flex;
    align-items: center;
    margin-bottom: 2rem;
    gap: 0.75rem;
    color: #cbd5e1;
    font-weight: 600;
    user-select: none;
    animation: slideInUp 0.8s ease 0.6s backwards;
  }

  .remember-container input[type="checkbox"] {
    width: 1.3rem;
    height: 1.3rem;
    cursor: pointer;
    accent-color: #a78bfa;
    transition: transform 0.2s ease;
  }

  .remember-container input[type="checkbox"]:hover {
    transform: scale(1.15);
  }

  .remember-container label {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 600;
  }

  button {
    width: 100%;
    padding: 1.1rem;
    border-radius: 1.25rem;
    border: none;
    background: linear-gradient(135deg, #8b5cf6 0%, #3b82f6 50%, #10b981 100%);
    font-weight: 900;
    font-size: 1.1rem;
    cursor: pointer;
    color: white;
    box-shadow: 0 8px 25px rgba(59, 130, 246, 0.4);
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    background-size: 200% 100%;
    position: relative;
    overflow: hidden;
    letter-spacing: 0.5px;
    animation: slideInUp 0.8s ease 0.65s backwards;
  }

  button::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
    transition: left 0.7s ease;
    border-radius: 1.25rem;
  }

  button:hover::before {
    left: 100%;
  }

  button:hover {
    background-position: 100% 0;
    box-shadow: 0 12px 35px rgba(16, 185, 129, 0.5);
    transform: translateY(-4px);
  }

  button:active {
    transform: translateY(-1px);
    box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);
  }

  .error-message {
    background: rgba(248, 113, 113, 0.15);
    border: 1.5px solid rgba(248, 113, 113, 0.5);
    padding: 1.25rem 1.5rem;
    border-radius: 1.25rem;
    margin-bottom: 1.75rem;
    text-align: center;
    font-weight: 700;
    color: #fca5a5;
    box-shadow: 0 4px 20px rgba(239, 68, 68, 0.15);
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    animation: slideInDown 0.5s ease;
  }

  .error-message i {
    font-size: 1.25rem;
  }

  /* Accessibility */
  input:focus-visible,
  select:focus-visible,
  button:focus-visible {
    outline: 3px solid #a78bfa;
    outline-offset: 2px;
  }

  /* Responsive */
  @media (max-width: 480px) {
    .login-container {
      padding: 2.5rem 1.75rem;
      width: 100%;
      border-radius: 1.5rem;
    }
    h1 {
      font-size: 1.75rem;
    }
    .logo-icon {
      width: 70px;
      height: 70px;
      font-size: 2rem;
    }
    input[type="text"],
    input[type="password"],
    select {
      padding: 0.9rem 1.1rem 0.9rem 2.8rem;
    }
  }
</style>
</head>
<body>
  <div class="float-shapes" aria-hidden="true">
    <div class="shape shape1"></div>
    <div class="shape shape2"></div>
    <div class="shape shape3"></div>
  </div>

  <main class="login-container" role="main" aria-label="فرم ورود به سیستم">
    <div class="login-header">
      <div class="logo-icon">
        <i class="fas fa-lock"></i>
      </div>
      <h1>ورود به سیستم</h1>
      <p class="subtitle">سیستم حسابداری فروشگاه اکسیژن</p>
    </div>

    <?php if ($error): ?>
      <div class="error-message" role="alert" aria-live="assertive">
        <i class="fas fa-exclamation-circle"></i>
        <span><?= htmlspecialchars($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="POST" action="" novalidate>
      <div class="form-group">
        <label for="username">نام کاربری</label>
        <div class="input-wrapper">
          <input 
            type="text" 
            id="username" 
            name="username" 
            required 
            autocomplete="username" 
            placeholder="نام کاربری خود را وارد کنید" 
            aria-required="true"
            value="<?= htmlspecialchars($cookie_username) ?>"
          />
          <i class="fas fa-user input-icon"></i>
        </div>
      </div>

      <div class="form-group">
        <label for="password">رمز عبور</label>
        <div class="input-wrapper">
          <input 
            type="password" 
            id="password" 
            name="password" 
            required 
            autocomplete="current-password" 
            placeholder="رمز عبور خود را وارد کنید" 
            aria-required="true"
            value="<?= htmlspecialchars($cookie_password) ?>"
          />
          <i class="fas fa-key input-icon"></i>
        </div>
      </div>

      <div class="form-group">
        <label for="role">نقش کاربری</label>
        <div class="input-wrapper">
          <select 
            id="role" 
            name="role" 
            required 
            aria-required="true" 
            aria-describedby="roleHelp"
          >
            <option value="" disabled <?= $cookie_role === '' ? 'selected' : '' ?>>نقش خود را انتخاب کنید</option>
            <option value="admin" <?= $cookie_role === 'admin' ? 'selected' : '' ?>>مدیر</option>
            <option value="technician" <?= $cookie_role === 'technician' ? 'selected' : '' ?>>تکنسین</option>
          </select>
          <i class="fas fa-shield-alt input-icon"></i>
        </div>
        <div id="roleHelp" class="sr-only">انتخاب نقش کاربری برای ورود</div>
      </div>

      <div class="form-group remember-container">
        <input type="checkbox" id="remember" name="remember" <?= ($cookie_username && $cookie_password && $cookie_role) ? 'checked' : '' ?> />
        <label for="remember">مرا به خاطر بسپار</label>
      </div>

      <button type="submit" aria-label="ورود به سیستم">
        <i class="fas fa-sign-in-alt" style="margin-left: 0.5rem;"></i> ورود
      </button>
    </form>
  </main>
</body>
</html>