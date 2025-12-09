<?php
// login_debug.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require "config.php";

$error = "";
$debug_info = [];

// ✅ اگر کاربر قبلاً لاگین کرده و سشن فعال است، مستقیم به داشبورد هدایت شود
if (isset($_SESSION["user_id"]) && isset($_SESSION["role"])) {
    $debug_info[] = "سشن فعال است - هدایت به داشبورد";
    if ($_SESSION["role"] == "admin") {
        header("Location: admin_dashboard.php");
        exit;
    } elseif ($_SESSION["role"] == "technician") {
        header("Location: technician_dashboard.php");
        exit;
    }
}

// ✅ اگر کوکی "مرا به خاطر بسپار" فعال است، خودکار لاگین کند
if (isset($_COOKIE['username']) && isset($_COOKIE['password']) && isset($_COOKIE['role'])) {
    $cookie_username = $_COOKIE['username'];
    $cookie_password = $_COOKIE['password'];
    $cookie_role = $_COOKIE['role'];
    
    $debug_info[] = "کوکی پیدا شد: $cookie_username - $cookie_role";
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role = ?");
    $stmt->execute([$cookie_username, $cookie_role]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && password_verify($cookie_password, $user["password"])) {
        $debug_info[] = "ورود خودکار با کوکی موفق";
        $_SESSION["user_id"] = $user["id"];
        $_SESSION["username"] = $user["username"];
        $_SESSION["role"] = $user["role"];
        $_SESSION["first_name"] = $user["first_name"];
        
        if ($user["role"] == "admin") {
            header("Location: admin_dashboard.php");
            exit;
        } elseif ($user["role"] == "technician") {
            header("Location: technician_dashboard.php");
            exit;
        }
    } else {
        $debug_info[] = "کوکی نامعتبر - حذف شد";
        setcookie('username', '', time() - 3600, "/");
        setcookie('password', '', time() - 3600, "/");
        setcookie('role', '', time() - 3600, "/");
    }
}

$cookie_username = $_COOKIE['username'] ?? '';
$cookie_password = $_COOKIE['password'] ?? '';
$cookie_role = $_COOKIE['role'] ?? '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $debug_info[] = "فرم ارسال شد";
    
    $username = trim($_POST["username"]);
    $password = $_POST["password"];
    $role = $_POST["role"] ?? '';

    $debug_info[] = "Username: $username, Role: $role";

    if (empty($username) || empty($password) || empty($role)) {
        $error = "لطفا همه فیلدها را پر کنید.";
        $debug_info[] = "خطا: فیلدهای خالی";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role = ?");
        $stmt->execute([$username, $role]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $debug_info[] = "کاربر پیدا شد: " . $user['username'];
        } else {
            $debug_info[] = "کاربر پیدا نشد!";
        }

        if ($user && password_verify($password, $user["password"])) {
            $debug_info[] = "رمز عبور صحیح است";
            
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["username"] = $user["username"];
            $_SESSION["role"] = $user["role"];
            $_SESSION["first_name"] = $user["first_name"];

            $debug_info[] = "سشن تنظیم شد: " . print_r($_SESSION, true);

            if (!empty($_POST['remember'])) {
                $debug_info[] = "تیک 'مرا به خاطر بسپار' فعال است";
                setcookie('username', $username, time() + 60*60*24*365*10, "/");
                setcookie('password', $password, time() + 60*60*24*365*10, "/");
                setcookie('role', $role, time() + 60*60*24*365*10, "/");
            } else {
                $debug_info[] = "کوکی‌ها حذف شدند";
                setcookie('username', '', time() - 3600, "/");
                setcookie('password', '', time() - 3600, "/");
                setcookie('role', '', time() - 3600, "/");
            }

            if ($user["role"] == "admin") {
                $debug_info[] = "تلاش برای هدایت به admin_dashboard.php";
                
                // بررسی وجود فایل
                if (file_exists("admin_dashboard.php")) {
                    $debug_info[] = "✅ فایل admin_dashboard.php موجود است";
                } else {
                    $debug_info[] = "❌ فایل admin_dashboard.php وجود ندارد!";
                }
                
                header("Location: admin_dashboard.php");
                exit;
            } elseif ($user["role"] == "technician") {
                $debug_info[] = "تلاش برای هدایت به technician_dashboard.php";
                
                if (file_exists("technician_dashboard.php")) {
                    $debug_info[] = "✅ فایل technician_dashboard.php موجود است";
                } else {
                    $debug_info[] = "❌ فایل technician_dashboard.php وجود ندارد!";
                }
                
                header("Location: technician_dashboard.php");
                exit;
            }
        } else {
            $error = "نام کاربری، رمز عبور یا نقش اشتباه است.";
            $debug_info[] = "خطا: اطلاعات ورود اشتباه";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>تست لاگین - دیباگ</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
</head>
<body class="bg-gray-100 p-8">
  <div class="max-w-4xl mx-auto">
    
    <!-- اطلاعات دیباگ -->
    <?php if (!empty($debug_info)): ?>
    <div class="bg-yellow-100 border-l-4 border-yellow-500 p-4 mb-6">
      <h2 class="text-xl font-bold mb-2">🔍 اطلاعات دیباگ:</h2>
      <ul class="list-disc list-inside space-y-1">
        <?php foreach ($debug_info as $info): ?>
          <li class="text-sm"><?= htmlspecialchars($info) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <!-- فرم لاگین -->
    <div class="bg-white rounded-lg shadow-lg p-8">
      <h1 class="text-3xl font-bold text-center mb-6">تست ورود به سیستم</h1>
      
      <?php if ($error): ?>
        <div class="bg-red-100 border-l-4 border-red-500 p-4 mb-4">
          <p class="text-red-700"><?= htmlspecialchars($error) ?></p>
        </div>
      <?php endif; ?>
      
      <form method="POST" action="">
        <div class="mb-4">
          <label class="block mb-2 font-bold">نام کاربری</label>
          <input 
            type="text" 
            name="username" 
            class="w-full p-3 border rounded"
            value="<?= htmlspecialchars($cookie_username) ?>"
          />
        </div>

        <div class="mb-4">
          <label class="block mb-2 font-bold">رمز عبور</label>
          <input 
            type="password" 
            name="password" 
            class="w-full p-3 border rounded"
            value="<?= htmlspecialchars($cookie_password) ?>"
          />
        </div>

        <div class="mb-4">
          <label class="block mb-2 font-bold">نقش کاربری</label>
          <select name="role" class="w-full p-3 border rounded">
            <option value="">انتخاب کنید</option>
            <option value="admin" <?= $cookie_role === 'admin' ? 'selected' : '' ?>>مدیر</option>
            <option value="technician" <?= $cookie_role === 'technician' ? 'selected' : '' ?>>تکنسین</option>
          </select>
        </div>

        <div class="mb-4">
          <label class="flex items-center">
            <input type="checkbox" name="remember" class="ml-2" <?= ($cookie_username && $cookie_password && $cookie_role) ? 'checked' : '' ?> />
            <span>مرا به خاطر بسپار</span>
          </label>
        </div>

        <button type="submit" class="w-full bg-blue-600 text-white py-3 rounded font-bold hover:bg-blue-700">
          ورود
        </button>
      </form>
    </div>
  </div>
</body>
</html>