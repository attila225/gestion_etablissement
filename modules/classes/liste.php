<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);

$stmt = $pdo->prepare(
    "SELECT c.*, n.nom AS niveau_nom, cy.nom AS cycle_nom,
            CONCAT(en.nom, ' ', en.prenom) AS titulaire,
            (SELECT COUNT(*) FROM inscriptions i WHERE i.classe_id = c.id) AS effectif
     FROM classes c
     JOIN niveaux n ON n.id = c.niveau_id
     JOIN cycles cy ON cy.id = n.cycle_id
     LEFT JOIN enseignants en ON en.id = c.enseignant_principal_id
     WHERE c.annee_scolaire_id = ?
     ORDER BY cy.ordre, n.ordre, c.nom"
);
$stmt->execute([$annee['id'] ?? 0]);
$classes = $stmt->fetchAll();

$pageTitle = 'Classes & Niveaux';
include __DIR__ . '/../../includes/header.php';
?>

<div class="flex-between" style="margin-bottom:18px;">
    <p style="color:var(--gray-500); margin:0; font-size:13px;">Année scolaire : <strong><?= e($annee['libelle'] ?? '-') ?></strong></p>
    <a href="ajouter.php" class="btn btn-amber"><i class="fa-solid fa-plus"></i> Nouvelle classe</a>
</div>

<?php
$cycleActuel = null;
foreach ($classes as $c):
    if ($cycleActuel !== $c['cycle_nom']):
        if ($cycleActuel !== null) echo '</div></div>';
        $cycleActuel = $c['cycle_nom'];
        echo '<div class="card"><div class="card-header"><h3>' . e($cycleActuel) . '</h3></div><div class="table-wrap"><table><thead><tr><th>Niveau</th><th>Classe</th><th>Titulaire</th><th>Effectif</th><th>Capacité</th><th>Salle</th><th>Actions</th></tr></thead><tbody>';
    endif;
    ?>
    <tr>
        <td><?= e($c['niveau_nom']) ?></td>
        <td><strong><?= e($c['nom']) ?></strong></td>
        <td><?= e($c['titulaire'] ?? 'Non assigné') ?></td>
        <td><?= (int)$c['effectif'] ?></td>
        <td><?= (int)$c['capacite_max'] ?></td>
        <td><?= e($c['salle'] ?? '-') ?></td>
        <td>
            <a href="modifier.php?id=<?= $c['id'] ?>" class="btn btn-outline btn-sm">Modifier</a>
        </td>
    </tr>
<?php endforeach; ?>
<?php if (!empty($classes)) echo '</tbody></table></div></div>'; ?>

<?php if (empty($classes)): ?>
    <div class="empty-state">
        <div class="icon"><i class="fa-solid fa-school"></i></div>
        <p>Aucune classe créée pour cette année scolaire.</p>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
