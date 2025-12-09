<?php
// get_group_items.php
require "config.php";

header('Content-Type: application/json');

$group_id = (int)($_GET['group_id'] ?? 0);
if ($group_id <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("SELECT name, price, category FROM mission_group_items WHERE group_id = ? ORDER BY id");
$stmt->execute([$group_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($items);