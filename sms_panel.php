<?php
// sms_panel.php
session_start();
require "config.php";

// بررسی دسترسی ادمین
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// بروزرسانی تنظیمات پیامک
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_sms'])) {
    $message_type = $_POST['message_type'];
    $message_title = trim($_POST['message_title']);
    $message_text = trim($_POST['message_text']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    try {
        $stmt = $pdo->prepare("UPDATE sms_settings SET message_title = ?, message_text = ?, is_active = ? WHERE message_type = ?");
        $stmt->execute([$message_title, $message_text, $is_active, $message_type]);
        
        $_SESSION['message'] = "تنظیمات پیامک با موفقیت بروزرسانی شد.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا در بروزرسانی: " . $e->getMessage();
    }
    
    header("Location: sms_panel.php");
    exit;
}

// افزودن تنظیمات جدید
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_sms'])) {
    $message_type = trim($_POST['new_message_type']);
    $message_title = trim($_POST['new_message_title']);
    $message_text = trim($_POST['new_message_text']);
    $is_active = isset($_POST['new_is_active']) ? 1 : 0;
    
    try {
        $stmt = $pdo->prepare("INSERT INTO sms_settings (message_type, message_title, message_text, is_active) VALUES (?, ?, ?, ?)");
        $stmt->execute([$message_type, $message_title, $message_text, $is_active]);
        
        $_SESSION['message'] = "تنظیمات پیامک جدید با موفقیت اضافه شد.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا در افزودن: " . $e->getMessage();
    }
    
    header("Location: sms_panel.php");
    exit;
}

// حذف تنظیمات
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    try {
        $stmt = $pdo->prepare("DELETE FROM sms_settings WHERE id = ?");
        $stmt->execute([$delete_id]);
        $_SESSION['message'] = "تنظیمات پیامک با موفقیت حذف شد.";
    } catch (Exception $e) {
        $_SESSION['error'] = "خطا در حذف: " . $e->getMessage();
    }
    header("Location: sms_panel.php");
    exit;
}

