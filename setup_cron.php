<?php
// setup_cron.php
// راهنمای تنظیم Cron Job برای ارسال خودکار یادآوری‌ها

session_start();
require "config.php";

// فقط ادمین می‌تواند ببیند
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// دریافت مسیر کامل فایل
$script_path = realpath(__DIR__ . '/send_payment_reminders.php');
$php_path = PHP_BINARY;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>راهنمای تنظیم Cron Job</title>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap" rel="stylesheet">
<style>
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }

  body {
    font-family: 'Vazirmatn', sans-serif;
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    padding: 2rem;
    color: #1e293b;
  }

  .container {
    max-width: 900px;
    margin: 0 auto;
    background: white;
    border-radius: 1.5rem;
    padding: 2rem;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
  }

  h1 {
    font-weight: 900;
    font-size: 2rem;
    margin-bottom: 2rem;
    color: #059669;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  h2 {
    font-weight: 900;
    font-size: 1.5rem;
    margin: 2rem 0 1rem;
    color: #0c4a6e;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .info-box {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    border: 2px solid #3b82f6;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
  }

  .warning-box {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border: 2px solid #f59e0b;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
  }

  .code-box {
    background: #1e293b;
    color: #e2e8f0;
    padding: 1.5rem;
    border-radius: 0.75rem;
    font-family: 'Courier New', monospace;
    margin: 1rem 0;
    overflow-x: auto;
    position: relative;
  }

  .code-box code {
    display: block;
    white-space: pre;
    line-height: 1.6;
  }

  .copy-btn {
    position: absolute;
    top: 0.5rem;
    left: 0.5rem;
    background: #10b981;
    color: white;
    border: none;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    cursor: pointer;
    font-weight: 700;
    transition: all 0.3s ease;
  }

  .copy-btn:hover {
    background: #059669;
    transform: translateY(-2px);
  }

  .step {
    background: #f8fafc;
    border: 2px solid #e2e8f0;
    border-radius: 1rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
  }

  .step-number {
    display: inline-block;
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    border-radius: 50%;
    text-align: center;
    line-height: 40px;
    font-weight: 900;
    margin-left: 1rem;
  }

  .test-btn {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    padding: 1rem 2rem;
    border: none;
    border-radius: 0.75rem;
    font-weight: 900;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-block;
    margin-top: 1rem;
  }

  .test-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
  }

  .back-btn {
    background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 0.75rem;
    font-weight: 700;
    text-decoration: none;
    display: inline-block;
    margin-top: 2rem;
    transition: all 0.3s ease;
  }

  .back-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
  }

  ul {
    list-style: none;
    padding: 0;
  }

  li {
    padding: 0.5rem 0;
    padding-right: 1.5rem;
    position: relative;
  }

  li::before {
    content: "✓";
    position: absolute;
    right: 0;
    color: #10b981;
    font-weight: 900;
  }
