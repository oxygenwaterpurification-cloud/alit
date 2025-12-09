<?php
session_start();
require "config.php";
require "jdf.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "technician") {
    header("Location: login.php");
    exit;
}

$technician_id = $_SESSION["user_id"];
$today = date('Y-m-d');
$current_time = date('H:i:s');

$current_month_start = date('Y-m-01');
$current_month_end = date('Y-m-t');

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM leave_requests 
    WHERE technician_id = ? 
    AND leave_date BETWEEN ? AND ? 
    AND status = 'approved'
");
$stmt->execute([$technician_id, $current_month_start, $current_month_end]);
$used_leaves = $stmt->fetchColumn();
$remaining_leaves = 2 - $used_leaves;

$stmt = $pdo->prepare("
    SELECT * FROM attendance_records 
    WHERE technician_id = ? AND attendance_date = ?
");
$stmt->execute([$technician_id, $today]);
$today_record = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'record_shift') {
        $shift_type = $_POST['shift_type'];
        $time = $_POST['time'] === 'now' ? $current_time : $_POST['time'];
        $note = trim($_POST['note'] ?? '');
        
        if (!$today_record) {
            $stmt = $pdo->prepare("
                INSERT INTO attendance_records 
                (technician_id, attendance_date, shift_{$shift_type}, shift_{$shift_type}_note) 
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$technician_id, $today, $time, $note]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE attendance_records 
                SET shift_{$shift_type} = ?, shift_{$shift_type}_note = ? 
                WHERE technician_id = ? AND attendance_date = ?
            ");
            $stmt->execute([$time, $note, $technician_id, $today]);
        }
        
        $_SESSION['success'] = "حضور با موفقیت ثبت شد";
        header("Location: technician_attendance.php");
        exit;
    }
    
    if ($action === 'request_leave') {
        $leave_date_jalali = $_POST['leave_date_jalali'];
        $reason = trim($_POST['reason']);
        
        list($jy, $jm, $jd) = explode('/', $leave_date_jalali);
        list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
        $leave_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
        
        $stmt = $pdo->prepare("
            INSERT INTO leave_requests 
            (technician_id, leave_date, reason) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$technician_id, $leave_date, $reason]);
        
        $_SESSION['success'] = "درخواست مرخصی ارسال شد";
        header("Location: technician_attendance.php");
        exit;
    }
    
    if ($action === 'request_forgotten') {
        $request_date_jalali = $_POST['request_date_jalali'];
        $shift_type = $_POST['shift_type'];
        $requested_time = $_POST['requested_time'];
        $reason = trim($_POST['reason']);
        
        list($jy, $jm, $jd) = explode('/', $request_date_jalali);
        list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
        $request_date = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
        
        $stmt = $pdo->prepare("
            INSERT INTO forgotten_attendance_requests 
            (technician_id, request_date, shift_type, requested_time, reason) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$technician_id, $request_date, $shift_type, $requested_time, $reason]);
        
        $_SESSION['success'] = "درخواست ثبت فراموش شده ارسال شد";
        header("Location: technician_attendance.php");
        exit;
    }
}

$persian_today = jdate('Y/m/d');
$persian_month = jdate('F');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ثبت حضور و غیاب</title>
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
  max-width: 1200px;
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

.shift-card {
  background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
  border-radius: 16px;
  padding: 1.5rem;
  margin-bottom: 1.5rem;
  border: 2px solid transparent;
  transition: all 0.3s ease;
}

.shift-card:hover {
  border-color: #667eea;
  box-shadow: 0 8px 24px rgba(102, 126, 234, 0.2);
  transform: translateY(-4px);
}

.shift-card.completed {
  background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
  border-color: #28a745;
}

.time-btn {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  border: none;
  padding: 0.75rem 1.5rem;
  border-radius: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s ease;
  margin: 0.25rem;
}

.time-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
}

.time-btn.now {
  background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}

.time-btn.selected {
  background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
  box-shadow: 0 6px 20px rgba(79, 172, 254, 0.4);
}

