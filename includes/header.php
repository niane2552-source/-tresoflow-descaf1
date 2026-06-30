<?php
require_once dirname(__DIR__) . '/auth/auth.php';
requireLogin();
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle ?? 'TrésoFlow') ?> – TrésoFlow</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
  <nav class="sidebar">
    <div class="sidebar-brand">
      <span class="brand-icon"><i class="bi bi-currency-exchange"></i></span>
      <span class="brand-name">TrésoFlow</span>
    </div>
    <ul class="sidebar-nav">
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='dashboard_tresorerie.php'?'active':'' ?>">
        <a href="dashboard_tresorerie.php"><i class="bi bi-speedometer2"></i> Tableau de bord</a>
      </li>
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='flux_create.php'?'active':'' ?>">
        <a href="flux_create.php"><i class="bi bi-plus-circle"></i> Nouveau flux</a>
      </li>
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='flux_liste.php'?'active':'' ?>">
        <a href="flux_liste.php"><i class="bi bi-list-ul"></i> Tous les flux</a>
      </li>
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='comptes.php'?'active':'' ?>">
        <a href="comptes.php"><i class="bi bi-bank"></i> Comptes</a>
      </li>
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='placements.php'?'active':'' ?>">
        <a href="placements.php"><i class="bi bi-graph-up-arrow"></i> Placements</a>
      </li>
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='virements.php'?'active':'' ?>">
        <a href="virements.php"><i class="bi bi-arrow-left-right"></i> Virements</a>
      </li>
      <?php if (isAdmin()): ?>
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='admin_users.php'?'active':'' ?>">
        <a href="admin_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
      </li>
      <li class="nav-item <?= basename($_SERVER['PHP_SELF'])==='audit_log.php'?'active':'' ?>">
        <a href="audit_log.php"><i class="bi bi-shield-check"></i> Journal d'audit</a>
      </li>
      <?php endif; ?>
    </ul>
    <div class="sidebar-user">
      <div class="user-avatar"><?= strtoupper(substr($user['nom'],0,1)) ?></div>
      <div class="user-info">
        <div class="user-name"><?= htmlspecialchars($user['nom']) ?></div>
        <div class="user-role"><?= $user['role']==='admin'?'Administrateur':'Utilisateur' ?></div>
      </div>
      <a href="logout.php" class="logout-btn" title="Déconnexion">
        <i class="bi bi-box-arrow-right"></i>
      </a>
    </div>
  </nav>
  <main class="main-content">
