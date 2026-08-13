<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN']);

$pdo = Database::getConnection();
$search = clean($_GET['q'] ?? '');

$where = '1=1'; $params = [];
if ($search !== '') {
    $where = '(nom LIKE ? OR prenom LIKE ? OR matricule LIKE ?)';
    $params = ["%$search%","%$search%","%$search%"];
}

$stmt = $pdo->prepare("SELECT * FROM enseignants WHERE $where ORDER BY nom, prenom");
$stmt->execute($params);
$enseignants = $stmt->fetchAll();

$pageTitle = 'Gestion des enseignants';
include __DIR__ . '/../../includes/header.php';
?>

<div class="flex-between" style="margin-bottom:18px;">
    <form method="GET" style="display:flex;gap:8px;">
        <input type="text" name="q" placeholder="Rechercher..." value="<?= e($search) ?>" style="width:240px;">
        <button class="btn btn-outline" type="submit">Rechercher</button>
    </form>
    <a href="ajouter.php" class="btn btn-amber"><i class="fa-solid fa-plus"></i> Nouvel enseignant</a>
</div>

<div class="table-wrap">
<table>
    <thead>
        <tr><th>Matricule</th><th>Nom & Prénoms</th><th>Spécialité</th><th>Contrat</th><th>Rémunération</th><th>Statut</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php if (empty($enseignants)): ?>
        <tr><td colspan="7" class="empty-state">Aucun enseignant enregistré.</td></tr>
    <?php endif; ?>
    <?php foreach ($enseignants as $en): ?>
        <tr>
            <td class="text-mono"><?= e($en['matricule']) ?></td>
            <td><strong><?= e($en['nom'] . ' ' . $en['prenom']) ?></strong><br><small style="color:var(--gray-500);"><?= e($en['telephone']) ?></small></td>
            <td><?= e($en['specialite'] ?? '-') ?></td>
            <td><?= e($en['type_contrat']) ?></td>
            <td>
                <?php if ($en['mode_remuneration'] === 'FIXE'): ?>
                    <?= money((float)$en['salaire_fixe']) ?> / mois
                <?php else: ?>
                    <?= money((float)$en['taux_horaire']) ?> / heure
                <?php endif; ?>
            </td>
            <td>
                <?php $bc = $en['statut']==='ACTIF' ? 'badge-green' : ($en['statut']==='SUSPENDU' ? 'badge-amber' : 'badge-red'); ?>
                <span class="badge <?= $bc ?>"><?= e($en['statut']) ?></span>
            </td>
            <td>
                <a href="fiche.php?id=<?= $en['id'] ?>" class="btn btn-outline btn-sm">Fiche</a>
                <a href="modifier.php?id=<?= $en['id'] ?>" class="btn btn-outline btn-sm">Modifier</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
