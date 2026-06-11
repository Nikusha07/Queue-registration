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

$desk = isset($_GET['desk']) ? (int)$_GET['desk'] : 1;

// 🛑 API რეჟიმი: პულსაციისთვის და შესვენებისთვის
if (isset($_GET['api'])) {
    if ($_GET['api'] == 'ping') {
        $stmt = $pdo->prepare("SELECT status FROM operator_status WHERE desk_id = ?");
        $stmt->execute([$desk]);
        $curr = $stmt->fetchColumn();
        $new_status = ($curr == 'inactive') ? 'active' : $curr;

        $stmt = $pdo->prepare("UPDATE operator_status SET last_ping = NOW(), status = ? WHERE desk_id = ?");
        $stmt->execute([$new_status, $desk]);
        echo json_encode(['status' => 'ok']);
        exit;
    }
    if ($_GET['api'] == 'toggle_break') {
        $stmt = $pdo->prepare("SELECT status FROM operator_status WHERE desk_id = ?");
        $stmt->execute([$desk]);
        $current_status = $stmt->fetchColumn();

        $next_status = ($current_status == 'break') ? 'active' : 'break';
        $stmt = $pdo->prepare("UPDATE operator_status SET status = ? WHERE desk_id = ?");
        $stmt->execute([$next_status, $desk]);
        echo json_encode(['new_status' => $next_status]);
        exit;
    }
}

// AJAX მოთხოვნა ლაივ სიისთვის
if (isset($_GET['api']) && $_GET['api'] == 'get_waiting') {
    $stmt = $pdo->query("SELECT ticket_number FROM tickets WHERE status = 'waiting' AND DATE(created_at) = CURRENT_DATE ORDER BY id ASC");
    $list = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $formatted_list = array_map(function($num) { return str_pad($num, 3, '0', STR_PAD_LEFT); }, $list);
    header('Content-Type: application/json');
    echo json_encode($formatted_list);
    exit;
}

// ღილაკი NEXT
if (isset($_POST['action']) && $_POST['action'] == 'next') {
    $stmt = $pdo->prepare("UPDATE tickets SET status = 'completed' WHERE desk_id = ? AND status = 'serving' AND DATE(created_at) = CURRENT_DATE");
    $stmt->execute([$desk]);

    $stmt = $pdo->query("SELECT * FROM tickets WHERE status = 'waiting' AND DATE(created_at) = CURRENT_DATE ORDER BY id ASC LIMIT 1");
    $next_ticket = $stmt->fetch();

    if ($next_ticket) {
        $stmt = $pdo->prepare("UPDATE tickets SET status = 'serving', desk_id = ?, called_at = NOW() WHERE id = ?");
        $stmt->execute([$desk, $next_ticket['id']]);
        
        $formatted = str_pad($next_ticket['ticket_number'], 3, '0', STR_PAD_LEFT);
        file_put_contents('current.txt', $formatted . '|' . $desk);
    } else {
        header("Location: controller.php?desk=$desk&msg=empty");
        exit;
    }
    header("Location: controller.php?desk=$desk");
    exit;
}

