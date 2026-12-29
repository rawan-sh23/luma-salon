<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/booking_helpers.php';
require_once __DIR__ . '/includes/auth.php';

if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}

$pageTitle = 'My bookings — Luma';
$activePage = '';
$userId = current_user_id();
$databaseError = false;
$errorMessage = '';
$upcoming = [];
$past = [];
$reviewedIds = [];
$points = 0;
$pointsError = false;
$errorKey = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Your session expired. Refresh the page and try again.';
        $errorKey = 'sessionExpired';
    } else {
        $appointmentId = filter_var($_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT);
        if ($appointmentId) {
            try {
                $cancelStatement = get_db()->prepare(
                    "UPDATE appointments SET status = 'cancelled'
                     WHERE id = :id AND user_id = :user_id
                       AND appointment_date >= CURDATE()
                       AND status IN ('pending', 'confirmed')"
                );
                $cancelStatement->execute(['id' => $appointmentId, 'user_id' => $userId]);
                header('Location: my-bookings.php?cancelled=' . ($cancelStatement->rowCount() > 0 ? '1' : '0'));
                exit;
            } catch (PDOException $exception) {
                error_log('Appointment cancellation database error: ' . $exception->getMessage());
                $errorMessage = 'We could not cancel this appointment right now.';
                $errorKey = 'cancellationUnavailable';
            }
        }
    }
}

try {
    $pdo = get_db();
    $appointmentsStatement = $pdo->prepare(
        'SELECT a.*, s.name AS salon_name, sv.name AS service_name,
                st.name AS staff_name
         FROM appointments a
         INNER JOIN salons s ON s.id = a.salon_id
         LEFT JOIN services sv ON sv.id = a.service_id
         LEFT JOIN staff st ON st.id = a.staff_id
         WHERE a.user_id = :user_id
         ORDER BY a.appointment_date DESC, a.appointment_time DESC'
    );
    $appointmentsStatement->execute(['user_id' => $userId]);
    $appointments = $appointmentsStatement->fetchAll();
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    foreach ($appointments as $appointment) {
        $appointmentDate = (string) salon_value($appointment, ['appointment_date', 'booking_date'], '');
        $status = strtolower((string) salon_value($appointment, ['status', 'booking_status'], 'pending'));
        if ($appointmentDate >= $today && in_array($status, ['pending', 'confirmed'], true)) {
            $upcoming[] = $appointment;
        } else {
            $past[] = $appointment;
        }
    }

    try {
        $reviewedStatement = $pdo->prepare('SELECT appointment_id FROM reviews WHERE user_id = :user_id');
        $reviewedStatement->execute(['user_id' => $userId]);
        $reviewedIds = array_fill_keys(array_map('intval', array_column($reviewedStatement->fetchAll(), 'appointment_id')), true);
    } catch (PDOException $exception) {
        error_log('Appointment review lookup error: ' . $exception->getMessage());
    }

    try {
        $pointsStatement = $pdo->prepare('SELECT COALESCE(SUM(points), 0) FROM loyalty_points WHERE user_id = :user_id');
        $pointsStatement->execute(['user_id' => $userId]);
        $points = (int) $pointsStatement->fetchColumn();
    } catch (PDOException $exception) {
        error_log('Loyalty points lookup error: ' . $exception->getMessage());
        $pointsError = true;
    }
} catch (PDOException $exception) {
    error_log('Client bookings database error: ' . $exception->getMessage());
    $databaseError = true;
}

