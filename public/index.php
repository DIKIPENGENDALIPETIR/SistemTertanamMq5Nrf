<?php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'gas_sensor_db');
define('NRF_ENABLED', false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['api'])) {
    header('Content-Type: application/json');
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) $input = $_POST;
    if (!isset($input['analog'], $input['voltage'], $input['ppm'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Missing fields']);
        exit;
    }
    try {
        $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8", DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE IF NOT EXISTS sensor_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            node_id TINYINT NOT NULL DEFAULT 0,
            analog SMALLINT NOT NULL,
            voltage FLOAT(6,4) NOT NULL,
            ppm FLOAT(10,2) NOT NULL,
            gas_level VARCHAR(60) NOT NULL,
            recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        $stmt = $pdo->prepare("INSERT INTO sensor_readings (node_id,analog,voltage,ppm,gas_level) VALUES (?,?,?,?,?)");
        $stmt->execute([0, intval($input['analog']), floatval($input['voltage']), floatval($input['ppm']), htmlspecialchars($input['level'] ?? 'UNKNOWN')]);
        echo json_encode(['status' => 'ok', 'id' => $pdo->lastInsertId()]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

$latest = null; $history = []; $db_error = null;
$stats = ['avg_ppm' => 0, 'max_ppm' => 0, 'total_readings' => 0, 'critical_count' => 0];

try {
    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE IF NOT EXISTS sensor_readings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        node_id TINYINT NOT NULL DEFAULT 0,
        analog SMALLINT NOT NULL,
        voltage FLOAT(6,4) NOT NULL,
        ppm FLOAT(10,2) NOT NULL,
        gas_level VARCHAR(60) NOT NULL,
        recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    $latest  = $pdo->query("SELECT * FROM sensor_readings WHERE node_id=0 ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $history = array_reverse($pdo->query("SELECT analog,voltage,ppm,gas_level,recorded_at FROM sensor_readings WHERE node_id=0 ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC));
    $stats   = $pdo->query("SELECT ROUND(AVG(ppm),2) AS avg_ppm, ROUND(MAX(ppm),2) AS max_ppm, COUNT(*) AS total_readings, SUM(gas_level LIKE 'CRITICAL%') AS critical_count FROM sensor_readings WHERE node_id=0 AND DATE(recorded_at)=CURDATE()")->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $db_error = $e->getMessage(); }

$chart_labels = array_map(fn($r) => date('H:i:s', strtotime($r['recorded_at'])), $history);
$chart_ppm    = array_map(fn($r) => round($r['ppm'], 2), $history);
$chart_analog = array_map(fn($r) => intval($r['analog']), $history);

function levelColor(string $lvl): array {
    if (str_contains($lvl,'CRITICAL')) return ['#ff4757','CRITICAL'];
    if (str_contains($lvl,'HIGH'))     return ['#ffa502','HIGH'];
    if (str_contains($lvl,'MEDIUM'))   return ['#eccc68','MEDIUM'];
    return ['#2ed573','NORMAL'];
}
$lc = $latest ? levelColor($latest['gas_level']) : ['#2ed573','NORMAL'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Gas Sensor Monitor — MQ5</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:wght@400;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#0a0c10;--surface:#111318;--surface2:#191c24;
  --border:rgba(255,255,255,.07);--border2:rgba(255,255,255,.12);
  --text:#e8eaf0;--muted:#7a7f8e;
  --accent:#00d4aa;--accent2:#0099ff;
  --danger:#ff4757;--warn:#ffa502;--ok:#2ed573;
  --mono:'Space Mono',monospace;--sans:'DM Sans',sans-serif;
  --r:12px;--rl:20px;
}
body{background:var(--bg);color:var(--text);font-family:var(--sans);font-size:15px;line-height:1.6;min-height:100vh}
body::before{content:'';position:fixed;inset:0;background-image:url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.03'/%3E%3C/svg%3E");pointer-events:none;z-index:0;opacity:.4}
.wrap{max-width:1280px;margin:0 auto;padding:0 24px;position:relative;z-index:1}

/* HEADER */
header{border-bottom:1px solid var(--border);background:linear-gradient(180deg,rgba(0,212,170,.05) 0%,transparent 100%)}
.hdr{display:flex;align-items:center;justify-content:space-between;padding:20px 0;gap:16px}
.brand{display:flex;align-items:center;gap:14px}
.brand-ico{width:42px;height:42px;background:linear-gradient(135deg,var(--accent),var(--accent2));border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px}
.brand h1{font-family:var(--mono);font-size:16px;font-weight:700;letter-spacing:.5px}
.brand p{font-size:12px;color:var(--muted)}
.hdr-right{display:flex;align-items:center;gap:16px}
.live{display:flex;align-items:center;gap:6px;font-size:12px;font-family:var(--mono);color:var(--accent);padding:6px 12px;border:1px solid rgba(0,212,170,.3);border-radius:20px;background:rgba(0,212,170,.06)}
.dot{width:7px;height:7px;border-radius:50%;background:var(--accent);animation:pulse 1.4s ease infinite}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1);box-shadow:0 0 0 0 rgba(0,212,170,.4)}50%{opacity:.8;transform:scale(1.1);box-shadow:0 0 0 6px rgba(0,212,170,0)}}
.nrf-tag{display:flex;align-items:center;gap:6px;font-size:12px;font-family:var(--mono);color:var(--muted);padding:6px 12px;border:1px solid var(--border);border-radius:20px;opacity:.5;cursor:not-allowed}
.nrf-tag span{text-decoration:line-through}
.clock{font-family:var(--mono);font-size:13px;color:var(--muted);letter-spacing:1px}

/* LAYOUT */
main{padding:32px 0 60px}
.stats-row{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:20px}
.top-grid{display:grid;grid-template-columns:340px 1fr;gap:20px;margin-bottom:20px}

/* STAT CARDS */
.sc{background:var(--surface);border:1px solid var(--border);border-radius:var(--r);padding:20px;position:relative;overflow:hidden;transition:border-color .2s,transform .2s}
.sc:hover{border-color:var(--border2);transform:translateY(-2px)}
.sc::after{content:'';position:absolute;bottom:0;left:0;right:0;height:2px}
.sc.ok::after{background:var(--ok)}.sc.warn::after{background:var(--warn)}.sc.info::after{background:var(--accent2)}.sc.acc::after{background:var(--accent)}
.sc-ico{font-size:22px;margin-bottom:12px}
.sc-val{font-family:var(--mono);font-size:26px;font-weight:700;line-height:1}
.sc-val small{font-size:13px;font-weight:400;color:var(--muted)}
.sc-lbl{font-size:12px;color:var(--muted);margin-top:4px}

/* PRIMARY CARD */
.pcard{background:var(--surface);border:1px solid var(--border);border-radius:var(--rl);padding:28px;position:relative;overflow:hidden;display:flex;flex-direction:column;gap:22px}
.pcard::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--accent),var(--accent2));border-radius:var(--rl) var(--rl) 0 0}
.pcard::after{content:'';position:absolute;top:-60px;right:-40px;width:200px;height:200px;border-radius:50%;background:radial-gradient(circle,rgba(0,212,170,.08) 0%,transparent 70%);pointer-events:none}
.clabel{font-size:11px;font-family:var(--mono);text-transform:uppercase;letter-spacing:1.5px;color:var(--muted)}
.sring-wrap{display:flex;align-items:center;gap:20px}
.sring{width:80px;height:80px;flex-shrink:0;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:28px;position:relative}
.rsv{position:absolute;inset:-4px;width:calc(100% + 8px);height:calc(100% + 8px);animation:spin 8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.slevel{font-family:var(--mono);font-size:13px;font-weight:700;letter-spacing:2px;margin-bottom:2px}
.sdesc{font-size:13px;color:var(--muted)}
.mrow{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px}
.met{background:var(--surface2);border:1px solid var(--border);border-radius:var(--r);padding:14px}
.mval{font-family:var(--mono);font-size:22px;font-weight:700;line-height:1;margin-bottom:4px}
.mval small{font-size:12px;color:var(--muted);font-weight:400}
.mlbl{font-size:11px;color:var(--muted)}
.cbar{height:8px;background:var(--surface2);border-radius:4px;overflow:hidden;margin-top:8px;border:1px solid var(--border)}
.cfill{height:100%;border-radius:4px;background:linear-gradient(90deg,var(--ok),var(--warn),var(--danger));transition:width .6s ease}
.clbls{display:flex;justify-content:space-between;font-size:10px;color:var(--muted);font-family:var(--mono);margin-top:4px}

/* CHART CARD */
.ccard{background:var(--surface);border:1px solid var(--border);border-radius:var(--rl);padding:24px;display:flex;flex-direction:column;gap:16px}
.chead{display:flex;justify-content:space-between;align-items:center}
.ctitle{font-size:14px;font-weight:600}
.ctabs{display:flex;gap:4px;background:var(--surface2);border-radius:8px;padding:3px}
.tbtn{font-size:12px;font-family:var(--mono);padding:5px 12px;border-radius:6px;border:none;cursor:pointer;color:var(--muted);background:transparent;transition:all .2s}
.tbtn.active{background:var(--surface);color:var(--text);border:1px solid var(--border2)}
.cwrap{height:200px;position:relative}

/* HISTORY TABLE */
.hcard{background:var(--surface);border:1px solid var(--border);border-radius:var(--rl);overflow:hidden}
.hhead{padding:20px 24px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
.htitle{font-size:14px;font-weight:600}
.hcount{font-size:12px;font-family:var(--mono);color:var(--muted);background:var(--surface2);padding:4px 10px;border-radius:6px;border:1px solid var(--border)}
table{width:100%;border-collapse:collapse}
thead th{text-align:left;font-size:11px;font-family:var(--mono);text-transform:uppercase;letter-spacing:1px;color:var(--muted);padding:12px 24px;border-bottom:1px solid var(--border);background:var(--surface2)}
tbody tr{border-bottom:1px solid var(--border);transition:background .15s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:rgba(255,255,255,.02)}
tbody td{padding:13px 24px;font-size:13px;vertical-align:middle}
.tm{font-family:var(--mono)}
.tt{color:var(--muted);font-size:12px;font-family:var(--mono)}
.pill{display:inline-flex;align-items:center;font-size:11px;font-family:var(--mono);font-weight:700;letter-spacing:.5px;padding:3px 10px;border-radius:20px}
.NORMAL  {background:rgba(46,213,115,.12);color:#2ed573;border:1px solid rgba(46,213,115,.25)}
.MEDIUM  {background:rgba(236,204,104,.12);color:#eccc68;border:1px solid rgba(236,204,104,.25)}
.HIGH    {background:rgba(255,165,2,.12);color:#ffa502;border:1px solid rgba(255,165,2,.25)}
.CRITICAL{background:rgba(255,71,87,.12);color:#ff4757;border:1px solid rgba(255,71,87,.25)}

/* NRF PLACEHOLDER */
.nrf-box{margin-top:20px;background:var(--surface);border:1px dashed var(--border2);border-radius:var(--rl);padding:28px;position:relative;overflow:hidden}
.nrf-pattern{position:absolute;inset:0;background:repeating-linear-gradient(-45deg,transparent,transparent 6px,rgba(255,255,255,.015) 6px,rgba(255,255,255,.015) 12px);pointer-events:none}
.nrf-body{display:flex;align-items:center;gap:24px;opacity:.45}
.nrf-ico{width:56px;height:56px;flex-shrink:0;border-radius:14px;background:var(--surface2);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:26px}
.nrf-txt h3{font-size:15px;font-weight:600;margin-bottom:4px}
.nrf-txt p{font-size:13px;color:var(--muted)}
.nrf-badge{position:absolute;top:16px;right:16px;font-size:10px;font-family:var(--mono);letter-spacing:1px;padding:4px 10px;border-radius:4px;background:rgba(122,127,142,.1);border:1px solid var(--border);color:var(--muted)}

/* ALERTS */
.alert{margin-bottom:20px;padding:14px 20px;border-radius:var(--r);font-size:13px;display:flex;align-items:center;gap:10px;animation:slideIn .3s ease}
@keyframes slideIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
.alert-err{background:rgba(255,71,87,.1);border:1px solid rgba(255,71,87,.3);color:#ff4757}
.alert-warn{background:rgba(255,165,2,.1);border:1px solid rgba(255,165,2,.3);color:#ffa502}

/* NO DATA */
.nodata{text-align:center;padding:60px 20px;color:var(--muted)}
.nodata .ni{font-size:48px;margin-bottom:16px;opacity:.3}
.nodata code{display:inline-block;margin-top:12px;font-family:var(--mono);font-size:12px;background:var(--surface2);padding:8px 16px;border-radius:8px;border:1px solid var(--border);color:var(--accent)}

@media(max-width:900px){.top-grid{grid-template-columns:1fr}.stats-row{grid-template-columns:1fr 1fr}}
@media(max-width:540px){.stats-row{grid-template-columns:1fr}.mrow{grid-template-columns:1fr}.clock,.nrf-tag{display:none}}
</style>
</head>
<body>

<header>
  <div class="wrap">
    <div class="hdr">
      <div class="brand">
        <div class="brand-ico">🔥</div>
        <div>
          <h1>GAS MONITOR</h1>
          <p>MQ5 Sensor · ESP32 · Real-time</p>
        </div>
      </div>
      <div class="hdr-right">
        <div class="live"><span class="dot"></span>LIVE</div>
        <div class="nrf-tag">📡 <span>NRF RADIO</span> · DISABLED</div>
        <div class="clock" id="clock">--:--:--</div>
      </div>
    </div>
  </div>
</header>

<main>
  <div class="wrap">

    <?php if ($db_error): ?>
    <div class="alert alert-err">⚠️ <strong>DB Error:</strong> <?= htmlspecialchars($db_error) ?></div>
    <?php elseif ($latest && str_contains($latest['gas_level'], 'CRITICAL')): ?>
    <div class="alert alert-warn">🚨 <strong>PERINGATAN KRITIS!</strong> Konsentrasi gas sangat tinggi — pastikan ventilasi memadai.</div>
    <?php endif; ?>

    <!-- Stats Row -->
    <div class="stats-row">
      <div class="sc ok">
        <div class="sc-ico">📊</div>
        <div class="sc-val"><?= $stats['avg_ppm'] ?? '—' ?> <small>ppm</small></div>
        <div class="sc-lbl">Rata-rata PPM hari ini</div>
      </div>
      <div class="sc warn">
        <div class="sc-ico">📈</div>
        <div class="sc-val"><?= $stats['max_ppm'] ?? '—' ?> <small>ppm</small></div>
        <div class="sc-lbl">PPM tertinggi hari ini</div>
      </div>
      <div class="sc info">
        <div class="sc-ico">📟</div>
        <div class="sc-val"><?= $stats['total_readings'] ?? 0 ?></div>
        <div class="sc-lbl">Total pembacaan hari ini</div>
      </div>
      <div class="sc acc">
        <div class="sc-ico">🚨</div>
        <div class="sc-val" style="color:<?= ($stats['critical_count']??0)>0?'var(--danger)':'inherit' ?>">
          <?= $stats['critical_count'] ?? 0 ?>
        </div>
        <div class="sc-lbl">Kejadian kritis hari ini</div>
      </div>
    </div>

    <!-- Top Grid -->
    <div class="top-grid">

      <!-- Primary Status Card -->
      <div class="pcard">
        <div class="clabel">Status Sensor MQ5</div>
        <div class="sring-wrap">
          <div class="sring" style="background:<?= $lc[0] ?>22;border:2px solid <?= $lc[0] ?>44">
            <?= match($lc[1]){'CRITICAL'=>'🔴','HIGH'=>'🟠','MEDIUM'=>'🟡',default=>'🟢'} ?>
            <svg class="rsv" viewBox="0 0 88 88" fill="none" xmlns="http://www.w3.org/2000/svg">
              <circle cx="44" cy="44" r="40" stroke="<?= $lc[0] ?>" stroke-width="1.5" stroke-dasharray="6 4" stroke-linecap="round" opacity=".4"/>
            </svg>
          </div>
          <div>
            <div class="slevel" style="color:<?= $lc[0] ?>"><?= $lc[1] ?></div>
            <div class="sdesc"><?= $latest ? htmlspecialchars($latest['gas_level']) : 'Menunggu data...' ?></div>
          </div>
        </div>
        <div class="mrow">
          <div class="met">
            <div class="mval"><?= $latest ? $latest['analog'] : '—' ?></div>
            <div class="mlbl">Analog Raw</div>
          </div>
          <div class="met">
            <div class="mval"><?= $latest ? number_format($latest['voltage'],2) : '—' ?> <small>V</small></div>
            <div class="mlbl">Tegangan</div>
          </div>
          <div class="met">
            <div class="mval"><?= $latest ? number_format($latest['ppm'],1) : '—' ?> <small>ppm</small></div>
            <div class="mlbl">PPM Est.</div>
          </div>
        </div>
        <?php if ($latest): $pct = min(100, ($latest['analog']/4095)*100); ?>
        <div>
          <div class="clabel">Level Konsentrasi</div>
          <div class="cbar"><div class="cfill" style="width:<?= $pct ?>%"></div></div>
          <div class="clbls"><span>0</span><span>500</span><span>1500</span><span>2500</span><span>4095</span></div>
        </div>
        <div style="font-size:11px;color:var(--muted);font-family:var(--mono)">
          Update: <?= date('d M Y, H:i:s', strtotime($latest['recorded_at'])) ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Chart Card -->
      <div class="ccard">
        <div class="chead">
          <span class="ctitle">Riwayat 30 data terakhir</span>
          <div class="ctabs">
            <button class="tbtn active" onclick="switchChart('ppm',this)">PPM</button>
            <button class="tbtn" onclick="switchChart('analog',this)">Analog</button>
          </div>
        </div>
        <?php if (count($history)>0): ?>
        <div class="cwrap"><canvas id="chart"></canvas></div>
        <?php else: ?>
        <div class="nodata">
          <div class="ni">📡</div>
          <p>Belum ada data. Kirim dari ESP32 untuk mulai memantau.</p>
          <code>POST <?= htmlspecialchars((isset($_SERVER['HTTPS'])?'https':'http').'://'.$_SERVER['HTTP_HOST'].$_SERVER['PHP_SELF']) ?>?api=1</code>
        </div>
        <?php endif; ?>
      </div>

    </div>

    <!-- History Table -->
    <div class="hcard">
      <div class="hhead">
        <span class="htitle">Log Pembacaan Sensor</span>
        <span class="hcount"><?= count($history) ?> entri terakhir</span>
      </div>
      <?php if (count($history)>0): ?>
      <div style="overflow-x:auto">
        <table>
          <thead>
            <tr>
              <th>#</th><th>Waktu</th><th>Analog</th><th>Tegangan (V)</th><th>PPM</th><th>Level</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (array_reverse($history) as $i => $r):
              if (str_contains($r['gas_level'],'CRITICAL'))     $cls='CRITICAL';
              elseif (str_contains($r['gas_level'],'HIGH'))     $cls='HIGH';
              elseif (str_contains($r['gas_level'],'MEDIUM'))   $cls='MEDIUM';
              else $cls='NORMAL';
            ?>
            <tr>
              <td class="tt"><?= $i+1 ?></td>
              <td class="tt"><?= date('d/m H:i:s', strtotime($r['recorded_at'])) ?></td>
              <td class="tm"><?= $r['analog'] ?></td>
              <td class="tm"><?= number_format($r['voltage'],4) ?></td>
              <td class="tm" style="color:var(--accent)"><?= number_format($r['ppm'],2) ?></td>
              <td><span class="pill <?= $cls ?>"><?= $cls ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
      <div class="nodata"><div class="ni">🗄️</div><p>Belum ada data tersimpan.</p></div>
      <?php endif; ?>
    </div>

    <!-- NRF Placeholder -->
    <div class="nrf-box">
      <div class="nrf-pattern"></div>
      <div class="nrf-badge">BELUM DIAKTIFKAN</div>
      <div class="nrf-body">
        <div class="nrf-ico">📡</div>
        <div class="nrf-txt">
          <h3>NRF24L01 Radio Network</h3>
          <p>Fitur multi-node via NRF belum diaktifkan. Set <code>NRF_ENABLED = true</code> setelah hardware dipasang.</p>
        </div>
      </div>
    </div>

  </div>
</main>

<script>
// Clock
setInterval(()=>{
  const n=new Date();
  document.getElementById('clock').textContent=n.toTimeString().slice(0,8);
},1000);

// Chart
<?php if(count($history)>0): ?>
const labels=<?= json_encode($chart_labels) ?>;
const dPPM=<?= json_encode($chart_ppm) ?>;
const dAnal=<?= json_encode($chart_analog) ?>;
const ctx=document.getElementById('chart').getContext('2d');
const gPPM=ctx.createLinearGradient(0,0,0,200);
gPPM.addColorStop(0,'rgba(0,212,170,.35)');gPPM.addColorStop(1,'rgba(0,212,170,0)');
const gAnal=ctx.createLinearGradient(0,0,0,200);
gAnal.addColorStop(0,'rgba(0,153,255,.35)');gAnal.addColorStop(1,'rgba(0,153,255,0)');
const opts={
  responsive:true,maintainAspectRatio:false,
  plugins:{legend:{display:false},tooltip:{backgroundColor:'#191c24',borderColor:'rgba(255,255,255,.1)',borderWidth:1,titleColor:'#7a7f8e',bodyColor:'#e8eaf0',titleFont:{family:"'Space Mono',monospace",size:11},bodyFont:{family:"'Space Mono',monospace",size:12},padding:12}},
  scales:{x:{ticks:{color:'#7a7f8e',font:{family:"'Space Mono',monospace",size:10},maxTicksLimit:6},grid:{color:'rgba(255,255,255,.05)'}},y:{ticks:{color:'#7a7f8e',font:{family:"'Space Mono',monospace",size:10}},grid:{color:'rgba(255,255,255,.05)'}}}
};
let chart=new Chart(ctx,{type:'line',data:{labels,datasets:[{data:dPPM,borderColor:'#00d4aa',backgroundColor:gPPM,borderWidth:2,pointRadius:3,pointBackgroundColor:'#00d4aa',tension:.4,fill:true}]},options:opts});
function switchChart(t,btn){
  document.querySelectorAll('.tbtn').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  const p=t==='ppm';
  chart.data.datasets[0].data=p?dPPM:dAnal;
  chart.data.datasets[0].borderColor=p?'#00d4aa':'#0099ff';
  chart.data.datasets[0].pointBackgroundColor=p?'#00d4aa':'#0099ff';
  chart.data.datasets[0].backgroundColor=p?gPPM:gAnal;
  chart.update('active');
}
<?php else: ?>
function switchChart(){}
<?php endif; ?>

// Auto-refresh 5 detik
setTimeout(()=>location.reload(),5000);
</script>
</body>
</html>