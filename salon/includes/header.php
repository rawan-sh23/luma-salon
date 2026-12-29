<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
$pageTitle = $pageTitle ?? 'Luma — Beauty, booked beautifully';
$activePage = $activePage ?? '';
?>
<!doctype html>
<html lang="en" dir="ltr" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#fff9f5">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Tajawal:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="assets/js/theme.js" defer></script>
    <script src="assets/js/i18n.js" defer></script>
    <script src="assets/js/main.js" defer></script>
</head>
<body>
<div class="site-shell">
    <header class="site-header">
        <nav class="navbar container" aria-label="Main navigation" data-i18n-aria-label="mainNavigation">
            <a class="brand" href="index.php" aria-label="Luma home" data-i18n-aria-label="homeLink">
                <span class="brand__mark" aria-hidden="true">L</span>
                <span class="brand__name">luma<span>.</span></span>
            </a>
            <button class="menu-toggle" type="button" aria-label="Open menu" data-i18n-aria-label="openMenu" aria-expanded="false" aria-controls="primary-nav">
                <span></span><span></span><span></span>
            </button>
            <div class="nav-panel" id="primary-nav">
                <div class="nav-links">
                    <a class="<?= $activePage === 'home' ? 'is-active' : '' ?>" href="index.php" data-i18n="home">Home</a>
                    <a class="<?= $activePage === 'salons' ? 'is-active' : '' ?>" href="salons.php" data-i18n="salons">Salons</a>
                    <?php if (is_logged_in()): ?>
                        <?php if (current_user_role() === 'client'): ?>
                            <a href="my-bookings.php" data-i18n="myBookings">My bookings</a>
                            <a href="favorites.php" data-i18n="favorites">Favorites</a>
                        <?php elseif (current_user_role() === 'salon_owner'): ?>
                            <a href="dashboard/index.php" data-i18n="dashboard">Dashboard</a>
                        <?php elseif (current_user_role() === 'admin'): ?>
                            <a href="admin/index.php" data-i18n="adminDashboard">Admin dashboard</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div class="nav-actions">
                    <button class="icon-button language-toggle" type="button" aria-label="Switch language"><span>عربي</span></button>
                    <button class="icon-button theme-toggle" type="button" aria-label="Switch color theme" data-i18n-aria-label="switchTheme"><span class="theme-toggle__icon" aria-hidden="true">☾</span></button>
                    <?php if (!is_logged_in()): ?>
                        <a class="button button--small button--plum nav-cta" href="login.php" data-i18n="signIn">Sign in</a>
                    <?php else: ?>
                        <form class="nav-logout" action="logout.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="icon-button nav-logout__button" type="submit" data-i18n="signOut">Sign out</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </nav>
    </header>
    <main>