// دریافت تمام تنظیمات
$stmt = $pdo->query("SELECT * FROM sms_settings ORDER BY created_at DESC");
$sms_settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>پنل تنظیمات پیامک</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<style>
  @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap');

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
    min-height: 100vh;
    padding: 1.5rem;
    color: #1e293b;
  }

  h1 {
    text-align: center;
    font-weight: 900;
    font-size: 2rem;
    margin-bottom: 2rem;
    background: linear-gradient(90deg, #0ea5e9, #0284c7);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  .container {
    max-width: 1200px;
    margin: 0 auto;
  }

  .card {
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 20px 40px rgba(14, 165, 233, 0.15);
  }

  .card h2 {
    font-weight: 900;
    font-size: 1.5rem;
    margin-bottom: 1.5rem;
    color: #0c4a6e;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 700;
    color: #334155;
  }

  input[type="text"],
  textarea {
    width: 100%;
    padding: 0.75rem 1rem;
    margin-bottom: 1rem;
    border: 1.5px solid #cbd5e1;
    border-radius: 0.75rem;
    font-size: 1rem;
    transition: all 0.3s ease;
  }

  input[type="text"]:focus,
  textarea:focus {
    border-color: #0ea5e9;
    box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.2);
    outline: none;
  }

  textarea {
    min-height: 120px;
    resize: vertical;
    font-family: 'Vazirmatn', sans-serif;
    line-height: 1.6;
  }

  .checkbox-wrapper {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
    padding: 1rem;
    background: #f0f9ff;
    border-radius: 0.75rem;
    border: 1px solid #bae6fd;
  }

  .checkbox-wrapper input[type="checkbox"] {
    width: 24px;
    height: 24px;
    cursor: pointer;
    accent-color: #0ea5e9;
  }

  .checkbox-wrapper label {
    margin: 0;
    cursor: pointer;
    user-select: none;
    font-size: 1.1rem;
  }

  .btn {
    padding: 0.75rem 1.5rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 900;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
  }

  .btn-primary {
    background: linear-gradient(90deg, #0ea5e9, #0284c7);
    color: white;
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
  }

  .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(14, 165, 233, 0.4);
  }

  .btn-success {
    background: linear-gradient(90deg, #10b981, #059669);
    color: white;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
  }

  .btn-success:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
  }

  .btn-danger {
    background: linear-gradient(90deg, #ef4444, #dc2626);
    color: white;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
  }

  .btn-danger:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
  }

  .sms-item {
    background: #f8fafc;
    padding: 1.5rem;
    border-radius: 1rem;
    margin-bottom: 1.5rem;
    border: 2px solid #e2e8f0;
    transition: all 0.3s ease;
  }

  .sms-item:hover {
    border-color: #0ea5e9;
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.1);
  }

  .sms-item.inactive {
    opacity: 0.6;
    background: #f1f5f9;
  }

  .status-badge {
    display: inline-block;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    font-weight: 700;
    font-size: 0.85rem;
  }

  .status-badge.active {
    background: #d1fae5;
    color: #065f46;
  }

  .status-badge.inactive {
    background: #fee2e2;
    color: #991b1b;
  }

  .message {
    padding: 1rem 1.5rem;
    border-radius: 1rem;
    margin-bottom: 1.5rem;
    font-weight: 700;
    text-align: center;
  }

  .success {
    background: #d1fae5;
    color: #065f46;
  }

  .error {
    background: #fee2e2;
    color: #b91c1c;
  }

  .info-box {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    border: 2px solid #60a5fa;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
  }

  .info-box h3 {
    font-weight: 900;
    color: #1e40af;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .info-box ul {
    list-style: none;
    padding: 0;
    margin: 0;
  }

  .info-box li {
    padding: 0.5rem 0;
    color: #1e3a8a;
    font-weight: 600;
  }

  .info-box code {
    background: white;
    padding: 0.25rem 0.5rem;
    border-radius: 0.25rem;
    color: #0ea5e9;
    font-weight: 700;
  }

  .back-link {
    display: inline-block;
    margin-top: 1.5rem;
    color: #0ea5e9;
    font-weight: 700;
    text-decoration: none;
    transition: color 0.3s ease;
  }

  .back-link:hover {
    color: #0284c7;
  }

  .actions {
    display: flex;
    gap: 0.5rem;
    margin-top: 1rem;
    flex-wrap: wrap;
  }

  @media (max-width: 768px) {
    body {
      padding: 1rem;
    }

    h1 {
      font-size: 1.5rem;
    }

    .card {
      padding: 1.5rem;
    }

    .btn {
      width: 100%;
      justify-content: center;
    }

    .actions {
      flex-direction: column;
    }
  }
