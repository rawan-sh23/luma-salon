<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Appointments';
$appointments = [];
$services = [];
$staffMembers = [];
$clientNames = [];
$errorMessage = '';
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$view = ($_GET['view'] ?? 'day') === 'week' ? 'week' : 'day';
$fromDate = trim((string) ($_GET['from'] ?? $today));
$toDate = trim((string) ($_GET['to'] ?? ($view === 'week' ? (new DateTimeImmutable('today +6 days'))->format('Y-m-d') : $today)));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$isCalendarDate = static function (string $date): bool {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
};

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your session expired. Refresh and try again.');
            }
            $action = (string) ($_POST['action'] ?? '');
            $appointmentId = (int) ($_POST['appointment_id'] ?? 0);
            $appointmentColumns = db_table_columns($pdo, 'appointments');
            $idColumn = db_pick_column($appointmentColumns, ['id', 'appointment_id']);
            if ($action === 'status') {
                $nextStatus = strtolower(trim((string) ($_POST['status'] ?? '')));
                if (!$appointmentId || !in_array($nextStatus, ['confirmed', 'cancelled', 'completed'], true)
                    || !$idColumn || !in_array('salon_id', $appointmentColumns, true)) {
                    throw new RuntimeException('Choose a valid appointment status.');
                }
                $currentStatement = $pdo->prepare(
                    'SELECT * FROM appointments WHERE `' . $idColumn . '` = :id AND salon_id = :salon_id FOR UPDATE'
                );
                $pdo->beginTransaction();
                $currentStatement->execute(['id' => $appointmentId, 'salon_id' => $salonId]);
                $appointment = $currentStatement->fetch();
                if (!$appointment) {
                    throw new RuntimeException('Appointment not found.');
                }
                $currentStatus = strtolower((string) salon_value($appointment, ['status', 'booking_status'], 'pending'));
                if (!in_array($currentStatus, ['pending', 'confirmed'], true)) {
                    throw new RuntimeException('Only pending or confirmed appointments can be changed.');
                }
                $statusColumn = db_pick_column($appointmentColumns, ['status', 'booking_status']);
                if (!$statusColumn) {
                    throw new RuntimeException('The appointments table has no status column.');
                }
                dashboard_update_scoped($pdo, 'appointments', $appointmentId, $salonId, [[$statusColumn, $nextStatus]]);
                if ($nextStatus === 'completed'
                    && strtolower((string) salon_value($appointment, ['status', 'booking_status'], '')) !== 'completed') {
                    $loyaltyColumns = db_table_columns($pdo, 'loyalty_points');
                    $loyaltyUserColumn = db_pick_column($loyaltyColumns, ['user_id', 'client_id']);
                    $userId = (int) salon_value($appointment, ['user_id', 'client_id'], 0);
                    $pointsColumn = db_pick_column($loyaltyColumns, ['points', 'point_amount']);
                    if ($userId > 0) {
                        if (!$pointsColumn || !$loyaltyUserColumn) {
                            throw new RuntimeException('The loyalty points table is not ready to award completed appointments.');
                        }
                        $alreadyAwarded = false;
                        if (in_array('appointment_id', $loyaltyColumns, true)) {
                            $check = $pdo->prepare(
                                'SELECT 1 FROM loyalty_points WHERE appointment_id = :appointment_id AND `' . $pointsColumn . '` > 0 LIMIT 1'
                            );
                            $check->execute(['appointment_id' => $appointmentId]);
                            $alreadyAwarded = (bool) $check->fetchColumn();
                        }
                        if (!$alreadyAwarded) {
                            $price = (float) salon_value($appointment, ['price', 'total_price', 'amount'], 0);
                            $points = (int) floor(max(0, $price) / 10);
                            if ($points > 0) {
                                $loyaltyValues = [
                                    'user_id' => $userId,
                                    $pointsColumn => $points,
                                    'created_at' => date('Y-m-d H:i:s'),
                                ];
                                if (in_array('appointment_id', $loyaltyColumns, true)) {
                                    $loyaltyValues['appointment_id'] = $appointmentId;
                                }
                                if (in_array('description', $loyaltyColumns, true)) {
                                    $loyaltyValues['description'] = 'Completed appointment points';
                                }
                                db_insert_record($pdo, 'loyalty_points', $loyaltyValues, [$loyaltyUserColumn, $pointsColumn]);
                            }
                        }
                    }
                }
                $pdo->commit();
                dashboard_flash('success', $nextStatus === 'completed' ? 'Appointment completed and points awarded.' : 'Appointment updated.');
            } elseif ($action === 'reschedule') {
                $newDate = trim((string) ($_POST['appointment_date'] ?? ''));
                $newTime = trim((string) ($_POST['appointment_time'] ?? ''));
                if (!$appointmentId || !valid_booking_date($newDate) || !preg_match('/^\d{2}:\d{2}$/', $newTime)) {
                    throw new RuntimeException('Choose a future date and a valid time.');
                }
                $dateColumn = db_pick_column($appointmentColumns, ['appointment_date', 'booking_date', 'date']);
                $timeColumn = db_pick_column($appointmentColumns, ['appointment_time', 'booking_time', 'time']);
                if (!$idColumn || !$dateColumn || !$timeColumn) {
                    throw new RuntimeException('The appointments table cannot store rescheduled dates.');
                }
                $pdo->beginTransaction();
                if (!dashboard_lock_salon($pdo, $salonId)) {
                    throw new RuntimeException('Salon not found.');
                }
                $currentStatement = $pdo->prepare(
                    'SELECT * FROM appointments WHERE `' . $idColumn . '` = :id AND salon_id = :salon_id FOR UPDATE'
                );
                $currentStatement->execute(['id' => $appointmentId, 'salon_id' => $salonId]);
                $currentAppointment = $currentStatement->fetch();
                if (!$currentAppointment || !in_array(
                    strtolower((string) salon_value($currentAppointment, ['status', 'booking_status'], 'pending')),
                    ['pending', 'confirmed'],
                    true
                )) {
                    throw new RuntimeException('Only a pending or confirmed appointment can be rescheduled.');
                }
                $serviceId = (int) salon_value($currentAppointment, ['service_id'], 0);
                $requestedStaff = (int) salon_value($currentAppointment, ['staff_id'], 0) ?: null;
                $duration = appointment_duration_minutes($currentAppointment, 30);
                $availableSlots = get_available_slots(
                    $pdo,
                    $salonId,
                    $serviceId,
                    $newDate,
                    $requestedStaff,
                    $appointmentId,
                    $duration
                );
                $rescheduleSlot = null;
                foreach ($availableSlots as $slot) {
                    if ($slot['time'] === $newTime) {
                        $rescheduleSlot = $slot;
                        break;
                    }
                }
                if (!$rescheduleSlot) {
                    throw new RuntimeException('That time is outside working hours or already booked.');
                }
                $rescheduleFields = [[$dateColumn, $newDate], [$timeColumn, $newTime . ':00']];
                if (db_pick_column($appointmentColumns, ['staff_id'])) {
                    $rescheduleFields[] = [['staff_id'], $rescheduleSlot['staff_id']];
                }
                dashboard_update_scoped($pdo, 'appointments', $appointmentId, $salonId, $rescheduleFields);
                $pdo->commit();
                dashboard_flash('success', 'Appointment rescheduled.');
            } elseif ($action === 'manual') {
                $clientName = trim((string) ($_POST['client_name'] ?? ''));
                $clientPhone = trim((string) ($_POST['client_phone'] ?? ''));
                $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
                $manualDate = trim((string) ($_POST['appointment_date'] ?? ''));
                $manualTime = trim((string) ($_POST['appointment_time'] ?? ''));
                if ($clientName === '' || strlen($clientName) > 160 || !$serviceId
                    || !valid_booking_date($manualDate) || !preg_match('/^\d{2}:\d{2}$/', $manualTime)) {
                    throw new RuntimeException('Enter the client, service, date, and time for the manual booking.');
                }
                $serviceStatement = $pdo->prepare('SELECT * FROM services WHERE id = :id AND salon_id = :salon_id');
                $serviceStatement->execute(['id' => $serviceId, 'salon_id' => $salonId]);
                $service = $serviceStatement->fetch();
                if (!$service) {
                    throw new RuntimeException('Choose a service from this salon.');
                }
                $pdo->beginTransaction();
                if (!dashboard_lock_salon($pdo, $salonId)) {
                    throw new RuntimeException('Salon not found.');
                }
                $duration = service_duration_minutes($service);
                $availableSlots = get_available_slots($pdo, $salonId, (int) $serviceId, $manualDate);
                $chosenSlot = null;
                foreach ($availableSlots as $slot) {
                    if ($slot['time'] === $manualTime) {
                        $chosenSlot = $slot;
                        break;
                    }
                }
                if (!$chosenSlot) {
                    throw new RuntimeException('That time is outside working hours or already booked.');
                }
                $requiredAppointmentFields = [
                    ['salon_id'],
                    ['service_id'],
                    ['appointment_date', 'booking_date', 'date'],
                    ['appointment_time', 'booking_time', 'time'],
                    ['status', 'booking_status'],
                    ['client_name', 'customer_name', 'guest_name'],
                ];
                foreach ($requiredAppointmentFields as $requiredField) {
                    if (!db_pick_column($appointmentColumns, $requiredField)) {
                        throw new RuntimeException('The appointments table is missing fields for manual bookings.');
                    }
                }
                $fields = [
                    [['service_id'], $serviceId],
                    [['staff_id'], $chosenSlot['staff_id']],
                    [['appointment_date', 'booking_date', 'date'], $manualDate],
                    [['appointment_time', 'booking_time', 'time'], $manualTime . ':00'],
                    [['client_name', 'customer_name', 'guest_name'], $clientName],
                    [['client_phone', 'customer_phone', 'guest_phone'], $clientPhone],
                    [['status', 'booking_status'], 'confirmed'],
                    [['price', 'total_price', 'amount'], (float) salon_value($service, ['price', 'cost'], 0)],
                    [['duration_minutes', 'duration'], $duration],
                    [['created_at'], date('Y-m-d H:i:s')],
                ];
                dashboard_insert_values($pdo, 'appointments', $salonId, $fields);
                $pdo->commit();
                dashboard_flash('success', 'Manual appointment added.');
            } else {
                throw new RuntimeException('Unsupported appointment action.');
            }
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            header('Location: appointments.php?view=' . rawurlencode($view) . '&from=' . rawurlencode($fromDate) . '&to=' . rawurlencode($toDate));
            exit;
        }

        if (!$isCalendarDate($fromDate)) {
            $fromDate = $today;
        }
        if (!$isCalendarDate($toDate) || $toDate < $fromDate) {
            $toDate = $fromDate;
        }
        $appointmentColumns = db_table_columns($pdo, 'appointments');
        $dateColumn = db_pick_column($appointmentColumns, ['appointment_date', 'booking_date', 'date']);
        if (!$dateColumn || !in_array('salon_id', $appointmentColumns, true)) {
            throw new RuntimeException('The appointments table is missing salon/date columns.');
        }
        $sql = 'SELECT * FROM appointments WHERE salon_id = :salon_id AND DATE(`' . $dateColumn . '`) BETWEEN :from_date AND :to_date';
        $statusColumn = db_pick_column($appointmentColumns, ['status', 'booking_status']);
        if ($statusFilter !== '' && $statusColumn && in_array($statusFilter, ['pending', 'confirmed', 'cancelled', 'completed'], true)) {
            $sql .= ' AND LOWER(`' . $statusColumn . '`) = :status';
        }
        $timeColumn = db_pick_column($appointmentColumns, ['appointment_time', 'booking_time', 'time']);
        $sql .= ' ORDER BY DATE(`' . $dateColumn . '`) ASC' . ($timeColumn ? ', `' . $timeColumn . '` ASC' : '') . ' LIMIT 300';
        $statement = $pdo->prepare($sql);
        $params = ['salon_id' => $salonId, 'from_date' => $fromDate, 'to_date' => $toDate];
        if ($statusFilter !== '' && $statusColumn && in_array($statusFilter, ['pending', 'confirmed', 'cancelled', 'completed'], true)) {
            $params['status'] = $statusFilter;
        }
        $statement->execute($params);
        $appointments = $statement->fetchAll();
        $services = dashboard_records($pdo, 'services', $salonId, 'name ASC');
        $staffMembers = dashboard_records($pdo, 'staff', $salonId, 'name ASC');
        $clientIds = array_values(array_unique(array_filter(array_map(
            static fn (array $appointment): int => (int) salon_value($appointment, ['user_id', 'client_id'], 0),
            $appointments
        ))));
        if ($clientIds) {
            $userColumns = db_table_columns($pdo, 'users');
            $userIdColumn = db_pick_column($userColumns, ['id', 'user_id']);
            $userNameColumn = db_pick_column($userColumns, ['name', 'full_name', 'username']);
            if ($userIdColumn && $userNameColumn) {
                $placeholders = implode(',', array_fill(0, count($clientIds), '?'));
                $clients = $pdo->prepare(
                    'SELECT `' . $userIdColumn . '` AS user_id, `' . $userNameColumn . '` AS name
                     FROM users WHERE `' . $userIdColumn . '` IN (' . $placeholders . ')'
                );
                $clients->execute($clientIds);
                foreach ($clients->fetchAll() as $client) {
                    $clientNames[(int) $client['user_id']] = (string) $client['name'];
                }
            }
        }
    } catch (PDOException $exception) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Dashboard appointments error: ' . $exception->getMessage());
        $errorMessage = 'Appointments could not be loaded or saved. Check the appointment table columns.';
    } catch (RuntimeException $exception) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errorMessage = $exception->getMessage();
    }
}
$serviceNames = [];
foreach ($services as $service) {
    $serviceNames[(int) salon_value($service, ['id', 'service_id'], 0)] = (string) salon_value($service, ['name', 'service_name'], 'Service');
}
$staffNames = [];
foreach ($staffMembers as $member) {
    $staffNames[(int) salon_value($member, ['id', 'staff_id'], 0)] = (string) salon_value($member, ['name', 'full_name'], 'Team member');
}

