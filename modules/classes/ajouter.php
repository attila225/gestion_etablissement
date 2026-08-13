<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);
$errors = [];

$niveaux = $pdo->query(
    "SELECT n.*, cy.nom AS cycle_nom FROM niveaux n JOIN cycles cy ON cy.id = n.cycle_id ORDER BY cy.ordre, n.ordre"
)->fetchAll();

$enseignants = $pdo->query(
    "SELECT id, nom, prenom FROM enseignants WHERE statut='ACTIF' ORDER BY nom"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $niveauId = (int)($_POST['niveau_id'] ?? 0);
    $nom = clean($_POST['nom'] ?? '');
    $enseignantId = (int)($_POST['enseignant_principal_id'] ?? 0) ?: null;
    $capacite = (int)($_POST['capacite_max'] ?? 50);
    $salle = clean($_POST['salle'] ?? '');

    if ($niveauId <= 0 || empty($nom)) $errors[] = "Le niveau et le nom de la classe sont obligatoires.";
    if (!$annee) $errors[] = "Aucune année scolaire active.";

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO classes (niveau_id, annee_scolaire_id, nom, enseignant_principal_id, capacite_max, salle)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$niveauId, $annee['id'], $nom, $enseignantId, $capacite, $salle]);
            set_flash('success', "Classe '$nom' créée avec succès.");
            redirect(APP_URL . '/modules/classes/liste.php');
        } catch (PDOException $e) {
            $errors[] = $e->getCode() === '23000'
                ? "Une classe avec ce nom existe déjà pour ce niveau."
                : "Erreur : " . $e->getMessage();
        }
    }
}

$pageTitle = 'Nouvelle classe';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<form method="POST">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-row">
            <div class="form-group">
                <label>Niveau *</label>
                <select name="niveau_id" required>
                    <option value="">-- Choisir --</option>
                    <?php foreach ($niveaux as $n): ?>
                        <option value="<?= $n['id'] ?>"><?= e($n['cycle_nom'] . ' — ' . $n['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Nom de la classe *</label>
                <input type="text" name="nom" placeholder="ex: 6ème A" required>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Enseignant titulaire</label>
                <select name="enseignant_principal_id">
                    <option value="">-- Non assigné --</option>
                    <?php foreach ($enseignants as $en): ?>
                        <option value="<?= $en['id'] ?>"><?= e($en['nom'] . ' ' . $en['prenom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Capacité maximale</label>
                <input type="number" name="capacite_max" value="50" min="1">
            </div>
            <div class="form-group">
                <label>Salle</label>
                <input type="text" name="salle">
            </div>
        </div>
    </div>
    <button type="submit" class="btn btn-amber">Créer la classe</button>
    <a href="liste.php" class="btn btn-outline">Annuler</a>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
