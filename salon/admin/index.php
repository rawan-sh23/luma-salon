<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_helpers.php';
$context = admin_context();
$pageTitle = 'Platform statistics';
$activePage = 'index';
$stats = ['salons' => 0, 'bookings' => 0, 'revenue' => 0, 'users' => 0];
$recentBookings = [];
if ($context['pdo'] instanceof PDO) {
    $pdo = $context['pdo'];
    $stats['salons'] = (int) $pdo->query('SELECT COUNT(*) FROM salons')->fetchColumn();
    $stats['bookings'] = (int) $pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
    $stats['revenue'] = (float) $pdo->query(
        "SELECT COALESCE(SUM(price), 0) FROM appointments WHERE status = 'completed'"
    )->fetchColumn();
    $stats['users'] = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $recentBookings = $pdo->query(
        'SELECT a.id, a.client_name, a.appointment_date, a.appointment_time, a.status, a.price,
                s.name AS salon_name, v.name AS service_name
         FROM appointments a
         LEFT JOIN salons s ON s.id = a.salon_id
         LEFT JOIN services v ON v.id = a.service_id
         ORDER BY a.created_at DESC LIMIT 8'
    )->fetchAll();
}
require __DIR__ . '/header.php';
dashboard_show_flash();
?>
<?php if ($context['error'] !== ''): ?><div class="dashboard-alert" role="alert"><?= e($context['error']) ?></div><?php endif; ?>
<section class="dashboard-heading">
    <div><h2 data-i18n="platformData">Platform data</h2><p data-i18n="adminDashboard">Platform administration</p></div>
</section>
<section class="dashboard-stats" aria-label="Platform statistics">
    <?php foreach ([
        ['totalSalons', $stats['salons'], '⌂'],
        ['totalBookings', $stats['bookings'], '◷'],
        ['totalRevenue', format_price($stats['revenue']), '₪'],
        ['totalUsers', $stats['users'], '♙'],
    ] as [$label, $value, $icon]): ?>
        <article class="dashboard-stat"><span class="dashboard-stat__icon" aria-hidden="true"><?= e($icon) ?></span><span class="dashboard-stat__label" data-i18n="<?= e($label) ?>"><?= e($label) ?></span><strong><?= e($value) ?></strong></article>
    <?php endforeach; ?>
</section>
<section class="dashboard-panel">
    <h2 data-i18n="allAppointments">All appointments</h2>
    <?php if (!$recentBookings): ?>
        <div class="dashboard-empty"><span class="dashboard-empty__icon" aria-hidden="true">◷</span><span data-i18n="adminNoAppointments">No appointments found.</span></div>
    <?php else: ?>
        <div class="dashboard-table-wrap"><table class="dashboard-table">
            <thead><tr><th>ID</th><th data-i18n="name">Client</th><th data-i18n="salonName">Salon</th><th data-i18n="service">Service</th><th data-i18n="date">Date</th><th data-i18n="status">Status</th><th data-i18n="price">Price</th></tr></thead>
            <tbody><?php foreach ($recentBookings as $booking): ?>
                <tr><td>#<?= (int) $booking['id'] ?></td><td><?= e($booking['client_name'] ?? '') ?></td><td><?= e($booking['salon_name'] ?? '') ?></td><td><?= e($booking['service_name'] ?? '') ?></td><td><?= e($booking['appointment_date'] . ' ' . substr((string) $booking['appointment_time'], 0, 5)) ?></td><td><?= e($booking['status']) ?></td><td><?= e(format_price($booking['price'])) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
