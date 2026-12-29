<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}

$pageTitle = 'Favorite salons — Luma';
$activePage = '';
$salons = [];
$databaseError = false;
try {
    $statement = get_db()->prepare(
        'SELECT s.* FROM salons s
         INNER JOIN favorites f ON f.salon_id = s.id
         WHERE f.user_id = :user_id
         ORDER BY s.id DESC'
    );
    $statement->execute(['user_id' => current_user_id()]);
    $salons = $statement->fetchAll();
} catch (PDOException $exception) {
    error_log('Favorite salons database error: ' . $exception->getMessage());
    $databaseError = true;
}

require __DIR__ . '/includes/header.php';
?>
<section class="section" data-favorites-page>
    <div class="container">
        <div class="section-heading"><div><p class="eyebrow" data-i18n="yourLuma">YOUR LUMA</p><h1 data-i18n="favorites">Favorites</h1></div></div>
        <?php if ($databaseError): ?>
            <p class="error-state" role="alert" data-i18n="favoriteUnavailable">Favorites are temporarily unavailable.</p>
        <?php else: ?>
            <div class="salon-grid">
                <?php foreach ($salons as $index => $salon): salon_card($salon, $index); endforeach; ?>
            </div>
            <p class="empty-state" data-favorites-empty <?= $salons ? 'hidden' : '' ?>>
                <span class="empty-state__icon" aria-hidden="true">♡</span>
                <span data-i18n="noFavorites">Your favorite salons will appear here.</span>
            </p>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