</style>
</head>
<body>
  <h1>📱 پنل تنظیمات پیامک</h1>

  <?php if (!empty($_SESSION["message"])): ?>
    <div class="message success"><?= htmlspecialchars($_SESSION["message"]) ?></div>
    <?php unset($_SESSION["message"]); ?>
  <?php endif; ?>

  <?php if (!empty($_SESSION["error"])): ?>
    <div class="message error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
    <?php unset($_SESSION["error"]); ?>
  <?php endif; ?>

  <div class="container">
    <!-- راهنما -->
    <div class="info-box">
      <h3>
        <i class="fas fa-info-circle"></i>
        راهنمای استفاده از متغیرها
      </h3>
      <ul>
        <li>• <code>{gender}</code> - جنسیت مشتری (آقا/خانم)</li>
        <li>• <code>{customer_name}</code> - نام مشتری</li>
        <li>• <code>{product_name}</code> - نام محصول</li>
        <li>• <code>{mobile}</code> - شماره موبایل</li>
        <li>• <code>{subscription_code}</code> - کد اشتراک</li>
        <li>• <code>{alarm_date}</code> - تاریخ آلارم</li>
      </ul>
    </div>

    <!-- فرم افزودن تنظیمات جدید -->
    <div class="card">
      <h2>
        <i class="fas fa-plus-circle"></i>
        افزودن تنظیمات پیامک جدید
      </h2>
      <form method="POST" action="sms_panel.php">
        <label for="new_message_type">نوع پیامک (کلید یکتا - انگلیسی)</label>
        <input type="text" id="new_message_type" name="new_message_type" required placeholder="مثال: alarm_reminder" />

        <label for="new_message_title">عنوان</label>
        <input type="text" id="new_message_title" name="new_message_title" required placeholder="مثال: یادآوری آلارم" />

        <label for="new_message_text">متن پیامک</label>
        <textarea id="new_message_text" name="new_message_text" required placeholder="از متغیرهای بالا استفاده کنید..."></textarea>

        <div class="checkbox-wrapper">
          <input type="checkbox" id="new_is_active" name="new_is_active" checked />
          <label for="new_is_active">
            <i class="fas fa-check-circle"></i>
            فعال بودن ارسال پیامک
          </label>
        </div>

        <button type="submit" name="add_sms" class="btn btn-success">
          <i class="fas fa-save"></i>
          افزودن تنظیمات
        </button>
      </form>
    </div>

    <!-- لیست تنظیمات موجود -->
    <div class="card">
      <h2>
        <i class="fas fa-list"></i>
        تنظیمات پیامک موجود
      </h2>

      <?php if (count($sms_settings) === 0): ?>
        <p style="text-align: center; color: #64748b; padding: 2rem;">
          <i class="fas fa-inbox" style="font-size: 3rem; display: block; margin-bottom: 1rem;"></i>
          هیچ تنظیماتی یافت نشد
        </p>
      <?php else: ?>
        <?php foreach ($sms_settings as $sms): ?>
          <div class="sms-item <?= $sms['is_active'] ? '' : 'inactive' ?>">
            <form method="POST" action="sms_panel.php">
              <input type="hidden" name="message_type" value="<?= htmlspecialchars($sms['message_type']) ?>" />

              <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <div>
                  <strong style="font-size: 1.1rem; color: #0c4a6e;">
                    <?= htmlspecialchars($sms['message_title']) ?>
                  </strong>
                  <br>
                  <small style="color: #64748b;">نوع: <?= htmlspecialchars($sms['message_type']) ?></small>
                </div>
                <span class="status-badge <?= $sms['is_active'] ? 'active' : 'inactive' ?>">
                  <?= $sms['is_active'] ? '✓ فعال' : '✗ غیرفعال' ?>
                </span>
              </div>

              <label for="message_title_<?= $sms['id'] ?>">عنوان</label>
              <input type="text" id="message_title_<?= $sms['id'] ?>" name="message_title" value="<?= htmlspecialchars($sms['message_title']) ?>" required />

              <label for="message_text_<?= $sms['id'] ?>">متن پیامک</label>
              <textarea id="message_text_<?= $sms['id'] ?>" name="message_text" required><?= htmlspecialchars($sms['message_text']) ?></textarea>

              <div class="checkbox-wrapper">
                <input type="checkbox" id="is_active_<?= $sms['id'] ?>" name="is_active" <?= $sms['is_active'] ? 'checked' : '' ?> />
                <label for="is_active_<?= $sms['id'] ?>">
                  <i class="fas fa-toggle-on"></i>
                  فعال بودن ارسال پیامک
                </label>
              </div>

              <div class="actions">
                <button type="submit" name="update_sms" class="btn btn-primary">
                  <i class="fas fa-save"></i>
                  بروزرسانی
                </button>
                <a href="sms_panel.php?delete_id=<?= $sms['id'] ?>" 
                   class="btn btn-danger" 
                   onclick="return confirm('آیا از حذف این تنظیمات اطمینان دارید؟')">
                  <i class="fas fa-trash"></i>
                  حذف
                </a>
              </div>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <a href="admin_dashboard.php" class="back-link">
      <i class="fas fa-arrow-right"></i>
      بازگشت به داشبورد
    </a>
  </div>
</body>
</html>