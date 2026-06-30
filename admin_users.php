<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireAdmin();
$pdo = getPDO();

// AJAX POST
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';
    $id     = filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);

    if ($action==='delete' && $id) {
        if ($id == $_SESSION['user_id']) { echo json_encode(['success'=>false,'errors'=>["Vous ne pouvez pas vous supprimer vous-même."]]); exit; }
        $pdo->prepare("DELETE FROM utilisateurs WHERE id=:id")->execute([':id'=>$id]);
        auditLog('DELETE','utilisateurs',$id,'Suppression utilisateur');
        echo json_encode(['success'=>true,'message'=>'Utilisateur supprimé.']); exit;
    }

    $nom      = trim($_POST['nom']      ?? '');
    $prenom   = trim($_POST['prenom']   ?? '');
    $email    = trim($_POST['email']    ?? '');
    $role     = $_POST['role']          ?? 'utilisateur';
    $password = $_POST['password']      ?? '';

    $errors = [];
    if (!$nom)    $errors[]="Nom obligatoire.";
    if (!$prenom) $errors[]="Prénom obligatoire.";
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $errors[]="Email invalide.";
    if (!in_array($role,['admin','utilisateur'])) $errors[]="Rôle invalide.";

    if ($action==='create' && strlen($password)<6) $errors[]="Mot de passe : 6 caractères minimum.";

    if ($errors) { echo json_encode(['success'=>false,'errors'=>$errors]); exit; }

    try {
        if ($action==='create') {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost'=>12]);
            $pdo->prepare("INSERT INTO utilisateurs (nom,prenom,email,password,role) VALUES (:n,:p,:e,:pw,:r)")
                ->execute([':n'=>$nom,':p'=>$prenom,':e'=>$email,':pw'=>$hash,':r'=>$role]);
            auditLog('CREATE','utilisateurs',$pdo->lastInsertId(),"Création utilisateur $email");
            echo json_encode(['success'=>true,'message'=>'Utilisateur créé avec succès.']);
        } elseif ($action==='update' && $id) {
            if ($password) {
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost'=>12]);
                $pdo->prepare("UPDATE utilisateurs SET nom=:n,prenom=:p,email=:e,password=:pw,role=:r WHERE id=:id")
                    ->execute([':n'=>$nom,':p'=>$prenom,':e'=>$email,':pw'=>$hash,':r'=>$role,':id'=>$id]);
            } else {
                $pdo->prepare("UPDATE utilisateurs SET nom=:n,prenom=:p,email=:e,role=:r WHERE id=:id")
                    ->execute([':n'=>$nom,':p'=>$prenom,':e'=>$email,':r'=>$role,':id'=>$id]);
            }
            auditLog('UPDATE','utilisateurs',$id,"Modification utilisateur $email");
            echo json_encode(['success'=>true,'message'=>'Utilisateur mis à jour.']);
        }
    } catch (PDOException $e) {
        if ($e->getCode()==23000) echo json_encode(['success'=>false,'errors'=>["Cet email existe déjà."]]);
        else echo json_encode(['success'=>false,'errors'=>['Erreur base de données.']]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['get_user'])) {
    header('Content-Type: application/json; charset=utf-8');
    $id = filter_input(INPUT_GET,'get_user',FILTER_VALIDATE_INT);
    $u  = $pdo->prepare("SELECT id,nom,prenom,email,role,actif FROM utilisateurs WHERE id=:id");
    $u->execute([':id'=>$id]); echo json_encode($u->fetch()); exit;
}

