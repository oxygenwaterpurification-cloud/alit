<?php
// warranty_return_select.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "technician") {
    header("Location: login.php");
    exit;
}

// دریافت دسته‌بندی‌ها برای فیلتر
$stmtCat = $pdo->query("SELECT id, name FROM categories ORDER BY name");
$categories = $stmtCat->fetchAll(PDO::FETCH_ASSOC);

// دریافت دسته‌بندی انتخاب شده برای فیلتر
$filter_category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;

// دریافت محصولات برای نمایش، همراه با دسته‌بندی و فیلتر
if ($filter_category_id > 0) {
    $stmt = $pdo->prepare("SELECT p.id AS product_id, p.name, p.category_id, c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.category_id = ?
        ORDER BY p.name");
    $stmt->execute([$filter_category_id]);
} else {
    $stmt = $pdo->query("SELECT p.id AS product_id, p.name, p.category_id, c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        ORDER BY c.name, p.name");
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ساختار داده برای ارسال به صفحه والد
$products = [];
foreach ($rows as $row) {
    $cat_id = $row['category_id'] ?? 0;
    $cat_name = $row['category_name'] ?? 'بدون دسته‌بندی';
    $pid = $row['product_id'];

    if (!isset($products[$cat_id])) {
        $products[$cat_id] = [
            'category_name' => $cat_name,
            'items' => []
        ];
    }
    $products[$cat_id]['items'][$pid] = [
        'name' => $row['name']
    ];
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>انتخاب برگشتی و گارانتی</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<!-- FontAwesome for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(239, 68, 68, 0.2) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(245, 158, 11, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(59, 130, 246, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
    min-height: 100vh;
    padding: 1rem;
    color: #1e293b;
    overflow-x: hidden;
  }

  /* اشکال شناور پس‌زمینه */
  .float-shapes {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    overflow: hidden;
    z-index: -1;
    pointer-events: none;
  }

  .shape {
    position: absolute;
    border-radius: 50%;
    animation: float 18s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 130px;
    height: 130px;
    background: linear-gradient(45deg, rgba(239, 68, 68, 0.15), rgba(245, 158, 11, 0.1));
    top: 15%;
    left: 10%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 100px;
    height: 100px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.1), rgba(239, 68, 68, 0.15));
    top: 60%;
    right: 15%;
    animation-delay: 6s;
  }

  .shape:nth-child(3) {
    width: 85px;
    height: 85px;
    background: linear-gradient(45deg, rgba(245, 158, 11, 0.1), rgba(59, 130, 246, 0.1));
    bottom: 25%;
    left: 50%;
    animation-delay: 12s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-25px) rotate(120deg) scale(1.05); }
    66% { transform: translateY(15px) rotate(240deg) scale(0.95); }
  }

  .container {
    max-width: 1000px;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 2rem;
    padding: 1.5rem;
    box-shadow: 
      0 20px 40px rgba(239, 68, 68, 0.2),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.3);
    position: relative;
    overflow: hidden;
  }

  .container::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #ef4444, #f59e0b, #3b82f6, #ef4444);
    background-size: 200% 100%;
    animation: gradient-slide 3s ease infinite;
  }

  @keyframes gradient-slide {
    0% { background-position: 200% 0; }
    100% { background-position: -200% 0; }
  }

  /* هدر با دکمه بستن */
  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
    position: relative;
    z-index: 2;
  }

  h1 {
    font-weight: 900;
    font-size: 1.75rem;
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 50%, #f59e0b 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin: 0;
  }

  h1::before {
    content: "🔄";
    font-size: 2rem;
    animation: spin 3s linear infinite;
  }

  h1::after {
    content: "🛡️";
    font-size: 2rem;
    animation: bounce 2s infinite;
  }

  @keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
  }

  @keyframes bounce {
    0%, 20%, 60%, 100% { transform: translateY(0); }
    40% { transform: translateY(-6px); }
    80% { transform: translateY(-3px); }
  }

  .btn-close-top {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.5rem 1rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.9rem;
  }

  .btn-close-top:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .note-text {
    text-align: center;
    color: #374151;
    font-style: italic;
    font-weight: 700;
    margin-bottom: 1.5rem;
    padding: 1rem;
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border-radius: 1rem;
    border: 2px solid #f59e0b;
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
    position: relative;
    z-index: 1;
    font-size: 0.9rem;
  }

  .search-box {
    margin-bottom: 1.5rem;
    position: relative;
  }

  .search-box::before {
    content: "\f002";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #64748b;
    z-index: 1;
    pointer-events: none;
  }

  input#search {
    width: 100%;
    padding: 0.75rem 3rem 0.75rem 1rem;
    font-size: 1rem;
    border-radius: 1rem;
    border: 2px solid #e2e8f0;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  input#search:focus {
    border-color: #dc2626;
    box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .filter-box {
    margin-bottom: 1.5rem;
    background: rgba(249, 250, 251, 0.9);
    backdrop-filter: blur(10px);
    padding: 1rem;
    border-radius: 1rem;
    border: 2px solid #e5e7eb;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  .filter-box label {
    display: block;
    font-weight: 900;
    color: #1f2937;
    margin-bottom: 0.5rem;
    font-size: 1rem;
  }

  .filter-box select {
    width: 100%;
    padding: 0.75rem 1rem;
    border-radius: 0.75rem;
    border: 2px solid #e2e8f0;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: white;
    font-weight: 600;
  }

  .filter-box select:focus {
    border-color: #dc2626;
    box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .products-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 1rem;
    margin-bottom: 2rem;
  }

  .product-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1rem;
    padding: 1rem;
    box-shadow: 
      0 6px 24px rgba(0, 0, 0, 0.10),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
  }

  .product-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
      rgba(239, 68, 68, 0.05) 0%, 
      rgba(245, 158, 11, 0.05) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .product-card:hover::before {
    opacity: 1;
  }

  .product-card:hover {
    transform: translateY(-6px) scale(1.02);
    box-shadow: 
      0 15px 35px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
  }

  .product-card.category-returned {
    border-right: 4px solid #f59e0b;
    background: linear-gradient(135deg, rgba(255, 251, 235, 0.9) 0%, rgba(254, 243, 199, 0.9) 100%);
  }

  .product-card.category-warranty {
    border-right: 4px solid #3b82f6;
    background: linear-gradient(135deg, rgba(239, 246, 255, 0.9) 0%, rgba(219, 234, 254, 0.9) 100%);
  }

  .product-name {
    font-weight: 900;
    font-size: 1rem;
    color: #1f2937;
    margin-bottom: 0.75rem;
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .product-name::before {
    content: "\f468";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #3b82f6;
  }

  .product-category {
    display: inline-block;
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
    padding: 0.25rem 0.75rem;
    border-radius: 0.75rem;
    font-size: 0.8rem;
    font-weight: 600;
    margin-bottom: 1rem;
    position: relative;
    z-index: 1;
  }

  .controls-section {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem;
    margin-bottom: 1rem;
    position: relative;
    z-index: 1;
  }

  .control-group {
    background: rgba(248, 250, 252, 0.9);
    padding: 0.75rem;
    border-radius: 0.75rem;
    border: 1px solid #e2e8f0;
  }

  .control-group h4 {
    font-weight: 700;
    margin-bottom: 0.5rem;
    color: #374151;
    font-size: 0.85rem;
  }

  .radio-group {
    display: flex;
    gap: 0.5rem;
    justify-content: center;
    align-items: center;
    flex-wrap: wrap;
  }

  .radio-option {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    cursor: pointer;
    transition: all 0.3s ease;
    border: 2px solid transparent;
    font-weight: 600;
    position: relative;
    overflow: hidden;
  }

  .radio-option::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .radio-option:hover::before {
    left: 100%;
  }

  .radio-option.returned {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border-color: #f59e0b;
    color: #92400e;
  }

  .radio-option.warranty {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    border-color: #3b82f6;
    color: #1e40af;
  }

  .radio-option:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
  }

  .radio-option input[type="radio"] {
    margin: 0;
    accent-color: #dc2626;
    transform: scale(1.1);
  }

  .radio-option label {
    font-weight: 700;
    font-size: 0.8rem;
    cursor: pointer;
    margin: 0;
  }

  .type-select {
    width: 100%;
    padding: 0.5rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.5rem;
    background: white;
    font-size: 0.85rem;
    transition: all 0.3s ease;
    font-weight: 600;
  }

  .type-select:focus {
    border-color: #dc2626;
    box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .status-section {
    background: rgba(248, 250, 252, 0.9);
    padding: 0.75rem;
    border-radius: 0.75rem;
    border: 1px solid #e2e8f0;
    text-align: center;
    margin-bottom: 1rem;
    position: relative;
    z-index: 1;
  }

  .status-checkbox {
    transform: scale(1.2);
    accent-color: #22c55e;
    margin-left: 0.5rem;
  }

  .status-label {
    font-weight: 700;
    color: #374151;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    cursor: pointer;
  }

  .btn-add {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 900;
    cursor: pointer;
    font-size: 0.95rem;
    transition: all 0.3s ease;
    box-shadow: 0 4px 16px rgba(220, 38, 38, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    width: 100%;
    position: relative;
    overflow: hidden;
  }

  .btn-add::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .btn-add:hover::before {
    left: 100%;
  }

  .btn-add:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 24px rgba(220, 38, 38, 0.5);
  }

  .btn-add.success {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    box-shadow: 0 4px 16px rgba(16, 185, 129, 0.4);
    transform: scale(1.05);
  }

  .btn-close {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 1rem 2rem;
    border: none;
    border-radius: 1rem;
    font-weight: 900;
    cursor: pointer;
    margin-top: 2rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    transition: all 0.3s ease;
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.3);
    width: 100%;
    max-width: 300px;
    margin-left: auto;
    margin-right: auto;
  }

  .btn-close:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 28px rgba(107, 114, 128, 0.4);
  }

  /* Empty state */
  .empty-state {
    text-align: center;
    padding: 3rem 2rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1.5rem;
    border: 2px dashed #cbd5e1;
    margin: 2rem 0;
    grid-column: 1 / -1;
  }

  .empty-state::before {
    content: "\f468";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    font-size: 3rem;
    display: block;
    margin-bottom: 1rem;
    color: #cbd5e1;
  }

  /* ریسپانسیو */
  @media (max-width: 768px) {
    body {
      padding: 0.5rem;
    }

    .container {
      padding: 1rem;
    }

    .header {
      flex-direction: column;
      gap: 1rem;
      text-align: center;
    }

    h1 {
      font-size: 1.5rem;
      flex-direction: row;
      justify-content: center;
    }

    .products-grid {
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
      gap: 0.75rem;
    }

    .product-card {
      padding: 0.75rem;
    }

    .controls-section {
      grid-template-columns: 1fr;
      gap: 0.5rem;
    }

    .radio-group {
      flex-direction: column;
      gap: 0.5rem;
    }

    .radio-option {
      width: 100%;
      justify-content: center;
    }
  }

  /* انیمیشن ورود */
  @keyframes slideUp {
    from {
      opacity: 0;
      transform: translateY(30px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  .product-card {
    animation: slideUp 0.6s ease-out forwards;
  }

  /* Loading state */
  .loading {
    opacity: 0.7;
    pointer-events: none;
    animation: pulse 1.5s ease-in-out infinite;
  }

  @keyframes pulse {
    0%, 100% { opacity: 0.7; }
    50% { opacity: 0.4; }
  }

  /* اسکرول بار سفارشی */
  ::-webkit-scrollbar {
    width: 8px;
  }

  ::-webkit-scrollbar-track {
    background: rgba(226, 232, 240, 0.5);
    border-radius: 4px;
  }

  ::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, #dc2626, #b91c1c);
    border-radius: 4px;
  }

  ::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, #b91c1c, #991b1b);
  }

  /* افکت ریپل */
  .ripple {
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.5);
    transform: scale(0);
    animation: ripple-animation 0.6s linear;
    pointer-events: none;
  }

  @keyframes ripple-animation {
    to {
      transform: scale(4);
      opacity: 0;
    }
  }
