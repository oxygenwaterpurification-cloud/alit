<?php
// calculator.php - ماشین حساب هوشمند انبار
session_start();
require "config.php";

// بررسی دسترسی
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$dashboard_link = "login.php";
if (isset($_SESSION["role"])) {
    if ($_SESSION["role"] === "admin") {
        $dashboard_link = "admin_dashboard.php";
    } elseif ($_SESSION["role"] === "technician") {
        $dashboard_link = "technician_dashboard.php";
    }
}

// AJAX: جستجوی سریع محصولات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'search_products') {
    header('Content-Type: application/json');
    $search = trim($_POST['search'] ?? '');
    
    if (strlen($search) < 1) {
        echo json_encode(['products' => []]);
        exit;
    }
    
    $stmt = $pdo->prepare("
        SELECT p.id, p.name, p.category_id, c.name AS category_name,
               pp.id AS price_id, pp.price, pp.partner_price
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN product_prices pp ON p.id = pp.product_id
        WHERE p.name LIKE ?
        ORDER BY p.name, pp.price DESC
        LIMIT 20
    ");
    $stmt->execute(["%$search%"]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $products = [];
    foreach ($rows as $row) {
        $pid = $row['id'];
        if (!isset($products[$pid])) {
            $products[$pid] = [
                'id' => $pid,
                'name' => $row['name'],
                'category_name' => $row['category_name'] ?? 'بدون دسته',
                'prices' => []
            ];
        }
        if ($row['price_id']) {
            $products[$pid]['prices'][] = [
                'price' => $row['price'],
                'partner_price' => $row['partner_price']
            ];
        }
    }
    
    echo json_encode(['products' => array_values($products)]);
    exit;
}

// AJAX: دریافت همه محصولات (برای لود اولیه)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_get_all'])) {
    header('Content-Type: application/json');
    
    $stmt = $pdo->query("
        SELECT p.id, p.name, c.name AS category_name,
               pp.price, pp.partner_price
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN product_prices pp ON p.id = pp.product_id
        ORDER BY c.name, p.name, pp.price DESC
        LIMIT 100
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $products = [];
    foreach ($rows as $row) {
        $pid = $row['id'];
        if (!isset($products[$pid])) {
            $products[$pid] = [
                'id' => $pid,
                'name' => $row['name'],
                'category_name' => $row['category_name'] ?? 'بدون دسته',
                'prices' => []
            ];
        }
        if ($row['price']) {
            $products[$pid]['prices'][] = [
                'price' => $row['price'],
                'partner_price' => $row['partner_price']
            ];
        }
    }
    
    echo json_encode(['products' => array_values($products)]);
    exit;
}

// دریافت دسته‌بندی‌ها برای فیلتر
$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ماشین حساب هوشمند انبار</title>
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
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 50%, #fbbf24 100%);
    min-height: 100vh;
    color: #1e293b;
    padding: 1rem;
  }

  .main-container {
    max-width: 1400px;
    margin: 0 auto;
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
  }

  .header h1 {
    font-size: 2rem;
    font-weight: 900;
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 50%, #b45309 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    display: flex;
    align-items: center;
    gap: 0.5rem;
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

  .calculator-layout {
    display: grid;
    grid-template-columns: 1fr 450px;
    gap: 2rem;
  }

  .products-panel {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    max-height: 85vh;
    overflow-y: auto;
  }

  .search-box {
    position: relative;
    margin-bottom: 1.5rem;
  }

  .search-input {
    width: 100%;
    padding: 1rem 3rem 1rem 1rem;
    font-size: 1.1rem;
    border-radius: 1rem;
    border: 2px solid #e2e8f0;
    background: white;
    transition: all 0.2s ease;
  }

  .search-input:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  .search-icon {
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #64748b;
    pointer-events: none;
  }

  .category-filter {
    margin-bottom: 1.5rem;
  }

  .category-select {
    width: 100%;
    padding: 0.75rem 1rem;
    border-radius: 0.75rem;
    border: 2px solid #e2e8f0;
    background: white;
    font-weight: 600;
    cursor: pointer;
  }

  .products-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .product-item {
    background: linear-gradient(135deg, #fefce8 0%, #fef3c7 100%);
    border: 1px solid #fbbf24;
    border-radius: 1rem;
    padding: 1rem;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .product-item:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 16px rgba(251, 191, 36, 0.3);
    border-color: #f59e0b;
  }

  .product-name {
    font-size: 1rem;
    font-weight: 700;
    color: #92400e;
    margin-bottom: 0.5rem;
  }

  .product-category {
    font-size: 0.8rem;
    color: #b45309;
    margin-bottom: 0.5rem;
  }

  .product-prices {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
  }

  .price-badge {
    background: white;
    color: #059669;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.85rem;
    font-weight: 700;
    border: 1px solid #10b981;
  }

  .price-badge.partner {
    background: #fee2e2;
    color: #dc2626;
    border-color: #ef4444;
  }

  .calculator-panel {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    position: sticky;
    top: 1rem;
    max-height: 85vh;
    overflow-y: auto;
  }

  .calc-header {
    font-size: 1.5rem;
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .calc-items {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
    max-height: 300px;
    overflow-y: auto;
    padding: 0.5rem;
  }

  .calc-item {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 1px solid #0ea5e9;
    border-radius: 0.75rem;
    padding: 1rem;
    position: relative;
  }

  .calc-item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 0.75rem;
  }

  .calc-item-name {
    font-weight: 700;
    color: #0c4a6e;
    flex: 1;
  }

  .calc-item-remove {
    background: #ef4444;
    color: white;
    border: none;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
  }

  .calc-item-remove:hover {
    background: #dc2626;
    transform: scale(1.1);
  }

  .calc-item-controls {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 0.5rem;
    align-items: center;
  }

  .quantity-controls {
    display: flex;
    gap: 0.5rem;
    align-items: center;
  }

  .qty-btn {
    background: #3b82f6;
    color: white;
    border: none;
    width: 32px;
    height: 32px;
    border-radius: 0.5rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .qty-btn:hover {
    background: #2563eb;
    transform: scale(1.05);
  }

  .qty-input {
    width: 60px;
    padding: 0.5rem;
    text-align: center;
    border: 2px solid #e2e8f0;
    border-radius: 0.5rem;
    font-weight: 700;
    font-size: 0.9rem;
  }

  .price-select {
    padding: 0.5rem;
    border-radius: 0.5rem;
    border: 2px solid #e2e8f0;
    font-weight: 600;
    font-size: 0.85rem;
    cursor: pointer;
  }

  .price-input {
    padding: 0.5rem;
    border-radius: 0.5rem;
    border: 2px solid #e2e8f0;
    font-weight: 600;
    font-size: 0.85rem;
    text-align: center;
    width: 100px;
  }

  .price-input:focus {
    border-color: #f59e0b;
    outline: none;
  }

  .item-total {
    text-align: left;
    font-weight: 900;
    color: #059669;
    font-size: 0.95rem;
  }

  .calc-summary {
    background: linear-gradient(135deg, #fed7aa 0%, #fdba74 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
  }

  .summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid rgba(180, 83, 9, 0.2);
  }

  .summary-row:last-child {
    margin-bottom: 0;
    padding-bottom: 0;
    border-bottom: none;
  }

  .summary-label {
    font-weight: 700;
    color: #92400e;
  }

  .summary-value {
    font-weight: 900;
    color: #92400e;
    font-size: 1.1rem;
  }

  .total-row {
    background: white;
    padding: 1rem;
    border-radius: 0.75rem;
    margin-top: 1rem;
  }

  .total-row .summary-label {
    font-size: 1.2rem;
  }

  .total-row .summary-value {
    font-size: 1.5rem;
    color: #b45309;
  }

  .calc-actions {
    display: flex;
    gap: 0.75rem;
  }

  .calc-btn {
    flex: 1;
    padding: 1rem;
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

  .btn-clear {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
  }

  .btn-clear:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
  }

  .btn-save {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
  }

  .btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .empty-calc {
    text-align: center;
    padding: 3rem 1rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1rem;
    border: 2px dashed #cbd5e1;
  }

  .loading {
    display: none;
    justify-content: center;
    padding: 2rem;
  }

  .spinner {
    width: 40px;
    height: 40px;
    border: 4px solid #e2e8f0;
    border-top: 4px solid #f59e0b;
    border-radius: 50%;
    animation: spin 1s linear infinite;
  }

  @keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
  }

  @media (max-width: 1024px) {
    .calculator-layout {
      grid-template-columns: 1fr;
    }

    .calculator-panel {
      position: static;
      max-height: none;
    }
  }

  @media (max-width: 768px) {
    .header {
      flex-direction: column;
      gap: 1rem;
      text-align: center;
    }

    .header h1 {
      font-size: 1.5rem;
    }

    .calc-item-controls {
      grid-template-columns: 1fr;
      gap: 0.75rem;
    }

    .item-total {
      text-align: center;
    }
  }

  ::-webkit-scrollbar {
    width: 8px;
  }

  ::-webkit-scrollbar-track {
    background: rgba(226, 232, 240, 0.5);
    border-radius: 4px;
  }

  ::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, #f59e0b, #d97706);
    border-radius: 4px;
  }

  ::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, #d97706, #b45309);
  }
