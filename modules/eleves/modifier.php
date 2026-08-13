<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT']);

$pdo = Database::getConnection();
$eleveId = (int)($_GET['id'] ?? 0);
$errors = [];

$stmt = $pdo->prepare("SELECT * FROM eleves WHERE id = ?");
$stmt->execute([$eleveId]);
$eleve = $stmt->fetch();
if (!$eleve) { set_flash('error', 'Élève introuvable.'); redirect(APP_URL . '/modules/eleves/liste.php'); }

$annee = get_annee_active($pdo);
$stmt = $pdo->prepare("SELECT * FROM inscriptions WHERE eleve_id = ? AND annee_scolaire_id = ?");
$stmt->execute([$eleveId, $annee['id'] ?? 0]);
$inscription = $stmt->fetch();

$classes = $pdo->prepare(
    "SELECT c.id, c.nom, n.nom AS niveau_nom FROM classes c
     JOIN niveaux n ON n.id = c.niveau_id WHERE c.annee_scolaire_id = ? ORDER BY n.ordre, c.nom"
);
$classes->execute([$annee['id'] ?? 0]);
$classes = $classes->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $nom = clean($_POST['nom'] ?? '');
    $prenom = clean($_POST['prenom'] ?? '');
    $sexe = clean($_POST['sexe'] ?? '');
    $dateNaissance = clean($_POST['date_naissance'] ?? '') ?: null;
    $lieuNaissance = clean($_POST['lieu_naissance'] ?? '');
    $adresse = clean($_POST['adresse'] ?? '');
    $statut = clean($_POST['statut'] ?? 'ACTIF');
    $classeId = (int)($_POST['classe_id'] ?? 0);

    if (empty($nom) || empty($prenom) || empty($sexe)) $errors[] = "Nom, prénom et sexe obligatoires.";

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "UPDATE eleves SET nom=?, prenom=?, sexe=?, date_naissance=?, lieu_naissance=?, adresse=?, statut=? WHERE id=?"
            );
            $stmt->execute([$nom, $prenom, $sexe, $dateNaissance, $lieuNaissance, $adresse, $statut, $eleveId]);

            if ($inscription && $classeId > 0 && $classeId !== (int)$inscription['classe_id']) {
                $stmt = $pdo->prepare("UPDATE inscriptions SET classe_id = ? WHERE id = ?");
                $stmt->execute([$classeId, $inscription['id']]);
            }

            log_activity($pdo, $_SESSION['user_id'], 'MODIF_ELEVE', "Élève #$eleveId modifié");
            $pdo->commit();
            set_flash('success', 'Élève mis à jour avec succès.');
            redirect(APP_URL . '/modules/eleves/fiche.php?id=' . $eleveId);
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = "Erreur : " . $e->getMessage();
        }
    }
}

$pageTitle = 'Modifier élève';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<form method="POST">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-row">
            <div class="form-group"><label>Nom *</label><input type="text" name="nom" required value="<?= e($eleve['nom']) ?>"></div>
            <div class="form-group"><label>Prénom *</label><input type="text" name="prenom" required value="<?= e($eleve['prenom']) ?>"></div>
            <div class="form-group">
                <label>Sexe *</label>
                <select name="sexe" required>
                    <option value="M" <?= $eleve['sexe']==='M'?'selected':'' ?>>Masculin</option>
                    <option value="F" <?= $eleve['sexe']==='F'?'selected':'' ?>>Féminin</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Date de naissance</label><input type="date" name="date_naissance" value="<?= e($eleve['date_naissance']) ?>"></div>
            <div class="form-group"><label>Lieu de naissance</label><input type="text" name="lieu_naissance" value="<?= e($eleve['lieu_naissance']) ?>"></div>
            <div class="form-group">
                <label>Statut</label>
                <select name="statut">
                    <?php foreach (['ACTIF','TRANSFERE','EXCLU','DIPLOME','ABANDON'] as $s): ?>
                        <option value="<?= $s ?>" <?= $eleve['statut']===$s?'selected':'' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group"><label>Adresse</label><input type="text" name="adresse" value="<?= e($eleve['adresse']) ?>"></div>
        <?php if ($inscription): ?>
        <div class="form-group">
            <label>Classe (année <?= e($annee['libelle']) ?>)</label>
            <select name="classe_id">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= (int)$inscription['classe_id']===(int)$c['id']?'selected':'' ?>>
                        <?= e($c['niveau_nom'] . ' — ' . $c['nom']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
    </div>
    <button type="submit" class="btn btn-amber">Enregistrer les modifications</button>
    <a href="fiche.php?id=<?= $eleveId ?>" class="btn btn-outline">Annuler</a>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
