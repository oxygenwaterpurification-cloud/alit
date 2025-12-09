<?php
/**
 * فایل خروج از سیستم - نسخه اصلاح شده
 * بکاپ فقط برای مدیران (Admin)
 */

session_start();

// بررسی: اگر از backup_and_logout آمده‌ایم یا پارامتر direct داریم
if (isset($_GET['from_backup']) || isset($_GET['direct'])) {
    // پاک کردن کامل session
    $_SESSION = array();
    
    // حذف کوکی session
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time()-3600, '/');
    }
    
    // نابودی session
    session_destroy();
    
    // ریدایرکت به صفحه لاگین
    header("Location: login.php");
    exit();
}

// بررسی نقش کاربر
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    // اگر کاربر Admin است، به صفحه بکاپ هدایت شود
    header("Location: backup_and_logout.php");
    exit();
} else {
    // اگر کاربر عادی (تکنسین یا ...) است، مستقیماً logout شود
    $_SESSION = array();
    
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time()-3600, '/');
    }
    
    session_destroy();
    
    header("Location: login.php");
    exit();
}
?>