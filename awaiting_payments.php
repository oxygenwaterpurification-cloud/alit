<?php
// awaiting_payments.php
session_start();
require "config.php";

// بررسی دسترسی - تکنسین‌ها هم می‌توانند ماموریت‌های خودشان را ببینند
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// تعیین محدودیت دسترسی بر اساس نقش کاربر
$isAdmin = in_array($_SESSION["role"], ["admin", "manager"]);
$isTechnician = $_SESSION["role"] === "technician";

if (!$isAdmin && !$isTechnician) {
    header("Location: login.php");
    exit;
}

// پردازش عملیات
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    $mission_id = (int)($_POST["mission_id"] ?? 0);
    
    if ($_POST["action"] === "mark_paid" && $mission_id > 0) {
        try {
            // اگر تکنسین باشد، فقط ماموریت‌های خودش را می‌تواند تایید کند
            if ($isTechnician) {
                $stmt = $pdo->prepare("UPDATE missions SET payment_status = 'paid', status = 'pending' WHERE id = ? AND technician_id = ? AND status = 'awaiting_payment'");
                $stmt->execute([$mission_id, $_SESSION["user_id"]]);
            } else {
                $stmt = $pdo->prepare("UPDATE missions SET payment_status = 'paid', status = 'pending' WHERE id = ? AND status = 'awaiting_payment'");
                $stmt->execute([$mission_id]);
            }
            
            if ($stmt->rowCount() > 0) {
                $_SESSION["message"] = "✅ ماموریت شماره {$mission_id} به عنوان پرداخت شده علامت‌گذاری شد و برای تایید به مدیر ارسال شد.";
            } else {
                $_SESSION["error"] = "خطا در تغییر وضعیت ماموریت.";
            }
        } catch (Exception $e) {
            $_SESSION["error"] = "خطا: " . $e->getMessage();
        }
        
        header("Location: awaiting_payments.php");
        exit;
    }
    
    // پردازش حذف ماموریت
    if ($_POST["action"] === "delete" && $mission_id > 0) {
        try {
            $pdo->beginTransaction();
            
            // بررسی دسترسی
            if ($isTechnician) {
                $stmt = $pdo->prepare("SELECT id FROM missions WHERE id = ? AND technician_id = ? AND status = 'awaiting_payment'");
                $stmt->execute([$mission_id, $_SESSION["user_id"]]);
            } else {
                $stmt = $pdo->prepare("SELECT id FROM missions WHERE id = ? AND status = 'awaiting_payment'");
                $stmt->execute([$mission_id]);
            }
            
            if ($stmt->fetch()) {
                // حذف آیتم‌های ماموریت ابتدا
                $stmtDeleteItems = $pdo->prepare("DELETE FROM mission_items WHERE mission_id = ?");
                $stmtDeleteItems->execute([$mission_id]);
                
                // حذف ماموریت
                $stmtDeleteMission = $pdo->prepare("DELETE FROM missions WHERE id = ?");
                $stmtDeleteMission->execute([$mission_id]);
                
                $pdo->commit();
                
                $_SESSION["message"] = "🗑️ ماموریت شماره {$mission_id} با موفقیت حذف شد.";
            } else {
                $_SESSION["error"] = "ماموریت یافت نشد یا اجازه دسترسی ندارید.";
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION["error"] = "خطا در حذف ماموریت: " . $e->getMessage();
        }
        
        header("Location: awaiting_payments.php");
        exit;
    }
}

