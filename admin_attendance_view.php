<?php
session_start();
require "config.php";
require "jdf.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

// ⭐ تابع محاسبه صحیح روز هفته شمسی
function getJalaliWeekday($jalali_year, $jalali_month, $jalali_day) {
    list($gy, $gm, $gd) = jalali_to_gregorian($jalali_year, $jalali_month, $jalali_day);
    $jd = gregoriantojd($gm, $gd, $gy);
    $gregorian_weekday = jddayofweek($jd, 0);
    $jalali_weekday = ($gregorian_weekday + 1) % 7;
    
    $weekday_names = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه'];
    return $weekday_names[$jalali_weekday];
}

function convertPersianToEnglish($string) {
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return str_replace($persian, $english, $string);
}

$current_month = isset($_GET['month']) ? (int)convertPersianToEnglish($_GET['month']) : (int)jdate('m', '', '', '', 'en');
$current_year = isset($_GET['year']) ? (int)convertPersianToEnglish($_GET['year']) : (int)jdate('Y', '', '', '', 'en');
$filter_technician = $_GET['technician'] ?? '';

$month_days = ($current_month <= 6) ? 31 : (($current_month <= 11) ? 30 : 29);

list($gy, $gm, $gd) = jalali_to_gregorian($current_year, $current_month, 1);
$month_start = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);

list($gy, $gm, $gd) = jalali_to_gregorian($current_year, $current_month, $month_days);
$month_end = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);

$stmt = $pdo->query("SELECT id, first_name, last_name FROM users WHERE role = 'technician' ORDER BY first_name");
$technicians = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>گزارش حضور و غیاب</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link rel="stylesheet" href="https://unpkg.com/persian-datepicker@latest/dist/css/persian-datepicker.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;900&display=swap');

* {
  font-family: 'Vazirmatn', sans-serif;
}

body {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  min-height: 100vh;
  padding: 2rem;
}

.container {
  max-width: 1600px;
  margin: 0 auto;
}

.btn-back {
  position: fixed;
  top: 20px;
  right: 20px;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  padding: 0.75rem 1.5rem;
  border-radius: 12px;
  font-weight: 700;
  text-decoration: none;
  box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
  transition: all 0.3s ease;
  z-index: 1000;
}

.btn-back:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(102, 126, 234, 0.5);
}

.card {
  background: white;
  border-radius: 24px;
  padding: 2rem;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
  margin-bottom: 2rem;
}

.header {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  padding: 2rem;
  border-radius: 24px;
  margin-bottom: 2rem;
  box-shadow: 0 10px 30px rgba(102, 126, 234, 0.4);
}

.month-nav {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 2rem;
  margin: 2rem 0;
}

.month-nav button {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  border: none;
  padding: 0.75rem 1.5rem;
  border-radius: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.3s ease;
}

.month-nav button:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
}

.month-nav h2 {
  font-size: 1.75rem;
  font-weight: 900;
  color: #1e293b;
}

table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 1rem;
  font-size: 0.75rem;
}

th {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  padding: 0.5rem;
  text-align: center;
  font-weight: 700;
  border: 1px solid rgba(255, 255, 255, 0.2);
  font-size: 0.7rem;
}

td {
  padding: 0.4rem;
  text-align: center;
  border: 1px solid #e9ecef;
  font-size: 0.7rem;
  vertical-align: top;
}

tr:nth-child(even) {
  background: #f8f9fa;
}

tr:hover {
  background: #e9ecef;
}

.time-badge {
  background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
  color: white;
  padding: 0.15rem 0.4rem;
  border-radius: 6px;
  font-weight: 600;
  display: inline-block;
  font-size: 0.65rem;
}

.empty-badge {
  background: #dc3545;
  color: white;
  padding: 0.15rem 0.4rem;
  border-radius: 6px;
  font-weight: 600;
  display: inline-block;
  font-size: 0.65rem;
}

.btn-export {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  border: none;
  padding: 0.75rem 1.5rem;
  border-radius: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.3s ease;
  margin: 0.25rem;
  text-decoration: none;
  display: inline-block;
}

.btn-export:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 24px rgba(102, 126, 234, 0.4);
}

.filter-section {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 1rem;
  margin-bottom: 2rem;
}

