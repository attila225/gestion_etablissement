<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_login();

header('Content-Type: application/json');
$pdo = Database::getConnection();
$count = (int)$pdo->query("SELECT COUNT(*) AS nb FROM notifications WHERE statut = 'EN_ATTENTE'")->fetch()['nb'];
echo json_encode(['count' => $count]);
