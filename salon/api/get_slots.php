<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['errorKey' => 'methodNotAllowed']);
    exit;
}

$salonId = filter_input(INPUT_GET, 'salon_id', FILTER_VALIDATE_INT);
$serviceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT);
$staffId = filter_input(INPUT_GET, 'staff_id', FILTER_VALIDATE_INT);
$packageId = filter_input(INPUT_GET, 'package_id', FILTER_VALIDATE_INT) ?: 0;
$excludeAppointmentId = filter_input(INPUT_GET, 'exclude_appointment_id', FILTER_VALIDATE_INT);
$date = trim((string) ($_GET['date'] ?? ''));
if (!$salonId || !$serviceId || !valid_booking_date($date)) {
    http_response_code(400);
    echo json_encode(['errorKey' => 'invalidSlotRequest']);
    exit;
}
if (isset($_GET['staff_id']) && $_GET['staff_id'] !== '' && $staffId === false) {
    http_response_code(400);
    echo json_encode(['errorKey' => 'invalidStaff']);
    exit;
}
if (isset($_GET['exclude_appointment_id']) && $_GET['exclude_appointment_id'] !== '') {
    if (!is_logged_in() || !$excludeAppointmentId) {
        http_response_code(401);
        echo json_encode(['errorKey' => 'signInToReschedule']);
        exit;
    }
    try {
        $ownedAppointment = get_db()->prepare(
            "SELECT 1 FROM appointments
             WHERE id = :id AND user_id = :user_id AND appointment_date >= CURDATE()
               AND LOWER(status) IN ('pending', 'confirmed')"
        );
        $ownedAppointment->execute([
            'id' => $excludeAppointmentId,
            'user_id' => current_user_id(),
        ]);
        if (!$ownedAppointment->fetchColumn()) {
            http_response_code(403);
            echo json_encode(['errorKey' => 'appointmentUnavailable']);
            exit;
        }
    } catch (PDOException $exception) {
        error_log('Reschedule slot authorization error: ' . $exception->getMessage());
        http_response_code(503);
        echo json_encode(['errorKey' => 'availabilityError']);
        exit;
    }
}

try {
    $packageDetails = $packageId > 0 ? load_salon_package(get_db(), $salonId, $packageId) : null;
    if ($packageId > 0 && (!$packageDetails || !in_array((int) $serviceId, $packageDetails['service_ids'], true))) {
        http_response_code(400);
        echo json_encode(['errorKey' => 'packageUnavailable']);
        exit;
    }
    $slots = get_available_slots(
        get_db(),
        $salonId,
        $serviceId,
        $date,
        $staffId ?: null,
        $excludeAppointmentId ?: null,
        $packageDetails['duration'] ?? null
    );
    echo json_encode(['slots' => $slots], JSON_THROW_ON_ERROR);
} catch (PDOException $exception) {
    error_log('Slot lookup database error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['errorKey' => 'availabilityError']);
} catch (RuntimeException $exception) {
    error_log('Slot lookup error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['errorKey' => 'availabilityError']);
}
