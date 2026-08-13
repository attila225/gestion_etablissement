<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);
$errors = [];
$moisNoms = [1=>'Janvier',2=>'Février',3=>'Mars',4=>'Avril',5=>'Mai',6=>'Juin',7=>'Juillet',8=>'Août',9=>'Septembre',10=>'Octobre',11=>'Novembre',12=>'Décembre'];

// --- Génération de la paie du mois pour un enseignant ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generer') {
    verify_csrf();
    $ensId = (int)$_POST['enseignant_id'];
    $mois = (int)$_POST['mois'];
    $anneeNum = (int)$_POST['annee'];
    $heures = (float)($_POST['heures_effectuees'] ?? 0);
    $primes = (float)($_POST['primes'] ?? 0);
    $retenues = (float)($_POST['retenues'] ?? 0);

    $stmt = $pdo->prepare("SELECT * FROM enseignants WHERE id = ?");
    $stmt->execute([$ensId]);
    $ens = $stmt->fetch();

    if (!$ens) {
        $errors[] = "Enseignant introuvable.";
    } else {
        $brut = $ens['mode_remuneration'] === 'FIXE' ? (float)$ens['salaire_fixe'] : $heures * (float)$ens['taux_horaire'];
        $net = $brut + $primes - $retenues;

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO paies_enseignants (enseignant_id, annee_scolaire_id, mois, annee, heures_effectuees, montant_brut, primes, retenues, montant_net, statut_paiement, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'EN_ATTENTE', ?)
                 ON DUPLICATE KEY UPDATE heures_effectuees=VALUES(heures_effectuees), montant_brut=VALUES(montant_brut),
                    primes=VALUES(primes), retenues=VALUES(retenues), montant_net=VALUES(montant_net)"
            );
            $stmt->execute([$ensId, $annee['id'] ?? null, $mois, $anneeNum, $heures, $brut, $primes, $retenues, $net, $_SESSION['user_id']]);
            set_flash('success', "Bulletin de paie généré pour {$moisNoms[$mois]} $anneeNum (Net : " . money($net) . ")");
            redirect(APP_URL . '/modules/enseignants/paie.php?enseignant_id=' . $ensId);
        } catch (Exception $e) {
            $errors[] = "Erreur : " . $e->getMessage();
        }
    }
}

// --- Enregistrement du versement (paiement effectif) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'payer') {
    verify_csrf();
    $paieId = (int)$_POST['paie_id'];
    $montantVerse = (float)$_POST['montant_verse'];
    $modePaiement = clean($_POST['mode_paiement']);

    $stmt = $pdo->prepare("SELECT * FROM paies_enseignants WHERE id = ?");
    $stmt->execute([$paieId]);
    $paie = $stmt->fetch();

    if ($paie) {
        $nouveauStatut = $montantVerse >= (float)$paie['montant_net'] ? 'PAYE' : 'PARTIEL';
        $stmt = $pdo->prepare(
            "UPDATE paies_enseignants SET montant_verse=?, statut_paiement=?, date_paiement=?, mode_paiement=? WHERE id=?"
        );
        $stmt->execute([$montantVerse, $nouveauStatut, date('Y-m-d'), $modePaiement, $paieId]);
        log_activity($pdo, $_SESSION['user_id'], 'PAIE_ENSEIGNANT', "Paiement de " . money($montantVerse) . " pour la paie #$paieId");
        set_flash('success', 'Paiement enregistré avec succès.');
        redirect(APP_URL . '/modules/enseignants/paie.php?enseignant_id=' . $paie['enseignant_id']);
    }
}

$ensId = (int)($_GET['enseignant_id'] ?? 0);
$enseignants = $pdo->query("SELECT id, nom, prenom, matricule, mode_remuneration, salaire_fixe, taux_horaire FROM enseignants WHERE statut='ACTIF' ORDER BY nom")->fetchAll();

$paiesEnAttente = [];
$selectedEns = null;
if ($ensId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM enseignants WHERE id = ?");
    $stmt->execute([$ensId]);
    $selectedEns = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT * FROM paies_enseignants WHERE enseignant_id = ? ORDER BY annee DESC, mois DESC");
    $stmt->execute([$ensId]);
    $paiesEnAttente = $stmt->fetchAll();
}

