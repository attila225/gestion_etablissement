<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM enseignants WHERE id = ?");
$stmt->execute([$id]);
$en = $stmt->fetch();
if (!$en) { set_flash('error','Enseignant introuvable.'); redirect(APP_URL.'/modules/enseignants/liste.php'); }

// Affectations (classes/matières enseignées)
$stmt = $pdo->prepare(
    "SELECT af.*, c.nom AS classe_nom, m.nom AS matiere_nom FROM affectations_enseignants af
     JOIN classes c ON c.id = af.classe_id
     JOIN matieres m ON m.id = af.matiere_id
     JOIN annees_scolaires a ON a.id = af.annee_scolaire_id
     WHERE af.enseignant_id = ? AND a.est_active = 1"
);
$stmt->execute([$id]);
$affectations = $stmt->fetchAll();

// Historique de paie
$stmt = $pdo->prepare("SELECT * FROM paies_enseignants WHERE enseignant_id = ? ORDER BY annee DESC, mois DESC LIMIT 12");
$stmt->execute([$id]);
$paies = $stmt->fetchAll();

$moisNoms = [1=>'Janvier',2=>'Février',3=>'Mars',4=>'Avril',5=>'Mai',6=>'Juin',7=>'Juillet',8=>'Août',9=>'Septembre',10=>'Octobre',11=>'Novembre',12=>'Décembre'];

$pageTitle = 'Fiche enseignant';
include __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <div>
            <h2 style="margin:0;"><?= e($en['nom'] . ' ' . $en['prenom']) ?></h2>
            <p style="margin:2px 0;color:var(--gray-500);font-size:13px;">
                Matricule <span class="text-mono"><?= e($en['matricule']) ?></span>
                &middot; <?= e($en['specialite'] ?? '-') ?> &middot; <?= e($en['type_contrat']) ?>
            </p>
        </div>
        <div>
            <a href="modifier.php?id=<?= $id ?>" class="btn btn-outline">Modifier</a>
            <a href="<?= APP_URL ?>/modules/enseignants/paie.php?enseignant_id=<?= $id ?>" class="btn btn-amber">Gérer la paie</a>
        </div>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Mode de rémunération</div>
        <div class="kpi-value" style="font-size:20px;">
            <?= $en['mode_remuneration'] === 'FIXE' ? money((float)$en['salaire_fixe']) . '/mois' : money((float)$en['taux_horaire']) . '/h' ?>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Classes affectées</div>
        <div class="kpi-value"><?= count($affectations) ?></div>
    </div>
    <div class="kpi-card <?= $en['statut']==='ACTIF'?'green':'red' ?>">
        <div class="kpi-label">Statut</div>
        <div class="kpi-value" style="font-size:20px;"><?= e($en['statut']) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Affectations (année en cours)</h3></div>
    <?php if (empty($affectations)): ?>
        <p class="empty-state">Aucune affectation enregistrée.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Classe</th><th>Matière</th><th>Heures/semaine</th></tr></thead>
                <tbody>
                <?php foreach ($affectations as $a): ?>
                    <tr><td><?= e($a['classe_nom']) ?></td><td><?= e($a['matiere_nom']) ?></td><td><?= e($a['heures_semaine']) ?> h</td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header"><h3>Historique de paie</h3></div>
    <?php if (empty($paies)): ?>
        <p class="empty-state">Aucun paiement de salaire enregistré.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Période</th><th class="text-right">Net</th><th>Statut</th><th>Date paiement</th></tr></thead>
                <tbody>
                <?php foreach ($paies as $p): ?>
                    <tr>
                        <td><?= e($moisNoms[(int)$p['mois']] . ' ' . $p['annee']) ?></td>
                        <td class="text-right"><?= money((float)$p['montant_net']) ?></td>
                        <td>
                            <?php $bc = $p['statut_paiement']==='PAYE'?'badge-green':($p['statut_paiement']==='PARTIEL'?'badge-amber':'badge-red'); ?>
                            <span class="badge <?= $bc ?>"><?= e($p['statut_paiement']) ?></span>
                        </td>
                        <td><?= fdate($p['date_paiement']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
