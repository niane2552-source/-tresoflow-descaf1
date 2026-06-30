<?php
/**
 * flux_create.php
 * Création d'un flux prévisionnel de trésorerie
 * Gestion AJAX : si POST avec header JSON → retourne JSON, sinon page HTML
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();

// ─── Traitement AJAX ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');

    // Collecte et nettoyage des données
    $id_compte   = filter_input(INPUT_POST, 'id_compte',   FILTER_VALIDATE_INT);
    $libelle     = trim($_POST['libelle']   ?? '');
    $type_flux   = $_POST['type_flux']      ?? '';
    $categorie   = $_POST['categorie']      ?? '';
    $montant     = filter_input(INPUT_POST, 'montant',     FILTER_VALIDATE_FLOAT);
    $date_prevue = $_POST['date_prevue']    ?? '';
    $probabilite = filter_input(INPUT_POST, 'probabilite', FILTER_VALIDATE_INT);
    $commentaire = trim($_POST['commentaire'] ?? '');

    // Validation
    $errors = [];
    if (!$id_compte)                                    $errors[] = "Compte invalide.";
    if ($libelle === '')                                $errors[] = "Le libellé est obligatoire.";
    if (!in_array($type_flux, ['encaissement','decaissement'])) $errors[] = "Type de flux invalide.";
    if (!in_array($categorie, ['clients','fournisseurs','salaires','impots','banque','autre'])) $errors[] = "Catégorie invalide.";
    if ($montant === false || $montant <= 0)            $errors[] = "Montant invalide.";
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_prevue)) $errors[] = "Date invalide.";
    if ($probabilite === false || $probabilite < 0 || $probabilite > 100) $errors[] = "Probabilité invalide.";

    if ($errors) {
        echo json_encode(['success' => false, 'errors' => $errors]);
        exit;
    }

    $pdo = getPDO();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO flux_previsionnels
               (id_compte, libelle, type_flux, categorie, montant, date_prevue, probabilite, statut, commentaire)
             VALUES
               (:id_compte, :libelle, :type_flux, :categorie, :montant, :date_prevue, :probabilite, 'prévu', :commentaire)"
        );
        $stmt->execute([
            ':id_compte'   => $id_compte,
            ':libelle'     => $libelle,
            ':type_flux'   => $type_flux,
            ':categorie'   => $categorie,
            ':montant'     => $montant,
            ':date_prevue' => $date_prevue,
            ':probabilite' => $probabilite,
            ':commentaire' => $commentaire,
        ]);

        $newId = $pdo->lastInsertId();
        $pdo->commit();

        echo json_encode([
            'success'   => true,
            'message'   => 'Flux enregistré avec succès.',
            'id'        => $newId,
            'montant_pondere' => round($montant * $probabilite / 100, 2),
        ]);

    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'errors' => ['Erreur base de données. Veuillez réessayer.']]);
    }
    exit;
}

// ─── Traitement AJAX : mini-tableau des flux du mois par compte ──────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === 'flux_mois') {
    header('Content-Type: application/json; charset=utf-8');

    $id_compte = filter_input(INPUT_GET, 'id_compte', FILTER_VALIDATE_INT);
    if (!$id_compte) { echo json_encode(['success' => false]); exit; }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        "SELECT f.id, f.libelle, f.type_flux, f.categorie, f.montant, f.date_prevue, f.probabilite, f.statut,
                ROUND(f.montant * f.probabilite / 100, 2) AS montant_pondere
           FROM flux_previsionnels f
          WHERE f.id_compte = :id_compte
            AND YEAR(f.date_prevue) = YEAR(CURDATE())
            AND MONTH(f.date_prevue) = MONTH(CURDATE())
          ORDER BY f.date_prevue ASC
          LIMIT 20"
    );
    $stmt->execute([':id_compte' => $id_compte]);
    $flux = $stmt->fetchAll();

    echo json_encode(['success' => true, 'flux' => $flux]);
    exit;
}

// ─── Page HTML ────────────────────────────────────────────────────────────────
$pdo = getPDO();

// Chargement des comptes actifs
$comptes = $pdo->query(
    "SELECT id, nom_compte, type, solde_initial, devise FROM comptes WHERE actif = 1 ORDER BY nom_compte"
)->fetchAll();

$pageTitle = 'Nouveau flux prévisionnel';
include __DIR__ . '/includes/header.php';
?>

<!-- ── Toast container ── -->
<div class="toast-container-custom" id="toastContainer"></div>

<!-- ── Page header ── -->
<div class="page-header">
  <p class="page-breadcrumb"><a href="dashboard_tresorerie.php">Tableau de bord</a> / Nouveau flux</p>
  <h1><i class="bi bi-plus-circle-fill text-primary me-2" style="font-size:1.4rem"></i>Nouveau flux prévisionnel</h1>
  <p>Saisissez un encaissement ou décaissement prévu et précisez sa probabilité de réalisation.</p>
</div>

<div class="row g-4">

  <!-- ── Colonne formulaire (8/12) ── -->
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header-custom">
        <div class="d-flex align-items-center gap-3">
          <div class="card-icon" style="background:var(--brand-100);color:var(--brand-700)">
            <i class="bi bi-pencil-square"></i>
          </div>
          <h5>Informations du flux</h5>
        </div>
      </div>
      <div class="card-body-custom">

        <form id="fluxForm" novalidate>

          <!-- Compte -->
          <div class="mb-4">
            <label class="form-label" for="id_compte">
              <i class="bi bi-bank2 me-1"></i>Compte bancaire / caisse <span class="text-danger">*</span>
            </label>
            <select class="form-select" id="id_compte" name="id_compte" required>
              <option value="">— Sélectionner un compte —</option>
              <?php foreach ($comptes as $c): ?>
              <option value="<?= (int)$c['id'] ?>" data-type="<?= htmlspecialchars($c['type']) ?>">
                <?= htmlspecialchars($c['nom_compte']) ?>
                (<?= htmlspecialchars($c['type']) ?>)
              </option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback">Veuillez sélectionner un compte.</div>
          </div>

          <!-- Type de flux -->
          <div class="mb-4">
            <label class="form-label"><i class="bi bi-arrow-left-right me-1"></i>Type de flux <span class="text-danger">*</span></label>
            <div class="d-flex gap-3 flux-type-group">
              <div>
                <input class="btn-check" type="radio" name="type_flux" id="enc" value="encaissement" required>
                <label for="enc" class="encaissement-label d-flex align-items-center gap-2">
                  <i class="bi bi-arrow-down-circle-fill text-success"></i> Encaissement
                </label>
              </div>
              <div>
                <input class="btn-check" type="radio" name="type_flux" id="dec" value="decaissement">
                <label for="dec" class="decaissement-label d-flex align-items-center gap-2">
                  <i class="bi bi-arrow-up-circle-fill text-danger"></i> Décaissement
                </label>
              </div>
            </div>
            <div id="typeError" class="text-danger small mt-1" style="display:none">Veuillez choisir un type.</div>
          </div>

          <!-- Libellé -->
          <div class="mb-4">
            <label class="form-label" for="libelle"><i class="bi bi-tag me-1"></i>Libellé <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="libelle" name="libelle"
                   placeholder="Ex : Règlement client Dakar Textile SA" maxlength="255" required>
            <div class="invalid-feedback">Le libellé est obligatoire.</div>
          </div>

          <!-- Catégorie -->
          <div class="mb-4">
            <label class="form-label" for="categorie"><i class="bi bi-grid me-1"></i>Catégorie <span class="text-danger">*</span></label>
            <select class="form-select" id="categorie" name="categorie" required>
              <option value="">— Sélectionner —</option>
              <option value="clients">Clients</option>
              <option value="fournisseurs">Fournisseurs</option>
              <option value="salaires">Salaires</option>
              <option value="impots">Impôts &amp; taxes</option>
              <option value="banque">Banque (prêts, agios…)</option>
              <option value="autre">Autre</option>
            </select>
            <div class="invalid-feedback">Veuillez choisir une catégorie.</div>
          </div>

          <!-- Montant + Date -->
          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label class="form-label" for="montant"><i class="bi bi-cash me-1"></i>Montant (FCFA) <span class="text-danger">*</span></label>
              <input type="number" class="form-control" id="montant" name="montant"
                     placeholder="0" min="1" step="1" required>
              <div class="invalid-feedback">Montant invalide.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="date_prevue"><i class="bi bi-calendar3 me-1"></i>Date prévue <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="date_prevue" name="date_prevue" required>
              <div class="invalid-feedback">Date invalide.</div>
            </div>
          </div>

          <!-- Probabilité -->
          <div class="mb-4">
            <label class="form-label" for="probabilite">
              <i class="bi bi-percent me-1"></i>Probabilité de réalisation
              <span class="text-muted small ms-1">(certitude = 100 %)</span>
            </label>
            <div class="range-wrapper">
              <input type="range" class="form-range" id="probabilite" name="probabilite"
                     min="0" max="100" step="5" value="100">
              <span class="prob-badge" id="probDisplay">100%</span>
            </div>
            <div class="d-flex justify-content-between mt-1" style="font-size:.72rem;color:var(--neutral-500)">
              <span>Incertain</span><span>Modéré</span><span>Certain</span>
            </div>
          </div>

          <!-- Montant pondéré (calculé JS) -->
          <div class="montant-pondere-box mb-4">
            <div>
              <div class="label">Montant pondéré (Montant × Probabilité)</div>
              <div class="text-muted small mt-1">Utilisé dans les prévisions de trésorerie</div>
            </div>
            <div class="value" id="montantPondere" style="color:var(--brand-700)">0 FCFA</div>
          </div>

          <!-- Commentaire -->
          <div class="mb-4">
            <label class="form-label" for="commentaire"><i class="bi bi-chat-left-text me-1"></i>Commentaire (optionnel)</label>
            <textarea class="form-control" id="commentaire" name="commentaire" rows="2"
                      placeholder="Informations complémentaires…" maxlength="500"></textarea>
          </div>

          <!-- Actions -->
          <div class="d-flex gap-3 pt-2">
            <button type="submit" class="btn-primary-custom" id="submitBtn">
              <i class="bi bi-check2-circle me-2"></i>Enregistrer le flux
            </button>
            <a href="dashboard_tresorerie.php" class="btn-outline-custom">Annuler</a>
          </div>

        </form>
      </div><!-- /.card-body-custom -->
    </div><!-- /.card -->
  </div><!-- /.col -->

  <!-- ── Colonne mini-tableau (4/12) ── -->
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header-custom">
        <div class="d-flex align-items-center gap-3">
          <div class="card-icon" style="background:var(--emerald-100);color:var(--emerald-600)">
            <i class="bi bi-calendar-month"></i>
          </div>
          <h5>Flux du mois en cours</h5>
        </div>
      </div>
      <div class="card-body-custom p-0">
        <div id="flux-loader" class="py-4">
          <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
          <span class="ms-2">Chargement…</span>
        </div>
        <div id="flux-empty" class="text-center text-muted py-5" style="font-size:.85rem">
          <i class="bi bi-inbox display-6 d-block mb-2 opacity-25"></i>
          Sélectionnez un compte pour voir les flux du mois.
        </div>
        <div id="flux-table-wrapper" style="display:none;overflow-x:auto">
          <table class="table-tresorerie w-100">
            <thead>
              <tr>
                <th>Libellé</th>
                <th>Date</th>
                <th class="text-end">Montant pondéré</th>
              </tr>
            </thead>
            <tbody id="fluxTableBody"></tbody>
          </table>
          <div id="flux-totaux" class="px-3 py-2 border-top" style="font-size:.8rem;background:var(--neutral-50)"></div>
        </div>
      </div>
    </div>
  </div>

</div><!-- /.row -->

<script>
/* ================================================================
   flux_create.js – logique front
   ================================================================ */

