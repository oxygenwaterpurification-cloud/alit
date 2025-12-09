<?php
session_start();
require "config.php";

// بروزرسانی ساختار جدول products - اضافه کردن ستون‌های آلارم و گارانتی
try {
    $check = $pdo->query("SHOW COLUMNS FROM products LIKE 'alarm_months'");
    if ($check->rowCount() === 0) {
        $pdo->exec("ALTER TABLE products ADD COLUMN alarm_months INT DEFAULT NULL");
    }
} catch (Exception $e) {
    // ستون از قبل موجود است
}

try {
    $check = $pdo->query("SHOW COLUMNS FROM products LIKE 'warranty_months'");
    if ($check->rowCount() === 0) {
        $pdo->exec("ALTER TABLE products ADD COLUMN warranty_months INT DEFAULT NULL");
    }
} catch (Exception $e) {
    // ستون از قبل موجود است
}

// بروزرسانی ساختار جدول product_prices
try {
    $check = $pdo->query("SHOW COLUMNS FROM product_prices LIKE 'partner_price'");
    if ($check->rowCount() === 0) {
        $pdo->exec("ALTER TABLE product_prices ADD COLUMN partner_price INT DEFAULT NULL");
    }
} catch (Exception $e) {
    // ستون از قبل موجود است
}

// بررسی نقش برای لینک بازگشت
$dashboard_link = "login.php";
if (isset($_SESSION["role"])) {
    if ($_SESSION["role"] === "admin") {
        $dashboard_link = "admin_dashboard.php";
    } elseif ($_SESSION["role"] === "technician") {
        $dashboard_link = "technician_dashboard.php";
    }
}

// تابع خواندن فایل Excel - بهینه‌سازی شده
function readSimpleExcel($filePath) {
    $rows = [];
    $zip = new ZipArchive();
    if ($zip->open($filePath) === TRUE) {
        $sharedStrings = [];
        if (($sharedStringsXML = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $xml = simplexml_load_string($sharedStringsXML);
            foreach ($xml->si as $si) {
                $sharedStrings[] = (string)$si->t;
            }
        }
        
        if (($worksheetXML = $zip->getFromName('xl/worksheets/sheet1.xml')) !== false) {
            $xml = simplexml_load_string($worksheetXML);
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
        $zip->close();
    }
    return $rows;
}

// حذف دسته‌بندی با AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_category') {
    $category_id = (int)($_POST['category_id'] ?? 0);
    if ($category_id > 0) {
        try {
            $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
            $stmtCheck->execute([$category_id]);
            $productCount = $stmtCheck->fetchColumn();
            
            if ($productCount > 0) {
                http_response_code(400);
                echo json_encode(['error' => "ابتدا محصولات موجود در این دسته‌بندی را حذف کنید. ($productCount محصول)"]);
            } else {
                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$category_id]);
                echo json_encode(['success' => true]);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'خطا در حذف دسته‌بندی: ' . $e->getMessage()]);
        }
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'شناسه دسته‌بندی نامعتبر است']);
    }
    exit;
}

// ویرایش دسته‌بندی با AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_category') {
    $category_id = (int)($_POST['category_id'] ?? 0);
    $category_name = trim($_POST['category_name'] ?? '');
    
    if ($category_id > 0 && $category_name !== '') {
        try {
            $stmt = $pdo->prepare("UPDATE categories SET name = ? WHERE id = ?");
            $stmt->execute([$category_name, $category_id]);
            echo json_encode(['success' => true, 'name' => $category_name]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'خطا در ویرایش دسته‌بندی: ' . $e->getMessage()]);
        }
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'اطلاعات نامعتبر']);
    }
    exit;
}

// جستجوی سریع محصولات با AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'search_products') {
    $search = trim($_POST['search'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0);
    
    $whereClause = "WHERE 1=1";
    $params = [];
    
    if ($search !== '') {
        $whereClause .= " AND p.name LIKE ?";
        $params[] = "%$search%";
    }
    
    if ($category_id > 0) {
        $whereClause .= " AND p.category_id = ?";
        $params[] = $category_id;
    }
    
    $limit = 50;
    $stmt = $pdo->prepare("SELECT p.id AS product_id, p.name, p.category_id, p.alarm_months, p.warranty_months, c.name AS category_name, 
        pp.id AS price_id, pp.price, pp.partner_price
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN product_prices pp ON p.id = pp.product_id
        $whereClause
        ORDER BY c.name, p.name, pp.price DESC
        LIMIT $limit");
    
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $products = [];
    foreach ($rows as $row) {
        $pid = $row['product_id'];
        if (!isset($products[$pid])) {
            $products[$pid] = [
                'id' => $pid,
                'name' => $row['name'],
                'category_id' => $row['category_id'] ?? 0,
                'category_name' => $row['category_name'] ?? 'بدون دسته‌بندی',
                'alarm_months' => $row['alarm_months'],
                'warranty_months' => $row['warranty_months'],
                'prices' => []
            ];
        }
        if ($row['price_id']) {
            $products[$pid]['prices'][] = [
                'price_id' => $row['price_id'],
                'price' => $row['price'],
                'partner_price' => $row['partner_price']
            ];
        }
    }
    
    echo json_encode(['products' => array_values($products)]);
    exit;
}

// افزایش درصدی قیمت‌ها
if (isset($_POST['apply_percentage'])) {
    $percentage = (float)($_POST['percentage'] ?? 0);
    $apply_to_partner = isset($_POST['apply_to_partner']) ? 1 : 0;
    
    if ($percentage != 0) {
        try {
            $pdo->beginTransaction();
            
            if ($apply_to_partner) {
                $stmt = $pdo->prepare("UPDATE product_prices SET partner_price = ROUND(partner_price * (1 + ?/100)) WHERE partner_price IS NOT NULL");
                $stmt->execute([$percentage]);
            } else {
                $stmt = $pdo->prepare("UPDATE product_prices SET price = ROUND(price * (1 + ?/100))");
                $stmt->execute([$percentage]);
            }
            
            $pdo->commit();
            $_SESSION['message'] = "قیمت‌ها با درصد " . $percentage . "% بروزرسانی شدند.";
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "خطا در بروزرسانی قیمت‌ها: " . $e->getMessage();
        }
    }
    header("Location: inventory.php");
    exit;
}

// افزودن دسته‌بندی جدید
if (isset($_POST['add_category'])) {
    $category_name = trim($_POST['category_name'] ?? '');
    if ($category_name === '') {
        $_SESSION['error'] = "نام دسته‌بندی را وارد کنید.";
        header("Location: inventory.php");
        exit;
    }
    try {
        $stmt = $pdo->prepare("INSERT INTO categories (name) VALUES (?)");
        $stmt->execute([$category_name]);
        $_SESSION['message'] = "دسته‌بندی با موفقیت اضافه شد.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا در افزودن دسته‌بندی: " . $e->getMessage();
    }
    header("Location: inventory.php");
    exit;
}

// حذف محصول با AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_product') {
    $product_id = (int)($_POST['product_id'] ?? 0);
    if ($product_id > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$product_id]);
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'خطا در حذف محصول: ' . $e->getMessage()]);
        }
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'شناسه محصول نامعتبر است']);
    }
    exit;
}

