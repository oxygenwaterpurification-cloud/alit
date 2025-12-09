<?php
/**
 * فایل دانلود بکاپ - نسخه اصلاح شده
 * فقط برای مدیران (Admin)
 */

session_start();

// ============================================
// بررسی امنیتی: فقط مدیران مجاز هستند
// ============================================
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    die('دسترسی غیرمجاز! فقط مدیران مجاز به دانلود بکاپ هستند.');
}

$backup_dir = __DIR__ . '/temp_backup/';
$filename = isset($_GET['file']) ? basename($_GET['file']) : '';
$file_path = $backup_dir . $filename;

// بررسی Session برای جلوگیری از دانلود مکرر
if (!isset($_SESSION['backup_ready']) || $_SESSION['backup_file'] !== $filename) {
    die('دسترسی غیرمجاز! جلسه نامعتبر است.');
}

if (file_exists($file_path) && pathinfo($filename, PATHINFO_EXTENSION) === 'zip') {
    // حذف flag از session
    unset($_SESSION['backup_ready']);
    unset($_SESSION['backup_file']);
    
    // تنظیم هدرها
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($file_path));
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: public');
    
    // ارسال فایل
    readfile($file_path);
    
    // پاک کردن فایل بعد از دانلود
    unlink($file_path);
    
    // پاک کردن پوشه اگر خالی است
    if (is_dir($backup_dir) && count(scandir($backup_dir)) == 2) {
        rmdir($backup_dir);
    }
} else {
    die('فایل یافت نشد!');
}

exit();
?>