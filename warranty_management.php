<?php
// warranty_management.php
session_start();
require "config.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// پردازش عملیات
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    
    if ($action === "settle_items") {
        $item_ids = $_POST["item_ids"] ?? [];
        
        if (!empty($item_ids)) {
            try {
                $pdo->beginTransaction();
                
                // تسویه آیتم‌های انتخاب شده
                $placeholders = str_repeat('?,', count($item_ids) - 1) . '?';
                $stmt = $pdo->prepare("UPDATE returns_warranties SET status = 'settled', settled_at = NOW(), settled_by = ? WHERE id IN ($placeholders) AND status NOT IN ('settled', 'completed')");
                $params = array_merge([$_SESSION["user_id"]], $item_ids);
                $stmt->execute($params);
                
                $affected = $stmt->rowCount();
                $pdo->commit();
                
                $_SESSION["message"] = "تعداد {$affected} آیتم گارانتی تسویه شد.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $_SESSION["error"] = "خطا در تسویه: " . $e->getMessage();
            }
        }
    }
    
    if ($action === "complete_warranty") {
        $item_id = (int)($_POST["item_id"] ?? 0);
        $warranty_note = trim($_POST["warranty_note"] ?? "");
        
        if ($item_id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE returns_warranties SET status = 'completed', description = CONCAT(description, ' - تکمیل گارانتی: ', ?), settled_at = NOW(), settled_by = ? WHERE id = ? AND status = 'pending'");
                $stmt->execute([$warranty_note, $_SESSION["user_id"], $item_id]);
                
                $_SESSION["message"] = "خدمات گارانتی تکمیل شد.";
            } catch (Exception $e) {
                $_SESSION["error"] = "خطا در تکمیل گارانتی: " . $e->getMessage();
            }
        }
    }
    
    header("Location: warranty_management.php");
    exit;
}

// دریافت فیلترها
$selected_technician = $_GET["technician"] ?? "";
$status_filter = $_GET["status"] ?? "";

