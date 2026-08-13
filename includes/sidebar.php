<?php
$role = $_SESSION['user_role'] ?? '';
$current = basename($_SERVER['PHP_SELF']);

/**
 * Structure du menu : chaque item précise les rôles autorisés à le voir.
 * ADMIN voit tout par défaut.
 */
$menu = [
    ['label' => 'Tableau de bord', 'icon' => 'fa-solid fa-gauge-high', 'url' => '/index.php', 'roles' => ['ADMIN','COMPTABLE','ENSEIGNANT','SURVEILLANT']],
    ['label' => 'Élèves', 'icon' => 'fa-solid fa-user-graduate', 'url' => '/modules/eleves/liste.php', 'roles' => ['ADMIN','SURVEILLANT','COMPTABLE']],
    ['label' => 'Classes & Niveaux', 'icon' => 'fa-solid fa-school', 'url' => '/modules/classes/liste.php', 'roles' => ['ADMIN','SURVEILLANT']],
    ['label' => 'Notes & Bulletins', 'icon' => 'fa-solid fa-book-open', 'url' => '/modules/notes/saisie.php', 'roles' => ['ADMIN','ENSEIGNANT']],
    ['label' => 'Enseignants', 'icon' => 'fa-solid fa-chalkboard-user', 'url' => '/modules/enseignants/liste.php', 'roles' => ['ADMIN']],
    ['label' => 'Paie enseignants', 'icon' => 'fa-solid fa-money-bill-wave', 'url' => '/modules/enseignants/paie.php', 'roles' => ['ADMIN','COMPTABLE']],
    ['label' => 'Scolarité & Paiements', 'icon' => 'fa-solid fa-wallet', 'url' => '/modules/paiements/liste.php', 'roles' => ['ADMIN','COMPTABLE']],
    ['label' => 'Soldes & Impayés', 'icon' => 'fa-solid fa-triangle-exclamation', 'url' => '/modules/paiements/soldes.php', 'roles' => ['ADMIN','COMPTABLE']],
    ['label' => 'Notifications', 'icon' => 'fa-solid fa-bell', 'url' => '/modules/notifications/liste.php', 'roles' => ['ADMIN','COMPTABLE']],
    ['label' => 'Rapports', 'icon' => 'fa-solid fa-chart-line', 'url' => '/modules/rapports/index.php', 'roles' => ['ADMIN','COMPTABLE']],
    ['label' => 'Utilisateurs', 'icon' => 'fa-solid fa-users-gear', 'url' => '/modules/utilisateurs/liste.php', 'roles' => ['ADMIN']],
];
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <span class="brand-icon"><i class="fa-solid fa-graduation-cap"></i></span>
        <span class="brand-text"><?= e(APP_NAME) ?></span>
    </div>
    <nav class="sidebar-nav">
        <ul>
            <?php foreach ($menu as $item): ?>
                <?php if (in_array($role, $item['roles'], true)): ?>
                    <?php $isActive = strpos($_SERVER['PHP_SELF'], $item['url']) !== false; ?>
                    <li class="<?= $isActive ? 'active' : '' ?>">
                        <a href="<?= APP_URL . $item['url'] ?>">
                            <span class="menu-icon"><i class="<?= e($item['icon']) ?>"></i></span>
                            <span class="menu-label"><?= e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </nav>
</aside>