</style>
</head>
<body>
<!-- شکل‌های شناور پس‌زمینه -->
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<div class="container">
  <!-- هدر با دکمه بستن بالا -->
  <div class="header">
    <h1>انتخاب برگشتی و گارانتی</h1>
    <button class="btn-close-top" onclick="window.close()">
      <i class="fas fa-times"></i>
      بستن
    </button>
  </div>
  
  <div class="note-text">
    <i class="fas fa-info-circle" style="margin-left: 0.5rem;"></i>
    🔄 <strong>برگشتی:</strong> کالاهایی که مشتری برگشت داده<br>
    🛡️ <strong>گارانتی:</strong> خدمات گارانتی انجام شده
  </div>
  
  <!-- جستجو -->
  <div class="search-box">
    <input type="text" id="search" onkeyup="filterProducts()" placeholder="جستجوی سریع محصولات..." />
  </div>

  <!-- فیلتر دسته‌بندی -->
  <div class="filter-box">
    <label for="category-filter">
      <i class="fas fa-filter" style="margin-left: 0.5rem;"></i>
      نمایش محصولات دسته‌بندی:
    </label>
    <select id="category-filter" onchange="filterByCategory()">
      <option value="" <?= $filter_category_id === 0 ? 'selected' : '' ?>>همه دسته‌بندی‌ها</option>
      <?php foreach ($categories as $cat): ?>
        <option value="<?= $cat['id'] ?>" <?= $filter_category_id === (int)$cat['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($cat['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  
  <!-- نمایش محصولات به صورت کارت -->
  <div class="products-grid">
    <?php 
    $totalProducts = 0;
    foreach ($products as $cat_id => $category): 
      foreach ($category['items'] as $pid => $product):
        $totalProducts++;
    ?>
      <div class="product-card category-returned" data-category-id="<?= $cat_id ?>" data-name="<?= strtolower($product['name']) ?>">
        <div class="product-name"><?= htmlspecialchars($product['name']) ?></div>
        
        <div class="product-category">
          <i class="fas fa-tag" style="margin-left: 0.25rem;"></i>
          <?= htmlspecialchars($category['category_name']) ?>
        </div>
        
        <div class="controls-section">
          <div class="control-group">
            <h4>
              <i class="fas fa-exchange-alt" style="margin-left: 0.25rem;"></i>
              نوع تراکنش:
            </h4>
            <select class="type-select" data-item-id="<?= $pid ?>">
              <option value="+">💰 واریز (+)</option>
              <option value="-" selected>💸 کسر (-)</option>
            </select>
          </div>
          
          <div class="control-group">
            <h4>
              <i class="fas fa-tags" style="margin-left: 0.25rem;"></i>
              دسته‌بندی:
            </h4>
            <div class="radio-group">
              <div class="radio-option returned">
                <input type="radio" id="returned_<?= $pid ?>" name="category_<?= $pid ?>" value="returned" data-item-id="<?= $pid ?>" onchange="updateCardStyle(this)" checked />
                <label for="returned_<?= $pid ?>">🔄 برگشتی</label>
              </div>
              <div class="radio-option warranty">
                <input type="radio" id="warranty_<?= $pid ?>" name="category_<?= $pid ?>" value="warranty" data-item-id="<?= $pid ?>" onchange="updateCardStyle(this)" />
                <label for="warranty_<?= $pid ?>">🛡️ گارانتی</label>
              </div>
            </div>
          </div>
        </div>
        
        <div class="status-section">
          <label class="status-label">
            <i class="fas fa-toggle-on" style="color: #22c55e;"></i>
            <input type="checkbox" class="status-checkbox" data-item-id="<?= $pid ?>" checked />
            وضعیت باز
          </label>
        </div>
        
        <button class="btn-add" onclick="addItem(<?= $pid ?>, '<?= addslashes($product['name']) ?>')">
          <i class="fas fa-plus"></i>
          افزودن آیتم
        </button>
      </div>
    <?php 
      endforeach;
    endforeach; 
    ?>

    <?php if ($totalProducts === 0): ?>
      <div class="empty-state">
        <h3>محصولی یافت نشد</h3>
        <p>لطفاً فیلترهای مختلف را امتحان کنید یا ابتدا محصولاتی در انبار ثبت کنید.</p>
      </div>
    <?php endif; ?>
  </div>
  
  <button class="btn-close" onclick="window.close()">
    <i class="fas fa-times"></i>
    بستن پنجره
  </button>
</div>

<script>
// جستجو در آیتم‌ها
function filterProducts() {
  const input = document.getElementById('search');
  const filter = input.value.toLowerCase();
  const productCards = document.querySelectorAll('.product-card');
  
  productCards.forEach(card => {
    const productName = card.getAttribute('data-name');
    if (productName.includes(filter)) {
      card.style.display = 'block';
      card.style.animation = 'slideUp 0.3s ease-out';
    } else {
      card.style.display = 'none';
    }
  });
}

// فیلتر دسته‌بندی با تغییر سلکت
function filterByCategory() {
  const select = document.getElementById('category-filter');
  const categoryId = select.value;
  if (categoryId === '') {
    window.location.href = 'warranty_return_select.php';
  } else {
    window.location.href = 'warranty_return_select.php?category_id=' + encodeURIComponent(categoryId);
  }
}

// تغییر استایل کارت بر اساس دسته‌بندی
function updateCardStyle(radioElement) {
  const card = radioElement.closest('.product-card');
  card.classList.remove('category-returned', 'category-warranty');
  
  if (radioElement.value === 'returned') {
    card.classList.add('category-returned');
  } else if (radioElement.value === 'warranty') {
    card.classList.add('category-warranty');
  }
}

// مقداردهی اولیه استایل‌ها
document.addEventListener('DOMContentLoaded', function() {
  document.querySelectorAll('input[type="radio"]:checked').forEach(radio => {
    updateCardStyle(radio);
  });

  // انیمیشن بارگذاری
  window.addEventListener('load', function() {
    document.body.style.opacity = '0';
    document.body.style.transition = 'opacity 0.5s ease';
    
    setTimeout(() => {
      document.body.style.opacity = '1';
    }, 100);
  });

  // اسکرول smooth برای کارت‌ها
  const productCards = document.querySelectorAll('.product-card');
  const observer = new IntersectionObserver((entries) => {
    entries.forEach((entry, index) => {
      if (entry.isIntersecting) {
        setTimeout(() => {
          entry.target.style.opacity = '1';
          entry.target.style.transform = 'translateY(0)';
        }, index * 50);
      }
    });
  });

  productCards.forEach(card => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(20px)';
    card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
    observer.observe(card);
  });

  // کیبورد shortcuts
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      window.close();
    }
  });
});

