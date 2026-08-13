<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);
$anneeId = $annee['id'] ?? 0;

// --- KPI : effectif total actif ---
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS nb FROM inscriptions i
     JOIN eleves e ON e.id = i.eleve_id
     WHERE i.annee_scolaire_id = ? AND e.statut = 'ACTIF'"
);
$stmt->execute([$anneeId]);
$effectifTotal = (int)$stmt->fetch()['nb'];

// --- KPI : nombre de classes ---
$stmt = $pdo->prepare("SELECT COUNT(*) AS nb FROM classes WHERE annee_scolaire_id = ?");
$stmt->execute([$anneeId]);
$nbClasses = (int)$stmt->fetch()['nb'];

// --- KPI : nombre d'enseignants actifs ---
$nbEnseignants = (int)$pdo->query("SELECT COUNT(*) AS nb FROM enseignants WHERE statut = 'ACTIF'")->fetch()['nb'];

// --- KPI : montant total recouvré (paiements élèves) sur l'année active ---
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(p.montant),0) AS total FROM paiements p
     JOIN inscriptions i ON i.id = p.inscription_id
     WHERE i.annee_scolaire_id = ?"
);
$stmt->execute([$anneeId]);
$totalRecouvre = (float)$stmt->fetch()['total'];

// --- KPI : total dû / total impayé (via la vue v_soldes_eleves) ---
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(total_du),0) AS du, COALESCE(SUM(solde_restant),0) AS reste
     FROM v_soldes_eleves WHERE annee_scolaire = ?"
);
$stmt->execute([$annee['libelle'] ?? '']);
$soldes = $stmt->fetch() ?: ['du' => 0, 'reste' => 0];

// --- Liste des élèves avec plus gros impayés (top 8) ---
$stmt = $pdo->prepare(
    "SELECT * FROM v_soldes_eleves WHERE annee_scolaire = ? AND solde_restant > 0
     ORDER BY solde_restant DESC LIMIT 8"
);
$stmt->execute([$annee['libelle'] ?? '']);
$topImpayes = $stmt->fetchAll();

// --- Notifications en attente ---
$nbNotifsAttente = (int)$pdo->query("SELECT COUNT(*) AS nb FROM notifications WHERE statut = 'EN_ATTENTE'")->fetch()['nb'];

$pageTitle = 'Tableau de bord';
include __DIR__ . '/includes/header.php';
?>

<?php if (!$annee): ?>
    <div class="alert alert-warning">Aucune année scolaire active n'est définie. Rendez-vous dans les paramètres pour en activer une.</div>
<?php else: ?>
    <p style="color:var(--gray-500); margin-top:-14px; margin-bottom:22px; font-size:13px;">
        Année scolaire en cours : <strong><?= e($annee['libelle']) ?></strong>
    </p>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label"><i class="fa-solid fa-user-graduate"></i> Élèves inscrits</div>
            <div class="kpi-value"><?= number_format($effectifTotal, 0, ',', ' ') ?></div>
            <div class="kpi-sub"><?= $nbClasses ?> classes actives</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><i class="fa-solid fa-chalkboard-user"></i> Enseignants actifs</div>
            <div class="kpi-value"><?= number_format($nbEnseignants, 0, ',', ' ') ?></div>
        </div>
        <div class="kpi-card green">
            <div class="kpi-label"><i class="fa-solid fa-sack-dollar"></i> Total encaissé</div>
            <div class="kpi-value" style="font-size:22px;"><?= money($totalRecouvre) ?></div>
            <div class="kpi-sub">sur <?= money((float)$soldes['du']) ?> facturés</div>
        </div>
        <div class="kpi-card red">
            <div class="kpi-label"><i class="fa-solid fa-triangle-exclamation"></i> Reste à recouvrer</div>
            <div class="kpi-value" style="font-size:22px;"><?= money((float)$soldes['reste']) ?></div>
            <div class="kpi-sub"><?= $nbNotifsAttente ?> notification(s) en attente d'envoi</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Élèves ayant le plus d'impayés</h3>
            <a href="<?= APP_URL ?>/modules/paiements/soldes.php" class="btn btn-outline btn-sm">Voir tous les soldes</a>
        </div>
        <?php if (empty($topImpayes)): ?>
            <div class="empty-state">
                <div class="icon"><i class="fa-solid fa-champagne-glasses"></i></div>
                <p>Aucun impayé à signaler pour le moment.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Matricule</th><th>Élève</th><th>Classe</th>
                        <th class="text-right">Total dû</th><th class="text-right">Payé</th><th class="text-right">Solde</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($topImpayes as $row): ?>
                    <tr>
                        <td class="text-mono"><?= e($row['matricule']) ?></td>
                        <td><?= e($row['nom_complet']) ?></td>
                        <td><?= e($row['classe']) ?></td>
                        <td class="text-right"><?= money((float)$row['total_du']) ?></td>
                        <td class="text-right"><?= money((float)$row['total_paye']) ?></td>
                        <td class="text-right"><span class="badge badge-red"><?= money((float)$row['solde_restant']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
