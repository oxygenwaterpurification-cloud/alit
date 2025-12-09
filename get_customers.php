<?php
// get_customers.php - نسخه بهبود یافته با جستجوی دقیق‌تر
session_start();
require "config.php";

// بررسی دسترسی
if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$term = $_GET['term'] ?? '';
$term = trim($term);

if ($term === '') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([]);
    exit;
}

try {
    // جستجوی هوشمند با اولویت‌بندی نتایج
    $sql = "SELECT 
                c.id, 
                c.full_name as name,
                c.subscription_code, 
                c.mobile, 
                c.address,
                c.phone2,
                CASE 
                    WHEN c.subscription_code = :exact_term THEN 1
                    WHEN c.mobile = :exact_term THEN 2
                    WHEN c.full_name = :exact_term THEN 3
                    WHEN c.subscription_code LIKE :start_term THEN 4
                    WHEN c.mobile LIKE :start_term THEN 5
                    WHEN c.full_name LIKE :start_term THEN 6
                    ELSE 7
                END as relevance
            FROM customers c
            WHERE c.full_name LIKE :search_term 
               OR c.subscription_code LIKE :search_term 
               OR c.mobile LIKE :search_term 
               OR c.phone2 LIKE :search_term
               OR c.address LIKE :search_term
            ORDER BY relevance ASC, c.full_name ASC
            LIMIT 10";

    $stmt = $pdo->prepare($sql);
    $searchTerm = "%$term%";
    $startTerm = "$term%";
    
    $stmt->execute([
        'exact_term' => $term,
        'start_term' => $startTerm,
        'search_term' => $searchTerm
    ]);
    
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($customers, JSON_UNESCAPED_UNICODE);
    
} catch (PDOException $e) {
    http_response_code(500);
    error_log("Error in get_customers.php: " . $e->getMessage());
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Database error'], JSON_UNESCAPED_UNICODE);
}