// دریافت لیست تکنسین‌ها
$stmtTechnicians = $pdo->query("
    SELECT DISTINCT u.id, u.first_name
    FROM users u
    JOIN returns_warranties rw ON u.id = rw.technician_id
    WHERE rw.type = 'warranty'
    ORDER BY u.first_name
");
$technicians = $stmtTechnicians->fetchAll(PDO::FETCH_ASSOC);

// دریافت گارانتی‌ها با فیلتر - JOIN با missions برای شماره سند
$whereClause = "WHERE rw.type = 'warranty'";
$params = [];

if ($selected_technician !== "") {
    $whereClause .= " AND rw.technician_id = ?";
    $params[] = $selected_technician;
}

if ($status_filter !== "") {
    $whereClause .= " AND rw.status = ?";
    $params[] = $status_filter;
}

$stmt = $pdo->prepare("
    SELECT rw.*, u.first_name as technician_name, admin.first_name as settled_by_name,
           COALESCE(m.document_number, CONCAT('W-', LPAD(rw.id, 6, '0'))) as document_number,
           CONCAT('M-', LPAD(COALESCE(rw.mission_id, rw.id), 4, '0')) as mission_code
    FROM returns_warranties rw
    JOIN users u ON rw.technician_id = u.id
    LEFT JOIN users admin ON rw.settled_by = admin.id
    LEFT JOIN missions m ON rw.mission_id = m.id
    {$whereClause}
    ORDER BY rw.created_at DESC
");
$stmt->execute($params);
$warranties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// محاسبه آمار
$stmt = $pdo->query("
    SELECT 
        COUNT(*) as total_warranties,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_warranties,
        COUNT(CASE WHEN status = 'settled' THEN 1 END) as settled_warranties,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_warranties,
        SUM(CASE WHEN status IN ('pending', 'settled') THEN item_price ELSE 0 END) as total_active_amount
    FROM returns_warranties 
    WHERE type = 'warranty'
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>مدیریت گارانتی‌ها</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<!-- FontAwesome for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: 
      radial-gradient(circle at 20% 80%, rgba(99, 102, 241, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 80% 20%, rgba(139, 92, 246, 0.15) 0%, transparent 50%),
      radial-gradient(circle at 40% 40%, rgba(59, 130, 246, 0.1) 0%, transparent 50%),
      linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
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
    animation: float 32s infinite ease-in-out;
  }

  .shape:nth-child(1) {
    width: 150px;
    height: 150px;
    background: linear-gradient(45deg, rgba(99, 102, 241, 0.15), rgba(139, 92, 246, 0.1));
    top: 12%;
    left: 8%;
    animation-delay: 0s;
  }

  .shape:nth-child(2) {
    width: 120px;
    height: 120px;
    background: linear-gradient(45deg, rgba(139, 92, 246, 0.1), rgba(59, 130, 246, 0.15));
    top: 68%;
    right: 18%;
    animation-delay: 11s;
  }

  .shape:nth-child(3) {
    width: 135px;
    height: 135px;
    background: linear-gradient(45deg, rgba(59, 130, 246, 0.15), rgba(99, 102, 241, 0.1));
    bottom: 22%;
    left: 58%;
    animation-delay: 22s;
  }

  @keyframes float {
    0%, 100% { transform: translateY(0px) rotate(0deg) scale(1); }
    33% { transform: translateY(-50px) rotate(120deg) scale(1.1); }
    66% { transform: translateY(40px) rotate(240deg) scale(0.9); }
  }

  /* دکمه برگشت به داشبورد - بالا چپ */
  .back-dashboard {
    position: fixed;
    top: 1.5rem;
    left: 1.5rem;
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
    max-width: 1500px;
    margin: 0 auto;
    padding-top: 1rem;
  }

  .header {
    text-align: center;
    margin-bottom: 3rem;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 2rem;
    padding: 2rem;
    box-shadow: 
      0 10px 40px rgba(99, 102, 241, 0.2),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  h1 {
    font-weight: 900;
    font-size: 2.5rem;
    margin-bottom: 1rem;
    background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #3b82f6 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
  }

  h1::before {
    content: "🛡️";
    font-size: 3rem;
    animation: shield 3s ease-in-out infinite;
  }

  @keyframes shield {
    0%, 100% { transform: scale(1) rotate(0deg); }
    50% { transform: scale(1.1) rotate(5deg); }
  }

  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    margin-bottom: 3rem;
  }

  .stat-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    text-align: center;
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
  }

  .stat-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
      rgba(99, 102, 241, 0.05) 0%, 
      rgba(139, 92, 246, 0.05) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .stat-card:hover::before {
    opacity: 1;
  }

  .stat-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 
      0 20px 40px rgba(0, 0, 0, 0.15),
      inset 0 1px 0 rgba(255, 255, 255, 0.8);
  }

  .stat-card.total {
    background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    color: white;
  }

  .stat-card.pending {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
  }

  .stat-card.settled {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    color: white;
  }

  .stat-card.completed {
    background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
    color: white;
  }

  .stat-number {
    font-size: 2rem;
    font-weight: 900;
    margin-bottom: 0.5rem;
    position: relative;
    z-index: 1;
  }

  .stat-label {
    font-size: 1rem;
    opacity: 0.9;
    font-weight: 600;
    position: relative;
    z-index: 1;
  }

  .filter-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
  }

  .filter-section h3 {
    margin-bottom: 1.5rem;
    font-weight: 900;
    color: #1f2937;
    font-size: 1.25rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .filter-section h3::before {
    content: "\f0b0";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #6366f1;
  }

  .filter-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    align-items: end;
  }

  .form-group {
    display: flex;
    flex-direction: column;
  }

  .form-group label {
    font-weight: 700;
    margin-bottom: 0.75rem;
    color: #374151;
    font-size: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .form-group select {
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: white;
    font-weight: 600;
  }

  .form-group select:focus {
    border-color: #6366f1;
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1);
    outline: none;
    transform: translateY(-2px);
  }

  .btn-reset {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    text-decoration: none;
    font-weight: 700;
    text-align: center;
    height: fit-content;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-reset:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  .warranties-section {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 
      0 8px 32px rgba(0, 0, 0, 0.12),
      inset 0 1px 0 rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.3);
    position: relative;
    overflow: hidden;
  }

  .warranties-section::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
      rgba(99, 102, 241, 0.02) 0%, 
      rgba(139, 92, 246, 0.02) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
  }

  .warranties-section:hover::before {
    opacity: 1;
  }

  .warranties-section h3 {
    font-weight: 900;
    color: #1f2937;
    font-size: 1.25rem;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    position: relative;
    z-index: 1;
  }

  .warranties-section h3::before {
    content: "\f0cb";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #6366f1;
  }

  .warranties-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1rem;
    border-radius: 1rem;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    position: relative;
    z-index: 1;
  }

  .warranties-table th,
  .warranties-table td {
    padding: 0.85rem 0.6rem;
    border-bottom: 1px solid #e5e7eb;
    text-align: right;
    font-size: 0.85rem;
  }

  .warranties-table th {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    font-weight: 900;
    color: #374151;
    font-size: 0.9rem;
    position: relative;
  }

  .warranties-table td {
    background: rgba(255, 255, 255, 0.8);
    transition: all 0.3s ease;
  }

  .warranties-table tbody tr:hover td {
    background: rgba(99, 102, 241, 0.05);
    transform: translateX(-3px);
  }

  .status-badge {
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    font-size: 0.8rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
  }

  .status-pending {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    border: 1px solid #6ee7b7;
  }

  .status-settled {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
    border: 1px solid #93c5fd;
    text-decoration: line-through;
    opacity: 0.7;
  }

  .status-completed {
    background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
    color: #3730a3;
    border: 1px solid #a5b4fc;
  }

  .btn-complete {
    background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
    color: white;
    padding: 0.5rem 0.75rem;
    border: none;
    border-radius: 0.5rem;
    font-size: 0.8rem;
    cursor: pointer;
    margin: 0.1rem;
    transition: all 0.3s ease;
    box-shadow: 0 2px 8px rgba(99, 102, 241, 0.3);
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-weight: 700;
  }

  .btn-complete:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
  }

  .btn-settle {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
    padding: 1rem 2rem;
    border: none;
    border-radius: 1rem;
    font-weight: 900;
    cursor: pointer;
    margin-top: 2rem;
    font-size: 1.1rem;
    transition: all 0.3s ease;
    box-shadow: 0 6px 20px rgba(245, 158, 11, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    width: 100%;
    max-width: 400px;
    margin-left: auto;
    margin-right: auto;
    position: relative;
    overflow: hidden;
  }

  .btn-settle::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.6s ease;
  }

  .btn-settle:hover::before {
    left: 100%;
  }

  .btn-settle:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 30px rgba(245, 158, 11, 0.5);
  }

  .message {
    padding: 1.25rem 1.5rem;
    border-radius: 1rem;
    margin-bottom: 1.5rem;
    font-weight: 700;
    text-align: center;
    font-size: 1rem;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    position: relative;
    z-index: 1;
  }

  .success {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    color: #065f46;
    border: 1px solid #6ee7b7;
  }

  .error {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #b91c1c;
    border: 1px solid #fca5a5;
  }

  .document-number {
    font-weight: 700;
    color: #374151;
    background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    font-family: 'Courier New', monospace;
    font-size: 0.85rem;
    border: 1px solid #d1d5db;
  }

  .mission-code {
    font-weight: 700;
    color: #1e40af;
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    font-family: 'Courier New', monospace;
    font-size: 0.85rem;
    border: 1px solid #93c5fd;
  }

  .counter-display {
    background: linear-gradient(135deg, rgba(99, 102, 241, 0.1) 0%, rgba(139, 92, 246, 0.1) 100%);
    border: 2px solid #c7d2fe;
    border-radius: 1rem;
    padding: 1rem;
    text-align: center;
    font-weight: 700;
    color: #3730a3;
    margin-bottom: 1.5rem;
    position: relative;
    z-index: 1;
  }

  .empty-state {
    text-align: center;
    padding: 4rem 2rem;
    color: #64748b;
    background: rgba(248, 250, 252, 0.8);
    border-radius: 1.5rem;
    border: 2px dashed #cbd5e1;
    margin: 2rem 0;
  }

  .empty-state::before {
    content: "\f3ed";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    font-size: 4rem;
    display: block;
    margin-bottom: 1rem;
    color: #cbd5e1;
  }

  /* Modal */
  .modal {
    display: none;
    position: fixed;
    z-index: 2000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.6);
    backdrop-filter: blur(5px);
    animation: fadeIn 0.3s ease-out;
  }

  @keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
  }

  .modal-content {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    margin: 8% auto;
    padding: 2rem;
    border-radius: 1.5rem;
    width: 90%;
    max-width: 600px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.3);
    animation: modalSlide 0.4s ease-out;
    position: relative;
    overflow: hidden;
  }

  .modal-content::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #6366f1, #8b5cf6, #3b82f6, #6366f1);
    background-size: 200% 100%;
    animation: gradient-slide 3s ease infinite;
  }

  @keyframes gradient-slide {
    0% { background-position: 200% 0; }
    100% { background-position: -200% 0; }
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

  .close {
    color: #9ca3af;
    float: left;
    font-size: 2rem;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s ease;
    position: absolute;
    top: 1rem;
    left: 1rem;
  }

  .close:hover {
    color: #374151;
    transform: scale(1.2);
  }

  .modal h3 {
    font-weight: 900;
    font-size: 1.5rem;
    margin-bottom: 1.5rem;
    color: #1f2937;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding-top: 1rem;
  }

  .modal h3::before {
    content: "\f3ed";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    color: #6366f1;
  }

  .modal .form-group {
    margin-bottom: 1.5rem;
  }

  .modal .form-group label {
    font-weight: 700;
    margin-bottom: 0.75rem;
    color: #374151;
  }

  .modal textarea {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 2px solid #e2e8f0;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
    background: rgba(255, 255, 255, 0.9);
    resize: vertical;
    min-height: 120px;
  }

  .modal textarea:focus {
    border-color: #6366f1;
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1);
    outline: none;
  }

  .modal-actions {
    display: flex;
    gap: 1rem;
    margin-top: 2rem;
    justify-content: center;
  }

  .btn-modal-complete {
    background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-modal-cancel {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-modal-complete:hover,
  .btn-modal-cancel:hover {
    transform: translateY(-2px);
  }

  /* چک‌باکس‌های سفارشی */
  input[type="checkbox"] {
    appearance: none;
    width: 1.25rem;
    height: 1.25rem;
    border: 2px solid #d1d5db;
    border-radius: 0.375rem;
    position: relative;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  input[type="checkbox"]:checked {
    background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
    border-color: #6366f1;
  }

  input[type="checkbox"]:checked::after {
    content: "\f00c";
    font-family: "Font Awesome 6 Free";
    font-weight: 900;
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    color: white;
    font-size: 0.7rem;
  }

  input[type="checkbox"]:hover {
    border-color: #6366f1;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
  }

  /* ریسپانسیو */
  @media (max-width: 768px) {
    .back-dashboard {
      top: 1rem;
      left: 1rem;
      padding: 0.5rem 1rem;
      font-size: 0.85rem;
    }

    .header {
      padding: 1.5rem 1rem;
    }

    h1 {
      font-size: 1.75rem;
      flex-direction: column;
      gap: 0.5rem;
    }

    .stats-grid {
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 1rem;
    }

    .stat-card {
      padding: 1.5rem 1rem;
    }

    .filter-form {
      grid-template-columns: 1fr;
      gap: 1rem;
    }

    .warranties-table {
      font-size: 0.75rem;
    }

    .warranties-table th,
    .warranties-table td {
      padding: 0.5rem 0.25rem;
    }

    /* جدول responsive */
    .warranties-table thead {
      display: none;
    }

    .warranties-table tbody tr {
      display: block;
      margin-bottom: 1rem;
      background: rgba(255, 255, 255, 0.9);
      border-radius: 1rem;
      padding: 1rem;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .warranties-table td {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0.5rem 0;
      border-bottom: 1px solid #e5e7eb;
    }

    .warranties-table td:last-child {
      border-bottom: none;
    }

    .warranties-table td::before {
      content: attr(data-label);
      font-weight: 700;
      color: #374151;
      min-width: 100px;
    }

    .modal-content {
      margin: 15% auto;
      width: 95%;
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

  .stat-card {
    animation: slideUp 0.6s ease-out forwards;
  }

  .stat-card:nth-child(1) { animation-delay: 0.1s; }
  .stat-card:nth-child(2) { animation-delay: 0.2s; }
  .stat-card:nth-child(3) { animation-delay: 0.3s; }
  .stat-card:nth-child(4) { animation-delay: 0.4s; }

  .filter-section {
    animation: slideUp 0.8s ease-out forwards;
    animation-delay: 0.5s;
  }

  .warranties-section {
    animation: slideUp 0.8s ease-out forwards;
    animation-delay: 0.6s;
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

  /* افکت درخشش */
  .stat-card::after {
    content: "";
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: linear-gradient(45deg, 
      transparent 30%, 
      rgba(255, 255, 255, 0.2) 50%, 
      transparent 70%);
    opacity: 0;
    transition: opacity 0.3s ease;
    border-radius: 1.5rem;
  }

  .stat-card:hover::after {
    opacity: 1;
    animation: shine 2s ease-in-out infinite;
  }

  @keyframes shine {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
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

<!-- دکمه برگشت به داشبورد - بالا چپ -->
<a href="admin_dashboard.php" class="back-dashboard">
  <i class="fas fa-arrow-right"></i>
  بازگشت به داشبورد
</a>

<div class="container">
  <div class="header">
    <h1>مدیریت گارانتی‌ها</h1>
    
    <?php if (!empty($_SESSION["message"])): ?>
      <div class="message success">
        <i class="fas fa-check-circle"></i>
        <?= htmlspecialchars($_SESSION["message"]) ?>
      </div>
      <?php unset($_SESSION["message"]); ?>
    <?php endif; ?>
    
    <?php if (!empty($_SESSION["error"])): ?>
      <div class="message error">
        <i class="fas fa-exclamation-triangle"></i>
        <?= htmlspecialchars($_SESSION["error"]) ?>
      </div>
      <?php unset($_SESSION["error"]); ?>
    <?php endif; ?>
  </div>

  <!-- آمار -->
  <div class="stats-grid">
    <div class="stat-card total">
      <div class="stat-number"><?= number_format($stats['total_warranties']) ?></div>
      <div class="stat-label">🛡️ کل گارانتی‌ها</div>
    </div>
    <div class="stat-card pending">
      <div class="stat-number"><?= number_format($stats['pending_warranties']) ?></div>
      <div class="stat-label">🔥 فعال</div>
    </div>
    <div class="stat-card settled">
      <div class="stat-number"><?= number_format($stats['settled_warranties']) ?></div>
      <div class="stat-label">💰 تسویه شده</div>
    </div>
    <div class="stat-card completed">
      <div class="stat-number"><?= number_format($stats['completed_warranties']) ?></div>
      <div class="stat-label">🏁 تکمیل شده</div>
    </div>
  </div>

  <!-- فیلترها -->
  <div class="filter-section">
    <h3>فیلتر گارانتی‌ها</h3>
    <form method="GET" class="filter-form">
      <div class="form-group">
        <label>
          <i class="fas fa-user-tie"></i>
          تکنسین
        </label>
        <select name="technician" onchange="this.form.submit()">
          <option value="">همه تکنسین‌ها</option>
          <?php foreach ($technicians as $tech): ?>
            <option value="<?= $tech['id'] ?>" <?= $selected_technician == $tech['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($tech['first_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>
          <i class="fas fa-filter"></i>
          وضعیت
        </label>
        <select name="status" onchange="this.form.submit()">
          <option value="">همه وضعیت‌ها</option>
          <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>🔥 فعال</option>
          <option value="settled" <?= $status_filter === 'settled' ? 'selected' : '' ?>>💰 تسویه شده</option>
          <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>🏁 تکمیل شده</option>
        </select>
      </div>
      <?php if (!empty($selected_technician) || !empty($status_filter)): ?>
        <a href="warranty_management.php" class="btn-reset">
          <i class="fas fa-times"></i>
          حذف فیلتر
        </a>
      <?php endif; ?>
    </form>
    
    <div class="counter-display">
      <i class="fas fa-list-ol" style="margin-left: 0.5rem;"></i>
      نمایش <?= count($warranties) ?> گارانتی یافت شده
    </div>
  </div>

  <!-- لیست گارانتی‌ها -->
  <div class="warranties-section">
    <h3>لیست گارانتی‌ها</h3>
    
    <?php if (count($warranties) === 0): ?>
      <div class="empty-state">
        <h3 style="font-size: 1.5rem; font-weight: 900; margin-bottom: 0.5rem;">
          هیچ گارانتی‌ای یافت نشد
        </h3>
        <p style="font-size: 1rem;">
          لطفاً فیلترهای مختلف را امتحان کنید یا منتظر ثبت گارانتی‌های جدید باشید.
        </p>
      </div>
    <?php else: ?>
      <form method="POST" id="settleForm">
        <input type="hidden" name="action" value="settle_items">
        <table class="warranties-table">
          <thead>
            <tr>
              <th style="text-align: center;">
                <input type="checkbox" id="selectAll" onclick="toggleAll(this)" style="margin: 0;">
              </th>
              <th>شماره سند</th>
              <th>کد ماموریت</th>
              <th>تکنسین</th>
              <th>مشتری</th>
              <th>تلفن</th>
              <th>کالا/خدمات</th>
              <th>مبلغ</th>
              <th>وضعیت</th>
              <th>تاریخ ثبت</th>
              <th>تسویه شده توسط</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($warranties as $warranty): ?>
              <tr>
                <td style="text-align: center;" data-label="انتخاب">
                  <?php if ($warranty['status'] !== 'settled' && $warranty['status'] !== 'completed'): ?>
                    <input type="checkbox" name="item_ids[]" value="<?= $warranty['id'] ?>" class="warranty-checkbox">
                  <?php endif; ?>
                </td>
                <td data-label="شماره سند">
                  <span class="document-number">
                    <?= htmlspecialchars($warranty['document_number']) ?>
                  </span>
                </td>
                <td data-label="کد ماموریت">
                  <span class="mission-code">
                    <?= htmlspecialchars($warranty['mission_code']) ?>
                  </span>
                </td>
                <td data-label="تکنسین">
                  <span style="font-weight: 600; color: #1f2937;">
                    <i class="fas fa-user" style="margin-left: 0.25rem; color: #3b82f6;"></i>
                    <?= htmlspecialchars($warranty['technician_name']) ?>
                  </span>
                </td>
                <td data-label="مشتری">
                  <span style="font-weight: 600; color: #1f2937;">
                    <i class="fas fa-user-friends" style="margin-left: 0.25rem; color: #10b981;"></i>
                    <?= htmlspecialchars($warranty['customer_name']) ?>
                  </span>
                </td>
                <td data-label="تلفن">
                  <span style="direction: ltr; font-family: monospace;">
                    <?= htmlspecialchars($warranty['customer_phone'] ?: '-') ?>
                  </span>
                </td>
                <td data-label="خدمات">
                  <span style="font-weight: 600; color: #374151;">
                    <i class="fas fa-tools" style="margin-left: 0.25rem; color: #6366f1;"></i>
                    <?= htmlspecialchars($warranty['item_name']) ?>
                  </span>
                </td>
                <td data-label="مبلغ" style="direction: ltr; color: #059669; font-weight: 700; font-size: 1rem;">
                  <i class="fas fa-plus-circle" style="margin-left: 0.25rem;"></i>
                  <?= number_format($warranty['item_price']) ?> تومان
                </td>
                <td data-label="وضعیت">
                  <span class="status-badge status-<?= $warranty['status'] ?>">
                    <?php
                      switch($warranty['status']) {
                        case 'pending': echo '🛡️ فعال'; break;
                        case 'settled': echo '💰 تسویه شده'; break;
                        case 'completed': echo '🏁 تکمیل شده'; break;
                      }
                    ?>
                  </span>
                </td>
                <td data-label="تاریخ">
                  <span style="font-weight: 600; color: #64748b;">
                    <i class="fas fa-calendar" style="margin-left: 0.25rem;"></i>
                    <?= date('Y/m/d H:i', strtotime($warranty['created_at'])) ?>
                  </span>
                </td>
                <td data-label="تسویه کننده">
                  <?php if ($warranty['settled_by_name']): ?>
                    <span style="font-weight: 600; color: #374151;">
                      <i class="fas fa-user-check" style="margin-left: 0.25rem; color: #10b981;"></i>
                      <?= htmlspecialchars($warranty['settled_by_name']) ?>
                    </span><br>
                    <small style="color: #6b7280;">
                      <i class="fas fa-clock" style="margin-left: 0.25rem;"></i>
                      <?= date('Y/m/d', strtotime($warranty['settled_at'])) ?>
                    </small>
                  <?php else: ?>
                    <span style="color: #9ca3af;">-</span>
                  <?php endif; ?>
                </td>
                <td data-label="عملیات">
                  <div class="warranty-actions">
                    <?php if ($warranty['status'] === 'pending'): ?>
                      <button type="button" class="btn-complete" onclick="openCompleteModal(<?= $warranty['id'] ?>, '<?= htmlspecialchars($warranty['item_name']) ?>')">
                        <i class="fas fa-check"></i>
                        تکمیل گارانتی
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        
        <button type="submit" class="btn-settle" onclick="return confirm('⚠️ تسویه آیتم‌های انتخاب شده؟\n\n💰 آیتم‌های تسویه شده خط خورده و چند روز بعد حذف خواهند شد.\n\n❌ این عمل غیرقابل برگشت است!')">
          <i class="fas fa-money-check-alt"></i>
          تسویه حساب آیتم‌های انتخاب شده
        </button>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Modal تکمیل گارانتی -->
<div id="completeModal" class="modal">
  <div class="modal-content">
    <span class="close" onclick="closeCompleteModal()">&times;</span>
    <h3>تکمیل خدمات گارانتی</h3>
    <form method="POST">
      <input type="hidden" name="action" value="complete_warranty">
      <input type="hidden" name="item_id" id="modalItemId">
      
      <div style="margin-bottom: 1.5rem; padding: 1rem; background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); border-radius: 0.75rem; border: 1px solid #a5b4fc;">
        <strong style="color: #3730a3;">
          <i class="fas fa-tools" style="margin-left: 0.5rem;"></i>
          کالا/خدمات:
        </strong> 
        <span id="modalItemName" style="font-weight: 600; color: #1f2937;"></span>
      </div>
      
      <div class="form-group">
        <label style="display: flex; align-items: center; gap: 0.5rem;">
          <i class="fas fa-comment-alt"></i>
          توضیحات تکمیل گارانتی:
        </label>
        <textarea 
          name="warranty_note" 
          required 
          placeholder="لطفاً جزئیات کارهای انجام شده، قطعات تعویضی، مشکلات حل شده و سایر توضیحات مربوط به گارانتی را وارد کنید..."
        ></textarea>
      </div>
      
      <div class="modal-actions">
        <button type="submit" class="btn-modal-complete">
          <i class="fas fa-flag-checkered"></i>
          تکمیل گارانتی
        </button>
        <button type="button" onclick="closeCompleteModal()" class="btn-modal-cancel">
          <i class="fas fa-times"></i>
          انصراف
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function toggleAll(source) {
  const checkboxes = document.querySelectorAll('.warranty-checkbox');
  checkboxes.forEach(checkbox => {
    checkbox.checked = source.checked;
  });
  
  // انیمیشن برای تغییر
  source.style.transform = 'scale(1.2)';
  setTimeout(() => {
    source.style.transform = 'scale(1)';
  }, 200);
  
  updateSelectedCount();
}

function openCompleteModal(itemId, itemName) {
  document.getElementById('modalItemId').value = itemId;
  document.getElementById('modalItemName').textContent = itemName;
  document.getElementById('completeModal').style.display = 'block';
  document.body.style.overflow = 'hidden';
}

function closeCompleteModal() {
  document.getElementById('completeModal').style.display = 'none';
  document.body.style.overflow = 'auto';
}

// بستن modal با کلیک خارج از آن
window.onclick = function(event) {
  const modal = document.getElementById('completeModal');
  if (event.target == modal) {
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
  }
}

// انیمیشن بارگذاری
window.addEventListener('load', function() {
  document.body.style.opacity = '0';
  document.body.style.transition = 'opacity 0.5s ease';
  
  setTimeout(() => {
    document.body.style.opacity = '1';
  }, 100);
});

// افکت‌های تعاملی
document.addEventListener('DOMContentLoaded', function() {
  // انیمیشن برای آمار
  const statNumbers = document.querySelectorAll('.stat-number');
  statNumbers.forEach(stat => {
    const finalValue = parseInt(stat.textContent.replace(/[^0-9-]/g, ''));
    let currentValue = 0;
    const increment = finalValue / 60;
    const timer = setInterval(() => {
      currentValue += increment;
      if ((increment > 0 && currentValue >= finalValue) || (increment < 0 && currentValue <= finalValue)) {
        currentValue = finalValue;
        clearInterval(timer);
      }
      stat.textContent = Math.floor(currentValue).toLocaleString('fa-IR');
    }, 25);
  });

  // افکت ریپل برای دکمه‌ها
  const buttons = document.querySelectorAll('.btn-settle, .btn-complete, .back-dashboard, .btn-reset, .btn-modal-complete, .btn-modal-cancel');
  buttons.forEach(button => {
    button.addEventListener('click', function(e) {
      const ripple = document.createElement('span');
      const rect = this.getBoundingClientRect();
      const size = Math.max(rect.width, rect.height);
      const x = e.clientX - rect.left - size / 2;
      const y = e.clientY - rect.top - size / 2;
      
      ripple.style.width = ripple.style.height = size + 'px';
      ripple.style.left = x + 'px';
      ripple.style.top = y + 'px';
      ripple.classList.add('ripple');
      
      this.style.position = 'relative';
      this.style.overflow = 'hidden';
      this.appendChild(ripple);
      
      setTimeout(() => {
        ripple.remove();
      }, 600);
    });
  });

  // اسکرول smooth برای ردیف‌های جدول
  const tableRows = document.querySelectorAll('.warranties-table tbody tr');
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.style.opacity = '1';
        entry.target.style.transform = 'translateY(0)';
      }
    });
  });

  tableRows.forEach(row => {
    row.style.opacity = '0';
    row.style.transform = 'translateY(20px)';
    row.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
    observer.observe(row);
  });

  // نمایش تعداد انتخاب شده
  const checkboxes = document.querySelectorAll('.warranty-checkbox');
  const settleBtn = document.querySelector('.btn-settle');
  
  function updateSelectedCount() {
    const selectedCount = document.querySelectorAll('.warranty-checkbox:checked').length;
    if (selectedCount > 0) {
      settleBtn.innerHTML = `<i class="fas fa-money-check-alt"></i> تسویه ${selectedCount} آیتم انتخاب شده`;
      settleBtn.style.background = 'linear-gradient(135deg, #6366f1 0%, #4338ca 100%)';
      settleBtn.style.transform = 'scale(1.02)';
    } else {
      settleBtn.innerHTML = '<i class="fas fa-money-check-alt"></i> تسویه حساب آیتم‌های انتخاب شده';
      settleBtn.style.background = 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)';
      settleBtn.style.transform = 'scale(1)';
    }
  }

  checkboxes.forEach(checkbox => {
    checkbox.addEventListener('change', updateSelectedCount);
  });

  // افکت صدا برای انتخاب (اختیاری)
  checkboxes.forEach(checkbox => {
    checkbox.addEventListener('change', function() {
      this.style.transform = 'scale(1.3)';
      setTimeout(() => {
        this.style.transform = 'scale(1)';
      }, 150);
    });
  });

  // loading state برای فرم‌ها
  const settleForm = document.getElementById('settleForm');
  if (settleForm) {
    settleForm.addEventListener('submit', function() {
      settleBtn.classList.add('loading');
      settleBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال تسویه...';
      
      setTimeout(() => {
        settleBtn.innerHTML = '<i class="fas fa-money-check-alt"></i> تسویه حساب آیتم‌های انتخاب شده';
        settleBtn.classList.remove('loading');
      }, 2000);
    });
  }

  const modalForm = document.querySelector('#completeModal form');
  if (modalForm) {
    modalForm.addEventListener('submit', function() {
      const completeBtn = this.querySelector('.btn-modal-complete');
      completeBtn.classList.add('loading');
      completeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال تکمیل...';
      
      setTimeout(() => {
        completeBtn.innerHTML = '<i class="fas fa-flag-checkered"></i> تکمیل گارانتی';
        completeBtn.classList.remove('loading');
      }, 2000);
    });
  }

  // کیبورد shortcuts
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      const modal = document.getElementById('completeModal');
      if (modal.style.display === 'block') {
        closeCompleteModal();
      } else {
        window.location.href = 'admin_dashboard.php';
      }
    }
    if (e.ctrlKey && e.key === 'a') {
      e.preventDefault();
      const selectAllCheckbox = document.getElementById('selectAll');
      selectAllCheckbox.checked = !selectAllCheckbox.checked;
      toggleAll(selectAllCheckbox);
    }
  });

  // اولین بار updateSelectedCount را صدا کن
  updateSelectedCount();
});
</script>

