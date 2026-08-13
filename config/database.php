<?php
/**
 * Connexion PDO centralisée (pattern Singleton)
 */
require_once __DIR__ . '/config.php';

class Database
{
    private static ?PDO $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            try {
                $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ];
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                if (APP_ENV === 'development') {
                    die('Erreur de connexion à la base de données : ' . $e->getMessage());
                }
                die('Erreur de connexion à la base de données. Contactez l\'administrateur.');
            }
        }
        return self::$instance;
    }

    // Empêche le clonage / la sérialisation du singleton
    private function __construct() {}
    private function __clone() {}
}
