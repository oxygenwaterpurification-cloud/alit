<?php
// customers.php - نسخه بهبود یافته با تاریخ ثبت‌نام، تاریخ خرید و محله
session_start();
require "config.php";

ini_set('memory_limit', '512M');
set_time_limit(300);

$dashboard_link = "login.php";
if (isset($_SESSION["role"])) {
    if ($_SESSION["role"] === "admin") {
        $dashboard_link = "admin_dashboard.php";
    } elseif ($_SESSION["role"] === "technician") {
        $dashboard_link = "technician_dashboard.php";
    }
}

// تابع تبدیل تاریخ میلادی به شمسی
function gregorianToJalali($g_y, $g_m, $g_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $gy = $g_y - 1600;
    $gm = $g_m - 1;
    $gd = $g_d - 1;
    
    $g_day_no = 365 * $gy + floor(($gy + 3) / 4) - floor(($gy + 99) / 100) + floor(($gy + 399) / 400);
    
    for ($i = 0; $i < $gm; ++$i)
        $g_day_no += $g_days_in_month[$i];
    if ($gm > 1 && (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)))
        $g_day_no++;
    $g_day_no += $gd;
    
    $j_day_no = $g_day_no - 79;
    
    $j_np = floor($j_day_no / 12053);
    $j_day_no = $j_day_no % 12053;
    
    $jy = 979 + 33 * $j_np + 4 * floor($j_day_no / 1461);
    
    $j_day_no %= 1461;
    
    if ($j_day_no >= 366) {
        $jy += floor(($j_day_no - 1) / 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }
    
    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i)
        $j_day_no -= $j_days_in_month[$i];
    $jm = $i + 1;
    $jd = $j_day_no + 1;
    
    return array($jy, $jm, $jd);
}

// تابع تبدیل شمسی به میلادی
function jalaliToGregorian($j_y, $j_m, $j_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;
    
    $j_day_no = 365 * $jy + floor($jy / 33) * 8 + floor(($jy % 33 + 3) / 4);
    for ($i = 0; $i < $jm; ++$i)
        $j_day_no += $j_days_in_month[$i];
    
    $j_day_no += $jd;
    
    $g_day_no = $j_day_no + 79;
    
    $gy = 1600 + 400 * floor($g_day_no / 146097);
    $g_day_no = $g_day_no % 146097;
    
    $leap = true;
    if ($g_day_no >= 36525) {
        $g_day_no--;
        $gy += 100 * floor($g_day_no / 36524);
        $g_day_no = $g_day_no % 36524;
        
        if ($g_day_no >= 365)
            $g_day_no++;
        $leap = false;
    }
    
    $gy += 4 * floor($g_day_no / 1461);
    $g_day_no %= 1461;
    
    if ($g_day_no >= 366) {
        $leap = false;
        
        $g_day_no--;
        $gy += floor($g_day_no / 365);
        $g_day_no = $g_day_no % 365;
    }
    
    for ($i = 0; $g_day_no >= $g_days_in_month[$i] + ($i == 1 && $leap); $i++)
        $g_day_no -= $g_days_in_month[$i] + ($i == 1 && $leap);
    $gm = $i + 1;
    $gd = $g_day_no + 1;
    
    return array($gy, $gm, $gd);
}

function getCurrentJalaliDate() {
    $g = explode('-', date('Y-m-d'));
    $j = gregorianToJalali($g[0], $g[1], $g[2]);
    return sprintf('%04d/%02d/%02d', $j[0], $j[1], $j[2]);
}

function parseJalaliDate($jalaliDate) {
    if (empty($jalaliDate)) return null;
    $parts = preg_split('/[\/\-]/', $jalaliDate);
    if (count($parts) !== 3) return null;
    return jalaliToGregorian($parts[0], $parts[1], $parts[2]);
}

// Setup یکبار
$setupFlag = __DIR__ . '/.setup_done_v2';
if (!file_exists($setupFlag)) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `devices` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        $pdo->exec("CREATE TABLE IF NOT EXISTS `brands` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        $pdo->exec("CREATE TABLE IF NOT EXISTS `customer_groups` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        
        $stmt = $pdo->query("SHOW COLUMNS FROM customers LIKE 'full_name'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("ALTER TABLE customers ADD COLUMN full_name VARCHAR(255) AFTER id");
            $pdo->exec("UPDATE customers SET full_name = CONCAT(COALESCE(name, ''), ' ', COALESCE(last_name, '')) WHERE full_name IS NULL OR full_name = ''");
        }
        
        // اضافه کردن ستون‌های جدید
        $columnsToAdd = [
            "phone2 VARCHAR(20) AFTER mobile",
            "referral_code VARCHAR(100) AFTER subscription_code",
            "gender ENUM('male', 'female') DEFAULT 'male' AFTER full_name",
            "notes TEXT AFTER address",
            "device_id INT AFTER notes",
            "brand_id INT AFTER device_id",
            "group_id INT AFTER brand_id",
            "registration_date_jalali VARCHAR(10) AFTER group_id",
            "purchase_date_jalali VARCHAR(10) AFTER registration_date_jalali",
            "neighborhood VARCHAR(255) AFTER address"
        ];
        
        foreach ($columnsToAdd as $col) {
            try {
                $pdo->exec("ALTER TABLE customers ADD COLUMN $col");
            } catch (Exception $e) {}
        }
        
        // بروزرسانی تاریخ ثبت‌نام برای رکوردهای موجود
        $stmt = $pdo->query("SELECT id, created_at FROM customers WHERE registration_date_jalali IS NULL OR registration_date_jalali = ''");
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($customers as $customer) {
            if (!empty($customer['created_at'])) {
                $timestamp = strtotime($customer['created_at']);
                if ($timestamp) {
                    $g = explode('-', date('Y-m-d', $timestamp));
                    $j = gregorianToJalali($g[0], $g[1], $g[2]);
                    $jalaliDate = sprintf('%04d/%02d/%02d', $j[0], $j[1], $j[2]);
                    $updateStmt = $pdo->prepare("UPDATE customers SET registration_date_jalali = ? WHERE id = ?");
                    $updateStmt->execute([$jalaliDate, $customer['id']]);
                }
            }
        }
        
        try {
            $pdo->exec("ALTER TABLE customers ADD INDEX idx_full_name (full_name)");
            $pdo->exec("ALTER TABLE customers ADD INDEX idx_subscription (subscription_code)");
            $pdo->exec("ALTER TABLE customers ADD INDEX idx_mobile (mobile)");
            $pdo->exec("ALTER TABLE customers ADD INDEX idx_neighborhood (neighborhood)");
        } catch (Exception $e) {}
        
        try {
            $pdo->exec("ALTER TABLE customers 
                ADD CONSTRAINT fk_device FOREIGN KEY (device_id) REFERENCES `devices`(id) ON DELETE SET NULL,
                ADD CONSTRAINT fk_brand FOREIGN KEY (brand_id) REFERENCES `brands`(id) ON DELETE SET NULL,
                ADD CONSTRAINT fk_group FOREIGN KEY (group_id) REFERENCES `customer_groups`(id) ON DELETE SET NULL
            ");
        } catch (Exception $e) {}
        
        $pdo->exec("INSERT IGNORE INTO `customer_groups` (name) VALUES ('خانگی')");
        file_put_contents($setupFlag, date('Y-m-d H:i:s'));
    } catch (Exception $e) {}
}

// AJAX: دریافت اطلاعات مشتری
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_customer') {
    header('Content-Type: application/json');
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    
    if ($customer_id > 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name 
                FROM customers c 
                LEFT JOIN `devices` d ON c.device_id = d.id 
                LEFT JOIN `brands` b ON c.brand_id = b.id 
                LEFT JOIN `customer_groups` g ON c.group_id = g.id 
                WHERE c.id = ?
            ");
            $stmt->execute([$customer_id]);
            $customer = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($customer) {
                echo json_encode(['success' => true, 'customer' => $customer]);
            } else {
                echo json_encode(['success' => false, 'error' => 'مشتری یافت نشد']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'خطا']);
        }
    }
    exit;
}