.leave-badge {
  display: inline-block;
  background: linear-gradient(135deg, #ff6b6b 0%, #ee5a52 100%);
  color: white;
  padding: 0.5rem 1.5rem;
  border-radius: 20px;
  font-weight: 700;
  font-size: 1.1rem;
  box-shadow: 0 4px 12px rgba(255, 107, 107, 0.4);
}

.btn-primary {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  border: none;
  padding: 1rem 2rem;
  border-radius: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.3s ease;
  width: 100%;
  margin-top: 1rem;
}

.btn-primary:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 24px rgba(102, 126, 234, 0.4);
}

.btn-secondary {
  background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
  color: white;
  border: none;
  padding: 1rem 2rem;
  border-radius: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.3s ease;
  width: 100%;
  margin-top: 1rem;
}

.btn-secondary:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 24px rgba(240, 147, 251, 0.4);
}

textarea, input[type="time"], select {
  width: 100%;
  padding: 0.75rem;
  border: 2px solid #e9ecef;
  border-radius: 12px;
  font-size: 1rem;
  transition: all 0.3s ease;
  margin-top: 0.5rem;
}

.datepicker-input {
  width: 100%;
  padding: 0.75rem;
  border: 2px solid #e9ecef;
  border-radius: 12px;
  font-size: 1rem;
  transition: all 0.3s ease;
  margin-top: 0.5rem;
  background: white;
  cursor: pointer;
}

