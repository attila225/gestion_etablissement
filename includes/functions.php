<?php
/**
 * Fonctions utilitaires globales
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(SESSION_LIFETIME ?? 28800);
    session_start();
}

/** Nettoie une chaîne pour affichage sécurisé (protection XSS) */
function e(?string $str): string
{
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/** Nettoie une entrée utilisateur brute */
function clean($data): string
{
    return trim(strip_tags($data ?? ''));
}

/** Redirection avec arrêt d'exécution */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Message flash (succès / erreur) stocké en session pour affichage après redirection */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][$type] = $message;
}

function get_flash(): array
{
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flash;
}

/** Formate un montant en devise (FCFA par défaut) */
function money(float $amount, string $devise = 'FCFA'): string
{
    return number_format($amount, 0, ',', ' ') . ' ' . $devise;
}

/** Formate une date au format français */
function fdate(?string $date, string $format = 'd/m/Y'): string
{
    if (empty($date) || $date === '0000-00-00') return '-';
    $d = DateTime::createFromFormat('Y-m-d', substr($date, 0, 10));
    return $d ? $d->format($format) : '-';
}

/** Calcule l'âge à partir d'une date de naissance */
function calc_age(?string $date_naissance): ?int
{
    if (empty($date_naissance)) return null;
    $dn = new DateTime($date_naissance);
    $now = new DateTime();
    return $now->diff($dn)->y;
}

/** Génère un matricule unique pour un élève : ETB-2026-000123 */
function generate_matricule(PDO $pdo, string $prefix = 'ELV'): string
{
    $year = date('Y');
    $stmt = $pdo->query("SELECT COUNT(*) AS nb FROM eleves WHERE YEAR(created_at) = $year");
    $nb = (int)$stmt->fetch()['nb'] + 1;
    return sprintf('%s-%s-%06d', $prefix, $year, $nb);
}

/** Génère une référence de reçu de paiement unique */
function generate_reference_paiement(PDO $pdo): string
{
    $date = date('Ymd');
    $stmt = $pdo->query("SELECT COUNT(*) AS nb FROM paiements WHERE DATE(created_at) = CURDATE()");
    $nb = (int)$stmt->fetch()['nb'] + 1;
    return sprintf('REC-%s-%04d', $date, $nb);
}

/** Génère un matricule enseignant unique */
function generate_matricule_enseignant(PDO $pdo): string
{
    $year = date('Y');
    $stmt = $pdo->query("SELECT COUNT(*) AS nb FROM enseignants WHERE YEAR(created_at) = $year");
    $nb = (int)$stmt->fetch()['nb'] + 1;
    return sprintf('ENS-%s-%04d', $year, $nb);
}

/** Récupère l'année scolaire active */
function get_annee_active(PDO $pdo): ?array
{
    $stmt = $pdo->query("SELECT * FROM annees_scolaires WHERE est_active = 1 LIMIT 1");
    $result = $stmt->fetch();
    return $result ?: null;
}

/** Retourne une mention littérale à partir d'une moyenne sur 20 */
function get_mention(float $moyenne): string
{
    if ($moyenne >= 16) return 'Très Bien';
    if ($moyenne >= 14) return 'Bien';
    if ($moyenne >= 12) return 'Assez Bien';
    if ($moyenne >= 10) return 'Passable';
    return 'Insuffisant';
}

/** Valide un numéro de téléphone simple (format international ou local) */
function is_valid_phone(string $phone): bool
{
    return (bool)preg_match('/^[0-9+\s\-()]{8,20}$/', $phone);
}

/** Pagination : calcule l'offset SQL */
function get_pagination_offset(int $page, int $perPage = 25): int
{
    $page = max(1, $page);
    return ($page - 1) * $perPage;
}

/** Génère les liens de pagination HTML (Bootstrap) */
function render_pagination(int $currentPage, int $totalPages, string $baseUrl): string
{
    if ($totalPages <= 1) return '';
    $html = '<nav><ul class="pagination">';
    for ($i = 1; $i <= $totalPages; $i++) {
        $active = $i === $currentPage ? 'active' : '';
        $sep = strpos($baseUrl, '?') !== false ? '&' : '?';
        $html .= "<li class=\"page-item $active\"><a class=\"page-link\" href=\"{$baseUrl}{$sep}page={$i}\">{$i}</a></li>";
    }
    $html .= '</ul></nav>';
    return $html;
}

/** Journalise une action (audit trail) */
function log_activity(PDO $pdo, ?int $userId, string $action, string $details = ''): void
{
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO logs_activite (utilisateur_id, action, details, ip_address) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$userId, $action, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Exception $e) {
        // silencieux : le log ne doit jamais casser l'application
    }
}