// AJAX: افزودن دستگاه/مارک/گروه
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['ajax_action']) {
        case 'add_device':
            $name = trim($_POST['name'] ?? '');
            if ($name) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO `devices` (name) VALUES (?)");
                    $stmt->execute([$name]);
                    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId(), 'name' => $name]);
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'error' => 'تکراری است']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'نام را وارد کنید']);
            }
            exit;
            
        case 'add_brand':
            $name = trim($_POST['name'] ?? '');
            if ($name) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO `brands` (name) VALUES (?)");
                    $stmt->execute([$name]);
                    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId(), 'name' => $name]);
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'error' => 'تکراری است']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'نام را وارد کنید']);
            }
            exit;
            
        case 'add_group':
            $name = trim($_POST['name'] ?? '');
            if ($name) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO `customer_groups` (name) VALUES (?)");
                    $stmt->execute([$name]);
                    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId(), 'name' => $name]);
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'error' => 'تکراری است']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'نام را وارد کنید']);
            }
            exit;
    }
}

// AJAX: حذف مشتری
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_customer') {
    header('Content-Type: application/json');
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    
    if ($customer_id > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
            $stmt->execute([$customer_id]);
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['error' => 'خطا']);
        }
    }
    exit;
}

// AJAX: تغییر وضعیت حساب مشتری (خنثی/بدحساب/خوش‌حساب)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_account_status') {
    header('Content-Type: application/json');
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    $status = (int)($_POST['status'] ?? 0); // 0=خنثی, 1=بدحساب, 2=خوش‌حساب
    
    if ($customer_id > 0 && in_array($status, [0, 1, 2])) {
        try {
            $stmt = $pdo->prepare("UPDATE customers SET is_bad_debtor = ? WHERE id = ?");
            $stmt->execute([$status, $customer_id]);
            
            $statusMessages = [
                0 => 'وضعیت مشتری: خنثی',
                1 => 'وضعیت مشتری: بدحساب',
                2 => 'وضعیت مشتری: خوش‌حساب'
            ];
            
            echo json_encode([
                'success' => true, 
                'status' => $status,
                'message' => $statusMessages[$status]
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'خطا']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'پارامتر نامعتبر']);
    }
    exit;
}

// AJAX: جستجوی پیشرفته
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_search'])) {
    header('Content-Type: application/json');
    $search = trim($_GET['q'] ?? '');
    $searchType = $_GET['type'] ?? 'mobile';
    
    if (strlen($search) < 1) {
        echo json_encode(['customers' => []]);
        exit;
    }
    
    try {
        $whereClause = '';
        switch ($searchType) {
            case 'name':
                $whereClause = "c.full_name LIKE ?";
                break;
            case 'code':
                $whereClause = "c.subscription_code LIKE ?";
                break;
            case 'address':
                $whereClause = "c.address LIKE ?";
                break;
            case 'neighborhood':
                $whereClause = "c.neighborhood LIKE ?";
                break;
            case 'mobile':
            default:
                $whereClause = "c.mobile LIKE ?";
                break;
        }
        
        $stmt = $pdo->prepare("
            SELECT c.id, c.full_name, c.gender, c.subscription_code, c.mobile, c.phone2, 
                   c.address, c.neighborhood, c.referral_code, c.notes,
                   c.registration_date_jalali, c.purchase_date_jalali,
                   d.name as device_name, b.name as brand_name, g.name as group_name 
            FROM customers c 
            LEFT JOIN `devices` d ON c.device_id = d.id 
            LEFT JOIN `brands` b ON c.brand_id = b.id 
            LEFT JOIN `customer_groups` g ON c.group_id = g.id 
            WHERE $whereClause
            ORDER BY CAST(c.subscription_code AS UNSIGNED) DESC
        ");
        $searchTerm = "%$search%";
        $stmt->execute([$searchTerm]);
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['customers' => $customers]);
    } catch (Exception $e) {
        echo json_encode(['customers' => [], 'error' => $e->getMessage()]);
    }
    exit;
}

