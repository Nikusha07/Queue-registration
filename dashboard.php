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

$selected_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// 📊 1. გლობალური სტატისტიკა
$stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE DATE(created_at) = ?");
$stmt->execute([$selected_date]);
$total_tickets = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE status = 'waiting' AND DATE(created_at) = ?");
$stmt->execute([$selected_date]);
$waiting_tickets = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE status IN ('completed', 'serving') AND DATE(created_at) = ?");
$stmt->execute([$selected_date]);
$served_tickets = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE status = 'noshow' AND DATE(created_at) = ?");
$stmt->execute([$selected_date]);
$noshow_tickets = $stmt->fetchColumn();

// ⏱️ 🔥 ახალი: ლოდინის საშუალო დროის გამოთვლა (წუთებში)
$stmt = $pdo->prepare("SELECT AVG(TIMESTAMPDIFF(SECOND, created_at, called_at)) FROM tickets WHERE DATE(created_at) = ? AND called_at IS NOT NULL");
$stmt->execute([$selected_date]);
$avg_seconds = $stmt->fetchColumn();
$avg_waiting_time = $avg_seconds ? round($avg_seconds / 60, 1) . " წთ" : "0 წთ";

// 🖥️ ლაივ ტაბლო (ყოველთვის დღევანდელი)
$stmt = $pdo->query("SELECT desk_id, ticket_number FROM tickets WHERE status = 'serving' AND DATE(created_at) = CURRENT_DATE ORDER BY desk_id ASC");
$active_desks = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// 📈 გრაფიკის მონაცემები
$stmt = $pdo->prepare("SELECT HOUR(created_at) as hr, COUNT(*) as cnt FROM tickets WHERE DATE(created_at) = ? GROUP BY HOUR(created_at) ORDER BY hr ASC");
$stmt->execute([$selected_date]);
$hourly_data = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$chart_labels = []; $chart_values = [];
for ($i = 9; $i <= 18; $i++) {
    $chart_labels[] = sprintf("%02d:00", $i);
    $chart_values[] = isset($hourly_data[$i]) ? $hourly_data[$i] : 0;
}

// 👥 ოპერატორების სტატისტიკა
$desk_stats = [1 => ['completed' => 0, 'noshow' => 0], 2 => ['completed' => 0, 'noshow' => 0], 3 => ['completed' => 0, 'noshow' => 0]];
$stmt = $pdo->prepare("SELECT desk_id, COUNT(*) as cnt FROM tickets WHERE status IN ('completed', 'serving') AND desk_id IS NOT NULL AND DATE(created_at) = ? GROUP BY desk_id");
$stmt->execute([$selected_date]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) { $desk_stats[$row['desk_id']]['completed'] = $row['cnt']; }

$stmt = $pdo->prepare("SELECT desk_id, COUNT(*) as cnt FROM tickets WHERE status = 'noshow' AND desk_id IS NOT NULL AND DATE(created_at) = ? GROUP BY desk_id");
$stmt->execute([$selected_date]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) { $desk_stats[$row['desk_id']]['noshow'] = $row['cnt']; }