// ღილაკი NOSHOW
if (isset($_POST['action']) && $_POST['action'] == 'noshow') {
    $stmt = $pdo->prepare("UPDATE tickets SET status = 'noshow' WHERE desk_id = ? AND status = 'serving' AND DATE(created_at) = CURRENT_DATE");
    $stmt->execute([$desk]);
    file_put_contents('current.txt', '000|--');
    header("Location: controller.php?desk=$desk");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM tickets WHERE desk_id = ? AND status = 'serving' AND DATE(created_at) = CURRENT_DATE LIMIT 1");
$stmt->execute([$desk]);
$serving = $stmt->fetch();
$current_serving_num = $serving ? str_pad($serving['ticket_number'], 3, '0', STR_PAD_LEFT) : "---";

$stmt = $pdo->query("SELECT ticket_number FROM tickets WHERE status = 'waiting' AND DATE(created_at) = CURRENT_DATE ORDER BY id ASC");
$waiting_list = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $pdo->prepare("SELECT status FROM operator_status WHERE desk_id = ?");
$stmt->execute([$desk]);
$my_status = $stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="ka">
<head>
    <meta charset="UTF-8">
    <title>ოპერატორის პანელი - მაგიდა № <?php echo $desk; ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #d1d2d3 0%, #2ec4e9 50%, #cfd8e2 100%); min-height: 100vh; display: flex; flex-direction: column; color: #fff; }
        
        /* 🔝 ორიგინალი ჰედერი და ლოგოები (შეუცვლელი) */
        .header { width: 100%; height: 90px; display: flex; align-items: center; justify-content: center; border-bottom: 2px solid rgba(255, 255, 255, 0.2); padding: 0 30px; background: rgba(0, 0, 0, 0.02); }
        .logo-left, .logo-right { position: absolute; height: 60px; mix-blend-mode: multiply; filter: brightness(1.1); }
        .logo-left { left: 30px; } .logo-right { right: 30px; }
        .header-title { font-size: 2rem; font-weight: 600; text-shadow: 0 2px 4px rgba(0,0,0,0.15); }
        
        .main-layout { display: flex; flex: 1; max-width: 1200px; width: 100%; margin: 30px auto; padding: 0 20px; gap: 30px; }
        .panel-left { flex: 1.4; }
        .container { background: rgba(0, 40, 80, 0.25); padding: 40px; border-radius: 24px; backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.15); box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15); text-align: center; }
        
        /* 🔥 მინის სტილის მარჯვენა პანელი სიისთვის */
        .panel-right { 
            flex: 1; 
            background: rgba(0, 40, 80, 0.25); 
            border-radius: 24px; 
            padding: 30px; 
            color: #fff; 
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.15);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15); 
            display: flex; 
            flex-direction: column; 
        }
        
        .queue-title { font-size: 1.4rem; font-weight: 700; color: #fff; text-shadow: 0 2px 4px rgba(0,0,0,0.15); margin-bottom: 15px; border-bottom: 1px solid rgba(255,255,255,0.15); padding-bottom: 10px; }
        .queue-box { flex: 1; overflow-y: auto; background: rgba(0, 0, 0, 0.12); border-radius: 12px; padding: 15px; min-height: 300px; border: 1px solid rgba(255,255,255,0.05); }
        
        /* 🔥 შენი სტილის ლაივ ჩეკის დიზაინი */
        .queue-item { 
            background: rgba(255, 255, 255, 0.08); 
            padding: 12px; 
            border-radius: 8px; 
            margin-bottom: 10px; 
            font-weight: 700; 
            font-size: 1.2rem; 
            color: #fff; 
            display: flex; 
            justify-content: space-between; 
            align-items: center;
            border-left: 5px solid #00ffcc; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.05); 
        }
        
        .serving-display { background: rgba(0,0,0,0.15); border-radius: 15px; padding: 20px; margin: 20px 0; border: 1px solid rgba(255,255,255,0.1); }
        .serving-num { font-size: 4.5rem; font-weight: 900; color: #00ffcc; text-shadow: 0 0 15px rgba(0,255,204,0.4); }
        .select-box { padding: 14px; font-size: 1.2rem; font-weight: 700; border-radius: 12px; width: 100%; border: 2px solid rgba(255, 255, 255, 0.3); background: rgba(0, 0, 0, 0.15); color: #fff; cursor: pointer; outline: none; margin-bottom: 20px; }
        .select-box option { background: #2ec4e9; color: #fff; }
        .btn-group { display: flex; gap: 15px; margin-top: 20px; }
        .btn { flex: 1; padding: 18px; font-size: 1.4rem; font-weight: 900; border: none; border-radius: 15px; cursor: pointer; transition: 0.1s; }
        .btn-next { background: #00ffcc; color: #003b7a; box-shadow: 0 5px 15px rgba(0,255,204,0.3); }
        .btn-next:hover { background: #00e6b8; }
        .btn-noshow { background: #dc3545; color: white; }
        .btn-noshow:hover { background: #c82333; }
        .msg { background: rgba(220, 53, 69, 0.15); color: #fff; padding: 12px; border-radius: 12px; margin-bottom: 15px; font-weight: 600; border: 1px solid rgba(220, 53, 69, 0.3); }
        .btn-break { display: block; width: 100%; padding: 15px; font-size: 1.2rem; font-weight: bold; border: none; border-radius: 15px; cursor: pointer; margin-top: 20px; transition: 0.2s; background-color: #f39c12; color: white; box-shadow: 0 5px 15px rgba(243,156,18,0.3); }
        .btn-break:hover { background-color: #e67e22; }
        .btn-break.on-break { background-color: #28a745; box-shadow: 0 5px 15px rgba(40,167,69,0.3); }
    </style>
</head>
<body>
<div class="header">
    <img src="logo.jpeg" class="logo-left">
    <div class="header-title">📋 რიგის მართვის პანელი (Enterprise)</div>
    <img src="EUlogo.jpg" class="logo-right">
</div>
<div class="main-layout">
    <div class="panel-left">
        <div class="container">
            <h1>მაგიდა № <?php echo $desk; ?></h1>
            <select class="select-box" onchange="location = 'controller.php?desk=' + this.value;">
                <option value="1" <?php if($desk == 1) echo 'selected'; ?>>მაგიდა № 1</option>
                <option value="2" <?php if($desk == 2) echo 'selected'; ?>>მაგიდა № 2</option>
                <option value="3" <?php if($desk == 3) echo 'selected'; ?>>მაგიდა № 3</option>
            </select>
            <?php if(isset($_GET['msg']) && $_GET['msg'] == 'empty'): ?>
                <div class="msg">⚠️ მომლოდინე პაციენტები არ არიან!</div>
            <?php endif; ?>
            <div class="serving-display">
                <p style="font-size: 1.1rem; opacity: 0.8;">მიმდინარე პაციენტი</p>
                <div class="serving-num"><?php echo $current_serving_num; ?></div>
            </div>
            <form method="POST">
                <div class="btn-group">
                    <button type="submit" name="action" value="next" class="btn btn-next">NEXT (შემდეგი)</button>
                    <button type="submit" name="action" value="noshow" class="btn btn-noshow">NO SHOW</button>
                </div>
            </form>
            
            <button id="breakBtn" class="btn btn-break <?php echo ($my_status == 'break') ? 'on-break' : ''; ?>" onclick="toggleBreak()">
                <?php echo ($my_status == 'break') ? '🔄 სამუშაოს განახლება' : '☕ შესვენებაზე გასვლა'; ?>
            </button>
        </div>
    </div>
    <div class="panel-right">
        <div id="queue_count_title" class="queue-title">⏳ მომლოდინე პაციენტები (<?php echo count($waiting_list); ?>)</div>
        <div id="queue_container" class="queue-box">
            <?php if(empty($waiting_list)): ?>
                <p id="empty_msg" style="color: rgba(255,255,255,0.4); text-align: center; margin-top: 20px; font-weight:600;">რიგი ცარიელია</p>
            <?php else: ?>
                <?php foreach($waiting_list as $index => $t_num): ?>
                    <div class="queue-item">
                        <span>🎫 ბილეთი: <?php echo str_pad($t_num, 3, '0', STR_PAD_LEFT); ?></span>
                        <span style="color: #00ffcc; font-size: 1rem;">#<?php echo $index + 1; ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
function updateLiveQueue() {
    fetch('controller.php?desk=<?php echo $desk; ?>&api=get_waiting')
    .then(response => response.json())
    .then(data => {
        let container = document.getElementById('queue_container');
        let title = document.getElementById('queue_count_title');
        title.innerText = `⏳ მომლოდინე პაციენტები (${data.length})`;
        if (data.length === 0) { container.innerHTML = '<p style="color: rgba(255,255,255,0.4); text-align: center; margin-top: 20px; font-weight:600;">რიგი ცარიელია</p>'; return; }
        let html = '';
        data.forEach((ticketNum, index) => { html += `<div class="queue-item"><span>🎫 ბილეთი: ${ticketNum}</span><span style="color: #00ffcc; font-size: 1rem;">#${index + 1}</span></div>`; });
        container.innerHTML = html;
    }).catch(err => console.log(err));
}
setInterval(updateLiveQueue, 2000);

const deskId = <?php echo $desk; ?>;
function sendPing() { fetch(`controller.php?desk=${deskId}&api=ping`).catch(e => console.log(e)); }
setInterval(sendPing, 2000);
sendPing();

function toggleBreak() {
    fetch(`controller.php?desk=${deskId}&api=toggle_break`)
    .then(res => res.json())
    .then(data => {
        const btn = document.getElementById('breakBtn');
        if (data.new_status === 'break') {
            btn.innerText = '🔄 სამუშაოს განახლება';
            btn.classList.add('on-break');
        } else {
            btn.innerText = '☕ შესვენებაზე გასვლა';
            btn.classList.remove('on-break');
        }
    }).catch(err => console.log(err));
}
window.addEventListener('beforeunload', function () {
    navigator.sendBeacon(`index.php?api=toggle_break&desk=${deskId}`); 
    fetch(`index.php?api=logout_desk&desk=${deskId}`, { keepalive: true });
});
</script>
</body>
</html>