$users = $pdo->query("SELECT *, last_login FROM utilisateurs ORDER BY role DESC, nom")->fetchAll();
$pageTitle = 'Gestion des utilisateurs';
include __DIR__.'/includes/header.php';
?>
<div class="toast-container-custom" id="toastContainer"></div>
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-3">
  <div>
    <p class="page-breadcrumb"><a href="dashboard_tresorerie.php">Tableau de bord</a> / Utilisateurs</p>
    <h1><i class="bi bi-people me-2" style="font-size:1.4rem;color:var(--brand-500)"></i>Gestion des utilisateurs</h1>
    <p><?= count($users) ?> utilisateur(s) enregistré(s)</p>
  </div>
  <button type="button" class="btn-primary-custom" id="btnNouvelUser">
    <i class="bi bi-person-plus me-2"></i>Nouvel utilisateur
  </button>
</div>

<div class="card">
  <div style="overflow-x:auto">
    <table class="table-tresorerie w-100">
      <thead>
        <tr><th>Nom</th><th>Email</th><th>Rôle</th><th>Dernière connexion</th><th class="text-center">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td><strong><?= htmlspecialchars($u['nom'].' '.$u['prenom']) ?></strong></td>
          <td style="font-size:.85rem"><?= htmlspecialchars($u['email']) ?></td>
          <td>
            <span style="background:<?= $u['role']==='admin'?'var(--brand-100)':'var(--neutral-100)' ?>;
              color:<?= $u['role']==='admin'?'var(--brand-700)':'var(--neutral-600)' ?>;
              font-size:.73rem;font-weight:700;padding:3px 9px;border-radius:20px">
              <?= $u['role']==='admin'?'Administrateur':'Utilisateur' ?>
            </span>
          </td>
          <td style="font-size:.82rem;color:var(--neutral-500)">
            <?= $u['last_login'] ? (new DateTime($u['last_login']))->format('d/m/Y H:i') : 'Jamais connecté' ?>
          </td>
          <td class="text-center">
            <button type="button" class="btn btn-sm btn-light btn-edit-user" data-id="<?= $u['id'] ?>"><i class="bi bi-pencil"></i></button>
            <?php if ($u['id'] != $_SESSION['user_id']): ?>
            <button type="button" class="btn btn-sm btn-light text-danger ms-1 btn-del-user" data-id="<?= $u['id'] ?>" data-nom="<?= htmlspecialchars($u['nom'].' '.$u['prenom'],ENT_QUOTES) ?>"><i class="bi bi-trash"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal -->
<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:var(--radius);border:none;box-shadow:var(--shadow-lg)">
      <div class="modal-header" style="border-bottom:1px solid var(--neutral-200);padding:20px 24px">
        <h5 class="modal-title" id="userModalTitle" style="font-family:var(--font-display);font-weight:700">Nouvel utilisateur</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="padding:24px">
        <div id="userError" class="alert alert-danger" style="display:none;border-radius:8px;font-size:.85rem"></div>
        <form id="userForm" novalidate>
          <input type="hidden" id="userId" name="id" value="">
          <input type="hidden" id="userAction" name="action" value="create">
          <div class="row g-3 mb-3">
            <div class="col-6">
              <label class="form-label">Nom <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="nom" required>
            </div>
            <div class="col-6">
              <label class="form-label">Prénom <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="prenom" required>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label">Email <span class="text-danger">*</span></label>
            <input type="email" class="form-control" name="email" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Rôle <span class="text-danger">*</span></label>
            <select class="form-select" name="role" required>
              <option value="utilisateur">Utilisateur</option>
              <option value="admin">Administrateur</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label" id="pwLabel">Mot de passe <span class="text-danger">*</span></label>
            <input type="password" class="form-control" id="pwField" name="password" placeholder="6 caractères minimum">
            <div class="form-text" id="pwHint"></div>
          </div>
        </form>
      </div>
      <div class="modal-footer" style="border-top:1px solid var(--neutral-200);padding:16px 24px">
        <button type="button" class="btn-outline-custom" data-bs-dismiss="modal">Annuler</button>
        <button type="button" class="btn-primary-custom ms-2" id="btnSaveUser">
          <i class="bi bi-check2-circle me-2"></i>Enregistrer
        </button>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__.'/includes/footer.php'; ?>
