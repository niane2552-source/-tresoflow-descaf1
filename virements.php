<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();
$pdo = getPDO();

// AJAX POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';
    $id     = filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);

    if ($action === 'delete' && $id) {
        $check = $pdo->prepare("SELECT statut FROM virements_internes WHERE id=:id");
        $check->execute([':id'=>$id]);
        $v = $check->fetch();
        if ($v && $v['statut']==='validé') {
            echo json_encode(['success'=>false,'errors'=>['Impossible de supprimer un virement déjà validé.']]); exit;
        }
        $pdo->prepare("DELETE FROM virements_internes WHERE id=:id")->execute([':id'=>$id]);
        echo json_encode(['success'=>true,'message'=>'Virement supprimé.']); exit;
    }
    if ($action === 'valider' && $id) {
        $pdo->prepare("UPDATE virements_internes SET statut='validé' WHERE id=:id AND statut='en_attente'")->execute([':id'=>$id]);
        echo json_encode(['success'=>true,'message'=>'Virement validé avec succès.']); exit;
    }
    if ($action === 'rejeter' && $id) {
        $pdo->prepare("UPDATE virements_internes SET statut='rejeté' WHERE id=:id AND statut='en_attente'")->execute([':id'=>$id]);
        echo json_encode(['success'=>true,'message'=>'Virement rejeté.']); exit;
    }

    // Création
    $id_source = filter_input(INPUT_POST,'id_compte_source',FILTER_VALIDATE_INT);
    $id_dest   = filter_input(INPUT_POST,'id_compte_destination',FILTER_VALIDATE_INT);
    $montant   = filter_input(INPUT_POST,'montant',FILTER_VALIDATE_FLOAT);
    $date_v    = $_POST['date_virement'] ?? '';
    $motif     = trim($_POST['motif'] ?? '');

    $errors = [];
    if (!$id_source)             $errors[] = "Compte source obligatoire.";
    if (!$id_dest)               $errors[] = "Compte destination obligatoire.";
    if ($id_source && $id_dest && $id_source===$id_dest) $errors[] = "Source et destination doivent être différents.";
    if (!$montant || $montant<=0) $errors[] = "Montant invalide.";
    if (!$date_v)                $errors[] = "Date obligatoire.";

    if ($errors) { echo json_encode(['success'=>false,'errors'=>$errors]); exit; }

    try {
        $pdo->prepare(
            "INSERT INTO virements_internes (id_compte_source,id_compte_destination,montant,date_virement,motif,statut)
             VALUES (:s,:d,:m,:dv,:mo,'en_attente')"
        )->execute([':s'=>$id_source,':d'=>$id_dest,':m'=>$montant,':dv'=>$date_v,':mo'=>$motif]);
        echo json_encode(['success'=>true,'message'=>'Virement soumis. En attente de validation.','id'=>$pdo->lastInsertId()]);
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'errors'=>['Erreur base de données : '.$e->getMessage()]]);
    }
    exit;
}

// Page HTML
$virements = $pdo->query(
    "SELECT v.*, cs.nom_compte AS nom_source, cd.nom_compte AS nom_dest,
            cs.type AS type_source, cd.type AS type_dest
       FROM virements_internes v
       JOIN comptes cs ON cs.id=v.id_compte_source
       JOIN comptes cd ON cd.id=v.id_compte_destination
      ORDER BY v.date_virement DESC, v.id DESC"
)->fetchAll();

$comptes = $pdo->query("SELECT id,nom_compte,type FROM comptes WHERE actif=1 ORDER BY nom_compte")->fetchAll();

$nbAttente  = count(array_filter($virements,fn($v)=>$v['statut']==='en_attente'));
$nbValides  = count(array_filter($virements,fn($v)=>$v['statut']==='validé'));
$totalMonth = 0;
foreach ($virements as $v) {
    if ($v['statut']==='validé' && date('Y-m',strtotime($v['date_virement']))===date('Y-m'))
        $totalMonth += $v['montant'];
}