// تنظیم کوئری بر اساس نقش کاربر - برگشت به status = 'awaiting_payment'
if ($isAdmin) {
    // مدیر می‌تواند همه ماموریت‌های در انتظار پرداخت را ببیند
    $stmt = $pdo->prepare("
        SELECT 
            m.id,
            m.customer_name,
            m.subscription_code,
            m.mobile,
            m.address,
            m.document_number,
            m.discount,
            m.created_at,
            u.username as technician_name,
            COUNT(mi.id) as items_count,
            COALESCE(SUM(CASE 
                WHEN mi.type = '+' THEN mi.price 
                ELSE -mi.price 
            END), 0) + COALESCE(m.discount, 0) as total_amount
        FROM missions m
        LEFT JOIN users u ON m.technician_id = u.id
        LEFT JOIN mission_items mi ON m.id = mi.mission_id
        WHERE m.status = 'awaiting_payment'
        GROUP BY m.id
        ORDER BY m.created_at DESC
    ");
    $stmt->execute();
} else {
    // تکنسین فقط ماموریت‌های خودش را می‌بیند
    $stmt = $pdo->prepare("
        SELECT 
            m.id,
            m.customer_name,
            m.subscription_code,
            m.mobile,
            m.address,
            m.document_number,
            m.discount,
            m.created_at,
            u.username as technician_name,
            COUNT(mi.id) as items_count,
            COALESCE(SUM(CASE 
                WHEN mi.type = '+' THEN mi.price 
                ELSE -mi.price 
            END), 0) + COALESCE(m.discount, 0) as total_amount
        FROM missions m
        LEFT JOIN users u ON m.technician_id = u.id
        LEFT JOIN mission_items mi ON m.id = mi.mission_id
        WHERE m.status = 'awaiting_payment' AND m.technician_id = ?
        GROUP BY m.id
        ORDER BY m.created_at DESC
    ");
    $stmt->execute([$_SESSION["user_id"]]);
}

$missions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// دریافت جزئیات آیتم‌ها برای هر ماموریت
$missionItems = [];
if (!empty($missions)) {
    $missionIds = array_column($missions, 'id');
    $placeholders = str_repeat('?,', count($missionIds) - 1) . '?';
    $stmt = $pdo->prepare("SELECT mission_id, name, price, type, category FROM mission_items WHERE mission_id IN ($placeholders)");
    $stmt->execute($missionIds);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($items as $item) {
        $missionItems[$item['mission_id']][] = $item;
    }
}

// تعیین لینک بازگشت بر اساس نقش کاربر
$backLink = $isAdmin ? "admin_dashboard.php" : "technician_dashboard.php";
$backText = $isAdmin ? "بازگشت به داشبورد مدیریت" : "بازگشت به داشبورد تکنسین";
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>ماموریت‌های در انتظار پرداخت</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');
  
  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #fef3c7 0%, #fcd34d 100%);
    min-height: 100vh;
    padding: 1rem;
  }
  
  .container {
    max-width: 1200px;
    margin: 0 auto;
  }
  
  .header {
    text-align: center;
    margin-bottom: 2rem;
  }
  
  .header h1 {
    font-size: 2rem;
    font-weight: 900;
    background: linear-gradient(90deg, #f59e0b, #d97706);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    margin-bottom: 0.5rem;
  }
  
  .stats {
    background: white;
    border-radius: 1rem;
    padding: 1rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
  }
  
  .mission-card {
    background: white;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.15);
    border: 2px solid #fbbf24;
  }
  
  .mission-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    flex-wrap: wrap;
    gap: 1rem;
  }
  
  .mission-id {
    font-size: 1.2rem;
    font-weight: 900;
    color: #d97706;
  }
  
  .mission-date {
    color: #6b7280;
    font-size: 0.9rem;
  }
  
  .customer-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1rem;
    margin-bottom: 1rem;
    padding: 1rem;
    background: #fef3c7;
    border-radius: 0.5rem;
  }
  
  .info-item {
    display: flex;
    flex-direction: column;
  }
  
  .info-label {
    font-weight: 700;
    color: #92400e;
    font-size: 0.8rem;
    margin-bottom: 0.25rem;
  }
  
  .info-value {
    color: #1f2937;
    font-weight: 600;
  }
  
  .items-list {
    margin-bottom: 1rem;
  }
  
  .items-header {
    font-weight: 700;
    color: #374151;
    margin-bottom: 0.5rem;
    border-bottom: 1px solid #e5e7eb;
    padding-bottom: 0.5rem;
  }
  
  .item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.5rem;
    border-radius: 0.5rem;
    margin-bottom: 0.5rem;
    background: #f9fafb;
    flex-wrap: wrap;
    gap: 0.5rem;
  }
  
  .item-name {
    flex: 1;
    font-weight: 600;
    min-width: 150px;
  }
  
  .item-details {
    display: flex;
    gap: 1rem;
    align-items: center;
    flex-wrap: wrap;
  }
  
  .item-price {
    font-weight: 700;
    padding: 0.25rem 0.5rem;
    border-radius: 0.25rem;
    color: white;
    font-size: 0.9rem;
  }
  
  .price-positive {
    background: #059669;
  }
  
  .price-negative {
    background: #dc2626;
  }
  
  .item-category {
    font-size: 0.8rem;
    padding: 0.25rem 0.5rem;
    border-radius: 0.25rem;
    font-weight: 600;
  }
  
  .category-manual {
    background: #e5e7eb;
    color: #374151;
  }
  
  .category-inventory {
    background: #dbeafe;
    color: #1e40af;
  }
  
  .category-returned {
    background: #fef3c7;
    color: #92400e;
  }
  
  .category-warranty {
    background: #dbeafe;
    color: #1e40af;
  }
  
  .total-amount {
    text-align: center;
    padding: 1rem;
    background: #ecfdf5;
    border-radius: 0.5rem;
    margin-bottom: 1rem;
  }
  
  .total-value {
    font-size: 1.5rem;
    font-weight: 900;
    color: #065f46;
  }
  
  .actions {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    text-align: center;
    gap: 1rem;
  }
  
  .single-payment-btn {
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    padding: 1rem 1.5rem;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-block;
    text-align: center;
    font-size: 1rem;
    min-width: 220px;
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
  }
  
  .single-payment-btn:hover {
    background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
  }
  
  .delete-btn {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
    padding: 1rem 1.5rem;
    border-radius: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-block;
    text-align: center;
    font-size: 1rem;
    min-width: 180px;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
  }
  
  .delete-btn:hover {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
  }
  
  .message {
    padding: 1rem;
    border-radius: 0.5rem;
    margin-bottom: 1rem;
    font-weight: 700;
    text-align: center;
  }
  
  .message.success {
    background: #d1fae5;
    color: #065f46;
  }
  
  .message.error {
    background: #fee2e2;
    color: #b91c1c;
  }
  
  .empty-state {
    text-align: center;
    padding: 3rem 1rem;
    background: white;
    border-radius: 1rem;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
  }
  
  .back-link {
    display: block;
    text-align: center;
    margin-top: 2rem;
    color: #d97706;
    font-weight: 700;
    text-decoration: none;
    transition: color 0.3s ease;
  }
  
  .back-link:hover {
    color: #b45309;
    text-decoration: underline;
  }
  
  .admin-notice {
    background: #eff6ff;
    border: 2px solid #3b82f6;
    border-radius: 0.75rem;
    padding: 1rem;
    margin-bottom: 2rem;
    text-align: center;
  }
  
  .admin-notice.technician {
    background: #f0fdf4;
    border-color: #22c55e;
  }
  
  @media (max-width: 768px) {
    .mission-header {
      flex-direction: column;
      align-items: flex-start;
    }
    
    .customer-info {
      grid-template-columns: 1fr;
    }
    
    .item {
      flex-direction: column;
      align-items: flex-start;
    }
    
    .item-details {
      width: 100%;
      justify-content: space-between;
    }
    
    .actions {
      flex-direction: column;
      gap: 0.75rem;
    }
    
    .single-payment-btn,
    .delete-btn {
      min-width: 100%;
    }
  }
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <h1>⏳ ماموریت‌های در انتظار پرداخت</h1>
    <?php if ($isAdmin): ?>
      <p style="color: #92400e; font-weight: 600;">مدیریت ماموریت‌هایی که هنوز پرداخت نشده‌اند</p>
    <?php else: ?>
      <p style="color: #92400e; font-weight: 600;">ماموریت‌های شما که در انتظار پرداخت هستند</p>
    <?php endif; ?>
  </div>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success"><?= htmlspecialchars($_SESSION["message"]) ?></div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>
  
  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <?php if ($isAdmin): ?>
    <div class="admin-notice">
      <h3 style="margin: 0; color: #1e40af; font-weight: 700;">
        👨‍💼 حالت مدیریت - مشاهده همه ماموریت‌ها
      </h3>
      <p style="margin: 0.5rem 0 0 0; color: #64748b;">
        شما می‌توانید تمام ماموریت‌های در انتظار پرداخت را مدیریت کنید
      </p>
    </div>
  <?php else: ?>
    <div class="admin-notice technician">
      <h3 style="margin: 0; color: #16a34a; font-weight: 700;">
        👨‍🔧 ماموریت‌های شخصی شما
      </h3>
      <p style="margin: 0.5rem 0 0 0; color: #64748b;">
        پس از پرداخت، می‌توانید ماموریت را به مدیر ارسال کنید یا در صورت نیاز حذف کنید
      </p>
    </div>
  <?php endif; ?>

  <div class="stats">
    <div style="text-align: center;">
      <h3 style="margin: 0; color: #374151; font-weight: 700;">
        📊 تعداد ماموریت‌های در انتظار: 
        <span style="color: #d97706; font-size: 1.2rem;"><?= count($missions) ?></span>
      </h3>
    </div>
  </div>

  <?php if (empty($missions)): ?>
    <div class="empty-state">
      <h3 style="color: #6b7280; margin-bottom: 1rem;">🎉 همه ماموریت‌ها پرداخت شده‌اند!</h3>
      <p style="color: #9ca3af;">در حال حاضر هیچ ماموریتی در انتظار پرداخت نیست.</p>
    </div>
  <?php else: ?>
    <?php foreach ($missions as $mission): ?>
      <div class="mission-card">
        <div class="mission-header">
          <div class="mission-id">
            🔄 ماموریت #<?= $mission['id'] ?>
          </div>
          <div class="mission-date">
            📅 <?= date('Y/m/d H:i', strtotime($mission['created_at'])) ?>
          </div>
        </div>

        <div class="customer-info">
          <div class="info-item">
            <div class="info-label">👤 نام مشتری</div>
            <div class="info-value"><?= htmlspecialchars($mission['customer_name']) ?></div>
          </div>
          
          <div class="info-item">
            <div class="info-label">🔢 کد اشتراک</div>
            <div class="info-value"><?= htmlspecialchars($mission['subscription_code'] ?: '-') ?></div>
          </div>
          
          <div class="info-item">
            <div class="info-label">📱 موبایل</div>
            <div class="info-value"><?= htmlspecialchars($mission['mobile'] ?: '-') ?></div>
          </div>
          
          <div class="info-item">
            <div class="info-label">👨‍🔧 تکنسین</div>
            <div class="info-value"><?= htmlspecialchars($mission['technician_name']) ?></div>
          </div>
          
          <?php if ($mission['document_number']): ?>
          <div class="info-item">
            <div class="info-label">📄 شماره سند</div>
            <div class="info-value"><?= htmlspecialchars($mission['document_number']) ?></div>
          </div>
          <?php endif; ?>
        </div>

        <?php if ($mission['address']): ?>
          <div style="margin-bottom: 1rem; padding: 0.75rem; background: #f3f4f6; border-radius: 0.5rem;">
            <div style="font-weight: 700; color: #374151; margin-bottom: 0.25rem;">📍 آدرس:</div>
            <div style="color: #6b7280;"><?= htmlspecialchars($mission['address']) ?></div>
          </div>
        <?php endif; ?>

        <?php if (isset($missionItems[$mission['id']])): ?>
          <div class="items-list">
            <div class="items-header">
              📦 آیتم‌ها (<?= count($missionItems[$mission['id']]) ?> مورد)
            </div>
            <?php foreach ($missionItems[$mission['id']] as $item): ?>
              <div class="item">
                <div class="item-name"><?= htmlspecialchars($item['name']) ?></div>
                <div class="item-details">
                  <div class="item-price <?= $item['type'] === '+' ? 'price-positive' : 'price-negative' ?>">
                    <?= $item['type'] === '+' ? '+' : '-' ?><?= number_format($item['price']) ?> تومان
                  </div>
                  <div class="item-category category-<?= $item['category'] ?>">
                    <?php
                    switch ($item['category']) {
                      case 'manual': echo 'دستی'; break;
                      case 'inventory': echo '📦 انبار'; break;
                      case 'returned': echo '🔄 برگشتی'; break;
                      case 'warranty': echo '🛡️ گارانتی'; break;
                      default: echo $item['category'];
                    }
                    ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="total-amount">
          <div style="font-weight: 700; color: #374151; margin-bottom: 0.5rem;">💰 مبلغ کل:</div>
          <div class="total-value">
            <?= number_format($mission['total_amount']) ?> تومان
          </div>
        </div>

        <div class="actions">
          <form method="POST" style="display: inline-block;">
            <input type="hidden" name="mission_id" value="<?= $mission['id'] ?>" />
            <input type="hidden" name="action" value="mark_paid" />
            <button type="submit" class="single-payment-btn" onclick="return confirm('✅ تایید پرداخت و ارسال به مدیر؟\n\n• مبلغ: <?= number_format($mission['total_amount']) ?> تومان\n• مقصد: صفحه تایید مدیر\n• وضعیت: آماده بررسی نهایی\n\n⚠️ این عمل غیرقابل برگشت است!')">
              💰 پرداخت شده و ارسال مدیر
            </button>
          </form>
          
          <form method="POST" style="display: inline-block;">
            <input type="hidden" name="mission_id" value="<?= $mission['id'] ?>" />
            <input type="hidden" name="action" value="delete" />
            <button type="submit" class="delete-btn" onclick="return confirm('🗑️ حذف این ماموریت؟\n\n• ماموریت: #<?= $mission['id'] ?>\n• مشتری: <?= htmlspecialchars($mission['customer_name']) ?>\n• مبلغ: <?= number_format($mission['total_amount']) ?> تومان\n\n⚠️ این عمل غیرقابل برگشت است و تمام آیتم‌های مربوطه نیز حذف خواهند شد!')">
              🗑️ حذف ماموریت
            </button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <a href="<?= $backLink ?>" class="back-link">
    ← <?= $backText ?>
  </a>
</div>
</body>
</html>