// ویرایش محصول با AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_product') {
    $product_id = (int)($_POST['product_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0);
    $alarm_months = $_POST['alarm_months'] !== '' ? (int)$_POST['alarm_months'] : null;
    $warranty_months = $_POST['warranty_months'] !== '' ? (int)$_POST['warranty_months'] : null;
    $prices = json_decode($_POST['prices'] ?? '[]', true);

    if ($product_id > 0 && $name !== '' && $category_id > 0) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("UPDATE products SET name = ?, category_id = ?, alarm_months = ?, warranty_months = ? WHERE id = ?");
            $stmt->execute([$name, $category_id, $alarm_months, $warranty_months, $product_id]);

            $stmtDel = $pdo->prepare("DELETE FROM product_prices WHERE product_id = ?");
            $stmtDel->execute([$product_id]);

            $stmtIns = $pdo->prepare("INSERT INTO product_prices (product_id, price, partner_price) VALUES (?, ?, ?)");
            foreach ($prices as $p) {
                $price = (int)($p['price'] ?? 0);
                $partner_price = isset($p['partner_price']) && $p['partner_price'] !== '' ? (int)$p['partner_price'] : null;
                if ($price > 0) {
                    $stmtIns->execute([$product_id, $price, $partner_price]);
                }
            }

            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => 'خطا در ذخیره تغییرات: ' . $e->getMessage()]);
        }
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'اطلاعات نامعتبر']);
    }
    exit;
}

// افزودن محصول دستی
if (isset($_POST['add_product'])) {
    $product_name = trim($_POST['product_name'] ?? '');
    $prices = $_POST['prices'] ?? [];
    $partner_prices = $_POST['partner_prices'] ?? [];
    $category_id = (int)($_POST['category_id'] ?? 0);
    $alarm_months = $_POST['alarm_months'] !== '' ? (int)$_POST['alarm_months'] : null;
    $warranty_months = $_POST['warranty_months'] !== '' ? (int)$_POST['warranty_months'] : null;

    if ($product_name === '') {
        $_SESSION['error'] = "نام محصول را وارد کنید.";
        header("Location: inventory.php");
        exit;
    }

    $stmtCheckCat = $pdo->prepare("SELECT id FROM categories WHERE id = ?");
    $stmtCheckCat->execute([$category_id]);
    if (!$stmtCheckCat->fetch()) {
        $_SESSION['error'] = "دسته‌بندی نامعتبر است.";
        header("Location: inventory.php");
        exit;
    }

    $filtered_prices = [];
    foreach ($prices as $index => $price) {
        $price = (int)$price;
        $partner_price = isset($partner_prices[$index]) && $partner_prices[$index] !== '' ? (int)$partner_prices[$index] : null;
        if ($price > 0) {
            $filtered_prices[] = ['price' => $price, 'partner_price' => $partner_price];
        }
    }

    if (count($filtered_prices) === 0) {
        $_SESSION['error'] = "حداقل یک قیمت معتبر وارد کنید.";
        header("Location: inventory.php");
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO products (name, category_id, alarm_months, warranty_months) VALUES (?, ?, ?, ?)");
        $stmt->execute([$product_name, $category_id, $alarm_months, $warranty_months]);
        $product_id = $pdo->lastInsertId();

        $stmtPrice = $pdo->prepare("INSERT INTO product_prices (product_id, price, partner_price) VALUES (?, ?, ?)");
        foreach ($filtered_prices as $p) {
            $stmtPrice->execute([$product_id, $p['price'], $p['partner_price']]);
        }

        $pdo->commit();
        $_SESSION['message'] = "محصول با موفقیت اضافه شد.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "خطا در افزودن محصول: " . $e->getMessage();
    }
    header("Location: inventory.php");
    exit;
}

// آپلود و پردازش فایل Excel
if (isset($_POST['upload_excel'])) {
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['error'] = "فایل Excel معتبر انتخاب کنید.";
        header("Location: inventory.php");
        exit;
    }

    $file = $_FILES['excel_file']['tmp_name'];
    $fileName = $_FILES['excel_file']['name'];
    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    try {
        $rows = [];
        
        if ($fileExtension === 'xlsx') {
            $rows = readSimpleExcel($file);
        } elseif ($fileExtension === 'csv') {
            if (($handle = fopen($file, "r")) !== false) {
                while (($data = fgetcsv($handle)) !== false) {
                    $rows[] = $data;
                }
                fclose($handle);
            }
        } else {
            $_SESSION['error'] = "فقط فایل‌های Excel (.xlsx) یا CSV پذیرفته می‌شوند.";
            header("Location: inventory.php");
            exit;
        }

        if (empty($rows)) {
            $_SESSION['error'] = "فایل خالی است یا قابل خواندن نیست.";
            header("Location: inventory.php");
            exit;
        }

        $pdo->beginTransaction();
        
        $successCount = 0;
        $updateCount = 0;
        $skipCount = 0;
        $rowIndex = 0;

        foreach ($rows as $row) {
            $rowIndex++;
            
            if ($rowIndex === 1) {
                continue;
            }

            if (count($row) < 3) {
                $skipCount++;
                continue;
            }

            // فرمت: نام | قیمت عادی | قیمت همکار | دسته | ماه آلارم | ماه گارانتی
            $product_name = trim($row[0] ?? '');
            $price = (int)($row[1] ?? 0);
            $partner_price = isset($row[2]) && trim($row[2]) !== '' ? (int)$row[2] : null;
            $category_name = trim($row[3] ?? '');
            $alarm_months = isset($row[4]) && trim($row[4]) !== '' ? (int)$row[4] : null;
            $warranty_months = isset($row[5]) && trim($row[5]) !== '' ? (int)$row[5] : null;

            if ($product_name === '' || $price <= 0 || $category_name === '') {
                $skipCount++;
                continue;
            }

            $stmtCatCheck = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
            $stmtCatCheck->execute([$category_name]);
            $category = $stmtCatCheck->fetch(PDO::FETCH_ASSOC);

            if ($category) {
                $category_id = $category['id'];
            } else {
                $stmtCatInsert = $pdo->prepare("INSERT INTO categories (name) VALUES (?)");
                $stmtCatInsert->execute([$category_name]);
                $category_id = $pdo->lastInsertId();
            }

            $stmtCheck = $pdo->prepare("SELECT id FROM products WHERE name = ? AND category_id = ?");
            $stmtCheck->execute([$product_name, $category_id]);
            $product = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($product) {
                $product_id = $product['id'];
                
                $stmtUpdate = $pdo->prepare("UPDATE products SET alarm_months = ?, warranty_months = ? WHERE id = ?");
                $stmtUpdate->execute([$alarm_months, $warranty_months, $product_id]);
                
                $stmtDelOld = $pdo->prepare("DELETE FROM product_prices WHERE product_id = ?");
                $stmtDelOld->execute([$product_id]);
                
                $updateCount++;
            } else {
                $stmtInsert = $pdo->prepare("INSERT INTO products (name, category_id, alarm_months, warranty_months) VALUES (?, ?, ?, ?)");
                $stmtInsert->execute([$product_name, $category_id, $alarm_months, $warranty_months]);
                $product_id = $pdo->lastInsertId();
                
                $successCount++;
            }

            $stmtPrice = $pdo->prepare("INSERT INTO product_prices (product_id, price, partner_price) VALUES (?, ?, ?)");
            $stmtPrice->execute([$product_id, $price, $partner_price]);
        }
        
        $pdo->commit();
        
        $message = "فایل با موفقیت پردازش شد.";
        if ($successCount > 0) $message .= " $successCount محصول جدید اضافه شد.";
        if ($updateCount > 0) $message .= " $updateCount محصول بروزرسانی شد.";
        if ($skipCount > 0) $message .= " $skipCount ردیف رد شد.";
        
        $_SESSION['message'] = $message;

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "خطا در پردازش فایل: " . $e->getMessage();
    }
    header("Location: inventory.php");
    exit;
}

