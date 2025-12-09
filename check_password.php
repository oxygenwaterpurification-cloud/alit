<?php
// check_password.php
require "config.php";

$username = "admin";
$password_input = "admin123"; // رمزی که می‌خوای وارد کنی

// پیدا کردن کاربر
$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user) {
    echo "<h2>اطلاعات کاربر admin:</h2>";
    echo "نام کاربری: " . $user['username'] . "<br>";
    echo "نقش: " . $user['role'] . "<br>";
    echo "رمز در دیتابیس: " . $user['password'] . "<br>";
    echo "طول رمز: " . strlen($user['password']) . "<br><br>";
    
    echo "<h3>تست رمز عبور:</h3>";
    
    // تست 1: password_verify
    if (password_verify($password_input, $user['password'])) {
        echo "✅ password_verify موفق<br>";
    } else {
        echo "❌ password_verify ناموفق<br>";
    }
    
    // تست 2: مقایسه مستقیم
    if ($user['password'] === $password_input) {
        echo "✅ رمز به صورت plain text ذخیره شده<br>";
    } else {
        echo "❌ رمز hash شده یا متفاوت است<br>";
    }
    
    // تست 3: آیا رمز hash شده است؟
    if (password_get_info($user['password'])['algo'] !== null) {
        echo "✅ رمز به صورت hash ذخیره شده<br>";
    } else {
        echo "❌ رمز به صورت plain text است<br>";
    }
    
    echo "<br><h3>راه حل:</h3>";
    echo "اگر رمز plain text است، این کوئری رو اجرا کن:<br>";
    echo "<code style='background:#f0f0f0; padding:10px; display:block; margin-top:10px;'>";
    $new_hash = password_hash($password_input, PASSWORD_DEFAULT);
    echo "UPDATE users SET password = '$new_hash' WHERE username = 'admin';";
    echo "</code>";
    
} else {
    echo "❌ کاربر admin پیدا نشد!";
}
?>