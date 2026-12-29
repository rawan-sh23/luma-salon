<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Overview';
$stats = ['today' => 0, 'week' => 0, 'clients' => 0, 'revenue' => 0.0, 'rating' => 0.0];
$recent = [];
$serviceNames = [];
$clientNames = [];
$chartLabels = [];
$chartValues = [];

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        $appointmentColumns = db_table_columns($pdo, 'appointments');
        $dateColumn = db_pick_column($appointmentColumns, ['appointment_date', 'booking_date', 'date']);
        $statusColumn = db_pick_column($appointmentColumns, ['status', 'booking_status']);
        $priceColumn = db_pick_column($appointmentColumns, ['price', 'total_price', 'amount']);
        $userColumn = db_pick_column($appointmentColumns, ['user_id', 'client_id']);
        if (!$dateColumn || !in_array('salon_id', $appointmentColumns, true)) {
            throw new RuntimeException('The appointments table is missing salon/date columns.');
        }
        $where = 'salon_id = :salon_id';
        $base = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE ' . $where . ' AND DATE(`' . $dateColumn . '`) = CURDATE()');
        $base->execute(['salon_id' => $salonId]);
        $stats['today'] = (int) $base->fetchColumn();
        $week = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE ' . $where . ' AND DATE(`' . $dateColumn . '`) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)');
        $week->execute(['salon_id' => $salonId]);
        $stats['week'] = (int) $week->fetchColumn();

        if ($userColumn) {
            $clients = $pdo->prepare('SELECT COUNT(DISTINCT `' . $userColumn . '`) FROM appointments WHERE ' . $where);
            $clients->execute(['salon_id' => $salonId]);
            $stats['clients'] = (int) $clients->fetchColumn();
        }
        if ($priceColumn) {
            $revenueSql = 'SELECT COALESCE(SUM(`' . $priceColumn . '`), 0) FROM appointments WHERE ' . $where;
            if ($statusColumn) {
                $revenueSql .= " AND LOWER(`" . $statusColumn . "`) = 'completed'";
            }
            $revenue = $pdo->prepare($revenueSql);
            $revenue->execute(['salon_id' => $salonId]);
            $stats['revenue'] = (float) $revenue->fetchColumn();
        }

        try {
            $reviewColumns = db_table_columns($pdo, 'reviews');
            $ratingColumn = db_pick_column($reviewColumns, ['rating', 'stars']);
            if ($ratingColumn && in_array('salon_id', $reviewColumns, true)) {
                $rating = $pdo->prepare('SELECT COALESCE(AVG(`' . $ratingColumn . '`), 0) FROM reviews WHERE salon_id = :salon_id');
                $rating->execute(['salon_id' => $salonId]);
                $stats['rating'] = (float) $rating->fetchColumn();
            }
        } catch (PDOException $exception) {
            error_log('Dashboard rating lookup error: ' . $exception->getMessage());
        }

        $grouped = $pdo->prepare(
            'SELECT DATE(`' . $dateColumn . '`) AS day, COUNT(*) AS total FROM appointments
             WHERE salon_id = :salon_id AND DATE(`' . $dateColumn . '`) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(`' . $dateColumn . '`)'
        );
        $grouped->execute(['salon_id' => $salonId]);
        $byDay = [];
        foreach ($grouped->fetchAll() as $row) {
            $byDay[(string) $row['day']] = (int) $row['total'];
        }
        for ($offset = 6; $offset >= 0; $offset--) {
            $day = new DateTimeImmutable('today -' . $offset . ' days');
            $date = $day->format('Y-m-d');
            $chartLabels[] = $day->format('D');
            $chartValues[] = $byDay[$date] ?? 0;
        }
        $order = $dateColumn . ' DESC';
        $timeColumn = db_pick_column($appointmentColumns, ['appointment_time', 'booking_time', 'time']);
        if ($timeColumn) {
            $order .= ', ' . $timeColumn . ' DESC';
        }
        $recent = dashboard_records($pdo, 'appointments', $salonId, $order, 8);
        try {
            foreach (dashboard_records($pdo, 'services', $salonId, 'name ASC') as $service) {
                $serviceNames[(int) salon_value($service, ['id', 'service_id'], 0)] = (string) salon_value($service, ['name', 'service_name'], 'Service');
            }
        } catch (RuntimeException $exception) {
            error_log('Dashboard recent service lookup error: ' . $exception->getMessage());
        }
        $clientIds = array_values(array_unique(array_filter(array_map(
            static fn (array $appointment): int => (int) salon_value($appointment, ['user_id', 'client_id'], 0),
            $recent
        ))));
        if ($clientIds) {
            try {
                $userColumns = db_table_columns($pdo, 'users');
                $userIdColumn = db_pick_column($userColumns, ['id', 'user_id']);
                $userNameColumn = db_pick_column($userColumns, ['name', 'full_name', 'username']);
                if ($userIdColumn && $userNameColumn) {
                    $userPlaceholders = implode(',', array_fill(0, count($clientIds), '?'));
                    $clients = $pdo->prepare(
                        'SELECT `' . $userIdColumn . '` AS user_id, `' . $userNameColumn . '` AS name
                         FROM users WHERE `' . $userIdColumn . '` IN (' . $userPlaceholders . ')'
                    );
                    $clients->execute($clientIds);
                    foreach ($clients->fetchAll() as $client) {
                        $clientNames[(int) $client['user_id']] = (string) $client['name'];
                    }
                }
            } catch (PDOException $exception) {
                error_log('Dashboard recent client lookup error: ' . $exception->getMessage());
            }
        }
    } catch (PDOException $exception) {
        error_log('Dashboard overview query error: ' . $exception->getMessage());
        $context['error'] = 'databaseUnavailable';
    } catch (RuntimeException $exception) {
        $context['error'] = $exception->getMessage();
    }
}