// Formatage monétaire
function formatFCFA(n) {
  return new Intl.NumberFormat('fr-SN', { maximumFractionDigits: 0 }).format(n) + ' FCFA';
}

// ── Calcul en temps réel du montant pondéré ──────────────────────
const montantInput = document.getElementById('montant');
const probInput    = document.getElementById('probabilite');
const probDisplay  = document.getElementById('probDisplay');
const ponderéEl    = document.getElementById('montantPondere');

function calcPondere() {
  const m = parseFloat(montantInput.value) || 0;
  const p = parseInt(probInput.value) || 0;
  const typeFlux = document.querySelector('input[name="type_flux"]:checked')?.value;
  const res = Math.round(m * p / 100);
  ponderéEl.textContent = formatFCFA(res);
  ponderéEl.style.color = typeFlux === 'decaissement'
    ? 'var(--coral-600)' : 'var(--brand-700)';
}

probInput.addEventListener('input', () => {
  probDisplay.textContent = probInput.value + '%';
  calcPondere();
});
montantInput.addEventListener('input', calcPondere);
document.querySelectorAll('input[name="type_flux"]').forEach(r =>
  r.addEventListener('change', calcPondere)
);

// ── Date minimale = aujourd'hui ──────────────────────────────────
document.getElementById('date_prevue').min = new Date().toISOString().split('T')[0];

