<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT','COMPTABLE','ENSEIGNANT']);

$pdo = Database::getConnection();
$eleveId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM eleves WHERE id = ?");
$stmt->execute([$eleveId]);
$eleve = $stmt->fetch();
if (!$eleve) { set_flash('error', 'Élève introuvable.'); redirect(APP_URL . '/modules/eleves/liste.php'); }

// Inscription active (année active)
$annee = get_annee_active($pdo);
$stmt = $pdo->prepare(
    "SELECT i.*, c.nom AS classe_nom, n.nom AS niveau_nom FROM inscriptions i
     JOIN classes c ON c.id = i.classe_id
     JOIN niveaux n ON n.id = c.niveau_id
     WHERE i.eleve_id = ? AND i.annee_scolaire_id = ?"
);
$stmt->execute([$eleveId, $annee['id'] ?? 0]);
$inscription = $stmt->fetch();

// Tuteurs
$stmt = $pdo->prepare(
    "SELECT t.* FROM tuteurs t JOIN eleves_tuteurs et ON et.tuteur_id = t.id WHERE et.eleve_id = ?"
);
$stmt->execute([$eleveId]);
$tuteurs = $stmt->fetchAll();

// Solde
$solde = null;
if ($inscription) {
    $stmt = $pdo->prepare("SELECT * FROM v_soldes_eleves WHERE inscription_id = ?");
    $stmt->execute([$inscription['id']]);
    $solde = $stmt->fetch();
}

// Historique des paiements
$paiements = [];
if ($inscription) {
    $stmt = $pdo->prepare("SELECT * FROM paiements WHERE inscription_id = ? ORDER BY date_paiement DESC");
    $stmt->execute([$inscription['id']]);
    $paiements = $stmt->fetchAll();
}

// Moyennes générales par période
$moyennes = [];
if ($inscription) {
    $stmt = $pdo->prepare(
        "SELECT mg.*, p.nom AS periode_nom FROM moyennes_generales mg
         JOIN periodes p ON p.id = mg.periode_id
         WHERE mg.inscription_id = ? ORDER BY p.ordre"
    );
    $stmt->execute([$inscription['id']]);
    $moyennes = $stmt->fetchAll();
}

$pageTitle = 'Fiche élève — ' . $eleve['nom'] . ' ' . $eleve['prenom'];
include __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <div style="display:flex;gap:18px;align-items:center;">
            <?php if (!empty($eleve['photo'])): ?>
                <img src="<?= UPLOAD_URL ?>/photos_eleves/<?= e($eleve['photo']) ?>" style="width:72px;height:72px;border-radius:50%;object-fit:cover;">
            <?php else: ?>
                <div style="width:72px;height:72px;border-radius:50%;background:var(--paper-200);display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700;color:var(--ink-700);">
                    <?= e(strtoupper(substr($eleve['prenom'],0,1))) ?>
                </div>
            <?php endif; ?>
            <div>
                <h2 style="margin:0;"><?= e($eleve['nom'] . ' ' . $eleve['prenom']) ?></h2>
                <p style="margin:2px 0;color:var(--gray-500);font-size:13px;">
                    Matricule <span class="text-mono"><?= e($eleve['matricule']) ?></span>
                    &middot; <?= e($eleve['sexe'] === 'M' ? 'Masculin' : 'Féminin') ?>
                    &middot; <?= calc_age($eleve['date_naissance']) ?? '-' ?> ans
                    <?php if ($inscription): ?> &middot; Classe : <strong><?= e($inscription['classe_nom']) ?></strong><?php endif; ?>
                </p>
            </div>
        </div>
        <a href="modifier.php?id=<?= $eleve['id'] ?>" class="btn btn-outline">Modifier</a>
        <a href="documents.php?id=<?= $eleve['id'] ?>" class="btn btn-outline">Dossier scolaire</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card <?= $solde && $solde['solde_restant'] <= 0 ? 'green' : 'red' ?>">
        <div class="kpi-label">Solde restant à payer</div>
        <div class="kpi-value" style="font-size:22px;"><?= money((float)($solde['solde_restant'] ?? 0)) ?></div>
        <div class="kpi-sub">Total dû : <?= money((float)($solde['total_du'] ?? 0)) ?></div>
    </div>
    <div class="kpi-card green">
        <div class="kpi-label">Total payé</div>
        <div class="kpi-value" style="font-size:22px;"><?= money((float)($solde['total_paye'] ?? 0)) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Statut</div>
        <div class="kpi-value" style="font-size:20px;"><?= e($eleve['statut']) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Tuteurs / Parents</h3></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Nom</th><th>Lien</th><th>Téléphone</th><th>Principal</th></tr></thead>
            <tbody>
            <?php foreach ($tuteurs as $t): ?>
                <tr>
                    <td><?= e($t['nom'] . ' ' . $t['prenom']) ?></td>
                    <td><?= e($t['lien_parente']) ?></td>
                    <td><?= e($t['telephone']) ?></td>
                    <td><?= (int)$t['id'] === (int)($tuteurs[0]['id'] ?? 0) ? '<span class="badge badge-green">Oui</span>' : '' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Résultats scolaires</h3>
        <a href="<?= APP_URL ?>/modules/notes/bulletin.php?inscription_id=<?= $inscription['id'] ?? 0 ?>" class="btn btn-outline btn-sm">Voir le bulletin complet</a>
    </div>
    <?php if (empty($moyennes)): ?>
        <p class="empty-state">Aucune moyenne calculée pour le moment.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Période</th><th class="text-right">Moyenne générale</th><th>Rang</th><th>Mention</th></tr></thead>
                <tbody>
                <?php foreach ($moyennes as $m): ?>
                    <tr>
                        <td><?= e($m['periode_nom']) ?></td>
                        <td class="text-right"><strong><?= number_format((float)$m['moyenne_generale'], 2) ?>/20</strong></td>
                        <td><?= $m['rang_classe'] ? $m['rang_classe'] . 'e / ' . $m['effectif_classe'] : '-' ?></td>
                        <td><?= e($m['mention'] ?? get_mention((float)$m['moyenne_generale'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <h3>Historique des paiements</h3>
        <a href="<?= APP_URL ?>/modules/paiements/enregistrer.php?inscription_id=<?= $inscription['id'] ?? 0 ?>" class="btn btn-amber btn-sm">+ Enregistrer un paiement</a>
    </div>
    <?php if (empty($paiements)): ?>
        <p class="empty-state">Aucun paiement enregistré.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Référence</th><th>Date</th><th>Mode</th><th class="text-right">Montant</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($paiements as $p): ?>
                    <tr>
                        <td class="text-mono"><?= e($p['reference']) ?></td>
                        <td><?= fdate($p['date_paiement']) ?></td>
                        <td><?= e($p['mode_paiement']) ?></td>
                        <td class="text-right"><?= money((float)$p['montant']) ?></td>
                        <td><a href="<?= APP_URL ?>/modules/paiements/recu.php?id=<?= $p['id'] ?>" target="_blank" class="btn btn-outline btn-sm">Reçu</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
