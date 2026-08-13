<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT']);

$pdo = Database::getConnection();
$classeId = (int)($_GET['id'] ?? 0);
$errors = [];

$stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->execute([$classeId]);
$classe = $stmt->fetch();
if (!$classe) { set_flash('error','Classe introuvable.'); redirect(APP_URL.'/modules/classes/liste.php'); }

$enseignants = $pdo->query("SELECT id, nom, prenom FROM enseignants WHERE statut='ACTIF' ORDER BY nom")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $nom = clean($_POST['nom'] ?? '');
    $enseignantId = (int)($_POST['enseignant_principal_id'] ?? 0) ?: null;
    $capacite = (int)($_POST['capacite_max'] ?? 50);
    $salle = clean($_POST['salle'] ?? '');

    if (empty($nom)) $errors[] = "Le nom est obligatoire.";

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            "UPDATE classes SET nom=?, enseignant_principal_id=?, capacite_max=?, salle=? WHERE id=?"
        );
        $stmt->execute([$nom, $enseignantId, $capacite, $salle, $classeId]);
        set_flash('success', 'Classe mise à jour.');
        redirect(APP_URL . '/modules/classes/liste.php');
    }
}

$pageTitle = 'Modifier la classe';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<form method="POST">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-row">
            <div class="form-group"><label>Nom *</label><input type="text" name="nom" required value="<?= e($classe['nom']) ?>"></div>
            <div class="form-group">
                <label>Enseignant titulaire</label>
                <select name="enseignant_principal_id">
                    <option value="">-- Non assigné --</option>
                    <?php foreach ($enseignants as $en): ?>
                        <option value="<?= $en['id'] ?>" <?= (int)$classe['enseignant_principal_id']===(int)$en['id']?'selected':'' ?>>
                            <?= e($en['nom'] . ' ' . $en['prenom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Capacité maximale</label><input type="number" name="capacite_max" value="<?= (int)$classe['capacite_max'] ?>"></div>
            <div class="form-group"><label>Salle</label><input type="text" name="salle" value="<?= e($classe['salle']) ?>"></div>
        </div>
    </div>
    <button type="submit" class="btn btn-amber">Enregistrer</button>
    <a href="liste.php" class="btn btn-outline">Annuler</a>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