</style>
</head>
<body>
<div class="main-container">
  <div class="header">
    <h1>
      <i class="fas fa-calculator"></i>
      ماشین حساب هوشمند انبار
    </h1>
    <a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-btn">
      <i class="fas fa-arrow-right"></i>
      بازگشت
    </a>
  </div>

  <div class="calculator-layout">
    <!-- پنل لیست محصولات -->
    <div class="products-panel">
      <div class="search-box">
        <input type="text" id="searchInput" class="search-input" placeholder="جستجوی سریع محصولات..." autocomplete="off" />
        <i class="fas fa-search search-icon"></i>
      </div>

      <div class="category-filter">
        <select id="categoryFilter" class="category-select">
          <option value="">همه دسته‌ها</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="loading" id="loadingIndicator">
        <div class="spinner"></div>
      </div>

      <div class="products-list" id="productsList">
        <div class="empty-calc">
          <i class="fas fa-box-open" style="font-size: 3rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
          <p style="font-weight: 700;">در حال بارگذاری محصولات...</p>
        </div>
      </div>
    </div>

    <!-- پنل ماشین حساب -->
    <div class="calculator-panel">
      <div class="calc-header">
        <i class="fas fa-receipt"></i>
        سبد خرید
      </div>

      <div class="calc-items" id="calcItems">
        <div class="empty-calc">
          <i class="fas fa-shopping-cart" style="font-size: 3rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
          <p style="font-weight: 700;">سبد خرید خالی است</p>
          <p style="font-size: 0.9rem; color: #94a3b8; margin-top: 0.5rem;">محصولی را از لیست انتخاب کنید</p>
        </div>
      </div>

      <div class="calc-summary">
        <div class="summary-row">
          <span class="summary-label">
            <i class="fas fa-boxes"></i>
            تعداد اقلام:
          </span>
          <span class="summary-value" id="totalItems">0</span>
        </div>

        <div class="summary-row">
          <span class="summary-label">
            <i class="fas fa-layer-group"></i>
            مجموع تعداد:
          </span>
          <span class="summary-value" id="totalQuantity">0</span>
        </div>

        <div class="total-row summary-row">
          <span class="summary-label">
            <i class="fas fa-money-bill-wave"></i>
            جمع کل:
          </span>
          <span class="summary-value" id="grandTotal">0 تومان</span>
        </div>
      </div>

      <div class="calc-actions">
        <button class="calc-btn btn-clear" onclick="clearCalculator()">
          <i class="fas fa-trash"></i>
          پاک کردن همه
        </button>
        <button class="calc-btn btn-save" onclick="saveCalculation()">
          <i class="fas fa-save"></i>
          ذخیره محاسبات
        </button>
      </div>
    </div>
  </div>
