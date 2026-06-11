<?php
header('Content-Type: application/json');
$host = 'localhost'; $db = 'queue_system'; $user = 'root'; $pass = ''; $charset = 'utf8mb4';
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// 1. ავტომატურად გადავიყვანოთ ოფლაინში ის მაგიდები, რომლებმაც პინგი 5 წამზე მეტია გამოტოვეს
$pdo->query("UPDATE operator_status SET status = 'inactive' WHERE last_ping < NOW() - INTERVAL 5 SECOND AND status != 'inactive'");

// 2. წავიკითხოთ ოპერატორების სტატუსები
$statuses = $pdo->query("SELECT desk_id, status FROM operator_status")->fetchAll(PDO::FETCH_KEY_PAIR);

// 3. წავიკითხოთ თითოეული მაგიდის მიმდინარე აქტიური ბილეთი
$desks_data = [];
for ($i = 1; $i <= 3; $i++) {
    $stmt = $pdo->prepare("SELECT ticket_number FROM tickets WHERE desk_id = ? AND status = 'serving' LIMIT 1");
    $stmt->execute([$i]);
    $t_num = $stmt->fetchColumn();
    
    $desks_data[$i] = [
        'status' => isset($statuses[$i]) ? $statuses[$i] : 'inactive',
        'current_ticket' => $t_num ? str_pad($t_num, 3, '0', STR_PAD_LEFT) : '000'
    ];
}

// 4. წავიკითხოთ გლობალურად ბოლო გამოძახებული აქტიური ნომერი მთავარი ეკრანისთვის
$main_stmt = $pdo->query("SELECT ticket_number, desk_id FROM tickets WHERE status = 'serving' ORDER BY called_at DESC LIMIT 1");
$main_serving = $main_stmt->fetch();

$response = [
    'desks' => $desks_data,
    'main' => [
        'ticket' => $main_serving ? str_pad($main_serving['ticket_number'], 3, '0', STR_PAD_LEFT) : '000',
        'desk' => $main_serving ? $main_serving['desk_id'] : '--'
    ]
];

echo json_encode($response);
exit;