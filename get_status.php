<?php
$host = 'localhost'; $db = 'queue_system'; $user = 'root'; $pass = ''; $charset = 'utf8mb4';
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// თუ ოპერატორი ხურავს გვერდს
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    $desk = (int)$_GET['desk'];
    $pdo->prepare("UPDATE operator_status SET status = 'inactive' WHERE desk_id = ?")->execute([$desk]);
    exit;
}

// ⚠️ ვამოწმებთ ვინ დააგვიანა პინგი (5 წამზე მეტი) და ვთვლით 'inactive'-ად
$pdo->query("UPDATE operator_status SET status = 'inactive' WHERE last_ping < NOW() - INTERVAL 5 SECOND AND status != 'inactive'");

// ვაბრუნებთ სტატუსებს ჯეისონ ფორმატში
$statuses = $pdo->query("SELECT desk_id, status FROM operator_status")->fetchAll(PDO::FETCH_KEY_PAIR);
echo json_encode($statuses);
exit;