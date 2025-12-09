<?php
require "config.php";

$adminUsername = "admin";
$adminPassword = password_hash("admin123", PASSWORD_DEFAULT);

$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$adminUsername]);
if ($stmt->rowCount() == 0) {
    $stmt = $pdo->prepare("INSERT INTO users (username, password, first_name, last_name, phone, role) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$adminUsername, $adminPassword, "مدیر", "سیستم", "09120000000", "admin"]);
    echo "ادمین نمونه ایجاد شد.";
} else {
    echo "ادمین نمونه قبلا وجود دارد.";
}
?>