// ── Mini-tableau : chargement AJAX ──────────────────────────────
const compteSelect = document.getElementById('id_compte');
const loader       = document.getElementById('flux-loader');
const emptyMsg     = document.getElementById('flux-empty');
const tableWrapper = document.getElementById('flux-table-wrapper');
const tableBody    = document.getElementById('fluxTableBody');
const totauxDiv    = document.getElementById('flux-totaux');

compteSelect.addEventListener('change', loadFluxMois);

async function loadFluxMois() {
  const id = compteSelect.value;
  if (!id) {
    tableWrapper.style.display = 'none';
    emptyMsg.style.display = 'block';
    return;
  }
  loader.style.display = 'block';
  tableWrapper.style.display = 'none';
  emptyMsg.style.display = 'none';

  try {
    const res  = await fetch(`flux_create.php?ajax=flux_mois&id_compte=${encodeURIComponent(id)}`);
    const data = await res.json();
    loader.style.display = 'none';

    if (!data.success || data.flux.length === 0) {
      emptyMsg.textContent = 'Aucun flux ce mois-ci pour ce compte.';
      emptyMsg.style.display = 'block';
      return;
    }

    let totalEnc = 0, totalDec = 0;
    tableBody.innerHTML = data.flux.map(f => {
      const isEnc = f.type_flux === 'encaissement';
      const mp    = parseFloat(f.montant_pondere);
      isEnc ? totalEnc += mp : totalDec += mp;

      const badge = isEnc
        ? '<span class="badge-enc">↓ Enc.</span>'
        : '<span class="badge-dec">↑ Déc.</span>';
      const amtClass = isEnc ? 'amt-enc' : 'amt-dec';
      const sign     = isEnc ? '+' : '−';
      const date     = new Date(f.date_prevue).toLocaleDateString('fr-SN', {day:'2-digit',month:'short'});
      const prob     = f.probabilite + '%';

      return `<tr>
        <td>
          ${badge}
          <div class="mt-1" style="font-size:.82rem;font-weight:500">${escHtml(f.libelle)}</div>
          <div style="font-size:.72rem;color:var(--neutral-500)">${escHtml(f.categorie)} · ${prob}</div>
        </td>
        <td style="white-space:nowrap;color:var(--neutral-500);font-size:.8rem">${date}</td>
        <td class="text-end ${amtClass}" style="white-space:nowrap">${sign}${formatFCFA(mp)}</td>
      </tr>`;
    }).join('');

    const solde = totalEnc - totalDec;
    const soldeClass = solde >= 0 ? 'solde-pos' : 'solde-neg';
    totauxDiv.innerHTML = `
      <div class="d-flex justify-content-between mb-1">
        <span style="color:var(--emerald-600)">↓ Total encaissements</span>
        <strong class="amt-enc">${formatFCFA(totalEnc)}</strong>
      </div>
      <div class="d-flex justify-content-between mb-1">
        <span style="color:var(--coral-600)">↑ Total décaissements</span>
        <strong class="amt-dec">${formatFCFA(totalDec)}</strong>
      </div>
      <div class="d-flex justify-content-between border-top pt-1 mt-1">
        <span style="font-weight:600">Solde net pondéré</span>
        <strong class="${soldeClass}">${solde >= 0 ? '+' : ''}${formatFCFA(solde)}</strong>
      </div>`;

    tableWrapper.style.display = 'block';
  } catch {
    loader.style.display = 'none';
    emptyMsg.textContent = 'Erreur de chargement.';
    emptyMsg.style.display = 'block';
  }
}

