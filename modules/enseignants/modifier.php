<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN']);

$pdo = Database::getConnection();
$id = (int)($_GET['id'] ?? 0);
$errors = [];

$stmt = $pdo->prepare("SELECT * FROM enseignants WHERE id = ?");
$stmt->execute([$id]);
$en = $stmt->fetch();
if (!$en) { set_flash('error','Enseignant introuvable.'); redirect(APP_URL.'/modules/enseignants/liste.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $nom = clean($_POST['nom'] ?? '');
    $prenom = clean($_POST['prenom'] ?? '');
    $telephone = clean($_POST['telephone'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $specialite = clean($_POST['specialite'] ?? '');
    $typeContrat = clean($_POST['type_contrat'] ?? 'VACATAIRE');
    $modeRemuneration = clean($_POST['mode_remuneration'] ?? 'FIXE');
    $salaireFixe = (float)($_POST['salaire_fixe'] ?? 0);
    $tauxHoraire = (float)($_POST['taux_horaire'] ?? 0);
    $statut = clean($_POST['statut'] ?? 'ACTIF');

    if (empty($nom) || empty($prenom)) $errors[] = "Nom et prénom obligatoires.";

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            "UPDATE enseignants SET nom=?, prenom=?, telephone=?, email=?, specialite=?, type_contrat=?,
             mode_remuneration=?, salaire_fixe=?, taux_horaire=?, statut=? WHERE id=?"
        );
        $stmt->execute([$nom,$prenom,$telephone,$email,$specialite,$typeContrat,$modeRemuneration,$salaireFixe,$tauxHoraire,$statut,$id]);
        set_flash('success', 'Enseignant mis à jour.');
        redirect(APP_URL . '/modules/enseignants/fiche.php?id=' . $id);
    }
}

$pageTitle = 'Modifier enseignant';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<form method="POST">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-row">
            <div class="form-group"><label>Nom *</label><input type="text" name="nom" required value="<?= e($en['nom']) ?>"></div>
            <div class="form-group"><label>Prénom *</label><input type="text" name="prenom" required value="<?= e($en['prenom']) ?>"></div>
            <div class="form-group"><label>Téléphone</label><input type="text" name="telephone" value="<?= e($en['telephone']) ?>"></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Email</label><input type="email" name="email" value="<?= e($en['email']) ?>"></div>
            <div class="form-group"><label>Spécialité</label><input type="text" name="specialite" value="<?= e($en['specialite']) ?>"></div>
            <div class="form-group">
                <label>Statut</label>
                <select name="statut">
                    <?php foreach (['ACTIF','SUSPENDU','DEPART'] as $s): ?>
                        <option value="<?= $s ?>" <?= $en['statut']===$s?'selected':'' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Type de contrat</label>
                <select name="type_contrat">
                    <?php foreach (['VACATAIRE','CONTRACTUEL','PERMANENT'] as $tc): ?>
                        <option value="<?= $tc ?>" <?= $en['type_contrat']===$tc?'selected':'' ?>><?= $tc ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Mode rémunération</label>
                <select name="mode_remuneration">
                    <option value="FIXE" <?= $en['mode_remuneration']==='FIXE'?'selected':'' ?>>Salaire fixe</option>
                    <option value="PAR_HEURE" <?= $en['mode_remuneration']==='PAR_HEURE'?'selected':'' ?>>Par heure</option>
                </select>
            </div>
            <div class="form-group"><label>Salaire fixe</label><input type="number" step="0.01" name="salaire_fixe" value="<?= e($en['salaire_fixe']) ?>"></div>
            <div class="form-group"><label>Taux horaire</label><input type="number" step="0.01" name="taux_horaire" value="<?= e($en['taux_horaire']) ?>"></div>
        </div>
    </div>
    <button type="submit" class="btn btn-amber">Enregistrer</button>
    <a href="fiche.php?id=<?= $id ?>" class="btn btn-outline">Annuler</a>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