</div>

<script>
let allProducts = [];
let calcItems = [];
let searchTimeout;

// بارگذاری اولیه محصولات
async function loadInitialProducts() {
  try {
    const response = await fetch('calculator.php?ajax_get_all=1');
    const data = await response.json();
    allProducts = data.products || [];
    renderProducts(allProducts);
  } catch (error) {
    console.error('خطا در بارگذاری محصولات:', error);
  }
}

// رندر محصولات
function renderProducts(products) {
  const productsList = document.getElementById('productsList');
  
  if (!products || products.length === 0) {
    productsList.innerHTML = `
      <div class="empty-calc">
        <i class="fas fa-search" style="font-size: 3rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
        <p style="font-weight: 700;">محصولی یافت نشد</p>
      </div>
    `;
    return;
  }

  let html = '';
  products.forEach(product => {
    let pricesHtml = '';
    if (product.prices && product.prices.length > 0) {
      const price = product.prices[0];
      pricesHtml = `<span class="price-badge">${parseInt(price.price).toLocaleString('fa-IR')} تومان</span>`;
    }

    html += `
      <div class="product-item" onclick="addToCalculator(${product.id}, '${product.name.replace(/'/g, "\\'")}', ${JSON.stringify(product.prices || []).replace(/"/g, '&quot;')})">
        <div class="product-name">${product.name}</div>
        <div class="product-category">
          <i class="fas fa-tag"></i>
          ${product.category_name}
        </div>
        <div class="product-prices">
          ${pricesHtml}
        </div>
      </div>
    `;
  });

  productsList.innerHTML = html;
}

