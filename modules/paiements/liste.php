<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$dateDebut = clean($_GET['date_debut'] ?? date('Y-m-01'));
$dateFin   = clean($_GET['date_fin'] ?? date('Y-m-d'));
$search    = clean($_GET['q'] ?? '');

$where = ['p.date_paiement BETWEEN ? AND ?'];
$params = [$dateDebut, $dateFin];
if ($search !== '') {
    $where[] = '(e.nom LIKE ? OR e.prenom LIKE ? OR p.reference LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT p.*, e.nom, e.prenom, e.matricule, c.nom AS classe_nom, u.nom AS caissier_nom
     FROM paiements p
     JOIN inscriptions i ON i.id = p.inscription_id
     JOIN eleves e ON e.id = i.eleve_id
     JOIN classes c ON c.id = i.classe_id
     LEFT JOIN utilisateurs u ON u.id = p.encaisse_par
     WHERE $whereSql
     ORDER BY p.date_paiement DESC, p.id DESC"
);
$stmt->execute($params);
$paiements = $stmt->fetchAll();

$totalPeriode = array_sum(array_column($paiements, 'montant'));

$pageTitle = 'Historique des paiements';
include __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <form method="GET" class="filters-bar">
        <div class="form-group"><label>Du</label><input type="date" name="date_debut" value="<?= e($dateDebut) ?>"></div>
        <div class="form-group"><label>Au</label><input type="date" name="date_fin" value="<?= e($dateFin) ?>"></div>
        <div class="form-group"><label>Recherche</label><input type="text" name="q" placeholder="Nom, référence..." value="<?= e($search) ?>"></div>
        <button type="submit" class="btn btn-primary">Filtrer</button>
    </form>
</div>

<div class="kpi-grid">
    <div class="kpi-card green">
        <div class="kpi-label">Total encaissé sur la période</div>
        <div class="kpi-value" style="font-size:22px;"><?= money($totalPeriode) ?></div>
        <div class="kpi-sub"><?= count($paiements) ?> paiement(s)</div>
    </div>
</div>

<div class="table-wrap">
<table>
    <thead><tr><th>Référence</th><th>Date</th><th>Élève</th><th>Classe</th><th>Mode</th><th class="text-right">Montant</th><th>Encaissé par</th><th></th></tr></thead>
    <tbody>
    <?php if (empty($paiements)): ?>
        <tr><td colspan="8" class="empty-state">Aucun paiement sur cette période.</td></tr>
    <?php endif; ?>
    <?php foreach ($paiements as $p): ?>
        <tr>
            <td class="text-mono"><?= e($p['reference']) ?></td>
            <td><?= fdate($p['date_paiement']) ?></td>
            <td><?= e($p['nom'] . ' ' . $p['prenom']) ?> <br><small style="color:var(--gray-500);"><?= e($p['matricule']) ?></small></td>
            <td><?= e($p['classe_nom']) ?></td>
            <td><?= e($p['mode_paiement']) ?></td>
            <td class="text-right"><strong><?= money((float)$p['montant']) ?></strong></td>
            <td><?= e($p['caissier_nom'] ?? '-') ?></td>
            <td><a href="recu.php?id=<?= $p['id'] ?>" target="_blank" class="btn btn-outline btn-sm">Reçu</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