dashboard_page_start($pageTitle, 'index', $context);
dashboard_show_flash();
?>
<section class="dashboard-heading">
    <div><h2 data-i18n="dashboardOverview">Business overview</h2><p><?= e(date('l, F j, Y')) ?></p></div>
    <a class="button button--small button--plum" href="appointments.php" data-i18n="appointments">Appointments</a>
</section>
<?php if ($context['error'] === ''): ?>
    <section class="dashboard-stats" aria-label="Business statistics">
        <?php foreach ([
            ['today', 'totalBookingsToday', '◷', number_format($stats['today'])],
            ['week', 'totalBookingsWeek', '▦', number_format($stats['week'])],
            ['clients', 'totalClients', '♙', number_format($stats['clients'])],
            ['revenue', 'revenue', '↗', e(format_price($stats['revenue']))],
            ['rating', 'averageRating', '★', number_format($stats['rating'], 1) . ' / 5'],
        ] as [$key, $label, $icon, $value]): ?>
            <article class="dashboard-stat"><span class="dashboard-stat__icon" aria-hidden="true"><?= e($icon) ?></span><span class="dashboard-stat__label" data-i18n="<?= e($label) ?>"><?= e($label) ?></span><strong><?= $value ?></strong></article>
        <?php endforeach; ?>
    </section>
    <div class="dashboard-grid">
        <section class="dashboard-panel">
            <h2 data-i18n="weeklyBookingsChart">Bookings over the last 7 days</h2>
            <div class="dashboard-chart-wrap"><canvas id="bookings-chart" aria-label="Bookings per day for the last seven days" role="img"></canvas></div>
        </section>
        <section class="dashboard-panel">
            <h2 data-i18n="recentBookings">Recent bookings</h2>
            <?php if ($recent): ?>
                <div class="dashboard-table-wrap"><table class="dashboard-table">
                    <thead><tr><th data-i18n="client">Client</th><th data-i18n="service">Service</th><th data-i18n="date">Date</th><th data-i18n="status">Status</th></tr></thead>
                    <tbody><?php foreach ($recent as $appointment): ?>
                        <tr>
                            <?php $clientId = (int) salon_value($appointment, ['user_id', 'client_id'], 0); $serviceId = (int) salon_value($appointment, ['service_id'], 0); ?>
                            <td><?= e(salon_value($appointment, ['client_name', 'customer_name', 'guest_name', 'name'], $clientNames[$clientId] ?? 'Client')) ?></td>
                            <td><?= e(salon_value($appointment, ['service_name'], $serviceNames[$serviceId] ?? ('Service #' . $serviceId))) ?></td>
                            <td><?= e(salon_value($appointment, ['appointment_date', 'booking_date', 'date'], '')) ?> <?= e(salon_value($appointment, ['appointment_time', 'booking_time', 'time'], '')) ?></td>
                            <?php $status = (string) salon_value($appointment, ['status', 'booking_status'], 'pending'); ?>
                            <td><span class="status-badge" data-i18n="<?= e(dashboard_status_key($status)) ?>"><?= e(ucfirst($status)) ?></span></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php else: ?>
                <p class="dashboard-empty"><span class="dashboard-empty__icon" aria-hidden="true">◷</span><span data-i18n="noDashboardBookings">No appointments found for this period.</span></p>
            <?php endif; ?>
        </section>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            if (!window.Chart) return;
            const canvas = document.getElementById('bookings-chart');
            if (!canvas) return;
            new Chart(canvas, {
                type: 'line',
                data: { labels: <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    datasets: [{ label: 'Bookings', data: <?= json_encode($chartValues) ?>, borderColor: '#b97665',
                        backgroundColor: 'rgba(232,180,160,.2)', fill: true, tension: .38, pointRadius: 4 }] },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
            });
        });
    </script>
<?php endif; ?>
<?php dashboard_page_end(); ?>