<style>
/* افکت ریپل */
.ripple {
  position: absolute;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.4);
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

/* بهبود فوکوس */
button:focus-visible,
.back-dashboard:focus-visible,
input:focus-visible,
select:focus-visible,
textarea:focus-visible {
  outline: 3px solid #6366f1;
  outline-offset: 4px;
}

/* اسکرول بار سفارشی */
::-webkit-scrollbar {
  width: 10px;
}

::-webkit-scrollbar-track {
  background: rgba(226, 232, 240, 0.5);
  border-radius: 5px;
}

::-webkit-scrollbar-thumb {
  background: linear-gradient(135deg, #6366f1, #4338ca);
  border-radius: 5px;
}

::-webkit-scrollbar-thumb:hover {
  background: linear-gradient(135deg, #4338ca, #3730a3);
}

/* افکت hover برای ردیف‌های جدول */
.warranties-table tbody tr {
  position: relative;
  transition: all 0.3s ease;
}

.warranties-table tbody tr::before {
  content: "";
  position: absolute;
  left: 0;
  top: 0;
  height: 100%;
  width: 4px;
  background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
  opacity: 0;
  transition: opacity 0.3s ease;
}

.warranties-table tbody tr:hover::before {
  opacity: 1;
}

/* انیمیشن برای وضعیت badge ها */
.status-badge {
  position: relative;
  overflow: hidden;
}

.status-badge::before {
  content: "";
  position: absolute;
  top: 0;
  left: -100%;
  width: 100%;
  height: 100%;
  background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
  transition: left 0.8s ease;
}

.status-badge:hover::before {
  left: 100%;
}

/* بهبود modal */
.modal-content {
  position: relative;
}

.modal-content::after {
  content: "";
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  height: 4px;
  background: linear-gradient(90deg, #6366f1, #8b5cf6, #3b82f6, #6366f1);
  background-size: 200% 100%;
  animation: gradient-slide 3s ease infinite;
}
</style>
</body>
</html>