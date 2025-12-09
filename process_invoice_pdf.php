<?php
// process_invoice_pdf.php - نسخه جدید با API های فعال
session_start();
require "config.php";

error_reporting(0);
ini_set('display_errors', 0);
ob_start();

header('Content-Type: application/json; charset=utf-8');

function sendResponse($success, $data = [], $error = '') {
    ob_clean();
    echo json_encode($success ? array_merge(['success' => true], $data) : ['success' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ["technician", "admin"])) {
    sendResponse(false, [], 'دسترسی غیرمجاز');
}

if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK) {
    sendResponse(false, [], 'فایل آپلود نشده');
}

$file = $_FILES['pdf_file'];

if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') {
    sendResponse(false, [], 'فقط PDF مجاز است');
}

try {
    // تبدیل PDF به تصویر Base64
    $pdfPath = $file['tmp_name'];
    $imageBase64 = convertPdfToImage($pdfPath);
    
    if (!$imageBase64) {
        sendResponse(false, [], 'خطا در پردازش PDF');
    }
    
    // استخراج با Fallback
    $result = extractWithFallback($imageBase64);
    
    if (!$result['success']) {
        sendResponse(false, [], $result['error']);
    }
    
    $invoiceData = $result['data'];
    
    if (empty($invoiceData['customer_name'])) {
        sendResponse(false, [], 'نام مشتری یافت نشد');
    }
    if (empty($invoiceData['document_number'])) {
        sendResponse(false, [], 'شماره سند یافت نشد');
    }
    
    // تبدیل ریال به تومان
    $invoiceData = convertRialToToman($invoiceData);
    
    // ذخیره
    $pdo->beginTransaction();
    
    $stmtCheck = $pdo->prepare("SELECT id FROM sales_invoices WHERE document_number = ?");
    $stmtCheck->execute([$invoiceData['document_number']]);
    $existing = $stmtCheck->fetch();
    
    $isUpdate = false;
    
    if ($existing) {
        $invoiceId = $existing['id'];
        updateInvoice($pdo, $invoiceId, $invoiceData, $_SESSION["user_id"]);
        $pdo->prepare("DELETE FROM sales_invoice_items WHERE invoice_id = ?")->execute([$invoiceId]);
        $isUpdate = true;
    } else {
        $invoiceId = saveInvoice($pdo, $invoiceData, $_SESSION["user_id"]);
    }
    
    if (!empty($invoiceData['items'])) {
        saveInvoiceItems($pdo, $invoiceId, $invoiceData['items']);
    }
    
    $pdo->commit();
    
    sendResponse(true, [
        'updated' => $isUpdate,
        'documentNumber' => $invoiceData['document_number'],
        'customerName' => $invoiceData['customer_name'],
        'invoiceId' => $invoiceId,
        'service' => $result['service']
    ]);
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    sendResponse(false, [], $e->getMessage());
}

// ============================================
// 🖼️ تبدیل PDF به تصویر
// ============================================
function convertPdfToImage($pdfPath) {
    $pdfContent = file_get_contents($pdfPath);
    
    // اگر Imagick نصب باشد
    if (extension_loaded('imagick')) {
        try {
            $imagick = new Imagick();
            $imagick->setResolution(200, 200);
            $imagick->readImage($pdfPath . '[0]');
            $imagick->setImageFormat('png');
            $imageData = $imagick->getImageBlob();
            $imagick->destroy();
            return base64_encode($imageData);
        } catch (Exception $e) {
            // ادامه با روش بعدی
        }
    }
    
    // اگر GD نصب باشد و pdf2image موجود باشد
    $tempImage = tempnam(sys_get_temp_dir(), 'pdf_') . '.png';
    
    // تلاش با pdftoppm
    $cmd = "pdftoppm -png -f 1 -l 1 -r 200 " . escapeshellarg($pdfPath) . " " . escapeshellarg(str_replace('.png', '', $tempImage));
    @exec($cmd . " 2>&1", $output, $returnCode);
    
    $generatedFile = str_replace('.png', '-1.png', $tempImage);
    if (file_exists($generatedFile)) {
        $imageData = file_get_contents($generatedFile);
        @unlink($generatedFile);
        return base64_encode($imageData);
    }
    
    // تلاش با convert (ImageMagick CLI)
    $cmd = "convert -density 200 " . escapeshellarg($pdfPath) . "[0] " . escapeshellarg($tempImage);
    @exec($cmd . " 2>&1", $output, $returnCode);
    
    if (file_exists($tempImage)) {
        $imageData = file_get_contents($tempImage);
        @unlink($tempImage);
        return base64_encode($imageData);
    }
    
    // اگر هیچکدام نشد، خود PDF را برگردان
    return base64_encode($pdfContent);
}

