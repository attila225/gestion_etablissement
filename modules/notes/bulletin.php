<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/notes_calc.php';
require_role(['ADMIN','ENSEIGNANT','SURVEILLANT','COMPTABLE']);

$pdo = Database::getConnection();
$inscriptionId = (int)($_GET['inscription_id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT i.*, e.nom, e.prenom, e.matricule, e.date_naissance, c.nom AS classe_nom, c.id AS classe_id, a.libelle AS annee_libelle
     FROM inscriptions i
     JOIN eleves e ON e.id = i.eleve_id
     JOIN classes c ON c.id = i.classe_id
     JOIN annees_scolaires a ON a.id = i.annee_scolaire_id
     WHERE i.id = ?"
);
$stmt->execute([$inscriptionId]);
$inscription = $stmt->fetch();
if (!$inscription) { set_flash('error','Inscription introuvable.'); redirect(APP_URL.'/modules/eleves/liste.php'); }

$periodes = $pdo->prepare("SELECT * FROM periodes WHERE annee_scolaire_id = ? ORDER BY ordre");
$periodes->execute([$inscription['annee_scolaire_id']]);
$periodes = $periodes->fetchAll();

$periodeId = (int)($_GET['periode_id'] ?? ($periodes[0]['id'] ?? 0));

// Recalcul à la demande (bouton) — sinon on affiche le cache existant
if (($_GET['recalculer'] ?? '') === '1' && $periodeId) {
    require_role(['ADMIN','ENSEIGNANT']);
    recalculer_moyennes_classe($pdo, (int)$inscription['classe_id'], $periodeId);
    set_flash('success', 'Moyennes recalculées.');
    redirect(APP_URL . '/modules/notes/bulletin.php?inscription_id=' . $inscriptionId . '&periode_id=' . $periodeId);
}

$moyennesMatieres = [];
$moyenneGenerale = null;
if ($periodeId) {
    $stmt = $pdo->prepare(
        "SELECT mm.*, m.nom AS matiere_nom FROM moyennes_matieres mm
         JOIN matieres m ON m.id = mm.matiere_id
         WHERE mm.inscription_id = ? AND mm.periode_id = ? ORDER BY m.nom"
    );
    $stmt->execute([$inscriptionId, $periodeId]);
    $moyennesMatieres = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT * FROM moyennes_generales WHERE inscription_id = ? AND periode_id = ?");
    $stmt->execute([$inscriptionId, $periodeId]);
    $moyenneGenerale = $stmt->fetch();
}

$pageTitle = 'Bulletin de notes';
include __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <div>
            <h2 style="margin:0;"><?= e($inscription['nom'] . ' ' . $inscription['prenom']) ?></h2>
            <p style="margin:2px 0;color:var(--gray-500);font-size:13px;">
                <?= e($inscription['matricule']) ?> &middot; Classe <?= e($inscription['classe_nom']) ?> &middot; Année <?= e($inscription['annee_libelle']) ?>
            </p>
        </div>
        <form method="GET" style="display:flex; gap:8px;">
            <input type="hidden" name="inscription_id" value="<?= $inscriptionId ?>">
            <select name="periode_id" onchange="this.form.submit()">
                <?php foreach ($periodes as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $periodeId===(int)$p['id']?'selected':'' ?>><?= e($p['nom']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (has_role('ADMIN') || has_role('ENSEIGNANT')): ?>
            <a href="?inscription_id=<?= $inscriptionId ?>&periode_id=<?= $periodeId ?>&recalculer=1" class="btn btn-outline">Recalculer</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Résultats par matière</h3></div>
    <?php if (empty($moyennesMatieres)): ?>
        <div class="empty-state">
            <p>Aucune moyenne calculée pour cette période. Assurez-vous que des notes ont été saisies, puis cliquez sur "Recalculer".</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Matière</th><th class="text-right">Moyenne / 20</th><th class="text-right">Coefficient</th><th>Appréciation</th></tr></thead>
                <tbody>
                <?php foreach ($moyennesMatieres as $m): ?>
                    <tr>
                        <td><?= e($m['matiere_nom']) ?></td>
                        <td class="text-right"><strong><?= number_format((float)$m['moyenne'],2) ?></strong></td>
                        <td class="text-right"><?= number_format((float)$m['coefficient'],2) ?></td>
                        <td><?= e($m['appreciation']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($moyenneGenerale): ?>
<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Moyenne générale</div>
        <div class="kpi-value"><?= number_format((float)$moyenneGenerale['moyenne_generale'],2) ?>/20</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Rang</div>
        <div class="kpi-value"><?= $moyenneGenerale['rang_classe'] ?>e</div>
        <div class="kpi-sub">sur <?= $moyenneGenerale['effectif_classe'] ?> élèves</div>
    </div>
    <div class="kpi-card green">
        <div class="kpi-label">Mention</div>
        <div class="kpi-value" style="font-size:20px;"><?= e($moyenneGenerale['mention']) ?></div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
