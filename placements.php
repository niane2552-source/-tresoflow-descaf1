<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();
$pdo = getPDO();

// AJAX GET
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['get_placement'])) {
    header('Content-Type: application/json; charset=utf-8');
    $id   = filter_input(INPUT_GET, 'get_placement', FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare("SELECT * FROM placements WHERE id=:id");
    $stmt->execute([':id'=>$id]);
    $p = $stmt->fetch();
    if ($p) $p['taux_interet'] = round($p['taux_interet'] * 100, 4);
    echo json_encode($p ?: ['error'=>true]);
    exit;
}

// AJAX POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action  = $_POST['action'] ?? '';
    $id      = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    if ($action === 'delete' && $id) {
        $pdo->prepare("DELETE FROM placements WHERE id=:id")->execute([':id'=>$id]);
        echo json_encode(['success'=>true,'message'=>'Placement supprimé.']); exit;
    }
    if ($action === 'update_statut' && $id) {
        $s = $_POST['statut'] ?? '';
        if (!in_array($s,['actif','échu','annulé'])) { echo json_encode(['success'=>false,'errors'=>['Statut invalide.']]); exit; }
        $pdo->prepare("UPDATE placements SET statut=:s WHERE id=:id")->execute([':s'=>$s,':id'=>$id]);
        echo json_encode(['success'=>true,'message'=>'Statut mis à jour.']); exit;
    }

    $id_compte      = filter_input(INPUT_POST,'id_compte_source',FILTER_VALIDATE_INT);
    $type_placement = $_POST['type_placement'] ?? '';
    $montant        = filter_input(INPUT_POST,'montant',FILTER_VALIDATE_FLOAT);
    $taux           = filter_input(INPUT_POST,'taux_interet',FILTER_VALIDATE_FLOAT);
    $date_debut     = $_POST['date_debut']    ?? '';
    $date_echeance  = $_POST['date_echeance'] ?? '';

    $errors = [];
    if (!$id_compte)                                         $errors[] = "Compte source obligatoire.";
    if (!in_array($type_placement,['DAT','OPCVM','SICAV'])) $errors[] = "Type de placement invalide.";
    if (!$montant || $montant <= 0)                          $errors[] = "Montant invalide.";
    if ($taux === false || $taux < 0)                        $errors[] = "Taux invalide.";
    if (!$date_debut || !$date_echeance)                     $errors[] = "Dates obligatoires.";
    if ($date_debut && $date_echeance && $date_echeance <= $date_debut) $errors[] = "L'échéance doit être après le début.";

    if ($errors) { echo json_encode(['success'=>false,'errors'=>$errors]); exit; }

    $jours       = (strtotime($date_echeance) - strtotime($date_debut)) / 86400;
    $gain_attendu = round($montant * ($taux/100) * $jours / 360, 2);
    $taux_db      = $taux / 100;

    try {
        if ($action === 'create') {
            $pdo->prepare(
                "INSERT INTO placements (id_compte_source,type_placement,montant,taux_interet,date_debut,date_echeance,statut)
                 VALUES (:c,:t,:m,:tx,:dd,:de,'actif')"
            )->execute([':c'=>$id_compte,':t'=>$type_placement,':m'=>$montant,':tx'=>$taux_db,':dd'=>$date_debut,':de'=>$date_echeance]);
            echo json_encode(['success'=>true,'message'=>'Placement enregistré avec succès.','gain'=>$gain_attendu]);
        } elseif ($action === 'update' && $id) {
            $pdo->prepare(
                "UPDATE placements SET id_compte_source=:c,type_placement=:t,montant=:m,
                 taux_interet=:tx,date_debut=:dd,date_echeance=:de WHERE id=:id"
            )->execute([':c'=>$id_compte,':t'=>$type_placement,':m'=>$montant,':tx'=>$taux_db,':dd'=>$date_debut,':de'=>$date_echeance,':id'=>$id]);
            echo json_encode(['success'=>true,'message'=>'Placement mis à jour.','gain'=>$gain_attendu]);
        } else {
            echo json_encode(['success'=>false,'errors'=>['Action inconnue.']]);
        }
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'errors'=>['Erreur base de données : '.$e->getMessage()]]);
    }
    exit;
}

// Page HTML
$placements = $pdo->query(
    "SELECT p.*, c.nom_compte,
            ROUND(p.montant * p.taux_interet * DATEDIFF(p.date_echeance,p.date_debut)/360,2) AS gain_calcule,
            DATEDIFF(p.date_echeance,CURDATE()) AS jours_restants
       FROM placements p JOIN comptes c ON c.id=p.id_compte_source
      ORDER BY p.statut ASC, p.date_echeance ASC"
)->fetchAll();

