<?php
/**
 * dashboard_tresorerie.php
 * Tableau de bord – Trésorerie prévisionnelle multi-comptes
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();
$pdo = getPDO();

// ─── 1. Position de trésorerie actuelle par compte ───────────────────────────
$stmtComptes = $pdo->query(
    "SELECT c.id, c.nom_compte, c.type, c.solde_initial, c.devise,
            -- Encaissements réalisés
            COALESCE(SUM(CASE WHEN f.type_flux = 'encaissement' AND f.statut = 'réalisé' THEN f.montant ELSE 0 END), 0) AS total_enc_realise,
            -- Décaissements réalisés
            COALESCE(SUM(CASE WHEN f.type_flux = 'decaissement' AND f.statut = 'réalisé' THEN f.montant ELSE 0 END), 0) AS total_dec_realise
       FROM comptes c
       LEFT JOIN flux_previsionnels f ON f.id_compte = c.id
      WHERE c.actif = 1
      GROUP BY c.id
      ORDER BY c.nom_compte"
);
$comptes = $stmtComptes->fetchAll();

// Solde actuel réel = solde_initial + enc_réalisés − déc_réalisés
foreach ($comptes as &$c) {
    $c['solde_actuel'] = $c['solde_initial'] + $c['total_enc_realise'] - $c['total_dec_realise'];
}
unset($c);

// Solde consolidé aujourd'hui
$solde_consolide = array_sum(array_column($comptes, 'solde_actuel'));

// ─── 2. Flux prévisionnels sur 90 jours pour courbe ─────────────────────────
$stmtFlux90 = $pdo->prepare(
    "SELECT date_prevue, type_flux,
            ROUND(SUM(montant * probabilite / 100), 2) AS montant_pondere
       FROM flux_previsionnels
      WHERE statut = 'prévu'
        AND date_prevue BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)
      GROUP BY date_prevue, type_flux
      ORDER BY date_prevue ASC"
);
$stmtFlux90->execute();
$fluxRaw = $stmtFlux90->fetchAll();

// Indexer par date
$fluxParDate = [];
foreach ($fluxRaw as $row) {
    $d = $row['date_prevue'];
    if (!isset($fluxParDate[$d])) $fluxParDate[$d] = ['enc' => 0, 'dec' => 0];
    if ($row['type_flux'] === 'encaissement') $fluxParDate[$d]['enc'] += $row['montant_pondere'];
    else                                       $fluxParDate[$d]['dec'] += $row['montant_pondere'];
}

// Construire la courbe quotidienne
$labels     = [];
$soldes     = [];
$couleurs   = [];
$alertes    = [];
$soldeCourant = $solde_consolide;

for ($i = 0; $i <= 90; $i++) {
    $date = date('Y-m-d', strtotime("+$i days"));
    $label = date('d/m', strtotime($date));
    $enc  = $fluxParDate[$date]['enc'] ?? 0;
    $dec  = $fluxParDate[$date]['dec'] ?? 0;
    $soldeCourant = round($soldeCourant + $enc - $dec, 2);
    $labels[]   = $label;
    $soldes[]   = $soldeCourant;
    $couleurs[] = $soldeCourant < 0 ? 'rgba(225,29,72,0.85)' : 'rgba(5,150,105,0.85)';

    if ($soldeCourant < 0 && $i > 0) {
        $alertes[] = [
            'date'    => date('d/m/Y', strtotime($date)),
            'deficit' => $soldeCourant,
        ];
    }
}

// ─── 3. KPI 30 jours ─────────────────────────────────────────────────────────
$stmtKpi = $pdo->prepare(
    "SELECT type_flux,
            ROUND(SUM(montant * probabilite / 100), 2) AS total_pondere
       FROM flux_previsionnels
      WHERE statut = 'prévu'
        AND date_prevue BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
      GROUP BY type_flux"
);
$stmtKpi->execute();
$kpiRows  = $stmtKpi->fetchAll(PDO::FETCH_KEY_PAIR);
$enc30    = $kpiRows['encaissement'] ?? 0;
$dec30    = $kpiRows['decaissement'] ?? 0;
$joursDebiteurs = count(array_filter($soldes, fn($s) => $s < 0));

// ─── 4. Prévisionnel à 30 jours par compte ───────────────────────────────────
$stmtPrev30 = $pdo->prepare(
    "SELECT f.id_compte,
            ROUND(SUM(CASE WHEN f.type_flux='encaissement' THEN f.montant * f.probabilite / 100 ELSE 0 END), 2) AS enc30,
            ROUND(SUM(CASE WHEN f.type_flux='decaissement' THEN f.montant * f.probabilite / 100 ELSE 0 END), 2) AS dec30
       FROM flux_previsionnels f
      WHERE f.statut = 'prévu'
        AND f.date_prevue BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
      GROUP BY f.id_compte"
);
$stmtPrev30->execute();
$prev30 = [];
foreach ($stmtPrev30->fetchAll() as $row) {
    $prev30[$row['id_compte']] = $row;
}

foreach ($comptes as &$c) {
    $p = $prev30[$c['id']] ?? ['enc30' => 0, 'dec30' => 0];
    $c['solde_prev30'] = round($c['solde_actuel'] + $p['enc30'] - $p['dec30'], 2);
}
unset($c);

// ─── Helper formatage ────────────────────────────────────────────────────────
function fcfa(float $n): string {
    return number_format($n, 0, ',', ' ') . ' FCFA';
}
function signe(float $n): string {
    return $n >= 0 ? '+' . fcfa($n) : '−' . fcfa(abs($n));
}

$typeIcons = [
    'banque'       => 'bi-bank2',
    'mobile_money' => 'bi-phone',
    'caisse'       => 'bi-cash-coin',
];

$pageTitle = 'Tableau de bord';
include __DIR__ . '/includes/header.php';
?>

<!-- ── Page header ── -->
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <h1><i class="bi bi-speedometer2 me-2" style="font-size:1.4rem;color:var(--brand-500)"></i>Tableau de bord trésorerie</h1>
    <p>Position consolidée au <?= date('d/m/Y') ?> · Prévisions à 90 jours</p>
  </div>
  <a href="export_pdf.php" class="btn-outline-custom d-flex align-items-center gap-2" target="_blank"><i class="bi bi-file-pdf"></i> Export PDF</a>
  <a href="export_csv.php" class="btn-outline-custom d-flex align-items-center gap-2"><i class="bi bi-file-csv"></i> Export CSV</a>
  <a href="flux_create.php" class="btn-primary-custom d-flex align-items-center gap-2">
    <i class="bi bi-plus-circle"></i> Nouveau flux
  </a>
</div>

<!-- ── KPI Cards ─────────────────────────────────────────────────────────────── -->
<div class="row g-3 mb-4">

  <!-- Solde consolidé -->
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card <?= $solde_consolide >= 0 ? 'kpi-success' : 'kpi-danger' ?>">
      <div class="kpi-label">Solde consolidé aujourd'hui</div>
      <div class="kpi-value <?= $solde_consolide >= 0 ? 'solde-pos' : 'solde-neg' ?>">
        <?= fcfa(abs($solde_consolide)) ?>
      </div>
      <div class="kpi-sub"><?= count($comptes) ?> compte(s) actif(s)</div>
      <i class="bi bi-wallet2 kpi-icon"></i>
    </div>
  </div>

  <!-- Encaissements 30j -->
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card kpi-success">
      <div class="kpi-label">Encaissements attendus (30 j)</div>
      <div class="kpi-value solde-pos"><?= fcfa($enc30) ?></div>
      <div class="kpi-sub">Montants pondérés par probabilité</div>
      <i class="bi bi-arrow-down-circle kpi-icon"></i>
    </div>
  </div>

  <!-- Décaissements 30j -->
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card kpi-danger">
      <div class="kpi-label">Décaissements prévus (30 j)</div>
      <div class="kpi-value solde-neg"><?= fcfa($dec30) ?></div>
      <div class="kpi-sub">Échéances fournisseurs, salaires, impôts…</div>
      <i class="bi bi-arrow-up-circle kpi-icon"></i>
    </div>
  </div>

  <!-- Jours débiteurs -->
  <div class="col-sm-6 col-xl-3">
    <div class="kpi-card <?= $joursDebiteurs > 0 ? 'kpi-warning' : 'kpi-primary' ?>">
      <div class="kpi-label">Jours en position débitrice (90 j)</div>
      <div class="kpi-value" style="color:<?= $joursDebiteurs > 0 ? 'var(--amber-500)' : 'var(--brand-500)' ?>">
        <?= $joursDebiteurs ?> jour<?= $joursDebiteurs > 1 ? 's' : '' ?>
      </div>
      <div class="kpi-sub"><?= $joursDebiteurs === 0 ? 'Position créditrice sur tout l\'horizon' : 'Risque de découvert détecté' ?></div>
      <i class="bi bi-calendar-x kpi-icon"></i>
    </div>
  </div>

</div>

<!-- ── Courbe prévisionnelle + alertes ───────────────────────────────────────── -->
<div class="row g-4 mb-4">

  <!-- Graphique -->
  <div class="col-xl-8">
    <div class="card">
      <div class="card-header-custom">
        <div class="d-flex align-items-center gap-3">
          <div class="card-icon" style="background:var(--brand-100);color:var(--brand-700)">
            <i class="bi bi-graph-up"></i>
          </div>
          <h5>Courbe de trésorerie prévisionnelle – 90 jours</h5>
        </div>
        <div class="d-flex gap-3" style="font-size:.75rem">
          <span style="color:var(--emerald-600)"><i class="bi bi-circle-fill me-1"></i>Créditeur</span>
          <span style="color:var(--coral-600)"><i class="bi bi-circle-fill me-1"></i>Débiteur</span>
        </div>
      </div>
      <div class="card-body-custom">
        <div class="chart-wrapper">
          <canvas id="chartTresorerie"></canvas>
        </div>
        <p class="text-muted mt-3 mb-0" style="font-size:.75rem">
          <i class="bi bi-info-circle me-1"></i>
          Les soldes intègrent les flux pondérés par leur probabilité de réalisation. Solde de départ : <?= fcfa($solde_consolide) ?>.
        </p>
      </div>
    </div>
  </div>

  <!-- Alertes déficits -->
  <div class="col-xl-4">
    <div class="card h-100">
      <div class="card-header-custom">
        <div class="d-flex align-items-center gap-3">
          <div class="card-icon" style="background:var(--coral-100);color:var(--coral-600)">
            <i class="bi bi-exclamation-triangle"></i>
          </div>
          <h5>Alertes de découvert</h5>
        </div>
        <?php if (!empty($alertes)): ?>
        <span class="badge rounded-pill" style="background:var(--coral-600);color:#fff"><?= count($alertes) ?></span>
        <?php endif; ?>
      </div>
      <div class="card-body-custom" style="max-height:360px;overflow-y:auto">
        <?php if (empty($alertes)): ?>
        <div class="text-center py-4">
          <i class="bi bi-shield-check display-5 d-block mb-2" style="color:var(--emerald-600);opacity:.6"></i>
          <div style="font-size:.875rem;font-weight:600;color:var(--emerald-600)">Aucun découvert prévu</div>
          <div class="text-muted small mt-1">La position reste créditrice sur les 90 prochains jours.</div>
        </div>
        <?php else: ?>
          <?php foreach (array_slice($alertes, 0, 15) as $a): ?>
          <div class="alert-deficit">
            <strong><?= htmlspecialchars($a['date']) ?></strong>
            <div class="mt-1" style="color:var(--coral-600);font-weight:600">
              Déficit : <?= fcfa(abs($a['deficit'])) ?>
            </div>
          </div>
          <?php endforeach; ?>
          <?php if (count($alertes) > 15): ?>
          <div class="text-center text-muted small mt-2">
            + <?= count($alertes) - 15 ?> autre(s) jour(s) en déficit
          </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div><!-- /.row graphique -->

<!-- ── Tableau par compte ─────────────────────────────────────────────────────── -->
<div class="card">
  <div class="card-header-custom">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon" style="background:var(--amber-100);color:var(--amber-500)">
        <i class="bi bi-bank"></i>
      </div>
      <h5>Position par compte</h5>
    </div>
    <a href="flux_create.php" style="font-size:.82rem;color:var(--brand-500);text-decoration:none">
      <i class="bi bi-plus me-1"></i>Ajouter un flux
    </a>
  </div>
  <div style="overflow-x:auto">
    <table class="table-tresorerie w-100">
      <thead>
        <tr>
          <th>Compte</th>
          <th>Type</th>
          <th class="text-end">Solde initial</th>
          <th class="text-end">Mouvements réalisés</th>
          <th class="text-end">Solde actuel réel</th>
          <th class="text-end">Prévisionnel J+30</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($comptes as $c): ?>
        <?php
          $mouvements = $c['total_enc_realise'] - $c['total_dec_realise'];
          $iconClass  = $typeIcons[$c['type']] ?? 'bi-wallet';
          $types = ['banque' => 'Banque', 'mobile_money' => 'Mobile Money', 'caisse' => 'Caisse'];
        ?>
        <tr>
          <td>
            <div style="font-weight:600;font-size:.875rem"><?= htmlspecialchars($c['nom_compte']) ?></div>
          </td>
          <td>
            <span class="compte-type-icon">
              <i class="bi <?= $iconClass ?>"></i>
              <?= htmlspecialchars($types[$c['type']] ?? $c['type']) ?>
            </span>
          </td>
          <td class="text-end amt-neutral"><?= fcfa($c['solde_initial']) ?></td>
          <td class="text-end <?= $mouvements >= 0 ? 'amt-enc' : 'amt-dec' ?>">
            <?= signe($mouvements) ?>
          </td>
          <td class="text-end <?= $c['solde_actuel'] >= 0 ? 'solde-pos' : 'solde-neg' ?>">
            <?= fcfa($c['solde_actuel']) ?>
          </td>
          <td class="text-end <?= $c['solde_prev30'] >= 0 ? 'solde-pos' : 'solde-neg' ?>">
            <?= fcfa($c['solde_prev30']) ?>
            <?php if ($c['solde_prev30'] < $c['solde_actuel']): ?>
            <span class="ms-1" title="Baisse prévue" style="font-size:.8rem">↓</span>
            <?php elseif ($c['solde_prev30'] > $c['solde_actuel']): ?>
            <span class="ms-1" title="Hausse prévue" style="font-size:.8rem">↑</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="background:var(--neutral-50);font-weight:700">
          <td colspan="4" style="padding:12px 14px;font-family:var(--font-display)">TOTAL CONSOLIDÉ</td>
          <td class="text-end <?= $solde_consolide >= 0 ? 'solde-pos' : 'solde-neg' ?>" style="padding:12px 14px">
            <?= fcfa(abs($solde_consolide)) ?>
          </td>
          <?php
            $total_prev30 = array_sum(array_column($comptes, 'solde_prev30'));
          ?>
          <td class="text-end <?= $total_prev30 >= 0 ? 'solde-pos' : 'solde-neg' ?>" style="padding:12px 14px">
            <?= fcfa(abs($total_prev30)) ?>
          </td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<!-- ── Chart.js ─────────────────────────────────────────────────────────────── -->
<script>
(function () {
  const labels  = <?= json_encode($labels) ?>;
  const soldes  = <?= json_encode($soldes) ?>;
  const couleurs = <?= json_encode($couleurs) ?>;

  // Construire les segments colorés (vert/rouge selon valeur)
  const segmentColors = soldes.map(s =>
    s < 0 ? 'rgba(225,29,72,0.15)' : 'rgba(5,150,105,0.12)'
  );
  const borderColors = soldes.map(s =>
    s < 0 ? 'rgba(225,29,72,0.9)' : 'rgba(5,150,105,0.9)'
  );

  const zeroLine = {
    id: 'zeroLine',
    beforeDraw(chart) {
      const { ctx, scales: { y } } = chart;
      const zero = y.getPixelForValue(0);
      ctx.save();
      ctx.strokeStyle = 'rgba(100,116,139,0.3)';
      ctx.lineWidth   = 1.5;
      ctx.setLineDash([6, 4]);
      ctx.beginPath();
      ctx.moveTo(chart.chartArea.left, zero);
      ctx.lineTo(chart.chartArea.right, zero);
      ctx.stroke();
      ctx.restore();
    }
  };

  const ctx = document.getElementById('chartTresorerie').getContext('2d');

  new Chart(ctx, {
    type: 'line',
    data: {
      labels,
      datasets: [{
        label: 'Solde prévisionnel (FCFA)',
        data: soldes,
        borderColor: borderColors,
        backgroundColor: segmentColors,
        segment: {
          borderColor: ctx => soldes[ctx.p1DataIndex] < 0
            ? 'rgba(225,29,72,0.9)' : 'rgba(5,150,105,0.9)',
          backgroundColor: ctx => soldes[ctx.p1DataIndex] < 0
            ? 'rgba(225,29,72,0.08)' : 'rgba(5,150,105,0.08)',
        },
        borderWidth: 2.5,
        pointRadius: 0,
        pointHoverRadius: 5,
        pointHoverBackgroundColor: '#fff',
        pointHoverBorderWidth: 2,
        fill: true,
        tension: 0.35,
      }]
    },
    plugins: [zeroLine],
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#0f172a',
          titleColor: 'rgba(255,255,255,.7)',
          bodyColor: '#fff',
          padding: 12,
          cornerRadius: 8,
          callbacks: {
            label(ctx) {
              const v = ctx.parsed.y;
              const sign = v >= 0 ? '+ ' : '− ';
              const val = new Intl.NumberFormat('fr-SN').format(Math.abs(v));
              return ` ${sign}${val} FCFA`;
            }
          }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: {
            font: { size: 11 },
            color: 'rgba(100,116,139,.8)',
            maxTicksLimit: 15,
          }
        },
        y: {
          grid: {
            color: 'rgba(226,232,240,.7)',
            lineWidth: 1,
          },
          ticks: {
            font: { size: 11 },
            color: 'rgba(100,116,139,.8)',
            callback(v) {
              return new Intl.NumberFormat('fr-SN', { notation: 'compact' }).format(v) + ' F';
            }
          }
        }
      }
    }
  });
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
