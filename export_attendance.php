<?php
// export_attendance.php - نسخه اصلاح شده
session_start();
require "config.php";
require "jdf.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

function convertPersianToEnglish($string) {
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return str_replace($persian, $english, $string);
}

$format = $_GET['format'] ?? 'pdf';
$current_month = isset($_GET['month']) ? (int)convertPersianToEnglish($_GET['month']) : (int)jdate('m', '', '', '', 'en');
$current_year = isset($_GET['year']) ? (int)convertPersianToEnglish($_GET['year']) : (int)jdate('Y', '', '', '', 'en');
$filter_technician = $_GET['technician'] ?? '';

$month_days = ($current_month <= 6) ? 31 : (($current_month <= 11) ? 30 : 29);

list($gy, $gm, $gd) = jalali_to_gregorian($current_year, $current_month, 1);
$month_start = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);

list($gy, $gm, $gd) = jalali_to_gregorian($current_year, $current_month, $month_days);
$month_end = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);

$query = "
    SELECT 
        ar.*,
        u.first_name,
        u.last_name
    FROM attendance_records ar
    JOIN users u ON ar.technician_id = u.id
    WHERE ar.attendance_date BETWEEN :date_from AND :date_to
";

$params = [
    'date_from' => $month_start,
    'date_to' => $month_end
];

if (!empty($filter_technician)) {
    $query .= " AND ar.technician_id = :technician_id";
    $params['technician_id'] = $filter_technician;
}

$query .= " ORDER BY ar.attendance_date ASC, u.first_name ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

$attendance_by_date = [];
foreach ($records as $record) {
    $date = $record['attendance_date'];
    if (!isset($attendance_by_date[$date])) {
        $attendance_by_date[$date] = [];
    }
    $attendance_by_date[$date][] = $record;
}

$month_names = [
    1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد',
    4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
    7 => 'مهر', 8 => 'آبان', 9 => 'آذر',
    10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'
];

// ⭐ تابع اصلاح شده برای روز هفته
function getJalaliWeekday($jalali_year, $jalali_month, $jalali_day) {
    // تبدیل به میلادی
    list($gy, $gm, $gd) = jalali_to_gregorian($jalali_year, $jalali_month, $jalali_day);
    
    // محاسبه JD
    $jd = gregoriantojd($gm, $gd, $gy);
    
    // دریافت روز هفته (0=شنبه تا 6=جمعه در تقویم شمسی)
    // jddayofweek با mode=0 برمی‌گرداند: 0=یکشنبه, 1=دوشنبه, ..., 6=شنبه
    $gregorian_weekday = jddayofweek($jd, 0);
    
    // تبدیل به روز هفته شمسی (شنبه=0)
    // شنبه در تقویم میلادی = 6، در تقویم شمسی = 0
    $jalali_weekday = ($gregorian_weekday + 1) % 7;
    
    $weekday_names = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه'];
    
    return $weekday_names[$jalali_weekday];
}

