<?php
/**
 * auth/session.php
 * Gestion des sessions sécurisées et des droits d'accès
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_secure'   => false, // true en HTTPS
        'cookie_samesite' => 'Strict',
        'use_strict_mode' => true,
    ]);
}

/**
 * Vérifie si l'utilisateur est connecté, sinon redirige vers login
 */
function requireLogin(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . getBaseUrl() . 'login.php');
        exit;
    }
}

/**
 * Vérifie si l'utilisateur a le rôle requis
 */
function requireRole(string ...$roles): void {
    requireLogin();
    if (!in_array($_SESSION['user_role'] ?? '', $roles)) {
        header('Location: ' . getBaseUrl() . 'dashboard_tresorerie.php?error=acces_refuse');
        exit;
    }
}

/**
 * Retourne true si l'utilisateur a le rôle admin
 */
function isAdmin(): bool {
    return ($_SESSION['user_role'] ?? '') === 'admin';
}

/**
 * Retourne true si l'utilisateur peut modifier les données
 */
function canEdit(): bool {
    return in_array($_SESSION['user_role'] ?? '', ['admin', 'tresorier']);
}

/**
 * URL de base du projet
 */
function getBaseUrl(): string {
    return '/tresorerie/';
}

/**
 * Enregistre une action dans le journal d'audit
 */
function auditLog(PDO $pdo, string $action, string $table = '', int $id = 0, string $details = ''): void {
    try {
        $pdo->prepare(
            "INSERT INTO audit_log (id_user, action, table_cible, id_cible, details, ip)
             VALUES (:uid, :action, :table, :id, :details, :ip)"
        )->execute([
            ':uid'     => $_SESSION['user_id'] ?? null,
            ':action'  => $action,
            ':table'   => $table,
            ':id'      => $id ?: null,
            ':details' => $details,
            ':ip'      => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
    } catch (PDOException $e) {
        // Ne pas bloquer l'appli si l'audit échoue
    }
}

/**
 * Retourne les infos de l'utilisateur connecté
 */
function currentUser(): array {
    return [
        'id'     => $_SESSION['user_id']    ?? 0,
        'nom'    => $_SESSION['user_nom']   ?? '',
        'prenom' => $_SESSION['user_prenom']?? '',
        'email'  => $_SESSION['user_email'] ?? '',
        'role'   => $_SESSION['user_role']  ?? '',
    ];
}
