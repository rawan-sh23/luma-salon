<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_helpers.php';
admin_require_access();
$pageTitle = $pageTitle ?? 'Platform administration';
$activePage = $activePage ?? '';
$adminUser = current_user();
$pageTitleKey = [
    'index' => 'platformStats',
    'salons' => 'manageSalons',
    'users' => 'manageUsers',
    'appointments' => 'allAppointments',
    'reviews' => 'allReviews',
    'coupons' => 'allCoupons',
    'settings' => 'globalSettings',
][$activePage] ?? 'platformAdministration';
?>
<!doctype html>
<html lang="en" dir="ltr" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title data-i18n-title="<?= e($pageTitleKey) ?>" data-i18n-title-suffix="Luma Admin"><?= e($pageTitle) ?> — Luma Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Tajawal:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <script src="../assets/js/theme.js" defer></script>
    <script src="../assets/js/i18n.js" defer></script>
    <script src="../assets/js/dashboard.js" defer></script>
</head>
<body class="dashboard-body admin-dashboard-body">
<div class="dashboard-shell">
    <aside class="dashboard-sidebar" aria-label="Admin navigation" data-i18n-aria-label="adminNavigation">
        <a class="brand dashboard-brand" href="index.php"><span class="brand__mark" aria-hidden="true">L</span><span class="brand__name">luma<span>.</span></span></a>
        <p class="dashboard-sidebar__salon" data-i18n="platformAdministration">Platform administration</p>
        <nav class="dashboard-nav">
            <?php
            $links = [
                'index' => ['index.php', 'platformStats', '◈'],
                'salons' => ['salons.php', 'manageSalons', '⌂'],
                'users' => ['users.php', 'manageUsers', '♙'],
                'appointments' => ['appointments.php', 'allAppointments', '◷'],
                'reviews' => ['reviews.php', 'allReviews', '★'],
                'coupons' => ['coupons.php', 'allCoupons', '％'],
                'settings' => ['settings.php', 'globalSettings', '⚙'],
            ];
            foreach ($links as $key => [$href, $translation, $icon]):
            ?>
                <a class="dashboard-nav__link <?= $activePage === $key ? 'is-active' : '' ?>" href="<?= e($href) ?>" <?= $activePage === $key ? 'aria-current="page"' : '' ?>>
                    <span class="dashboard-nav__icon" aria-hidden="true"><?= e($icon) ?></span>
                    <span data-i18n="<?= e($translation) ?>"><?= e($translation) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="dashboard-sidebar__bottom"><a href="../" data-i18n="viewWebsite">View website</a></div>
    </aside>
    <div class="dashboard-main">
        <header class="dashboard-topbar">
            <div>
                <p class="eyebrow" data-i18n="platformAdministration">PLATFORM ADMINISTRATION</p>
                <h1 data-i18n="<?= e($pageTitleKey) ?>"><?= e($pageTitle) ?></h1>
            </div>
            <div class="dashboard-topbar__actions">
                <span class="dashboard-topbar__badge" data-i18n="adminBadge">ADMIN</span>
                <button class="icon-button language-toggle" type="button" aria-label="Switch language"><span>عربي</span></button>
                <button class="icon-button theme-toggle" type="button" aria-label="Switch color theme" data-i18n-aria-label="switchTheme"><span class="theme-toggle__icon" aria-hidden="true">☾</span></button>
                <span class="dashboard-user"><?= e(salon_value($adminUser, ['name', 'email'], 'Admin')) ?></span>
                <form action="../logout.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button class="button button--small button--outline" type="submit" data-i18n="signOut">Sign out</button>
                </form>
            </div>
        </header>
        <main class="dashboard-content">
