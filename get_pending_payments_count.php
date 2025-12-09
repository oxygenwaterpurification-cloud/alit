<?php
// get_pending_payments_count.php
session_start();
require "config.php";

header('Content-Type: application/json');

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "technician") {
    echo json_encode(['count' => 0]);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM missions WHERE technician_id = ? AND status = 'awaiting_payment'");
    $stmt->execute([$_SESSION["user_id"]]);
    $count = $stmt->fetchColumn();
    
    echo json_encode(['count' => (int)$count]);
} catch (Exception $e) {
    echo json_encode(['count' => 0]);
}
?>