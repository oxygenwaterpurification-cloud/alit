<?php
session_start();
require "config.php";
require "jdf.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $request_id = $_POST['request_id'];
    $request_type = $_POST['request_type'];
    $admin_note = trim($_POST['admin_note'] ?? '');
    
    if ($request_type === 'forgotten') {
        if ($action === 'approve') {
            $stmt = $pdo->prepare("SELECT * FROM forgotten_attendance_requests WHERE id = ?");
            $stmt->execute([$request_id]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($request) {
                $shift_type = $request['shift_type'];
                $stmt = $pdo->prepare("
                    INSERT INTO attendance_records 
                    (technician_id, attendance_date, shift_{$shift_type}, shift_{$shift_type}_note) 
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    shift_{$shift_type} = VALUES(shift_{$shift_type}),
                    shift_{$shift_type}_note = VALUES(shift_{$shift_type}_note)
                ");
                $stmt->execute([
                    $request['technician_id'],
                    $request['request_date'],
                    $request['requested_time'],
                    'ثبت شده توسط مدیر - ' . $request['reason']
                ]);
                
                $stmt = $pdo->prepare("
                    UPDATE forgotten_attendance_requests 
                    SET status = 'approved', approved_by = ?, approved_at = NOW(), admin_note = ?
                    WHERE id = ?
                ");
                $stmt->execute([$_SESSION['user_id'], $admin_note, $request_id]);
                
                $_SESSION['success'] = "درخواست با موفقیت تایید و ثبت شد";
            }
        } elseif ($action === 'reject') {
            $stmt = $pdo->prepare("
                UPDATE forgotten_attendance_requests 
                SET status = 'rejected', approved_by = ?, approved_at = NOW(), admin_note = ?
                WHERE id = ?
            ");
            $stmt->execute([$_SESSION['user_id'], $admin_note, $request_id]);
            
            $_SESSION['success'] = "درخواست رد شد";
        }
    } elseif ($request_type === 'leave') {
        if ($action === 'approve') {
            $stmt = $pdo->prepare("
                UPDATE leave_requests 
                SET status = 'approved', approved_by = ?, approved_at = NOW(), admin_note = ?
                WHERE id = ?
            ");
            $stmt->execute([$_SESSION['user_id'], $admin_note, $request_id]);
            
            $_SESSION['success'] = "مرخصی تایید شد";
        } elseif ($action === 'reject') {
            $stmt = $pdo->prepare("
                UPDATE leave_requests 
                SET status = 'rejected', approved_by = ?, approved_at = NOW(), admin_note = ?
                WHERE id = ?
            ");
            $stmt->execute([$_SESSION['user_id'], $admin_note, $request_id]);
            
            $_SESSION['success'] = "مرخصی رد شد";
        }
    }
    
    header("Location: admin_attendance_approvals.php");
    exit;
}

$stmt = $pdo->query("
    SELECT 
        far.*,
        u.first_name,
        u.last_name,
        'forgotten' as request_type
    FROM forgotten_attendance_requests far
    JOIN users u ON far.technician_id = u.id
    WHERE far.status = 'pending'
    
    UNION ALL
    
    SELECT 
        lr.id,
        lr.technician_id,
        lr.leave_date as request_date,
        NULL as shift_type,
        NULL as requested_time,
        lr.reason,
        lr.status,
        lr.admin_note,
        lr.created_at,
        lr.approved_at,
        lr.approved_by,
        u.first_name,
        u.last_name,
        'leave' as request_type
    FROM leave_requests lr
    JOIN users u ON lr.technician_id = u.id
    WHERE lr.status = 'pending'
    
    ORDER BY created_at DESC
");
$pending_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("
    SELECT 
        far.*,
        u.first_name,
        u.last_name,
        a.first_name as admin_first_name,
        a.last_name as admin_last_name,
        'forgotten' as request_type
    FROM forgotten_attendance_requests far
    JOIN users u ON far.technician_id = u.id
    LEFT JOIN users a ON far.approved_by = a.id
    WHERE far.status IN ('approved', 'rejected')
    
    UNION ALL
    
    SELECT 
        lr.id,
        lr.technician_id,
        lr.leave_date as request_date,
        NULL as shift_type,
        NULL as requested_time,
        lr.reason,
        lr.status,
        lr.admin_note,
        lr.created_at,
        lr.approved_at,
        lr.approved_by,
        u.first_name,
        u.last_name,
        a.first_name as admin_first_name,
        a.last_name as admin_last_name,
        'leave' as request_type
    FROM leave_requests lr
    JOIN users u ON lr.technician_id = u.id
    LEFT JOIN users a ON lr.approved_by = a.id
    WHERE lr.status IN ('approved', 'rejected')
    
    ORDER BY approved_at DESC
    LIMIT 50
");
$processed_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>تایید درخواست‌ها</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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
  max-width: 1400px;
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

.request-card {
  background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
  border-radius: 16px;
  padding: 1.5rem;
  margin-bottom: 1.5rem;
  border: 2px solid #dee2e6;
  transition: all 0.3s ease;
}

.request-card:hover {
  transform: translateY(-4px);
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
}

.request-card.forgotten {
  border-color: #ffc107;
}

.request-card.leave {
  border-color: #17a2b8;
}

.btn {
  border: none;
  padding: 0.75rem 1.5rem;
  border-radius: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.3s ease;
  margin: 0.25rem;
}

.btn-approve {
  background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
  color: white;
}

.btn-approve:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(40, 167, 69, 0.4);
}

.btn-reject {
  background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
  color: white;
}

.btn-reject:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(220, 53, 69, 0.4);
}

.badge {
  display: inline-block;
  padding: 0.25rem 0.75rem;
  border-radius: 8px;
  font-weight: 600;
  font-size: 0.875rem;
}

.badge-pending {
  background: #ffc107;
  color: #000;
}

.badge-approved {
  background: #28a745;
  color: white;
}

.badge-rejected {
  background: #dc3545;
  color: white;
}

.badge-forgotten {
  background: #ffc107;
  color: #000;
}

.badge-leave {
  background: #17a2b8;
  color: white;
}

textarea {
  width: 100%;
  padding: 0.75rem;
  border: 2px solid #e9ecef;
  border-radius: 12px;
  font-size: 1rem;
  transition: all 0.3s ease;
  margin-top: 0.5rem;
}

textarea:focus {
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
</style>
</head>
<body>
<a href="admin_dashboard.php" class="btn-back">
  <i class="fas fa-arrow-right"></i> بازگشت به داشبورد
</a>

<div class="container">
  <div class="header">
    <h1 style="font-size: 2rem; font-weight: 900; margin-bottom: 0.5rem;">
      ✅ تایید و رد درخواست‌ها
    </h1>
    <p style="font-size: 1.1rem; opacity: 0.9;">
      مدیریت درخواست‌های ثبت فراموش شده و مرخصی
    </p>
  </div>

  <?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success">
      ✅ <?= $_SESSION['success'] ?>
    </div>
    <?php unset($_SESSION['success']); ?>
  <?php endif; ?>

  <div class="card">
    <h2 style="font-size: 1.75rem; font-weight: 900; margin-bottom: 1.5rem;">
      ⏳ درخواست‌های در انتظار (<?= count($pending_requests) ?>)
    </h2>
    
    <?php if (empty($pending_requests)): ?>
      <p style="text-align: center; padding: 2rem; color: #64748b;">
        ✨ هیچ درخواست در انتظاری وجود ندارد
      </p>
    <?php else: ?>
      <?php foreach ($pending_requests as $request): 
        $persian_date = jdate('Y/m/d', strtotime($request['request_date']));
        $persian_created = jdate('Y/m/d H:i', strtotime($request['created_at']));
      ?>
        <div class="request-card <?= $request['request_type'] ?>">
          <div style="display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: 1rem;">
            <div style="flex: 1;">
              <div style="margin-bottom: 1rem;">
                <span class="badge badge-<?= $request['request_type'] ?>">
                  <?= $request['request_type'] === 'forgotten' ? '⏰ ثبت فراموش شده' : '🌴 مرخصی' ?>
                </span>
                <span class="badge badge-pending">در انتظار</span>
              </div>
              
              <h3 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 0.5rem;">
                👤 <?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?>
              </h3>
              
              <p style="color: #64748b; margin-bottom: 0.5rem;">
                📅 تاریخ درخواست: <?= $persian_date ?>
              </p>
              
              <?php if ($request['request_type'] === 'forgotten'): ?>
                <p style="color: #64748b; margin-bottom: 0.5rem;">
                  🕐 شیفت: 
                  <?php
                  $shift_names = [
                    'morning' => '🌅 صبح',
                    'noon' => '🌞 ظهر',
                    'afternoon' => '🌆 بعدازظهر',
                    'night' => '🌙 شب'
                  ];
                  echo $shift_names[$request['shift_type']];
                  ?>
                </p>
                <p style="color: #64748b; margin-bottom: 0.5rem;">
                  ⏰ ساعت درخواستی: <?= substr($request['requested_time'], 0, 5) ?>
                </p>
              <?php endif; ?>
              
              <p style="margin-top: 1rem; padding: 1rem; background: white; border-radius: 8px;">
                <strong>📝 دلیل:</strong><br>
                <?= nl2br(htmlspecialchars($request['reason'])) ?>
              </p>
              
              <p style="color: #94a3b8; font-size: 0.875rem; margin-top: 0.5rem;">
                🕐 ثبت شده در: <?= $persian_created ?>
              </p>
            </div>
            
            <div style="display: flex; flex-direction: column; gap: 0.5rem;">
              <button class="btn btn-approve" onclick="openApprovalModal(<?= $request['id'] ?>, '<?= $request['request_type'] ?>', 'approve')">
                ✅ تایید
              </button>
              <button class="btn btn-reject" onclick="openApprovalModal(<?= $request['id'] ?>, '<?= $request['request_type'] ?>', 'reject')">
                ❌ رد
              </button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 style="font-size: 1.75rem; font-weight: 900; margin-bottom: 1.5rem;">
      📋 سوابق بررسی شده (50 مورد اخیر)
    </h2>
    
    <?php if (empty($processed_requests)): ?>
      <p style="text-align: center; padding: 2rem; color: #64748b;">
        ℹ️ هنوز هیچ درخواستی بررسی نشده است
      </p>
    <?php else: ?>
      <?php foreach ($processed_requests as $request): 
        $persian_date = jdate('Y/m/d', strtotime($request['request_date']));
        $persian_approved = jdate('Y/m/d H:i', strtotime($request['approved_at']));
      ?>
        <div class="request-card" style="opacity: 0.8;">
          <div style="margin-bottom: 1rem;">
            <span class="badge badge-<?= $request['request_type'] ?>">
              <?= $request['request_type'] === 'forgotten' ? '⏰ ثبت فراموش شده' : '🌴 مرخصی' ?>
            </span>
            <span class="badge badge-<?= $request['status'] ?>">
              <?= $request['status'] === 'approved' ? '✅ تایید شده' : '❌ رد شده' ?>
            </span>
          </div>
          
          <h3 style="font-size: 1.1rem; font-weight: 700; margin-bottom: 0.5rem;">
            👤 <?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?>
          </h3>
          
          <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 0.25rem;">
            📅 تاریخ: <?= $persian_date ?>
            <?php if ($request['request_type'] === 'forgotten'): ?>
              | 🕐 <?= substr($request['requested_time'], 0, 5) ?>
            <?php endif; ?>
          </p>
          
          <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 0.25rem;">
            👨‍💼 بررسی شده توسط: <?= htmlspecialchars($request['admin_first_name'] . ' ' . $request['admin_last_name']) ?>
          </p>
          
          <p style="color: #64748b; font-size: 0.9rem;">
            🕐 در تاریخ: <?= $persian_approved ?>
          </p>
          
          <?php if (!empty($request['admin_note'])): ?>
            <p style="margin-top: 0.5rem; padding: 0.75rem; background: white; border-radius: 8px; font-size: 0.9rem;">
              <strong>💬 توضیحات مدیر:</strong><br>
              <?= nl2br(htmlspecialchars($request['admin_note'])) ?>
            </p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<div id="approvalModal" class="modal">
  <div class="modal-content">
    <span class="close-modal" onclick="closeModal()">&times;</span>
    <h2 id="modalTitle" style="font-size: 1.5rem; font-weight: 700; margin-bottom: 1rem;">تایید درخواست</h2>
    <form method="POST" id="approvalForm">
      <input type="hidden" name="action" id="modal-action">
      <input type="hidden" name="request_id" id="modal-request-id">
      <input type="hidden" name="request_type" id="modal-request-type">
      
      <label style="display: block; font-weight: 600; margin-bottom: 0.5rem;">💬 توضیحات (اختیاری):</label>
      <textarea name="admin_note" rows="4" placeholder="در صورت نیاز توضیحات خود را بنویسید..."></textarea>
      
      <button type="submit" class="btn" id="modal-submit-btn" style="width: 100%; margin-top: 1rem;">
        ارسال
      </button>
    </form>
  </div>
</div>

<script>
function openApprovalModal(requestId, requestType, action) {
  document.getElementById('modal-action').value = action;
  document.getElementById('modal-request-id').value = requestId;
  document.getElementById('modal-request-type').value = requestType;
  
  const modal = document.getElementById('approvalModal');
  const title = document.getElementById('modalTitle');
  const submitBtn = document.getElementById('modal-submit-btn');
  
  if (action === 'approve') {
    title.textContent = '✅ تایید درخواست';
    submitBtn.className = 'btn btn-approve';
    submitBtn.textContent = '✅ تایید نهایی';
  } else {
    title.textContent = '❌ رد درخواست';
    submitBtn.className = 'btn btn-reject';
    submitBtn.textContent = '❌ رد نهایی';
  }
  
  modal.classList.add('active');
}

function closeModal() {
  document.getElementById('approvalModal').classList.remove('active');
  document.getElementById('approvalForm').reset();
}

window.onclick = function(event) {
  const modal = document.getElementById('approvalModal');
  if (event.target === modal) {
    closeModal();
  }
}
</script>
</body>
</html>