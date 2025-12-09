<?php
// dompdf_simple.php - نسخه بدون exec
class DompdfSimple {
    private $html = '';
    private $paper = 'A4';
    private $orientation = 'portrait';
    
    public function loadHtml($html) {
        $this->html = $html;
    }
    
    public function setPaper($paper, $orientation = 'portrait') {
        $this->paper = $paper;
        $this->orientation = $orientation;
    }
    
    public function render() {
        // فقط ذخیره HTML
    }
    
    public function stream($filename, $options = []) {
        // خروجی مستقیم HTML با قابلیت چاپ
        header('Content-Type: text/html; charset=UTF-8');
        
        echo '<!DOCTYPE html>
<html dir="rtl">
<head>
<meta charset="UTF-8">
<title>' . htmlspecialchars($filename) . '</title>
<style>
@media print {
    @page { 
        size: ' . $this->paper . ' ' . $this->orientation . ';
        margin: 10mm;
    }
    body { margin: 0; }
    .no-print { display: none !important; }
}
body {
    font-family: Tahoma, Arial, sans-serif;
    direction: rtl;
    text-align: right;
}
</style>
</head>
<body>
<div class="no-print" style="position: fixed; top: 20px; left: 20px; background: #10b981; color: white; padding: 15px 25px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.2); z-index: 9999;">
    <strong>✅ آماده چاپ!</strong><br>
    <small>از منوی مرورگر Print را انتخاب کنید (Ctrl+P)</small>
</div>
';
        
        echo $this->html;
        
        echo '<script>
// چاپ خودکار
window.onload = function() {
    setTimeout(function() {
        window.print();
    }, 500);
};

// بستن پنجره پس از چاپ
window.onafterprint = function() {
    setTimeout(function() {
        window.close();
    }, 1000);
};
</script>
</body>
</html>';
    }
}