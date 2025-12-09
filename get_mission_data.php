<?php
// get_mission_data.php - برای بارگذاری اطلاعات ماموریت در حالت ویرایش
session_start();
require "config.php";

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    echo json_encode(['success' => false, 'error' => 'دسترسی غیرمجاز']);
    exit;
}

$mission_id = (int)($_GET['mission_id'] ?? 0);

if ($mission_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'شناسه ماموریت نامعتبر است']);
    exit;
}

try {
    // دریافت اطلاعات ماموریت
    $stmtMission = $pdo->prepare("SELECT * FROM missions WHERE id = ?");
    $stmtMission->execute([$mission_id]);
    $mission = $stmtMission->fetch(PDO::FETCH_ASSOC);
    
    if (!$mission) {
        echo json_encode(['success' => false, 'error' => 'ماموریت یافت نشد']);
        exit;
    }
    
    // دریافت آیتم‌های ماموریت
    $stmtItems = $pdo->prepare("SELECT * FROM mission_items WHERE mission_id = ? ORDER BY id");
    $stmtItems->execute([$mission_id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'mission' => $mission,
        'items' => $items
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'خطا در بارگذاری اطلاعات ماموریت: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}