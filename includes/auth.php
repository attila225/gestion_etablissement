<?php
/**
 * Authentification & contrôle d'accès par rôle (RBAC)
 * À inclure en tête de chaque page protégée :
 *   require_once __DIR__ . '/../../includes/auth.php';
 *   require_role(['ADMIN', 'COMPTABLE']); // rôles autorisés sur la page
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/** Vérifie que l'utilisateur est connecté, sinon redirige vers le login */
function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        set_flash('error', 'Veuillez vous connecter pour accéder à cette page.');
        redirect(APP_URL . '/modules/auth/login.php');
    }
    // Expiration de session par inactivité
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_LIFETIME) {
        session_unset();
        session_destroy();
        redirect(APP_URL . '/modules/auth/login.php?expired=1');
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Vérifie que l'utilisateur connecté possède l'un des rôles autorisés.
 * @param array $roles ex: ['ADMIN', 'COMPTABLE']
 */
function require_role(array $roles): void
{
    require_login();
    if (!in_array($_SESSION['user_role'], $roles, true)) {
        http_response_code(403);
        set_flash('error', "Vous n'avez pas les droits nécessaires pour accéder à cette page.");
        redirect(APP_URL . '/index.php');
    }
}

/** Retourne true si l'utilisateur connecté a le rôle donné */
function has_role(string $role): bool
{
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/** Retourne l'utilisateur courant (id, nom, prenom, role...) */
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) return null;
    return [
        'id'     => $_SESSION['user_id'],
        'nom'    => $_SESSION['user_nom'],
        'prenom' => $_SESSION['user_prenom'],
        'role'   => $_SESSION['user_role'],
        'email'  => $_SESSION['user_email'],
    ];
}

/** Génère et vérifie un jeton CSRF pour sécuriser les formulaires */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        die('Session expirée ou requête invalide (CSRF). Veuillez rafraîchir la page et réessayer.');
    }
}