select, .datepicker-input {
  width: 100%;
  padding: 0.75rem;
  border: 2px solid #e9ecef;
  border-radius: 12px;
  font-size: 1rem;
  transition: all 0.3s ease;
}

select:focus, .datepicker-input:focus {
  outline: none;
  border-color: #667eea;
  box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

@media print {
  body {
    background: white;
    padding: 0;
  }
  .no-print {
    display: none !important;
  }
  .card {
    box-shadow: none;
    border: 1px solid #ddd;
  }
  table {
    font-size: 0.65rem;
  }
  th, td {
    padding: 0.3rem;
  }
}

small {
  display: block;
  margin-top: 0.25rem;
  font-size: 0.6rem;
}
</style>
</head>
<body>
<a href="admin_dashboard.php" class="btn-back no-print">
  <i class="fas fa-arrow-right"></i> بازگشت به داشبورد
</a>

<div class="container">
  <div class="header no-print">
    <h1 style="font-size: 2rem; font-weight: 900; margin-bottom: 0.5rem;">
      📊 گزارش حضور و غیاب تکنسین‌ها
    </h1>
    <p style="font-size: 1.1rem; opacity: 0.9;">
      مشاهده و مدیریت سوابق حضور و غیاب
    </p>
  </div>

  <div class="card no-print">
    <h2 style="font-size: 1.5rem; font-weight: 700; margin-bottom: 1rem;">🔍 فیلترها</h2>
    <form method="GET">
      <div class="filter-section">
        <div>
          <label style="display: block; margin-bottom: 0.5rem; font-weight: 600;">📅 از تاریخ:</label>
          <input type="text" name="date_from_jalali" id="date-from-picker" class="datepicker-input" placeholder="انتخاب تاریخ..." value="<?= isset($_GET['date_from_jalali']) ? $_GET['date_from_jalali'] : '' ?>">
        </div>
        <div>
          <label style="display: block; margin-bottom: 0.5rem; font-weight: 600;">📅 تا تاریخ:</label>
          <input type="text" name="date_to_jalali" id="date-to-picker" class="datepicker-input" placeholder="انتخاب تاریخ..." value="<?= isset($_GET['date_to_jalali']) ? $_GET['date_to_jalali'] : '' ?>">
        </div>
        <div>
          <label style="display: block; margin-bottom: 0.5rem; font-weight: 600;">👤 تکنسین:</label>
          <select name="technician">
            <option value="">همه تکنسین‌ها</option>
            <?php foreach ($technicians as $tech): ?>
              <option value="<?= $tech['id'] ?>" <?= $filter_technician == $tech['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($tech['first_name'] . ' ' . $tech['last_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="display: flex; align-items: flex-end;">
          <button type="submit" class="btn-export" style="width: 100%;">
            🔍 اعمال فیلتر
          </button>
        </div>
      </div>
      <input type="hidden" name="month" value="<?= $current_month ?>">
      <input type="hidden" name="year" value="<?= $current_year ?>">
    </form>
  </div>

  <div class="card no-print">
    <h2 style="font-size: 1.5rem; font-weight: 700; margin-bottom: 1rem;">📥 خروجی گزارش</h2>
    <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
      <a href="export_attendance.php?format=pdf&month=<?= $current_month ?>&year=<?= $current_year ?>&<?= http_build_query($_GET) ?>" class="btn-export">
        📄 دانلود PDF
      </a>
      <a href="export_attendance.php?format=excel&month=<?= $current_month ?>&year=<?= $current_year ?>&<?= http_build_query($_GET) ?>" class="btn-export">
        📊 دانلود Excel
      </a>
      <button onclick="window.print()" class="btn-export">
        🖨️ چاپ
      </button>
    </div>
  </div>

  <div class="month-nav no-print">
    <a href="?month=<?= $current_month == 1 ? 12 : $current_month - 1 ?>&year=<?= $current_month == 1 ? $current_year - 1 : $current_year ?>&technician=<?= $filter_technician ?>">
      <button>
        <i class="fas fa-chevron-right"></i> ماه قبل
      </button>
    </a>
    
    <h2><?= $month_names[$current_month] ?> <?= $current_year ?></h2>
    
    <a href="?month=<?= $current_month == 12 ? 1 : $current_month + 1 ?>&year=<?= $current_month == 12 ? $current_year + 1 : $current_year ?>&technician=<?= $filter_technician ?>">
      <button>
        ماه بعد <i class="fas fa-chevron-left"></i>
      </button>
    </a>
  </div>

  <div class="card">
    <h2 style="font-size: 1.5rem; font-weight: 700; margin-bottom: 1rem;">
      📋 سوابق حضور - <?= $month_names[$current_month] ?> <?= $current_year ?>
    </h2>
    
    <div style="overflow-x: auto;">
      <table>
        <thead>
          <tr>
            <th style="width: 3%;">روز</th>
            <th style="width: 8%;">تاریخ</th>
            <th style="width: 10%;">تکنسین</th>
            <th style="width: 19.75%;">🌅 صبح</th>
            <th style="width: 19.75%;">🌞 ظهر</th>
            <th style="width: 19.75%;">🌆 بعدازظهر</th>
            <th style="width: 19.75%;">🌙 شب</th>
          </tr>
        </thead>
        <tbody>
        <?php
        for ($day = 1; $day <= $month_days; $day++):
            list($gy, $gm, $gd) = jalali_to_gregorian($current_year, $current_month, $day);
            $gregorian_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
            $persian_date = sprintf('%02d/%02d', $current_month, $day);
            
            $day_records = $attendance_by_date[$gregorian_date] ?? [];
            
            // ⭐ استفاده از تابع اصلاح شده
            $weekday = getJalaliWeekday($current_year, $current_month, $day);
            
            if (empty($day_records)):
        ?>
          <tr>
            <td><strong><?= $weekday ?></strong></td>
            <td><?= $persian_date ?></td>
            <td>-</td>
            <td><span class="empty-badge">ثبت نشده</span></td>
            <td><span class="empty-badge">ثبت نشده</span></td>
            <td><span class="empty-badge">ثبت نشده</span></td>
            <td><span class="empty-badge">ثبت نشده</span></td>
          </tr>
        <?php else: ?>
          <?php foreach ($day_records as $record): ?>
          <tr>
            <td><strong><?= $weekday ?></strong></td>
            <td><?= $persian_date ?></td>
            <td style="font-weight: 600;">
              <?= htmlspecialchars($record['first_name'] . ' ' . $record['last_name']) ?>
            </td>
            <td>
              <?php if ($record['shift_morning']): ?>
                <span class="time-badge"><?= substr($record['shift_morning'], 0, 5) ?></span>
                <?php if ($record['shift_morning_note']): ?>
                  <small style="color: #64748b;">📝 <?= htmlspecialchars($record['shift_morning_note']) ?></small>
                <?php endif; ?>
              <?php else: ?>
                <span class="empty-badge">ثبت نشده</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($record['shift_noon']): ?>
                <span class="time-badge"><?= substr($record['shift_noon'], 0, 5) ?></span>
                <?php if ($record['shift_noon_note']): ?>
                  <small style="color: #64748b;">📝 <?= htmlspecialchars($record['shift_noon_note']) ?></small>
                <?php endif; ?>
              <?php else: ?>
                <span class="empty-badge">ثبت نشده</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($record['shift_afternoon']): ?>
                <span class="time-badge"><?= substr($record['shift_afternoon'], 0, 5) ?></span>
                <?php if ($record['shift_afternoon_note']): ?>
                  <small style="color: #64748b;">📝 <?= htmlspecialchars($record['shift_afternoon_note']) ?></small>
                <?php endif; ?>
              <?php else: ?>
                <span class="empty-badge">ثبت نشده</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($record['shift_night']): ?>
                <span class="time-badge"><?= substr($record['shift_night'], 0, 5) ?></span>
                <?php if ($record['shift_night_note']): ?>
                  <small style="color: #64748b;">📝 <?= htmlspecialchars($record['shift_night_note']) ?></small>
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
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/persian-date@latest/dist/persian-date.min.js"></script>
<script src="https://unpkg.com/persian-datepicker@latest/dist/js/persian-datepicker.min.js"></script>
<script>
$(document).ready(function(){
  $('#date-from-picker, #date-to-picker').persianDatepicker({
    format: 'YYYY/MM/DD',
    initialValue: false,
    autoClose: true,
    calendar: {
      persian: {
        locale: 'fa'
      }
    }
  });
});
</script>
</body>
</html>