$comptes = $pdo->query("SELECT id,nom_compte FROM comptes WHERE actif=1 ORDER BY nom_compte")->fetchAll();

$totalPlace=0; $totalGain=0;
foreach ($placements as $p) {
    if ($p['statut']==='actif') { $totalPlace+=$p['montant']; $totalGain+=$p['gain_calcule']; }
}

function fcfa(float $n):string { return number_format($n,0,',',' ').' FCFA'; }

$pageTitle='Placements financiers';
include __DIR__.'/includes/header.php';
?>

<div class="toast-container-custom" id="toastContainer"></div>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <p class="page-breadcrumb"><a href="dashboard_tresorerie.php">Tableau de bord</a> / Placements</p>
    <h1><i class="bi bi-graph-up-arrow me-2" style="font-size:1.4rem;color:var(--brand-500)"></i>Placements financiers</h1>
    <p>Gérez vos DAT, OPCVM et SICAV pour optimiser vos excédents.</p>
  </div>
  <button type="button" class="btn-primary-custom" id="btnNouveauPlacement">
    <i class="bi bi-plus-circle me-2"></i>Nouveau placement
  </button>
</div>

<!-- KPI -->
<div class="row g-3 mb-4">
  <div class="col-sm-4">
    <div class="kpi-card kpi-primary">
      <div class="kpi-label">Total placé (actifs)</div>
      <div class="kpi-value" style="color:var(--brand-500)"><?= fcfa($totalPlace) ?></div>
      <div class="kpi-sub"><?= count(array_filter($placements,fn($p)=>$p['statut']==='actif')) ?> placement(s) actif(s)</div>
      <i class="bi bi-safe kpi-icon"></i>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="kpi-card kpi-success">
      <div class="kpi-label">Gains attendus</div>
      <div class="kpi-value solde-pos"><?= fcfa($totalGain) ?></div>
      <div class="kpi-sub">Sur placements actifs</div>
      <i class="bi bi-piggy-bank kpi-icon"></i>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="kpi-card kpi-warning">
      <div class="kpi-label">Prochaine échéance</div>
      <?php $actifs=array_filter($placements,fn($p)=>$p['statut']==='actif'); $prochain=!empty($actifs)?reset($actifs):null; ?>
      <div class="kpi-value" style="color:var(--amber-500)">
        <?= $prochain ? (new DateTime($prochain['date_echeance']))->format('d/m/Y') : '—' ?>
      </div>
      <div class="kpi-sub"><?= $prochain ? htmlspecialchars($prochain['type_placement']) : 'Aucun' ?></div>
      <i class="bi bi-calendar-event kpi-icon"></i>
    </div>
  </div>
</div>

<!-- Tableau -->
<div class="card">
  <div class="card-header-custom">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon" style="background:var(--brand-100);color:var(--brand-700)"><i class="bi bi-graph-up"></i></div>
      <h5>Liste des placements</h5>
    </div>
  </div>
  <div style="overflow-x:auto">
    <?php if (empty($placements)): ?>
    <div class="text-center py-5">
      <i class="bi bi-safe display-4 d-block mb-3 opacity-25"></i>
      <div style="font-weight:600;color:var(--neutral-500)">Aucun placement enregistré</div>
      <button type="button" class="btn-primary-custom mt-3" id="btnNouveauPlacement2">
        <i class="bi bi-plus-circle me-2"></i>Créer un placement
      </button>
    </div>
    <?php else: ?>
    <table class="table-tresorerie w-100">
      <thead>
        <tr>
          <th>Type</th><th>Compte source</th><th class="text-end">Montant</th>
          <th class="text-center">Taux</th><th>Début</th><th>Échéance</th>
          <th class="text-center">Jours restants</th><th class="text-end">Gain attendu</th>
          <th class="text-center">Statut</th><th class="text-center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($placements as $p): $jr=(int)$p['jours_restants']; ?>
        <tr>
          <td><span class="badge-cat"><?= htmlspecialchars($p['type_placement']) ?></span></td>
          <td style="font-size:.85rem"><?= htmlspecialchars($p['nom_compte']) ?></td>
          <td class="text-end amt-neutral"><?= fcfa($p['montant']) ?></td>
          <td class="text-center" style="font-weight:600;color:var(--brand-700)"><?= number_format($p['taux_interet']*100,2) ?>%</td>
          <td style="font-size:.83rem"><?= (new DateTime($p['date_debut']))->format('d/m/Y') ?></td>
          <td style="font-size:.83rem"><?= (new DateTime($p['date_echeance']))->format('d/m/Y') ?></td>
          <td class="text-center">
            <?php if ($jr<0): ?><span class="badge-dec">Échu</span>
            <?php elseif ($jr<=7): ?><span style="color:var(--amber-500);font-weight:700">⚠ <?= $jr ?>j</span>
            <?php else: ?><?= $jr ?>j<?php endif; ?>
          </td>
          <td class="text-end solde-pos"><?= fcfa($p['gain_calcule']) ?></td>
          <td class="text-center">
            <select class="form-select form-select-sm statut-select" data-id="<?= $p['id'] ?>"
                    style="font-size:.75rem;width:auto;display:inline-block;border:none;font-weight:600">
              <option value="actif"  <?= $p['statut']==='actif' ?'selected':'' ?>>Actif</option>
              <option value="échu"   <?= $p['statut']==='échu'  ?'selected':'' ?>>Échu</option>
              <option value="annulé" <?= $p['statut']==='annulé'?'selected':'' ?>>Annulé</option>
            </select>
          </td>
          <td class="text-center" style="white-space:nowrap">
            <button type="button" class="btn btn-sm btn-light btn-edit-placement" data-id="<?= $p['id'] ?>">
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-light text-danger ms-1 btn-delete-placement" data-id="<?= $p['id'] ?>">
              <i class="bi bi-trash"></i>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- Modal -->