function fcfa(float $n):string { return number_format($n,0,',',' ').' FCFA'; }
$typeIcons = ['banque'=>'bi-bank2','mobile_money'=>'bi-phone','caisse'=>'bi-cash-coin'];

$pageTitle='Virements internes';
include __DIR__.'/includes/header.php';
?>

<div class="toast-container-custom" id="toastContainer"></div>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <p class="page-breadcrumb"><a href="dashboard_tresorerie.php">Tableau de bord</a> / Virements</p>
    <h1><i class="bi bi-arrow-left-right me-2" style="font-size:1.4rem;color:var(--brand-500)"></i>Virements internes</h1>
    <p>Transférez des fonds entre vos comptes avec workflow de validation.</p>
  </div>
  <button type="button" class="btn-primary-custom" id="btnNouveauVirement">
    <i class="bi bi-plus-circle me-2"></i>Nouveau virement
  </button>
</div>

<!-- KPI -->
<div class="row g-3 mb-4">
  <div class="col-sm-4">
    <div class="kpi-card kpi-warning">
      <div class="kpi-label">En attente de validation</div>
      <div class="kpi-value" style="color:var(--amber-500)"><?= $nbAttente ?></div>
      <div class="kpi-sub">Virement(s) à traiter</div>
      <i class="bi bi-clock-history kpi-icon"></i>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="kpi-card kpi-success">
      <div class="kpi-label">Virements validés</div>
      <div class="kpi-value solde-pos"><?= $nbValides ?></div>
      <div class="kpi-sub">Depuis le début</div>
      <i class="bi bi-check-circle kpi-icon"></i>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="kpi-card kpi-primary">
      <div class="kpi-label">Volume ce mois (validés)</div>
      <div class="kpi-value" style="color:var(--brand-500)"><?= fcfa($totalMonth) ?></div>
      <div class="kpi-sub"><?= date('F Y') ?></div>
      <i class="bi bi-arrow-left-right kpi-icon"></i>
    </div>
  </div>
</div>

<!-- Tableau -->
<div class="card">
  <div class="card-header-custom">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon" style="background:var(--brand-100);color:var(--brand-700)"><i class="bi bi-arrow-left-right"></i></div>
      <h5>Historique des virements</h5>
    </div>
  </div>
  <div style="overflow-x:auto">
    <?php if (empty($virements)): ?>
    <div class="text-center py-5">
      <i class="bi bi-arrow-left-right display-4 d-block mb-3 opacity-25"></i>
      <div style="font-weight:600;color:var(--neutral-500)">Aucun virement enregistré</div>
      <button type="button" class="btn-primary-custom mt-3" id="btnNouveauVirement2">
        <i class="bi bi-plus-circle me-2"></i>Créer un virement
      </button>
    </div>
    <?php else: ?>
    <table class="table-tresorerie w-100">
      <thead>
        <tr>
          <th>#</th><th>Source</th><th></th><th>Destination</th>
          <th class="text-end">Montant</th><th>Date</th><th>Motif</th>
          <th class="text-center">Statut</th><th class="text-center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $sBg  = ['en_attente'=>'var(--amber-100)','validé'=>'var(--emerald-100)','rejeté'=>'var(--coral-100)'];
        $sTxt = ['en_attente'=>'var(--amber-500)','validé'=>'var(--emerald-600)','rejeté'=>'var(--coral-600)'];
        $sLbl = ['en_attente'=>'En attente','validé'=>'Validé','rejeté'=>'Rejeté'];
        foreach ($virements as $v): ?>
        <tr>
          <td style="color:var(--neutral-500);font-size:.78rem"><?= $v['id'] ?></td>
          <td>
            <div class="d-flex align-items-center gap-2">
              <i class="bi <?= $typeIcons[$v['type_source']]??'bi-wallet' ?>" style="color:var(--neutral-500)"></i>
              <span style="font-size:.85rem;font-weight:500"><?= htmlspecialchars($v['nom_source']) ?></span>
            </div>
          </td>
          <td class="text-center" style="color:var(--brand-500);font-size:1.1rem">→</td>
          <td>
            <div class="d-flex align-items-center gap-2">
              <i class="bi <?= $typeIcons[$v['type_dest']]??'bi-wallet' ?>" style="color:var(--neutral-500)"></i>
              <span style="font-size:.85rem;font-weight:500"><?= htmlspecialchars($v['nom_dest']) ?></span>
            </div>
          </td>
          <td class="text-end amt-neutral"><?= fcfa($v['montant']) ?></td>
          <td style="font-size:.83rem;white-space:nowrap"><?= (new DateTime($v['date_virement']))->format('d/m/Y') ?></td>
          <td style="font-size:.82rem;color:var(--neutral-500)"><?= htmlspecialchars($v['motif']?:'—') ?></td>
          <td class="text-center">
            <span style="background:<?= $sBg[$v['statut']]??'var(--neutral-100)' ?>;
              color:<?= $sTxt[$v['statut']]??'var(--neutral-500)' ?>;
              font-size:.73rem;font-weight:700;padding:3px 10px;border-radius:20px">
              <?= $sLbl[$v['statut']]??$v['statut'] ?>
            </span>
          </td>
          <td class="text-center" style="white-space:nowrap">
            <?php if ($v['statut']==='en_attente'): ?>
            <button type="button" class="btn btn-sm btn-success me-1 btn-valider" data-id="<?= $v['id'] ?>">
              <i class="bi bi-check-lg"></i>
            </button>
            <button type="button" class="btn btn-sm btn-danger me-1 btn-rejeter" data-id="<?= $v['id'] ?>">
              <i class="bi bi-x-lg"></i>
            </button>
            <?php endif; ?>
            <?php if ($v['statut']!=='validé'): ?>
            <button type="button" class="btn btn-sm btn-light text-danger btn-delete-virement" data-id="<?= $v['id'] ?>">
              <i class="bi bi-trash"></i>
            </button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- Modal -->
