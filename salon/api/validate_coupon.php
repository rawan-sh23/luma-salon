<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['errorKey' => 'methodNotAllowed']);
    exit;
}
if (!verify_csrf_token($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    http_response_code(403);
    echo json_encode(['errorKey' => 'sessionExpired']);
    exit;
}

$salonId = filter_input(INPUT_POST, 'salon_id', FILTER_VALIDATE_INT);
$serviceId = filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT);
$packageId = filter_input(INPUT_POST, 'package_id', FILTER_VALIDATE_INT) ?: 0;
$code = trim((string) ($_POST['coupon_code'] ?? ''));
if (!$salonId || !$serviceId || $code === '') {
    http_response_code(422);
    echo json_encode(['errorKey' => 'enterCoupon']);
    exit;
}

try {
    $serviceStatement = get_db()->prepare(
        'SELECT * FROM services WHERE id = :service_id AND salon_id = :salon_id LIMIT 1'
    );
    $serviceStatement->execute(['service_id' => $serviceId, 'salon_id' => $salonId]);
    $service = $serviceStatement->fetch();
    if (!$service) {
        http_response_code(404);
        echo json_encode(['errorKey' => 'serviceNotFound']);
        exit;
    }

    $package = $packageId > 0 ? load_salon_package(get_db(), $salonId, $packageId) : null;
    if ($packageId > 0 && (!$package || !in_array((int) $serviceId, $package['service_ids'], true))) {
        http_response_code(422);
        echo json_encode(['errorKey' => 'packageUnavailable']);
        exit;
    }
    $price = $package ? $package['price'] : (float) salon_value($service, ['price', 'cost', 'service_price'], 0);
    $coupon = find_valid_coupon(get_db(), $code, $salonId, $price);
    if (!$coupon) {
        http_response_code(422);
        echo json_encode(['errorKey' => 'couponInvalid']);
        exit;
    }

    echo json_encode(['valid' => true, 'coupon' => $coupon], JSON_THROW_ON_ERROR);
} catch (PDOException $exception) {
    error_log('Coupon validation database error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['errorKey' => 'couponUnavailable']);
}
