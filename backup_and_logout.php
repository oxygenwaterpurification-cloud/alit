<?php
/**
 * فایل بکاپ کامل و خروج از سیستم - نسخه اصلاح شده
 * فقط برای مدیران (Admin)
 */

session_start();

// ============================================
// بررسی امنیتی: فقط مدیران مجاز هستند
// ============================================
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    // کاربر غیرمجاز - هدایت به logout مستقیم
    header("Location: logout.php?direct=1");
    exit();
}

error_reporting(0);
ini_set('display_errors', 0);
set_time_limit(600);
ini_set('memory_limit', '512M');

require_once 'config.php';

$backup_dir = __DIR__ . '/temp_backup/';
$backup_filename = 'backup_' . date('Y-m-d_H-i-s') . '.zip';
$backup_path = $backup_dir . $backup_filename;

if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

try {
    if (ob_get_level()) ob_end_clean();
    
    // ============================================
    // 1. بکاپ دیتابیس
    // ============================================
    
    $sql_file = $backup_dir . 'database_backup.sql';
    $sql_content = "-- بکاپ دیتابیس\n";
    $sql_content .= "-- تاریخ: " . date('Y-m-d H:i:s') . "\n\n";
    $sql_content .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
    $sql_content .= "SET time_zone = \"+00:00\";\n\n";
    
    // دریافت لیست تمام جداول
    $tables = [];
    $result = $pdo->query("SHOW TABLES");
    while ($row = $result->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }
    
    // بکاپ هر جدول
    foreach ($tables as $table) {
        $sql_content .= "\n\n-- ========================================\n";
        $sql_content .= "-- ساختار جدول: $table\n";
        $sql_content .= "-- ========================================\n";
        $sql_content .= "DROP TABLE IF EXISTS `$table`;\n";
        
        $create_table_result = $pdo->query("SHOW CREATE TABLE `$table`");
        $create_table = $create_table_result->fetch(PDO::FETCH_ASSOC);
        
        if (isset($create_table['Create Table'])) {
            $sql_content .= $create_table['Create Table'] . ";\n\n";
        } else {
            $values = array_values($create_table);
            if (isset($values[1])) {
                $sql_content .= $values[1] . ";\n\n";
            }
        }
        
        $sql_content .= "-- داده‌های جدول: $table\n";
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        
        if (count($rows) > 0) {
            foreach ($rows as $row) {
                $columns = array_keys($row);
                $values = array_map(function($value) use ($pdo) {
                    return $value === null ? 'NULL' : $pdo->quote($value);
                }, array_values($row));
                
                $sql_content .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', $values) . ");\n";
            }
        } else {
            $sql_content .= "-- جدول خالی است\n";
        }
        
        $sql_content .= "\n";
    }
    
    file_put_contents($sql_file, $sql_content);
    
    // ============================================
    // 2. ایجاد فایل ZIP
    // ============================================
    
    $zip = new ZipArchive();
    if ($zip->open($backup_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        throw new Exception("خطا در ایجاد فایل ZIP");
    }
    
    $zip->addFile($sql_file, 'database_backup.sql');
    
    function addFilesToZip($zip, $dir, $base_dir) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $file_path = $file->getRealPath();
                $relative_path = substr($file_path, strlen($base_dir) + 1);
                
                if (strpos($relative_path, 'temp_backup') === false) {
                    $zip->addFile($file_path, 'website_files/' . $relative_path);
                }
            }
        }
    }
    
    addFilesToZip($zip, __DIR__, __DIR__);
    $zip->close();
    
    if (file_exists($sql_file)) {
        unlink($sql_file);
    }
    
    // ============================================
    // 3. ذخیره نام فایل در Session
    // ============================================
    
    $_SESSION['backup_ready'] = true;
    $_SESSION['backup_file'] = $backup_filename;
    
    // ============================================
    // 4. صفحه دانلود با Iframe
    // ============================================
    
    if (file_exists($backup_path)) {
        ?>
        <!DOCTYPE html>
        <html dir="rtl" lang="fa">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>در حال بکاپ‌گیری...</title>
            <style>
                body {
                    font-family: Tahoma, Arial, sans-serif;
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    height: 100vh;
                    margin: 0;
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                }
                .container {
                    text-align: center;
                    background: white;
                    padding: 40px;
                    border-radius: 15px;
                    box-shadow: 0 10px 40px rgba(0,0,0,0.3);
                    max-width: 400px;
                }
                .spinner {
                    border: 4px solid #f3f3f3;
                    border-top: 4px solid #667eea;
                    border-radius: 50%;
                    width: 50px;
                    height: 50px;
                    animation: spin 1s linear infinite;
                    margin: 20px auto;
                }
                @keyframes spin {
                    0% { transform: rotate(0deg); }
                    100% { transform: rotate(360deg); }
                }
                h2 { color: #333; margin-bottom: 10px; }
                p { color: #666; font-size: 14px; margin: 10px 0; }
                .success { color: #27ae60; font-weight: bold; }
                .warning { color: #e67e22; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="spinner" id="spinner"></div>
                <h2 id="title">در حال بکاپ‌گیری...</h2>
                <p id="status">فایل بکاپ آماده شد. دانلود شروع می‌شود...</p>
            </div>
            
            <!-- Iframe مخفی برای دانلود -->
            <iframe id="downloadFrame" style="display:none;"></iframe>
            
            <script>
                let downloadStarted = false;
                
                // شروع دانلود با iframe
                setTimeout(function() {
                    if (!downloadStarted) {
                        downloadStarted = true;
                        document.getElementById('status').innerHTML = '<span class="success">دانلود شروع شد...</span>';
                        document.getElementById('downloadFrame').src = 'download_backup.php?file=<?php echo urlencode($backup_filename); ?>';
                        
                        // بعد از 2 ثانیه خروج
                        setTimeout(function() {
                            document.getElementById('spinner').style.display = 'none';
                            document.getElementById('title').textContent = 'خروج از سیستم';
                            document.getElementById('status').innerHTML = '<span class="warning">در حال خروج...</span>';
                            
                            // خروج نهایی - اضافه کردن پارامتر from_backup
                            setTimeout(function() {
                                window.location.href = 'logout.php?from_backup=1';
                            }, 1500);
                        }, 2000);
                    }
                }, 500);
            </script>
        </body>
        </html>
        <?php
        exit();
    }
    
} catch (Exception $e) {
    error_log($e->getMessage());
    header("Location: logout.php?from_backup=1");
    exit();
}
?>