// افزودن مشتری
if (isset($_POST['add_customer'])) {
    $full_name = trim($_POST['full_name'] ?? '');
    $gender = trim($_POST['gender'] ?? 'male');
    $subscription_code = trim($_POST['subscription_code'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $phone2 = trim($_POST['phone2'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $neighborhood = trim($_POST['neighborhood'] ?? '');
    $referral_code = trim($_POST['referral_code'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $device_id = (int)($_POST['device_id'] ?? 0) ?: null;
    $brand_id = (int)($_POST['brand_id'] ?? 0) ?: null;
    $group_id = (int)($_POST['group_id'] ?? 0) ?: null;
    $registration_date_jalali = trim($_POST['registration_date_jalali'] ?? getCurrentJalaliDate());
    $purchase_date_jalali = trim($_POST['purchase_date_jalali'] ?? '');

    if ($full_name === '' || $subscription_code === '' || $mobile === '' || $address === '') {
        $_SESSION['error'] = "فیلدهای الزامی را پر کنید.";
        header("Location: customers.php");
        exit;
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO customers 
            (full_name, gender, subscription_code, mobile, phone2, address, neighborhood, 
             referral_code, notes, device_id, brand_id, group_id, registration_date_jalali, purchase_date_jalali) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$full_name, $gender, $subscription_code, $mobile, $phone2, 
                       $address, $neighborhood, $referral_code, $notes, $device_id, 
                       $brand_id, $group_id, $registration_date_jalali, $purchase_date_jalali]);
        $_SESSION['message'] = "مشتری اضافه شد.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا: " . $e->getMessage();
    }
    header("Location: customers.php");
    exit;
}

// ویرایش مشتری
if (isset($_POST['edit_customer'])) {
    $customer_id = (int)($_POST['customer_id'] ?? 0);
    $full_name = trim($_POST['full_name'] ?? '');
    $gender = trim($_POST['gender'] ?? 'male');
    $subscription_code = trim($_POST['subscription_code'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $phone2 = trim($_POST['phone2'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $neighborhood = trim($_POST['neighborhood'] ?? '');
    $referral_code = trim($_POST['referral_code'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $device_id = (int)($_POST['device_id'] ?? 0) ?: null;
    $brand_id = (int)($_POST['brand_id'] ?? 0) ?: null;
    $group_id = (int)($_POST['group_id'] ?? 0) ?: null;
    $registration_date_jalali = trim($_POST['registration_date_jalali'] ?? '');
    $purchase_date_jalali = trim($_POST['purchase_date_jalali'] ?? '');

    if ($full_name === '' || $subscription_code === '' || $mobile === '' || $address === '') {
        $_SESSION['error'] = "فیلدهای الزامی را پر کنید.";
        header("Location: customers.php");
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE customers SET 
            full_name = ?, gender = ?, subscription_code = ?, mobile = ?, phone2 = ?, 
            address = ?, neighborhood = ?, referral_code = ?, notes = ?, 
            device_id = ?, brand_id = ?, group_id = ?,
            registration_date_jalali = ?, purchase_date_jalali = ?
            WHERE id = ?");
        $stmt->execute([$full_name, $gender, $subscription_code, $mobile, $phone2, 
                       $address, $neighborhood, $referral_code, $notes, $device_id, 
                       $brand_id, $group_id, $registration_date_jalali, $purchase_date_jalali, $customer_id]);
        $_SESSION['message'] = "به‌روزرسانی شد.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا: " . $e->getMessage();
    }
    header("Location: customers.php");
    exit;
}

// خروجی Excel - با فیلدهای جدید
if (isset($_GET['export_excel'])) {
    $stmt = $pdo->query("
        SELECT c.*, d.name as device_name, b.name as brand_name, g.name as group_name 
        FROM customers c 
        LEFT JOIN `devices` d ON c.device_id = d.id 
        LEFT JOIN `brands` b ON c.brand_id = b.id 
        LEFT JOIN `customer_groups` g ON c.group_id = g.id 
        ORDER BY CAST(c.subscription_code AS UNSIGNED) DESC
    ");
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="customers_' . date('Y-m-d_H-i-s') . '.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";
    echo '<table border="1">';
    echo '<tr style="background-color: #4CAF50; color: white; font-weight: bold;">';
    echo '<th>کد اشتراک</th><th>جنسیت</th><th>نام کامل</th><th>دستگاه</th><th>آدرس</th><th>محله</th>';
    echo '<th>موبایل</th><th>موبایل 2</th><th>گروه</th><th>مارک</th><th>کد معرف</th>';
    echo '<th>تاریخ ثبت‌نام</th><th>تاریخ خرید</th><th>توضیحات</th>';
    echo '</tr>';

    foreach ($customers as $customer) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($customer['subscription_code'] ?? '') . '</td>';
        echo '<td>' . ($customer['gender'] === 'female' ? 'خانم' : 'آقا') . '</td>';
        echo '<td>' . htmlspecialchars($customer['full_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['device_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['address'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['neighborhood'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['mobile'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['phone2'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['group_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['brand_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['referral_code'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['registration_date_jalali'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['purchase_date_jalali'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($customer['notes'] ?? '') . '</td>';
        echo '</tr>';
    }
    echo '</table>';
    exit;
}

// دانلود فایل نمونه - با فیلدهای جدید
if (isset($_GET['download_sample'])) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="sample_customers.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";
    echo '<table border="1">';
    echo '<tr style="background-color: #4CAF50; color: white; font-weight: bold;">';
    echo '<th>کد اشتراک</th><th>جنسیت</th><th>نام کامل</th><th>دستگاه</th><th>آدرس</th><th>محله</th>';
    echo '<th>موبایل</th><th>موبایل 2</th><th>گروه</th><th>مارک</th><th>کد معرف</th>';
    echo '<th>تاریخ ثبت‌نام</th><th>تاریخ خرید</th><th>توضیحات</th>';
    echo '</tr>';
    
    $currentDate = getCurrentJalaliDate();
    
    // نمونه 1
    echo '<tr>';
    echo '<td>12345</td>';
    echo '<td>آقا</td>';
    echo '<td>علی رضایی</td>';
    echo '<td>مودم ADSL</td>';
    echo '<td>تهران، خیابان ولیعصر، پلاک 123</td>';
    echo '<td>سعادت آباد</td>';
    echo '<td>09123456789</td>';
    echo '<td>09123456788</td>';
    echo '<td>خانگی</td>';
    echo '<td>TP-Link</td>';
    echo '<td>REF001</td>';
    echo '<td>' . $currentDate . '</td>';
    echo '<td>1403/10/15</td>';
    echo '<td>مشتری نمونه با اشتراک فعال</td>';
    echo '</tr>';
    
    // نمونه 2
    echo '<tr>';
    echo '<td>12346</td>';
    echo '<td>خانم</td>';
    echo '<td>زهرا احمدی</td>';
    echo '<td>روتر</td>';
    echo '<td>شیراز، خیابان زند، کوچه 5</td>';
    echo '<td>زند</td>';
    echo '<td>09123456790</td>';
    echo '<td></td>';
    echo '<td>خانگی</td>';
    echo '<td>D-Link</td>';
    echo '<td></td>';
    echo '<td>' . $currentDate . '</td>';
    echo '<td></td>';
    echo '<td></td>';
    echo '</tr>';
    
    // نمونه 3
    echo '<tr>';
    echo '<td>12347</td>';
    echo '<td>آقا</td>';
    echo '<td>محمد کریمی</td>';
    echo '<td>مودم Fiber</td>';
    echo '<td>مشهد، بلوار وکیل آباد</td>';
    echo '<td>وکیل آباد</td>';
    echo '<td>09123456791</td>';
    echo '<td>09123456792</td>';
    echo '<td>تجاری</td>';
    echo '<td>Cisco</td>';
    echo '<td>REF002</td>';
    echo '<td>' . $currentDate . '</td>';
    echo '<td>1403/11/01</td>';
    echo '<td>مشتری VIP</td>';
    echo '</tr>';
    
    echo '</table>';
    exit;
}

// خواندن Excel
function readSimpleExcel($filePath) {
    $rows = [];
    if (!class_exists('ZipArchive')) return false;
    
    $zip = new ZipArchive();
    if ($zip->open($filePath) === TRUE) {
        $sharedStrings = [];
        if (($sharedStringsXML = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $xml = simplexml_load_string($sharedStringsXML);
            if ($xml) {
                foreach ($xml->si as $si) {
                    $sharedStrings[] = (string)$si->t;
                }
            }
        }
        
        if (($worksheetXML = $zip->getFromName('xl/worksheets/sheet1.xml')) !== false) {
            $xml = simplexml_load_string($worksheetXML);
            if ($xml) {
                foreach ($xml->sheetData->row as $row) {
                    $rowData = [];
                    foreach ($row->c as $cell) {
                        $cellValue = '';
                        if (isset($cell->v)) {
                            $value = (string)$cell->v;
                            if (isset($cell['t']) && (string)$cell['t'] === 's') {
                                $cellValue = isset($sharedStrings[(int)$value]) ? $sharedStrings[(int)$value] : '';
                            } else {
                                $cellValue = $value;
                            }
                        }
                        $rowData[] = $cellValue;
                    }
                    $rows[] = $rowData;
                }
            }
        }
        $zip->close();
    }
    return $rows;
}

// آپلود Excel - با فیلدهای جدید
if (isset($_POST['upload_excel'])) {
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['error'] = "فایل انتخاب کنید.";
        header("Location: customers.php");
        exit;
    }

    $file = $_FILES['excel_file']['tmp_name'];
    $fileName = $_FILES['excel_file']['name'];
    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    try {
        $rows = [];
        
        if ($fileExtension === 'xlsx') {
            $rows = readSimpleExcel($file);
            if ($rows === false) throw new Exception("فایل قابل خواندن نیست.");
        } elseif ($fileExtension === 'csv') {
            if (($handle = fopen($file, "r")) !== false) {
                while (($data = fgetcsv($handle)) !== false) {
                    $rows[] = $data;
                }
                fclose($handle);
            }
        } else {
            $_SESSION['error'] = "فقط xlsx یا csv";
            header("Location: customers.php");
            exit;
        }

        if (empty($rows)) {
            $_SESSION['error'] = "فایل خالی است.";
            header("Location: customers.php");
            exit;
        }

        $pdo->beginTransaction();
        
        $rowIndex = 0;
        $insertCount = 0;
        $updateCount = 0;
        $skipCount = 0;
        $newDevicesCount = 0;
        $newBrandsCount = 0;
        $newGroupsCount = 0;

        foreach ($rows as $row) {
            $rowIndex++;
            if ($rowIndex === 1) continue;

            // ترتیب: کد اشتراک، جنسیت، نام، دستگاه، آدرس، محله، موبایل، موبایل2، گروه، مارک، کد معرف، تاریخ ثبت‌نام، تاریخ خرید، توضیحات
            $subscription_code = trim($row[0] ?? '');
            $gender_text = trim($row[1] ?? '');
            $full_name = trim($row[2] ?? '');
            $device_name = trim($row[3] ?? '');
            $address = trim($row[4] ?? '');
            $neighborhood = trim($row[5] ?? '');
            $mobile = trim($row[6] ?? '');
            $phone2 = trim($row[7] ?? '');
            $group_name = trim($row[8] ?? '');
            $brand_name = trim($row[9] ?? '');
            $referral_code = trim($row[10] ?? '');
            $registration_date_jalali = trim($row[11] ?? getCurrentJalaliDate());
            $purchase_date_jalali = trim($row[12] ?? '');
            $notes = trim($row[13] ?? '');

            if ($full_name === '' || $subscription_code === '' || $mobile === '' || $address === '') {
                $skipCount++;
                continue;
            }

            $gender = 'male';
            if (in_array(strtolower($gender_text), ['خانم', 'female', 'زن'])) {
                $gender = 'female';
            }

            // ایجاد یا دریافت ID دستگاه
            $device_id = null;
            if ($device_name !== '') {
                $stmt = $pdo->prepare("SELECT id FROM `devices` WHERE name = ?");
                $stmt->execute([$device_name]);
                $existingDevice = $stmt->fetch();
                
                if ($existingDevice) {
                    $device_id = $existingDevice['id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO `devices` (name) VALUES (?)");
                    $stmt->execute([$device_name]);
                    $device_id = $pdo->lastInsertId();
                    $newDevicesCount++;
                }
            }

            // ایجاد یا دریافت ID مارک
            $brand_id = null;
            if ($brand_name !== '') {
                $stmt = $pdo->prepare("SELECT id FROM `brands` WHERE name = ?");
                $stmt->execute([$brand_name]);
                $existingBrand = $stmt->fetch();
                
                if ($existingBrand) {
                    $brand_id = $existingBrand['id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO `brands` (name) VALUES (?)");
                    $stmt->execute([$brand_name]);
                    $brand_id = $pdo->lastInsertId();
                    $newBrandsCount++;
                }
            }

            // ایجاد یا دریافت ID گروه
            $group_id = null;
            if ($group_name !== '') {
                $stmt = $pdo->prepare("SELECT id FROM `customer_groups` WHERE name = ?");
                $stmt->execute([$group_name]);
                $existingGroup = $stmt->fetch();
                
                if ($existingGroup) {
                    $group_id = $existingGroup['id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO `customer_groups` (name) VALUES (?)");
                    $stmt->execute([$group_name]);
                    $group_id = $pdo->lastInsertId();
                    $newGroupsCount++;
                }
            }

            $stmtCheck = $pdo->prepare("SELECT id FROM customers WHERE subscription_code = ?");
            $stmtCheck->execute([$subscription_code]);
            $existingCustomer = $stmtCheck->fetch();

            if ($existingCustomer) {
                $stmtUpdate = $pdo->prepare("UPDATE customers SET 
                    full_name = ?, gender = ?, mobile = ?, phone2 = ?, 
                    address = ?, neighborhood = ?, referral_code = ?, notes = ?, 
                    device_id = ?, brand_id = ?, group_id = ?,
                    registration_date_jalali = ?, purchase_date_jalali = ?
                    WHERE subscription_code = ?");
                $stmtUpdate->execute([
                    $full_name, $gender, $mobile, $phone2, 
                    $address, $neighborhood, $referral_code, $notes, 
                    $device_id, $brand_id, $group_id,
                    $registration_date_jalali, $purchase_date_jalali,
                    $subscription_code
                ]);
                $updateCount++;
            } else {
                $stmtInsert = $pdo->prepare("INSERT INTO customers 
                    (full_name, gender, subscription_code, mobile, phone2, address, neighborhood,
                     referral_code, notes, device_id, brand_id, group_id,
                     registration_date_jalali, purchase_date_jalali) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtInsert->execute([
                    $full_name, $gender, $subscription_code, $mobile, $phone2, 
                    $address, $neighborhood, $referral_code, $notes, $device_id, 
                    $brand_id, $group_id, $registration_date_jalali, $purchase_date_jalali
                ]);
                $insertCount++;
            }
        }

        $pdo->commit();
        
        $message = [];
        if ($insertCount > 0) $message[] = "$insertCount مشتری جدید";
        if ($updateCount > 0) $message[] = "$updateCount مشتری به‌روزرسانی شد";
        if ($skipCount > 0) $message[] = "$skipCount رد شد";
        if ($newDevicesCount > 0) $message[] = "$newDevicesCount دستگاه جدید";
        if ($newBrandsCount > 0) $message[] = "$newBrandsCount مارک جدید";
        if ($newGroupsCount > 0) $message[] = "$newGroupsCount گروه جدید";
        
        $_SESSION['message'] = "بارگذاری موفق: " . implode(" • ", $message);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error'] = "خطا: " . $e->getMessage();
    }
    
    header("Location: customers.php");
    exit;
}

// دریافت لیست‌ها (با کش)
$devices = $pdo->query("SELECT * FROM `devices` ORDER BY name")->fetchAll();
$brands = $pdo->query("SELECT * FROM `brands` ORDER BY name")->fetchAll();
$groups = $pdo->query("SELECT * FROM `customer_groups` ORDER BY name")->fetchAll();

$default_group_id = null;
foreach ($groups as $group) {
    if ($group['name'] === 'خانگی') {
        $default_group_id = $group['id'];
        break;
    }
}

// Pagination (بهینه‌سازی شده)
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 50;
$offset = ($page - 1) * $perPage;

$totalStmt = $pdo->query("SELECT COUNT(*) as total FROM customers");
$totalCustomers = $totalStmt->fetch()['total'];
$totalPages = ceil($totalCustomers / $perPage);

$stmt = $pdo->prepare("
    SELECT c.id, c.full_name, c.gender, c.subscription_code, c.mobile, c.phone2, 
           c.address, c.neighborhood, c.referral_code, c.notes,
           c.registration_date_jalali, c.purchase_date_jalali,
           d.name as device_name, b.name as brand_name, g.name as group_name 
    FROM customers c 
    LEFT JOIN `devices` d ON c.device_id = d.id 
    LEFT JOIN `brands` b ON c.brand_id = b.id 
    LEFT JOIN `customer_groups` g ON c.group_id = g.id 
    ORDER BY CAST(c.subscription_code AS UNSIGNED) DESC
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت مشتریان</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
  }
  .container { max-width: 1800px; margin: 0 auto; padding-top: 1rem; }
  .back-dashboard {
    position: fixed; top: 1.5rem; left: 1.5rem;
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white; padding: 0.75rem 1.25rem; border-radius: 1rem;
    font-weight: 700; text-decoration: none;
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
    transition: all 0.3s ease; z-index: 1000;
    display: flex; align-items: center; gap: 0.5rem;
  }
  .back-dashboard:hover { transform: translateY(-3px); }
  .header {
    text-align: center; margin-bottom: 2rem; background: white;
    border-radius: 2rem; padding: 2rem;
    box-shadow: 0 10px 40px rgba(16, 185, 129, 0.2);
  }
  h1 {
    font-weight: 900; font-size: 2.5rem;
    background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent;
    margin-bottom: 1rem;
  }
  .message {
    max-width: 900px; margin: 0 auto 1rem; padding: 1rem 1.5rem;
    border-radius: 1rem; font-weight: 700; text-align: center;
  }
  .success {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46; border: 2px solid #10b981;
  }
  .error {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c; border: 2px solid #ef4444;
  }
  .management-section {
    background: white; border-radius: 1.5rem; padding: 1.5rem;
    margin-bottom: 2rem; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
  }
  .management-tabs { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; flex-wrap: wrap; }
  .tab-btn {
    padding: 0.75rem 1.5rem; border: none; background: #f1f5f9;
    color: #64748b; border-radius: 0.75rem; font-weight: 600;
    cursor: pointer; transition: all 0.3s ease;
  }
  .tab-btn.active {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }
  .tab-content { display: none; }
  .tab-content.active { display: block; }
  .add-item-form { display: flex; gap: 1rem; margin-bottom: 1rem; }
  .add-item-form input { flex: 1; padding: 0.75rem; border: 2px solid #e2e8f0; border-radius: 0.75rem; }
  .add-item-btn {
    padding: 0.75rem 1.5rem; background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white; border: none; border-radius: 0.75rem; font-weight: 700;
    cursor: pointer; white-space: nowrap;
  }
  .items-list { display: flex; flex-wrap: wrap; gap: 0.5rem; }
  .item-tag {
    background: rgba(59, 130, 246, 0.1); color: #1e40af;
    padding: 0.5rem 1rem; border-radius: 0.5rem;
    font-size: 0.9rem; font-weight: 600;
  }
  .quick-toolbar { display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; justify-content: center; }
  .quick-btn {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white; padding: 1rem 1.5rem; border: none; border-radius: 1rem;
    font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
    display: flex; align-items: center; gap: 0.5rem; text-decoration: none;
  }
  .quick-btn.upload { background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); }
  .quick-btn.export { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
  .quick-btn.sample { background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); }
  .search-section { margin-bottom: 2rem; max-width: 1200px; margin-left: auto; margin-right: auto; }
  .search-filters { display: flex; gap: 0.5rem; margin-bottom: 1rem; justify-content: center; flex-wrap: wrap; }
  .filter-btn {
    padding: 0.75rem 1.5rem; border: 2px solid #e5e7eb; background: white;
    color: #64748b; border-radius: 0.75rem; font-weight: 600;
    cursor: pointer; transition: all 0.3s ease;
  }
  .filter-btn.active {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white; border-color: #10b981; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
  }
  .filter-btn:hover:not(.active) { border-color: #10b981; transform: translateY(-2px); }
  #search {
    width: 100%; padding: 1rem 1.5rem; font-size: 1.1rem;
    border-radius: 1.25rem; border: 2px solid #e2e8f0;
    background: white; transition: all 0.3s ease;
  }
  #search:focus { border-color: #10b981; box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1); outline: none; }
  .table-container { background: white; border-radius: 1rem; overflow: hidden; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); }
  table { width: 100%; border-collapse: collapse; }
  thead { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; }
  th { padding: 1rem 0.75rem; text-align: right; font-weight: 700; white-space: nowrap; font-size: 0.9rem; }
  tbody tr { border-bottom: 1px solid #e5e7eb; transition: background 0.2s ease; }
  tbody tr:hover { background: #f9fafb; }
  td { padding: 0.75rem; font-size: 0.9rem; vertical-align: top; }
  td:nth-child(5) { max-width: 200px; word-wrap: break-word; white-space: normal; }
  .actions { display: flex; gap: 0.5rem; }
  .btn-edit, .btn-delete {
    padding: 0.5rem 1rem; border: none; border-radius: 0.5rem;
    font-weight: 600; cursor: pointer; font-size: 0.85rem; transition: all 0.2s ease;
  }
  .btn-edit { background: #3b82f6; color: white; }
  .btn-delete { background: #ef4444; color: white; }
  .pagination { display: flex; justify-content: center; gap: 0.5rem; margin-top: 2rem; }
  .page-btn {
    padding: 0.5rem 1rem; background: white; border: 2px solid #e5e7eb;
    border-radius: 0.5rem; cursor: pointer; font-weight: 600;
    text-decoration: none; color: #1e293b; transition: all 0.2s ease;
  }
  .page-btn:hover:not(.active) { border-color: #10b981; }
  .page-btn.active {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white; border-color: #10b981;
  }
  .modal {
    display: none; position: fixed; z-index: 2000; left: 0; top: 0;
    width: 100%; height: 100%; background-color: rgba(0,0,0,0.6); backdrop-filter: blur(5px);
  }
  .modal-content {
    background: white; margin: 3% auto; padding: 2rem; border-radius: 1.5rem;
    width: 90%; max-width: 900px; max-height: 90vh; overflow-y: auto;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
  }
  .modal h2 { font-weight: 900; font-size: 1.5rem; margin-bottom: 1.5rem; color: #1f2937; }
  .form-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1rem; margin-bottom: 1.5rem;
  }
  .form-group { margin-bottom: 1.5rem; }
  .form-group label { display: block; margin-bottom: 0.75rem; font-weight: 700; color: #374151; }
  .form-group input, .form-group select, .form-group textarea {
    width: 100%; padding: 0.75rem; border: 2px solid #e2e8f0;
    border-radius: 0.75rem; font-family: 'Vazirmatn', sans-serif;
  }
  .form-group textarea { min-height: 100px; resize: vertical; }
  .modal-actions { display: flex; gap: 1rem; margin-top: 2rem; }
  .btn-save, .btn-cancel {
    flex: 1; padding: 1rem; border: none; border-radius: 0.75rem;
    font-weight: 700; cursor: pointer;
  }
  .btn-save { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; }
  .btn-cancel { background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%); color: white; }
  .file-info {
    background: #e0f2fe; border: 2px solid #0ea5e9; border-radius: 1rem;
    padding: 1.25rem; margin-top: 1rem; color: #0c4a6e;
  }
  .file-info h4 { margin-bottom: 0.75rem; font-weight: 700; color: #0369a1; }
  .file-info ul { margin: 0; padding-right: 1.5rem; }
  .file-info li { margin-bottom: 0.5rem; line-height: 1.6; }
  .excel-order {
    background: #f0fdf4; border: 2px solid #10b981; border-radius: 1rem;
    padding: 1rem; margin: 1rem 0;
  }
  .excel-order h5 {
    color: #065f46; font-weight: 700; margin-bottom: 0.75rem;
    display: flex; align-items: center; gap: 0.5rem;
  }
  .order-list {
    display: grid; grid-template-columns: repeat(2, 1fr);
    gap: 0.5rem; margin-top: 0.75rem;
  }
  .order-item {
    background: white; padding: 0.5rem 0.75rem; border-radius: 0.5rem;
    font-size: 0.85rem; font-weight: 600; color: #059669;
    border: 1px solid #10b981; display: flex; align-items: center; gap: 0.5rem;
  }
  .order-num {
    background: #10b981; color: white; width: 24px; height: 24px;
    border-radius: 50%; display: flex; align-items: center;
    justify-content: center; font-size: 0.75rem; font-weight: 700;
  }
  @media (max-width: 768px) {
    .table-container { overflow-x: auto; }
    th, td { font-size: 0.8rem; padding: 0.5rem; }
    .search-filters { justify-content: stretch; }
    .filter-btn { flex: 1; font-size: 0.8rem; padding: 0.5rem 0.75rem; }
    .order-list { grid-template-columns: 1fr; }
  }
  /* استایل دکمه وضعیت حساب */
.btn-status {
    padding: 0.5rem 1rem;
    background: #f59e0b;
    color: white;
    border: none;
    border-radius: 0.5rem;
    font-weight: 600;
    cursor: pointer;
    font-size: 0.85rem;
    transition: all 0.2s ease;
}
.btn-status:hover {
    background: #d97706;
}

/* استایل برای ردیف مشتری بدحساب */
tr.bad-debtor {
    background-color: #fef2f2 !important; /* پس زمینه قرمز بسیار روشن */
    border-left: 4px solid #ef4444; /* خط قرمز در سمت چپ */
}
tr.bad-debtor:hover {
    background-color: #fee2e2 !important; /* هنگام هاور تیره تر شود */
}

/* استایل برای ردیف مشتری خوش حساب */
tr.good-debtor {
    background-color: #f0fdf4 !important; /* پس زمینه سبز بسیار روشن */
    border-left: 4px solid #10b981; /* خط سبز در سمت چپ */
}
tr.good-debtor:hover {
    background-color: #dcfce7 !important;
}
</style>
</head>
<body>

<a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت
</a>

<div class="container">
  <div class="header">
    <h1><i class="fas fa-users"></i> مدیریت مشتریان</h1>
    
    <?php if (!empty($_SESSION['message'])): ?>
      <div class="message success">
        <i class="fas fa-check-circle"></i>
        <?= htmlspecialchars($_SESSION['message']) ?>
      </div>
      <?php unset($_SESSION['message']); ?>
    <?php endif; ?>
    
    <?php if (!empty($_SESSION['error'])): ?>
      <div class="message error">
        <i class="fas fa-exclamation-triangle"></i>
        <?= htmlspecialchars($_SESSION['error']) ?>
      </div>
      <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
  </div>

  <div class="management-section">
    <div class="management-tabs">
      <button class="tab-btn active" onclick="switchTab('devices')">
        <i class="fas fa-tools"></i> دستگاه‌ها
      </button>
      <button class="tab-btn" onclick="switchTab('brands')">
        <i class="fas fa-award"></i> مارک‌ها
      </button>
      <button class="tab-btn" onclick="switchTab('groups')">
        <i class="fas fa-users"></i> گروه‌ها
      </button>
    </div>

    <div id="devices-tab" class="tab-content active">
      <div class="add-item-form">
        <input type="text" id="new-device" placeholder="نام دستگاه...">
        <button class="add-item-btn" onclick="addItem('device')">
          <i class="fas fa-plus"></i> افزودن
        </button>
      </div>
      <div class="items-list">
        <?php if (empty($devices)): ?>
          <p style="color: #64748b;">هیچ دستگاهی ثبت نشده.</p>
        <?php else: ?>
          <?php foreach ($devices as $device): ?>
            <span class="item-tag"><?= htmlspecialchars($device['name']) ?></span>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div id="brands-tab" class="tab-content">
      <div class="add-item-form">
        <input type="text" id="new-brand" placeholder="نام مارک...">
        <button class="add-item-btn" onclick="addItem('brand')">
          <i class="fas fa-plus"></i> افزودن
        </button>
      </div>
      <div class="items-list">
        <?php if (empty($brands)): ?>
          <p style="color: #64748b;">هیچ مارکی ثبت نشده.</p>
        <?php else: ?>
          <?php foreach ($brands as $brand): ?>
            <span class="item-tag"><?= htmlspecialchars($brand['name']) ?></span>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div id="groups-tab" class="tab-content">
      <div class="add-item-form">
        <input type="text" id="new-group" placeholder="نام گروه...">
        <button class="add-item-btn" onclick="addItem('group')">
          <i class="fas fa-plus"></i> افزودن
        </button>
      </div>
      <div class="items-list">
        <?php foreach ($groups as $group): ?>
          <span class="item-tag"><?= htmlspecialchars($group['name']) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="quick-toolbar">
    <button type="button" class="quick-btn" onclick="openModal('addCustomer')">
      <i class="fas fa-user-plus"></i>
      افزودن مشتری
    </button>
    <button type="button" class="quick-btn upload" onclick="openModal('uploadFile')">
      <i class="fas fa-upload"></i>
      بارگذاری Excel
    </button>
    <a href="?export_excel=1" class="quick-btn export">
      <i class="fas fa-download"></i>
      خروجی Excel
    </a>
    <a href="?download_sample=1" class="quick-btn sample">
      <i class="fas fa-file-download"></i>
      دانلود نمونه
    </a>
  </div>

  <div class="search-section">
    <div class="search-filters">
      <button class="filter-btn" data-filter="name" onclick="setSearchFilter('name')">
        <i class="fas fa-user"></i> نام
      </button>
      <button class="filter-btn" data-filter="code" onclick="setSearchFilter('code')">
        <i class="fas fa-id-card"></i> کد اشتراک
      </button>
      <button class="filter-btn" data-filter="address" onclick="setSearchFilter('address')">
        <i class="fas fa-map-marker-alt"></i> آدرس
      </button>
      <button class="filter-btn" data-filter="neighborhood" onclick="setSearchFilter('neighborhood')">
        <i class="fas fa-home"></i> محله
      </button>
      <button class="filter-btn active" data-filter="mobile" onclick="setSearchFilter('mobile')">
        <i class="fas fa-mobile-alt"></i> شماره موبایل
      </button>
    </div>
    <input type="text" id="search" placeholder="جستجو براساس شماره موبایل...">
  </div>

  <div class="table-container">
    <table id="customersTable">
      <thead>
        <tr>
          <th>نام کامل</th>
          <th>کد اشتراک</th>
          <th>موبایل</th>
          <th>محله</th>
          <th>آدرس</th>
          <th>دستگاه</th>
          <th>مارک</th>
          <th>گروه</th>
          <th>تاریخ ثبت‌نام</th>
          <th>تاریخ خرید</th>
          <th>عملیات</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($customers) === 0): ?>
          <tr>
            <td colspan="11" style="text-align: center; padding: 2rem; color: #64748b;">
              هیچ مشتری‌ای ثبت نشده
            </td>
          </tr>
        <?php else: ?>
<?php foreach ($customers as $customer): ?>
<tr class="
    <?= ($customer['is_bad_debtor'] ?? 0) == 1 ? 'bad-debtor' : '' ?> 
    <?= ($customer['is_bad_debtor'] ?? 0) == 2 ? 'good-debtor' : '' ?>
">
              <td><?= htmlspecialchars($customer['full_name'] ?? '') ?></td>
              <td><?= htmlspecialchars($customer['subscription_code'] ?? '') ?></td>
              <td><?= htmlspecialchars($customer['mobile'] ?? '') ?></td>
              <td><?= htmlspecialchars($customer['neighborhood'] ?? '-') ?></td>
              <td><?= htmlspecialchars($customer['address'] ?? '') ?></td>
              <td><?= htmlspecialchars($customer['device_name'] ?? '-') ?></td>
              <td><?= htmlspecialchars($customer['brand_name'] ?? '-') ?></td>
              <td><?= htmlspecialchars($customer['group_name'] ?? '-') ?></td>
              <td><?= htmlspecialchars($customer['registration_date_jalali'] ?? '-') ?></td>
              <td><?= htmlspecialchars($customer['purchase_date_jalali'] ?? '-') ?></td>
          <td>
    <div class="actions">
        <button class="btn-edit" onclick="editCustomer(<?= $customer['id'] ?>)">
            <i class="fas fa-edit"></i>
        </button>
        <button class="btn-delete" onclick="deleteCustomer(<?= $customer['id'] ?>)">
            <i class="fas fa-trash"></i>
        </button>
        <!-- دکمه جدید برای تغییر وضعیت حساب -->
        <button class="btn-status" 
                onclick="setAccountStatus(<?= $customer['id'] ?>, <?= $customer['is_bad_debtor'] ?? 0 ?>)"
                title="تغییر وضعیت حساب">
            <i class="fas fa-money-bill-wave"></i>
        </button>
    </div>
         </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="pagination">
    <?php for ($i = 1; $i <= min($totalPages, 10); $i++): ?>
      <a href="?page=<?= $i ?>" class="page-btn <?= $page === $i ? 'active' : '' ?>">
        <?= $i ?>
      </a>
    <?php endfor; ?>
    <?php if ($totalPages > 10): ?>
      <span class="page-btn">...</span>
      <a href="?page=<?= $totalPages ?>" class="page-btn">
        <?= $totalPages ?>
      </a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Modal افزودن -->
<div id="addCustomerModal" class="modal">
  <div class="modal-content">
    <h2>افزودن مشتری جدید</h2>
    <form method="POST">
      <div class="form-grid">
        <div class="form-group">
          <label>نام کامل *</label>
          <input type="text" name="full_name" required>
        </div>
        
        <div class="form-group">
          <label>جنسیت *</label>
          <select name="gender" required>
            <option value="male">آقا</option>
            <option value="female">خانم</option>
          </select>
        </div>
        
        <div class="form-group">
          <label>کد اشتراک *</label>
          <input type="text" name="subscription_code" required>
        </div>
        
        <div class="form-group">
          <label>موبایل *</label>
          <input type="tel" name="mobile" required pattern="09\d{9}">
        </div>
        
        <div class="form-group">
          <label>موبایل 2</label>
          <input type="tel" name="phone2" pattern="09\d{9}">
        </div>
        
        <div class="form-group">
          <label>محله</label>
          <input type="text" name="neighborhood">
        </div>
        
        <div class="form-group">
          <label>کد معرف</label>
          <input type="text" name="referral_code">
        </div>
        
        <div class="form-group">
          <label>دستگاه</label>
          <select name="device_id">
            <option value="">انتخاب</option>
            <?php foreach ($devices as $device): ?>
              <option value="<?= $device['id'] ?>"><?= htmlspecialchars($device['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label>مارک</label>
          <select name="brand_id">
            <option value="">انتخاب</option>
            <?php foreach ($brands as $brand): ?>
              <option value="<?= $brand['id'] ?>"><?= htmlspecialchars($brand['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label>گروه</label>
          <select name="group_id">
            <option value="">انتخاب</option>
            <?php foreach ($groups as $group): ?>
              <option value="<?= $group['id'] ?>" <?= ($group['name'] === 'خانگی') ? 'selected' : '' ?>>
                <?= htmlspecialchars($group['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label>تاریخ ثبت‌نام (شمسی)</label>
          <input type="text" name="registration_date_jalali" value="<?= getCurrentJalaliDate() ?>" placeholder="1403/01/01">
        </div>
        
        <div class="form-group">
          <label>تاریخ خرید (شمسی)</label>
          <input type="text" name="purchase_date_jalali" placeholder="1403/01/01">
        </div>
      </div>
      
      <div class="form-group">
        <label>آدرس *</label>
        <input type="text" name="address" required>
      </div>
      
      <div class="form-group">
        <label>توضیحات</label>
        <textarea name="notes"></textarea>
      </div>
      
      <div class="modal-actions">
        <button type="submit" name="add_customer" class="btn-save">
          ذخیره
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('addCustomer')">
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal ویرایش -->
<div id="editCustomerModal" class="modal">
  <div class="modal-content">
    <h2>ویرایش مشتری</h2>
    <form method="POST">
      <input type="hidden" name="customer_id" id="edit_customer_id">
      
      <div class="form-grid">
        <div class="form-group">
          <label>نام کامل *</label>
          <input type="text" name="full_name" id="edit_full_name" required>
        </div>
        
        <div class="form-group">
          <label>جنسیت *</label>
          <select name="gender" id="edit_gender" required>
            <option value="male">آقا</option>
            <option value="female">خانم</option>
          </select>
        </div>
        
        <div class="form-group">
          <label>کد اشتراک *</label>
          <input type="text" name="subscription_code" id="edit_subscription_code" required>
        </div>
        
        <div class="form-group">
          <label>موبایل *</label>
          <input type="tel" name="mobile" id="edit_mobile" required pattern="09\d{9}">
        </div>
        
        <div class="form-group">
          <label>موبایل 2</label>
          <input type="tel" name="phone2" id="edit_phone2" pattern="09\d{9}">
        </div>
        
        <div class="form-group">
          <label>محله</label>
          <input type="text" name="neighborhood" id="edit_neighborhood">
        </div>
        
        <div class="form-group">
          <label>کد معرف</label>
          <input type="text" name="referral_code" id="edit_referral_code">
        </div>
        
        <div class="form-group">
          <label>دستگاه</label>
          <select name="device_id" id="edit_device_id">
            <option value="">انتخاب</option>
            <?php foreach ($devices as $device): ?>
              <option value="<?= $device['id'] ?>"><?= htmlspecialchars($device['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label>مارک</label>
          <select name="brand_id" id="edit_brand_id">
            <option value="">انتخاب</option>
            <?php foreach ($brands as $brand): ?>
              <option value="<?= $brand['id'] ?>"><?= htmlspecialchars($brand['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label>گروه</label>
          <select name="group_id" id="edit_group_id">
            <option value="">انتخاب</option>
            <?php foreach ($groups as $group): ?>
              <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label>تاریخ ثبت‌نام (شمسی)</label>
          <input type="text" name="registration_date_jalali" id="edit_registration_date_jalali" placeholder="1403/01/01">
        </div>
        
        <div class="form-group">
          <label>تاریخ خرید (شمسی)</label>
          <input type="text" name="purchase_date_jalali" id="edit_purchase_date_jalali" placeholder="1403/01/01">
        </div>
      </div>
      
      <div class="form-group">
        <label>آدرس *</label>
        <input type="text" name="address" id="edit_address" required>
      </div>
      
      <div class="form-group">
        <label>توضیحات</label>
        <textarea name="notes" id="edit_notes"></textarea>
      </div>
      
      <div class="modal-actions">
        <button type="submit" name="edit_customer" class="btn-save">
          به‌روزرسانی
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('editCustomer')">
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal آپلود -->
<div id="uploadFileModal" class="modal">
  <div class="modal-content">
    <h2>بارگذاری Excel</h2>
    <form method="POST" enctype="multipart/form-data">
      <div class="form-group">
        <label>فایل Excel یا CSV</label>
        <input type="file" name="excel_file" accept=".xlsx,.csv" required>
      </div>
      
      <div class="excel-order">
        <h5><i class="fas fa-list-ol"></i> ترتیب ستون‌های Excel:</h5>
        <div class="order-list">
          <div class="order-item"><span class="order-num">1</span> کد اشتراک</div>
          <div class="order-item"><span class="order-num">2</span> جنسیت</div>
          <div class="order-item"><span class="order-num">3</span> نام کامل</div>
          <div class="order-item"><span class="order-num">4</span> دستگاه</div>
          <div class="order-item"><span class="order-num">5</span> آدرس</div>
          <div class="order-item"><span class="order-num">6</span> محله</div>
          <div class="order-item"><span class="order-num">7</span> موبایل</div>
          <div class="order-item"><span class="order-num">8</span> موبایل 2</div>
          <div class="order-item"><span class="order-num">9</span> گروه</div>
          <div class="order-item"><span class="order-num">10</span> مارک</div>
          <div class="order-item"><span class="order-num">11</span> کد معرف</div>
          <div class="order-item"><span class="order-num">12</span> تاریخ ثبت‌نام</div>
          <div class="order-item"><span class="order-num">13</span> تاریخ خرید</div>
          <div class="order-item"><span class="order-num">14</span> توضیحات</div>
        </div>
      </div>
      
      <div class="file-info">
        <h4><i class="fas fa-info-circle"></i> راهنما:</h4>
        <ul>
          <li><strong>فرمت فایل:</strong> Excel (.xlsx) یا CSV (.csv)</li>
          <li><strong>ردیف اول:</strong> عنوان ستون‌ها (نادیده گرفته می‌شود)</li>
          <li><strong>فیلدهای الزامی:</strong> کد اشتراک، نام کامل، آدرس، موبایل</li>
          <li><strong>تاریخ:</strong> به فرمت شمسی (مثال: 1403/01/15)</li>
          <li><strong>ویژگی هوشمند:</strong>
            <ul style="margin-top: 0.5rem;">
              <li>✓ اگر کد اشتراک تکراری بود → به‌روزرسانی می‌شود</li>
              <li>✓ اگر دستگاه/مارک/گروه وجود نداشت → خودکار ایجاد می‌شود</li>
            </ul>
          </li>
          <li><strong>توصیه:</strong> ابتدا "دانلود نمونه" را بزنید و فرمت را مشاهده کنید</li>
        </ul>
      </div>
      
      <div class="modal-actions">
        <button type="submit" name="upload_excel" class="btn-save">
          <i class="fas fa-upload"></i> بارگذاری
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('uploadFile')">
          <i class="fas fa-times"></i> انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<script>
let currentSearchType = 'mobile';
let searchTimeout;

function openModal(type) {
  document.getElementById(type + 'Modal').style.display = 'block';
  document.body.style.overflow = 'hidden';
}

function closeModal(type) {
  document.getElementById(type + 'Modal').style.display = 'none';
  document.body.style.overflow = 'auto';
}

window.onclick = function(event) {
  if (event.target.classList.contains('modal')) {
    event.target.style.display = 'none';
    document.body.style.overflow = 'auto';
  }
}

function switchTab(tabName) {
  document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
  document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
  
  event.target.classList.add('active');
  document.getElementById(tabName + '-tab').classList.add('active');
}

function setSearchFilter(type) {
  currentSearchType = type;
  
  document.querySelectorAll('.filter-btn').forEach(btn => {
    btn.classList.remove('active');
  });
  document.querySelector(`[data-filter="${type}"]`).classList.add('active');
  
  const searchInput = document.getElementById('search');
  const placeholders = {
    'name': 'جستجو براساس نام...',
    'code': 'جستجو براساس کد اشتراک...',
    'address': 'جستجو براساس آدرس...',
    'neighborhood': 'جستجو براساس محله...',
    'mobile': 'جستجو براساس شماره موبایل...'
  };
  searchInput.placeholder = placeholders[type];
  
  if (searchInput.value.trim()) {
    performSearch();
  }
}

function performSearch() {
  const query = document.getElementById('search').value.trim();
  
  if (query.length === 0) {
    location.href = 'customers.php';
    return;
  }
  
  fetch(`customers.php?ajax_search=1&q=${encodeURIComponent(query)}&type=${currentSearchType}`)
    .then(response => response.json())
    .then(data => {
      updateTable(data.customers);
      const pagination = document.querySelector('.pagination');
      if (pagination) {
        pagination.style.display = 'none';
      }
    })
    .catch(error => {
      console.error('خطا:', error);
    });
}

document.getElementById('search').addEventListener('input', function() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(performSearch, 300);
});

function updateTable(customers) {
  const tbody = document.querySelector('#customersTable tbody');
  
  if (customers.length === 0) {
    tbody.innerHTML = '<tr><td colspan="11" style="text-align: center; padding: 2rem; color: #64748b;">نتیجه‌ای یافت نشد</td></tr>';
    return;
  }
  
  tbody.innerHTML = customers.map(c => `
    <tr>
      <td>${c.full_name || ''}</td>
      <td>${c.subscription_code || ''}</td>
      <td>${c.mobile || ''}</td>
      <td>${c.neighborhood || '-'}</td>
      <td>${c.address || ''}</td>
      <td>${c.device_name || '-'}</td>
      <td>${c.brand_name || '-'}</td>
      <td>${c.group_name || '-'}</td>
      <td>${c.registration_date_jalali || '-'}</td>
      <td>${c.purchase_date_jalali || '-'}</td>
      <td>
        <div class="actions">
          <button class="btn-edit" onclick="editCustomer(${c.id})">
            <i class="fas fa-edit"></i>
          </button>
          <button class="btn-delete" onclick="deleteCustomer(${c.id})">
            <i class="fas fa-trash"></i>
          </button>
        </div>
      </td>
    </tr>
  `).join('');
}

function addItem(type) {
  const input = document.getElementById('new-' + type);
  const name = input.value.trim();
  
  if (!name) {
    alert('نام را وارد کنید');
    return;
  }
  
  const formData = new FormData();
  formData.append('ajax_action', 'add_' + type);
  formData.append('name', name);
  
  fetch('customers.php', {
    method: 'POST',
    body: formData
  })
  .then(response => response.json())
  .then(data => {
    if (data.success) {
      location.reload();
    } else {
      alert(data.error);
    }
  });
}

function editCustomer(id) {
  const formData = new FormData();
  formData.append('action', 'get_customer');
  formData.append('customer_id', id);
  
  fetch('customers.php', {
    method: 'POST',
    body: formData
  })
  .then(response => response.json())
  .then(data => {
    if (data.success && data.customer) {
      const c = data.customer;
      document.getElementById('edit_customer_id').value = c.id;
      document.getElementById('edit_full_name').value = c.full_name || '';
      document.getElementById('edit_gender').value = c.gender || 'male';
      document.getElementById('edit_subscription_code').value = c.subscription_code || '';
      document.getElementById('edit_mobile').value = c.mobile || '';
      document.getElementById('edit_phone2').value = c.phone2 || '';
      document.getElementById('edit_neighborhood').value = c.neighborhood || '';
      document.getElementById('edit_referral_code').value = c.referral_code || '';
      document.getElementById('edit_address').value = c.address || '';
      document.getElementById('edit_notes').value = c.notes || '';
      document.getElementById('edit_device_id').value = c.device_id || '';
      document.getElementById('edit_brand_id').value = c.brand_id || '';
      document.getElementById('edit_group_id').value = c.group_id || '';
      document.getElementById('edit_registration_date_jalali').value = c.registration_date_jalali || '';
      document.getElementById('edit_purchase_date_jalali').value = c.purchase_date_jalali || '';
      
      openModal('editCustomer');
    }
  });
}

function deleteCustomer(id) {
    // از کاربر رمز را بپرس
    const enteredPassword = prompt("🔐 برای حذف مشتری، لطفاً رمز امنیتی را وارد کنید:");
    
    // اگر کاربر روی cancel کلیک کرد یا چیزی وارد نکرد
    if (enteredPassword === null || enteredPassword === "") {
        alert("عملیات حذف لغو شد.");
        return; // خارج شو
    }
    
    // اگر رمز اشتباه بود
    if (enteredPassword !== "ALireza12380@@") {
        alert("رمز امنیتی نادرست است. عملیات حذف انجام نشد.");
        return; // خارج شو
    }
    
    // اگر به اینجا رسیدیم، یعنی رمز صحیح بود. تایید نهایی بگیر
    if (!confirm("آیا مطمئنید که می‌خواهید این مشتری را حذف کنید؟")) {
        return; // اگر کاربر انصراف داد، خارج شو
    }
    
    // اگر همه چیز ok بود، درخواست حذف را به سرور بفرست
    const formData = new FormData();
    formData.append('action', 'delete_customer');
    formData.append('customer_id', id);
    
    fetch('customers.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert("مشتری با موفقیت حذف شد.");
            location.reload(); // صفحه را رفرش کن
        } else {
            alert("خطا در حذف مشتری");
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert("خطایی رخ داد.");
    });
}

document.querySelectorAll('input[type="tel"]').forEach(input => {
  input.addEventListener('input', function() {
    let value = this.value.replace(/\D/g, '');
    if (value.length > 11) value = value.slice(0, 11);
    if (value.length > 0 && !value.startsWith('09')) {
      if (value.startsWith('9')) value = '0' + value;
    }
    this.value = value;
  });
});
// تابع تغییر وضعیت حساب مشتری
function setAccountStatus(customerId, currentStatus) {
    // چرخش بین وضعیت‌ها: 0 -> 1 -> 2 -> 0
    const newStatus = (currentStatus + 1) % 3;
    
    const statusMessages = [
        'وضعیت حساب: خنثی',
        'وضعیت حساب: بدحساب ❌',
        'وضعیت حساب: خوش‌حساب ✅'
    ];
    
    if (!confirm('آیا می‌خواهید وضعیت حساب را به "' + statusMessages[newStatus] + '" تغییر دهید؟')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'set_account_status');
    formData.append('customer_id', customerId);
    formData.append('status', newStatus);
    
    fetch('customers.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert(data.message);
            location.reload(); // رفرش صفحه برای اعمال تغییرات
        } else {
            alert('خطا: ' + data.error);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('خطایی رخ داد.');
    });
}
</script>

</body>
</html>