<?php
/**
 * export_pdf.php
 * Génère un état de trésorerie en PDF via HTML+CSS imprimable
 * Compatible XAMPP sans librairie externe
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();

$pdo  = getPDO();
$user = currentUser();

// Données
$comptes = $pdo->query(
    "SELECT c.*,
            COALESCE(SUM(CASE WHEN f.type_flux='encaissement' AND f.statut='réalisé' THEN f.montant ELSE 0 END),0) AS enc_realise,
            COALESCE(SUM(CASE WHEN f.type_flux='decaissement' AND f.statut='réalisé' THEN f.montant ELSE 0 END),0) AS dec_realise
       FROM comptes c LEFT JOIN flux_previsionnels f ON f.id_compte=c.id
      WHERE c.actif=1 GROUP BY c.id ORDER BY c.nom_compte"
)->fetchAll();

$solde_consolide = 0;
foreach ($comptes as $c) $solde_consolide += $c['solde_initial']+$c['enc_realise']-$c['dec_realise'];

// Flux prévisionnels à 30j
$flux30 = $pdo->query(
    "SELECT f.*, c.nom_compte,
            ROUND(f.montant*f.probabilite/100,2) AS montant_pondere
       FROM flux_previsionnels f JOIN comptes c ON c.id=f.id_compte
      WHERE f.statut='prévu' AND f.date_prevue BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)
      ORDER BY f.date_prevue ASC LIMIT 30"
)->fetchAll();

$enc30 = array_sum(array_map(fn($r)=>$r['type_flux']==='encaissement'?$r['montant_pondere']:0, $flux30));
$dec30 = array_sum(array_map(fn($r)=>$r['type_flux']==='decaissement'?$r['montant_pondere']:0, $flux30));

// Journaliser
auditLog('EXPORT_PDF','flux_previsionnels',null,'Export PDF état de trésorerie');

function fcfa(float $n):string { return number_format($n,0,',',' ').' FCFA'; }
function sign(float $n):string { return $n>=0 ? '+'.fcfa($n) : '−'.fcfa(abs($n)); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>État de Trésorerie – TrésoFlow</title>
<style>
  @page { margin:15mm 12mm; }
  * { box-sizing:border-box; margin:0; padding:0; }
  body { font-family:Arial,Helvetica,sans-serif; font-size:10pt; color:#0f172a; }

  .header { display:flex; justify-content:space-between; align-items:flex-start;
            border-bottom:3px solid #4338ca; padding-bottom:12px; margin-bottom:20px; }
  .logo-block { display:flex; align-items:center; gap:10px; }
  .logo-box { width:42px; height:42px; background:#4338ca; border-radius:8px;
              display:flex; align-items:center; justify-content:center;
              color:#fff; font-size:18pt; font-weight:bold; }
  .logo-name { font-size:16pt; font-weight:bold; color:#1a1060; }
  .logo-sub  { font-size:8pt; color:#64748b; margin-top:2px; }
  .doc-info  { text-align:right; font-size:8.5pt; color:#475569; line-height:1.6; }
  .doc-info strong { color:#0f172a; font-size:10pt; }

  h2 { font-size:13pt; color:#1a1060; margin:16px 0 8px; border-left:4px solid #4338ca; padding-left:10px; }
  h3 { font-size:10pt; color:#334155; margin:12px 0 6px; }

  table { width:100%; border-collapse:collapse; margin-bottom:16px; }
  thead th {
    background:#1a1060; color:#fff; font-size:8.5pt;
    padding:7px 8px; text-align:left; font-weight:600;
  }
  tbody td { padding:6px 8px; font-size:9pt; border-bottom:1px solid #e2e8f0; }
  tbody tr:nth-child(even) td { background:#f8fafc; }
  tfoot td { padding:7px 8px; font-weight:bold; font-size:9.5pt;
             background:#e0e7ff; border-top:2px solid #4338ca; }

  .kpi-row { display:flex; gap:12px; margin-bottom:20px; }
  .kpi-box {
    flex:1; border:1.5px solid #e2e8f0; border-radius:8px;
    padding:12px 14px; background:#f8fafc;
  }
  .kpi-label { font-size:7.5pt; font-weight:600; text-transform:uppercase;
               letter-spacing:.04em; color:#64748b; margin-bottom:4px; }
  .kpi-val   { font-size:13pt; font-weight:bold; }
  .kpi-sub   { font-size:7.5pt; color:#94a3b8; margin-top:2px; }

  .pos { color:#059669; } .neg { color:#e11d48; }
  .enc { color:#059669; } .dec { color:#e11d48; }

  .alert-box {
    background:#fff1f2; border:1px solid #fecdd3;
    border-left:4px solid #e11d48; border-radius:6px;
    padding:10px 12px; font-size:9pt; color:#be123c; margin-bottom:16px;
  }

  .footer { margin-top:24px; padding-top:10px; border-top:1px solid #e2e8f0;
            font-size:7.5pt; color:#94a3b8; display:flex; justify-content:space-between; }

  .badge { display:inline-block; padding:2px 7px; border-radius:10px;
           font-size:7.5pt; font-weight:600; }
  .badge-enc { background:#d1fae5; color:#059669; }
  .badge-dec { background:#ffe4e6; color:#e11d48; }
  .badge-prevu   { background:#e0e7ff; color:#4338ca; }
  .badge-realise { background:#d1fae5; color:#059669; }

  @media print {
    body { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    .no-print { display:none; }
  }
</style>
</head>
<body>

<!-- Bouton impression (masqué à l'impression) -->
<div class="no-print" style="background:#1a1060;padding:12px 20px;display:flex;align-items:center;gap:16px;margin-bottom:0">
  <span style="color:#fff;font-weight:600;font-size:.95rem">📄 État de trésorerie – Aperçu avant impression</span>
  <button onclick="window.print()" style="background:#4338ca;color:#fff;border:none;padding:8px 20px;border-radius:6px;cursor:pointer;font-weight:600">
    🖨️ Imprimer / Enregistrer en PDF
  </button>
  <a href="dashboard_tresorerie.php" style="color:rgba(255,255,255,.6);font-size:.85rem;text-decoration:none">← Retour</a>
</div>

<!-- EN-TÊTE -->
<div style="padding:20px 24px">
<div class="header">
  <div class="logo-block">
    <div class="logo-box">₣</div>
    <div>
      <div class="logo-name">TrésoFlow</div>
      <div class="logo-sub">Plateforme de gestion de trésorerie prévisionnelle</div>
    </div>
  </div>
  <div class="doc-info">
    <strong>ÉTAT DE TRÉSORERIE PRÉVISIONNELLE</strong><br>
    Date d'édition : <?= date('d/m/Y à H:i') ?><br>
    Édité par : <?= htmlspecialchars($user['nom']) ?><br>
    Période de prévision : 30 jours
  </div>
</div>

<!-- KPI PRINCIPAUX -->
<div class="kpi-row">
  <div class="kpi-box">
    <div class="kpi-label">Solde consolidé</div>
    <div class="kpi-val <?= $solde_consolide>=0?'pos':'neg' ?>"><?= fcfa(abs($solde_consolide)) ?></div>
    <div class="kpi-sub"><?= count($comptes) ?> compte(s) actif(s)</div>
  </div>
  <div class="kpi-box">
    <div class="kpi-label">Encaissements attendus (30j)</div>
    <div class="kpi-val pos"><?= fcfa($enc30) ?></div>
    <div class="kpi-sub">Montants pondérés</div>
  </div>
  <div class="kpi-box">
    <div class="kpi-label">Décaissements prévus (30j)</div>
    <div class="kpi-val neg"><?= fcfa($dec30) ?></div>
    <div class="kpi-sub">Montants pondérés</div>
  </div>
  <div class="kpi-box">
    <?php $net30 = $solde_consolide + $enc30 - $dec30; ?>
    <div class="kpi-label">Solde prévisionnel J+30</div>
    <div class="kpi-val <?= $net30>=0?'pos':'neg' ?>"><?= fcfa(abs($net30)) ?></div>
    <div class="kpi-sub"><?= $net30>=0?'Position créditrice':'⚠ Position débitrice' ?></div>
  </div>
</div>

<?php if ($net30 < 0): ?>
<div class="alert-box">
  ⚠ <strong>Alerte de découvert :</strong> Le solde prévisionnel à 30 jours est déficitaire de <?= fcfa(abs($net30)) ?>.
  Des actions correctives sont recommandées (accélérer les encaissements ou reporter des décaissements).
</div>
<?php endif; ?>

<!-- TABLEAU DES COMPTES -->
<h2>Position par compte au <?= date('d/m/Y') ?></h2>
<table>
  <thead>
    <tr>
      <th>Compte</th><th>Type</th>
      <th style="text-align:right">Solde initial</th>
      <th style="text-align:right">Enc. réalisés</th>
      <th style="text-align:right">Déc. réalisés</th>
      <th style="text-align:right">Solde actuel</th>
    </tr>
  </thead>
  <tbody>
    <?php $tot=0; foreach ($comptes as $c):
      $s = $c['solde_initial']+$c['enc_realise']-$c['dec_realise']; $tot+=$s;
      $types = ['banque'=>'Banque','mobile_money'=>'Mobile Money','caisse'=>'Caisse'];
    ?>
    <tr>
      <td><?= htmlspecialchars($c['nom_compte']) ?></td>
      <td><?= $types[$c['type']]??$c['type'] ?></td>
      <td style="text-align:right"><?= fcfa($c['solde_initial']) ?></td>
      <td style="text-align:right;color:#059669">+<?= fcfa($c['enc_realise']) ?></td>
      <td style="text-align:right;color:#e11d48">−<?= fcfa($c['dec_realise']) ?></td>
      <td style="text-align:right;font-weight:bold;color:<?= $s>=0?'#059669':'#e11d48' ?>"><?= fcfa($s) ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
  <tfoot>
    <tr>
      <td colspan="5">TOTAL CONSOLIDÉ</td>
      <td style="text-align:right;color:<?= $tot>=0?'#059669':'#e11d48' ?>"><?= fcfa($tot) ?></td>
    </tr>
  </tfoot>
</table>

<!-- FLUX PRÉVISIONNELS 30J -->
<h2>Flux prévisionnels – 30 prochains jours</h2>
<?php if (empty($flux30)): ?>
<p style="color:#64748b;font-size:9pt;margin-bottom:16px">Aucun flux prévu dans les 30 prochains jours.</p>
<?php else: ?>
<table>
  <thead>
    <tr>
      <th>Date</th><th>Compte</th><th>Libellé</th><th>Type</th>
      <th style="text-align:right">Montant brut</th>
      <th style="text-align:center">Prob.</th>
      <th style="text-align:right">Montant pondéré</th>
      <th>Statut</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($flux30 as $f): $isEnc=$f['type_flux']==='encaissement'; ?>
    <tr>
      <td><?= (new DateTime($f['date_prevue']))->format('d/m/Y') ?></td>
      <td><?= htmlspecialchars($f['nom_compte']) ?></td>
      <td><?= htmlspecialchars($f['libelle']) ?></td>
      <td><span class="badge <?= $isEnc?'badge-enc':'badge-dec' ?>"><?= $isEnc?'↓ Enc.':'↑ Déc.' ?></span></td>
      <td style="text-align:right"><?= fcfa($f['montant']) ?></td>
      <td style="text-align:center"><?= $f['probabilite'] ?>%</td>
      <td style="text-align:right;font-weight:bold;color:<?= $isEnc?'#059669':'#e11d48' ?>">
        <?= $isEnc?'+':'−' ?><?= fcfa($f['montant_pondere']) ?>
      </td>
      <td><span class="badge badge-prevu"><?= htmlspecialchars($f['statut']) ?></span></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
  <tfoot>
    <tr>
      <td colspan="6">Total encaissements pondérés</td>
      <td style="text-align:right;color:#059669">+<?= fcfa($enc30) ?></td>
      <td></td>
    </tr>
    <tr>
      <td colspan="6">Total décaissements pondérés</td>
      <td style="text-align:right;color:#e11d48">−<?= fcfa($dec30) ?></td>
      <td></td>
    </tr>
    <tr style="background:#1a1060;color:#fff">
      <td colspan="6">SOLDE NET PRÉVISIONNEL (pondéré)</td>
      <td style="text-align:right;color:<?= ($enc30-$dec30)>=0?'#6ee7b7':'#fca5a5' ?>">
        <?= sign($enc30-$dec30) ?>
      </td>
      <td></td>
    </tr>
  </tfoot>
</table>
<?php endif; ?>

<!-- PIED DE PAGE -->
<div class="footer">
  <span>TrésoFlow – Plateforme de trésorerie prévisionnelle multi-comptes</span>
  <span>Document généré le <?= date('d/m/Y à H:i:s') ?> | Confidentiel</span>
</div>
</div><!-- /padding -->
</body>
</html>
