<?php
/**
 * En-tête commun. Attend que $pageTitle soit défini avant inclusion.
 */
$user = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <?php if (!empty($extraCss)) foreach ($extraCss as $css): ?>
        <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/<?= e($css) ?>">
    <?php endforeach; ?>
</head>
<body>
<div class="app-wrapper">
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="app-main">
        <header class="topbar">
            <button class="btn-toggle-sidebar" id="toggleSidebar"><i class="fa-solid fa-bars"></i></button>
            <h2 class="page-title"><?= e($pageTitle) ?></h2>
            <div class="topbar-user">
                <span class="notif-bell" id="notifBell" title="Notifications">
                    <i class="fa-solid fa-bell"></i>
                    <span class="notif-count" id="notifCount"></span>
                </span>
                <span class="user-info">
                    <?= e($user['prenom'] . ' ' . $user['nom']) ?>
                    <small>(<?= e($user['role']) ?>)</small>
                </span>
                <a href="<?= APP_URL ?>/modules/auth/logout.php" class="btn-logout" title="Déconnexion"><i class="fa-solid fa-right-from-bracket"></i></a>
            </div>
        </header>

        <main class="content">
            <?php $flash = get_flash(); ?>
            <?php foreach ($flash as $type => $msg): ?>
                <div class="alert alert-<?= e($type) ?>"><?= e($msg) ?></div>
            <?php endforeach; ?>