<script>
(function(){
  var modalEl = document.getElementById('userModal');
  var modal   = new bootstrap.Modal(modalEl);

  function resetForm(){
    document.getElementById('userForm').reset();
    document.getElementById('userForm').classList.remove('was-validated');
    document.getElementById('userId').value   = '';
    document.getElementById('userAction').value='create';
    document.getElementById('userModalTitle').textContent='Nouvel utilisateur';
    document.getElementById('userError').style.display='none';
    document.getElementById('pwLabel').innerHTML='Mot de passe <span class="text-danger">*</span>';
    document.getElementById('pwHint').textContent='';
    document.getElementById('pwField').required=true;
  }

  document.getElementById('btnNouvelUser').addEventListener('click',function(){resetForm();modal.show();});

  document.querySelectorAll('.btn-edit-user').forEach(function(btn){
    btn.addEventListener('click',async function(){
      var res=await fetch('admin_users.php?get_user='+this.dataset.id);
      var d=await res.json();
      resetForm();
      document.getElementById('userId').value=d.id;
      document.getElementById('userAction').value='update';
      document.querySelector('[name=nom]').value=d.nom;
      document.querySelector('[name=prenom]').value=d.prenom;
      document.querySelector('[name=email]').value=d.email;
      document.querySelector('[name=role]').value=d.role;
      document.getElementById('userModalTitle').textContent='Modifier l\'utilisateur';
      document.getElementById('pwLabel').innerHTML='Nouveau mot de passe <small class="text-muted">(laisser vide pour ne pas changer)</small>';
      document.getElementById('pwHint').textContent='Laisser vide pour conserver le mot de passe actuel.';
      document.getElementById('pwField').required=false;
      modal.show();
    });
  });

  document.querySelectorAll('.btn-del-user').forEach(function(btn){
    btn.addEventListener('click',async function(){
      if(!confirm('Supprimer "'+this.dataset.nom+'" ?')) return;
      var fd=new FormData(); fd.append('action','delete'); fd.append('id',this.dataset.id);
      var res=await fetch('admin_users.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
      var d=await res.json();
      if(d.success){showToast('success',d.message);setTimeout(()=>location.reload(),900);}
      else showToast('danger',d.errors.join('<br>'));
    });
  });

  document.getElementById('btnSaveUser').addEventListener('click',async function(){
    var form=document.getElementById('userForm');
    form.classList.add('was-validated');
    if(!form.checkValidity()) return;
    var btn=this; btn.disabled=true;
    btn.innerHTML='<span class="spinner-border spinner-border-sm me-2"></span>Enregistrement…';
    var fd=new FormData(form);
    var res=await fetch('admin_users.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
    var d=await res.json();
    if(d.success){modal.hide();showToast('success',d.message);setTimeout(()=>location.reload(),900);}
    else{document.getElementById('userError').innerHTML=d.errors.join('<br>');document.getElementById('userError').style.display='block';}
    btn.disabled=false; btn.innerHTML='<i class="bi bi-check2-circle me-2"></i>Enregistrer';
  });

  function showToast(type,msg){
    var c={success:'var(--emerald-600)',danger:'var(--coral-600)'};
    var id='t'+Date.now();
    document.getElementById('toastContainer').insertAdjacentHTML('beforeend',
      '<div id="'+id+'" style="background:#fff;border:1.5px solid '+c[type]+';border-left:5px solid '+c[type]+';border-radius:10px;padding:14px 18px;box-shadow:var(--shadow-lg);margin-bottom:10px;min-width:300px;font-size:.875rem">'+
      '<div style="font-weight:600;color:'+c[type]+';margin-bottom:4px">'+(type==='success'?'✓ Succès':'✗ Erreur')+'</div>'+msg+'</div>');
    setTimeout(function(){var el=document.getElementById(id);if(el)el.remove();},4500);
  }
})();
</script>