// جستجوی محصولات
document.getElementById('searchInput').addEventListener('input', function() {
  clearTimeout(searchTimeout);
  const search = this.value.trim();
  
  if (search.length === 0) {
    renderProducts(allProducts);
    return;
  }
  
  searchTimeout = setTimeout(async () => {
    showLoading(true);
    
    try {
      const formData = new FormData();
      formData.append('action', 'search_products');
      formData.append('search', search);
      
      const response = await fetch('calculator.php', {
        method: 'POST',
        body: formData
      });
      
      const data = await response.json();
      renderProducts(data.products || []);
    } catch (error) {
      console.error('خطا در جستجو:', error);
    } finally {
      showLoading(false);
    }
  }, 200);
});

// فیلتر دسته‌بندی
document.getElementById('categoryFilter').addEventListener('change', function() {
  const categoryId = this.value;
  
  if (!categoryId) {
    renderProducts(allProducts);
    return;
  }
  
  const filtered = allProducts.filter(p => p.category_id == categoryId);
  renderProducts(filtered);
});

function showLoading(show) {
  const loading = document.getElementById('loadingIndicator');
  const productsList = document.getElementById('productsList');
  
  if (show) {
    loading.style.display = 'flex';
    productsList.style.opacity = '0.5';
  } else {
    loading.style.display = 'none';
    productsList.style.opacity = '1';
  }
}

// افزودن به ماشین حساب
function addToCalculator(productId, productName, prices) {
  const existingItem = calcItems.find(item => item.id === productId);
  
  if (existingItem) {
    existingItem.quantity++;
  } else {
    calcItems.push({
      id: productId,
      name: productName,
      prices: prices,
      selectedPrice: prices[0]?.price || 0,
      quantity: 1
    });
  }
  
  renderCalculator();
  updateSummary();
}

// رندر ماشین حساب
function renderCalculator() {
  const calcItemsDiv = document.getElementById('calcItems');
  
  if (calcItems.length === 0) {
    calcItemsDiv.innerHTML = `
      <div class="empty-calc">
        <i class="fas fa-shopping-cart" style="font-size: 3rem; margin-bottom: 1rem; color: #cbd5e1;"></i>
        <p style="font-weight: 700;">سبد خرید خالی است</p>
        <p style="font-size: 0.9rem; color: #94a3b8; margin-top: 0.5rem;">محصولی را از لیست انتخاب کنید</p>
      </div>
    `;
    return;
  }

  let html = '';
  calcItems.forEach((item, index) => {
    const itemTotal = item.selectedPrice * item.quantity;

    html += `
      <div class="calc-item">
        <div class="calc-item-header">
          <div class="calc-item-name">${item.name}</div>
          <button class="calc-item-remove" onclick="removeItem(${index})">
            <i class="fas fa-times"></i>
          </button>
        </div>
        <div class="calc-item-controls">
          <div class="quantity-controls">
            <button class="qty-btn" onclick="decreaseQty(${index})">
              <i class="fas fa-minus"></i>
            </button>
            <input type="number" class="qty-input" value="${item.quantity}" min="1" onchange="updateQty(${index}, this.value)">
            <button class="qty-btn" onclick="increaseQty(${index})">
              <i class="fas fa-plus"></i>
            </button>
          </div>
          <input type="number" class="price-input" value="${item.selectedPrice}" min="0" onchange="updatePrice(${index}, this.value)">
          <div class="item-total">${parseInt(itemTotal).toLocaleString('fa-IR')} تومان</div>
        </div>
      </div>
    `;
  });

  calcItemsDiv.innerHTML = html;
}

