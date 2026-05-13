<?php
require_once '../proses/proses.php';
require_once '../config/config.php';?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MQ5 Gas Monitor</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<script>
tailwind.config = {
  theme: {
    extend: {
      fontFamily: { sans:['Inter','sans-serif'], mono:['JetBrains Mono','monospace'] }
    }
  }
}
</script>
<style>
body { font-family: 'Inter', sans-serif; }
.mono { font-family: 'JetBrains Mono', monospace; }
@keyframes blink { 0%,100%{opacity:1} 50%{opacity:.3} }
.dot-blink { animation: blink 1.2s ease infinite; }
@keyframes spin-slow { to { transform: rotate(360deg); } }
.spin-slow { animation: spin-slow 8s linear infinite; }
</style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen">

<div class="max-w-6xl mx-auto px-4 py-8">

  <!-- ── HEADER ── -->
  <div class="flex items-center justify-between mb-8 flex-wrap gap-4">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 bg-slate-900 rounded-xl flex items-center justify-center text-xl">🔥</div>
      <div>
        <h1 class="text-lg font-bold text-slate-900 leading-tight">MQ5 Gas Monitor</h1>
        <p class="text-xs text-slate-500">ESP32 · Real-time Dashboard</p>
      </div>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      <!-- WiFi status -->
      <span class="mono text-xs px-3 py-1.5 rounded-lg bg-slate-100 text-slate-400 border border-slate-200 line-through">
        📶 WiFi — OFF
      </span>
      <!-- NRF status -->
      <span class="mono text-xs px-3 py-1.5 rounded-lg bg-slate-100 text-slate-400 border border-slate-200 line-through">
        📡 NRF — OFF
      </span>
      <!-- MQ5 status -->
      <span class="mono text-xs px-3 py-1.5 rounded-lg bg-green-50 text-green-700 border border-green-200 flex items-center gap-1.5">
        <span class="w-1.5 h-1.5 rounded-full bg-green-500 dot-blink"></span> MQ5 — AKTIF
      </span>
      <span class="mono text-xs text-slate-400" id="clock">--:--:--</span>
    </div>
  </div>

  <!-- ── ALERT DB ERROR ── -->
  <?php if ($db_error): ?>
  <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm flex items-start gap-2">
    <span class="text-base mt-0.5">⚠️</span>
    <div><strong>Database Error:</strong> <?= htmlspecialchars($db_error) ?>
    <br><span class="text-xs mt-1 block text-red-500">Pastikan MySQL aktif dan database <code class="bg-red-100 px-1 rounded">gas_monitor</code> sudah dibuat.</span></div>
  </div>
  <?php endif; ?>

  <!-- ── ALERT CRITICAL ── -->
  <?php if ($latest && str_contains($latest['gas_level'],'CRITICAL')): ?>
  <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-300 text-red-700 text-sm flex items-center gap-2 animate-pulse">
    🚨 <strong>PERINGATAN KRITIS!</strong> Konsentrasi gas sangat tinggi — segera buka ventilasi.
  </div>
  <?php endif; ?>

  <!-- ── ALERT INPUT MANUAL ── -->
  <?php if ($msg === 'success'): ?>
  <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 text-green-700 text-sm flex items-center gap-2">
    ✅ Data berhasil ditambahkan.
  </div>
  <?php endif; ?>

  <!-- ── STAT CARDS ── -->
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5">
      <p class="text-xs text-slate-500 mb-1">Rata-rata PPM</p>
      <p class="mono text-2xl font-bold text-slate-900"><?= $stats['avg_ppm'] ?? '—' ?><span class="text-sm font-normal text-slate-400 ml-1">ppm</span></p>
      <p class="text-xs text-slate-400 mt-1">hari ini</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5">
      <p class="text-xs text-slate-500 mb-1">PPM Tertinggi</p>
      <p class="mono text-2xl font-bold text-orange-600"><?= $stats['max_ppm'] ?? '—' ?><span class="text-sm font-normal text-slate-400 ml-1">ppm</span></p>
      <p class="text-xs text-slate-400 mt-1">hari ini</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5">
      <p class="text-xs text-slate-500 mb-1">Total Pembacaan</p>
      <p class="mono text-2xl font-bold text-blue-600"><?= $stats['total'] ?? 0 ?></p>
      <p class="text-xs text-slate-400 mt-1">hari ini</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5">
      <p class="text-xs text-slate-500 mb-1">Kejadian Kritis</p>
      <p class="mono text-2xl font-bold <?= ($stats['critical']??0)>0 ? 'text-red-600' : 'text-slate-900' ?>">
        <?= $stats['critical'] ?? 0 ?>
      </p>
      <p class="text-xs text-slate-400 mt-1">hari ini</p>
    </div>
  </div>

  <!-- ── MAIN GRID ── -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">

    <!-- Status Card -->
    <div class="bg-white rounded-xl border border-slate-200 p-6 flex flex-col gap-5">
      <p class="text-xs font-semibold uppercase tracking-widest text-slate-400">Status Sensor</p>

      <!-- Indicator -->
      <div class="flex items-center gap-4">
        <div class="w-14 h-14 rounded-full border-2 flex items-center justify-center text-2xl flex-shrink-0 relative <?= levelRingClass($lm[1]) ?>">
          <?= $lm[2] ?>
          <svg class="absolute inset-0 w-full h-full spin-slow" viewBox="0 0 56 56" fill="none">
            <circle cx="28" cy="28" r="26" stroke="<?= match($lm[1]){'red'=>'#ef4444','orange'=>'#f97316','yellow'=>'#eab308',default=>'#22c55e'} ?>" stroke-width="1.5" stroke-dasharray="5 4" stroke-linecap="round" opacity=".4"/>
          </svg>
        </div>
        <div>
          <p class="font-bold text-sm <?= levelTextClass($lm[1]) ?>"><?= $lm[0] ?></p>
          <p class="text-xs text-slate-500"><?= $lm[3] ?></p>
        </div>
      </div>

      <!-- Metrics -->
      <div class="grid grid-cols-3 gap-2">
        <div class="bg-slate-50 rounded-lg p-3 border border-slate-100">
          <p class="mono text-base font-semibold text-slate-900 leading-none"><?= $latest ? $latest['analog'] : '—' ?></p>
          <p class="text-xs text-slate-400 mt-1">Analog</p>
        </div>
        <div class="bg-slate-50 rounded-lg p-3 border border-slate-100">
          <p class="mono text-base font-semibold text-slate-900 leading-none"><?= $latest ? number_format($latest['voltage'],2) : '—' ?>V</p>
          <p class="text-xs text-slate-400 mt-1">Voltase</p>
        </div>
        <div class="bg-slate-50 rounded-lg p-3 border border-slate-100">
          <p class="mono text-base font-semibold text-slate-900 leading-none"><?= $latest ? number_format($latest['ppm'],1) : '—' ?></p>
          <p class="text-xs text-slate-400 mt-1">PPM</p>
        </div>
      </div>

      <!-- Progress bar -->
      <?php if ($latest): $pct = min(100, round(($latest['analog']/4095)*100)); ?>
      <div>
        <div class="flex justify-between text-xs text-slate-400 mb-1">
          <span>Level konsentrasi</span>
          <span class="mono"><?= $pct ?>%</span>
        </div>
        <div class="h-2 bg-slate-100 rounded-full overflow-hidden">
          <div class="h-full rounded-full transition-all duration-500"
               style="width:<?= $pct ?>%;background:linear-gradient(90deg,#22c55e,#f97316,#ef4444)"></div>
        </div>
        <div class="flex justify-between text-xs text-slate-300 mono mt-1">
          <span>0</span><span>1000</span><span>2000</span><span>3000</span><span>4095</span>
        </div>
      </div>
      <p class="mono text-xs text-slate-400">Update: <?= date('d M Y, H:i:s', strtotime($latest['recorded_at'])) ?></p>
      <?php else: ?>
      <p class="text-xs text-slate-400 text-center py-4">Belum ada data. Tambah via form di bawah.</p>
      <?php endif; ?>
    </div>

    <!-- Chart Card -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-6 flex flex-col gap-4">
      <div class="flex items-center justify-between flex-wrap gap-2">
        <p class="text-sm font-semibold text-slate-700">Riwayat 20 Data Terakhir</p>
        <div class="flex gap-1 bg-slate-100 p-1 rounded-lg">
          <button onclick="switchChart('ppm',this)" class="tab-btn active mono text-xs px-3 py-1.5 rounded-md bg-white border border-slate-200 text-slate-700 font-medium">PPM</button>
          <button onclick="switchChart('analog',this)" class="tab-btn mono text-xs px-3 py-1.5 rounded-md text-slate-500">Analog</button>
        </div>
      </div>
      <?php if (count($history) > 0): ?>
      <div class="relative h-52">
        <canvas id="chart"></canvas>
      </div>
      <?php else: ?>
      <div class="flex-1 flex flex-col items-center justify-center text-slate-400 py-10">
        <span class="text-4xl mb-3 opacity-30">📊</span>
        <p class="text-sm">Belum ada data untuk ditampilkan.</p>
      </div>
      <?php endif; ?>
    </div>

  </div>

  <!-- ── INPUT MANUAL + TABLE ── -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">

    <!-- Form Input Manual -->
    <div class="bg-white rounded-xl border border-slate-200 p-6">
      <p class="text-xs font-semibold uppercase tracking-widest text-slate-400 mb-4">Input Manual</p>
      <p class="text-xs text-slate-500 mb-4 leading-relaxed">
        Digunakan saat WiFi belum aktif. Masukkan nilai analog dari serial monitor ESP32 secara manual.
      </p>
      <form method="POST">
        <input type="hidden" name="manual" value="1">
        <label class="block text-xs font-medium text-slate-600 mb-1">Nilai Analog (0–4095)</label>
        <input type="number" name="analog" min="0" max="4095" required
          placeholder="contoh: 750"
          class="w-full border border-slate-200 rounded-lg px-3 py-2.5 text-sm mono focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent mb-3">
        <p class="text-xs text-slate-400 mb-4">Tegangan, PPM, dan level akan dihitung otomatis.</p>
        <button type="submit"
          class="w-full bg-slate-900 text-white text-sm font-medium py-2.5 rounded-lg hover:bg-slate-700 transition-colors">
          Simpan Data
        </button>
      </form>
      <div class="mt-4 pt-4 border-t border-slate-100">
        <p class="text-xs text-slate-400 font-medium mb-2">Referensi nilai:</p>
        <div class="space-y-1">
          <div class="flex justify-between text-xs"><span class="text-green-600">🟢 Normal</span><span class="mono text-slate-400">0–499</span></div>
          <div class="flex justify-between text-xs"><span class="text-yellow-600">🟡 Medium</span><span class="mono text-slate-400">500–1499</span></div>
          <div class="flex justify-between text-xs"><span class="text-orange-600">🟠 High</span><span class="mono text-slate-400">1500–2499</span></div>
          <div class="flex justify-between text-xs"><span class="text-red-600">🔴 Critical</span><span class="mono text-slate-400">2500–4095</span></div>
        </div>
      </div>
    </div>

    <!-- History Table -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
        <p class="text-sm font-semibold text-slate-700">Log Pembacaan</p>
        <span class="mono text-xs text-slate-400 bg-slate-50 border border-slate-200 px-2 py-1 rounded-md"><?= count($history) ?> entri</span>
      </div>
      <?php if (count($history) > 0): ?>
      <div class="overflow-x-auto">
        <table class="w-full">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-100">
              <th class="text-left text-xs font-semibold text-slate-400 uppercase tracking-wide px-5 py-3">Waktu</th>
              <th class="text-left text-xs font-semibold text-slate-400 uppercase tracking-wide px-5 py-3">Analog</th>
              <th class="text-left text-xs font-semibold text-slate-400 uppercase tracking-wide px-5 py-3">Voltase</th>
              <th class="text-left text-xs font-semibold text-slate-400 uppercase tracking-wide px-5 py-3">PPM</th>
              <th class="text-left text-xs font-semibold text-slate-400 uppercase tracking-wide px-5 py-3">Level</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (array_reverse($history) as $r):
              if (str_contains($r['gas_level'],'CRITICAL'))    $lm2 = levelMeta('CRITICAL - x');
              elseif (str_contains($r['gas_level'],'HIGH'))    $lm2 = levelMeta('HIGH - x');
              elseif (str_contains($r['gas_level'],'MEDIUM'))  $lm2 = levelMeta('MEDIUM - x');
              else                                             $lm2 = levelMeta('LOW - x');
            ?>
            <tr class="border-b border-slate-50 hover:bg-slate-50 transition-colors">
              <td class="mono text-xs text-slate-400 px-5 py-3"><?= date('d/m H:i:s', strtotime($r['recorded_at'])) ?></td>
              <td class="mono text-xs text-slate-700 px-5 py-3"><?= $r['analog'] ?></td>
              <td class="mono text-xs text-slate-700 px-5 py-3"><?= number_format($r['voltage'],4) ?></td>
              <td class="mono text-xs font-semibold text-blue-600 px-5 py-3"><?= number_format($r['ppm'],2) ?></td>
              <td class="px-5 py-3">
                <span class="mono text-xs px-2.5 py-1 rounded-full font-medium <?= levelBadgeClass($lm2[1]) ?>">
                  <?= $lm2[2] ?> <?= $lm2[0] ?>
                </span>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
      <div class="flex flex-col items-center justify-center py-16 text-slate-400">
        <span class="text-4xl mb-3 opacity-30">🗄️</span>
        <p class="text-sm">Belum ada data tersimpan.</p>
      </div>
      <?php endif; ?>
    </div>

  </div>

  <!-- ── NRF & WIFI PLACEHOLDER ── -->
  <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
    <div class="bg-white rounded-xl border border-dashed border-slate-300 p-5 opacity-50">
      <div class="flex items-center gap-3 mb-2">
        <span class="text-2xl">📶</span>
        <div>
          <p class="text-sm font-semibold text-slate-600">WiFi — ESP32</p>
          <span class="mono text-xs bg-slate-100 text-slate-400 px-2 py-0.5 rounded">BELUM AKTIF</span>
        </div>
      </div>
      <p class="text-xs text-slate-400 leading-relaxed">
        Setelah WiFi dikonfigurasi, ESP32 akan POST data otomatis ke <code class="bg-slate-100 px-1 rounded">?api=1</code>.
        Form manual di atas bisa dihapus.
      </p>
    </div>
    <div class="bg-white rounded-xl border border-dashed border-slate-300 p-5 opacity-50">
      <div class="flex items-center gap-3 mb-2">
        <span class="text-2xl">📡</span>
        <div>
          <p class="text-sm font-semibold text-slate-600">NRF24L01 Radio</p>
          <span class="mono text-xs bg-slate-100 text-slate-400 px-2 py-0.5 rounded">BELUM AKTIF</span>
        </div>
      </div>
      <p class="text-xs text-slate-400 leading-relaxed">
        Setelah modul NRF dipasang, tambahkan kolom <code class="bg-slate-100 px-1 rounded">node_id</code> ke tabel
        dan aktifkan <code class="bg-slate-100 px-1 rounded">NRF_ENABLED</code> di firmware.
      </p>
    </div>
  </div>

  <!-- ── FOOTER ── -->
  <p class="text-center text-xs text-slate-300 mono">MQ5 Gas Monitor v1.0 · ESP32 · <?= date('Y') ?></p>

