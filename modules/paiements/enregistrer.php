<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$inscriptionId = (int)($_GET['inscription_id'] ?? $_POST['inscription_id'] ?? 0);
$errors = [];

$stmt = $pdo->prepare(
    "SELECT i.*, e.nom, e.prenom, e.matricule, c.nom AS classe_nom FROM inscriptions i
     JOIN eleves e ON e.id = i.eleve_id JOIN classes c ON c.id = i.classe_id WHERE i.id = ?"
);
$stmt->execute([$inscriptionId]);
$inscription = $stmt->fetch();
if (!$inscription) { set_flash('error','Élève / inscription introuvable.'); redirect(APP_URL.'/modules/eleves/liste.php'); }

// Factures impayées ou partiellement payées, avec montant déjà réglé sur chacune
$stmt = $pdo->prepare(
    "SELECT f.*, tf.nom AS type_frais_nom,
            COALESCE((SELECT SUM(pd.montant_affecte) FROM paiement_details pd WHERE pd.facture_id = f.id), 0) AS deja_paye
     FROM factures f
     JOIN types_frais tf ON tf.id = f.type_frais_id
     WHERE f.inscription_id = ?
     ORDER BY f.id"
);
$stmt->execute([$inscriptionId]);
$factures = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $montant = (float)($_POST['montant'] ?? 0);
    $modePaiement = clean($_POST['mode_paiement'] ?? '');
    $datePaiement = clean($_POST['date_paiement'] ?? date('Y-m-d'));
    $observation = clean($_POST['observation'] ?? '');
    $facturesChoisies = $_POST['factures'] ?? []; // liste des ids de factures ciblées

    if ($montant <= 0) $errors[] = "Le montant doit être supérieur à zéro.";
    if (empty($modePaiement)) $errors[] = "Le mode de paiement est obligatoire.";

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            $reference = generate_reference_paiement($pdo);

            $stmt = $pdo->prepare(
                "INSERT INTO paiements (inscription_id, reference, montant, mode_paiement, date_paiement, encaisse_par, observation)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$inscriptionId, $reference, $montant, $modePaiement, $datePaiement, $_SESSION['user_id'], $observation]);
            $paiementId = (int)$pdo->lastInsertId();

            // Répartition automatique du montant sur les factures sélectionnées (dans l'ordre), au prorata du reste dû
            $montantRestant = $montant;
            $detailStmt = $pdo->prepare(
                "INSERT INTO paiement_details (paiement_id, facture_id, montant_affecte) VALUES (?, ?, ?)"
            );

            foreach ($factures as $f) {
                if ($montantRestant <= 0) break;
                if (!empty($facturesChoisies) && !in_array((string)$f['id'], $facturesChoisies, true)) continue;

                $resteDu = (float)$f['montant_du'] - (float)$f['deja_paye'];
                if ($resteDu <= 0) continue;

                $affecte = min($resteDu, $montantRestant);
                $detailStmt->execute([$paiementId, $f['id'], $affecte]);
                $montantRestant -= $affecte;
            }

            log_activity($pdo, $_SESSION['user_id'], 'PAIEMENT_ELEVE', "Paiement de " . money($montant) . " (réf $reference) pour {$inscription['nom']} {$inscription['prenom']}");
            $pdo->commit();

            set_flash('success', "Paiement de " . money($montant) . " enregistré. Référence : $reference");
            redirect(APP_URL . '/modules/eleves/fiche.php?id=' . $inscription['eleve_id']);
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = "Erreur : " . $e->getMessage();
        }
    }
}

$totalDu = array_sum(array_column($factures, 'montant_du'));
$totalPaye = array_sum(array_column($factures, 'deja_paye'));

$pageTitle = 'Enregistrer un paiement';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="card">
    <h3 style="margin-top:0;"><?= e($inscription['nom'] . ' ' . $inscription['prenom']) ?></h3>
    <p style="color:var(--gray-500); font-size:13px;">
        <?= e($inscription['matricule']) ?> &middot; Classe <?= e($inscription['classe_nom']) ?>
    </p>
</div>

<div class="kpi-grid">
    <div class="kpi-card"><div class="kpi-label">Total dû</div><div class="kpi-value" style="font-size:20px;"><?= money($totalDu) ?></div></div>
    <div class="kpi-card green"><div class="kpi-label">Déjà payé</div><div class="kpi-value" style="font-size:20px;"><?= money($totalPaye) ?></div></div>
    <div class="kpi-card red"><div class="kpi-label">Solde restant</div><div class="kpi-value" style="font-size:20px;"><?= money($totalDu - $totalPaye) ?></div></div>
</div>

<div class="card">
    <div class="card-header"><h3>Détail des frais</h3></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th></th><th>Type de frais</th><th class="text-right">Montant dû</th><th class="text-right">Déjà payé</th><th class="text-right">Reste</th></tr></thead>
            <tbody>
            <?php foreach ($factures as $f): $reste = (float)$f['montant_du'] - (float)$f['deja_paye']; ?>
                <tr>
                    <td><input type="checkbox" name="factures[]" value="<?= $f['id'] ?>" form="formPaiement" <?= $reste > 0 ? 'checked' : 'disabled' ?>></td>
                    <td><?= e($f['type_frais_nom']) ?></td>
                    <td class="text-right"><?= money((float)$f['montant_du']) ?></td>
                    <td class="text-right"><?= money((float)$f['deja_paye']) ?></td>
                    <td class="text-right"><?= $reste > 0 ? '<span class="badge badge-red">'.money($reste).'</span>' : '<span class="badge badge-green">Soldé</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Nouveau paiement</h3></div>
    <form method="POST" id="formPaiement">
        <?= csrf_field() ?>
        <input type="hidden" name="inscription_id" value="<?= $inscriptionId ?>">
        <div class="form-row">
            <div class="form-group"><label>Montant versé *</label><input type="number" step="0.01" name="montant" required></div>
            <div class="form-group">
                <label>Mode de paiement *</label>
                <select name="mode_paiement" required>
                    <option value="ESPECES">Espèces</option>
                    <option value="VIREMENT">Virement bancaire</option>
                    <option value="MOBILE_MONEY">Mobile Money</option>
                    <option value="CHEQUE">Chèque</option>
                </select>
            </div>
            <div class="form-group"><label>Date de paiement</label><input type="date" name="date_paiement" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div class="form-group"><label>Observation</label><input type="text" name="observation" placeholder="Optionnel"></div>
        <p style="font-size:12px; color:var(--gray-500);">Cochez ci-dessus les frais à couvrir en priorité par ce paiement (le solde restant sera automatiquement réparti).</p>
        <button type="submit" class="btn btn-amber"><i class="fa-solid fa-floppy-disk"></i> Enregistrer le paiement</button>
    </form>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
