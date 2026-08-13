<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);

// Recouvrement par classe
$stmt = $pdo->prepare(
    "SELECT vs.classe, COUNT(*) AS nb_eleves, SUM(vs.total_du) AS total_du, SUM(vs.total_paye) AS total_paye, SUM(vs.solde_restant) AS solde
     FROM v_soldes_eleves vs WHERE vs.annee_scolaire = ? GROUP BY vs.classe ORDER BY vs.classe"
);
$stmt->execute([$annee['libelle'] ?? '']);
$parClasse = $stmt->fetchAll();

// Répartition par mode de paiement
$stmt = $pdo->prepare(
    "SELECT p.mode_paiement, COUNT(*) AS nb, SUM(p.montant) AS total FROM paiements p
     JOIN inscriptions i ON i.id = p.inscription_id WHERE i.annee_scolaire_id = ? GROUP BY p.mode_paiement"
);
$stmt->execute([$annee['id'] ?? 0]);
$parMode = $stmt->fetchAll();

// Masse salariale du mois en cours
$stmt = $pdo->prepare(
    "SELECT SUM(montant_net) AS total, SUM(montant_verse) AS verse FROM paies_enseignants WHERE mois = ? AND annee = ?"
);
$stmt->execute([(int)date('n'), (int)date('Y')]);
$masseSalariale = $stmt->fetch();

$pageTitle = 'Rapports & Statistiques';
include __DIR__ . '/../../includes/header.php';
?>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Masse salariale (mois en cours)</div>
        <div class="kpi-value" style="font-size:20px;"><?= money((float)($masseSalariale['total'] ?? 0)) ?></div>
        <div class="kpi-sub">Versé : <?= money((float)($masseSalariale['verse'] ?? 0)) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Recouvrement par classe</h3></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Classe</th><th>Effectif</th><th class="text-right">Total dû</th><th class="text-right">Payé</th><th class="text-right">Reste</th><th>Taux de recouvrement</th></tr></thead>
            <tbody>
            <?php foreach ($parClasse as $c): $taux = $c['total_du'] > 0 ? round($c['total_paye']/$c['total_du']*100) : 0; ?>
                <tr>
                    <td><?= e($c['classe']) ?></td>
                    <td><?= (int)$c['nb_eleves'] ?></td>
                    <td class="text-right"><?= money((float)$c['total_du']) ?></td>
                    <td class="text-right"><?= money((float)$c['total_paye']) ?></td>
                    <td class="text-right"><?= money((float)$c['solde']) ?></td>
                    <td>
                        <div style="background:var(--paper-200);border-radius:6px;height:8px;width:120px;overflow:hidden;">
                            <div style="background:<?= $taux>=80?'var(--green-600)':($taux>=50?'var(--amber-500)':'var(--red-600)') ?>;height:100%;width:<?= $taux ?>%;"></div>
                        </div>
                        <small><?= $taux ?>%</small>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Répartition des paiements par mode</h3></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Mode de paiement</th><th>Nombre</th><th class="text-right">Total</th></tr></thead>
            <tbody>
            <?php foreach ($parMode as $m): ?>
                <tr><td><?= e($m['mode_paiement']) ?></td><td><?= (int)$m['nb'] ?></td><td class="text-right"><?= money((float)$m['total']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