</div>

<script>
// Clock
setInterval(() => {
  const t = new Date().toTimeString().slice(0,8);
  document.getElementById('clock').textContent = t;
}, 1000);

<?php if (count($history) > 0): ?>
// Chart
const labels = <?= $chartLabels ?>;
const dPPM   = <?= $chartPPM ?>;
const dAnal  = <?= $chartAnalog ?>;
const ctx    = document.getElementById('chart').getContext('2d');

const gPPM  = ctx.createLinearGradient(0,0,0,200);
gPPM.addColorStop(0,'rgba(59,130,246,.25)');
gPPM.addColorStop(1,'rgba(59,130,246,0)');

const gAnal = ctx.createLinearGradient(0,0,0,200);
gAnal.addColorStop(0,'rgba(234,179,8,.25)');
gAnal.addColorStop(1,'rgba(234,179,8,0)');

const baseOpts = {
  responsive:true, maintainAspectRatio:false,
  plugins:{
    legend:{display:false},
    tooltip:{
      backgroundColor:'#1e293b', borderColor:'#334155', borderWidth:1,
      titleColor:'#94a3b8', bodyColor:'#f1f5f9', padding:10,
      titleFont:{family:"'JetBrains Mono',monospace",size:11},
      bodyFont:{family:"'JetBrains Mono',monospace",size:12}
    }
  },
  scales:{
    x:{
      ticks:{color:'#94a3b8',font:{family:"'JetBrains Mono',monospace",size:10},maxTicksLimit:8},
      grid:{color:'#f1f5f9'}
    },
    y:{
      ticks:{color:'#94a3b8',font:{family:"'JetBrains Mono',monospace",size:10}},
      grid:{color:'#f1f5f9'}
    }
  }
};

