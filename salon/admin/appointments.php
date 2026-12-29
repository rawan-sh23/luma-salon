<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_helpers.php';
$context = admin_context();
$pageTitle = 'All appointments';
$activePage = 'appointments';
$pdo = $context['pdo'];
$filters = [
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
];
$appointments = [];
if ($pdo instanceof PDO) {
    $where = [];
    $params = [];
    if ($filters['from'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from'])) {
        $where[] = 'a.appointment_date >= :from_date';
        $params['from_date'] = $filters['from'];
    }
    if ($filters['to'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to'])) {
        $where[] = 'a.appointment_date <= :to_date';
        $params['to_date'] = $filters['to'];
    }
    if (in_array($filters['status'], ['pending', 'confirmed', 'cancelled', 'completed'], true)) {
        $where[] = 'a.status = :status';
        $params['status'] = $filters['status'];
    }
    $sql = 'SELECT a.*, s.name AS salon_name, v.name AS service_name,
                   COALESCE(a.client_name, u.name) AS display_client, t.name AS staff_name
            FROM appointments a
            LEFT JOIN salons s ON s.id = a.salon_id
            LEFT JOIN services v ON v.id = a.service_id
            LEFT JOIN staff t ON t.id = a.staff_id
            LEFT JOIN users u ON u.id = a.user_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 500';
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $appointments = $statement->fetchAll();
}
require __DIR__ . '/header.php';
dashboard_show_flash();
?>
<?php if ($context['error'] !== ''): ?><div class="dashboard-alert" role="alert"><?= e($context['error']) ?></div><?php endif; ?>
<form method="get" class="dashboard-filter-bar">
    <label class="form-field"><span data-i18n="fromDate">From</span><input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
    <label class="form-field"><span data-i18n="toDate">To</span><input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
    <label class="form-field"><span data-i18n="status">Status</span><select name="status"><option value="">All</option><?php foreach (['pending', 'confirmed', 'cancelled', 'completed'] as $status): ?><option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label>
    <button class="button button--primary" type="submit" data-i18n="applyFilters">Apply filters</button>
</form>
<section class="dashboard-panel">
    <h2 data-i18n="allAppointments">All appointments</h2>
    <?php if (!$appointments): ?><div class="dashboard-empty" data-i18n="adminNoAppointments">No appointments found.</div><?php else: ?>
    <div class="dashboard-table-wrap"><table class="dashboard-table">
        <thead><tr><th>ID</th><th data-i18n="name">Client</th><th data-i18n="salonName">Salon</th><th data-i18n="service">Service</th><th data-i18n="staff">Staff</th><th data-i18n="date">Date</th><th data-i18n="price">Price</th><th data-i18n="status">Status</th></tr></thead>
        <tbody><?php foreach ($appointments as $appointment): ?>
            <tr><td>#<?= (int) $appointment['id'] ?></td><td><?= e($appointment['display_client'] ?? 'Client') ?></td><td><?= e($appointment['salon_name'] ?? '') ?></td><td><?= e($appointment['service_name'] ?? '') ?></td><td><?= e($appointment['staff_name'] ?? '—') ?></td><td><?= e($appointment['appointment_date'] . ' ' . substr((string) $appointment['appointment_time'], 0, 5)) ?></td><td><?= e(format_price($appointment['price'])) ?></td><td><?= e($appointment['status']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