textarea:focus, input:focus, select:focus, .datepicker-input:focus {
  outline: none;
  border-color: #667eea;
  box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.alert {
  padding: 1rem 1.5rem;
  border-radius: 12px;
  margin-bottom: 1.5rem;
  font-weight: 600;
}

.alert-success {
  background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
  color: #155724;
  border: 2px solid #28a745;
}

.modal {
  display: none;
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(0, 0, 0, 0.7);
  backdrop-filter: blur(5px);
  z-index: 1000;
  align-items: center;
  justify-content: center;
}

.modal.active {
  display: flex;
}

.modal-content {
  background: white;
  border-radius: 24px;
  padding: 2rem;
  max-width: 500px;
  width: 90%;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
}

.close-modal {
  float: left;
  font-size: 2rem;
  font-weight: 700;
  color: #666;
  cursor: pointer;
  transition: color 0.3s ease;
}

.close-modal:hover {
  color: #000;
}

h2 {
  font-size: 1.75rem;
  font-weight: 900;
  margin-bottom: 1rem;
  color: #1e293b;
}

h3 {
  font-size: 1.25rem;
  font-weight: 700;
  margin-bottom: 1rem;
  color: #334155;
}

label {
  display: block;
  font-weight: 600;
  color: #475569;
  margin-bottom: 0.5rem;
  margin-top: 1rem;
}

.recorded-time {
  background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
  color: white;
  padding: 0.5rem 1rem;
  border-radius: 8px;
  font-weight: 700;
  display: inline-block;
  margin-top: 0.5rem;
}

.note-preset {
  display: inline-block;
  background: #f8f9fa;
  border: 2px solid #e9ecef;
  padding: 0.5rem 1rem;
  border-radius: 8px;
  margin: 0.25rem;
  cursor: pointer;
  transition: all 0.3s ease;
  font-weight: 600;
}

.note-preset:hover {
  background: #667eea;
  color: white;
  border-color: #667eea;
}

.note-preset.selected {
  background: #667eea;
  color: white;
  border-color: #667eea;
}
</style>
</head>
<body>
<a href="technician_dashboard.php" class="btn-back">
  <i class="fas fa-arrow-right"></i> بازگشت به داشبورد
</a>

<div class="container">
  <div class="header">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
      <div>
        <h1 style="font-size: 2rem; font-weight: 900; margin-bottom: 0.5rem;">
          🕐 سیستم حضور و غیاب
        </h1>
        <p style="font-size: 1.1rem; opacity: 0.9;">
          سلام <?= htmlspecialchars($_SESSION["first_name"]) ?> - امروز <?= $persian_today ?>
        </p>
      </div>
      <div>
        <span class="leave-badge">
          🌴 مرخصی باقیمانده: <?= $remaining_leaves ?> روز
        </span>
      </div>
    </div>
  </div>

  <?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success">
      ✅ <?= $_SESSION['success'] ?>
    </div>
    <?php unset($_SESSION['success']); ?>
  <?php endif; ?>

  <div class="card">
    <h2>📋 ثبت حضور امروز</h2>
    
    <div class="shift-card <?= !empty($today_record['shift_morning']) ? 'completed' : '' ?>">
      <h3>🌅 شیفت صبح (8:00 - 9:30)</h3>
      <?php if (!empty($today_record['shift_morning'])): ?>
        <div class="recorded-time">
          ✓ ثبت شده: <?= substr($today_record['shift_morning'], 0, 5) ?>
        </div>
        <?php if (!empty($today_record['shift_morning_note'])): ?>
          <p style="margin-top: 0.5rem; color: #64748b;">
            📝 توضیحات: <?= htmlspecialchars($today_record['shift_morning_note']) ?>
          </p>
        <?php endif; ?>
      <?php else: ?>
        <form method="POST" id="form-morning">
          <input type="hidden" name="action" value="record_shift">
          <input type="hidden" name="shift_type" value="morning">
          <input type="hidden" name="time" id="time-morning" value="">
          
          <div style="margin: 1rem 0;">
            <button type="button" class="time-btn" onclick="selectTime('morning', '08:00')">08:00</button>
            <button type="button" class="time-btn" onclick="selectTime('morning', '08:30')">08:30</button>
            <button type="button" class="time-btn" onclick="selectTime('morning', '09:00')">09:00</button>
            <button type="button" class="time-btn" onclick="selectTime('morning', '09:30')">09:30</button>
            <button type="button" class="time-btn now" onclick="selectTime('morning', 'now')">⏰ الان</button>
          </div>
          
          <label>📝 توضیحات (اختیاری):</label>
          <div style="margin: 0.5rem 0;">
            <span class="note-preset" onclick="selectNote('morning', 'مغازه')">مغازه</span>
            <span class="note-preset" onclick="selectNote('morning', 'بیرون مغازه')">بیرون مغازه</span>
          </div>
          <textarea name="note" id="note-morning" rows="2" placeholder="در صورت نیاز توضیحات خود را بنویسید..."></textarea>
          
          <button type="submit" class="btn-primary">✅ ثبت شیفت صبح</button>
        </form>
      <?php endif; ?>
    </div>

    <div class="shift-card <?= !empty($today_record['shift_noon']) ? 'completed' : '' ?>">
      <h3>🌞 شیفت ظهر (12:30 - 14:00)</h3>
      <?php if (!empty($today_record['shift_noon'])): ?>
        <div class="recorded-time">
          ✓ ثبت شده: <?= substr($today_record['shift_noon'], 0, 5) ?>
        </div>
        <?php if (!empty($today_record['shift_noon_note'])): ?>
          <p style="margin-top: 0.5rem; color: #64748b;">
            📝 توضیحات: <?= htmlspecialchars($today_record['shift_noon_note']) ?>
          </p>
        <?php endif; ?>
      <?php else: ?>
        <form method="POST" id="form-noon">
          <input type="hidden" name="action" value="record_shift">
          <input type="hidden" name="shift_type" value="noon">
          <input type="hidden" name="time" id="time-noon" value="">
          
          <div style="margin: 1rem 0;">
            <button type="button" class="time-btn" onclick="selectTime('noon', '12:30')">12:30</button>
            <button type="button" class="time-btn" onclick="selectTime('noon', '13:00')">13:00</button>
            <button type="button" class="time-btn" onclick="selectTime('noon', '13:30')">13:30</button>
            <button type="button" class="time-btn" onclick="selectTime('noon', '14:00')">14:00</button>
            <button type="button" class="time-btn now" onclick="selectTime('noon', 'now')">⏰ الان</button>
          </div>
          
          <label>📝 توضیحات (اختیاری):</label>
          <div style="margin: 0.5rem 0;">
            <span class="note-preset" onclick="selectNote('noon', 'مغازه')">مغازه</span>
            <span class="note-preset" onclick="selectNote('noon', 'بیرون مغازه')">بیرون مغازه</span>
          </div>
          <textarea name="note" id="note-noon" rows="2" placeholder="در صورت نیاز توضیحات خود را بنویسید..."></textarea>
          
          <button type="submit" class="btn-primary">✅ ثبت شیفت ظهر</button>
        </form>
      <?php endif; ?>
    </div>

    <div class="shift-card <?= !empty($today_record['shift_afternoon']) ? 'completed' : '' ?>">
      <h3>🌆 شیفت بعدازظهر (16:00 - 17:00)</h3>
      <?php if (!empty($today_record['shift_afternoon'])): ?>
        <div class="recorded-time">
          ✓ ثبت شده: <?= substr($today_record['shift_afternoon'], 0, 5) ?>
        </div>
        <?php if (!empty($today_record['shift_afternoon_note'])): ?>
          <p style="margin-top: 0.5rem; color: #64748b;">
            📝 توضیحات: <?= htmlspecialchars($today_record['shift_afternoon_note']) ?>
          </p>
        <?php endif; ?>
      <?php else: ?>
        <form method="POST" id="form-afternoon">
          <input type="hidden" name="action" value="record_shift">
          <input type="hidden" name="shift_type" value="afternoon">
          <input type="hidden" name="time" id="time-afternoon" value="">
          
          <div style="margin: 1rem 0;">
            <button type="button" class="time-btn" onclick="selectTime('afternoon', '16:00')">16:00</button>
            <button type="button" class="time-btn" onclick="selectTime('afternoon', '16:30')">16:30</button>
            <button type="button" class="time-btn" onclick="selectTime('afternoon', '17:00')">17:00</button>
            <button type="button" class="time-btn now" onclick="selectTime('afternoon', 'now')">⏰ الان</button>
          </div>
          
          <label>📝 توضیحات (اختیاری):</label>
          <div style="margin: 0.5rem 0;">
            <span class="note-preset" onclick="selectNote('afternoon', 'مغازه')">مغازه</span>
            <span class="note-preset" onclick="selectNote('afternoon', 'بیرون مغازه')">بیرون مغازه</span>
          </div>
          <textarea name="note" id="note-afternoon" rows="2" placeholder="در صورت نیاز توضیحات خود را بنویسید..."></textarea>
          
          <button type="submit" class="btn-primary">✅ ثبت شیفت بعدازظهر</button>
        </form>
      <?php endif; ?>
    </div>

    <div class="shift-card <?= !empty($today_record['shift_night']) ? 'completed' : '' ?>">
      <h3>🌙 شیفت شب (20:00 - 21:00)</h3>
      <?php if (!empty($today_record['shift_night'])): ?>
        <div class="recorded-time">
          ✓ ثبت شده: <?= substr($today_record['shift_night'], 0, 5) ?>
        </div>
        <?php if (!empty($today_record['shift_night_note'])): ?>
          <p style="margin-top: 0.5rem; color: #64748b;">
            📝 توضیحات: <?= htmlspecialchars($today_record['shift_night_note']) ?>
          </p>
        <?php endif; ?>
      <?php else: ?>
        <form method="POST" id="form-night">
          <input type="hidden" name="action" value="record_shift">
          <input type="hidden" name="shift_type" value="night">
          <input type="hidden" name="time" id="time-night" value="">
          
          <div style="margin: 1rem 0;">
            <button type="button" class="time-btn" onclick="selectTime('night', '20:00')">20:00</button>
            <button type="button" class="time-btn" onclick="selectTime('night', '20:30')">20:30</button>
            <button type="button" class="time-btn" onclick="selectTime('night', '21:00')">21:00</button>
            <button type="button" class="time-btn now" onclick="selectTime('night', 'now')">⏰ الان</button>
          </div>
          
          <label>📝 توضیحات (اختیاری):</label>
          <div style="margin: 0.5rem 0;">
            <span class="note-preset" onclick="selectNote('night', 'مغازه')">مغازه</span>
            <span class="note-preset" onclick="selectNote('night', 'بیرون مغازه')">بیرون مغازه</span>
          </div>
          <textarea name="note" id="note-night" rows="2" placeholder="در صورت نیاز توضیحات خود را بنویسید..."></textarea>
          
          <button type="submit" class="btn-primary">✅ ثبت شیفت شب</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
    <button class="btn-secondary" onclick="openModal('leaveModal')">
      🌴 درخواست مرخصی
    </button>
    <button class="btn-secondary" onclick="openModal('forgottenModal')">
      ⏰ ثبت فراموش شده
    </button>
  </div>
</div>

<div id="leaveModal" class="modal">
  <div class="modal-content">
    <span class="close-modal" onclick="closeModal('leaveModal')">&times;</span>
    <h2>🌴 درخواست مرخصی</h2>
    <form method="POST">
      <input type="hidden" name="action" value="request_leave">
      
      <label>📅 تاریخ مرخصی:</label>
      <input type="text" name="leave_date_jalali" id="leave-datepicker" class="datepicker-input" placeholder="انتخاب تاریخ..." required>
      
      <label>📝 دلیل مرخصی:</label>
      <textarea name="reason" rows="4" placeholder="لطفا دلیل مرخصی خود را بنویسید..." required></textarea>
      
      <button type="submit" class="btn-primary">📤 ارسال درخواست</button>
    </form>
  </div>
</div>

<div id="forgottenModal" class="modal">
  <div class="modal-content">
    <span class="close-modal" onclick="closeModal('forgottenModal')">&times;</span>
    <h2>⏰ ثبت حضور فراموش شده</h2>
    <form method="POST">
      <input type="hidden" name="action" value="request_forgotten">
      
      <label>📅 تاریخ:</label>
      <input type="text" name="request_date_jalali" id="forgotten-datepicker" class="datepicker-input" placeholder="انتخاب تاریخ..." required>
      
      <label>🕐 شیفت:</label>
      <select name="shift_type" required>
        <option value="">انتخاب کنید...</option>
        <option value="morning">🌅 صبح</option>
        <option value="noon">🌞 ظهر</option>
        <option value="afternoon">🌆 بعدازظهر</option>
        <option value="night">🌙 شب</option>
      </select>
      
      <label>⏰ ساعت:</label>
      <input type="time" name="requested_time" required>
      
      <label>📝 دلیل فراموشی:</label>
      <textarea name="reason" rows="4" placeholder="لطفا دلیل فراموش کردن ثبت حضور را توضیح دهید..." required></textarea>
      
      <button type="submit" class="btn-primary">📤 ارسال درخواست</button>
    </form>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/persian-date@latest/dist/persian-date.min.js"></script>
<script src="https://unpkg.com/persian-datepicker@latest/dist/js/persian-datepicker.min.js"></script>
<script>
$(document).ready(function(){
  $('#leave-datepicker, #forgotten-datepicker').persianDatepicker({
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

function selectTime(shift, time) {
  const allButtons = document.querySelectorAll(`#form-${shift} .time-btn`);
  allButtons.forEach(btn => btn.classList.remove('selected'));
  event.target.classList.add('selected');
  document.getElementById(`time-${shift}`).value = time;
}

function selectNote(shift, text) {
  const textarea = document.getElementById(`note-${shift}`);
  const presets = document.querySelectorAll(`#form-${shift} .note-preset`);
  
  presets.forEach(preset => preset.classList.remove('selected'));
  event.target.classList.add('selected');
  
  if (textarea.value) {
    textarea.value += ', ' + text;
  } else {
    textarea.value = text;
  }
}

function openModal(modalId) {
  document.getElementById(modalId).classList.add('active');
}

function closeModal(modalId) {
  document.getElementById(modalId).classList.remove('active');
}

window.onclick = function(event) {
  if (event.target.classList.contains('modal')) {
    event.target.classList.remove('active');
  }
}

document.querySelectorAll('form').forEach(form => {
  form.addEventListener('submit', function(e) {
    const timeInput = this.querySelector('input[name="time"]');
    if (timeInput && !timeInput.value) {
      e.preventDefault();
      alert('⚠️ لطفا یکی از ساعات پیشنهادی را انتخاب کنید یا روی "الان" کلیک کنید');
      return false;
    }
  });
});
</script>
</body>
</html>