let activeChart = new Chart(ctx, {
  type:'line',
  data:{
    labels,
    datasets:[{
      data:dPPM,
      borderColor:'#3b82f6',
      backgroundColor:gPPM,
      borderWidth:2,
      pointRadius:3,
      pointBackgroundColor:'#3b82f6',
      tension:.4, fill:true
    }]
  },
  options:baseOpts
});

function switchChart(type, btn) {
  document.querySelectorAll('.tab-btn').forEach(b => {
    b.classList.remove('active','bg-white','border','border-slate-200','text-slate-700','font-medium');
    b.classList.add('text-slate-500');
  });
  btn.classList.add('active','bg-white','border','border-slate-200','text-slate-700','font-medium');
  btn.classList.remove('text-slate-500');
  const isPPM = type === 'ppm';
  activeChart.data.datasets[0].data            = isPPM ? dPPM : dAnal;
  activeChart.data.datasets[0].borderColor     = isPPM ? '#3b82f6' : '#eab308';
  activeChart.data.datasets[0].pointBackgroundColor = isPPM ? '#3b82f6' : '#eab308';
  activeChart.data.datasets[0].backgroundColor = isPPM ? gPPM : gAnal;
  activeChart.update('active');
}
<?php else: ?>
function switchChart() {}
<?php endif; ?>

// Auto refresh 5 detik
setTimeout(() => location.reload(), 5000);
</script>
</body>
</html>