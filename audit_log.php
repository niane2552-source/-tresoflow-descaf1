<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireAdmin();

$pdo = getPDO();
$page    = max(1,(int)($_GET['page']??1));
$perPage = 20;
$offset  = ($page-1)*$perPage;

$total = $pdo->query("SELECT COUNT(*) FROM audit_log")->fetchColumn();
$nbPages = max(1,ceil($total/$perPage));

$logs = $pdo->query(
    "SELECT a.*, u.nom, u.prenom, u.email
       FROM audit_log a LEFT JOIN utilisateurs u ON u.id=a.id_user
      ORDER BY a.created_at DESC LIMIT $perPage OFFSET $offset"
)->fetchAll();

$actionColors = [
    'LOGIN'=>'var(--emerald-100)','LOGOUT'=>'var(--neutral-200)',
    'EXPORT_CSV'=>'var(--brand-100)','EXPORT_PDF'=>'var(--brand-100)',
    'DELETE'=>'var(--coral-100)','CREATE'=>'var(--emerald-100)',
    'UPDATE'=>'var(--amber-100)',
];
$actionText = [
    'LOGIN'=>'var(--emerald-600)','LOGOUT'=>'var(--neutral-500)',
    'EXPORT_CSV'=>'var(--brand-700)','EXPORT_PDF'=>'var(--brand-700)',
    'DELETE'=>'var(--coral-600)','CREATE'=>'var(--emerald-600)',
    'UPDATE'=>'var(--amber-500)',
];

$pageTitle = "Journal d'audit";
include __DIR__.'/includes/header.php';
?>

<div class="page-header">
  <p class="page-breadcrumb"><a href="dashboard_tresorerie.php">Tableau de bord</a> / Journal d'audit</p>
  <h1><i class="bi bi-shield-check me-2" style="font-size:1.4rem;color:var(--brand-500)"></i>Journal d'audit</h1>
  <p>Historique horodaté de toutes les actions sensibles. <?= $total ?> entrée(s).</p>
</div>

<div class="card">
  <div style="overflow-x:auto">
    <?php if (empty($logs)): ?>
    <div class="text-center py-5">
      <i class="bi bi-shield display-4 d-block mb-3 opacity-25"></i>
      <div style="color:var(--neutral-500);font-weight:600">Aucune entrée dans le journal</div>
    </div>
    <?php else: ?>
    <table class="table-tresorerie w-100">
      <thead>
        <tr>
          <th>Date / Heure</th><th>Utilisateur</th><th>Action</th>
          <th>Table</th><th>Détails</th><th>IP</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($logs as $l): ?>
        <tr>
          <td style="white-space:nowrap;font-size:.8rem;color:var(--neutral-500)">
            <?= (new DateTime($l['created_at']))->format('d/m/Y H:i:s') ?>
          </td>
          <td>
            <?php if ($l['nom']): ?>
            <div style="font-size:.85rem;font-weight:500"><?= htmlspecialchars($l['nom'].' '.$l['prenom']) ?></div>
            <div style="font-size:.72rem;color:var(--neutral-500)"><?= htmlspecialchars($l['email']??'') ?></div>
            <?php else: ?>
            <span style="color:var(--neutral-400);font-size:.8rem">Système</span>
            <?php endif; ?>
          </td>
          <td>
            <span style="background:<?= $actionColors[$l['action']]??'var(--neutral-100)' ?>;
              color:<?= $actionText[$l['action']]??'var(--neutral-700)' ?>;
              font-size:.73rem;font-weight:700;padding:3px 9px;border-radius:20px">
              <?= htmlspecialchars($l['action']) ?>
            </span>
          </td>
          <td style="font-size:.8rem;color:var(--neutral-500)"><?= htmlspecialchars($l['table_cible']??'—') ?></td>
          <td style="font-size:.82rem"><?= htmlspecialchars($l['details']??'—') ?></td>
          <td style="font-size:.78rem;font-family:monospace;color:var(--neutral-500)"><?= htmlspecialchars($l['ip']??'') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <!-- Pagination -->
    <?php if ($nbPages>1): ?>
    <div class="d-flex justify-content-between align-items-center px-4 py-3 border-top" style="font-size:.83rem">
      <span style="color:var(--neutral-500)">Page <?= $page ?>/<?= $nbPages ?></span>
      <nav><ul class="pagination pagination-sm mb-0">
        <li class="page-item <?= $page<=1?'disabled':'' ?>">
          <a class="page-link" href="?page=<?= $page-1 ?>">‹</a>
        </li>
        <?php for($p=max(1,$page-2);$p<=min($nbPages,$page+2);$p++): ?>
        <li class="page-item <?= $p==$page?'active':'' ?>">
          <a class="page-link" href="?page=<?= $p ?>"><?= $p ?></a>
        </li>
        <?php endfor; ?>
        <li class="page-item <?= $page>=$nbPages?'disabled':'' ?>">
          <a class="page-link" href="?page=<?= $page+1 ?>">›</a>
        </li>
      </ul></nav>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__.'/includes/footer.php'; ?>
