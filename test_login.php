<?php
// test_login.php - فایل تست ساده
session_start();
require "config.php";

echo "<h2>تست اتصال به دیتابیس</h2>";

// تست 1: اتصال به دیتابیس
try {
    $stmt = $pdo->query("SELECT 1");
    echo "✅ اتصال به دیتابیس موفق<br><br>";
} catch (Exception $e) {
    echo "❌ خطا در اتصال: " . $e->getMessage() . "<br><br>";
    exit;
}

// تست 2: لیست کاربران
echo "<h3>کاربران موجود:</h3>";
$stmt = $pdo->query("SELECT id, username, role FROM users");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($users) == 0) {
    echo "❌ هیچ کاربری در دیتابیس وجود ندارد!<br>";
} else {
    echo "<table border='1' style='direction: ltr;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Role</th></tr>";
    foreach ($users as $user) {
        echo "<tr>";
        echo "<td>" . $user['id'] . "</td>";
        echo "<td>" . $user['username'] . "</td>";
        echo "<td>" . $user['role'] . "</td>";
        echo "</tr>";
    }
    echo "</table><br>";
}

// تست 3: ساخت یک کاربر تست
echo "<h3>ساخت کاربر تست:</h3>";
$test_username = "testadmin";
$test_password = "123456";
$test_role = "admin";
$test_hash = password_hash($test_password, PASSWORD_DEFAULT);

// حذف اگر قبلا وجود داشت
$stmt = $pdo->prepare("DELETE FROM users WHERE username = ?");
$stmt->execute([$test_username]);

// ساخت کاربر جدید
$stmt = $pdo->prepare("INSERT INTO users (username, password, role, first_name) VALUES (?, ?, ?, ?)");
$stmt->execute([$test_username, $test_hash, $test_role, "تست"]);

echo "✅ کاربر تست ساخته شد:<br>";
echo "نام کاربری: <strong>testadmin</strong><br>";
echo "رمز عبور: <strong>123456</strong><br>";
echo "نقش: <strong>admin</strong><br><br>";

// تست 4: تست لاگین
echo "<h3>تست لاگین:</h3>";
$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role = ?");
$stmt->execute([$test_username, $test_role]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user) {
    echo "✅ کاربر پیدا شد<br>";
    echo "Hash در DB: " . $user['password'] . "<br>";
    
    if (password_verify($test_password, $user['password'])) {
        echo "✅ رمز عبور صحیح است<br>";
        echo "✅ لاگین موفق!<br><br>";
    } else {
        echo "❌ رمز عبور اشتباه است<br><br>";
    }
} else {
    echo "❌ کاربر پیدا نشد<br><br>";
}

echo "<hr>";
echo "<a href='login.php' style='display:inline-block; padding:10px 20px; background:#3b82f6; color:white; text-decoration:none; border-radius:5px;'>برو به صفحه لاگین</a>";
?>