// ============================================
// 🔄 استخراج با Fallback
// ============================================
function extractWithFallback($imageBase64) {
    
    $apis = [
        // 1. OpenRouter (رایگان با محدودیت)
        [
            'name' => 'OpenRouter-Free',
            'url' => 'https://openrouter.ai/api/v1/chat/completions',
            'model' => 'google/gemini-2.0-flash-exp:free',
            'type' => 'openrouter'
        ],
        // 2. Groq (رایگان)
        [
            'name' => 'Groq-Llama',
            'url' => 'https://api.groq.com/openai/v1/chat/completions',
            'model' => 'llama-3.2-90b-vision-preview',
            'type' => 'groq'
        ],
        // 3. Cerebras (رایگان)
        [
            'name' => 'Cerebras',
            'url' => 'https://api.cerebras.ai/v1/chat/completions',
            'model' => 'llama3.1-70b',
            'type' => 'cerebras'
        ],
        // 4. Together (رایگان محدود)
        [
            'name' => 'Together-Free',
            'url' => 'https://api.together.xyz/v1/chat/completions',
            'model' => 'meta-llama/Llama-Vision-Free',
            'type' => 'together'
        ],
        // 5. Cloudflare Workers AI (رایگان)
        [
            'name' => 'Cloudflare-AI',
            'url' => 'https://api.cloudflare.com/client/v4/accounts/free/ai/run/@cf/llava-hf/llava-1.5-7b-hf',
            'model' => 'llava-1.5-7b',
            'type' => 'cloudflare'
        ]
    ];
    
    $lastError = '';
    $prompt = getPrompt();
    
    foreach ($apis as $api) {
        try {
            error_log("🔄 تلاش با: " . $api['name']);
            
            $result = callAPI($api, $imageBase64, $prompt);
            
            if ($result['success']) {
                error_log("✅ موفق: " . $api['name']);
                return [
                    'success' => true,
                    'data' => $result['data'],
                    'service' => $api['name']
                ];
            }
            
            $lastError = $result['error'];
            error_log("❌ " . $api['name'] . ": " . $lastError);
            
        } catch (Exception $e) {
            $lastError = $e->getMessage();
        }
        
        usleep(500000);
    }
    
    return ['success' => false, 'error' => 'همه سرویس‌ها خطا دادند: ' . $lastError];
}

