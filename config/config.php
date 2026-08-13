<?php
/**
 * Configuration générale de l'application
 */

// --- Environnement ---
define('APP_ENV', 'development'); // 'development' ou 'production'
define('APP_NAME', "Gestion d'Établissement");
define('APP_URL', 'http://localhost/gestion_etablissement');

// --- Base de données ---
define('DB_HOST', 'localhost');
define('DB_NAME', 'gestion_etablissement');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// --- Sécurité ---
define('SESSION_LIFETIME', 3600 * 8); // 8h
define('PASSWORD_MIN_LENGTH', 8);

// --- Chemins ---
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');
define('UPLOAD_URL', APP_URL . '/uploads');

// --- Notifications (SMS/Email) - à configurer selon le fournisseur choisi ---
define('SMS_PROVIDER', 'NONE');      // ex: 'TWILIO', 'ORANGE_SMS_API', 'NONE'
define('SMS_API_KEY', '');
define('SMS_SENDER_ID', APP_NAME);

define('MAIL_HOST', 'smtp.example.com');
define('MAIL_PORT', 587);
define('MAIL_USER', '');
define('MAIL_PASS', '');
define('MAIL_FROM', 'no-reply@etablissement.local');
define('MAIL_FROM_NAME', APP_NAME);

// --- Affichage des erreurs ---
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

date_default_timezone_set('Africa/Abidjan');
