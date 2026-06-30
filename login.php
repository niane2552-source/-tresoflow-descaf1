<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';

// Déjà connecté → dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard_tresorerie.php'); exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$email || !$password) {
        $error = 'Veuillez remplir tous les champs.';
    } else {
        $result = loginUser($email, $password);
        if ($result['success']) {
            header('Location: dashboard_tresorerie.php'); exit;
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Connexion – TrésoFlow</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root {
      --brand-900:#1a1060; --brand-500:#4338ca; --brand-100:#e0e7ff;
      --emerald-600:#059669; --coral-600:#e11d48;
      --neutral-100:#f1f5f9; --neutral-200:#e2e8f0; --neutral-900:#0f172a;
    }
    * { box-sizing:border-box; }
    body {
      font-family:'Inter',sans-serif;
      background: linear-gradient(135deg, var(--brand-900) 0%, #2d1fa3 50%, #1a1060 100%);
      min-height:100vh; display:flex; align-items:center; justify-content:center;
      padding:20px;
    }
    .login-card {
      background:#fff; border-radius:20px; padding:48px 40px;
      width:100%; max-width:420px;
      box-shadow:0 24px 64px rgba(0,0,0,.25);
    }
    .brand { display:flex; align-items:center; gap:12px; margin-bottom:32px; }
    .brand-icon {
      width:48px; height:48px; background:var(--brand-500); border-radius:12px;
      display:flex; align-items:center; justify-content:center;
      font-size:1.4rem; color:#fff;
    }
    .brand-name { font-family:'Space Grotesk',sans-serif; font-size:1.5rem; font-weight:700; color:var(--neutral-900); }
    .brand-sub  { font-size:.78rem; color:#64748b; margin-top:2px; }
    h2 { font-family:'Space Grotesk',sans-serif; font-size:1.25rem; font-weight:700; margin-bottom:6px; }
    .form-label { font-size:.82rem; font-weight:600; color:#334155; margin-bottom:6px; }
    .form-control {
      border:1.5px solid var(--neutral-200); border-radius:8px;
      padding:10px 14px; font-size:.875rem;
      transition:border-color .15s, box-shadow .15s;
    }
    .form-control:focus {
      border-color:var(--brand-500);
      box-shadow:0 0 0 3px rgba(67,56,202,.12);
      outline:none;
    }
    .btn-login {
      background:var(--brand-500); color:#fff; border:none;
      padding:12px; border-radius:8px; font-weight:600;
      font-size:.95rem; width:100%; cursor:pointer;
      transition:background .15s;
    }
    .btn-login:hover { background:#2d1fa3; }
    .error-box {
      background:#fff1f2; border:1.5px solid #fecdd3;
      border-left:4px solid var(--coral-600);
      border-radius:8px; padding:12px 16px;
      font-size:.84rem; color:var(--coral-600);
      margin-bottom:20px;
    }
    .demo-box {
      background:var(--brand-100); border-radius:10px;
      padding:14px 16px; margin-top:24px; font-size:.78rem; color:#2d1fa3;
    }
    .demo-box strong { display:block; margin-bottom:6px; font-size:.8rem; }
    .input-icon { position:relative; }
    .input-icon i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; }
    .input-icon input { padding-left:36px; }
    .show-pass { position:absolute; right:12px; top:50%; transform:translateY(-50%); cursor:pointer; color:#94a3b8; border:none; background:none; }
  </style>
</head>
<body>
<div class="login-card">
  <div class="brand">
    <div class="brand-icon"><i class="bi bi-currency-exchange"></i></div>
    <div>
      <div class="brand-name">TrésoFlow</div>
      <div class="brand-sub">Gestion de trésorerie prévisionnelle</div>
    </div>
  </div>

  <h2>Connexion</h2>
  <p style="color:#64748b;font-size:.875rem;margin-bottom:24px">Accédez à votre espace de gestion</p>

  <?php if ($error): ?>
  <div class="error-box"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="POST" action="login.php">
    <div class="mb-3">
      <label class="form-label" for="email"><i class="bi bi-envelope me-1"></i>Adresse email</label>
      <div class="input-icon">
        <i class="bi bi-envelope"></i>
        <input type="email" class="form-control" id="email" name="email"
               placeholder="votre@email.sn" required
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>
    </div>
    <div class="mb-4">
      <label class="form-label" for="password"><i class="bi bi-lock me-1"></i>Mot de passe</label>
      <div class="input-icon">
        <i class="bi bi-lock"></i>
        <input type="password" class="form-control" id="password" name="password"
               placeholder="••••••••" required>
        <button type="button" class="show-pass" onclick="togglePass()">
          <i class="bi bi-eye" id="eyeIcon"></i>
        </button>
      </div>
    </div>
    <button type="submit" class="btn-login">
      <i class="bi bi-box-arrow-in-right me-2"></i>Se connecter
    </button>
  </form>

  <div class="demo-box">
    <strong><i class="bi bi-info-circle me-1"></i>Comptes de démonstration</strong>
    <div class="mb-1">
      <span style="background:#4338ca;color:#fff;padding:2px 8px;border-radius:4px;font-size:.72rem">ADMIN</span>
      &nbsp; admin@tresoflow.sn &nbsp;|&nbsp; <code>password</code>
    </div>
    <div>
      <span style="background:#059669;color:#fff;padding:2px 8px;border-radius:4px;font-size:.72rem">USER</span>
      &nbsp; utilisateur@tresoflow.sn &nbsp;|&nbsp; <code>password</code>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"></script>
<script>
function togglePass() {
  var input = document.getElementById('password');
  var icon  = document.getElementById('eyeIcon');
  if (input.type === 'password') {
    input.type = 'text';
    icon.className = 'bi bi-eye-slash';
  } else {
    input.type = 'password';
    icon.className = 'bi bi-eye';
  }
}
</script>
</body>
</html>
