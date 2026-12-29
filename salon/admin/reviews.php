<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_helpers.php';
$context = admin_context();
$pageTitle = 'All reviews';
$activePage = 'reviews';
$pdo = $context['pdo'];
if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!dashboard_csrf_post()) {
        dashboard_flash('error', 'Your form expired. Refresh and try again.');
    } else {
        $reviewId = (int) ($_POST['review_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        if ($reviewId < 1 || !in_array($action, ['approve', 'hide'], true)) {
            dashboard_flash('error', 'Choose a valid review action.');
        } else {
            $update = $pdo->prepare('UPDATE reviews SET is_approved = :approved, status = :status WHERE id = :id');
            $update->execute([
                'approved' => $action === 'approve' ? 1 : 0,
                'status' => $action === 'approve' ? 'approved' : 'hidden',
                'id' => $reviewId,
            ]);
            dashboard_flash('success', $action === 'approve' ? 'Review approved.' : 'Review hidden.');
        }
    }
    header('Location: reviews.php');
    exit;
}
$reviews = $pdo instanceof PDO ? $pdo->query(
    'SELECT r.*, s.name AS salon_name, COALESCE(r.client_name, u.name) AS display_client
     FROM reviews r
     LEFT JOIN salons s ON s.id = r.salon_id
     LEFT JOIN users u ON u.id = r.user_id
     ORDER BY r.created_at DESC LIMIT 500'
)->fetchAll() : [];
require __DIR__ . '/header.php';
dashboard_show_flash();
?>
<?php if ($context['error'] !== ''): ?><div class="dashboard-alert" role="alert"><?= e($context['error']) ?></div><?php endif; ?>
<section class="dashboard-panel">
    <h2 data-i18n="allReviews">All reviews</h2>
    <?php if (!$reviews): ?><div class="dashboard-empty" data-i18n="adminNoReviews">No reviews found.</div><?php else: ?>
    <div class="dashboard-records"><?php foreach ($reviews as $review): ?>
        <article class="dashboard-record"><div>
            <h3><?= e($review['display_client'] ?? 'Client') ?> · <?= e(get_stars($review['rating'] ?? 0)) ?></h3>
            <p><?= e($review['salon_name'] ?? '') ?> · <?= e($review['created_at'] ?? '') ?></p>
            <p><?= e($review['comment'] ?? '') ?></p>
        </div><div class="dashboard-record__actions">
            <form method="post" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>"><input type="hidden" name="action" value="approve"><button class="button button--small button--outline" type="submit" data-i18n="approveReview">Approve</button></form>
            <form method="post" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>"><input type="hidden" name="action" value="hide"><button class="button button--small button--text" type="submit" data-i18n="hideReview">Hide</button></form>
        </div></article>
    <?php endforeach; ?></div><?php endif; ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
