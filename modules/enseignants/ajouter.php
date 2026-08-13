<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN']);

$pdo = Database::getConnection();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $nom = clean($_POST['nom'] ?? '');
    $prenom = clean($_POST['prenom'] ?? '');
    $sexe = clean($_POST['sexe'] ?? '');
    $telephone = clean($_POST['telephone'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $dateNaissance = clean($_POST['date_naissance'] ?? '') ?: null;
    $specialite = clean($_POST['specialite'] ?? '');
    $diplome = clean($_POST['diplome'] ?? '');
    $typeContrat = clean($_POST['type_contrat'] ?? 'VACATAIRE');
    $modeRemuneration = clean($_POST['mode_remuneration'] ?? 'FIXE');
    $salaireFixe = (float)($_POST['salaire_fixe'] ?? 0);
    $tauxHoraire = (float)($_POST['taux_horaire'] ?? 0);
    $dateEmbauche = clean($_POST['date_embauche'] ?? date('Y-m-d'));
    $adresse = clean($_POST['adresse'] ?? '');

    if (empty($nom) || empty($prenom) || empty($sexe)) $errors[] = "Nom, prénom et sexe obligatoires.";
    if (!empty($telephone) && !is_valid_phone($telephone)) $errors[] = "Numéro de téléphone invalide.";

    if (empty($errors)) {
        $matricule = generate_matricule_enseignant($pdo);
        $stmt = $pdo->prepare(
            "INSERT INTO enseignants (matricule, nom, prenom, sexe, date_naissance, telephone, email, adresse,
                diplome, specialite, type_contrat, mode_remuneration, salaire_fixe, taux_horaire, date_embauche, statut)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ACTIF')"
        );
        $stmt->execute([
            $matricule, $nom, $prenom, $sexe, $dateNaissance, $telephone, $email, $adresse,
            $diplome, $specialite, $typeContrat, $modeRemuneration, $salaireFixe, $tauxHoraire, $dateEmbauche
        ]);
        $id = $pdo->lastInsertId();
        log_activity($pdo, $_SESSION['user_id'], 'AJOUT_ENSEIGNANT', "Enseignant $nom $prenom ($matricule) ajouté");
        set_flash('success', "Enseignant $nom $prenom ajouté avec succès. Matricule : $matricule");
        redirect(APP_URL . '/modules/enseignants/fiche.php?id=' . $id);
    }
}

$pageTitle = 'Nouvel enseignant';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<form method="POST">
    <?= csrf_field() ?>
    <div class="card">
        <div class="card-header"><h3>Informations personnelles</h3></div>
        <div class="form-row">
            <div class="form-group"><label>Nom *</label><input type="text" name="nom" required></div>
            <div class="form-group"><label>Prénom *</label><input type="text" name="prenom" required></div>
            <div class="form-group">
                <label>Sexe *</label>
                <select name="sexe" required><option value="">--</option><option value="M">Masculin</option><option value="F">Féminin</option></select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Date de naissance</label><input type="date" name="date_naissance"></div>
            <div class="form-group"><label>Téléphone</label><input type="text" name="telephone"></div>
            <div class="form-group"><label>Email</label><input type="email" name="email"></div>
        </div>
        <div class="form-group"><label>Adresse</label><input type="text" name="adresse"></div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Qualification & Contrat</h3></div>
        <div class="form-row">
            <div class="form-group"><label>Spécialité / Matière</label><input type="text" name="specialite" placeholder="ex: Mathématiques"></div>
            <div class="form-group"><label>Diplôme</label><input type="text" name="diplome"></div>
            <div class="form-group">
                <label>Type de contrat</label>
                <select name="type_contrat">
                    <option value="VACATAIRE">Vacataire</option>
                    <option value="CONTRACTUEL">Contractuel</option>
                    <option value="PERMANENT">Permanent</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Mode de rémunération</label>
                <select name="mode_remuneration" id="modeRem" onchange="toggleRem()">
                    <option value="FIXE">Salaire fixe mensuel</option>
                    <option value="PAR_HEURE">Paiement à l'heure</option>
                </select>
            </div>
            <div class="form-group" id="fixeGroup"><label>Salaire fixe mensuel (FCFA)</label><input type="number" step="0.01" name="salaire_fixe" value="0"></div>
            <div class="form-group" id="heureGroup" style="display:none;"><label>Taux horaire (FCFA)</label><input type="number" step="0.01" name="taux_horaire" value="0"></div>
            <div class="form-group"><label>Date d'embauche</label><input type="date" name="date_embauche" value="<?= date('Y-m-d') ?>"></div>
        </div>
    </div>

    <button type="submit" class="btn btn-amber"><i class="fa-solid fa-floppy-disk"></i> Enregistrer l'enseignant</button>
    <a href="liste.php" class="btn btn-outline">Annuler</a>
</form>

<script>
function toggleRem() {
    const mode = document.getElementById('modeRem').value;
    document.getElementById('fixeGroup').style.display = mode === 'FIXE' ? 'block' : 'none';
    document.getElementById('heureGroup').style.display = mode === 'PAR_HEURE' ? 'block' : 'none';
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