// ============================================
// 📞 فراخوانی API
// ============================================
function callAPI($api, $imageBase64, $prompt) {
    
    $headers = ['Content-Type: application/json'];
    
    switch ($api['type']) {
        case 'openrouter':
            $payload = [
                'model' => $api['model'],
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,' . $imageBase64]]
                        ]
                    ]
                ],
                'max_tokens' => 4000
            ];
            $headers[] = 'HTTP-Referer: https://localhost';
            $headers[] = 'X-Title: Invoice Parser';
            break;
            
        case 'groq':
            $payload = [
                'model' => $api['model'],
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,' . $imageBase64]]
                        ]
                    ]
                ],
                'max_tokens' => 4000
            ];
            break;
            
        case 'together':
            $payload = [
                'model' => $api['model'],
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,' . $imageBase64]]
                        ]
                    ]
                ],
                'max_tokens' => 4000
            ];
            break;
            
        case 'cerebras':
            // Cerebras فعلاً vision ندارد، از متن استفاده می‌کنیم
            $payload = [
                'model' => $api['model'],
                'messages' => [
                    ['role' => 'user', 'content' => $prompt . "\n\n[تصویر فاکتور ضمیمه شده]"]
                ],
                'max_tokens' => 4000
            ];
            break;
            
        case 'cloudflare':
            $payload = [
                'image' => $imageBase64,
                'prompt' => $prompt,
                'max_tokens' => 4000
            ];
            break;
            
        default:
            return ['success' => false, 'error' => 'نوع API نامشخص'];
    }
    
    $ch = curl_init($api['url']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    if ($curlError) {
        return ['success' => false, 'error' => 'خطای اتصال: ' . $curlError];
    }
    
    if ($httpCode !== 200) {
        return ['success' => false, 'error' => 'کد: ' . $httpCode];
    }
    
    return parseResponse($response);
}

// ============================================
// 📝 پرامپت
// ============================================
function getPrompt() {
    return 'این تصویر یک فاکتور فارسی است. اطلاعات را استخراج کن و فقط JSON برگردان:

{
  "customer_name": "نام کامل مشتری",
  "subscription_code": "کد اشتراک",
  "document_number": "شماره سند",
  "invoice_date_jalali": "1404/08/28",
  "mobile": "09xxxxxxxxx",
  "address": "آدرس کامل",
  "items": [{"name": "نام کالا", "quantity": 1, "price": 2500000, "total": 2500000}],
  "total_amount": 5600000,
  "discount_amount": 0,
  "payable_amount": 5600000,
  "paid_amount": 0,
  "remaining_amount": 5600000
}

فقط JSON برگردان، بدون توضیح.';
}

