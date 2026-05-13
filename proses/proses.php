<?php
require_once __DIR__.'/../config/config.php';
// ── Buat tabel otomatis ──────────────────────────────────────
function initTable(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sensor_readings (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        analog      SMALLINT UNSIGNED NOT NULL,
        voltage     FLOAT(6,4)        NOT NULL,
        ppm         FLOAT(10,2)       NOT NULL,
        gas_level   VARCHAR(60)       NOT NULL,
        recorded_at TIMESTAMP         DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
}

// // ── API Endpoint (untuk ESP32 setelah WiFi aktif) ───────────
// if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['api'])) {
//     header('Content-Type: application/json');
//     $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
//     if (!isset($input['analog'], $input['voltage'], $input['ppm'])) {
//         http_response_code(400);
//         echo json_encode(['status'=>'error','message'=>'Field analog/voltage/ppm wajib']);
//         exit;
//     }
//     $pdo = getDB();
//     if (!$pdo) { http_response_code(500); echo json_encode(['status'=>'error','message'=>'DB error']); exit; }
//     initTable($pdo);
//     $stmt = $pdo->prepare("INSERT INTO sensor_readings (analog,voltage,ppm,gas_level) VALUES (?,?,?,?)");
//     $stmt->execute([intval($input['analog']), floatval($input['voltage']), floatval($input['ppm']), htmlspecialchars($input['level'] ?? 'UNKNOWN')]);
//     echo json_encode(['status'=>'ok','id'=>$pdo->lastInsertId()]);
//     exit;
// }

// ── Input Manual (hapus setelah WiFi aktif) ─────────────────
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manual'])) {
    $pdo = getDB();
    if ($pdo) {
        initTable($pdo);
        $a = max(0, min(4095, intval($_POST['analog'] ?? 0)));
        $v = round(($a / 4095) * 3.3, 4);
        $p = $a > 0 ? max(0, round(pow(10, (log10(max($v, 0.001)) - 0.9) / -0.5), 2)) : 0;
        if ($a < 500)       $l = 'LOW - Normal Air';
        elseif ($a < 1500)  $l = 'MEDIUM - Some Gas Detected';
        elseif ($a < 2500)  $l = 'HIGH - High Gas Concentration';
        else                $l = 'CRITICAL - Very High Gas Concentration';
        $pdo->prepare("INSERT INTO sensor_readings (analog,voltage,ppm,gas_level) VALUES (?,?,?,?)")
            ->execute([$a, $v, $p, $l]);
        $msg = 'success';
    }
}

// ── Ambil data ───────────────────────────────────────────────
$latest = null; $history = []; $db_error = null;
$stats  = ['avg_ppm'=>0,'max_ppm'=>0,'total'=>0,'critical'=>0];

$pdo = getDB();
if (!$pdo) {
    $db_error = 'Tidak dapat terhubung ke database. Periksa konfigurasi di baris define().';
} else {
    initTable($pdo);
    $latest  = $pdo->query("SELECT * FROM sensor_readings ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $history = array_reverse($pdo->query("SELECT * FROM sensor_readings ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC));
    $stats   = $pdo->query("SELECT ROUND(AVG(ppm),2) AS avg_ppm, ROUND(MAX(ppm),2) AS max_ppm, COUNT(*) AS total, SUM(gas_level LIKE 'CRITICAL%') AS critical FROM sensor_readings WHERE DATE(recorded_at)=CURDATE()")->fetch(PDO::FETCH_ASSOC);
}

// ── Helper level ─────────────────────────────────────────────
function levelMeta(string $lvl): array {
    if (str_contains($lvl,'CRITICAL')) return ['CRITICAL','red',   '🔴','Konsentrasi gas sangat tinggi!'];
    if (str_contains($lvl,'HIGH'))     return ['HIGH',    'orange','🟠','Konsentrasi gas tinggi'];
    if (str_contains($lvl,'MEDIUM'))   return ['MEDIUM',  'yellow','🟡','Ada gas terdeteksi'];
    return                                    ['NORMAL',  'green', '🟢','Udara normal'];
}
function levelBadgeClass(string $cls): string {
    return match($cls) {
        'red'    => 'bg-red-100 text-red-700 border border-red-200',
        'orange' => 'bg-orange-100 text-orange-700 border border-orange-200',
        'yellow' => 'bg-yellow-100 text-yellow-700 border border-yellow-200',
        default  => 'bg-green-100 text-green-700 border border-green-200',
    };
}
function levelRingClass(string $cls): string {
    return match($cls) {
        'red'    => 'border-red-400 bg-red-50',
        'orange' => 'border-orange-400 bg-orange-50',
        'yellow' => 'border-yellow-400 bg-yellow-50',
        default  => 'border-green-400 bg-green-50',
    };
}
function levelTextClass(string $cls): string {
    return match($cls) {
        'red'    => 'text-red-600',
        'orange' => 'text-orange-600',
        'yellow' => 'text-yellow-600',
        default  => 'text-green-600',
    };
}

$lm = $latest ? levelMeta($latest['gas_level']) : ['NORMAL','green','🟢','Menunggu data...'];

$chartLabels = json_encode(array_map(fn($r)=>date('H:i',strtotime($r['recorded_at'])),$history));
$chartPPM    = json_encode(array_map(fn($r)=>round($r['ppm'],2),$history));
$chartAnalog = json_encode(array_map(fn($r)=>intval($r['analog']),$history));
?>