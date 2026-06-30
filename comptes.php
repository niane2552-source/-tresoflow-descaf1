<?php
/**
 * comptes.php – Gestion des comptes (CRUD complet, bugs corrigés)
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();
$pdo = getPDO();

// ─── AJAX GET : récupérer un compte pour édition ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['get_compte'])) {
    header('Content-Type: application/json; charset=utf-8');
    $id   = filter_input(INPUT_GET, 'get_compte', FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare("SELECT * FROM comptes WHERE id = :id");
    $stmt->execute([':id' => $id]);
    $c = $stmt->fetch();
    echo json_encode($c ?: ['error' => 'Introuvable']);
    exit;
}

// ─── AJAX POST : créer / modifier / supprimer ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');

    $action     = $_POST['action']      ?? '';
    $id         = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $nom        = trim($_POST['nom_compte']    ?? '');
    $type       = $_POST['type']               ?? '';
    $numero     = trim($_POST['numero_compte'] ?? '');
    $solde      = filter_input(INPUT_POST, 'solde_initial', FILTER_VALIDATE_FLOAT);
    $devise     = trim($_POST['devise']        ?? 'FCFA');
    $actif      = isset($_POST['actif']) ? 1 : 0;

    // Suppression
    if ($action === 'delete' && $id) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM flux_previsionnels WHERE id_compte = :id");
        $check->execute([':id' => $id]);
        if ($check->fetchColumn() > 0) {
            echo json_encode(['success' => false, 'errors' => ['Ce compte a des flux associés, impossible de le supprimer.']]);
            exit;
        }
        $pdo->prepare("DELETE FROM comptes WHERE id = :id")->execute([':id' => $id]);
        echo json_encode(['success' => true, 'message' => 'Compte supprimé avec succès.']);
        exit;
    }

    // Validation
    $errors = [];
    if ($nom === '')                                               $errors[] = "Le nom du compte est obligatoire.";
    if (!in_array($type, ['banque', 'mobile_money', 'caisse']))   $errors[] = "Type de compte invalide.";
    if ($solde === false || $solde === null)                       $errors[] = "Le solde initial est invalide.";

    if ($errors) { echo json_encode(['success' => false, 'errors' => $errors]); exit; }

    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare(
                "INSERT INTO comptes (nom_compte, type, numero_compte, solde_initial, devise, actif)
                 VALUES (:nom, :type, :numero, :solde, :devise, :actif)"
            );
            $stmt->execute([':nom'=>$nom,':type'=>$type,':numero'=>$numero,
                            ':solde'=>$solde,':devise'=>$devise,':actif'=>$actif]);
            echo json_encode(['success'=>true,'message'=>'Compte créé avec succès.','id'=>$pdo->lastInsertId()]);

        } elseif ($action === 'update' && $id) {
            $stmt = $pdo->prepare(
                "UPDATE comptes SET nom_compte=:nom, type=:type, numero_compte=:numero,
                 solde_initial=:solde, devise=:devise, actif=:actif WHERE id=:id"
            );
            $stmt->execute([':nom'=>$nom,':type'=>$type,':numero'=>$numero,
                            ':solde'=>$solde,':devise'=>$devise,':actif'=>$actif,':id'=>$id]);
            echo json_encode(['success' => true, 'message' => 'Compte mis à jour avec succès.']);

        } else {
            echo json_encode(['success' => false, 'errors' => ['Action inconnue.']]);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'errors' => ['Erreur base de données : ' . $e->getMessage()]]);
    }
    exit;
}

// ─── Chargement des données ───────────────────────────────────────────────────
$comptes = $pdo->query(
    "SELECT c.*,
            COALESCE(SUM(CASE WHEN f.type_flux='encaissement' AND f.statut='réalisé' THEN f.montant ELSE 0 END),0) AS enc_realise,
            COALESCE(SUM(CASE WHEN f.type_flux='decaissement' AND f.statut='réalisé' THEN f.montant ELSE 0 END),0) AS dec_realise,
            COUNT(f.id) AS nb_flux
       FROM comptes c
       LEFT JOIN flux_previsionnels f ON f.id_compte = c.id
      GROUP BY c.id
      ORDER BY c.actif DESC, c.nom_compte"
)->fetchAll();

$typeIcons  = ['banque'=>'bi-bank2','mobile_money'=>'bi-phone','caisse'=>'bi-cash-coin'];
$typeLabels = ['banque'=>'Banque','mobile_money'=>'Mobile Money','caisse'=>'Caisse'];

function fcfa(float $n): string {
    return number_format($n, 0, ',', ' ') . ' FCFA';
}

$pageTitle = 'Comptes';
include __DIR__ . '/includes/header.php';
?>

<div class="toast-container-custom" id="toastContainer"></div>

<!-- Page header -->
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <p class="page-breadcrumb"><a href="dashboard_tresorerie.php">Tableau de bord</a> / Comptes</p>
    <h1><i class="bi bi-bank me-2" style="font-size:1.4rem;color:var(--brand-500)"></i>Gestion des comptes</h1>
    <p>Centralisez vos comptes bancaires, mobile money et caisses.</p>
  </div>
  <button type="button" class="btn-primary-custom" id="btnNouveauCompte">
    <i class="bi bi-plus-circle me-2"></i>Nouveau compte
  </button>
</div>

<!-- Cards comptes -->
<div class="row g-3 mb-4">
  <?php foreach ($comptes as $c):
    $solde = $c['solde_initial'] + $c['enc_realise'] - $c['dec_realise'];
    $icon  = $typeIcons[$c['type']] ?? 'bi-wallet';
    $label = $typeLabels[$c['type']] ?? $c['type'];
  ?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100" style="<?= !$c['actif'] ? 'opacity:.6' : '' ?>">
      <div class="card-body-custom">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="d-flex align-items-center gap-3">
            <div class="card-icon" style="background:var(--brand-100);color:var(--brand-700);width:44px;height:44px;font-size:1.2rem">
              <i class="bi <?= $icon ?>"></i>
            </div>
            <div>
              <div style="font-weight:700;font-size:.95rem"><?= htmlspecialchars($c['nom_compte']) ?></div>
              <div class="mt-1">
                <span class="compte-type-icon"><?= $label ?></span>
                <?= $c['actif']
                    ? '<span class="badge-enc ms-2">Actif</span>'
                    : '<span class="badge-dec ms-2">Inactif</span>' ?>
              </div>
            </div>
          </div>
          <div class="d-flex gap-1">
            <button type="button" class="btn btn-sm btn-light btn-edit-compte"
                    data-id="<?= $c['id'] ?>" title="Modifier">
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-light text-danger btn-delete-compte"
                    data-id="<?= $c['id'] ?>"
                    data-nom="<?= htmlspecialchars($c['nom_compte'], ENT_QUOTES) ?>"
                    title="Supprimer">
              <i class="bi bi-trash"></i>
            </button>
          </div>
        </div>

        <?php if ($c['numero_compte']): ?>
        <div class="mb-3" style="font-size:.78rem;color:var(--neutral-500);font-family:monospace;word-break:break-all">
          <?= htmlspecialchars($c['numero_compte']) ?>
        </div>
        <?php endif; ?>

        <div class="montant-pondere-box">
          <div>
            <div class="label">Solde actuel</div>
            <div style="font-size:.72rem;color:var(--neutral-500);margin-top:2px">Mouvements réalisés inclus</div>
          </div>
          <div class="value <?= $solde >= 0 ? 'solde-pos' : 'solde-neg' ?>"><?= fcfa($solde) ?></div>
        </div>

        <div class="d-flex justify-content-between mt-3" style="font-size:.78rem;color:var(--neutral-500)">
          <span>Solde initial : <strong><?= fcfa($c['solde_initial']) ?></strong></span>
          <span><?= (int)$c['nb_flux'] ?> flux</span>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>

  <?php if (empty($comptes)): ?>
  <div class="col-12">
    <div class="card">
      <div class="card-body-custom text-center py-5">
        <i class="bi bi-bank display-4 d-block mb-3 opacity-25"></i>
        <div style="font-weight:600;color:var(--neutral-500)">Aucun compte configuré</div>
        <p class="text-muted small mt-1">Commencez par ajouter votre premier compte.</p>
        <button type="button" class="btn-primary-custom mt-2" id="btnNouveauCompte2">
          <i class="bi bi-plus-circle me-2"></i>Ajouter un compte
        </button>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- Tableau récapitulatif -->
<?php if (!empty($comptes)): ?>
<div class="card">
  <div class="card-header-custom">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon" style="background:var(--amber-100);color:var(--amber-500)">
        <i class="bi bi-table"></i>
      </div>
      <h5>Récapitulatif consolidé</h5>
    </div>
  </div>
  <div style="overflow-x:auto">
    <table class="table-tresorerie w-100">
      <thead>
        <tr>
          <th>Compte</th><th>Type</th>
          <th class="text-end">Solde initial</th>
          <th class="text-end">Enc. réalisés</th>
          <th class="text-end">Déc. réalisés</th>
          <th class="text-end">Solde actuel</th>
          <th class="text-center">Statut</th>
        </tr>
      </thead>
      <tbody>
        <?php $totalInit=0; $totalSolde=0;
        foreach ($comptes as $c):
          $solde = $c['solde_initial'] + $c['enc_realise'] - $c['dec_realise'];
          $totalInit  += $c['solde_initial'];
          $totalSolde += $solde;
        ?>
        <tr>
          <td>
            <strong><?= htmlspecialchars($c['nom_compte']) ?></strong><br>
            <span style="font-size:.72rem;color:var(--neutral-500);font-family:monospace">
              <?= htmlspecialchars($c['numero_compte'] ?? '—') ?>
            </span>
          </td>
          <td>
            <span class="compte-type-icon">
              <i class="bi <?= $typeIcons[$c['type']] ?? 'bi-wallet' ?>"></i>
              <?= $typeLabels[$c['type']] ?? '' ?>
            </span>
          </td>
          <td class="text-end amt-neutral"><?= fcfa($c['solde_initial']) ?></td>
          <td class="text-end amt-enc">+<?= fcfa($c['enc_realise']) ?></td>
          <td class="text-end amt-dec">−<?= fcfa($c['dec_realise']) ?></td>
          <td class="text-end <?= $solde>=0?'solde-pos':'solde-neg' ?>"><?= fcfa($solde) ?></td>
          <td class="text-center">
            <?= $c['actif']
                ? '<span class="badge-enc">Actif</span>'
                : '<span class="badge-dec">Inactif</span>' ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="background:var(--neutral-50);font-weight:700">
          <td colspan="2" style="padding:12px 14px;font-family:var(--font-display)">TOTAL</td>
          <td class="text-end amt-neutral" style="padding:12px 14px"><?= fcfa($totalInit) ?></td>
          <td colspan="2"></td>
          <td class="text-end <?= $totalSolde>=0?'solde-pos':'solde-neg' ?>" style="padding:12px 14px">
            <?= fcfa($totalSolde) ?>
          </td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- ── Modal Créer / Modifier ── -->
<div class="modal fade" id="compteModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:var(--radius);border:none;box-shadow:var(--shadow-lg)">
      <div class="modal-header" style="border-bottom:1px solid var(--neutral-200);padding:20px 24px">
        <h5 class="modal-title" id="modalTitle" style="font-family:var(--font-display);font-weight:700">
          Nouveau compte
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
      </div>
      <div class="modal-body" style="padding:24px">
        <div id="modalError" class="alert alert-danger" style="display:none;font-size:.85rem;border-radius:8px"></div>
        <form id="compteForm" novalidate>
          <input type="hidden" id="compteId"     name="id"     value="">
          <input type="hidden" id="compteAction" name="action" value="create">

          <div class="mb-3">
            <label class="form-label" for="nom_compte">
              Nom du compte <span class="text-danger">*</span>
            </label>
            <input type="text" class="form-control" id="nom_compte" name="nom_compte"
                   placeholder="Ex : CBAO Compte Principal" maxlength="100" required>
            <div class="invalid-feedback">Le nom est obligatoire.</div>
          </div>

          <div class="mb-3">
            <label class="form-label" for="type">Type <span class="text-danger">*</span></label>
            <select class="form-select" id="type" name="type" required>
              <option value="">— Sélectionner —</option>
              <option value="banque">Banque</option>
              <option value="mobile_money">Mobile Money (Wave, Orange Money…)</option>
              <option value="caisse">Caisse</option>
            </select>
            <div class="invalid-feedback">Veuillez choisir un type.</div>
          </div>

          <div class="mb-3">
            <label class="form-label" for="numero_compte">Numéro / identifiant du compte</label>
            <input type="text" class="form-control" id="numero_compte" name="numero_compte"
                   placeholder="Ex : SN021-00123-456789" maxlength="50">
          </div>

          <div class="row g-3 mb-3">
            <div class="col-8">
              <label class="form-label" for="solde_initial">
                Solde initial (FCFA) <span class="text-danger">*</span>
              </label>
              <input type="number" class="form-control" id="solde_initial" name="solde_initial"
                     placeholder="0" min="0" step="1" value="0" required>
              <div class="invalid-feedback">Solde invalide.</div>
            </div>
            <div class="col-4">
              <label class="form-label" for="devise">Devise</label>
              <input type="text" class="form-control" id="devise" name="devise"
                     value="FCFA" maxlength="10">
            </div>
          </div>

          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="actif" name="actif" value="1" checked>
            <label class="form-check-label" for="actif" style="font-size:.875rem">
              Compte actif (visible dans les listes)
            </label>
          </div>
        </form>
      </div>
      <div class="modal-footer" style="border-top:1px solid var(--neutral-200);padding:16px 24px">
        <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">Annuler</button>
        <button type="button" class="btn-primary-custom ms-2" id="btnSaveCompte">
          <i class="bi bi-check2-circle me-2"></i>Enregistrer
        </button>
      </div>
    </div>
  </div>
</div>

<script>
// Initialisation APRÈS chargement complet du DOM + Bootstrap
document.addEventListener('DOMContentLoaded', function () {

  const modalEl  = document.getElementById('compteModal');
  const modal    = new bootstrap.Modal(modalEl);

  // ── Réinitialiser le formulaire ────────────────────────────────
  function resetForm() {
    const form = document.getElementById('compteForm');
    form.reset();
    form.classList.remove('was-validated');
    document.getElementById('compteId').value     = '';
    document.getElementById('compteAction').value = 'create';
    document.getElementById('modalTitle').textContent = 'Nouveau compte';
    document.getElementById('modalError').style.display = 'none';
    document.getElementById('solde_initial').value = '0';
    document.getElementById('devise').value = 'FCFA';
    document.getElementById('actif').checked = true;
  }

  // ── Bouton "Nouveau compte" ────────────────────────────────────
  document.getElementById('btnNouveauCompte').addEventListener('click', function () {
    resetForm();
    modal.show();
  });
  const btn2 = document.getElementById('btnNouveauCompte2');
  if (btn2) btn2.addEventListener('click', function () { resetForm(); modal.show(); });

  // ── Boutons "Modifier" (crayon) ───────────────────────────────
  document.querySelectorAll('.btn-edit-compte').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      const id = this.dataset.id;
      try {
        const res  = await fetch('comptes.php?get_compte=' + id);
        const data = await res.json();
        if (data.error) { showToast('danger', 'Compte introuvable.'); return; }

        resetForm();
        document.getElementById('compteId').value      = data.id;
        document.getElementById('compteAction').value  = 'update';
        document.getElementById('nom_compte').value    = data.nom_compte;
        document.getElementById('type').value          = data.type;
        document.getElementById('numero_compte').value = data.numero_compte || '';
        document.getElementById('solde_initial').value = data.solde_initial;
        document.getElementById('devise').value        = data.devise;
        document.getElementById('actif').checked       = data.actif == 1;
        document.getElementById('modalTitle').textContent = 'Modifier le compte';

        modal.show();
      } catch (e) {
        showToast('danger', 'Erreur de chargement.');
      }
    });
  });

  // ── Boutons "Supprimer" ───────────────────────────────────────
  document.querySelectorAll('.btn-delete-compte').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      const id  = this.dataset.id;
      const nom = this.dataset.nom;
      if (!confirm('Supprimer le compte "' + nom + '" ?\nCette action est irréversible.')) return;

      const fd = new FormData();
      fd.append('action', 'delete');
      fd.append('id', id);

      try {
        const res  = await fetch('comptes.php', {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          body: fd
        });
        const data = await res.json();
        if (data.success) {
          showToast('success', data.message);
          setTimeout(() => location.reload(), 1000);
        } else {
          showToast('danger', data.errors.join('<br>'));
        }
      } catch (e) {
        showToast('danger', 'Erreur réseau.');
      }
    });
  });

  // ── Bouton "Enregistrer" (modal) ──────────────────────────────
  document.getElementById('btnSaveCompte').addEventListener('click', async function () {
    const form = document.getElementById('compteForm');
    form.classList.add('was-validated');
    if (!form.checkValidity()) return;

    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Enregistrement…';

    // Gérer la checkbox manuellement
    const fd = new FormData(form);
    if (!document.getElementById('actif').checked) {
      fd.delete('actif');
    }

    try {
      const res  = await fetch('comptes.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      });
      const data = await res.json();

      if (data.success) {
        modal.hide();
        showToast('success', data.message);
        setTimeout(() => location.reload(), 1000);
      } else {
        document.getElementById('modalError').innerHTML = data.errors.join('<br>');
        document.getElementById('modalError').style.display = 'block';
      }
    } catch (e) {
      document.getElementById('modalError').innerHTML = 'Erreur réseau. Veuillez réessayer.';
      document.getElementById('modalError').style.display = 'block';
    }

    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-check2-circle me-2"></i>Enregistrer';
  });

  // ── Toast notification ────────────────────────────────────────
  function showToast(type, msg) {
    const colors = { success: 'var(--emerald-600)', danger: 'var(--coral-600)' };
    const id = 'toast-' + Date.now();
    document.getElementById('toastContainer').insertAdjacentHTML('beforeend',
      `<div id="${id}" style="background:#fff;border:1.5px solid ${colors[type]};
        border-left:5px solid ${colors[type]};border-radius:10px;padding:14px 18px;
        box-shadow:var(--shadow-lg);margin-bottom:10px;min-width:300px;font-size:.875rem;
        animation:slideIn .2s ease">
        <div style="font-weight:600;color:${colors[type]};margin-bottom:4px">
          ${type === 'success' ? '✓ Succès' : '✗ Erreur'}
        </div>${msg}</div>`
    );
    setTimeout(() => document.getElementById(id)?.remove(), 4500);
  }
});
</script>

<style>
@keyframes slideIn { from { opacity:0; transform:translateX(20px); } to { opacity:1; transform:translateX(0); } }
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