<div class="modal fade" id="virementModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:var(--radius);border:none;box-shadow:var(--shadow-lg)">
      <div class="modal-header" style="border-bottom:1px solid var(--neutral-200);padding:20px 24px">
        <h5 class="modal-title" style="font-family:var(--font-display);font-weight:700">Nouveau virement interne</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="padding:24px">
        <div id="virError" class="alert alert-danger" style="display:none;border-radius:8px;font-size:.85rem"></div>
        <form id="virementForm" novalidate>
          <input type="hidden" name="action" value="create">

          <div class="mb-3">
            <label class="form-label">Compte source <span class="text-danger">*</span></label>
            <select class="form-select" id="vir_source" name="id_compte_source" required>
              <option value="">— Sélectionner —</option>
              <?php foreach ($comptes as $c): ?>
              <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nom_compte']) ?> (<?= $c['type'] ?>)</option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback">Veuillez choisir le compte source.</div>
          </div>

          <div class="text-center my-2" style="font-size:1.5rem;color:var(--brand-500)">↓</div>

          <div class="mb-3">
            <label class="form-label">Compte destination <span class="text-danger">*</span></label>
            <select class="form-select" id="vir_dest" name="id_compte_destination" required>
              <option value="">— Sélectionner —</option>
              <?php foreach ($comptes as $c): ?>
              <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nom_compte']) ?> (<?= $c['type'] ?>)</option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback">Veuillez choisir le compte destination.</div>
            <div id="sameAccountError" class="text-danger small mt-1" style="display:none">
              ⚠ Source et destination doivent être différents.
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-7">
              <label class="form-label">Montant (FCFA) <span class="text-danger">*</span></label>
              <input type="number" class="form-control" name="montant" min="1" step="1" required placeholder="0">
              <div class="invalid-feedback">Montant invalide.</div>
            </div>
            <div class="col-5">
              <label class="form-label">Date <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="vir_date" name="date_virement" required>
              <div class="invalid-feedback">Date requise.</div>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label">Motif (optionnel)</label>
            <input type="text" class="form-control" name="motif"
                   placeholder="Ex : Cash pooling – approvisionnement caisse" maxlength="255">
          </div>

          <div class="alert alert-info" style="font-size:.82rem;border-radius:8px">
            <i class="bi bi-info-circle me-2"></i>
            Le virement sera en statut <strong>En attente</strong> jusqu'à validation par un responsable.
          </div>
        </form>
      </div>
      <div class="modal-footer" style="border-top:1px solid var(--neutral-200);padding:16px 24px">
        <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">Annuler</button>
        <button type="button" class="btn-primary-custom ms-2" id="btnSaveVirement">
          <i class="bi bi-send me-2"></i>Soumettre
        </button>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__.'/includes/footer.php'; ?>

