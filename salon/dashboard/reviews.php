<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Reviews';
$reviews = [];
$averageRating = 0.0;
$errorMessage = '';

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        $columns = db_table_columns($pdo, 'reviews');
        $ratingColumn = db_pick_column($columns, ['rating', 'stars']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your session expired. Refresh and try again.');
            }
            $reviewId = (int) ($_POST['review_id'] ?? 0);
            $action = (string) ($_POST['action'] ?? '');
            $idColumn = db_pick_column($columns, ['id', 'review_id']);
            if (!$reviewId || !$idColumn || !in_array('salon_id', $columns, true)) {
                throw new RuntimeException('Choose a valid review.');
            }
            $fields = [];
            $approvedColumn = db_pick_column($columns, ['is_approved', 'approved', 'is_visible']);
            $statusColumn = db_pick_column($columns, ['status']);
            if ($approvedColumn) {
                $fields[] = [$approvedColumn, $action === 'approve' ? 1 : 0];
            } elseif ($statusColumn) {
                $fields[] = [$statusColumn, $action === 'approve' ? 'approved' : 'hidden'];
            } else {
                throw new RuntimeException('The reviews table has no approval or visibility field.');
            }
            if (!in_array($action, ['approve', 'hide'], true)) {
                throw new RuntimeException('Unsupported review action.');
            }
            dashboard_update_scoped($pdo, 'reviews', $reviewId, $salonId, $fields);
            dashboard_flash('success', $action === 'approve' ? 'Review approved.' : 'Review hidden.');
            header('Location: reviews.php');
            exit;
        }
        if ($ratingColumn && in_array('salon_id', $columns, true)) {
            $summary = $pdo->prepare('SELECT COALESCE(AVG(`' . $ratingColumn . '`), 0) FROM reviews WHERE salon_id = :salon_id');
            $summary->execute(['salon_id' => $salonId]);
            $averageRating = (float) $summary->fetchColumn();
        }
        $order = in_array('created_at', $columns, true) ? 'created_at DESC' : 'id DESC';
        $reviews = dashboard_records($pdo, 'reviews', $salonId, $order, 200);
    } catch (PDOException $exception) {
        error_log('Dashboard reviews error: ' . $exception->getMessage());
        $errorMessage = 'Reviews could not be loaded or updated.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }
}

dashboard_page_start($pageTitle, 'reviews', $context);
dashboard_show_flash();
if ($errorMessage !== ''): ?><p class="dashboard-alert" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if ($context['error'] === ''): ?>
<section class="dashboard-heading"><div><h2 data-i18n="averageRating">Average rating</h2><p><?= e(number_format($averageRating, 1)) ?> ★ · <?= count($reviews) ?> <span data-i18n="reviews">reviews</span></p></div></section>
<?php if ($reviews): ?><div class="dashboard-records">
    <?php foreach ($reviews as $review):
        $reviewId = (int) salon_value($review, ['id', 'review_id'], 0);
        $isApproved = filter_var(salon_value($review, ['is_approved', 'approved', 'is_visible'], false), FILTER_VALIDATE_BOOLEAN)
            || strtolower((string) salon_value($review, ['status'], '')) === 'approved';
    ?>
        <article class="dashboard-record"><div>
            <h3><?= e(salon_value($review, ['client_name', 'reviewer_name', 'name'], 'Client')) ?> · <?= e(get_stars(salon_value($review, ['rating', 'stars'], 0))) ?></h3>
            <p><?= e(salon_value($review, ['comment', 'review', 'text'], '')) ?></p>
            <p><?= e(salon_value($review, ['created_at', 'created'], '')) ?> · <span data-i18n="<?= $isApproved ? 'approved' : 'hiddenPending' ?>"><?= $isApproved ? 'Approved' : 'Hidden / pending' ?></span></p>
        </div><div class="dashboard-record__actions">
            <form method="post" action="reviews.php" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="review_id" value="<?= $reviewId ?>"><input type="hidden" name="action" value="approve"><button class="button button--small button--outline" type="submit" data-i18n="approveReview">Approve</button></form>
            <form method="post" action="reviews.php" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="review_id" value="<?= $reviewId ?>"><input type="hidden" name="action" value="hide"><button class="button button--small button--text" type="submit" data-i18n="hideReview">Hide</button></form>
        </div></article>
    <?php endforeach; ?>
</div><?php else: ?><p class="dashboard-empty"><span class="dashboard-empty__icon" aria-hidden="true">☆</span><span data-i18n="noReviewsFound">There are no reviews to show yet.</span></p><?php endif; ?>
<?php endif; ?>
<?php dashboard_page_end(); ?>
