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
    $email = clean($_POST['email'] ?? '');
    $roleId = (int)($_POST['role_id'] ?? 0);
    $password = $_POST['password'] ?? '';

    if (empty($nom) || empty($prenom) || empty($email) || $roleId <= 0) $errors[] = "Tous les champs sont obligatoires.";
    if (strlen($password) < PASSWORD_MIN_LENGTH) $errors[] = "Le mot de passe doit contenir au moins " . PASSWORD_MIN_LENGTH . " caractères.";

    if (empty($errors)) {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                "INSERT INTO utilisateurs (role_id, nom, prenom, email, mot_de_passe, actif) VALUES (?, ?, ?, ?, ?, 1)"
            );
            $stmt->execute([$roleId, $nom, $prenom, $email, $hash]);
            log_activity($pdo, $_SESSION['user_id'], 'AJOUT_UTILISATEUR', "Utilisateur $email créé");
            set_flash('success', "Utilisateur $prenom $nom créé avec succès.");
            redirect(APP_URL . '/modules/utilisateurs/liste.php');
        } catch (PDOException $e) {
            $errors[] = $e->getCode() === '23000' ? "Cet email est déjà utilisé." : "Erreur : " . $e->getMessage();
        }
    }
}

// Activation/désactivation rapide
if (isset($_GET['toggle'])) {
    $id = (int)$_GET['toggle'];
    if ($id !== (int)$_SESSION['user_id']) {
        $pdo->prepare("UPDATE utilisateurs SET actif = NOT actif WHERE id = ?")->execute([$id]);
        set_flash('success', 'Statut du compte mis à jour.');
    } else {
        set_flash('error', 'Vous ne pouvez pas désactiver votre propre compte.');
    }
    redirect(APP_URL . '/modules/utilisateurs/liste.php');
}

$roles = $pdo->query("SELECT * FROM roles ORDER BY id")->fetchAll();
$utilisateurs = $pdo->query(
    "SELECT u.*, r.libelle AS role_libelle FROM utilisateurs u JOIN roles r ON r.id = u.role_id ORDER BY u.nom"
)->fetchAll();

$pageTitle = 'Gestion des utilisateurs';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="card">
    <div class="card-header"><h3>Créer un nouvel utilisateur</h3></div>
    <form method="POST">
        <?= csrf_field() ?>
        <div class="form-row">
            <div class="form-group"><label>Nom *</label><input type="text" name="nom" required></div>
            <div class="form-group"><label>Prénom *</label><input type="text" name="prenom" required></div>
            <div class="form-group"><label>Email *</label><input type="email" name="email" required></div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Rôle *</label>
                <select name="role_id" required>
                    <option value="">-- Choisir --</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= $r['id'] ?>"><?= e($r['libelle']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Mot de passe *</label><input type="password" name="password" required minlength="8"></div>
        </div>
        <button type="submit" class="btn btn-amber">Créer l'utilisateur</button>
    </form>
</div>

<div class="table-wrap">
<table>
    <thead><tr><th>Nom</th><th>Email</th><th>Rôle</th><th>Statut</th><th>Dernière connexion</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($utilisateurs as $u): ?>
        <tr>
            <td><?= e($u['nom'] . ' ' . $u['prenom']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td><span class="badge badge-gray"><?= e($u['role_libelle']) ?></span></td>
            <td><?= $u['actif'] ? '<span class="badge badge-green">Actif</span>' : '<span class="badge badge-red">Désactivé</span>' ?></td>
            <td><?= $u['derniere_connexion'] ? fdate($u['derniere_connexion'],'d/m/Y H:i') : 'Jamais' ?></td>
            <td>
                <a href="?toggle=<?= $u['id'] ?>" class="btn btn-outline btn-sm" data-confirm="Confirmer le changement de statut ?">
                    <?= $u['actif'] ? 'Désactiver' : 'Activer' ?>
                </a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