<script>
(function() {
  var modalEl = document.getElementById('virementModal');
  var modal   = new bootstrap.Modal(modalEl);

  function resetForm() {
    var form = document.getElementById('virementForm');
    form.reset();
    form.classList.remove('was-validated');
    document.getElementById('virError').style.display       = 'none';
    document.getElementById('sameAccountError').style.display = 'none';
    document.getElementById('vir_date').value = new Date().toISOString().split('T')[0];
  }

  function checkSame() {
    var s = document.getElementById('vir_source').value;
    var d = document.getElementById('vir_dest').value;
    document.getElementById('sameAccountError').style.display = (s && d && s===d) ? 'block' : 'none';
  }

  document.getElementById('vir_source').addEventListener('change', checkSame);
  document.getElementById('vir_dest').addEventListener('change', checkSame);

  document.getElementById('btnNouveauVirement').addEventListener('click', function(){
    resetForm(); modal.show();
  });
  var btn2 = document.getElementById('btnNouveauVirement2');
  if (btn2) btn2.addEventListener('click', function(){ resetForm(); modal.show(); });

  document.getElementById('btnSaveVirement').addEventListener('click', async function(){
    var form = document.getElementById('virementForm');
    form.classList.add('was-validated');
    var s = document.getElementById('vir_source').value;
    var d = document.getElementById('vir_dest').value;
    if (s && d && s===d) { document.getElementById('sameAccountError').style.display='block'; return; }
    if (!form.checkValidity()) return;

    var btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Envoi…';

    var fd = new FormData(form);
    var res  = await fetch('virements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
    var data = await res.json();

    if (data.success) {
      modal.hide(); showToast('success',data.message);
      setTimeout(function(){location.reload();},900);
    } else {
      document.getElementById('virError').innerHTML = data.errors.join('<br>');
      document.getElementById('virError').style.display = 'block';
    }
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-send me-2"></i>Soumettre';
  });

  // Valider
  document.querySelectorAll('.btn-valider').forEach(function(btn){
    btn.addEventListener('click', async function(){
      if (!confirm('Valider ce virement ?')) return;
      var fd = new FormData(); fd.append('action','valider'); fd.append('id',this.dataset.id);
      var res  = await fetch('virements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
      var data = await res.json();
      if (data.success){showToast('success',data.message);setTimeout(()=>location.reload(),900);}
      else showToast('danger',data.errors.join('<br>'));
    });
  });

  // Rejeter
  document.querySelectorAll('.btn-rejeter').forEach(function(btn){
    btn.addEventListener('click', async function(){
      if (!confirm('Rejeter ce virement ?')) return;
      var fd = new FormData(); fd.append('action','rejeter'); fd.append('id',this.dataset.id);
      var res  = await fetch('virements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
      var data = await res.json();
      if (data.success){showToast('success',data.message);setTimeout(()=>location.reload(),900);}
      else showToast('danger',data.errors.join('<br>'));
    });
  });

  // Supprimer
  document.querySelectorAll('.btn-delete-virement').forEach(function(btn){
    btn.addEventListener('click', async function(){
      if (!confirm('Supprimer ce virement ?')) return;
      var fd = new FormData(); fd.append('action','delete'); fd.append('id',this.dataset.id);
      var res  = await fetch('virements.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
      var data = await res.json();
      if (data.success){showToast('success',data.message);setTimeout(()=>location.reload(),900);}
      else showToast('danger',data.errors.join('<br>'));
    });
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
