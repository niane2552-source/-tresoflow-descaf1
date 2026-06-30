<?php
/**
 * flux_liste.php
 * Liste complète des flux prévisionnels avec filtres, recherche et pagination
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();
$pdo = getPDO();

// ─── AJAX : Supprimer un flux ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';
    $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($action === 'delete' && $id) {
        try {
            $pdo->prepare("DELETE FROM flux_previsionnels WHERE id=:id")->execute([':id'=>$id]);
            echo json_encode(['success'=>true,'message'=>'Flux supprimé.']);
        } catch (PDOException $e) {
            echo json_encode(['success'=>false,'errors'=>['Erreur base de données.']]);
        }
    } elseif ($action === 'update_statut' && $id) {
        $statut = $_POST['statut'] ?? '';
        if (!in_array($statut, ['prévu','réalisé','annulé'])) {
            echo json_encode(['success'=>false,'errors'=>['Statut invalide.']]); exit;
        }
        $pdo->prepare("UPDATE flux_previsionnels SET statut=:s WHERE id=:id")
            ->execute([':s'=>$statut,':id'=>$id]);
        echo json_encode(['success'=>true,'message'=>'Statut mis à jour.']);
    } else {
        echo json_encode(['success'=>false,'errors'=>['Action inconnue.']]);
    }
    exit;
}

// ─── Filtres ─────────────────────────────────────────────────────────────────
$f_compte    = filter_input(INPUT_GET, 'compte',    FILTER_VALIDATE_INT) ?: 0;
$f_type      = $_GET['type']      ?? '';
$f_statut    = $_GET['statut']    ?? '';
$f_categorie = $_GET['categorie'] ?? '';
$f_date_du   = $_GET['date_du']   ?? '';
$f_date_au   = $_GET['date_au']   ?? '';
$f_search    = trim($_GET['q']    ?? '');
$page        = max(1, (int)($_GET['page'] ?? 1));
$perPage     = 15;

// Construction de la requête
$where = ['1=1'];
$params = [];
if ($f_compte)    { $where[] = 'f.id_compte=:compte';      $params[':compte']    = $f_compte; }
if ($f_type)      { $where[] = 'f.type_flux=:type';        $params[':type']      = $f_type; }
if ($f_statut)    { $where[] = 'f.statut=:statut';         $params[':statut']    = $f_statut; }
if ($f_categorie) { $where[] = 'f.categorie=:categorie';   $params[':categorie'] = $f_categorie; }
if ($f_date_du)   { $where[] = 'f.date_prevue>=:date_du';  $params[':date_du']   = $f_date_du; }
if ($f_date_au)   { $where[] = 'f.date_prevue<=:date_au';  $params[':date_au']   = $f_date_au; }
if ($f_search)    { $where[] = 'f.libelle LIKE :q';        $params[':q']         = '%'.$f_search.'%'; }

$whereSQL = implode(' AND ', $where);

// Comptage total
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM flux_previsionnels f WHERE $whereSQL");
$stmtCount->execute($params);
$total    = (int)$stmtCount->fetchColumn();
$nbPages  = max(1, (int)ceil($total / $perPage));
$offset   = ($page - 1) * $perPage;

// Données paginées
$stmtFlux = $pdo->prepare(
    "SELECT f.*, c.nom_compte, c.type AS type_compte,
            ROUND(f.montant * f.probabilite / 100, 2) AS montant_pondere
       FROM flux_previsionnels f
       JOIN comptes c ON c.id = f.id_compte
      WHERE $whereSQL
      ORDER BY f.date_prevue DESC, f.id DESC
      LIMIT $perPage OFFSET $offset"
);
$stmtFlux->execute($params);
$flux = $stmtFlux->fetchAll();

// Totaux globaux de la sélection
$stmtTotaux = $pdo->prepare(
    "SELECT type_flux,
            SUM(montant) AS total_brut,
            ROUND(SUM(montant*probabilite/100),2) AS total_pondere
       FROM flux_previsionnels f WHERE $whereSQL GROUP BY type_flux"
);
$stmtTotaux->execute($params);
$totaux = [];
foreach ($stmtTotaux->fetchAll() as $r) $totaux[$r['type_flux']] = $r;

// Comptes pour filtre
$comptes = $pdo->query("SELECT id, nom_compte FROM comptes WHERE actif=1 ORDER BY nom_compte")->fetchAll();

function fcfa(float $n): string { return number_format($n,0,',',' ').' FCFA'; }

$statutColors = ['prévu'=>'var(--brand-100)','réalisé'=>'var(--emerald-100)','annulé'=>'var(--neutral-200)'];
$statutText   = ['prévu'=>'var(--brand-700)','réalisé'=>'var(--emerald-600)','annulé'=>'var(--neutral-500)'];

$pageTitle = 'Tous les flux';
include __DIR__ . '/includes/header.php';
?>

<div class="toast-container-custom" id="toastContainer"></div>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <p class="page-breadcrumb"><a href="dashboard_tresorerie.php">Tableau de bord</a> / Flux prévisionnels</p>
    <h1><i class="bi bi-list-ul me-2" style="font-size:1.4rem;color:var(--brand-500)"></i>Tous les flux prévisionnels</h1>
    <p><?= $total ?> flux trouvé(s) · Page <?= $page ?>/<?= $nbPages ?></p>
  </div>
  <a href="export_csv.php" class="btn-outline-custom me-2"><i class="bi bi-file-csv me-1"></i>Export CSV</a>
  <a href="flux_create.php" class="btn-primary-custom">
    <i class="bi bi-plus-circle me-2"></i>Nouveau flux
  </a>
</div>

<!-- ── Totaux rapides ── -->
<div class="row g-3 mb-4">
  <div class="col-sm-4">
    <div class="kpi-card kpi-success">
      <div class="kpi-label">Encaissements (sélection)</div>
      <div class="kpi-value solde-pos"><?= fcfa($totaux['encaissement']['total_pondere'] ?? 0) ?></div>
      <div class="kpi-sub">Pondérés · Brut : <?= fcfa($totaux['encaissement']['total_brut'] ?? 0) ?></div>
      <i class="bi bi-arrow-down-circle kpi-icon"></i>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="kpi-card kpi-danger">
      <div class="kpi-label">Décaissements (sélection)</div>
      <div class="kpi-value solde-neg"><?= fcfa($totaux['decaissement']['total_pondere'] ?? 0) ?></div>
      <div class="kpi-sub">Pondérés · Brut : <?= fcfa($totaux['decaissement']['total_brut'] ?? 0) ?></div>
      <i class="bi bi-arrow-up-circle kpi-icon"></i>
    </div>
  </div>
  <div class="col-sm-4">
    <?php $net = ($totaux['encaissement']['total_pondere'] ?? 0) - ($totaux['decaissement']['total_pondere'] ?? 0); ?>
    <div class="kpi-card <?= $net>=0?'kpi-success':'kpi-danger' ?>">
      <div class="kpi-label">Solde net pondéré</div>
      <div class="kpi-value <?= $net>=0?'solde-pos':'solde-neg' ?>"><?= ($net>=0?'+':'−').fcfa(abs($net)) ?></div>
      <div class="kpi-sub">Pour la sélection courante</div>
      <i class="bi bi-wallet kpi-icon"></i>
    </div>
  </div>
</div>

<!-- ── Filtres ── -->
<div class="card mb-4">
  <div class="card-body-custom">
    <form method="GET" action="flux_liste.php" class="row g-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label"><i class="bi bi-search me-1"></i>Recherche</label>
        <input type="text" class="form-control" name="q" value="<?= htmlspecialchars($f_search) ?>" placeholder="Libellé du flux…">
      </div>
      <div class="col-md-2">
        <label class="form-label">Compte</label>
        <select class="form-select" name="compte">
          <option value="">Tous</option>
          <?php foreach ($comptes as $c): ?>
          <option value="<?= $c['id'] ?>" <?= $f_compte==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['nom_compte']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">Type</label>
        <select class="form-select" name="type">
          <option value="">Tous</option>
          <option value="encaissement" <?= $f_type==='encaissement'?'selected':'' ?>>Encaissement</option>
          <option value="decaissement" <?= $f_type==='decaissement'?'selected':'' ?>>Décaissement</option>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">Statut</label>
        <select class="form-select" name="statut">
          <option value="">Tous</option>
          <option value="prévu"    <?= $f_statut==='prévu'   ?'selected':'' ?>>Prévu</option>
          <option value="réalisé"  <?= $f_statut==='réalisé' ?'selected':'' ?>>Réalisé</option>
          <option value="annulé"   <?= $f_statut==='annulé'  ?'selected':'' ?>>Annulé</option>
        </select>
      </div>
      <div class="col-md-1">
        <label class="form-label">Du</label>
        <input type="date" class="form-control" name="date_du" value="<?= htmlspecialchars($f_date_du) ?>">
      </div>
      <div class="col-md-1">
        <label class="form-label">Au</label>
        <input type="date" class="form-control" name="date_au" value="<?= htmlspecialchars($f_date_au) ?>">
      </div>
      <div class="col-md-1 d-flex gap-2">
        <button type="submit" class="btn-primary-custom px-3" style="padding:9px 14px">
          <i class="bi bi-funnel"></i>
        </button>
        <a href="flux_liste.php" class="btn-outline-custom px-3" style="padding:9px 14px">
          <i class="bi bi-x"></i>
        </a>
      </div>
    </form>
  </div>
</div>

<!-- ── Tableau ── -->
<div class="card">
  <div style="overflow-x:auto">
    <?php if (empty($flux)): ?>
    <div class="text-center py-5">
      <i class="bi bi-inbox display-4 d-block mb-3 opacity-25"></i>
      <div style="font-weight:600;color:var(--neutral-500)">Aucun flux trouvé</div>
      <p class="text-muted small mt-1">Modifiez vos filtres ou ajoutez un nouveau flux.</p>
      <a href="flux_create.php" class="btn-primary-custom mt-2">
        <i class="bi bi-plus-circle me-2"></i>Nouveau flux
      </a>
    </div>
    <?php else: ?>
    <table class="table-tresorerie w-100">
      <thead>
        <tr>
          <th>#</th>
          <th>Libellé</th>
          <th>Compte</th>
          <th>Catégorie</th>
          <th>Date prévue</th>
          <th class="text-end">Montant brut</th>
          <th class="text-center">Prob.</th>
          <th class="text-end">Montant pondéré</th>
          <th class="text-center">Statut</th>
          <th class="text-center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($flux as $f):
          $isEnc = $f['type_flux'] === 'encaissement';
          $dateP = new DateTime($f['date_prevue']);
          $today = new DateTime();
          $retard = ($f['statut']==='prévu' && $dateP < $today);
        ?>
        <tr <?= $retard ? 'style="background:var(--coral-50)"' : '' ?>>
          <td style="color:var(--neutral-500);font-size:.78rem"><?= $f['id'] ?></td>
          <td>
            <div style="font-weight:600;font-size:.875rem"><?= htmlspecialchars($f['libelle']) ?></div>
            <?php if ($f['commentaire']): ?>
            <div style="font-size:.72rem;color:var(--neutral-500)"><?= htmlspecialchars(mb_substr($f['commentaire'],0,60)) ?>…</div>
            <?php endif; ?>
            <?php if ($retard): ?>
            <span style="font-size:.7rem;color:var(--coral-600);font-weight:600"><i class="bi bi-exclamation-circle me-1"></i>En retard</span>
            <?php endif; ?>
          </td>
          <td>
            <div style="font-size:.82rem;font-weight:500"><?= htmlspecialchars($f['nom_compte']) ?></div>
          </td>
          <td><span class="badge-cat"><?= htmlspecialchars($f['categorie']) ?></span></td>
          <td style="white-space:nowrap;font-size:.83rem">
            <?= $dateP->format('d/m/Y') ?>
          </td>
          <td class="text-end <?= $isEnc?'amt-enc':'amt-dec' ?>">
            <?= $isEnc?'+':'−' ?><?= fcfa($f['montant']) ?>
          </td>
          <td class="text-center">
            <div class="prob-bar">
              <div class="prob-bar-track">
                <div class="prob-bar-fill" style="width:<?= $f['probabilite'] ?>%"></div>
              </div>
              <span style="font-size:.75rem;min-width:32px;text-align:right"><?= $f['probabilite'] ?>%</span>
            </div>
          </td>
          <td class="text-end <?= $isEnc?'amt-enc':'amt-dec' ?>">
            <?= $isEnc?'+':'−' ?><?= fcfa($f['montant_pondere']) ?>
          </td>
          <td class="text-center">
            <select class="form-select form-select-sm" style="font-size:.75rem;width:auto;display:inline-block;
              background:<?= $statutColors[$f['statut']] ?? 'var(--neutral-200)' ?>;
              color:<?= $statutText[$f['statut']] ?? 'var(--neutral-500)' ?>;
              border:none;font-weight:600"
              onchange="updateStatut(<?= $f['id'] ?>, this.value)">
              <option value="prévu"   <?= $f['statut']==='prévu'  ?'selected':'' ?>>Prévu</option>
              <option value="réalisé" <?= $f['statut']==='réalisé'?'selected':'' ?>>Réalisé</option>
              <option value="annulé"  <?= $f['statut']==='annulé' ?'selected':'' ?>>Annulé</option>
            </select>
          </td>
          <td class="text-center">
            <a href="flux_create.php" class="btn btn-sm btn-light" title="Modifier">
              <i class="bi bi-pencil"></i>
            </a>
            <button class="btn btn-sm btn-light text-danger ms-1" onclick="deleteFlux(<?= $f['id'] ?>, '<?= htmlspecialchars(addslashes($f['libelle'])) ?>')" title="Supprimer">
              <i class="bi bi-trash"></i>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <!-- Pagination -->
    <?php if ($nbPages > 1): ?>
    <div class="d-flex justify-content-between align-items-center px-4 py-3 border-top" style="font-size:.83rem">
      <span style="color:var(--neutral-500)">
        Affichage <?= (($page-1)*$perPage)+1 ?>–<?= min($page*$perPage,$total) ?> sur <?= $total ?> flux
      </span>
      <nav>
        <ul class="pagination pagination-sm mb-0">
          <?php
          $baseUrl = '?' . http_build_query(array_filter([
            'q'=>$f_search,'compte'=>$f_compte,'type'=>$f_type,
            'statut'=>$f_statut,'date_du'=>$f_date_du,'date_au'=>$f_date_au
          ]));
          ?>
          <li class="page-item <?= $page<=1?'disabled':'' ?>">
            <a class="page-link" href="<?= $baseUrl ?>&page=<?= $page-1 ?>">‹</a>
          </li>
          <?php for ($p=max(1,$page-2); $p<=min($nbPages,$page+2); $p++): ?>
          <li class="page-item <?= $p==$page?'active':'' ?>">
            <a class="page-link" href="<?= $baseUrl ?>&page=<?= $p ?>"><?= $p ?></a>
          </li>
          <?php endfor; ?>
          <li class="page-item <?= $page>=$nbPages?'disabled':'' ?>">
            <a class="page-link" href="<?= $baseUrl ?>&page=<?= $page+1 ?>">›</a>
          </li>
        </ul>
      </nav>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<script>
async function deleteFlux(id, libelle) {
  if (!confirm(`Supprimer le flux "${libelle}" ?`)) return;
  const fd = new FormData();
  fd.append('action','delete'); fd.append('id',id);
  const res  = await fetch('flux_liste.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const data = await res.json();
  if (data.success) { showToast('success',data.message); setTimeout(()=>location.reload(),900); }
  else showToast('danger', data.errors.join('<br>'));
}

async function updateStatut(id, statut) {
  const fd = new FormData();
  fd.append('action','update_statut'); fd.append('id',id); fd.append('statut',statut);
  const res  = await fetch('flux_liste.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const data = await res.json();
  if (data.success) showToast('success', data.message);
  else showToast('danger', data.errors.join('<br>'));
}

function showToast(type, msg) {
  const colors={success:'var(--emerald-600)',danger:'var(--coral-600)'};
  const id='toast-'+Date.now();
  document.getElementById('toastContainer').insertAdjacentHTML('beforeend',
    `<div id="${id}" style="background:#fff;border:1.5px solid ${colors[type]};border-left:5px solid ${colors[type]};
      border-radius:10px;padding:14px 18px;box-shadow:var(--shadow-lg);margin-bottom:10px;min-width:300px;font-size:.875rem">
      <div style="font-weight:600;color:${colors[type]};margin-bottom:4px">${type==='success'?'Succès':'Erreur'}</div>${msg}</div>`);
  setTimeout(()=>document.getElementById(id)?.remove(),4000);
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
