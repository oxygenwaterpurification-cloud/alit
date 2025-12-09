<?php
// test_pdf_content.php
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تست PDF</title>
    <style>
        body { font-family: Tahoma; padding: 20px; }
        .box { background: #f5f5f5; padding: 15px; margin: 10px 0; border-radius: 8px; }
        .success { color: green; }
        .error { color: red; }
        pre { background: #fff; padding: 10px; overflow: auto; max-height: 400px; direction: ltr; }
    </style>
</head>
<body>

<h2>🔍 تست محتوای PDF</h2>

<?php
if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === 0) {
    
    $content = file_get_contents($_FILES['pdf_file']['tmp_name']);
    $fileSize = strlen($content);
    
    echo "<div class='box'>";
    echo "<h3>📄 اطلاعات فایل:</h3>";
    echo "<p>نام: " . $_FILES['pdf_file']['name'] . "</p>";
    echo "<p>حجم: " . round($fileSize / 1024, 2) . " KB</p>";
    echo "</div>";
    
    // بررسی نوع PDF
    $isImage = false;
    $hasText = false;
    
    if (strpos($content, '/Image') !== false || strpos($content, '/XObject') !== false) {
        $isImage = true;
    }
    
    // استخراج متن‌ها
    $allText = '';
    
    // روش 1: از پرانتزها
    preg_match_all('/\$([^\$]{2,})\$/', $content, $matches1);
    foreach ($matches1[1] as $m) {
        $allText .= $m . ' ';
    }
    
    // روش 2: از استریم‌ها
    preg_match_all('/stream\s*(.*?)\s*endstream/s', $content, $streams);
    foreach ($streams[1] as $stream) {
        $decoded = @gzuncompress($stream);
        if (!$decoded) $decoded = @gzinflate($stream);
        if ($decoded) {
            preg_match_all('/\$([^\$]+)\$/', $decoded, $sm);
            foreach ($sm[1] as $s) {
                $allText .= $s . ' ';
            }
        }
    }
    
    // پاکسازی
    $allText = preg_replace('/[^\x20-\x7E\x{0600}-\x{06FF}\s]/u', '', $allText);
    $allText = preg_replace('/\s+/', ' ', $allText);
    
    // بررسی فارسی
    $hasPersian = preg_match('/[آ-ی]/u', $allText);
    $hasNumbers = preg_match('/\d{4,}/', $allText);
    
    echo "<div class='box'>";
    echo "<h3>📊 نتیجه تحلیل:</h3>";
    
    if ($isImage) {
        echo "<p class='error'>⚠️ این PDF حاوی تصویر است (احتمالاً اسکن شده)</p>";
    }
    
    if ($hasPersian) {
        echo "<p class='success'>✅ متن فارسی یافت شد</p>";
    } else {
        echo "<p class='error'>❌ متن فارسی یافت نشد</p>";
    }
    
    if ($hasNumbers) {
        echo "<p class='success'>✅ اعداد یافت شد</p>";
    } else {
        echo "<p class='error'>❌ اعداد یافت نشد</p>";
    }
    
    echo "<p>طول متن استخراج شده: " . mb_strlen($allText) . " کاراکتر</p>";
    echo "</div>";
    
    echo "<div class='box'>";
    echo "<h3>📝 متن استخراج شده:</h3>";
    if (strlen(trim($allText)) > 0) {
        echo "<pre>" . htmlspecialchars(substr($allText, 0, 3000)) . "</pre>";
    } else {
        echo "<p class='error'>❌ هیچ متنی استخراج نشد!</p>";
        echo "<p>این PDF احتمالاً تصویری است و نیاز به OCR دارد.</p>";
    }
    echo "</div>";
    
    // نمایش بخشی از محتوای خام
    echo "<div class='box'>";
    echo "<h3>🔧 محتوای خام PDF (500 کاراکتر اول):</h3>";
    echo "<pre>" . htmlspecialchars(substr($content, 0, 500)) . "</pre>";
    echo "</div>";
    
} else {
    echo "<p>لطفاً یک فایل PDF انتخاب کنید.</p>";
}
?>

<div class="box">
    <h3>📤 آپلود PDF:</h3>
    <form method="post" enctype="multipart/form-data">
        <input type="file" name="pdf_file" accept=".pdf" required>
        <br><br>
        <button type="submit">تست کن</button>
    </form>
</div>

</body>
</html>