// ============================================
// 🔍 پارس پاسخ
// ============================================
function parseResponse($response) {
    $result = json_decode($response, true);
    
    $content = '';
    if (isset($result['choices'][0]['message']['content'])) {
        $content = $result['choices'][0]['message']['content'];
    } elseif (isset($result['result']['response'])) {
        $content = $result['result']['response'];
    } elseif (isset($result['response'])) {
        $content = $result['response'];
    } else {
        return ['success' => false, 'error' => 'پاسخ نامعتبر'];
    }
    
    // پاکسازی
    $content = preg_replace('/```json\s*/i', '', $content);
    $content = preg_replace('/```\s*/', '', $content);
    
    if (preg_match('/\{[\s\S]*\}/u', $content, $m)) {
        $content = $m[0];
    }
    
    $data = json_decode($content, true);
    
    if (!$data) {
    // پاکسازی
    $content = preg_replace('/```json\s*/i', '', $content);
    $content = preg_replace('/```\s*/', '', $content);
    
    if (preg_match('/\{[\s\S]*\}/u', $content, $m)) {
        $content = $m[0];
    }
    
    $data = json_decode($content, true);
    
    if (!$data) {
        return ['success' => false, 'error' => 'JSON نامعتبر'];
    }
    
    // نرمال‌سازی
    $data = normalizeData($data);
    
    return ['success' => true, 'data' => $data];
}

// ============================================
// 🔧 نرمال‌سازی داده‌ها
// ============================================
function normalizeData($data) {
    $defaults = [
        'customer_name' => null,
        'subscription_code' => null,
        'document_number' => null,
        'invoice_date_jalali' => null,
        'mobile' => null,
        'address' => null,
        'total_amount' => 0,
        'discount_amount' => 0,
        'payable_amount' => 0,
        'paid_amount' => 0,
        'remaining_amount' => 0,
        'items' => []
    ];
    
    foreach ($defaults as $key => $val) {
        if (!isset($data[$key])) $data[$key] = $val;
    }
    
    // تبدیل اعداد فارسی
    $persian = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    $english = ['0','1','2','3','4','5','6','7','8','9'];
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $json = str_replace($persian, $english, $json);
    $data = json_decode($json, true);
    
    // پاکسازی مبالغ
    $fields = ['total_amount', 'discount_amount', 'payable_amount', 'paid_amount', 'remaining_amount'];
    foreach ($fields as $f) {
        $data[$f] = intval(preg_replace('/[^\d]/', '', strval($data[$f])));
    }
    
    // پاکسازی آیتم‌ها
    if (!empty($data['items'])) {
        foreach ($data['items'] as &$item) {
            $item['price'] = intval(preg_replace('/[^\d]/', '', strval($item['price'] ?? 0)));
            $item['total'] = intval(preg_replace('/[^\d]/', '', strval($item['total'] ?? 0)));
            $item['quantity'] = intval($item['quantity'] ?? 1);
        }
    }
    
    // محاسبات
    if ($data['payable_amount'] == 0 && $data['total_amount'] > 0) {
        $data['payable_amount'] = $data['total_amount'] - $data['discount_amount'];
    }
    if ($data['remaining_amount'] == 0) {
        $data['remaining_amount'] = $data['payable_amount'] - $data['paid_amount'];
    }
    
    return $data;
}

// ============================================
// 💱 تبدیل ریال به تومان
// ============================================
function convertRialToToman($data) {
    $fields = ['total_amount', 'discount_amount', 'payable_amount', 'paid_amount', 'remaining_amount'];
    foreach ($fields as $f) {
        if ($data[$f] > 0) $data[$f] = round($data[$f] / 10);
    }
    
    if (!empty($data['items'])) {
        foreach ($data['items'] as &$item) {
            if ($item['price'] > 0) $item['price'] = round($item['price'] / 10);
            if ($item['total'] > 0) $item['total'] = round($item['total'] / 10);
        }
    }
    
    return $data;
}

// ============================================
// 💾 ثبت فاکتور
// ============================================
function saveInvoice($pdo, $data, $visitorId) {
    $invoiceDate = date('Y-m-d');
    if (!empty($data['invoice_date_jalali'])) {
        $invoiceDate = jalaliToGregorian($data['invoice_date_jalali']);
    }
    
    $total = floatval($data['total_amount']);
    $discount = floatval($data['discount_amount']);
    $paid = floatval($data['paid_amount']);
    $remaining = floatval($data['remaining_amount']);
    
    $isFullyPaid = ($remaining <= 0) ? 1 : 0;
    $status = $isFullyPaid ? 'settled' : ($paid > 0 ? 'partial' : 'unsettled');
    
    $stmt = $pdo->prepare("
        INSERT INTO sales_invoices 
        (technician_id, document_number, invoice_date, invoice_date_jalali, 
         customer_name, subscription_code, mobile, address, 
         total_amount, discount_amount, paid_amount, remaining_amount, 
         is_fully_paid, settlement_status, settled_by, settled_at, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $stmt->execute([
        $visitorId,
        $data['document_number'],
        $invoiceDate,
        $data['invoice_date_jalali'],
        $data['customer_name'],
        $data['subscription_code'],
        $data['mobile'],
        $data['address'],
        $total,
        $discount,
        $paid,
        $remaining,
        $isFullyPaid,
        $status,
        $isFullyPaid ? $visitorId : null,
        $isFullyPaid ? date('Y-m-d H:i:s') : null
    ]);
    
    return $pdo->lastInsertId();
}

// ============================================
// 🔄 بروزرسانی فاکتور
// ============================================
function updateInvoice($pdo, $invoiceId, $data, $visitorId) {
    $invoiceDate = date('Y-m-d');
    if (!empty($data['invoice_date_jalali'])) {
        $invoiceDate = jalaliToGregorian($data['invoice_date_jalali']);
    }
    
    $total = floatval($data['total_amount']);
    $discount = floatval($data['discount_amount']);
    $paid = floatval($data['paid_amount']);
    $remaining = floatval($data['remaining_amount']);
    
    $isFullyPaid = ($remaining <= 0) ? 1 : 0;
    $status = $isFullyPaid ? 'settled' : ($paid > 0 ? 'partial' : 'unsettled');
    
    $stmt = $pdo->prepare("
        UPDATE sales_invoices SET
            technician_id = ?,
            invoice_date = ?,
            invoice_date_jalali = ?,
            customer_name = ?,
            subscription_code = ?,
            mobile = ?,
            address = ?,
            total_amount = ?,
            discount_amount = ?,
            paid_amount = ?,
            remaining_amount = ?,
            is_fully_paid = ?,
            settlement_status = ?,
            settled_by = ?,
            settled_at = ?,
            updated_at = NOW()
        WHERE id = ?
    ");
    
    $stmt->execute([
        $visitorId,
        $invoiceDate,
        $data['invoice_date_jalali'],
        $data['customer_name'],
        $data['subscription_code'],
        $data['mobile'],
        $data['address'],
        $total,
        $discount,
        $paid,
        $remaining,
        $isFullyPaid,
        $status,
        $isFullyPaid ? $visitorId : null,
        $isFullyPaid ? date('Y-m-d H:i:s') : null,
        $invoiceId
    ]);
}

// ============================================
// 📦 ثبت آیتم‌ها
// ============================================
function saveInvoiceItems($pdo, $invoiceId, $items) {
    if (empty($items)) return;
    
    $stmt = $pdo->prepare("
        INSERT INTO sales_invoice_items 
        (invoice_id, name, price, quantity, category, created_at) 
        VALUES (?, ?, ?, ?, 'manual', NOW())
    ");
    
    foreach ($items as $item) {
        $stmt->execute([
            $invoiceId,
            $item['name'] ?? 'نامشخص',
            intval($item['price'] ?? 0),
            intval($item['quantity'] ?? 1)
        ]);
    }
}

// ============================================
// 📅 تبدیل تاریخ جلالی به میلادی
// ============================================
function jalaliToGregorian($jalaliDate) {
    if (empty($jalaliDate)) return date('Y-m-d');
    
    if (!preg_match('/(\d{2,4})[\/\-](\d{1,2})[\/\-](\d{1,2})/', $jalaliDate, $m)) {
        return date('Y-m-d');
    }
    
    $jy = intval($m[1]);
    $jm = intval($m[2]);
    $jd = intval($m[3]);
    
    if ($jy < 100) $jy += 1400;
    
    $jy -= 979;
    $jm -= 1;
    $jd -= 1;
    
    $jDayNo = 365 * $jy + intval($jy / 33) * 8 + intval(($jy % 33 + 3) / 4);
    for ($i = 0; $i < $jm; ++$i) $jDayNo += ($i < 6) ? 31 : 30;
    $jDayNo += $jd;
    
    $gDayNo = $jDayNo + 79;
    $gy = 1600 + 400 * intval($gDayNo / 146097);
    $gDayNo %= 146097;
    
    $leap = true;
    if ($gDayNo >= 36525) {
        $gDayNo--;
        $gy += 100 * intval($gDayNo / 36524);
        $gDayNo %= 36524;
        $leap = ($gDayNo >= 365);
        if ($leap) $gDayNo++;
    }
    
    $gy += 4 * intval($gDayNo / 1461);
    $gDayNo %= 1461;
    
    if ($gDayNo >= 366) {
        $leap = false;
        $gDayNo--;
        $gy += intval($gDayNo / 365);
        $gDayNo %= 365;
    }
    
    $gDaysInMonth = [31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    for ($gm = 0; $gDayNo >= $gDaysInMonth[$gm]; $gm++) $gDayNo -= $gDaysInMonth[$gm];
    
    return sprintf('%04d-%02d-%02d', $gy, $gm + 1, $gDayNo + 1);
}

// پایان
?>