<div class="modal fade" id="placementModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:var(--radius);border:none;box-shadow:var(--shadow-lg)">
      <div class="modal-header" style="border-bottom:1px solid var(--neutral-200);padding:20px 24px">
        <h5 class="modal-title" id="placModalTitle" style="font-family:var(--font-display);font-weight:700">Nouveau placement</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="padding:24px">
        <div id="placError" class="alert alert-danger" style="display:none;border-radius:8px;font-size:.85rem"></div>
        <form id="placementForm" novalidate>
          <input type="hidden" id="placId"     name="id"     value="">
          <input type="hidden" id="placAction" name="action" value="create">

          <div class="mb-3">
            <label class="form-label">Compte source <span class="text-danger">*</span></label>
            <select class="form-select" id="plac_compte" name="id_compte_source" required>
              <option value="">— Sélectionner —</option>
              <?php foreach ($comptes as $c): ?>
              <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nom_compte']) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback">Veuillez choisir un compte.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Type de placement <span class="text-danger">*</span></label>
            <select class="form-select" id="plac_type" name="type_placement" required>
              <option value="">— Sélectionner —</option>
              <option value="DAT">DAT – Dépôt à Terme</option>
              <option value="OPCVM">OPCVM</option>
              <option value="SICAV">SICAV Monétaire</option>
            </select>
            <div class="invalid-feedback">Veuillez choisir un type.</div>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-7">
              <label class="form-label">Montant (FCFA) <span class="text-danger">*</span></label>
              <input type="number" class="form-control" id="plac_montant" name="montant" min="1" step="1" required placeholder="0">
              <div class="invalid-feedback">Montant invalide.</div>
            </div>
            <div class="col-5">
              <label class="form-label">Taux annuel (%) <span class="text-danger">*</span></label>
              <input type="number" class="form-control" id="plac_taux" name="taux_interet" min="0" max="100" step="0.01" required placeholder="5.50">
              <div class="invalid-feedback">Taux invalide.</div>
            </div>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-6">
              <label class="form-label">Date de début <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="plac_debut" name="date_debut" required>
              <div class="invalid-feedback">Date requise.</div>
            </div>
            <div class="col-6">
              <label class="form-label">Date d'échéance <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="plac_echeance" name="date_echeance" required>
              <div class="invalid-feedback">Date requise.</div>
            </div>
          </div>
          <div class="montant-pondere-box">
            <div>
              <div class="label">Gain attendu simulé</div>
              <div style="font-size:.72rem;color:var(--neutral-500);margin-top:2px">Montant × Taux × Jours / 360</div>
            </div>
            <div class="value solde-pos" id="gainSimule">0 FCFA</div>
          </div>
        </form>
      </div>
      <div class="modal-footer" style="border-top:1px solid var(--neutral-200);padding:16px 24px">
        <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">Annuler</button>
        <button type="button" class="btn-primary-custom ms-2" id="btnSavePlacement">
          <i class="bi bi-check2-circle me-2"></i>Enregistrer
        </button>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__.'/includes/footer.php'; ?>