// بروزرسانی خلاصه
function updateSummary() {
  const totalItems = calcItems.length;
  const totalQuantity = calcItems.reduce((sum, item) => sum + item.quantity, 0);
  const grandTotal = calcItems.reduce((sum, item) => sum + (item.selectedPrice * item.quantity), 0);

  document.getElementById('totalItems').textContent = totalItems;
  document.getElementById('totalQuantity').textContent = totalQuantity;
  document.getElementById('grandTotal').textContent = parseInt(grandTotal).toLocaleString('fa-IR') + ' تومان';
}

function removeItem(index) {
  calcItems.splice(index, 1);
  renderCalculator();
  updateSummary();
}

function increaseQty(index) {
  calcItems[index].quantity++;
  renderCalculator();
  updateSummary();
}

function decreaseQty(index) {
  if (calcItems[index].quantity > 1) {
    calcItems[index].quantity--;
    renderCalculator();
    updateSummary();
  }
}

function updateQty(index, value) {
  const qty = parseInt(value) || 1;
  calcItems[index].quantity = Math.max(1, qty);
  renderCalculator();
  updateSummary();
}

function updatePrice(index, price) {
  calcItems[index].selectedPrice = parseInt(price);
  renderCalculator();
  updateSummary();
}

function clearCalculator() {
  if (!confirm('آیا از پاک کردن همه اقلام مطمئن هستید؟')) return;
  
  calcItems = [];
  renderCalculator();
  updateSummary();
}

function saveCalculation() {
  if (calcItems.length === 0) {
    alert('⚠️ سبد خرید خالی است!');
    return;
  }

  const calculation = {
    items: calcItems,
    totalItems: calcItems.length,
    totalQuantity: calcItems.reduce((sum, item) => sum + item.quantity, 0),
    grandTotal: calcItems.reduce((sum, item) => sum + (item.selectedPrice * item.quantity), 0),
    timestamp: new Date().toISOString()
  };

  // ذخیره در localStorage
  const savedCalculations = JSON.parse(localStorage.getItem('savedCalculations') || '[]');
  savedCalculations.unshift(calculation);
  
  // نگه داشتن 10 محاسبه آخر
  if (savedCalculations.length > 10) {
    savedCalculations.pop();
  }
  
  localStorage.setItem('savedCalculations', JSON.stringify(savedCalculations));
  
  alert('✅ محاسبات ذخیره شد!\n\nمجموع: ' + parseInt(calculation.grandTotal).toLocaleString('fa-IR') + ' تومان');
}

// کیبورد shortcuts
document.addEventListener('keydown', function(e) {
  const searchInput = document.getElementById('searchInput');
  
  if (e.key === '/' && e.target !== searchInput) {
    e.preventDefault();
    searchInput.focus();
  }
  
  if (e.key === 'Escape' && e.target === searchInput) {
    searchInput.value = '';
    renderProducts(allProducts);
  }
  
  if (e.ctrlKey && e.key === 'd') {
    e.preventDefault();
    clearCalculator();
  }
});

// بارگذاری اولیه
document.addEventListener('DOMContentLoaded', function() {
  loadInitialProducts();
  document.getElementById('searchInput').focus();
  console.log('✅ ماشین حساب هوشمند آماده است');
});
</script>
</body>
</html>