function escHtml(s) {
  return String(s)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;')
    .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Soumission formulaire ─────────────────────────────────────────
document.getElementById('fluxForm').addEventListener('submit', async function(e) {
  e.preventDefault();

  // Validation native Bootstrap
  this.classList.add('was-validated');
  const typeChecked = document.querySelector('input[name="type_flux"]:checked');
  if (!typeChecked) {
    document.getElementById('typeError').style.display = 'block';
  } else {
    document.getElementById('typeError').style.display = 'none';
  }
  if (!this.checkValidity() || !typeChecked) return;

  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Enregistrement…';

  const fd = new FormData(this);

  try {
    const res  = await fetch('flux_create.php', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: fd,
    });
    const data = await res.json();

    if (data.success) {
      showToast('success', `✓ Flux enregistré ! Montant pondéré : ${formatFCFA(data.montant_pondere)}`);
      this.reset();
      this.classList.remove('was-validated');
      probDisplay.textContent = '100%';
      probInput.value = 100;
      ponderéEl.textContent = '0 FCFA';
      // Rafraîchir le mini-tableau si compte encore sélectionné
      if (compteSelect.value) loadFluxMois();
    } else {
      showToast('danger', data.errors.join('<br>'));
    }
  } catch {
    showToast('danger', 'Erreur réseau. Veuillez réessayer.');
  }

  btn.disabled = false;
  btn.innerHTML = '<i class="bi bi-check2-circle me-2"></i>Enregistrer le flux';
});

// ── Toast helper ──────────────────────────────────────────────────
function showToast(type, msg) {
  const colors = { success: 'var(--emerald-600)', danger: 'var(--coral-600)' };
  const id = 'toast-' + Date.now();
  const html = `
    <div id="${id}" style="
      background:#fff; border:1.5px solid ${colors[type]};
      border-left:5px solid ${colors[type]};
      border-radius:10px; padding:14px 18px;
      box-shadow:var(--shadow-lg); margin-bottom:10px;
      min-width:300px; font-size:.875rem; animation:slideIn .25s ease;
    ">
      <div style="font-weight:600;color:${colors[type]};margin-bottom:4px">
        ${type === 'success' ? 'Succès' : 'Erreur'}
      </div>
      ${msg}
    </div>`;
  const container = document.getElementById('toastContainer');
  container.insertAdjacentHTML('beforeend', html);
  setTimeout(() => { document.getElementById(id)?.remove(); }, 4500);
}
</script>

<style>
@keyframes slideIn { from { opacity:0; transform:translateX(20px); } to { opacity:1; transform:translateX(0); } }
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
