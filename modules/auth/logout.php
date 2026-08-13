<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/database.php';

if (!empty($_SESSION['user_id'])) {
    $pdo = Database::getConnection();
    log_activity($pdo, $_SESSION['user_id'], 'DECONNEXION', 'Déconnexion utilisateur');
}

session_unset();
session_destroy();
redirect(APP_URL . '/modules/auth/login.php');
