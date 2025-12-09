<?php
$host = "localhost";
$dbname = "lntghmma_alireza";
$user = "lntghmma_alireza";
$pass = "ALireza12380@@"; // پسورد دیتابیس خود را وارد کنید

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("خطا در اتصال به دیتابیس: " . $e->getMessage());
}
?>
