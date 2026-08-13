<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);
$errors = [];

$classes = $pdo->prepare(
    "SELECT c.id, c.nom, n.nom AS niveau_nom FROM classes c
     JOIN niveaux n ON n.id = c.niveau_id
     WHERE c.annee_scolaire_id = ? ORDER BY n.ordre, c.nom"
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
    $classeId = (int)($_POST['classe_id'] ?? 0);
    $dateInscription = clean($_POST['date_inscription'] ?? date('Y-m-d'));

    $tuteurNom = clean($_POST['tuteur_nom'] ?? '');
    $tuteurPrenom = clean($_POST['tuteur_prenom'] ?? '');
    $tuteurTel = clean($_POST['tuteur_tel'] ?? '');
    $tuteurLien = clean($_POST['tuteur_lien'] ?? '');

    if (empty($nom) || empty($prenom) || empty($sexe)) $errors[] = "Le nom, prénom et sexe sont obligatoires.";
    if ($classeId <= 0) $errors[] = "Veuillez sélectionner une classe.";
    if (empty($tuteurNom) || empty($tuteurTel)) $errors[] = "Les informations du tuteur (nom + téléphone) sont obligatoires pour les notifications.";
    if (!empty($tuteurTel) && !is_valid_phone($tuteurTel)) $errors[] = "Le numéro de téléphone du tuteur est invalide.";
    if (!empty($annee) === false) $errors[] = "Aucune année scolaire active. Veuillez en configurer une.";

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $matricule = generate_matricule($pdo);
            $stmt = $pdo->prepare(
                "INSERT INTO eleves (matricule, nom, prenom, sexe, date_naissance, lieu_naissance, adresse, date_inscription, statut)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'ACTIF')"
            );
            $stmt->execute([$matricule, $nom, $prenom, $sexe, $dateNaissance, $lieuNaissance, $adresse, $dateInscription]);
            $eleveId = (int)$pdo->lastInsertId();

            // Tuteur
            $stmt = $pdo->prepare(
                "INSERT INTO tuteurs (nom, prenom, lien_parente, telephone, adresse) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$tuteurNom, $tuteurPrenom, $tuteurLien, $tuteurTel, $adresse]);
            $tuteurId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO eleves_tuteurs (eleve_id, tuteur_id, est_principal) VALUES (?, ?, 1)"
            );
            $stmt->execute([$eleveId, $tuteurId]);

            // Inscription
            $stmt = $pdo->prepare(
                "INSERT INTO inscriptions (eleve_id, classe_id, annee_scolaire_id, date_inscription, statut)
                 VALUES (?, ?, ?, ?, 'EN_COURS')"
            );
            $stmt->execute([$eleveId, $classeId, $annee['id'], $dateInscription]);
            $inscriptionId = (int)$pdo->lastInsertId();

            // Génération automatique des factures selon la grille tarifaire du niveau
            $niveauStmt = $pdo->prepare("SELECT niveau_id FROM classes WHERE id = ?");
            $niveauStmt->execute([$classeId]);
            $niveauId = $niveauStmt->fetch()['niveau_id'];

            $tarifs = $pdo->prepare(
                "SELECT * FROM tarifs WHERE niveau_id = ? AND annee_scolaire_id = ?"
            );
            $tarifs->execute([$niveauId, $annee['id']]);
            $tarifs = $tarifs->fetchAll();

            $factureStmt = $pdo->prepare(
                "INSERT INTO factures (inscription_id, type_frais_id, montant_du) VALUES (?, ?, ?)"
            );
            foreach ($tarifs as $t) {
                $factureStmt->execute([$inscriptionId, $t['type_frais_id'], $t['montant']]);
            }

            log_activity($pdo, $_SESSION['user_id'], 'AJOUT_ELEVE', "Élève $nom $prenom ($matricule) ajouté");
            $pdo->commit();

            set_flash('success', "Élève $nom $prenom inscrit avec succès. Matricule : $matricule");
            redirect(APP_URL . '/modules/eleves/fiche.php?id=' . $eleveId);
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = "Erreur lors de l'enregistrement : " . $e->getMessage();
        }
    }
}

$pageTitle = 'Nouvel élève';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<form method="POST" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="card">
        <div class="card-header"><h3>Informations de l'élève</h3></div>
        <div class="form-row">
            <div class="form-group">
                <label>Nom *</label>
                <input type="text" name="nom" required value="<?= e($_POST['nom'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Prénom(s) *</label>
                <input type="text" name="prenom" required value="<?= e($_POST['prenom'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Sexe *</label>
                <select name="sexe" required>
                    <option value="">-- Choisir --</option>
                    <option value="M">Masculin</option>
                    <option value="F">Féminin</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Date de naissance</label>
                <input type="date" name="date_naissance" value="<?= e($_POST['date_naissance'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Lieu de naissance</label>
                <input type="text" name="lieu_naissance" value="<?= e($_POST['lieu_naissance'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Date d'inscription</label>
                <input type="date" name="date_inscription" value="<?= date('Y-m-d') ?>">
            </div>
        </div>
        <div class="form-group">
            <label>Adresse</label>
            <input type="text" name="adresse" value="<?= e($_POST['adresse'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Classe *</label>
            <select name="classe_id" required>
                <option value="">-- Choisir une classe --</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>"><?= e($c['niveau_nom'] . ' — ' . $c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Tuteur / Parent (contact pour notifications)</h3></div>
        <div class="form-row">
            <div class="form-group">
                <label>Nom du tuteur *</label>
                <input type="text" name="tuteur_nom" required value="<?= e($_POST['tuteur_nom'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Prénom du tuteur</label>
                <input type="text" name="tuteur_prenom" value="<?= e($_POST['tuteur_prenom'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Lien de parenté</label>
                <input type="text" name="tuteur_lien" placeholder="Père, Mère, Tuteur..." value="<?= e($_POST['tuteur_lien'] ?? '') ?>">
            </div>
        </div>
        <div class="form-group">
            <label>Téléphone (recevra les rappels de paiement) *</label>
            <input type="text" name="tuteur_tel" required value="<?= e($_POST['tuteur_tel'] ?? '') ?>">
        </div>
    </div>

    <button type="submit" class="btn btn-amber"><i class="fa-solid fa-floppy-disk"></i> Enregistrer l'élève</button>
    <a href="liste.php" class="btn btn-outline">Annuler</a>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