require __DIR__ . '/includes/header.php';
?>
<section class="section dashboard-section">
    <div class="container">
        <div class="section-heading reveal is-visible">
            <div><p class="eyebrow" data-i18n="yourLuma">YOUR LUMA</p><h1 data-i18n="myBookings">My bookings</h1></div>
            <div class="loyalty-widget"><span class="loyalty-widget__icon" aria-hidden="true">✦</span><span><small data-i18n="loyaltyPoints">Luma points</small><strong><?= $pointsError ? '—' : e(number_format($points)) ?></strong></span></div>
        </div>
        <?php if (isset($_GET['cancelled'])): ?>
            <p class="form-message <?= $_GET['cancelled'] === '1' ? 'form-message--success' : 'form-message--error' ?>" role="status" data-i18n="<?= $_GET['cancelled'] === '1' ? 'bookingCancelled' : 'cannotCancelBooking' ?>">
                <?= $_GET['cancelled'] === '1' ? 'Your appointment has been cancelled.' : 'This appointment can no longer be cancelled.' ?>
            </p>
        <?php endif; ?>
        <?php if ($errorMessage !== ''): ?><p class="form-message form-message--error" role="alert" data-i18n="<?= e($errorKey) ?>"><?= e($errorMessage) ?></p><?php endif; ?>
        <?php if ($databaseError): ?>
            <p class="error-state" role="alert" data-i18n="databaseUnavailable">Your bookings are temporarily unavailable.</p>
        <?php else: ?>
            <section class="booking-group">
                <div class="section-heading"><div><p class="eyebrow" data-i18n="comingUp">COMING UP</p><h2 data-i18n="upcomingAppointments">Upcoming appointments</h2></div></div>
                <?php if ($upcoming): ?>
                    <div class="booking-cards">
                        <?php foreach ($upcoming as $appointment): ?>
                            <?php
                            $appointmentId = (int) salon_value($appointment, ['id', 'appointment_id'], 0);
                            $statusKey = 'status' . ucfirst(strtolower((string) salon_value($appointment, ['status'], 'pending')));
                            ?>
                            <article class="appointment-card reveal">
                                <div class="appointment-card__date"><strong><?= e(date('d', strtotime((string) $appointment['appointment_date']))) ?></strong><span><?= e(date('M', strtotime((string) $appointment['appointment_date']))) ?></span></div>
                                <div class="appointment-card__content">
                                    <div class="appointment-card__heading"><div><h3><?= e(salon_value($appointment, ['service_name'], 'Beauty service')) ?></h3><p><?= e(salon_value($appointment, ['salon_name'], 'Salon')) ?></p></div><span class="status-badge status-badge--<?= e(strtolower((string) salon_value($appointment, ['status'], 'pending'))) ?>" data-i18n="<?= e($statusKey) ?>"><?= e(ucfirst((string) salon_value($appointment, ['status'], 'pending'))) ?></span></div>
                                    <div class="appointment-card__meta"><span><?= e(salon_value($appointment, ['appointment_time', 'time'], '')) ?></span><span><?= e(salon_value($appointment, ['staff_name'], 'Any available')) ?></span><span><?= e(format_price(salon_value($appointment, ['price', 'total_price'], ''))) ?></span></div>
                                    <div class="appointment-card__actions">
                                        <a class="button button--small button--outline" href="booking.php?reschedule=<?= $appointmentId ?>" data-i18n="reschedule">Reschedule</a>
                                        <form method="post" action="my-bookings.php" data-cancel-form>
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="appointment_id" value="<?= $appointmentId ?>">
                                            <button class="button button--small button--text" type="submit" data-i18n="cancelBooking">Cancel booking</button>
                                        </form>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><p class="empty-state" data-i18n="noUpcoming">Nothing booked just yet. Your next lovely moment is waiting.</p><?php endif; ?>
            </section>
            <section class="booking-group">
                <div class="section-heading"><div><p class="eyebrow" data-i18n="yourHistory">YOUR HISTORY</p><h2 data-i18n="pastAppointments">Past appointments</h2></div></div>
                <?php if ($past): ?>
                    <div class="booking-cards">
                        <?php foreach ($past as $appointment): ?>
                            <?php
                            $appointmentId = (int) salon_value($appointment, ['id', 'appointment_id'], 0);
                            $status = strtolower((string) salon_value($appointment, ['status', 'booking_status'], 'pending'));
                            $statusKey = 'status' . ucfirst($status);
                            ?>
                            <article class="appointment-card appointment-card--past reveal">
                                <div class="appointment-card__date"><strong><?= e(date('d', strtotime((string) $appointment['appointment_date']))) ?></strong><span><?= e(date('M', strtotime((string) $appointment['appointment_date']))) ?></span></div>
                                <div class="appointment-card__content">
                                    <div class="appointment-card__heading"><div><h3><?= e(salon_value($appointment, ['service_name'], 'Beauty service')) ?></h3><p><?= e(salon_value($appointment, ['salon_name'], 'Salon')) ?></p></div><span class="status-badge status-badge--<?= e($status) ?>" data-i18n="<?= e($statusKey) ?>"><?= e(ucfirst($status)) ?></span></div>
                                    <div class="appointment-card__meta"><span><?= e(salon_value($appointment, ['appointment_time', 'time'], '')) ?></span><span><?= e(salon_value($appointment, ['staff_name'], 'Beauty professional')) ?></span></div>
                                    <?php if ($status === 'completed' && !isset($reviewedIds[$appointmentId])): ?>
                                        <button class="button button--small button--outline" type="button" data-review-open="<?= $appointmentId ?>" data-i18n="leaveReview">Leave a review</button>
                                    <?php elseif ($status === 'completed'): ?>
                                        <span class="reviewed-note" data-i18n="reviewSubmitted">Review submitted</span>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><p class="empty-state" data-i18n="noPast">Your completed appointments will show up here.</p><?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</section>
<dialog class="review-dialog" data-review-dialog>
    <form method="post" action="api/submit_review.php" data-review-form>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="appointment_id" value="" data-review-appointment>
        <button class="review-dialog__close" type="button" data-review-close aria-label="Close review" data-i18n-aria-label="closeReview">×</button>
        <p class="eyebrow" data-i18n="yourWords">YOUR WORDS</p><h2 data-i18n="shareYourExperience">Share your experience</h2>
        <fieldset class="rating-picker"><legend data-i18n="yourRating">Your rating</legend>
            <?php for ($star = 5; $star >= 1; $star--): ?>
                <label><input type="radio" name="rating" value="<?= $star ?>" required><span aria-hidden="true">★</span><span class="sr-only"><?= $star ?></span></label>
            <?php endfor; ?>
        </fieldset>
        <label class="form-field"><span data-i18n="yourReview">Your review</span><textarea name="comment" rows="4" maxlength="2000" required></textarea></label>
        <p class="form-message" data-review-message role="status" hidden></p>
        <button class="button button--plum" type="submit" data-i18n="sendReview">Send review</button>
    </form>
</dialog>
<?php require __DIR__ . '/includes/footer.php'; ?>