$pageTitle = 'Paie des enseignants';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="card">
    <div class="card-header"><h3>Sélectionner un enseignant</h3></div>
    <form method="GET" class="filters-bar">
        <div class="form-group" style="min-width:300px;">
            <select name="enseignant_id" onchange="this.form.submit()">
                <option value="">-- Choisir un enseignant --</option>
                <?php foreach ($enseignants as $en): ?>
                    <option value="<?= $en['id'] ?>" <?= $ensId===(int)$en['id']?'selected':'' ?>>
                        <?= e($en['nom'] . ' ' . $en['prenom'] . ' (' . $en['matricule'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<?php if ($selectedEns): ?>
<div class="card">
    <div class="card-header"><h3>Générer le bulletin du mois</h3></div>
    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="generer">
        <input type="hidden" name="enseignant_id" value="<?= $ensId ?>">
        <div class="form-row">
            <div class="form-group">
                <label>Mois</label>
                <select name="mois" required>
                    <?php foreach ($moisNoms as $num=>$nom): ?>
                        <option value="<?= $num ?>" <?= $num===(int)date('n')?'selected':'' ?>><?= $nom ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Année</label><input type="number" name="annee" value="<?= date('Y') ?>" required></div>
            <?php if ($selectedEns['mode_remuneration'] === 'PAR_HEURE'): ?>
            <div class="form-group"><label>Heures effectuées</label><input type="number" step="0.5" name="heures_effectuees" value="0"></div>
            <?php else: ?>
            <input type="hidden" name="heures_effectuees" value="0">
            <?php endif; ?>
            <div class="form-group"><label>Primes</label><input type="number" step="0.01" name="primes" value="0"></div>
            <div class="form-group"><label>Retenues</label><input type="number" step="0.01" name="retenues" value="0"></div>
        </div>
        <p style="font-size:12.5px;color:var(--gray-500);">
            <?php if ($selectedEns['mode_remuneration']==='FIXE'): ?>
                Salaire de base : <strong><?= money((float)$selectedEns['salaire_fixe']) ?></strong>
            <?php else: ?>
                Taux horaire : <strong><?= money((float)$selectedEns['taux_horaire']) ?></strong> / heure
            <?php endif; ?>
        </p>
        <button type="submit" class="btn btn-amber">Générer le bulletin</button>
    </form>
</div>

<div class="card">
    <div class="card-header"><h3>Historique de paie</h3></div>
    <?php if (empty($paiesEnAttente)): ?>
        <p class="empty-state">Aucun bulletin généré.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Période</th><th class="text-right">Brut</th><th class="text-right">Primes</th><th class="text-right">Retenues</th><th class="text-right">Net</th><th class="text-right">Versé</th><th>Statut</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($paiesEnAttente as $p): ?>
                <tr>
                    <td><?= e($moisNoms[(int)$p['mois']] . ' ' . $p['annee']) ?></td>
                    <td class="text-right"><?= money((float)$p['montant_brut']) ?></td>
                    <td class="text-right"><?= money((float)$p['primes']) ?></td>
                    <td class="text-right"><?= money((float)$p['retenues']) ?></td>
                    <td class="text-right"><strong><?= money((float)$p['montant_net']) ?></strong></td>
                    <td class="text-right"><?= money((float)$p['montant_verse']) ?></td>
                    <td>
                        <?php $bc = $p['statut_paiement']==='PAYE'?'badge-green':($p['statut_paiement']==='PARTIEL'?'badge-amber':'badge-red'); ?>
                        <span class="badge <?= $bc ?>"><?= e($p['statut_paiement']) ?></span>
                    </td>
                    <td>
                        <?php if ($p['statut_paiement'] !== 'PAYE'): ?>
                        <button class="btn btn-outline btn-sm" onclick="document.getElementById('payModal<?= $p['id'] ?>').style.display='flex'">Payer</button>
                        <div id="payModal<?= $p['id'] ?>" style="display:none;position:fixed;inset:0;background:rgba(16,26,46,0.5);align-items:center;justify-content:center;z-index:200;">
                            <div class="card" style="width:360px;">
                                <h3>Enregistrer un versement</h3>
                                <form method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="payer">
                                    <input type="hidden" name="paie_id" value="<?= $p['id'] ?>">
                                    <div class="form-group"><label>Montant versé</label><input type="number" step="0.01" name="montant_verse" value="<?= $p['montant_net'] ?>" required></div>
                                    <div class="form-group">
                                        <label>Mode de paiement</label>
                                        <select name="mode_paiement">
                                            <option value="ESPECES">Espèces</option>
                                            <option value="VIREMENT">Virement</option>
                                            <option value="MOBILE_MONEY">Mobile Money</option>
                                            <option value="CHEQUE">Chèque</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-amber">Confirmer</button>
                                    <button type="button" class="btn btn-outline" onclick="document.getElementById('payModal<?= $p['id'] ?>').style.display='none'">Annuler</button>
                                </form>
                            </div>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