$stmtCat = $pdo->query("SELECT id, name FROM categories ORDER BY name");
$categories = $stmtCat->fetchAll(PDO::FETCH_ASSOC);

$filter_category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;

$initialProducts = [];
$limit = 30;

if ($filter_category_id > 0) {
    $stmt = $pdo->prepare("SELECT p.id AS product_id, p.name, p.category_id, p.alarm_months, p.warranty_months, c.name AS category_name, 
        pp.id AS price_id, pp.price, pp.partner_price
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN product_prices pp ON p.id = pp.product_id
        WHERE p.category_id = ?
        ORDER BY p.name, pp.price DESC
        LIMIT 30");
    $stmt->execute([$filter_category_id]);
} else {
    $stmt = $pdo->prepare("SELECT p.id AS product_id, p.name, p.category_id, p.alarm_months, p.warranty_months, c.name AS category_name, 
        pp.id AS price_id, pp.price, pp.partner_price
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN product_prices pp ON p.id = pp.product_id
        ORDER BY c.name, p.name, pp.price DESC
        LIMIT 30");
    $stmt->execute();
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$products = [];
foreach ($rows as $row) {
    $pid = $row['product_id'];
    if (!isset($products[$pid])) {
        $products[$pid] = [
            'id' => $pid,
            'name' => $row['name'],
            'category_id' => $row['category_id'] ?? 0,
            'category_name' => $row['category_name'] ?? 'بدون دسته‌بندی',
            'alarm_months' => $row['alarm_months'],
            'warranty_months' => $row['warranty_months'],
            'prices' => []
        ];
    }
    if ($row['price_id']) {
        $products[$pid]['prices'][] = [
            'price_id' => $row['price_id'],
            'price' => $row['price'],
            'partner_price' => $row['partner_price']
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت انبار سریع</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;900&display=swap');

  * {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
  }

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 50%, #e0f2fe 100%);
    min-height: 100vh;
    color: #1e293b;
    line-height: 1.6;
  }

  * {
    will-change: auto;
  }

  .animate-fast {
    transition: all 0.15s cubic-bezier(0.4, 0, 0.2, 1);
  }

  .animate-medium {
    transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
  }

  .main-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 1rem;
  }

  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.2);
  }

  .header h1 {
    font-size: 2rem;
    font-weight: 900;
    background: linear-gradient(135deg, #22c55e 0%, #059669 50%, #3b82f6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }

  .back-btn {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 1rem 2rem;
    border-radius: 1rem;
    text-decoration: none;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    transition: all 0.2s ease;
  }

  .back-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .toolbar {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1rem;
    margin-bottom: 2rem;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    border-radius: 1.25rem;
    padding: 1.5rem;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
  }

  .toolbar-btn {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    padding: 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 3px 12px rgba(34, 197, 94, 0.3);
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }

  .toolbar-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 20px rgba(34, 197, 94, 0.4);
  }

  .toolbar-btn.secondary {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    box-shadow: 0 3px 12px rgba(59, 130, 246, 0.3);
  }

  .toolbar-btn.secondary:hover {
    box-shadow: 0 5px 20px rgba(59, 130, 246, 0.4);
  }

  .toolbar-btn.accent {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    box-shadow: 0 3px 12px rgba(139, 92, 246, 0.3);
  }

  .toolbar-btn.accent:hover {
    box-shadow: 0 5px 20px rgba(139, 92, 246, 0.4);
  }

  .toolbar-btn.warning {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    box-shadow: 0 3px 12px rgba(245, 158, 11, 0.3);
  }

  .toolbar-btn.warning:hover {
    box-shadow: 0 5px 20px rgba(245, 158, 11, 0.4);
  }

  .filters-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.25rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 1rem;
    align-items: center;
  }

  .search-container {
    position: relative;
  }

  .search-input {
    width: 100%;
    padding: 1rem 3rem 1rem 1rem;
    font-size: 1.1rem;
    border-radius: 1rem;
    border: 2px solid #e2e8f0;
    background: white;
    transition: all 0.2s ease;
    font-weight: 500;
  }

  .search-input:focus {
    border-color: #22c55e;
    box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.1);
    outline: none;
  }

  .search-icon {
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #64748b;
  }

  .category-select {
    padding: 1rem;
    border-radius: 1rem;
    border: 2px solid #e2e8f0;
    background: white;
    font-weight: 600;
    min-width: 200px;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .category-select:focus {
    border-color: #22c55e;
    box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.1);
    outline: none;
  }

  .categories-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.25rem;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
  }

  .categories-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-top: 1rem;
  }

  .category-chip {
    background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
    color: #0c4a6e;
    padding: 0.5rem 1rem;
    border-radius: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    border: 1px solid #7dd3fc;
    user-select: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    position: relative;
  }

  .category-chip:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
  }

  .category-chip.active {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
  }

  .category-actions {
    display: none;
    position: absolute;
    top: -10px;
    right: -10px;
    background: white;
    border-radius: 50%;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
    padding: 0.25rem;
    gap: 0.25rem;
  }

  .category-chip:hover .category-actions {
    display: flex;
  }

  .category-action-btn {
    width: 24px;
    height: 24px;
    border: none;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    transition: all 0.15s ease;
  }

  .category-action-btn.edit {
    background: #3b82f6;
    color: white;
  }

  .category-action-btn.delete {
    background: #ef4444;
    color: white;
  }

  .products-section {
    margin-bottom: 2rem;
  }

  .products-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 1.5rem;
  }

  .product-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.25rem;
    padding: 1.5rem;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.2);
    transition: all 0.2s ease;
    position: relative;
  }

  .product-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.15);
  }

  .product-name {
    font-size: 1.25rem;
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 0.75rem;
  }

  .product-category {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
    padding: 0.25rem 0.75rem;
    border-radius: 0.75rem;
    font-size: 0.875rem;
    font-weight: 600;
    margin-bottom: 1rem;
    display: inline-block;
  }

  .product-meta {
    display: flex;
    gap: 0.5rem;
    margin-bottom: 1rem;
    flex-wrap: wrap;
  }

  .meta-badge {
    display: inline-block;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.75rem;
    font-weight: 700;
  }

  .meta-badge.alarm {
    background: linear-gradient(135deg, #fed7aa 0%, #fdba74 100%);
    color: #9a3412;
    border: 1px solid #fb923c;
  }

  .meta-badge.warranty {
    background: linear-gradient(135deg, #ddd6fe 0%, #c4b5fd 100%);
    color: #5b21b6;
    border: 1px solid #a78bfa;
  }

  .prices-container {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
  }

  .price-group {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border: 1px solid #bbf7d0;
    border-radius: 0.75rem;
    padding: 0.75rem;
    min-width: 120px;
    text-align: center;
  }

  .price-normal {
    font-size: 1rem;
    font-weight: 900;
    color: #166534;
    margin-bottom: 0.25rem;
  }

  .price-partner {
    font-size: 0.875rem;
    font-weight: 700;
    color: #ea580c;
    background: rgba(249, 115, 22, 0.1);
    padding: 0.25rem 0.5rem;
    border-radius: 0.5rem;
  }

  .price-partner:empty {
    display: none;
  }

  .product-actions {
    display: flex;
    gap: 0.5rem;
  }

  .action-btn {
    flex: 1;
    padding: 0.75rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }

  .action-btn.edit {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    box-shadow: 0 3px 12px rgba(59, 130, 246, 0.3);
  }

  .action-btn.edit:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 20px rgba(59, 130, 246, 0.4);
  }

  .action-btn.delete {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    box-shadow: 0 3px 12px rgba(239, 68, 68, 0.3);
  }

  .action-btn.delete:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 20px rgba(239, 68, 68, 0.4);
  }

  .loading {
    display: none;
    justify-content: center;
    align-items: center;
    padding: 2rem;
  }

  .spinner {
    width: 40px;
    height: 40px;
    border: 4px solid #e2e8f0;
    border-top: 4px solid #22c55e;
    border-radius: 50%;
    animation: spin 1s linear infinite;
  }

  @keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
  }

  .empty-state {
    text-align: center;
    padding: 4rem 2rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1.25rem;
    border: 2px dashed #cbd5e1;
    grid-column: 1 / -1;
  }

  .modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
    backdrop-filter: blur(8px);
  }

  .modal-content {
    background: white;
    margin: 5% auto;
    padding: 2rem;
    border-radius: 1.5rem;
    width: 90%;
    max-width: 600px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
    max-height: 90vh;
    overflow-y: auto;
    animation: modalSlide 0.3s ease-out;
  }

  @keyframes modalSlide {
    from {
      opacity: 0;
      transform: translateY(-50px) scale(0.9);
    }
    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  .modal h2 {
    font-weight: 900;
    font-size: 1.5rem;
    margin-bottom: 1.5rem;
    color: #1f2937;
  }

  .form-group {
    margin-bottom: 1.5rem;
  }

  .form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 700;
    color: #374151;
  }

  .form-input,
  .form-select {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.2s ease;
  }

  .form-input:focus,
  .form-select:focus {
    border-color: #22c55e;
    box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.1);
    outline: none;
  }

  .info-hint {
    font-size: 0.75rem;
    color: #64748b;
    margin-top: 0.25rem;
    font-style: italic;
  }

  .price-inputs {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .price-input-row {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 0.5rem;
    align-items: center;
    padding: 0.75rem;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 0.75rem;
    border: 1px solid #e2e8f0;
  }

  .btn-remove-price {
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .btn-remove-price:hover {
    background: #dc2626;
    transform: scale(1.05);
  }

  .btn-add-price {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    border: none;
    border-radius: 0.75rem;
    padding: 0.75rem 1rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
    margin-top: 0.5rem;
  }

  .btn-add-price:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
  }

  .modal-actions {
    display: flex;
    gap: 1rem;
    margin-top: 2rem;
  }

  .btn-save,
  .btn-cancel {
    flex: 1;
    padding: 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .btn-save {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
  }

  .btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
  }

  .btn-cancel {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
  }

  .btn-cancel:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .alert {
    max-width: 800px;
    margin: 0 auto 1rem;
    padding: 1rem 1.5rem;
    border-radius: 1rem;
    font-weight: 700;
    text-align: center;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  .alert.success {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
  }

  .alert.error {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c;
  }

  @media (max-width: 768px) {
    .main-container {
      padding: 0.5rem;
    }

    .header {
      flex-direction: column;
      gap: 1rem;
      padding: 1rem;
      text-align: center;
    }

    .header h1 {
      font-size: 1.5rem;
    }

    .toolbar {
      grid-template-columns: 1fr;
    }

    .filters-section {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .products-grid {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .modal-content {
      margin: 10% auto;
      width: 95%;
      padding: 1.5rem;
    }

    .price-input-row {
      grid-template-columns: 1fr;
      gap: 0.5rem;
    }

    .modal-actions {
      flex-direction: column;
    }

    .categories-grid {
      gap: 0.5rem;
    }

    .category-chip {
      font-size: 0.875rem;
      padding: 0.375rem 0.75rem;
    }
  }

  @media (max-width: 480px) {
    .prices-container {
      flex-direction: column;
      gap: 0.5rem;
    }

    .price-group {
      min-width: auto;
    }

    .product-actions {
      flex-direction: column;
      gap: 0.5rem;
    }
  }

  .product-card,
  .category-chip,
  .toolbar-btn {
    transform: translateZ(0);
  }

  .products-grid {
    contain: layout style paint;
  }

  .modal-content {
    contain: layout style;
  }

  .animate-fast,
  .animate-medium {
    contain: layout;
  }

  @keyframes fadeOut {
    to {
      opacity: 0;
      transform: scale(0.8);
    }
  }
</style>
</head>
<body>
<div class="main-container">
  <div class="header">
    <h1><i class="fas fa-warehouse" style="margin-left: 0.5rem;"></i>مدیریت انبار سریع</h1>
    <a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-btn">
      <i class="fas fa-arrow-right" style="margin-left: 0.5rem;"></i>
      بازگشت به داشبورد
    </a>
  </div>

  <?php if (!empty($_SESSION['message'])): ?>
    <div class="alert success">
      <i class="fas fa-check-circle" style="margin-left: 0.5rem;"></i>
      <?= htmlspecialchars($_SESSION['message']) ?>
    </div>
    <?php unset($_SESSION['message']); ?>
  <?php endif; ?>

  <?php if (!empty($_SESSION['error'])): ?>
    <div class="alert error">
      <i class="fas fa-exclamation-triangle" style="margin-left: 0.5rem;"></i>
      <?= htmlspecialchars($_SESSION['error']) ?>
    </div>
    <?php unset($_SESSION['error']); ?>
  <?php endif; ?>

  <div class="toolbar">
    <button type="button" class="toolbar-btn" onclick="openModal('addProduct')">
      <i class="fas fa-plus"></i>
      افزودن محصول
    </button>
    <button type="button" class="toolbar-btn secondary" onclick="openModal('addCategory')">
      <i class="fas fa-folder-plus"></i>
      افزودن دسته‌بندی
    </button>
    <button type="button" class="toolbar-btn accent" onclick="openModal('uploadFile')">
      <i class="fas fa-upload"></i>
      بارگذاری فایل
    </button>
    <button type="button" class="toolbar-btn warning" onclick="openModal('percentageIncrease')">
      <i class="fas fa-percentage"></i>
      افزایش درصدی
    </button>
  </div>

  <div class="filters-section">
    <div class="search-container">
      <input type="text" id="searchInput" class="search-input" placeholder="جستجوی سریع محصولات..." />
      <i class="fas fa-search search-icon"></i>
    </div>
    <select id="categoryFilter" class="category-select">
      <option value="">همه دسته‌ها</option>
      <?php foreach ($categories as $cat): ?>
        <option value="<?= $cat['id'] ?>" <?= $filter_category_id === (int)$cat['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($cat['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="categories-section">
    <h3><i class="fas fa-tags" style="margin-left: 0.5rem;"></i>دسته‌بندی‌ها</h3>
    <div class="categories-grid">
      <div class="category-chip <?= $filter_category_id === 0 ? 'active' : '' ?>" onclick="filterByCategory(0)">
        <i class="fas fa-th-large"></i>
        همه محصولات
      </div>
      <?php foreach ($categories as $cat): ?>
        <div class="category-chip <?= $filter_category_id === (int)$cat['id'] ? 'active' : '' ?>" 
             onclick="filterByCategory(<?= $cat['id'] ?>)" data-category-id="<?= $cat['id'] ?>">
          <i class="fas fa-folder"></i>
          <span class="category-name"><?= htmlspecialchars($cat['name']) ?></span>
          <div class="category-actions">
            <button class="category-action-btn edit" onclick="event.stopPropagation(); editCategory(<?= $cat['id'] ?>, '<?= addslashes($cat['name']) ?>')">
              <i class="fas fa-edit"></i>
            </button>
            <button class="category-action-btn delete" onclick="event.stopPropagation(); deleteCategory(<?= $cat['id'] ?>, '<?= addslashes($cat['name']) ?>')">
              <i class="fas fa-trash"></i>
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="products-section">
    <div class="loading" id="loadingIndicator">
      <div class="spinner"></div>
    </div>
    <div class="products-grid" id="productsGrid">
    </div>
  </div>
</div>

<!-- Modal افزودن محصول -->
<div id="addProductModal" class="modal">
  <div class="modal-content">
    <h2><i class="fas fa-plus-circle" style="margin-left: 0.5rem;"></i>افزودن محصول جدید</h2>
    <form method="POST" action="inventory.php">
      <div class="form-group">
        <label for="modal_product_name">نام محصول</label>
        <input type="text" id="modal_product_name" name="product_name" class="form-input" required placeholder="نام محصول را وارد کنید">
      </div>
      
      <div class="form-group">
        <label for="modal_category_id">دسته‌بندی</label>
        <select id="modal_category_id" name="category_id" class="form-select" required>
          <option value="">انتخاب دسته‌بندی</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="modal_alarm_months">تعداد ماه آلارم (اختیاری)</label>
        <input type="number" id="modal_alarm_months" name="alarm_months" class="form-input" min="1" placeholder="مثلاً: 6">
        <div class="info-hint">⚠️ خالی بگذارید = بدون آلارم</div>
      </div>

      <div class="form-group">
        <label for="modal_warranty_months">تعداد ماه گارانتی (اختیاری)</label>
        <input type="number" id="modal_warranty_months" name="warranty_months" class="form-input" min="1" placeholder="مثلاً: 12">
        <div class="info-hint">⚠️ خالی بگذارید = بدون گارانتی</div>
      </div>
      
      <div class="form-group">
        <label>قیمت‌ها</label>
        <div class="price-inputs" id="modal-price-inputs">
          <div class="price-input-row">
            <input type="number" name="prices[]" class="form-input" placeholder="قیمت عادی" min="1" required>
            <input type="number" name="partner_prices[]" class="form-input" placeholder="قیمت همکار (اختیاری)" min="1">
            <button type="button" class="btn-remove-price" onclick="this.closest('.price-input-row').remove()" style="display: none;">
              <i class="fas fa-times"></i>
            </button>
          </div>
        </div>
        <button type="button" class="btn-add-price" onclick="addModalPriceInput()">
          <i class="fas fa-plus"></i>
          افزودن قیمت جدید
        </button>
      </div>
      
      <div class="modal-actions">
        <button type="submit" name="add_product" class="btn-save">
          <i class="fas fa-save" style="margin-left: 0.25rem;"></i>
          ذخیره محصول
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('addProduct')">
          <i class="fas fa-times" style="margin-left: 0.25rem;"></i>
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal افزودن دسته‌بندی -->
<div id="addCategoryModal" class="modal">
  <div class="modal-content">
    <h2><i class="fas fa-folder-plus" style="margin-left: 0.5rem;"></i>افزودن دسته‌بندی جدید</h2>
    <form method="POST" action="inventory.php">
      <div class="form-group">
        <label for="modal_category_name">نام دسته‌بندی</label>
        <input type="text" id="modal_category_name" name="category_name" class="form-input" required placeholder="نام دسته‌بندی را وارد کنید">
      </div>
      
      <div class="modal-actions">
        <button type="submit" name="add_category" class="btn-save">
          <i class="fas fa-save" style="margin-left: 0.25rem;"></i>
          ذخیره دسته‌بندی
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('addCategory')">
          <i class="fas fa-times" style="margin-left: 0.25rem;"></i>
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal بارگذاری فایل -->
<div id="uploadFileModal" class="modal">
  <div class="modal-content">
    <h2><i class="fas fa-upload" style="margin-left: 0.5rem;"></i>بارگذاری فایل Excel</h2>
    <form method="POST" action="inventory.php" enctype="multipart/form-data">
      <div class="form-group">
        <label for="modal_excel_file">انتخاب فایل</label>
        <input type="file" id="modal_excel_file" name="excel_file" class="form-input" accept=".xlsx,.csv" required>
      </div>
      
      <div style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border: 1px solid #0ea5e9; border-radius: 0.75rem; padding: 1rem; margin-bottom: 1rem;">
        <h4 style="margin: 0 0 0.5rem 0; color: #0c4a6e; font-weight: 700;">
          <i class="fas fa-info-circle" style="margin-left: 0.25rem;"></i>
          راهنمای فایل Excel:
        </h4>
        <ul style="margin: 0; padding-right: 1rem; font-size: 0.9rem; color: #0c4a6e;">
          <li>فرمت‌های پذیرفته: .xlsx و .csv</li>
          <li>ردیف اول: عنوان ستون‌ها</li>
          <li><strong>ستون‌ها:</strong> نام محصول | قیمت عادی | قیمت همکار | دسته‌بندی | ماه آلارم | ماه گارانتی</li>
          <li>⚠️ قیمت همکار، ماه آلارم و ماه گارانتی <strong>اختیاری</strong> هستند</li>
          <li>⚠️ خالی بگذارید = بدون آلارم/گارانتی</li>
          <li>محصولات تکراری بروزرسانی می‌شوند</li>
        </ul>
      </div>
      
      <div class="modal-actions">
        <button type="submit" name="upload_excel" class="btn-save">
          <i class="fas fa-upload" style="margin-left: 0.25rem;"></i>
          بارگذاری فایل
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('uploadFile')">
          <i class="fas fa-times" style="margin-left: 0.25rem;"></i>
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal افزایش درصدی -->
<div id="percentageIncreaseModal" class="modal">
  <div class="modal-content">
    <h2><i class="fas fa-percentage" style="margin-left: 0.5rem;"></i>افزایش درصدی قیمت‌ها</h2>
    <form method="POST" action="inventory.php">
      <div class="form-group">
        <label for="modal_percentage">درصد افزایش یا کاهش (+ یا -)</label>
        <input type="number" id="modal_percentage" name="percentage" class="form-input" step="0.1" placeholder="مثال: 10 یا -5" required>
      </div>
      
      <div class="form-group">
        <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
          <input type="checkbox" id="modal_apply_to_partner" name="apply_to_partner">
          اعمال بر قیمت همکار (در غیر این صورت بر قیمت عادی اعمال می‌شود)
        </label>
      </div>
      
      <div style="background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); border: 1px solid #f59e0b; border-radius: 0.75rem; padding: 1rem; margin-bottom: 1rem;">
        <h4 style="margin: 0 0 0.5rem 0; color: #92400e; font-weight: 700;">
          <i class="fas fa-exclamation-triangle" style="margin-left: 0.25rem;"></i>
          توجه مهم:
        </h4>
        <ul style="margin: 0; padding-right: 1rem; font-size: 0.9rem; color: #92400e;">
          <li>این عمل بر روی <strong>همه محصولات</strong> اعمال می‌شود</li>
          <li>برای افزایش 10 درصد، عدد 10 را وارد کنید</li>
          <li>برای کاهش 5 درصد، عدد -5 را وارد کنید</li>
          <li>این عمل غیرقابل بازگشت است</li>
        </ul>
      </div>
      
      <div class="modal-actions">
        <button type="submit" name="apply_percentage" class="btn-save">
          <i class="fas fa-percentage" style="margin-left: 0.25rem;"></i>
          اعمال تغییرات
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('percentageIncrease')">
          <i class="fas fa-times" style="margin-left: 0.25rem;"></i>
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal ویرایش محصول -->
<div id="editProductModal" class="modal">
  <div class="modal-content">
    <h2><i class="fas fa-edit" style="margin-left: 0.5rem;"></i>ویرایش محصول</h2>
    <form id="editProductForm">
      <input type="hidden" id="edit_product_id">
      <div class="form-group">
        <label for="edit_product_name">نام محصول</label>
        <input type="text" id="edit_product_name" class="form-input" required>
      </div>
      
      <div class="form-group">
        <label for="edit_category_id">دسته‌بندی</label>
        <select id="edit_category_id" class="form-select" required>
          <option value="">انتخاب دسته‌بندی</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="edit_alarm_months">تعداد ماه آلارم (اختیاری)</label>
        <input type="number" id="edit_alarm_months" class="form-input" min="1" placeholder="خالی = بدون آلارم">
        <div class="info-hint">⚠️ خالی بگذارید = بدون آلارم</div>
      </div>

      <div class="form-group">
        <label for="edit_warranty_months">تعداد ماه گارانتی (اختیاری)</label>
        <input type="number" id="edit_warranty_months" class="form-input" min="1" placeholder="خالی = بدون گارانتی">
        <div class="info-hint">⚠️ خالی بگذارید = بدون گارانتی</div>
      </div>
      
      <div class="form-group">
        <label>قیمت‌ها</label>
        <div class="price-inputs" id="edit-price-inputs">
        </div>
        <button type="button" class="btn-add-price" onclick="addEditPriceInput()">
          <i class="fas fa-plus"></i>
          افزودن قیمت جدید
        </button>
      </div>
      
      <div class="modal-actions">
        <button type="button" class="btn-save" onclick="saveProductChanges()">
          <i class="fas fa-save" style="margin-left: 0.25rem;"></i>
          ذخیره تغییرات
        </button>
        <button type="button" class="btn-cancel" onclick="closeModal('editProduct')">
          <i class="fas fa-times" style="margin-left: 0.25rem;"></i>
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<script>
let currentProducts = <?= json_encode(array_values($products)) ?>;
let searchTimeout;
let currentCategoryId = <?= $filter_category_id ?>;

const searchInput = document.getElementById('searchInput');
const categoryFilter = document.getElementById('categoryFilter');
const productsGrid = document.getElementById('productsGrid');
const loadingIndicator = document.getElementById('loadingIndicator');

function openModal(type) {
  const modal = document.getElementById(type + 'Modal');
  if (modal) {
    modal.style.display = 'block';
    document.body.style.overflow = 'hidden';
  }
}

function closeModal(type) {
  const modal = document.getElementById(type + 'Modal');
  if (modal) {
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
  }
}

window.onclick = function(event) {
  if (event.target.classList.contains('modal')) {
    event.target.style.display = 'none';
    document.body.style.overflow = 'auto';
  }
}

function renderProducts(products) {
  if (!products || products.length === 0) {
    productsGrid.innerHTML = `
      <div class="empty-state">
        <i class="fas fa-box-open" style="font-size: 4rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
        <h3>محصولی یافت نشد</h3>
        <p>محصولی با این جستجو پیدا نشد یا انبار خالی است</p>
      </div>
    `;
    return;
  }

  let html = '';
  products.forEach(product => {
    let pricesHtml = '';
    
    if (product.prices && product.prices.length > 0) {
      product.prices.forEach(price => {
        pricesHtml += `
          <div class="price-group">
            <div class="price-normal">${parseInt(price.price).toLocaleString('fa-IR')} تومان</div>
            ${price.partner_price ? `<div class="price-partner">همکار: ${parseInt(price.partner_price).toLocaleString('fa-IR')} تومان</div>` : ''}
          </div>
        `;
      });
    }

    let metaBadges = '';
    if (product.alarm_months) {
      metaBadges += `<span class="meta-badge alarm"><i class="fas fa-bell"></i> آلارم: ${product.alarm_months} ماه</span>`;
    }
    if (product.warranty_months) {
      metaBadges += `<span class="meta-badge warranty"><i class="fas fa-shield-alt"></i> گارانتی: ${product.warranty_months} ماه</span>`;
    }

    html += `
      <div class="product-card animate-fast" data-product-id="${product.id}">
        <div class="product-name">${product.name}</div>
        <div class="product-category">
          <i class="fas fa-tag" style="margin-left: 0.25rem;"></i>
          ${product.category_name}
        </div>
        ${metaBadges ? `<div class="product-meta">${metaBadges}</div>` : ''}
        <div class="prices-container">
          ${pricesHtml}
        </div>
        <div class="product-actions">
          <button class="action-btn edit" onclick="editProduct(${product.id})">
            <i class="fas fa-edit"></i>
            ویرایش
          </button>
          <button class="action-btn delete" onclick="deleteProduct(${product.id})">
            <i class="fas fa-trash"></i>
            حذف
          </button>
        </div>
      </div>
    `;
  });

  productsGrid.innerHTML = html;
}

function performSearch() {
  const search = searchInput.value.trim();
  const categoryId = categoryFilter.value;

  showLoading(true);

  const xhr = new XMLHttpRequest();
  xhr.open('POST', 'inventory.php', true);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  
  xhr.onreadystatechange = function() {
    if (xhr.readyState === 4) {
      showLoading(false);
      if (xhr.status === 200) {
        try {
          const response = JSON.parse(xhr.responseText);
          currentProducts = response.products;
          renderProducts(currentProducts);
        } catch (e) {
          console.error('خطا در پردازش نتایج جستجو:', e);
        }
      }
    }
  };

  xhr.send(`action=search_products&search=${encodeURIComponent(search)}&category_id=${encodeURIComponent(categoryId)}`);
}

searchInput.addEventListener('input', function() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    performSearch();
  }, 300);
});

categoryFilter.addEventListener('change', function() {
  currentCategoryId = this.value;
  performSearch();
});

function showLoading(show) {
  if (show) {
    loadingIndicator.style.display = 'flex';
    productsGrid.style.opacity = '0.5';
  } else {
    loadingIndicator.style.display = 'none';
    productsGrid.style.opacity = '1';
  }
}

function filterByCategory(categoryId) {
  currentCategoryId = categoryId;
  
  document.querySelectorAll('.category-chip').forEach(chip => {
    chip.classList.remove('active');
  });
  
  if (categoryId === 0) {
    document.querySelector('.category-chip[onclick="filterByCategory(0)"]').classList.add('active');
  } else {
    document.querySelector(`.category-chip[data-category-id="${categoryId}"]`).classList.add('active');
  }
  
  categoryFilter.value = categoryId || '';
  performSearch();
}

function deleteProduct(productId) {
  if (!confirm("⚠️ آیا از حذف این محصول مطمئن هستید؟")) return;
  
  const xhr = new XMLHttpRequest();
  xhr.open('POST', 'inventory.php', true);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
  
  xhr.onreadystatechange = function() {
    if (xhr.readyState === 4) {
      if (xhr.status === 200) {
        try {
          const response = JSON.parse(xhr.responseText);
          if (response.success) {
            const card = document.querySelector(`[data-product-id="${productId}"]`);
            if (card) {
              card.style.animation = 'fadeOut 0.3s ease-out';
              setTimeout(() => {
                performSearch();
              }, 300);
            }
          } else {
            alert('❌ خطا در حذف محصول: ' + (response.error || 'خطای نامشخص'));
          }
        } catch (e) {
          alert('❌ خطا در پردازش پاسخ');
        }
      }
    }
  };
  
  xhr.send(`action=delete_product&product_id=${productId}`);
}

function editProduct(productId) {
  const product = currentProducts.find(p => p.id == productId);
  if (!product) return;

  document.getElementById('edit_product_id').value = product.id;
  document.getElementById('edit_product_name').value = product.name;
  document.getElementById('edit_category_id').value = product.category_id;
  document.getElementById('edit_alarm_months').value = product.alarm_months || '';
  document.getElementById('edit_warranty_months').value = product.warranty_months || '';

  const priceInputs = document.getElementById('edit-price-inputs');
  priceInputs.innerHTML = '';

  if (product.prices && product.prices.length > 0) {
    product.prices.forEach(price => {
      const row = document.createElement('div');
      row.className = 'price-input-row';
      row.innerHTML = `
        <input type="number" class="form-input" value="${price.price}" min="1" required placeholder="قیمت عادی">
        <input type="number" class="form-input" value="${price.partner_price || ''}" min="1" placeholder="قیمت همکار">
        <button type="button" class="btn-remove-price" onclick="this.closest('.price-input-row').remove()">
          <i class="fas fa-times"></i>
        </button>
      `;
      priceInputs.appendChild(row);
    });
  } else {
    addEditPriceInput();
  }

  openModal('editProduct');
}

function saveProductChanges() {
  const productId = document.getElementById('edit_product_id').value;
  const name = document.getElementById('edit_product_name').value.trim();
  const categoryId = document.getElementById('edit_category_id').value;
  const alarmMonths = document.getElementById('edit_alarm_months').value;
  const warrantyMonths = document.getElementById('edit_warranty_months').value;

  if (!productId || !name || !categoryId) {
    alert('لطفاً همه فیلدهای ضروری را پر کنید');
    return;
  }

  const prices = [];
  document.querySelectorAll('#edit-price-inputs .price-input-row').forEach(row => {
    const inputs = row.querySelectorAll('input[type="number"]');
    const price = parseInt(inputs[0].value);
    const partnerPrice = inputs[1].value ? parseInt(inputs[1].value) : null;
    
    if (price > 0) {
      prices.push({ price, partner_price: partnerPrice });
    }
  });

  if (prices.length === 0) {
    alert('حداقل یک قیمت معتبر وارد کنید');
    return;
  }

  const xhr = new XMLHttpRequest();
  xhr.open('POST', 'inventory.php', true);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

  xhr.onreadystatechange = function() {
    if (xhr.readyState === 4) {
      if (xhr.status === 200) {
        try {
          const response = JSON.parse(xhr.responseText);
          if (response.success) {
            closeModal('editProduct');
            performSearch();
            showMessage('محصول با موفقیت بروزرسانی شد', 'success');
          } else {
            alert('❌ خطا در ذخیره: ' + (response.error || 'خطای نامشخص'));
          }
        } catch (e) {
          alert('❌ خطا در پردازش پاسخ');
        }
      }
    }
  };

  const data = `action=edit_product&product_id=${productId}&name=${encodeURIComponent(name)}&category_id=${categoryId}&alarm_months=${alarmMonths}&warranty_months=${warrantyMonths}&prices=${encodeURIComponent(JSON.stringify(prices))}`;
  xhr.send(data);
}

function deleteCategory(categoryId, categoryName) {
  if (!confirm(`⚠️ آیا از حذف دسته‌بندی "${categoryName}" مطمئن هستید؟`)) return;

  const xhr = new XMLHttpRequest();
  xhr.open('POST', 'inventory.php', true);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

  xhr.onreadystatechange = function() {
    if (xhr.readyState === 4) {
      if (xhr.status === 200) {
        try {
          const response = JSON.parse(xhr.responseText);
          if (response.success) {
            location.reload();
          } else {
            alert('❌ خطا در حذف: ' + (response.error || 'خطای نامشخص'));
          }
        } catch (e) {
          alert('❌ خطا در پردازش پاسخ');
        }
      }
    }
  };

  xhr.send(`action=delete_category&category_id=${categoryId}`);
}

function editCategory(categoryId, categoryName) {
  const newName = prompt('نام جدید دسته‌بندی:', categoryName);
  if (!newName || newName.trim() === '' || newName === categoryName) return;

  const xhr = new XMLHttpRequest();
  xhr.open('POST', 'inventory.php', true);
  xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

  xhr.onreadystatechange = function() {
    if (xhr.readyState === 4) {
      if (xhr.status === 200) {
        try {
          const response = JSON.parse(xhr.responseText);
          if (response.success) {
            const chip = document.querySelector(`[data-category-id="${categoryId}"] .category-name`);
            if (chip) chip.textContent = response.name;
            
            const option = document.querySelector(`option[value="${categoryId}"]`);
            if (option) option.textContent = response.name;
            
            showMessage('دسته‌بندی با موفقیت ویرایش شد', 'success');
          } else {
            alert('❌ خطا در ویرایش: ' + (response.error || 'خطای نامشخص'));
          }
        } catch (e) {
          alert('❌ خطا در پردازش پاسخ');
        }
      }
    }
  };

  xhr.send(`action=edit_category&category_id=${categoryId}&category_name=${encodeURIComponent(newName.trim())}`);
}

function addModalPriceInput() {
  const container = document.getElementById('modal-price-inputs');
  const row = document.createElement('div');
  row.className = 'price-input-row';
  row.innerHTML = `
    <input type="number" name="prices[]" class="form-input" placeholder="قیمت عادی" min="1" required>
    <input type="number" name="partner_prices[]" class="form-input" placeholder="قیمت همکار (اختیاری)" min="1">
    <button type="button" class="btn-remove-price" onclick="this.closest('.price-input-row').remove()">
      <i class="fas fa-times"></i>
    </button>
  `;
  container.appendChild(row);
  
  container.querySelectorAll('.btn-remove-price').forEach(btn => {
    btn.style.display = 'block';
  });
}

function addEditPriceInput() {
  const container = document.getElementById('edit-price-inputs');
  const row = document.createElement('div');
  row.className = 'price-input-row';
  row.innerHTML = `
    <input type="number" class="form-input" placeholder="قیمت عادی" min="1" required>
    <input type="number" class="form-input" placeholder="قیمت همکار (اختیاری)" min="1">
    <button type="button" class="btn-remove-price" onclick="this.closest('.price-input-row').remove()">
      <i class="fas fa-times"></i>
    </button>
  `;
  container.appendChild(row);
}

function showMessage(message, type) {
  const alert = document.createElement('div');
  alert.className = `alert ${type}`;
  alert.innerHTML = `
    <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'}" style="margin-left: 0.5rem;"></i>
    ${message}
  `;
  
  document.querySelector('.main-container').insertBefore(alert, document.querySelector('.toolbar'));
  
  setTimeout(() => {
    alert.remove();
  }, 5000);
}

document.addEventListener('keydown', function(e) {
  if (e.ctrlKey && e.key === 'n') {
    e.preventDefault();
    openModal('addProduct');
  }
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal').forEach(modal => {
      if (modal.style.display === 'block') {
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
      }
    });
  }
  if (e.key === '/' && e.target.tagName !== 'INPUT') {
    e.preventDefault();
    searchInput.focus();
  }
});

document.addEventListener('DOMContentLoaded', function() {
  renderProducts(currentProducts);
  searchInput.focus();
  console.log('✅ سیستم مدیریت انبار سریع بارگذاری شد');
});
</script>
</body>
</html>