if ($format === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="Attendance_' . $month_names[$current_month] . '_' . $current_year . '.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo "\xEF\xBB\xBF";
    ?>
    <!DOCTYPE html>
    <html lang="fa" dir="rtl">
    <head>
    <meta charset="UTF-8">
    <style>
    table {
      border-collapse: collapse;
      width: 100%;
      direction: rtl;
      font-family: Tahoma, Arial;
    }
    th {
      background-color: #667eea;
      color: white;
      font-weight: bold;
      padding: 12px 8px;
      text-align: center;
      border: 2px solid #5568d3;
    }
    td {
      padding: 10px 8px;
      text-align: center;
      border: 1px solid #ddd;
      vertical-align: top;
    }
    tr:nth-child(even) {
      background-color: #f8f9fa;
    }
    .time-cell {
      background-color: #d4edda;
      font-weight: bold;
      padding: 8px;
    }
    .empty-cell {
      background-color: #f8d7da;
      color: #721c24;
      padding: 8px;
    }
    .header-section {
      background-color: #667eea;
      color: white;
      padding: 20px;
      text-align: center;
      margin-bottom: 20px;
    }
    .note-text {
      font-size: 0.9em;
      color: #495057;
      margin-top: 5px;
      padding: 5px;
      background: #fff3cd;
      border-radius: 4px;
      text-align: right;
    }
    </style>
    </head>
    <body>
    <div class="header-section">
      <h1>گزارش حضور و غیاب - <?= $month_names[$current_month] ?> <?= $current_year ?></h1>
      <p>تاریخ تهیه: <?= jdate('Y/m/d H:i') ?></p>
    </div>
    
    <table>
      <thead>
        <tr>
          <th>ردیف</th>
          <th>روز هفته</th>
          <th>تاریخ</th>
          <th>تکنسین</th>
          <th>🌅 صبح</th>
          <th>توضیحات صبح</th>
          <th>🌞 ظهر</th>
          <th>توضیحات ظهر</th>
          <th>🌆 بعدازظهر</th>
          <th>توضیحات بعدازظهر</th>
          <th>🌙 شب</th>
          <th>توضیحات شب</th>
        </tr>
      </thead>
      <tbody>
      <?php
      $row_num = 1;
      
      for ($day = 1; $day <= $month_days; $day++):
          list($gy, $gm, $gd) = jalali_to_gregorian($current_year, $current_month, $day);
          $gregorian_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
          $persian_date = sprintf('%04d/%02d/%02d', $current_year, $current_month, $day);
          
          $day_records = $attendance_by_date[$gregorian_date] ?? [];
          
          $weekday = getJalaliWeekday($current_year, $current_month, $day);
          
          if (empty($day_records)):
      ?>
        <tr>
          <td><?= $row_num++ ?></td>
          <td><strong><?= $weekday ?></strong></td>
          <td><?= $persian_date ?></td>
          <td>-</td>
          <td class="empty-cell">ثبت نشده</td>
          <td>-</td>
          <td class="empty-cell">ثبت نشده</td>
          <td>-</td>
          <td class="empty-cell">ثبت نشده</td>
          <td>-</td>
          <td class="empty-cell">ثبت نشده</td>
          <td>-</td>
        </tr>
      <?php else: ?>
        <?php foreach ($day_records as $record): ?>
        <tr>
          <td><?= $row_num++ ?></td>
          <td><strong><?= $weekday ?></strong></td>
          <td><?= $persian_date ?></td>
          <td style="font-weight: 600;">
            <?= htmlspecialchars($record['first_name'] . ' ' . $record['last_name']) ?>
          </td>
          <td class="<?= $record['shift_morning'] ? 'time-cell' : 'empty-cell' ?>">
            <?= $record['shift_morning'] ? substr($record['shift_morning'], 0, 5) : 'ثبت نشده' ?>
          </td>
          <td class="note-text">
            <?= $record['shift_morning_note'] ? htmlspecialchars($record['shift_morning_note']) : '-' ?>
          </td>
          <td class="<?= $record['shift_noon'] ? 'time-cell' : 'empty-cell' ?>">
            <?= $record['shift_noon'] ? substr($record['shift_noon'], 0, 5) : 'ثبت نشده' ?>
          </td>
          <td class="note-text">
            <?= $record['shift_noon_note'] ? htmlspecialchars($record['shift_noon_note']) : '-' ?>
          </td>
          <td class="<?= $record['shift_afternoon'] ? 'time-cell' : 'empty-cell' ?>">
            <?= $record['shift_afternoon'] ? substr($record['shift_afternoon'], 0, 5) : 'ثبت نشده' ?>
          </td>
          <td class="note-text">
            <?= $record['shift_afternoon_note'] ? htmlspecialchars($record['shift_afternoon_note']) : '-' ?>
          </td>
          <td class="<?= $record['shift_night'] ? 'time-cell' : 'empty-cell' ?>">
            <?= $record['shift_night'] ? substr($record['shift_night'], 0, 5) : 'ثبت نشده' ?>
          </td>
          <td class="note-text">
            <?= $record['shift_night_note'] ? htmlspecialchars($record['shift_night_note']) : '-' ?>
          </td>
        </tr>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php endfor; ?>
      </tbody>
    </table>
    
    <div style="margin-top: 30px; text-align: center; color: #495057; font-size: 0.9em; padding: 15px; background: #f8f9fa; border-radius: 8px;">
      <p><strong>📊 تعداد کل رکوردها:</strong> <?= count($records) ?></p>
      <p><strong>📅 ماه:</strong> <?= $month_names[$current_month] ?> <?= $current_year ?></p>
      <p><strong>🕐 تاریخ تهیه:</strong> <?= jdate('Y/m/d H:i') ?></p>
    </div>
    </body>
    </html>
    <?php
    exit;
    
} elseif ($format === 'pdf') {
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="fa" dir="rtl">
    <head>
    <meta charset="UTF-8">
    <title>گزارش حضور و غیاب - <?= $month_names[$current_month] ?> <?= $current_year ?></title>
    <style>
    @import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;900&display=swap');
    
    * {
      font-family: 'Vazirmatn', sans-serif;
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    @page {
      size: A4 landscape;
      margin: 12mm;
    }
    
    body {
      padding: 15px;
      font-size: 11px;
      line-height: 1.6;
    }
    
    .header {
      text-align: center;
      margin-bottom: 25px;
      padding-bottom: 15px;
      border-bottom: 4px solid #667eea;
    }
    
    h1 {
      font-size: 24px;
      color: #667eea;
      margin-bottom: 10px;
      font-weight: 900;
    }
    
    .info {
      margin-bottom: 20px;
      background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
      padding: 15px;
      border-radius: 10px;
      font-size: 11px;
      border: 2px solid #667eea;
    }
    
    .info-row {
      display: flex;
      justify-content: space-around;
      gap: 20px;
    }
    
    .info-item {
      flex: 1;
      text-align: center;
      padding: 8px;
      background: white;
      border-radius: 6px;
      font-weight: 600;
    }
    
    table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 25px;
      font-size: 9px;
    }
    
    th {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      color: white;
      padding: 10px 6px;
      text-align: center;
      font-weight: 700;
      border: 2px solid #5568d3;
      font-size: 9px;
    }
    
    td {
      padding: 8px 6px;
      text-align: center;
      border: 1px solid #dee2e6;
      font-size: 8px;
      vertical-align: top;
    }
    
    tr:nth-child(even) {
      background: #f8f9fa;
    }
    
    .time-badge {
      background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
      color: white;
      padding: 4px 8px;
      border-radius: 6px;
      font-weight: 700;
      display: inline-block;
      font-size: 9px;
      margin-bottom: 5px;
    }
    
    .empty-badge {
      background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
      color: white;
      padding: 4px 8px;
      border-radius: 6px;
      font-weight: 700;
      display: inline-block;
      font-size: 9px;
    }
    
    .note-box {
      background: #fff3cd;
      border: 1px solid #ffc107;
      border-radius: 6px;
      padding: 6px 8px;
      margin-top: 5px;
      text-align: right;
      font-size: 8px;
      color: #856404;
      line-height: 1.5;
      min-height: 30px;
      max-width: 100%;
      word-wrap: break-word;
    }
    
    .note-box strong {
      color: #664d03;
      display: block;
      margin-bottom: 3px;
    }
    
    .weekday-cell {
      font-weight: 700;
      color: #1e293b;
      background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
    }
    
    .date-cell {
      font-weight: 600;
      color: #475569;
    }
    
    .tech-cell {
      font-weight: 700;
      color: #1e40af;
      background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    }
    
    .footer {
      text-align: center;
      margin-top: 25px;
      padding-top: 15px;
      border-top: 3px solid #667eea;
      color: #64748b;
      font-size: 10px;
    }
    
    .footer-stats {
      display: flex;
      justify-content: space-around;
      margin-top: 15px;
      gap: 15px;
    }
    
    .footer-stat {
      background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
      padding: 10px 15px;
      border-radius: 8px;
      border: 2px solid #667eea;
    }
    
    .footer-stat strong {
      color: #667eea;
      display: block;
      font-size: 16px;
      margin-bottom: 5px;
    }
    
    @media print {
      body {
        padding: 0;
      }
      table {
        page-break-inside: auto;
      }
      tr {
        page-break-inside: avoid;
        page-break-after: auto;
      }
    }
    </style>
    </head>
    <body>
    <div class="header">
      <h1>📊 گزارش حضور و غیاب تکنسین‌ها</h1>
      <h2 style="font-size: 18px; color: #475569; margin-top: 8px;">
        <?= $month_names[$current_month] ?> <?= $current_year ?>
      </h2>
    </div>
    
    <div class="info">
      <div class="info-row">
        <div class="info-item">
          <strong>📅 ماه:</strong> <?= $month_names[$current_month] ?> <?= $current_year ?>
        </div>
        <div class="info-item">
          <strong>📊 تعداد رکورد:</strong> <?= count($records) ?>
        </div>
        <div class="info-item">
          <strong>🕐 تاریخ تهیه:</strong> <?= jdate('Y/m/d H:i') ?>
        </div>
      </div>
    </div>
    
    <table>
      <thead>
        <tr>
          <th style="width: 4%;">ردیف</th>
          <th style="width: 7%;">روز هفته</th>
          <th style="width: 9%;">تاریخ</th>
          <th style="width: 12%;">تکنسین</th>
          <th style="width: 17%;">🌅 صبح</th>
          <th style="width: 17%;">🌞 ظهر</th>
          <th style="width: 17%;">🌆 بعدازظهر</th>
          <th style="width: 17%;">🌙 شب</th>
        </tr>
      </thead>
      <tbody>
        <?php 
        $row_num = 1;
        
        for ($day = 1; $day <= $month_days; $day++):
            list($gy, $gm, $gd) = jalali_to_gregorian($current_year, $current_month, $day);
            $gregorian_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
            $persian_date = sprintf('%04d/%02d/%02d', $current_year, $current_month, $day);
            
            $day_records = $attendance_by_date[$gregorian_date] ?? [];
            
            $weekday = getJalaliWeekday($current_year, $current_month, $day);
            
            if (empty($day_records)):
        ?>
          <tr>
            <td><?= $row_num++ ?></td>
            <td class="weekday-cell"><?= $weekday ?></td>
            <td class="date-cell"><?= $persian_date ?></td>
            <td>-</td>
            <td><span class="empty-badge">ثبت نشده</span></td>
            <td><span class="empty-badge">ثبت نشده</span></td>
            <td><span class="empty-badge">ثبت نشده</span></td>
            <td><span class="empty-badge">ثبت نشده</span></td>
          </tr>
        <?php else: ?>
          <?php foreach ($day_records as $record): ?>
          <tr>
            <td><?= $row_num++ ?></td>
            <td class="weekday-cell"><?= $weekday ?></td>
            <td class="date-cell"><?= $persian_date ?></td>
            <td class="tech-cell">
              <?= htmlspecialchars($record['first_name'] . ' ' . $record['last_name']) ?>
            </td>
            
            <!-- صبح -->
            <td>
              <?php if ($record['shift_morning']): ?>
                <span class="time-badge">⏰ <?= substr($record['shift_morning'], 0, 5) ?></span>
                <?php if ($record['shift_morning_note']): ?>
                  <div class="note-box">
                    <strong>📝 توضیحات:</strong>
                    <?= htmlspecialchars($record['shift_morning_note']) ?>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <span class="empty-badge">ثبت نشده</span>
              <?php endif; ?>
            </td>
            
            <!-- ظهر -->
            <td>
              <?php if ($record['shift_noon']): ?>
                <span class="time-badge">⏰ <?= substr($record['shift_noon'], 0, 5) ?></span>
                <?php if ($record['shift_noon_note']): ?>
                  <div class="note-box">
                    <strong>📝 توضیحات:</strong>
                    <?= htmlspecialchars($record['shift_noon_note']) ?>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <span class="empty-badge">ثبت نشده</span>
              <?php endif; ?>
            </td>
            
            <!-- بعدازظهر -->
            <td>
              <?php if ($record['shift_afternoon']): ?>
                <span class="time-badge">⏰ <?= substr($record['shift_afternoon'], 0, 5) ?></span>
                <?php if ($record['shift_afternoon_note']): ?>
                  <div class="note-box">
                    <strong>📝 توضیحات:</strong>
                    <?= htmlspecialchars($record['shift_afternoon_note']) ?>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <span class="empty-badge">ثبت نشده</span>
              <?php endif; ?>
            </td>
            
            <!-- شب -->
            <td>
              <?php if ($record['shift_night']): ?>
                <span class="time-badge">⏰ <?= substr($record['shift_night'], 0, 5) ?></span>
                <?php if ($record['shift_night_note']): ?>
                  <div class="note-box">
                    <strong>📝 توضیحات:</strong>
                    <?= htmlspecialchars($record['shift_night_note']) ?>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <span class="empty-badge">ثبت نشده</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        <?php endfor; ?>
      </tbody>
    </table>
    
    <div class="footer">
      <div class="footer-stats">
        <div class="footer-stat">
          <strong><?= count($records) ?></strong>
          <span>تعداد کل رکوردها</span>
        </div>
        <div class="footer-stat">
          <strong><?= $month_names[$current_month] ?> <?= $current_year ?></strong>
          <span>دوره گزارش</span>
        </div>
        <div class="footer-stat">
          <strong><?= jdate('Y/m/d H:i') ?></strong>
          <span>تاریخ تهیه</span>
        </div>
      </div>
      <p style="margin-top: 15px; font-size: 9px; color: #94a3b8;">
        برای ذخیره به عنوان PDF: Ctrl+P ← Save as PDF<br>
        برای چاپ مستقیم: Ctrl+P ← Print
      </p>
    </div>
    
    <script>
    // Auto-print هنگام بارگذاری
    window.onload = function() {
      setTimeout(function() {
        window.print();
      }, 500);
    }
    </script>
    </body>
    </html>
    <?php
    exit;
}
?>