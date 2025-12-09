<?php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || !in_array($_SESSION["role"], ["technician", "admin"])) {
    header("Location: login.php");
    exit;
}

$dashboard_link = $_SESSION["role"] === "admin" ? "admin_dashboard.php" : "technician_dashboard.php";

$stmtCat = $pdo->query("SELECT id, name FROM categories ORDER BY name");
$categories = $stmtCat->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("
    SELECT p.id AS product_id, p.name, p.alarm_configs, p.warranty_months,
           pp.id AS price_id, pp.price, pp.partner_price,
           c.id AS category_id, c.name AS category_name
    FROM products p
    LEFT JOIN product_prices pp ON p.id = pp.product_id
    LEFT JOIN categories c ON p.category_id = c.id
    ORDER BY p.name, pp.price DESC
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$products = [];
foreach ($rows as $row) {
    $pid = $row['product_id'];
    if (!isset($products[$pid])) {
        $alarmConfigs = [];
        if (!empty($row['alarm_configs'])) {
            $decoded = json_decode($row['alarm_configs'], true);
            if (is_array($decoded)) {
                $alarmConfigs = $decoded;
            }
        }
        
        $stmtComp = $pdo->prepare("
            SELECT pc.id, pc.quantity, p.id as comp_product_id, p.name as comp_name, p.alarm_configs as comp_alarm_configs
            FROM product_components pc
            JOIN products p ON pc.component_product_id = p.id
            WHERE pc.parent_product_id = ?
        ");
        $stmtComp->execute([$pid]);
        $components = [];
        while ($comp = $stmtComp->fetch(PDO::FETCH_ASSOC)) {
            $compAlarmConfigs = [];
            if (!empty($comp['comp_alarm_configs'])) {
                $decoded = json_decode($comp['comp_alarm_configs'], true);
                if (is_array($decoded)) {
                    $compAlarmConfigs = $decoded;
                }
            }
            $components[] = [
                'id' => $comp['id'],
                'product_id' => $comp['comp_product_id'],
                'name' => $comp['comp_name'],
                'quantity' => $comp['quantity'],
                'alarm_configs' => $compAlarmConfigs
            ];
        }
        
        $products[$pid] = [
            'id' => $pid,
            'name' => $row['name'],
            'category_id' => $row['category_id'] ?? 0,
            'category_name' => $row['category_name'] ?? 'بدون دسته‌بندی',
            'alarm_configs' => $alarmConfigs,
            'warranty_months' => $row['warranty_months'],
            'prices' => [],
            'components' => $components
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
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>انتخاب برای فاکتور فروش</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: radial-gradient(circle at 20% 80%, rgba(245, 158, 11, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(217, 119, 6, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(180, 83, 9, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    min-height: 100vh;
    padding: 0.5rem;
    color: #1e293b;
    overflow-x: hidden;
  }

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
    animation: float 20s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 80px;
    height: 80px;
    background: linear-gradient(45deg, rgba(245, 158, 11, 0.1), rgba(217, 119, 6, 0.1));
    top: 10%;
    left: 15%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 60px;
    height: 60px;
    background: linear-gradient(45deg, rgba(217, 119, 6, 0.1), rgba(180, 83, 9, 0.1));
    top: 70%;
    right: 20%;
    animation-delay: 7s;
  }

  .shape:nth-child(3) {
    width: 70px;
    height: 70px;
    background: linear-gradient(45deg, rgba(180, 83, 9, 0.1), rgba(245, 158, 11, 0.1));
    bottom: 20%;
    left: 60%;
    animation-delay: 14s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-20px) rotate(120deg) scale(1.05); }
    66% { transform: translateY(15px) rotate(240deg) scale(0.95); }
  }

  .back-dashboard {
    position: fixed;
    top: 1.5rem;
    right: 1.5rem;
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.25rem;
    border-radius: 1rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
    transition: all 0.3s ease;
    z-index: 1000;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
    font-size: 0.9rem;
  }

  .back-dashboard::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
    border-radius: 1rem;
  }

  .back-dashboard:hover::before {
    left: 100%;
  }

  .back-dashboard:hover {
    transform: translateY(-3px) scale(1.05);
    box-shadow: 0 8px 30px rgba(107, 114, 128, 0.5);
  }

  .container {
    max-width: 1400px;
    margin: 0 auto;
    padding-top: 1rem;
  }

  h1 {
    text-align: center;
    font-weight: 900;
    font-size: 1.5rem;
    margin-bottom: 1rem;
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 50%, #b45309 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }

  h1::before {
    content: "🧾";
    font-size: 1.75rem;
    animation: bounce 2s infinite;
  }

  @keyframes bounce {
    0%, 20%, 60%, 100% { transform: translateY(0); }
    40% { transform: translateY(-8px); }
    80% { transform: translateY(-4px); }
  }

  .top-action-buttons {
    display: flex;
    gap: 1rem;
    justify-content: center;
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
  }

  .top-action-btn {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    border: none;
    border-radius: 0.75rem;
    padding: 0.875rem 1.5rem;
    font-size: 1rem;
    font-weight: 900;
    cursor: pointer;
    box-shadow: 0 4px 16px rgba(16, 185, 129, 0.3);
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    position: relative;
    overflow: hidden;
    text-decoration: none;
    min-width: 160px;
  }

  .top-action-btn.submit {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    box-shadow: 0 4px 16px rgba(245, 158, 11, 0.3);
  }

  .top-action-btn::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .top-action-btn:hover::before {
    left: 100%;
  }

  .top-action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .top-action-btn.submit:hover {
    box-shadow: 0 6px 20px rgba(245, 158, 11, 0.4);
  }

  .filters-search-compact {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    padding: 1.5rem;
    border-radius: 1.25rem;
    margin-bottom: 1rem;
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
    display: flex;
    flex-direction: column;
    gap: 1rem;
  }

  .filter-row {
    display: flex;
    gap: 1rem;
    align-items: center;
  }

  .category-select {
    flex: 1;
    padding: 0.75rem 1rem;
    border-radius: 1rem;
    border: 2px solid #e2e8f0;
    background: rgba(255, 255, 255, 0.95);
    font-size: 1rem;
    font-weight: 600;
    transition: all 0.3s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
  }

  .category-select:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.15), 0 2px 8px rgba(0, 0, 0, 0.05);
    outline: none;
    transform: translateY(-1px);
  }

  #search {
    flex: 2;
    padding: 1rem 1.25rem 1rem 3rem;
    font-size: 1.1rem;
    font-weight: 500;
    border-radius: 1.25rem;
    border: 3px solid #e2e8f0;
    background: rgba(255, 255, 255, 0.98);
    transition: all 0.3s ease;
    position: relative;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.08);
    min-height: 52px;
  }

  #search:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 5px rgba(245, 158, 11, 0.2), 0 6px 20px rgba(245, 158, 11, 0.15);
    outline: none;
    transform: translateY(-2px) scale(1.02);
    background: rgba(255, 255, 255, 1);
  }

  #search::placeholder {
    color: #94a3b8;
    font-weight: 500;
    font-size: 1rem;
  }

  .search-wrapper {
    position: relative;
    flex: 2;
  }

  .search-wrapper::before {
    content: "\f002";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #64748b;
    z-index: 2;
    pointer-events: none;
    font-size: 1rem;
    transition: all 0.3s ease;
  }

  .search-wrapper:focus-within::before {
    color: #f59e0b;
    transform: translateY(-50%) scale(1.1);
  }

  .search-clear {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 50%;
    width: 24px;
    height: 24px;
    cursor: pointer;
    display: none;
    align-items: center;
    justify-content: center;
    font-size: 0.8rem;
    z-index: 2;
    transition: all 0.2s ease;
  }

  .search-clear:hover {
    background: #dc2626;
    transform: translateY(-50%) scale(1.1);
  }

  .search-clear.show {
    display: flex;
  }

  /* ⭐ نمایش Grid محصولات */
  .product-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 1rem;
    margin-bottom: 1rem;
  }

  .product-item {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1rem;
    padding: 1rem;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    min-height: 200px;
  }

  .product-item::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.05) 0%, rgba(217, 119, 6, 0.05) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .product-item:hover::before {
    opacity: 1;
  }

  .product-item:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12), inset 0 1px 0 rgba(255, 255, 255, 0.8);
  }

  .product-item.recently-selected {
    border: 2px solid #10b981;
    background: linear-gradient(135deg, rgba(16, 185, 129, 0.05) 0%, rgba(5, 150, 105, 0.05) 100%);
  }

  .product-item.recently-selected::after {
    content: "⭐";
    position: absolute;
    top: 0.5rem;
    left: 0.5rem;
    font-size: 1.2rem;
    animation: pulse 2s infinite;
  }

  @keyframes pulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.7; transform: scale(1.1); }
  }

  .product-name {
    font-weight: 900;
    font-size: 0.95rem;
    margin-bottom: 0.5rem;
    color: #1f2937;
    position: relative;
    z-index: 1;
    line-height: 1.3;
  }

  .category-name {
    font-size: 0.75rem;
    color: #64748b;
    margin-bottom: 0.75rem;
    font-weight: 600;
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  .category-name::before {
    content: "\f02b";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #f59e0b;
    font-size: 0.7rem;
  }

  .product-alarms {
    background: linear-gradient(135deg, #fed7aa 0%, #fde68a 100%);
    border: 1px solid #fb923c;
    border-radius: 0.5rem;
    padding: 0.5rem;
    margin-bottom: 0.5rem;
    font-size: 0.7rem;
    position: relative;
    z-index: 1;
  }

  .alarm-badge {
    display: inline-block;
    background: white;
    color: #9a3412;
    padding: 0.2rem 0.4rem;
    border-radius: 0.25rem;
    margin: 0.15rem;
    font-weight: 700;
    font-size: 0.65rem;
  }

  .product-warranty {
    background: linear-gradient(135deg, #ddd6fe 0%, #c4b5fd 100%);
    border: 1px solid #a78bfa;
    border-radius: 0.5rem;
    padding: 0.4rem;
    margin-bottom: 0.5rem;
    font-size: 0.7rem;
    color: #5b21b6;
    font-weight: 700;
    position: relative;
    z-index: 1;
  }

  .product-components {
    background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
    border: 2px solid #0ea5e9;
    border-radius: 0.75rem;
    padding: 0.6rem;
    margin-bottom: 0.75rem;
    position: relative;
    z-index: 1;
  }

  .components-title {
    font-size: 0.75rem;
    font-weight: 900;
    color: #0c4a6e;
    margin-bottom: 0.4rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .component-item {
    background: white;
    padding: 0.4rem;
    border-radius: 0.5rem;
    margin-bottom: 0.4rem;
    border: 1px solid #7dd3fc;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.25rem;
  }

  .component-item:last-child {
    margin-bottom: 0;
  }

  .component-name {
    font-weight: 700;
    color: #0c4a6e;
    font-size: 0.7rem;
  }

  .component-alarms {
    display: flex;
    gap: 0.25rem;
    flex-wrap: wrap;
  }

  .component-alarm-badge {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
    color: white;
    padding: 0.15rem 0.4rem;
    border-radius: 0.25rem;
    font-size: 0.65rem;
    font-weight: 700;
  }

  .prices {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    position: relative;
    z-index: 1;
    margin-top: auto;
  }

  .price-button {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 2px 8px rgba(245, 158, 11, 0.25);
    transition: all 0.3s ease;
    user-select: none;
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.8rem;
    flex: 1;
    justify-content: center;
    min-width: 100px;
  }

  .price-button::before {
    content: "\f51e";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    font-size: 0.7rem;
  }

  .price-button:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
  }

  .price-button.selected {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.4);
    transform: scale(1.02);
  }

  .price-button.partner {
    background: linear-gradient(135deg, #fb923c 0%, #f97316 100%);
  }

  .confirmed-list {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    padding: 1rem;
    border-radius: 1rem;
    margin-bottom: 1rem;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .confirmed-list h2 {
    margin: 0 0 0.75rem 0;
    font-weight: 900;
    color: #1f2937;
    font-size: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .confirmed-list h2::before {
    content: "\f0cb";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #f59e0b;
    font-size: 0.9rem;
  }

  #confirmed-items-list {
    list-style: none;
    padding: 0;
    margin: 0;
  }

  #confirmed-items-list li {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    margin-bottom: 0.5rem;
    padding: 0.75rem;
    border-radius: 0.75rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 0.5rem;
    border: 1px solid #f59e0b;
    transition: all 0.3s ease;
    font-size: 0.85rem;
  }

  #confirmed-items-list li:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(245, 158, 11, 0.15);
  }

  #confirmed-items-list li button.remove-item {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    border: none;
    color: white;
    border-radius: 0.5rem;
    padding: 0.25rem 0.5rem;
    cursor: pointer;
    font-weight: 700;
    transition: all 0.3s ease;
    box-shadow: 0 2px 6px rgba(239, 68, 68, 0.25);
    font-size: 0.7rem;
  }

  #confirmed-items-list li button.remove-item:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(239, 68, 68, 0.3);
  }

  #confirmed-items-list li input.count-input {
    width: 60px;
    padding: 0.25rem;
    border-radius: 0.5rem;
    border: 2px solid #cbd5e1;
    font-size: 0.8rem;
    text-align: center;
    font-weight: 700;
    transition: all 0.3s ease;
  }

  #confirmed-items-list li input.count-input:focus {
    border-color: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.1);
    outline: none;
  }

  #total-amount {
    font-weight: 900;
    font-size: 1rem;
    margin-top: 0.75rem;
    text-align: center;
    padding: 0.75rem;
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border-radius: 0.75rem;
    color: #d97706;
    border: 2px solid #f59e0b;
    box-shadow: 0 2px 8px rgba(245, 158, 11, 0.15);
  }

  .confirm-selection-btn {
    width: 100%;
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    border: none;
    border-radius: 0.75rem;
    padding: 0.75rem 1rem;
    font-size: 0.9rem;
    font-weight: 900;
    cursor: pointer;
    box-shadow: 0 3px 12px rgba(16, 185, 129, 0.3);
    transition: all 0.3s ease;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    position: relative;
    overflow: hidden;
  }

  .confirm-selection-btn::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .confirm-selection-btn:hover::before {
    left: 100%;
  }

  .confirm-selection-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(16, 185, 129, 0.4);
  }

  .clear-all-btn {
    width: 100%;
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    border: none;
    border-radius: 0.75rem;
    padding: 0.5rem 1rem;
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
    margin-bottom: 0.75rem;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
  }

  .clear-all-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
  }

  .submit-button {
    width: 100%;
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    border: none;
    border-radius: 1rem;
    padding: 0.75rem 1.5rem;
    font-size: 1rem;
    font-weight: 900;
    cursor: pointer;
    box-shadow: 0 4px 16px rgba(245, 158, 11, 0.3);
    transition: all 0.3s ease;
    user-select: none;
    margin: 0.5rem auto;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    position: relative;
    overflow: hidden;
  }

  .submit-button::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .submit-button:hover::before {
    left: 100%;
  }

  .submit-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(245, 158, 11, 0.4);
  }

  .empty-state {
    text-align: center;
    padding: 2rem 1rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1rem;
    border: 2px dashed #cbd5e1;
    margin: 1rem 0;
    grid-column: 1 / -1;
  }

  .empty-state::before {
    content: "\f187";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    font-size: 2rem;
    display: block;
    margin-bottom: 0.75rem;
    color: #cbd5e1;
  }

  .help-section {
    background: linear-gradient(135deg, #fef3e2 0%, #fed7aa 100%);
    border: 1px solid #f59e0b;
    border-radius: 0.75rem;
    padding: 0.75rem;
    margin-bottom: 1rem;
    color: #b45309;
  }

  .help-section h3 {
    margin: 0 0 0.5rem 0;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.9rem;
  }

  .help-section ul {
    margin: 0;
    padding-right: 1rem;
    font-size: 0.75rem;
    list-style-type: disc;
  }

  .help-section ul li {
    margin-bottom: 0.25rem;
  }

  .loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(5px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 2000;
  }

  .loading-spinner {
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

  @media (max-width: 1200px) {
    .product-list {
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    }
  }

  @media (max-width: 768px) {
    body { padding: 0.25rem; }
    .back-dashboard { top: 1rem; right: 1rem; padding: 0.5rem 1rem; font-size: 0.8rem; }
    .container { padding: 0; padding-top: 0.5rem; }
    h1 { font-size: 1.25rem; margin-bottom: 0.75rem; }
    .top-action-buttons { flex-direction: column; gap: 0.75rem; margin-bottom: 1rem; }
    .top-action-btn { width: 100%; padding: 0.75rem 1rem; font-size: 0.9rem; min-width: auto; }
    .filters-search-compact { padding: 1rem; margin-bottom: 0.75rem; }
    .filter-row { gap: 0.75rem; }
    #search { padding: 0.875rem 1rem 0.875rem 2.5rem; font-size: 1rem; min-height: 48px; }
    .search-wrapper::before { font-size: 0.9rem; right: 0.75rem; }
    .product-list {
      grid-template-columns: 1fr;
    }
    .product-item { padding: 0.75rem; min-height: auto; }
    .product-name { font-size: 0.9rem; }
    #confirmed-items-list li { flex-direction: column; gap: 0.5rem; text-align: center; padding: 0.5rem; }
    #confirmed-items-list li input.count-input { width: 50px; }
  }

  @media (max-width: 480px) {
    h1 { font-size: 1.1rem; }
    .filter-row { flex-direction: column; gap: 0.75rem; }
    .category-select, .search-wrapper { flex: none; width: 100%; }
    #search { padding: 0.75rem 1rem 0.75rem 2.5rem; font-size: 0.95rem; min-height: 44px; }
  }

  @keyframes slideUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
  }

  .product-item {
    animation: slideUp 0.4s ease-out forwards;
  }

  .loading {
    opacity: 0.7;
    pointer-events: none;
    animation: pulse-loading 1.5s ease-in-out infinite;
  }

  @keyframes pulse-loading {
    0%, 100% { opacity: 0.7; }
    50% { opacity: 0.4; }
  }

  ::-webkit-scrollbar { width: 6px; }
  ::-webkit-scrollbar-track { background: rgba(226, 232, 240, 0.5); border-radius: 3px; }
  ::-webkit-scrollbar-thumb { background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 3px; }
  ::-webkit-scrollbar-thumb:hover { background: linear-gradient(135deg, #d97706, #b45309); }

  @keyframes fadeOut {
    to { opacity: 0; transform: scale(0.8); }
  }

  .ripple {
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.4);
    transform: scale(0);
    animation: ripple-animation 0.6s linear;
    pointer-events: none;
  }

  @keyframes ripple-animation {
    to { transform: scale(4); opacity: 0; }
  }
</style>
</head>
<body>
<div class="float-shapes">
  <div class="shape"></div>
  <div class="shape"></div>
  <div class="shape"></div>
</div>

<a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت به داشبورد
</a>

<div class="loading-overlay" id="loadingOverlay">
  <div class="loading-spinner"></div>
</div>

<div class="container">
  <h1>انتخاب برای فاکتور فروش</h1>

  <div class="top-action-buttons">
    <button class="top-action-btn" type="button" id="top-confirm-btn">
      <i class="fas fa-check"></i>
      ثبت انتخاب‌ها
    </button>
    <button class="top-action-btn submit" type="button" id="top-submit-btn">
      <i class="fas fa-rocket"></i>
      ثبت نهایی
    </button>
  </div>

  <div class="filters-search-compact">
    <div class="filter-row">
      <select class="category-select" id="categoryFilter">
        <option value="">همه دسته‌ها</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="search-wrapper">
        <input type="text" id="search" placeholder="نام محصول را تایپ کنید..." />
        <button type="button" class="search-clear" id="searchClear">&times;</button>
      </div>
    </div>
  </div>

  <div class="product-list"></div>

  <div class="confirmed-list">
    <h2>موارد ثبت شده</h2>
    <button class="clear-all-btn" type="button" onclick="clearAllData()">
      <i class="fas fa-trash"></i> پاک کردن همه
    </button>
    <ul id="confirmed-items-list">
      <li style="text-align:center; color:#64748b; background:rgba(248,250,252,0.8); border:2px dashed #cbd5e1;">
        <i class="fas fa-info-circle" style="margin-left: 0.25rem;"></i>
        هیچ موردی ثبت نشده است
      </li>
    </ul>
    <div id="total-amount">💰 جمع کل: 0 تومان</div>
  </div>

  <div class="help-section">
    <h3><i class="fas fa-info-circle"></i> راهنما</h3>
    <ul>
      <li><strong>انتخاب محصول:</strong> روی قیمت کلیک کنید</li>
      <li><strong>کامپوننت‌ها:</strong> فیلترها و قطعات دستگاه با آلارم‌هایشان نمایش داده می‌شوند</li>
      <li><strong>ثبت موقت:</strong> انتخاب‌ها را ثبت کنید</li>
      <li><strong>ثبت نهایی:</strong> همه آیتم‌ها ارسال شوند</li>
      <li><strong>⭐ محصولات ستاره‌دار:</strong> پرتکرارترین انتخاب‌های شما</li>
    </ul>
  </div>

  <button class="confirm-selection-btn" type="button">
    <i class="fas fa-check"></i>
    ثبت انتخاب‌ها
  </button>

  <button class="submit-button" type="button">
    <i class="fas fa-rocket"></i>
    ثبت نهایی
  </button>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const products = <?= json_encode(array_values($products), JSON_UNESCAPED_UNICODE) ?>;
  
  console.log('📦 تعداد محصولات بارگذاری شده:', products.length);
  
  const container = document.querySelector('.product-list');
  const searchInput = document.getElementById('search');
  const searchClear = document.getElementById('searchClear');
  const categorySelect = document.getElementById('categoryFilter');
  const submitButton = document.querySelector('.submit-button');
  const confirmSelectionBtn = document.querySelector('.confirm-selection-btn');
  const topConfirmBtn = document.getElementById('top-confirm-btn');
  const topSubmitBtn = document.getElementById('top-submit-btn');

  let selectedItems = [];
  let confirmedItems = [];
  let productHistory = {};

  function loadProductHistory() {
    try {
      const saved = localStorage.getItem('product_selection_history');
      if (saved) {
        productHistory = JSON.parse(saved);
        console.log('✅ تاریخچه بارگذاری شد:', Object.keys(productHistory).length, 'محصول');
      }
    } catch (e) {
      console.warn('⚠️ خطا در بارگذاری تاریخچه');
      productHistory = {};
    }
  }

  function saveProductHistory() {
    try {
      localStorage.setItem('product_selection_history', JSON.stringify(productHistory));
    } catch (e) {
      console.warn('⚠️ خطا در ذخیره تاریخچه');
    }
  }

  function recordProductSelection(productName) {
    if (!productHistory[productName]) {
      productHistory[productName] = { count: 0, lastSelected: null };
    }
    productHistory[productName].count++;
    productHistory[productName].lastSelected = Date.now();
    saveProductHistory();
    console.log(`📊 محصول "${productName}" ثبت شد. تعداد کل: ${productHistory[productName].count}`);
  }

  function getProductScore(productName) {
    if (!productHistory[productName]) return 0;
    const history = productHistory[productName];
    const hoursSinceLastSelection = (Date.now() - history.lastSelected) / (1000 * 60 * 60);
    const timeWeight = Math.max(0.1, 1 - (hoursSinceLastSelection / (24 * 30)));
    return history.count * timeWeight * 1000;
  }

  function sortProductsByHistory(productsArray) {
    return productsArray.sort((a, b) => {
      const scoreA = getProductScore(a.name);
      const scoreB = getProductScore(b.name);
      if (scoreB === scoreA) {
        return a.name.localeCompare(b.name, 'fa');
      }
      return scoreB - scoreA;
    });
  }

  searchInput.addEventListener('input', function() {
    if (this.value.length > 0) {
      searchClear.classList.add('show');
    } else {
      searchClear.classList.remove('show');
    }
    filterProducts();
  });

  searchClear.addEventListener('click', function() {
    searchInput.value = '';
    searchClear.classList.remove('show');
    searchInput.focus();
    filterProducts();
  });

  searchInput.focus();

  // ⭐⭐ تابع clearAllData - بدون پرسیدن سوال برای تاریخچه
  function clearAllData() {
    try {
      localStorage.removeItem('sales_confirmed_items');
      localStorage.removeItem('sales_selected_items');
      // ⭐ تاریخچه محصولات حفظ می‌شود
    } catch (e) {
      console.warn('خطا در پاک کردن localStorage');
    }
    
    selectedItems = [];
    confirmedItems = [];
    
    updateUI();
    renderConfirmedItems();
    
    searchInput.value = '';
    searchClear.classList.remove('show');
    categorySelect.value = '';
    
    filterProducts();
    
    console.log('✅ موارد انتخاب شده پاک شد (تاریخچه حفظ شد)');
  }

  function toggleSelection(item) {
    const index = selectedItems.findIndex(i => 
      i.name === item.name && 
      i.price === item.price && 
      i.category === item.category &&
      i.product_id === item.product_id
    );
    
    if (index === -1) {
      selectedItems.push(item);
      recordProductSelection(item.name);
      console.log('✅ آیتم به انتخاب‌ها اضافه شد:', item.name, '- قیمت:', item.price);
      setTimeout(() => { filterProducts(); }, 100);
    } else {
      selectedItems.splice(index, 1);
      console.log('❌ آیتم از انتخاب‌ها حذف شد:', item.name);
    }
    updateUI();
  }

  function updateUI() {
    document.querySelectorAll('.price-button').forEach(btn => {
      const itemData = {
        name: btn.dataset.name,
        price: Number(btn.dataset.price),
        category: btn.dataset.category,
        product_id: btn.dataset.productId
      };
      
      const selected = selectedItems.some(i => 
        i.name === itemData.name && 
        i.price === itemData.price && 
        i.category === itemData.category &&
        i.product_id === itemData.product_id
      );
      
      btn.classList.toggle('selected', selected);
    });
  }

  function renderProducts(filteredProducts) {
    container.innerHTML = '';
    
    if (filteredProducts.length === 0) {
      container.innerHTML = '<div class="empty-state"><h3>محصولی یافت نشد</h3><p>فیلترهای مختلف را امتحان کنید</p></div>';
      return;
    }
    
    const sortedProducts = sortProductsByHistory([...filteredProducts]);
    
    sortedProducts.forEach((product, index) => {
      const div = document.createElement('div');
      div.className = 'product-item';
      div.dataset.name = product.name.toLowerCase();
      div.dataset.categoryId = product.category_id;
      div.style.animationDelay = (index * 0.02) + 's';

      const isRecentlySelected = productHistory[product.name] && productHistory[product.name].count > 0;
      if (isRecentlySelected) {
        div.classList.add('recently-selected');
      }

      let alarmsHtml = '';
      if (product.alarm_configs && product.alarm_configs.length > 0) {
        alarmsHtml = '<div class="product-alarms"><i class="fas fa-bell"></i> آلارم: ';
        product.alarm_configs.forEach(alarm => {
          alarmsHtml += `<span class="alarm-badge">${alarm.months}m</span>`;
        });
        alarmsHtml += '</div>';
      }

      let warrantyHtml = '';
      if (product.warranty_months) {
        warrantyHtml = `<div class="product-warranty"><i class="fas fa-shield-alt"></i> گارانتی: ${product.warranty_months}م</div>`;
      }

      let componentsHtml = '';
      if (product.components && product.components.length > 0) {
        componentsHtml = '<div class="product-components">';
        componentsHtml += '<div class="components-title"><i class="fas fa-cubes"></i> کامپوننت‌ها:</div>';
        
        product.components.forEach(comp => {
          let compAlarmsHtml = '';
          if (comp.alarm_configs && comp.alarm_configs.length > 0) {
            compAlarmsHtml = '<div class="component-alarms">';
            comp.alarm_configs.forEach(alarm => {
              compAlarmsHtml += `<span class="component-alarm-badge">${alarm.months}m</span>`;
            });
            compAlarmsHtml += '</div>';
          }
          
          componentsHtml += `
            <div class="component-item">
              <span class="component-name">${comp.quantity}× ${comp.name}</span>
              ${compAlarmsHtml}
            </div>
          `;
        });
        componentsHtml += '</div>';
      }

      let pricesHtml = '';
      product.prices.forEach(p => {
        const componentsJson = JSON.stringify(product.components || []);
        const alarmConfigsJson = JSON.stringify(product.alarm_configs || []);
        
        pricesHtml += `<button type="button" class="price-button" 
          data-price="${p.price}" 
          data-partner-price="${p.partner_price || ''}"
          data-name="${product.name}" 
          data-product-id="${product.id}"
          data-category="${product.category_name}"
          data-alarm-configs='${alarmConfigsJson}'
          data-warranty-months="${product.warranty_months || ''}"
          data-components='${componentsJson}'
          >${(p.price / 1000).toLocaleString()}K</button>`;
        
        if (p.partner_price) {
          pricesHtml += `<button type="button" class="price-button partner" 
            data-price="${p.partner_price}" 
            data-partner-price="${p.partner_price}"
            data-name="${product.name}" 
            data-product-id="${product.id}"
            data-category="${product.category_name}"
            data-alarm-configs='${alarmConfigsJson}'
            data-warranty-months="${product.warranty_months || ''}"
            data-components='${componentsJson}'
            >همکار: ${(p.partner_price / 1000).toLocaleString()}K</button>`;
        }
      });

      div.innerHTML = `
        <div class="product-name">${product.name}</div>
        <div class="category-name">${product.category_name}</div>
        ${alarmsHtml}
        ${warrantyHtml}
        ${componentsHtml}
        <div class="prices">${pricesHtml}</div>
      `;
      container.appendChild(div);
    });

    container.querySelectorAll('.price-button').forEach(btn => {
      btn.addEventListener('click', e => {
        const name = e.target.dataset.name;
        const price = Number(e.target.dataset.price);
        const category = e.target.dataset.category;
        const productId = e.target.dataset.productId;
        const alarmConfigs = JSON.parse(e.target.dataset.alarmConfigs || '[]');
        const warrantyMonths = e.target.dataset.warrantyMonths;
        const components = JSON.parse(e.target.dataset.components || '[]');
        
        toggleSelection({
          name, 
          price, 
          category,
          product_id: productId,
          alarm_configs: alarmConfigs,
          warranty_months: warrantyMonths,
          components: components
        });
        createRipple(e.target, e);
      });
    });
    
    updateUI();
  }

  function filterProducts() {
    const searchTerm = searchInput.value.trim().toLowerCase();
    const selectedCategory = categorySelect.value;

    const filtered = products.filter(p => {
      const matchSearch = p.name.toLowerCase().includes(searchTerm);
      const matchCategory = !selectedCategory || selectedCategory === String(p.category_id);
      return matchSearch && matchCategory;
    });
    renderProducts(filtered);
  }

  function renderConfirmedItems() {
    const list = document.getElementById('confirmed-items-list');
    list.innerHTML = '';
    if (confirmedItems.length === 0) {
      list.innerHTML = '<li style="text-align:center; color:#64748b; background:rgba(248,250,252,0.8); border:2px dashed #cbd5e1;"><i class="fas fa-info-circle" style="margin-left: 0.25rem;"></i>هیچ موردی ثبت نشده است</li>';
      updateTotalAmount();
      return;
    }
    
    confirmedItems.forEach((item, index) => {
      const li = document.createElement('li');

      let itemText = `<strong>${item.name}</strong><br/>${item.price.toLocaleString()}T<br/>📦 ${item.category}`;
      
      if (item.alarm_configs && item.alarm_configs.length > 0) {
        itemText += `<br/><small style="color: #9a3412;">🔔 ${item.alarm_configs.length} آلارم</small>`;
      }
      
      if (item.components && item.components.length > 0) {
        const componentsWithAlarm = item.components.filter(c => c.alarm_configs && c.alarm_configs.length > 0);
        if (componentsWithAlarm.length > 0) {
          itemText += `<br/><small style="color: #0c4a6e;">🔧 ${componentsWithAlarm.length} کامپوننت</small>`;
        }
      }

      const textSpan = document.createElement('span');
      textSpan.innerHTML = itemText;
      textSpan.style.fontSize = '0.75rem';
      textSpan.style.lineHeight = '1.2';

      const countInput = document.createElement('input');
      countInput.type = 'number';
      countInput.min = '1';
      countInput.value = item.count || 1;
      countInput.className = 'count-input';
      countInput.title = 'تعداد';
      countInput.addEventListener('input', e => {
        let val = parseInt(e.target.value);
        if (isNaN(val) || val < 1) {
          val = 1;
          e.target.value = val;
        }
        confirmedItems[index].count = val;
        updateTotalAmount();
      });

      const removeBtn = document.createElement('button');
      removeBtn.innerHTML = '<i class="fas fa-times"></i>';
      removeBtn.className = 'remove-item';
      removeBtn.title = 'حذف';
      removeBtn.addEventListener('click', () => {
        li.style.animation = 'fadeOut 0.3s ease-out';
        setTimeout(() => {
          confirmedItems.splice(index, 1);
          renderConfirmedItems();
        }, 300);
      });

      li.appendChild(textSpan);
      li.appendChild(countInput);
      li.appendChild(removeBtn);
      list.appendChild(li);
    });
    updateTotalAmount();
  }

  function updateTotalAmount() {
    const totalAmountElem = document.getElementById('total-amount');
    const total = confirmedItems.reduce((sum, item) => {
      if (!item.price || !item.count) return sum;
      const amount = item.price * item.count;
      return sum + Math.abs(amount);
    }, 0);
    
    if (totalAmountElem) {
      totalAmountElem.innerHTML = `💰 جمع کل: <span style="color: #059669">${total.toLocaleString()}</span> تومان`;
    }
  }

  function confirmSelection() {
    if (selectedItems.length === 0) {
      alert('⚠️ هیچ موردی برای ثبت انتخاب نشده است.');
      return;
    }
    
    console.log('📋 ثبت انتخاب‌ها:', selectedItems.length, 'آیتم');
    
    selectedItems.forEach(item => {
      if (item.name && item.name.trim() !== '') {
        confirmedItems.push({ ...item, count: 1, price: Math.abs(item.price) });
      }
    });
    
    selectedItems = [];
    updateUI();
    renderConfirmedItems();
    
    [confirmSelectionBtn, topConfirmBtn].forEach(btn => {
      const originalBg = btn.style.background;
      const originalText = btn.innerHTML;
      btn.style.background = 'linear-gradient(135deg, #10b981 0%, #059669 100%)';
      btn.innerHTML = '<i class="fas fa-check"></i> ثبت شد!';
      setTimeout(() => {
        btn.style.background = originalBg;
        btn.innerHTML = originalText;
      }, 1500);
    });
  }

  function submitSelection() {
    if (confirmedItems.length === 0) {
      alert('⚠️ هیچ موردی ثبت نشده است.');
      return;
    }
    
    if (window.opener && !window.opener.closed) {
      if (typeof window.opener.addInventoryItem !== 'function') {
        alert('❌ تابع addInventoryItem در صفحه والد تعریف نشده است.');
        return;
      }
      
      showLoading();
      
      let successCount = 0;
      confirmedItems.forEach(item => {
        try {
          console.log('📤 ارسال آیتم به پنجره اصلی:', item);
          window.opener.addInventoryItem(item);
          successCount++;
        } catch (error) {
          console.error('❌ خطا در ارسال آیتم:', error);
        }
      });
      
      setTimeout(() => {
        hideLoading();
        
        if (successCount > 0) {
          clearAllData();
          
          const allSubmitButtons = [submitButton, topSubmitBtn];
          allSubmitButtons.forEach(btn => {
            btn.innerHTML = `<i class="fas fa-check"></i> ${successCount} آیتم ارسال شد!`;
            btn.style.background = 'linear-gradient(135deg, #10b981 0%, #059669 100%)';
          });
          
          setTimeout(() => {
            window.close();
          }, 1500);
        } else {
          alert('❌ خطا در ارسال آیتم‌ها');
        }
      }, 800);
    } else {
      alert('❌ صفحه فاکتور فروش باز نیست.');
    }
  }

  function createRipple(element, event) {
    const ripple = document.createElement('span');
    const rect = element.getBoundingClientRect();
    const size = Math.max(rect.width, rect.height);
    const x = event.clientX - rect.left - size / 2;
    const y = event.clientY - rect.top - size / 2;
    
    ripple.style.width = ripple.style.height = size + 'px';
    ripple.style.left = x + 'px';
    ripple.style.top = y + 'px';
    ripple.classList.add('ripple');
    
    element.style.position = 'relative';
    element.style.overflow = 'hidden';
    element.appendChild(ripple);
    
    setTimeout(() => { ripple.remove(); }, 600);
  }

  function showLoading() {
    document.getElementById('loadingOverlay').style.display = 'flex';
  }

  function hideLoading() {
    document.getElementById('loadingOverlay').style.display = 'none';
  }

  function saveState() {
    try {
      localStorage.setItem('sales_confirmed_items', JSON.stringify(confirmedItems));
      localStorage.setItem('sales_selected_items', JSON.stringify(selectedItems));
    } catch (e) {
      console.warn('خطا در ذخیره وضعیت');
    }
  }

  function loadState() {
    try {
      const savedConfirmed = localStorage.getItem('sales_confirmed_items');
      const savedSelected = localStorage.getItem('sales_selected_items');
      
      if (savedConfirmed) {
        confirmedItems = JSON.parse(savedConfirmed);
        renderConfirmedItems();
      }
      
      if (savedSelected) {
        selectedItems = JSON.parse(savedSelected);
        updateUI();
      }
    } catch (e) {
      console.warn('خطا در بارگذاری وضعیت ذخیره شده');
    }
  }

  categorySelect.addEventListener('change', filterProducts);
  confirmSelectionBtn.addEventListener('click', confirmSelection);
  submitButton.addEventListener('click', submitSelection);
  topConfirmBtn.addEventListener('click', confirmSelection);
  topSubmitBtn.addEventListener('click', submitSelection);

  loadProductHistory();
  filterProducts();
  renderConfirmedItems();
  loadState();

  window.addEventListener('beforeunload', saveState);
  window.clearAllData = clearAllData;

  window.addEventListener('load', function() {
    document.body.style.opacity = '0';
    document.body.style.transition = 'opacity 0.5s ease';
    setTimeout(() => { document.body.style.opacity = '1'; }, 100);
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') { window.close(); }
    if (e.ctrlKey && e.key === 'Enter') { submitSelection(); }
    if (e.key === '/' && e.target !== searchInput) { e.preventDefault(); searchInput.focus(); }
    if (e.ctrlKey && e.key === 'd') {
      e.preventDefault();
      clearAllData();
    }
  });

  console.log('✅ سیستم انتخاب محصولات آماده است');
});
</script>
</body>
</html>