function addItem(itemId, itemName) {
  const card = document.querySelector(`.product-card [data-item-id="${itemId}"]`).closest('.product-card');
  const typeSelect = card.querySelector('.type-select');
  const categoryRadio = card.querySelector(`input[name="category_${itemId}"]:checked`);
  const statusCheckbox = card.querySelector('.status-checkbox');
  
  const selectedType = typeSelect.value;
  const selectedCategory = categoryRadio ? categoryRadio.value : 'returned';
  const isOpen = statusCheckbox.checked;
  
  console.log('Debug - آیتم ارسالی:', {
    id: itemId,
    name: itemName,
    type: selectedType,
    category: selectedCategory
  });
  
  // ساختار داده برای ارسال به صفحه والد
  const itemData = {
    id: itemId,
    name: itemName,
    price: 1, // قیمت پیش‌فرض برای برگشتی/گارانتی
    type: selectedType,
    category: selectedCategory,
    status_open: isOpen ? 1 : 0
  };
  
  // ارسال داده به صفحه والد
  if (window.opener && window.opener.addInventoryItem) {
    window.opener.addInventoryItem(itemData);
    
    // نمایش پیام موفقیت با انیمیشن
    const button = card.querySelector('.btn-add');
    const originalContent = button.innerHTML;
    button.innerHTML = '<i class="fas fa-check"></i> اضافه شد!';
    button.classList.add('success');
    
    // افکت ریپل
    createRipple(button);
    
    setTimeout(() => {
      button.innerHTML = originalContent;
      button.classList.remove('success');
    }, 2000);
    
    console.log('✅ آیتم با موفقیت ارسال شد:', itemData);
  } else {
    alert('❌ خطا در ارتباط با صفحه اصلی');
    console.error('❌ window.opener یا addInventoryItem در دسترس نیست');
  }
}

// افکت ریپل
function createRipple(element) {
  const ripple = document.createElement('span');
  const rect = element.getBoundingClientRect();
  const size = Math.max(rect.width, rect.height);
  
  ripple.style.width = ripple.style.height = size + 'px';
  ripple.style.left = (rect.width / 2 - size / 2) + 'px';
  ripple.style.top = (rect.height / 2 - size / 2) + 'px';
  ripple.classList.add('ripple');
  
  element.style.position = 'relative';
  element.style.overflow = 'hidden';
  element.appendChild(ripple);
  
  setTimeout(() => {
    ripple.remove();
  }, 600);
}
</script>
</body>
</html>