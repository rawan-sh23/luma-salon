<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';

if (PHP_SAPI !== 'cli') {
    dashboard_require_access();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('A valid dashboard request is required.');
    }
}

try {
    $pdo = get_db();
    dashboard_reminder_table($pdo);
    $columns = db_table_columns($pdo, 'appointments');
    $idColumn = db_pick_column($columns, ['id', 'appointment_id']);
    $dateColumn = db_pick_column($columns, ['appointment_date', 'booking_date', 'date']);
    $timeColumn = db_pick_column($columns, ['appointment_time', 'booking_time', 'time']);
    if (!$idColumn || !$dateColumn || !$timeColumn || !in_array('salon_id', $columns, true)) {
        throw new RuntimeException('The appointments table is missing reminder fields.');
    }

    if (PHP_SAPI === 'cli') {
        $statusColumn = db_pick_column($columns, ['status', 'booking_status']);
        $sql = 'SELECT * FROM appointments WHERE TIMESTAMP(`' . $dateColumn . '`, `' . $timeColumn . '`)
                BETWEEN DATE_ADD(NOW(), INTERVAL 1439 MINUTE) AND DATE_ADD(NOW(), INTERVAL 1441 MINUTE)';
        if ($statusColumn) {
            $sql .= " AND LOWER(`" . $statusColumn . "`) IN ('pending', 'confirmed')";
        }
        $statement = $pdo->query($sql);
        $appointments = $statement->fetchAll();
    } else {
        $context = dashboard_context();
        $appointmentId = filter_var($_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT);
        if ($context['error'] !== '' || !$appointmentId) {
            http_response_code(400);
            exit('Salon or appointment is unavailable.');
        }
        $statement = $pdo->prepare(
            'SELECT * FROM appointments WHERE `' . $idColumn . '` = :appointment_id AND salon_id = :salon_id LIMIT 1'
        );
        $statement->execute(['appointment_id' => $appointmentId, 'salon_id' => $context['salon_id']]);
        $appointment = $statement->fetch();
        if (!$appointment) {
            http_response_code(404);
            exit('Appointment not found.');
        }
        $appointments = [$appointment];
    }

    $loggedCount = 0;
    foreach ($appointments as $appointment) {
        $appointmentId = (int) $appointment[$idColumn];
        $appointmentSalonId = (int) salon_value($appointment, ['salon_id'], 0);
        $appointmentDate = substr((string) $appointment[$dateColumn], 0, 10);
        $reminderType = PHP_SAPI === 'cli' ? 'automatic' : 'manual';
        if ($reminderType === 'manual') {
            $statusColumn = db_pick_column($columns, ['status', 'booking_status']);
            $appointmentStatus = strtolower((string) salon_value($appointment, ['status', 'booking_status'], ''));
            $appointmentDateTime = new DateTimeImmutable($appointmentDate . ' ' . (string) $appointment[$timeColumn]);
            if (($statusColumn && !in_array($appointmentStatus, ['pending', 'confirmed'], true))
                || $appointmentDateTime <= new DateTimeImmutable()) {
                http_response_code(422);
                exit('Only future pending or confirmed appointments can be reminded.');
            }
        }
        $log = $pdo->prepare(
            'INSERT IGNORE INTO appointment_reminder_logs
                (salon_id, appointment_id, reminder_type, reminder_date)
             VALUES (:salon_id, :appointment_id, :reminder_type, :reminder_date)'
        );
        $log->execute([
            'salon_id' => $appointmentSalonId,
            'appointment_id' => $appointmentId,
            'reminder_type' => $reminderType,
            'reminder_date' => $reminderType === 'automatic' ? $appointmentDate : date('Y-m-d'),
        ]);
        if ($log->rowCount() === 0) {
            continue;
        }
        $loggedCount++;
        error_log('Salon reminder recorded for appointment ' . $appointmentId . '.');
    }

    if (PHP_SAPI === 'cli') {
        echo $loggedCount . " reminder(s) logged.\n";
        exit(0);
    }
    dashboard_flash('success', $loggedCount > 0 ? 'Reminder recorded in the application log.' : 'A reminder was already logged today.');
    header('Location: ../dashboard/appointments.php');
} catch (PDOException | RuntimeException $exception) {
    error_log('Appointment reminder error: ' . $exception->getMessage());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Reminder task failed. Check the application error log.\n");
        exit(1);
    }
    http_response_code(503);
    exit('The reminder could not be recorded.');
}