dashboard_page_start($pageTitle, 'appointments', $context);
dashboard_show_flash();
if ($errorMessage !== ''): ?><p class="dashboard-alert" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if ($context['error'] === ''): ?>
<section class="dashboard-heading"><div><h2 data-i18n="appointmentCalendar">Appointment calendar</h2><p data-i18n="calendarIntro">Review and manage salon visits.</p></div></section>
<form class="dashboard-filter-bar" method="get" action="appointments.php">
    <label class="form-field"><span data-i18n="fromDate">From date</span><input type="date" name="from" value="<?= e($fromDate) ?>"></label>
    <label class="form-field"><span data-i18n="toDate">To date</span><input type="date" name="to" value="<?= e($toDate) ?>"></label>
    <label class="form-field"><span data-i18n="status">Status</span><select name="status"><option value="" data-i18n="allStatuses">All statuses</option><?php foreach (['pending', 'confirmed', 'cancelled', 'completed'] as $status): ?><option value="<?= $status ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label>
    <label class="form-field"><span data-i18n="calendarView">View</span><select name="view"><option value="day" <?= $view === 'day' ? 'selected' : '' ?> data-i18n="dayView">Day</option><option value="week" <?= $view === 'week' ? 'selected' : '' ?> data-i18n="weekView">Week</option></select></label>
    <button class="button button--small button--plum" type="submit" data-i18n="applyFilters">Apply filters</button>
