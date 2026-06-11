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

// 🛑 თუ ოპერატორი ფიზიკურად ხურავს თაბს
if (isset($_GET['api']) && $_GET['api'] == 'logout_desk') {
    $d_id = (int)$_GET['desk'];
    $pdo->prepare("UPDATE operator_status SET status = 'inactive' WHERE desk_id = ?")->execute([$d_id]);
    exit;
}

// 🛑 API რეჟიმი: ტელევიზორი კითხულობს მონაცემებს
if (isset($_GET['api']) && $_GET['api'] == 'get_live_tv') {
    $pdo->query("UPDATE operator_status SET status = 'inactive' WHERE last_ping < NOW() - INTERVAL 30 MINUTE AND status != 'inactive'");
    
    $statuses = $pdo->query("SELECT desk_id, status FROM operator_status")->fetchAll(PDO::FETCH_KEY_PAIR);
    $current_serving = $pdo->query("SELECT ticket_number, desk_id FROM tickets WHERE status = 'serving' AND DATE(created_at) = CURRENT_DATE ORDER BY called_at DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    
    $desks_status = [1 => '000', 2 => '000', 3 => '000'];
    for ($i = 1; $i <= 3; $i++) {
        if (isset($statuses[$i]) && $statuses[$i] == 'inactive') {
            $desks_status[$i] = 'OFFLINE';
        } else if (isset($statuses[$i]) && $statuses[$i] == 'break') {
            $desks_status[$i] = 'შესვენება';
        } else {
            $stmt = $pdo->prepare("SELECT ticket_number FROM tickets WHERE desk_id = ? AND status = 'serving' AND DATE(created_at) = CURRENT_DATE ORDER BY called_at DESC LIMIT 1");
            $stmt->execute([$i]);
            $num = $stmt->fetchColumn();
            $desks_status[$i] = $num ? str_pad($num, 3, '0', STR_PAD_LEFT) : '000';
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode(['main_ticket' => $current_serving ? str_pad($current_serving['ticket_number'], 3, '0', STR_PAD_LEFT) : '000', 'main_desk' => $current_serving ? $current_serving['desk_id'] : '--', 'desks' => $desks_status]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Queue Display - TV Screen</title>

<style>
* { margin:0; padding:0; box-sizing:border-box; }
html, body { width:100%; height:100%; overflow:hidden; font-family:"Segoe UI", Arial, sans-serif; }

body {
    background: linear-gradient(135deg, #d1d2d3 0%, #2ec4e9 50%, #cfd8e2 100%);
    color:#fff; 
    display: flex; 
    flex-direction: column;
}

/* 🔝 ზედა ზოლი */
.header {
    height: 15vh; 
    display: flex; 
    align-items: center; 
    justify-content: center;
    position: relative; 
    border-bottom: 2px solid rgba(255, 255, 255, 0.2); 
    padding: 0 4vw;
    background: rgba(0, 0, 0, 0.03);
}

.logo-container {
    position: absolute;
    width: 6.5vw;
    height: 6.5vw;
    max-width: 90px;
    max-height: 90px;
    background: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 15px rgba(0,0,0,0.15);
}
.logo-container-left { left: 4vw; }
.logo-container-right { right: 4vw; }

.logo-container img {
    height: 75%; 
    width: 75%;
    object-fit: contain;
    mix-blend-mode: multiply;
    filter: brightness(1.1);
}

/* 🏥 ჰოსპიტალის სათაური - სუფთა თეთრი ფერით */
.hospital-title {
    text-align: center;
    color: #ffffff;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.title-geo {
    font-size: 2.4vw;
    font-weight: 700;
    text-shadow: 0 3px 6px rgba(0,0,0,0.2);
}
.title-eng {
    font-size: 1.5vw;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.85);
    text-shadow: 0 2px 4px rgba(0,0,0,0.15);
}

/* 📺 მთავარი კონტეინერი */
.main-container { 
    display: flex; 
    flex: 1; 
    height: 73vh; 
}

/* ⬅️ მარცხენა მხარე */
.main-left {
    flex: 1.2; 
    position: relative; 
    display: flex; 
    flex-direction: column;
    align-items: center; 
    justify-content: center; 
    border-right: 2px solid rgba(255, 255, 255, 0.2);
    padding: 2vh 2vw;
}
.watermark { 
    position: absolute; 
    width: 40vw; 
    opacity: .025; 
    left: 50%; 
    top: 50%; 
    transform: translate(-50%,-50%); 
    pointer-events: none; 
}

.ticket-title {
    font-size: 2.2vw;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 1vh;
    text-align: center;
    color: #fff;
    text-shadow: 0 2px 8px rgba(0,0,0,0.15);
    z-index: 2;
}
.ticket-title span {
    font-size: 1.3vw;
    display: block;
    font-weight: 600;
    opacity: 0.8;
    margin-top: 0.5vh;
}

.ticket {
    position: relative; 
    font-size: 18vw; 
    line-height: 0.8; 
    font-weight: 900; 
    color: white;
    text-shadow: 0 10px 30px rgba(0,0,0,0.15); 
    z-index: 2;
}

.office {
    position: relative; 
    margin-top: 3vh; 
    background: #fff; 
    color: #104469; 
    padding: 1.5vh 5vw; 
    border-radius: 20px; 
    font-size: 2.5vw; 
    font-weight: 700;
    box-shadow: 0 10px 30px rgba(0,0,0,.15); 
    z-index: 2;
    text-align: center;
    white-space: nowrap;
}

/* ➡️ მარჯვენა მხარე: 3 მაგიდა */
.main-right {
    flex: 0.8; 
    background: rgba(0, 0, 0, 0.03); 
    display: flex;
    flex-direction: column; 
    justify-content: space-around; 
    padding: 3vh 3vw;
}

.room-row {
    background: rgba(255, 255, 255, 0.25); 
    border-radius: 18px; 
    padding: 2.5vh 2.5vw;
    display: flex; 
    justify-content: space-between; 
    align-items: center;
    border: 1px solid rgba(255, 255, 255, 0.2); 
    box-shadow: 0 6px 20px rgba(0,0,0,0.05);
}

.room-label { 
    font-size: 2.2vw; 
    font-weight: 600; 
    color: #fff; 
    text-shadow: 0 2px 4px rgba(0,0,0,0.1); 
}

.room-value {
    font-size: 3.5vw; 
    font-weight: 900; 
    color: #00ffcc;
    text-shadow: 0 0 15px rgba(0, 255, 204, 0.5); 
    background: rgba(16, 68, 105, 0.25); 
    padding: 0.5vh 2.5vw; 
    border-radius: 14px; 
    min-width: 12vw; 
    text-align: center;
    border: 1px solid rgba(255, 255, 255, 0.15);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
}

/* 📥 ქვედა ზოლი (ფუტერი) */
.footer {
    height: 12vh; 
    display: flex; 
    align-items: center; 
    justify-content: center;
    font-size: 1.8vw; 
    font-weight: 600; 
    border-top: 1px solid rgba(255, 255, 255, 0.2);
    background: rgba(0, 0, 0, 0.02);
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
    padding: 0 2vw;
    text-align: center;
}
.hospital-title span span {
    color: #00eeff;
}

/* ⚡ ანიმაცია */
.flash { animation: flash .8s ease-in-out 3; }
@keyframes flash {
    0% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.03); color: #00ffcc; opacity: 0.8; }
    100% { transform: scale(1); opacity: 1; }
}
</style>
</head>

<body>

<div class="header">
    <div class="logo-container logo-container-left">
        <img src="logo.jpeg" alt="Hospital Logo">
    </div>
    
    <div class="hospital-title">
        <span class="title-geo">წმ. მიქაელის საუნივერსიტეტო <span>ჰოსპიტალი</span></span>
        <span class="title-eng">St. Michael's University <span>Hospital</span></span>
    </div>
    
    <div class="logo-container logo-container-right">
        <img src="EUlogo.jpg" alt="University Logo">
    </div>
</div>

<div class="main-container">
    <div class="main-left">
        <img src="logo.png" class="watermark">
        <div class="ticket-title">
            რიგის ნომერი
            <span>QUEUE NUMBER</span>
        </div>
        <div id="centered" class="ticket">000</div>
        <div id="bottom" class="office">გთხოვთ დაელოდოთ</div>
    </div>
    
    <div class="main-right">
        <div class="room-row">
            <div class="room-label">მაგიდა № 1</div>
            <div id="room_val_1" class="room-value">000</div>
        </div>
        <div class="room-row">
            <div class="room-label">მაგიდა № 2</div>
            <div id="room_val_2" class="room-value">000</div>
        </div>
        <div class="room-row">
            <div class="room-label">მაგიდა № 3</div>
            <div id="room_val_3" class="room-value">000</div>
        </div>
    </div>
</div>

<div class="footer" style="
    height: 12vh; 
    display: flex; 
    align-items: center; 
    justify-content: center;
    gap: 15px;
    border-top: 1px solid rgba(255, 255, 255, 0.2);
    background: rgba(0, 40, 80, 0.25); /* მუქი ლურჯი ნაზი გამჭვირვალობა */
    backdrop-filter: blur(10px); /* შუშის ეფექტი */
    box-shadow: 0 -10px 30px rgba(0, 0, 0, 0.1);
    padding: 0 3vw;
    text-align: center;
">
    <div style="
        background: rgba(255, 255, 255, 0.08);
        padding: 12px 30px;
        border-radius: 50px;
        border: 1px solid rgba(255, 255, 255, 0.15);
        display: inline-flex;
        align-items: center;
        gap: 15px;
        font-size: 1.8vw; 
        font-weight: 600;
        text-shadow: 0 2px 5px rgba(0,0,0,0.2);
    ">
        <span style="color: #ffffff;">
            📢 გთხოვთ მობრძანდეთ მითითებულ მაგიდასთან
        </span>
        
        <span style="color: rgba(255,255,255,0.4); font-weight: normal;">|</span>
        
        <span style="color: #00eeff; opacity: 0.95;">
            Please proceed to the assigned table
        </span>
    </div>
</div>

<script>
let lastTicket = "000";

function playAlertSound() {
    let audio = new Audio("audio/Sound.mp3"); 
    audio.muted = true;
    audio.play().then(() => {
        setTimeout(() => { audio.muted = false; }, 50);
    }).catch(err => console.log("აუდიო დაიბლოკა:", err));
}

function checkLiveTV() {
    fetch('index.php?api=get_live_tv')
    .then(response => response.json())
    .then(data => {
        let ticketEl = document.getElementById("centered");
        let deskEl = document.getElementById("bottom");
        
        for (let i = 1; i <= 3; i++) {
            let valEl = document.getElementById(`room_val_${i}`);
            valEl.innerText = data.desks[i];
            
            if (data.desks[i] === 'OFFLINE') {
                valEl.style.color = '#ff4d4d'; 
                valEl.style.fontSize = '2.2vw'; 
            } else if (data.desks[i] === 'შესვენება') {
                valEl.style.color = '#ffb300'; 
                valEl.style.fontSize = '2.2vw';
            } else {
                valEl.style.color = '#00ffcc'; 
                valEl.style.fontSize = '3.5vw';
            }
        }
        
        if (data.main_ticket !== "000" && data.main_ticket !== lastTicket) {
            ticketEl.innerText = data.main_ticket;
            deskEl.innerText = "მაგიდა № " + data.main_desk;
            
            ticketEl.classList.remove("flash");
            void ticketEl.offsetWidth; 
            ticketEl.classList.add("flash");
            
            playAlertSound();
            lastTicket = data.main_ticket;
        } else if (data.main_ticket === "000") {
            ticketEl.innerText = "000";
            deskEl.innerText = "გთხოვთ დაელოდოთ";
            lastTicket = "000";
        }
    })
    .catch(err => console.log(err));
}

setInterval(checkLiveTV, 1000);
</script>

</body>
</html>