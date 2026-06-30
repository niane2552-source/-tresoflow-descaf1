<?php
/**
 * auth.php - Fonctions d'authentification et sécurité
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'use_strict_mode' => true,
    ]);
}

require_once dirname(__DIR__) . '/config/db.php';

/**
 * Vérifie si l'utilisateur est connecté, sinon redirige vers login
 */
function requireLogin(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . 'login.php');
        exit;
    }
}

/**
 * Vérifie si l'utilisateur est admin
 */
function requireAdmin(): void {
    requireLogin();
    if ($_SESSION['user_role'] !== 'admin') {
        http_response_code(403);
        die('<div style="text-align:center;padding:60px;font-family:sans-serif">
            <h2 style="color:#e11d48">Accès refusé</h2>
            <p>Vous n\'avez pas les droits pour accéder à cette page.</p>
            <a href="dashboard_tresorerie.php" style="color:#4338ca">← Retour au tableau de bord</a>
        </div>');
    }
}

/**
 * Connecte un utilisateur
 */
function loginUser(string $email, string $password): array {
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE email = :email AND actif = 1");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        return ['success' => false, 'message' => 'Email ou mot de passe incorrect.'];
    }

    // Régénérer l'ID de session (protection fixation)
    session_regenerate_id(true);

    $_SESSION['user_id']    = $user['id'];
    $_SESSION['user_nom']   = $user['nom'] . ' ' . $user['prenom'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];

    // Mettre à jour last_login
    $pdo->prepare("UPDATE utilisateurs SET last_login = NOW() WHERE id = :id")
        ->execute([':id' => $user['id']]);

    // Journaliser la connexion
    auditLog('LOGIN', 'utilisateurs', $user['id'], 'Connexion réussie');

    return ['success' => true];
}

/**
 * Déconnecte l'utilisateur
 */
function logoutUser(): void {
    auditLog('LOGOUT', 'utilisateurs', $_SESSION['user_id'] ?? null, 'Déconnexion');
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

/**
 * Enregistre une action dans le journal d'audit
 */
function auditLog(string $action, string $table = '', ?int $id_cible = null, string $details = ''): void {
    try {
        $pdo = getPDO();
        $pdo->prepare(
            "INSERT INTO audit_log (id_user, action, table_cible, id_cible, details, ip)
             VALUES (:uid, :action, :table, :id_cible, :details, :ip)"
        )->execute([
            ':uid'      => $_SESSION['user_id'] ?? null,
            ':action'   => $action,
            ':table'    => $table,
            ':id_cible' => $id_cible,
            ':details'  => $details,
            ':ip'       => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
    } catch (Exception $e) {
        // Ne pas bloquer l'application si l'audit échoue
    }
}

/**
 * Retourne l'utilisateur connecté
 */
function currentUser(): array {
    return [
        'id'    => $_SESSION['user_id']    ?? null,
        'nom'   => $_SESSION['user_nom']   ?? '',
        'email' => $_SESSION['user_email'] ?? '',
        'role'  => $_SESSION['user_role']  ?? '',
    ];
}

function isAdmin(): bool {
    return ($_SESSION['user_role'] ?? '') === 'admin';
}