</form>
<section class="dashboard-panel" style="margin-bottom:16px"><h2 data-i18n="addManualBooking">Add manual booking</h2>
    <form method="post" action="appointments.php" data-dashboard-submit>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="manual">
        <div class="dashboard-form-grid">
            <label class="form-field"><span data-i18n="client">Client</span><input name="client_name" maxlength="160" required></label>
            <label class="form-field"><span data-i18n="phoneNumber">Phone number</span><input name="client_phone" type="tel"></label>
            <label class="form-field"><span data-i18n="service">Service</span><select name="service_id" required><?php foreach ($services as $service): ?><option value="<?= (int) salon_value($service, ['id', 'service_id'], 0) ?>"><?= e(salon_value($service, ['name', 'service_name'], 'Service')) ?></option><?php endforeach; ?></select></label>
            <label class="form-field"><span data-i18n="date">Date</span><input type="date" name="appointment_date" min="<?= e($today) ?>" required></label>
            <label class="form-field"><span data-i18n="time">Time</span><input type="time" name="appointment_time" required></label>
        </div><div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Add appointment</button></div>
    </form>
</section>
<section class="dashboard-calendar">
    <?php
    $dates = [];
    $cursor = new DateTimeImmutable($fromDate);
    $last = new DateTimeImmutable($toDate);
    while ($cursor <= $last) {
        $dates[$cursor->format('Y-m-d')] = [];
        $cursor = $cursor->modify('+1 day');
    }
    foreach ($appointments as $appointment) {
        $key = substr((string) salon_value($appointment, ['appointment_date', 'booking_date', 'date'], ''), 0, 10);
        if (isset($dates[$key])) {
            $dates[$key][] = $appointment;
        }
    }
    ?>
    <?php foreach ($dates as $date => $dayAppointments): ?>
        <section class="dashboard-day"><div class="dashboard-day__label"><strong><?= e(date('D, M j', strtotime($date))) ?></strong><br><?= count($dayAppointments) ?> <span data-i18n="appointments">appointments</span></div>
            <div class="dashboard-calendar__items">
                <?php foreach ($dayAppointments as $appointment):
                    $id = (int) salon_value($appointment, ['id', 'appointment_id'], 0);
                    $serviceId = (int) salon_value($appointment, ['service_id'], 0);
                    $staffId = (int) salon_value($appointment, ['staff_id'], 0);
                ?>
                    <article class="dashboard-appointment">
                        <?php $appointmentStatus = (string) salon_value($appointment, ['status', 'booking_status'], 'pending'); ?>
                        <div><strong><?= e(salon_value($appointment, ['appointment_time', 'booking_time', 'time'], '')) ?> · <?= e(salon_value($appointment, ['client_name', 'customer_name', 'guest_name'], $clientNames[(int) salon_value($appointment, ['user_id', 'client_id'], 0)] ?? 'Client')) ?></strong>
                            <small><?= e($serviceNames[$serviceId] ?? ('Service #' . $serviceId)) ?> · <?= e($staffNames[$staffId] ?? 'Any available') ?> · <span data-i18n="<?= e(dashboard_status_key($appointmentStatus)) ?>"><?= e(ucfirst($appointmentStatus)) ?></span></small></div>
                        <div class="dashboard-record__actions">
                            <?php $currentStatus = strtolower((string) salon_value($appointment, ['status', 'booking_status'], 'pending')); ?>
                            <?php if ($currentStatus === 'pending'): ?><form method="post" action="appointments.php" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="appointment_id" value="<?= $id ?>"><input type="hidden" name="status" value="confirmed"><button class="button button--small button--outline" type="submit" data-i18n="confirmAppointment">Confirm</button></form><?php endif; ?>
                            <?php if (in_array($currentStatus, ['pending', 'confirmed'], true)): ?>
                                <form method="post" action="appointments.php" data-dashboard-submit data-confirm="Cancel this appointment?" data-i18n-confirm="cancelAppointmentConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="appointment_id" value="<?= $id ?>"><input type="hidden" name="status" value="cancelled"><button class="button button--small button--text" type="submit" data-i18n="cancelAppointment">Cancel</button></form>
                                <form method="post" action="appointments.php" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="appointment_id" value="<?= $id ?>"><input type="hidden" name="status" value="completed"><button class="button button--small button--outline" type="submit" data-i18n="markCompleted">Complete</button></form>
                                <form method="post" action="appointments.php" class="dashboard-reschedule" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="reschedule"><input type="hidden" name="appointment_id" value="<?= $id ?>"><label class="sr-only" for="reschedule-date-<?= $id ?>" data-i18n="date">Date</label><input id="reschedule-date-<?= $id ?>" name="appointment_date" type="date" min="<?= e($today) ?>" required><label class="sr-only" for="reschedule-time-<?= $id ?>" data-i18n="time">Time</label><input id="reschedule-time-<?= $id ?>" name="appointment_time" type="time" required><button class="button button--small button--outline" type="submit" data-i18n="rescheduleAppointment">Reschedule</button></form>
                            <?php endif; ?>
                            <?php if (in_array($currentStatus, ['pending', 'confirmed'], true) && $date >= $today): ?><form method="post" action="../cron/send_reminders.php" data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="appointment_id" value="<?= $id ?>"><button class="button button--small button--outline" type="submit" data-i18n="sendReminder">Send reminder</button></form><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if (!$dayAppointments): ?><span class="dashboard-empty" data-i18n="noDashboardBookings">No appointments found for this period.</span><?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php dashboard_page_end(); ?>