// 📑 🔥 ახალი: ბოლო 5 აქტივობის წამოღება ლოგისთვის
$stmt = $pdo->prepare("SELECT ticket_number, status, desk_id, DATE_FORMAT(created_at, '%H:%i') as t_time, DATE_FORMAT(called_at, '%H:%i') as c_time FROM tickets WHERE DATE(created_at) = ? ORDER BY IFNULL(called_at, created_at) DESC LIMIT 5");
$stmt->execute([$selected_date]);
$live_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ka">
<head>
    <meta charset="UTF-8">
    <title>კლინიკის ანალიტიკა და მართვის დაფა</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #d1d2d3 0%, #2ec4e9 50%, #cfd8e2 100%); min-height: 100vh; color: #fff; padding-bottom: 40px; }
        .header { width: 100%; height: 90px; display: flex; align-items: center; justify-content: center; border-bottom: 2px solid rgba(255, 255, 255, 0.2); padding: 0 30px; background: rgba(0, 0, 0, 0.02); position: relative; }
        .logo-left, .logo-right { position: absolute; height: 60px; mix-blend-mode: multiply; filter: brightness(1.1); }
        .logo-left { left: 30px; } .logo-right { right: 30px; }
        .header-title { font-size: 2rem; font-weight: 600; text-shadow: 0 2px 4px rgba(0,0,0,0.15); }

        .dashboard-container { max-width: 1400px; width: 100%; margin: 30px auto; padding: 0 20px; display: flex; flex-direction: column; gap: 30px; }
        
        .filter-bar { display: flex; justify-content: flex-end; align-items: center; gap: 15px; background: rgba(0, 40, 80, 0.15); padding: 15px 25px; border-radius: 16px; border: 1px solid rgba(255,255,255,0.1); }
        .date-input { padding: 10px 15px; font-size: 1.1rem; border-radius: 10px; border: 2px solid #2ec4e9; background: rgba(0,0,0,0.2); color: #fff; font-weight: bold; outline: none; cursor: pointer; }

        /* 📊 5 ბარათიანი ბადე */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; }
        .stat-card { background: rgba(0, 40, 80, 0.22); padding: 22px; border-radius: 20px; backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.15); box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1); text-align: center; }
        .stat-card h3 { font-size: 1rem; opacity: 0.8; text-transform: uppercase; margin-bottom: 10px; }
        .stat-card .value { font-size: 2.8rem; font-weight: 900; }
        
        .color-total { color: #fff; } .color-waiting { color: #ffcc00; text-shadow: 0 0 15px rgba(255,204,0,0.3); } .color-served { color: #00ffcc; text-shadow: 0 0 15px rgba(0,255,204,0.3); } .color-noshow { color: #ff4d4d; text-shadow: 0 0 15px rgba(255,77,77,0.3); }
        .color-time { color: #2ec4e9; text-shadow: 0 0 15px rgba(46,196,233,0.3); }

        .bottom-grid { display: grid; grid-template-columns: 1.6fr 1.4fr; gap: 30px; }
        @media (max-width: 1000px) { .bottom-grid { grid-template-columns: 1fr; } }
        .block-card { background: rgba(0, 40, 80, 0.25); border-radius: 24px; padding: 30px; backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.15); box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15); }
        .block-title { font-size: 1.4rem; font-weight: 700; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 10px; }

        .operator-table { width: 100%; border-collapse: collapse; }
        .operator-table th, .operator-table td { padding: 12px 14px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); font-size: 1.1rem; text-align: left; }
        .operator-table th { font-weight: 700; color: rgba(255, 255, 255, 0.6); font-size: 0.9rem; text-transform: uppercase; }
        .badge-success { color: #00ffcc; font-weight: 800; } .badge-danger { color: #ff4d4d; font-weight: 800; }

        .desk-row { display: flex; justify-content: space-between; align-items: center; background: rgba(0, 0, 0, 0.12); padding: 14px 20px; border-radius: 12px; margin-bottom: 10px; border: 1px solid rgba(255,255,255,0.05); }
        .desk-name { font-size: 1.1rem; font-weight: 600; }
        .desk-status { font-size: 1.5rem; font-weight: 900; color: #00ffcc; background: rgba(0,0,0,0.2); padding: 4px 18px; border-radius: 8px; min-width: 90px; text-align: center; }
        .desk-empty { color: rgba(255,255,255,0.35); font-size: 1rem; background: none; }

        /* 🔥 ახალი: ლოგების ლენტის სტილები */
        .log-container { display: flex; flex-direction: column; gap: 10px; }
        .log-row { display: flex; align-items: center; background: rgba(0, 0, 0, 0.15); padding: 12px 18px; border-radius: 10px; border-left: 5px solid #fff; font-weight: 600; font-size: 1.05rem; }
        .log-time { color: rgba(255,255,255,0.5); font-size: 0.9rem; margin-right: 15px; font-weight: bold; }
        
        /* ლოგის მარკერების ფერები სტატუსის მიხედვით */
        .log-waiting { border-left-color: #ffcc00; }
        .log-serving { border-left-color: #00ffcc; }
        .log-noshow { border-left-color: #ff4d4d; }
        .log-completed { border-left-color: #ffffff; }
    </style>
</head>
<body>

<div class="header">
    <img src="logo.jpeg" class="logo-left">
    <div class="header-title">📊 კლინიკის ანალიტიკის დაფა</div>
    <img src="EUlogo.jpg" class="logo-right">
</div>

<div class="dashboard-container">
    
    <div class="filter-bar">
        <label style="font-weight: 600; font-size: 1.1rem;">📅 მონაცემების ისტორია:</label>
        <input type="date" class="date-input" value="<?php echo $selected_date; ?>" onchange="location = 'dashboard.php?date=' + this.value;">
    </div>
    
    <div class="stats-grid">
        <div class="stat-card">
            <h3>სულ გაცემული</h3>
            <div class="value color-total"><?php echo $total_tickets; ?></div>
        </div>
        <div class="stat-card">
            <h3>ამ წამს რიგშია</h3>
            <div class="value color-waiting"><?php echo $waiting_tickets; ?></div>
        </div>
        <div class="stat-card">
            <h3>მომსახურებული</h3>
            <div class="value color-served"><?php echo $served_tickets; ?></div>
        </div>
        <div class="stat-card">
            <h3>არ გამოცხადდა</h3>
            <div class="value color-noshow"><?php echo $noshow_tickets; ?></div>
        </div>
        <div class="stat-card">
            <h3>საშ. ლოდინის დრო</h3>
            <div class="value color-time"><?php echo $avg_waiting_time; ?></div>
        </div>
    </div>

    <div class="bottom-grid">
        <div class="block-card">
            <div class="block-title">📈 საათობრივი დატვირთვის გრაფიკი</div>
            <div style="width: 100%; height: 320px;">
                <canvas id="loadChart"></canvas>
            </div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 30px;">
            <div class="block-card">
                <div class="block-title">👥 ოპერატორების ეფექტურობა</div>
                <table class="operator-table">
                    <thead>
                        <tr><th>ოპერატორი</th><th style="text-align:center;">გაისტუმრა</th><th style="text-align:center;">No Show</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($desk_stats as $d_id => $stats): ?>
                        <tr>
                            <td>🖥️ მაგიდა № <?php echo $d_id; ?></td>
                            <td style="text-align: center;" class="badge-success"><?php echo $stats['completed']; ?></td>
                            <td style="text-align: center;" class="badge-danger"><?php echo $stats['noshow']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="block-card">
                <div class="block-title">🖥️ მაგიდების აქტივობა (Live)</div>
                <div class="desk-row">
                    <span class="desk-name">მაგიდა № 1</span>
                    <span class="desk-status <?php echo isset($active_desks[1]) ? '' : 'desk-empty'; ?>">
                        <?php echo isset($active_desks[1]) ? str_pad($active_desks[1], 3, '0', STR_PAD_LEFT) : 'თავისუფალი'; ?>
                    </span>
                </div>
                <div class="desk-row">
                    <span class="desk-name">მაგიდა № 2</span>
                    <span class="desk-status <?php echo isset($active_desks[2]) ? '' : 'desk-empty'; ?>">
                        <?php echo isset($active_desks[2]) ? str_pad($active_desks[2], 3, '0', STR_PAD_LEFT) : 'თავისუფალი'; ?>
                    </span>
                </div>
                <div class="desk-row">
                    <span class="desk-name">მაგიდა № 3</span>
                    <span class="desk-status <?php echo isset($active_desks[3]) ? '' : 'desk-empty'; ?>">
                        <?php echo isset($active_desks[3]) ? str_pad($active_desks[3], 3, '0', STR_PAD_LEFT) : 'თავისუფალი'; ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="block-card" style="margin-top: 10px;">
        <div class="block-title">📑 კლინიკის აქტივობების ლენტი (Live Activity Log)</div>
        <div class="log-container">
            <?php if(empty($live_logs)): ?>
                <p style="color: rgba(255,255,255,0.4); text-align: center; padding: 10px;">აქტივობა არ ფიქსირდება</p>
            <?php else: ?>
                <?php foreach($live_logs as $log): 
                    $t_num = str_pad($log['ticket_number'], 3, '0', STR_PAD_LEFT);
                    if ($log['status'] == 'waiting') {
                        $class = 'log-waiting'; $text = "🎫 გაიცა ახალი ბილეთი კლინიკაში: ნომერი $t_num"; $time = $log['t_time'];
                    } elseif ($log['status'] == 'serving') {
                        $class = 'log-serving'; $text = "🔊 ბილეთი $t_num გამოიძახა მაგიდა №" . $log['desk_id'] . "-მა (მიმდინარე მომსახურება)"; $time = $log['c_time'];
                    } elseif ($log['status'] == 'noshow') {
                        $class = 'log-noshow'; $text = "❌ პაციენტი ბილეთით $t_num არ გამოცხადდა მაგიდა №" . $log['desk_id'] . "-თან"; $time = $log['c_time'];
                    } else {
                        $class = 'log-completed'; $text = "✅ მაგიდა №" . $log['desk_id'] . "-მა წარმატებით დაასრულა ბილეთი $t_num-ის მომსახურება"; $time = $log['c_time'];
                    }
                ?>
                    <div class="log-row <?php echo $class; ?>">
                        <span class="log-time">🕒 <?php echo $time; ?></span>
                        <span><?php echo $text; ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

</div>

<script>
const ctx = document.getElementById('loadChart').getContext('2d');
const loadChart = new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($chart_labels); ?>,
        datasets: [{
            label: 'პაციენტები',
            data: <?php echo json_encode($chart_values); ?>,
            borderColor: '#00ffcc',
            backgroundColor: 'rgba(0, 255, 204, 0.08)',
            borderWidth: 4,
            pointBackgroundColor: '#fff',
            pointBorderColor: '#00ffcc',
            pointRadius: 5,
            tension: 0.3,
            fill: true
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { grid: { color: 'rgba(255, 255, 255, 0.1)' }, ticks: { color: '#fff', stepSize: 1 } },
            x: { grid: { color: 'rgba(255, 255, 255, 0.05)' }, ticks: { color: '#fff' } }
        }
    }
});

if ('<?php echo $selected_date; ?>' === '<?php echo date('Y-m-d'); ?>') {
    setTimeout(function(){ location.reload(); }, 5000);
}
</script>
</body>
</html>