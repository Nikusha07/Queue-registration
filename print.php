<?php
$host = 'localhost';
$db   = 'queue_system';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
try {
     $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (\PDOException $e) {
     die("ბაზასთან კავშირი ვერ დამყარდა: " . $e->getMessage());
}

// 🔥 ვეძებთ ბოლო ნომერს მხოლოდ დღევანდელი თარიღისთვის (DATE(created_at) = CURRENT_DATE)
$stmt = $pdo->query("SELECT MAX(CAST(ticket_number AS UNSIGNED)) as max_num FROM tickets WHERE DATE(created_at) = CURRENT_DATE");
$row = $stmt->fetch();
$next_number = $row['max_num'] ? (int)$row['max_num'] + 1 : 1;

$formatted_number = str_pad($next_number, 3, '0', STR_PAD_LEFT);

// ვწერთ ბაზაში
$stmt = $pdo->prepare("INSERT INTO tickets (ticket_number, status) VALUES (?, 'waiting')");
$stmt->execute([$formatted_number]);

// 🖨️ გაგზავნა HP პრინტერზე (192.168.2.26)
$printer_ip = '';
$printer_port = 9100;
$fp = @fsockopen($printer_ip, $printer_port, $errno, $errstr, 2);
if ($fp) {
    $ticket_text = "WELCOME TO CLINIC\r\n-----------------------\r\nYOUR TICKET NUMBER:\r\nNUMBER: " . $formatted_number . "\r\n-----------------------\r\nPLEASE WAIT FOR YOUR TURN\r\n\r\n\r\n\r\n\r\n\r\n\r\n"; 
    fwrite($fp, $ticket_text);
    fclose($fp);
}
?>
<!DOCTYPE html>
<html lang="ka">
<head>
    <meta charset="UTF-8">
    <title>PRINT PREVIEW</title>
    <style>
        body { background: linear-gradient(135deg, #d1d2d3 0%, #2ec4e9 50%, #cfd8e2 100%); font-family: 'Segoe UI', Arial, sans-serif; display: flex; flex-direction: column; justify-content: center; align-items: center; height: 100vh; margin: 0; color: #fff; }
        .ticket-preview { background: white; color: #333; width: 320px; padding: 30px 20px; border-radius: 12px; box-shadow: 0 15px 35px rgba(0,0,0,0.15); text-align: center; border-bottom: 5px dashed #bdc3c7; }
        .clinic-title { font-size: 1.4rem; font-weight: 700; color: #003b7a; }
        .ticket-num { font-size: 4.8rem; font-weight: 900; color: #003b7a; margin: 10px 0; }
    </style>
    <script>setTimeout(function(){ window.location.href = 'kiosk.html'; }, 2000);</script>
</head>
<body>
    <div class="ticket-preview">
        <div class="clinic-title">WELCOME TO CLINIC</div>
        <hr style="border:0; border-top:1px dashed #ccc; margin:15px 0;">
        <div class="ticket-num"><?php echo $formatted_number; ?></div>
    </div>
</body>
</html>