</style>
</head>
<body>
  <div class="container">
    <h1>
      <i class="fas fa-cog"></i>
      راهنمای تنظیم Cron Job
    </h1>

    <div class="info-box">
      <p style="font-weight: 700; margin-bottom: 1rem;">
        <i class="fas fa-info-circle" style="margin-left: 0.5rem;"></i>
        این صفحه راهنمای تنظیم ارسال خودکار یادآوری پرداخت‌ها را به شما ارائه می‌دهد.
      </p>
      <p style="color: #1e40af; font-weight: 600;">
        با تنظیم Cron Job، سیستم به صورت خودکار هر روز پیامک‌های یادآوری را برای چک‌ها و اقساط ارسال می‌کند.
      </p>
    </div>

    <!-- مسیر فایل -->
    <h2>
      <i class="fas fa-folder"></i>
      مسیر فایل اسکریپت
    </h2>
    <div class="code-box">
      <button class="copy-btn" onclick="copyToClipboard('script-path')">
        <i class="fas fa-copy"></i>
        کپی
      </button>
      <code id="script-path"><?= htmlspecialchars($script_path) ?></code>
    </div>

    <!-- دستورات Cron -->
    <h2>
      <i class="fas fa-terminal"></i>
      دستورات Cron Job
    </h2>

    <div class="step">
      <span class="step-number">1</span>
      <strong>اجرای روزانه در ساعت 9 صبح:</strong>
      <div class="code-box">
        <button class="copy-btn" onclick="copyToClipboard('cron1')">
          <i class="fas fa-copy"></i>
          کپی
        </button>
        <code id="cron1">0 9 * * * <?= htmlspecialchars($php_path) ?> <?= htmlspecialchars($script_path) ?> >> <?= htmlspecialchars(__DIR__) ?>/logs/cron_output.log 2>&1</code>
      </div>
    </div>

    <div class="step">
      <span class="step-number">2</span>
      <strong>اجرای دو بار در روز (صبح 9 و عصر 17):</strong>
      <div class="code-box">
        <button class="copy-btn" onclick="copyToClipboard('cron2')">
          <i class="fas fa-copy"></i>
          کپی
        </button>
        <code id="cron2">0 9,17 * * * <?= htmlspecialchars($php_path) ?> <?= htmlspecialchars($script_path) ?> >> <?= htmlspecialchars(__DIR__) ?>/logs/cron_output.log 2>&1</code>
      </div>
    </div>

    <div class="step">
      <span class="step-number">3</span>
      <strong>اجرای هر ساعت:</strong>
      <div class="code-box">
        <button class="copy-btn" onclick="copyToClipboard('cron3')">
          <i class="fas fa-copy"></i>
          کپی
        </button>
        <code id="cron3">0 * * * * <?= htmlspecialchars($php_path) ?> <?= htmlspecialchars($script_path) ?> >> <?= htmlspecialchars(__DIR__) ?>/logs/cron_output.log 2>&1</code>
      </div>
    </div>

    <!-- نحوه تنظیم در cPanel -->
    <h2>
      <i class="fas fa-server"></i>
      نحوه تنظیم در cPanel
    </h2>

    <div class="step">
      <span class="step-number">1</span>
      <p style="margin-bottom: 1rem;">وارد cPanel شوید</p>
    </div>

    <div class="step">
      <span class="step-number">2</span>
      <p style="margin-bottom: 1rem;">بخش "Advanced" > "Cron Jobs" را باز کنید</p>
    </div>

    <div class="step">
      <span class="step-number">3</span>
      <p style="margin-bottom: 1rem;">در بخش "Add New Cron Job" تنظیمات زیر را وارد کنید:</p>
      <ul style="margin-right: 2rem;">
        <li>Minute: 0</li>
        <li>Hour: 9</li>
        <li>Day: *</li>
        <li>Month: *</li>
        <li>Weekday: *</li>
        <li>Command: یکی از دستورات بالا را کپی کنید</li>
      </ul>
    </div>

    <div class="step">
      <span class="step-number">4</span>
      <p style="margin-bottom: 1rem;">دکمه "Add New Cron Job" را بزنید</p>
    </div>

    <!-- تنظیمات پیشرفته -->
    <h2>
      <i class="fas fa-sliders-h"></i>
      تنظیمات پیشرفته
    </h2>

    <div class="warning-box">
      <p style="font-weight: 700; margin-bottom: 0.5rem;">
        <i class="fas fa-exclamation-triangle" style="margin-left: 0.5rem;"></i>
        نکات مهم:
      </p>
      <ul style="margin-right: 2rem; color: #92400e; font-weight: 600;">
        <li>حتماً API پنل پیامک را در فایل <code>send_sms.php</code> تنظیم کنید</li>
        <li>پوشه <code>logs</code> باید دسترسی نوشتن داشته باشد (chmod 755)</li>
        <li>تنظیمات پیامک را در پنل پیامک فعال کنید</li>
        <li>حداکثر تعداد یادآوری: 3 بار (قابل تغییر در خط 19 فایل)</li>
        <li>یادآوری 3 روز قبل از سررسید ارسال می‌شود (قابل تغییر در خط 18)</li>
      </ul>
    </div>

    <!-- تست دستی -->
    <h2>
      <i class="fas fa-play-circle"></i>
      تست اجرای دستی
    </h2>

    <p style="margin-bottom: 1rem; color: #64748b; font-weight: 600;">
      برای تست، می‌توانید اسکریپت را به صورت دستی اجرا کنید:
    </p>

    <a href="send_payment_reminders.php" target="_blank" class="test-btn">
      <i class="fas fa-play"></i>
      اجرای تست
    </a>

    <div style="margin-top: 1.5rem; padding: 1rem; background: #f0fdf4; border: 1px solid #10b981; border-radius: 0.75rem;">
      <p style="color: #065f46; font-weight: 700;">
        <i class="fas fa-lightbulb" style="margin-left: 0.5rem;"></i>
        توصیه: قبل از تنظیم Cron Job، حتماً یک بار به صورت دستی تست کنید.
      </p>
    </div>

    <!-- لاگ‌ها -->
    <h2>
      <i class="fas fa-file-alt"></i>
      مشاهده لاگ‌ها
    </h2>

    <div style="background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 1rem; padding: 1.5rem;">
      <p style="margin-bottom: 1rem; font-weight: 600; color: #334155;">
        لاگ‌های اجرا در مسیر زیر ذخیره می‌شوند:
      </p>
      <div class="code-box">
        <code><?= htmlspecialchars(__DIR__) ?>/logs/payment_reminders_<?= date('Y-m-d') ?>.log</code>
      </div>
      
      <?php
      $today_log = __DIR__ . '/logs/payment_reminders_' . date('Y-m-d') . '.log';
      if (file_exists($today_log)):
        $log_content = file_get_contents($today_log);
      ?>
        <h3 style="font-weight: 900; color: #059669; margin: 1.5rem 0 1rem;">
          📄 لاگ امروز:
        </h3>
        <div class="code-box">
          <code style="color: #86efac;"><?= htmlspecialchars($log_content) ?></code>
        </div>
      <?php else: ?>
        <p style="color: #64748b; font-weight: 600; margin-top: 1rem;">
          <i class="fas fa-info-circle" style="margin-left: 0.5rem;"></i>
          هنوز لاگی برای امروز ثبت نشده است.
        </p>
      <?php endif; ?>
    </div>

    <!-- آمار یادآوری‌ها -->
    <h2>
      <i class="fas fa-chart-bar"></i>
      آمار یادآوری‌ها
    </h2>

    <?php
    try {
        $stmtStats = $pdo->query("
            SELECT 
                DATE(created_at) as reminder_date,
                COUNT(*) as total_reminders,
                SUM(CASE WHEN sms_status LIKE '%sent%' THEN 1 ELSE 0 END) as sent_count,
                SUM(CASE WHEN sms_status = 'failed' THEN 1 ELSE 0 END) as failed_count
            FROM payment_reminders
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY reminder_date DESC
            LIMIT 10
        ");
        $stats = $stmtStats->fetchAll(PDO::FETCH_ASSOC);
    ?>
    
    <table style="width: 100%; border-collapse: collapse; margin-top: 1rem;">
      <thead style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white;">
        <tr>
          <th style="padding: 1rem; text-align: center; border-radius: 0.5rem 0 0 0;">تاریخ</th>
          <th style="padding: 1rem; text-align: center;">کل یادآوری‌ها</th>
          <th style="padding: 1rem; text-align: center;">ارسال موفق</th>
          <th style="padding: 1rem; text-align: center; border-radius: 0 0.5rem 0 0;">ارسال ناموفق</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($stats) === 0): ?>
          <tr>
            <td colspan="4" style="padding: 2rem; text-align: center; color: #64748b;">
              <i class="fas fa-inbox" style="font-size: 2rem; display: block; margin-bottom: 0.5rem;"></i>
              هنوز یادآوری‌ای ثبت نشده است
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($stats as $stat): ?>
            <tr style="border-bottom: 1px solid #e5e7eb;">
              <td style="padding: 1rem; text-align: center; font-weight: 700;">
                <?= htmlspecialchars($stat['reminder_date']) ?>
              </td>
              <td style="padding: 1rem; text-align: center; font-weight: 900; color: #3b82f6;">
                <?= $stat['total_reminders'] ?>
              </td>
              <td style="padding: 1rem; text-align: center; font-weight: 900; color: #059669;">
                <?= $stat['sent_count'] ?>
              </td>
              <td style="padding: 1rem; text-align: center; font-weight: 900; color: #dc2626;">
                <?= $stat['failed_count'] ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
    
    <?php } catch (Exception $e) { ?>
      <p style="color: #dc2626; font-weight: 600;">خطا در دریافت آمار: <?= htmlspecialchars($e->getMessage()) ?></p>
    <?php } ?>

    <a href="admin_dashboard.php" class="back-btn">
      <i class="fas fa-arrow-right" style="margin-left: 0.5rem;"></i>
      بازگشت به داشبورد
    </a>
  </div>

<script>
function copyToClipboard(elementId) {
  const element = document.getElementById(elementId);
  const text = element.textContent;
  
  navigator.clipboard.writeText(text).then(() => {
    const btn = event.target.closest('.copy-btn');
    const originalHTML = btn.innerHTML;
    
    btn.innerHTML = '<i class="fas fa-check"></i> کپی شد!';
    btn.style.background = '#059669';
    
    setTimeout(() => {
      btn.innerHTML = originalHTML;
      btn.style.background = '#10b981';
    }, 2000);
  }).catch(err => {
    alert('خطا در کپی کردن: ' + err);
  });
}
</script>

</body>
</html>