<script>
// Tout le JS APRÈS footer.php qui charge Bootstrap
(function() {
  const modalEl = document.getElementById('placementModal');
  const modal   = new bootstrap.Modal(modalEl);

  function fmt(n) { return new Intl.NumberFormat('fr-SN').format(Math.round(n))+' FCFA'; }

  function calcGain() {
    const m  = parseFloat(document.getElementById('plac_montant').value)||0;
    const tx = parseFloat(document.getElementById('plac_taux').value)||0;
    const d1 = document.getElementById('plac_debut').value;
    const d2 = document.getElementById('plac_echeance').value;
    if (!d1||!d2||d2<=d1){document.getElementById('gainSimule').textContent='0 FCFA';return;}
    const j  = (new Date(d2)-new Date(d1))/86400000;
    document.getElementById('gainSimule').textContent = fmt(m*(tx/100)*j/360);
  }

  ['plac_montant','plac_taux','plac_debut','plac_echeance'].forEach(function(id){
    document.getElementById(id).addEventListener('input', calcGain);
  });

  function resetForm() {
    document.getElementById('placementForm').reset();
    document.getElementById('placementForm').classList.remove('was-validated');
    document.getElementById('placId').value     = '';
    document.getElementById('placAction').value = 'create';
    document.getElementById('placModalTitle').textContent = 'Nouveau placement';
    document.getElementById('placError').style.display   = 'none';
    document.getElementById('gainSimule').textContent     = '0 FCFA';
  }

  // Bouton "Nouveau placement"
  document.getElementById('btnNouveauPlacement').addEventListener('click', function(){
    resetForm(); modal.show();
  });
  var btn2 = document.getElementById('btnNouveauPlacement2');
  if (btn2) btn2.addEventListener('click', function(){ resetForm(); modal.show(); });

  // Boutons Modifier
  document.querySelectorAll('.btn-edit-placement').forEach(function(btn){
    btn.addEventListener('click', async function(){
      var id = this.dataset.id;
      var res  = await fetch('placements.php?get_placement='+id);
      var data = await res.json();
      if (data.error){ showToast('danger','Introuvable'); return; }
      resetForm();
      document.getElementById('placId').value        = data.id;
      document.getElementById('placAction').value    = 'update';
      document.getElementById('plac_compte').value   = data.id_compte_source;
      document.getElementById('plac_type').value     = data.type_placement;
      document.getElementById('plac_montant').value  = data.montant;
      document.getElementById('plac_taux').value     = data.taux_interet;
      document.getElementById('plac_debut').value    = data.date_debut;
      document.getElementById('plac_echeance').value = data.date_echeance;
      document.getElementById('placModalTitle').textContent = 'Modifier le placement';
      calcGain();
      modal.show();
    });
  });

  // Boutons Supprimer
  document.querySelectorAll('.btn-delete-placement').forEach(function(btn){
    btn.addEventListener('click', async function(){
      if (!confirm('Supprimer ce placement ?')) return;
      var fd = new FormData(); fd.append('action','delete'); fd.append('id',this.dataset.id);
      var res  = await fetch('placements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
      var data = await res.json();
      if (data.success){showToast('success',data.message);setTimeout(()=>location.reload(),900);}
      else showToast('danger',data.errors.join('<br>'));
    });
  });

  // Changement de statut
  document.querySelectorAll('.statut-select').forEach(function(sel){
    sel.addEventListener('change', async function(){
      var fd = new FormData();
      fd.append('action','update_statut'); fd.append('id',this.dataset.id); fd.append('statut',this.value);
      var res  = await fetch('placements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
      var data = await res.json();
      if (data.success) showToast('success',data.message);
      else showToast('danger',data.errors.join('<br>'));
    });
  });

  // Enregistrer
  document.getElementById('btnSavePlacement').addEventListener('click', async function(){
    var form = document.getElementById('placementForm');
    form.classList.add('was-validated');
    if (!form.checkValidity()) return;
    var btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Enregistrement…';
    var fd = new FormData(form);
    var res  = await fetch('placements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
    var data = await res.json();
    if (data.success){
      modal.hide(); showToast('success',data.message);
      setTimeout(()=>location.reload(),900);
    } else {
      document.getElementById('placError').innerHTML = data.errors.join('<br>');
      document.getElementById('placError').style.display = 'block';
    }
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-check2-circle me-2"></i>Enregistrer';
  });

  function showToast(type, msg) {
    var colors = {success:'var(--emerald-600)',danger:'var(--coral-600)'};
    var id = 'toast-'+Date.now();
    document.getElementById('toastContainer').insertAdjacentHTML('beforeend',
      '<div id="'+id+'" style="background:#fff;border:1.5px solid '+colors[type]+';border-left:5px solid '+colors[type]+';'+
      'border-radius:10px;padding:14px 18px;box-shadow:var(--shadow-lg);margin-bottom:10px;min-width:300px;font-size:.875rem">'+
      '<div style="font-weight:600;color:'+colors[type]+';margin-bottom:4px">'+(type==='success'?'✓ Succès':'✗ Erreur')+'</div>'+msg+'</div>');
    setTimeout(function(){ var el=document.getElementById(id); if(el)el.remove(); },4500);
  }
})();
</script>
