<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);
$classeId = (int)($_GET['classe_id'] ?? 0);

// --- Envoi manuel d'un rappel (créé en notification EN_ATTENTE, envoyée par le cron) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'rappel') {
    verify_csrf();
    $inscriptionId = (int)$_POST['inscription_id'];

    $stmt = $pdo->prepare(
        "SELECT et.tuteur_id, vs.nom_complet, vs.solde_restant FROM eleves_tuteurs et
         JOIN inscriptions i ON i.eleve_id = et.eleve_id
         JOIN v_soldes_eleves vs ON vs.inscription_id = i.id
         WHERE i.id = ? AND et.est_principal = 1 LIMIT 1"
    );
    $stmt->execute([$inscriptionId]);
    $info = $stmt->fetch();

    if ($info) {
        $msg = "Rappel : le solde restant à payer pour {$info['nom_complet']} est de " . money((float)$info['solde_restant']) . ". Merci de régulariser au plus vite.";
        $stmt = $pdo->prepare(
            "INSERT INTO notifications (type, destinataire_type, destinataire_id, inscription_id, titre, message, canal, statut, date_prevue)
             VALUES ('RAPPEL_PAIEMENT', 'TUTEUR', ?, ?, 'Rappel de paiement', ?, 'SMS', 'EN_ATTENTE', NOW())"
        );
        $stmt->execute([$info['tuteur_id'], $inscriptionId, $msg]);
        set_flash('success', 'Rappel programmé avec succès (sera envoyé par le système de notification).');
    } else {
        set_flash('error', "Impossible de trouver le tuteur principal pour cet élève.");
    }
    redirect(APP_URL . '/modules/paiements/soldes.php' . ($classeId ? '?classe_id=' . $classeId : ''));
}

$where = "vs.annee_scolaire = ? AND vs.solde_restant > 0";
$params = [$annee['libelle'] ?? ''];
if ($classeId > 0) {
    $stmt2 = $pdo->prepare("SELECT nom FROM classes WHERE id = ?");
    $stmt2->execute([$classeId]);
    $classeNom = $stmt2->fetchColumn();
    if ($classeNom) { $where .= " AND vs.classe = ?"; $params[] = $classeNom; }
}

$stmt = $pdo->prepare("SELECT * FROM v_soldes_eleves vs WHERE $where ORDER BY solde_restant DESC");
$stmt->execute($params);
$soldes = $stmt->fetchAll();

$classes = $pdo->prepare("SELECT id, nom FROM classes WHERE annee_scolaire_id = ? ORDER BY nom");
$classes->execute([$annee['id'] ?? 0]);
$classes = $classes->fetchAll();

$totalImpaye = array_sum(array_column($soldes, 'solde_restant'));

$pageTitle = 'Soldes & Impayés';
include __DIR__ . '/../../includes/header.php';
?>

<div class="kpi-grid">
    <div class="kpi-card red">
        <div class="kpi-label">Total des impayés</div>
        <div class="kpi-value" style="font-size:22px;"><?= money($totalImpaye) ?></div>
        <div class="kpi-sub"><?= count($soldes) ?> élève(s) concerné(s)</div>
    </div>
</div>

<div class="card">
    <form method="GET" class="filters-bar">
        <div class="form-group">
            <label>Classe</label>
            <select name="classe_id" onchange="this.form.submit()">
                <option value="">Toutes les classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $classeId===(int)$c['id']?'selected':'' ?>><?= e($c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<div class="table-wrap">
<table>
    <thead><tr><th>Matricule</th><th>Élève</th><th>Classe</th><th class="text-right">Total dû</th><th class="text-right">Payé</th><th class="text-right">Solde</th><th>Action</th></tr></thead>
    <tbody>
    <?php if (empty($soldes)): ?>
        <tr><td colspan="7" class="empty-state">Aucun impayé &mdash; félicitations !</td></tr>
    <?php endif; ?>
    <?php foreach ($soldes as $s): ?>
        <tr>
            <td class="text-mono"><?= e($s['matricule']) ?></td>
            <td><?= e($s['nom_complet']) ?></td>
            <td><?= e($s['classe']) ?></td>
            <td class="text-right"><?= money((float)$s['total_du']) ?></td>
            <td class="text-right"><?= money((float)$s['total_paye']) ?></td>
            <td class="text-right"><span class="badge badge-red"><?= money((float)$s['solde_restant']) ?></span></td>
            <td>
                <a href="<?= APP_URL ?>/modules/paiements/enregistrer.php?inscription_id=<?= $s['inscription_id'] ?>" class="btn btn-outline btn-sm">Encaisser</a>
                <form method="POST" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="rappel">
                    <input type="hidden" name="inscription_id" value="<?= $s['inscription_id'] ?>">
                    <button type="submit" class="btn btn-amber btn-sm" data-confirm="Envoyer un rappel de paiement au tuteur ?">Rappel</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
