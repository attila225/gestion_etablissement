<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

// Si déjà connecté, aller au dashboard
if (!empty($_SESSION['user_id'])) {
    redirect(APP_URL . '/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $errors[] = "Veuillez renseigner l'email et le mot de passe.";
    } else {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT u.*, r.code AS role_code FROM utilisateurs u
             JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? LIMIT 1"
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['mot_de_passe'])) {
            $errors[] = "Email ou mot de passe incorrect.";
        } elseif ((int)$user['actif'] !== 1) {
            $errors[] = "Ce compte a été désactivé. Contactez l'administrateur.";
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']     = $user['id'];
            $_SESSION['user_nom']    = $user['nom'];
            $_SESSION['user_prenom'] = $user['prenom'];
            $_SESSION['user_role']   = $user['role_code'];
            $_SESSION['user_email']  = $user['email'];
            $_SESSION['last_activity'] = time();

            $upd = $pdo->prepare("UPDATE utilisateurs SET derniere_connexion = NOW() WHERE id = ?");
            $upd->execute([$user['id']]);

            log_activity($pdo, $user['id'], 'CONNEXION', 'Connexion réussie');

            redirect(APP_URL . '/index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <h1><i class="fa-solid fa-graduation-cap" style="color:var(--amber-500);"></i> <?= e(APP_NAME) ?></h1>
                <p>Connectez-vous à votre espace</p>
            </div>

            <?php if (!empty($_GET['expired'])): ?>
                <div class="alert alert-warning">Votre session a expiré. Veuillez vous reconnecter.</div>
            <?php endif; ?>

            <?php foreach ($errors as $err): ?>
                <div class="alert alert-error"><?= e($err) ?></div>
            <?php endforeach; ?>

            <?php $flash = get_flash(); ?>
            <?php foreach ($flash as $type => $msg): ?>
                <div class="alert alert-<?= e($type) ?>"><?= e($msg) ?></div>
            <?php endforeach; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Adresse email</label>
                    <input type="email" id="email" name="email" required autofocus
                           value="<?= e($_POST['email'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="password">Mot de passe</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
            </form>
        </div>
    </div>
</body>
</html>
