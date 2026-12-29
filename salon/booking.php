<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/booking_helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Book an appointment — Luma';
$activePage = 'salons';
$salonId = filter_input(INPUT_GET, 'salon_id', FILTER_VALIDATE_INT);
$serviceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT);
$requestedStaffId = filter_input(INPUT_GET, 'staff_id', FILTER_VALIDATE_INT);
$packageId = filter_input(INPUT_GET, 'package_id', FILTER_VALIDATE_INT) ?: 0;
$rescheduleId = filter_input(INPUT_GET, 'reschedule', FILTER_VALIDATE_INT) ?: 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rescheduleId = filter_var($_POST['reschedule_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $packageId = filter_var($_POST['package_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
}
$errorMessage = '';
$databaseError = false;
$salon = null;
$services = [];
$staffMembers = [];
$selectedService = null;
$packageDetails = null;
$packageDuration = 0;
$loyaltyBalance = 0;
$bookingId = filter_input(INPUT_GET, 'success', FILTER_VALIDATE_INT) ?: 0;
$clientName = trim((string) ($_POST['client_name'] ?? current_user()['name'] ?? ''));
$clientPhone = trim((string) ($_POST['client_phone'] ?? current_user()['phone'] ?? ''));
$bookingNotes = trim((string) ($_POST['notes'] ?? ''));
$couponCode = trim((string) ($_POST['coupon_code'] ?? ''));
$redeemPointsInput = (int) ($_POST['redeem_points'] ?? 0);
$selectedDate = (string) ($_POST['appointment_date'] ?? '');
$selectedTime = (string) ($_POST['appointment_time'] ?? '');
$selectedStaff = (string) ($_POST['staff_id'] ?? ($requestedStaffId ?: 'any'));
$resolvedStaffId = (int) ($_POST['resolved_staff_id'] ?? 0);

if (isset($_GET['reschedule']) && !is_logged_in()) {
    header('Location: login.php');
    exit;
}

if ($rescheduleId > 0 && is_logged_in()) {
    try {
        $rescheduleStatement = get_db()->prepare(
            "SELECT * FROM appointments
             WHERE id = :id AND user_id = :user_id AND appointment_date >= CURDATE()
               AND LOWER(status) IN ('pending', 'confirmed') LIMIT 1"
        );
        $rescheduleStatement->execute(['id' => $rescheduleId, 'user_id' => current_user_id()]);
        $rescheduleAppointment = $rescheduleStatement->fetch();
        if ($rescheduleAppointment) {
            $salonId = (int) salon_value($rescheduleAppointment, ['salon_id'], $salonId ?: 0);
            $serviceId = (int) salon_value($rescheduleAppointment, ['service_id'], $serviceId ?: 0);
            $requestedStaffId = (int) salon_value($rescheduleAppointment, ['staff_id'], 0);
            $selectedStaff = $requestedStaffId ?: 'any';
        } else {
            $errorMessage = 'This appointment is not available for rescheduling.';
        }
    } catch (PDOException $exception) {
        error_log('Appointment reschedule lookup error: ' . $exception->getMessage());
        $databaseError = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Your session expired. Refresh the page and try again.';
    } else {
        $salonId = filter_var($_POST['salon_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $postedStaff = (string) ($_POST['staff_id'] ?? 'any');
        $requestedStaffId = $postedStaff === 'any'
            ? ((int) ($_POST['resolved_staff_id'] ?? 0) ?: null)
            : (filter_var($postedStaff, FILTER_VALIDATE_INT) ?: null);
        $selectedDate = trim((string) ($_POST['appointment_date'] ?? ''));
        $selectedTime = trim((string) ($_POST['appointment_time'] ?? ''));
        $clientName = trim((string) ($_POST['client_name'] ?? ''));
        $clientPhone = trim((string) ($_POST['client_phone'] ?? ''));
        $bookingNotes = trim((string) ($_POST['notes'] ?? ''));
        $couponCode = trim((string) ($_POST['coupon_code'] ?? ''));

        if (!$salonId || !$serviceId || !valid_booking_date($selectedDate)
            || !preg_match('/^\d{2}:\d{2}$/', $selectedTime)
            || $clientName === '' || strlen($clientName) > 160
            || !preg_match('/^[0-9+().\-\s]{6,30}$/', $clientPhone)
            || strlen($bookingNotes) > 1500) {
            $errorMessage = 'Check your service, date, time, name, and phone number.';
        } else {
            $pdo = null;
            try {
                $pdo = get_db();
                $pdo->beginTransaction();
                $salonLock = $pdo->prepare('SELECT id FROM salons WHERE id = :salon_id FOR UPDATE');
                $salonLock->execute(['salon_id' => $salonId]);
                if (!$salonLock->fetchColumn()) {
                    throw new RuntimeException('This salon is not available for booking.');
                }
                if ($rescheduleId > 0) {
                    if (current_user_id() === null) {
                        throw new RuntimeException('Sign in before rescheduling an appointment.');
                    }
                    $rescheduleLock = $pdo->prepare(
                        "SELECT * FROM appointments
                         WHERE id = :id AND user_id = :user_id AND salon_id = :salon_id
                           AND appointment_date >= CURDATE()
                           AND LOWER(status) IN ('pending', 'confirmed') FOR UPDATE"
                    );
                    $rescheduleLock->execute([
                        'id' => $rescheduleId,
                        'user_id' => current_user_id(),
                        'salon_id' => $salonId,
                    ]);
                    if (!$rescheduleLock->fetch()) {
                        throw new RuntimeException('This appointment is not available for rescheduling.');
                    }
                }

                $serviceStatement = $pdo->prepare(
                    'SELECT * FROM services WHERE id = :service_id AND salon_id = :salon_id LIMIT 1'
                );
                $serviceStatement->execute(['service_id' => $serviceId, 'salon_id' => $salonId]);
                $service = $serviceStatement->fetch();
                if (!$service) {
                    throw new RuntimeException('This service is not available at the selected salon.');
                }

                $packageDetails = $packageId > 0 ? load_salon_package($pdo, $salonId, $packageId) : null;
                if ($packageId > 0 && (!$packageDetails || !in_array($serviceId, $packageDetails['service_ids'], true))) {
                    throw new RuntimeException('This package is not available at the selected salon.');
                }
                $bookingDuration = $packageDetails ? $packageDetails['duration'] : service_duration_minutes($service);
                $slots = get_available_slots(
                    $pdo,
                    $salonId,
                    $serviceId,
                    $selectedDate,
                    $requestedStaffId,
                    $rescheduleId ?: null,
                    $bookingDuration
                );
                $slot = null;
                foreach ($slots as $availableSlot) {
                    if ($availableSlot['time'] === $selectedTime) {
                        $slot = $availableSlot;
                        break;
                    }
                }
                if (!$slot) {
                    throw new RuntimeException('That time was just booked or is no longer available. Choose another time.');
                }

                $basePrice = $packageDetails
                    ? $packageDetails['price']
                    : (float) salon_value($service, ['price', 'cost', 'service_price'], 0);
                $coupon = null;
                if ($couponCode !== '') {
                    $couponColumns = db_table_columns($pdo, 'coupons');
                    $couponCodeColumn = db_pick_column($couponColumns, ['code', 'coupon_code']);
                    if ($couponCodeColumn) {
                        $couponLock = $pdo->prepare(
                            'SELECT 1 FROM coupons WHERE UPPER(`' . $couponCodeColumn . '`) = :code FOR UPDATE'
                        );
                        $couponLock->execute(['code' => strtoupper($couponCode)]);
                    }
                    $coupon = find_valid_coupon($pdo, $couponCode, $salonId, $basePrice);
                    if (!$coupon) {
                        throw new RuntimeException('This coupon is not valid for the selected booking.');
                    }
                }
                $pointsUsed = filter_var($_POST['redeem_points'] ?? 0, FILTER_VALIDATE_INT);
                if ($pointsUsed === false || $pointsUsed < 0) {
                    throw new RuntimeException('Enter a valid loyalty points amount.');
                }
                $pointsDiscount = 0.0;
                if ($pointsUsed > 0) {
                    if (current_user_id() === null || $rescheduleId > 0 || $pointsUsed % 10 !== 0) {
                        throw new RuntimeException('Redeem points in multiples of 10 on a new signed-in booking.');
                    }
                    $loyaltyColumns = db_table_columns($pdo, 'loyalty_points');
                    $loyaltyUserColumn = db_pick_column($loyaltyColumns, ['user_id', 'client_id']);
                    $loyaltyPointsColumn = db_pick_column($loyaltyColumns, ['points', 'point_amount']);
                    if (!$loyaltyUserColumn || !$loyaltyPointsColumn) {
                        throw new RuntimeException('The loyalty points table is not ready for redemption.');
                    }
                    $balanceQuery = $pdo->prepare(
                        'SELECT `' . $loyaltyPointsColumn . '` FROM loyalty_points WHERE `' . $loyaltyUserColumn . '` = :user_id FOR UPDATE'
                    );
                    $balanceQuery->execute(['user_id' => current_user_id()]);
                    $currentBalance = array_sum(array_map('intval', $balanceQuery->fetchAll(PDO::FETCH_COLUMN)));
                    $availableForDiscount = max(0, (float) ($coupon['total'] ?? $basePrice));
                    $maximumRedeemable = min($currentBalance, (int) floor($availableForDiscount * 10));
                    if ($pointsUsed > $maximumRedeemable) {
                        throw new RuntimeException('You do not have enough points for that discount.');
                    }
                    $pointsDiscount = $pointsUsed / 10;
                }
                $finalPrice = max(0, (float) ($coupon['total'] ?? $basePrice) - $pointsDiscount);

                $appointmentColumns = db_table_columns($pdo, 'appointments');
                $appointmentValues = [];
                $required = [];
                $fieldValues = [
                    [['salon_id'], $salonId, true],
                    [['service_id'], $serviceId, true],
                    [['appointment_date', 'booking_date'], $selectedDate, true],
                    [['appointment_time', 'booking_time', 'time'], $selectedTime . ':00', true],
                    [['staff_id'], $slot['staff_id'], false],
                    [['user_id', 'client_id'], current_user_id(), current_user_id() !== null],
                    [['client_name', 'customer_name', 'guest_name'], $clientName, false],
                    [['client_phone', 'customer_phone', 'guest_phone'], $clientPhone, false],
                    [['notes', 'note'], $bookingNotes, false],
                    [['status', 'booking_status'], 'pending', true],
                    [['price', 'total_price', 'amount'], $finalPrice, false],
                    [['duration_minutes', 'duration'], $bookingDuration, false],
                    [['package_id'], $packageId > 0 ? $packageId : null, false],
                    [['coupon_code', 'discount_code'], $coupon['code'] ?? null, false],
                    [['created_at'], date('Y-m-d H:i:s'), false],
                ];
                if ($packageDetails) {
                    $packageName = (string) salon_value($packageDetails['package'], ['name', 'package_name'], 'Package');
                    $serviceNames = array_map(
                        static fn (array $packageService): string => (string) salon_value($packageService, ['name', 'service_name'], 'Service'),
                        $packageDetails['services']
                    );
                    $packageNote = 'Package: ' . $packageName . ' (' . implode(', ', $serviceNames) . ')';
                    $bookingNotes = trim($packageNote . ($bookingNotes !== '' ? "\n" . $bookingNotes : ''));
                    foreach ($fieldValues as &$fieldValue) {
                        if ($fieldValue[0] === ['notes', 'note']) {
                            $fieldValue[1] = $bookingNotes;
                        }
                    }
                    unset($fieldValue);
                }
                foreach ($fieldValues as [$candidates, $value, $isRequired]) {
                    $column = db_pick_column($appointmentColumns, $candidates);
                    if ($column !== null) {
                        $appointmentValues[$column] = $value;
                        if ($isRequired) {
                            $required[] = $column;
                        }
                    } elseif ($isRequired) {
                        throw new RuntimeException('The appointments table is missing required booking fields.');
                    }
                }
                $userReferenceColumn = db_pick_column($appointmentColumns, ['user_id', 'client_id']);
                $guestNameColumn = db_pick_column($appointmentColumns, ['client_name', 'customer_name', 'guest_name']);
                $guestPhoneColumn = db_pick_column($appointmentColumns, ['client_phone', 'customer_phone', 'guest_phone']);
                if (current_user_id() === null
                    && ((!$guestNameColumn || !$guestPhoneColumn)
                        || ($userReferenceColumn && !db_column_is_nullable($pdo, 'appointments', $userReferenceColumn)))) {
                    throw new RuntimeException('Sign in before booking so your contact details can be saved.');
                }

                if ($rescheduleId > 0) {
                    $appointmentIdColumn = db_pick_column($appointmentColumns, ['id', 'appointment_id']);
                    $userReferenceColumn = db_pick_column($appointmentColumns, ['user_id', 'client_id']);
                    if (!$appointmentIdColumn || !$userReferenceColumn) {
                        throw new RuntimeException('The appointments table cannot securely reschedule this booking.');
                    }
                    unset($appointmentValues['created_at']);
                    db_update_record($pdo, 'appointments', $appointmentValues, [
                        $appointmentIdColumn => $rescheduleId,
                        $userReferenceColumn => current_user_id(),
                    ]);
                    $bookingId = $rescheduleId;
                } else {
                    $bookingId = (int) db_insert_record($pdo, 'appointments', $appointmentValues, $required);
                }
                if ($pointsUsed > 0) {
                    $loyaltyValues = [
                        $loyaltyUserColumn => current_user_id(),
                        $loyaltyPointsColumn => -$pointsUsed,
                    ];
                    if (in_array('appointment_id', $loyaltyColumns, true)) {
                        $loyaltyValues['appointment_id'] = $bookingId;
                    }
                    if (in_array('created_at', $loyaltyColumns, true)) {
                        $loyaltyValues['created_at'] = date('Y-m-d H:i:s');
                    }
                    if (in_array('description', $loyaltyColumns, true)) {
                        $loyaltyValues['description'] = 'Points redeemed for booking';
                    }
                    db_insert_record($pdo, 'loyalty_points', $loyaltyValues, [$loyaltyUserColumn, $loyaltyPointsColumn]);
                }
                if ($coupon) {
                    $usedColumn = db_pick_column($couponColumns, ['used_count', 'usage_count', 'times_used']);
                    $couponColumn = db_pick_column($couponColumns, ['code', 'coupon_code']);
                    if ($usedColumn && $couponColumn) {
                        $updateCoupon = $pdo->prepare(
                            'UPDATE coupons SET `' . $usedColumn . '` = COALESCE(`' . $usedColumn . '`, 0) + 1
                             WHERE UPPER(`' . $couponColumn . '`) = :code'
                        );
                        $updateCoupon->execute(['code' => strtoupper($couponCode)]);
                    }
                }
                $pdo->commit();
                header('Location: booking.php?salon_id=' . $salonId . '&success=' . $bookingId);
                exit;
            } catch (PDOException $exception) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Appointment booking database error: ' . $exception->getMessage());
                $errorMessage = 'We could not confirm this appointment right now. Please try again.';
            } catch (RuntimeException $exception) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errorMessage = $exception->getMessage();
            }
        }
    }
}

try {
    if (!$databaseError && $salonId) {
        $pdo = get_db();
        $salonStatement = $pdo->prepare('SELECT * FROM salons WHERE id = :salon_id LIMIT 1');
        $salonStatement->execute(['salon_id' => $salonId]);
        $salon = $salonStatement->fetch() ?: null;
        if ($salon) {
            $serviceStatement = $pdo->prepare('SELECT * FROM services WHERE salon_id = :salon_id ORDER BY id');
            $serviceStatement->execute(['salon_id' => $salonId]);
            $services = $serviceStatement->fetchAll();
            $staffStatement = $pdo->prepare('SELECT * FROM staff WHERE salon_id = :salon_id ORDER BY id');
            $staffStatement->execute(['salon_id' => $salonId]);
            $staffMembers = $staffStatement->fetchAll();
            foreach ($services as $service) {
                if ((int) salon_value($service, ['id', 'service_id'], 0) === (int) $serviceId) {
                    $selectedService = $service;
                    break;
                }
            }
            if (!$selectedService && $services) {
                $selectedService = $services[0];
                $serviceId = (int) salon_value($selectedService, ['id', 'service_id'], 0);
            }
            if ($packageId > 0) {
                $packageDetails = load_salon_package($pdo, (int) $salonId, $packageId);
                if ($packageDetails) {
                    $selectedService = $packageDetails['services'][0];
                    $serviceId = (int) salon_value($selectedService, ['id', 'service_id'], 0);
                    $packageDuration = $packageDetails['duration'];
                } else {
                    $errorMessage = 'This package is not available at the selected salon.';
                }
            }
        }
    }
} catch (PDOException $exception) {
    error_log('Booking page data error: ' . $exception->getMessage());
    $databaseError = true;
}

$salonName = $salon ? salon_name($salon) : '';
$salonNameAttributes = $salon ? localized_text_attributes($salon, ['name', 'salon_name', 'title'], $salonName) : '';
$salonPhone = $salon ? (string) salon_value($salon, ['phone', 'phone_number', 'contact_phone']) : '';
$servicePrice = $packageDetails ? $packageDetails['price'] : ($selectedService ? (float) salon_value($selectedService, ['price', 'cost', 'service_price'], 0) : 0);
$serviceDuration = $packageDetails ? $packageDetails['duration'] : ($selectedService ? service_duration_minutes($selectedService) : 0);
if (is_logged_in()) {
    try {
        $loyaltyColumns = db_table_columns(get_db(), 'loyalty_points');
        $loyaltyUserColumn = db_pick_column($loyaltyColumns, ['user_id', 'client_id']);
        $loyaltyPointsColumn = db_pick_column($loyaltyColumns, ['points', 'point_amount']);
        if ($loyaltyUserColumn && $loyaltyPointsColumn) {
            $pointsQuery = get_db()->prepare(
                'SELECT COALESCE(SUM(`' . $loyaltyPointsColumn . '`), 0) FROM loyalty_points WHERE `' . $loyaltyUserColumn . '` = :user_id'
            );
            $pointsQuery->execute(['user_id' => current_user_id()]);
            $loyaltyBalance = max(0, (int) $pointsQuery->fetchColumn());
        }
    } catch (PDOException $exception) {
        error_log('Booking loyalty balance lookup error: ' . $exception->getMessage());
    }
}
$errorKey = match ($errorMessage) {
    'Your session expired. Refresh the page and try again.' => 'sessionExpired',
    'Check your service, date, time, name, and phone number.' => 'bookingFieldsInvalid',
    'This salon is not available for booking.' => 'salonUnavailable',
    'This service is not available at the selected salon.' => 'serviceUnavailable',
    'That time was just booked or is no longer available. Choose another time.' => 'slotNoLongerAvailable',
    'This coupon is not valid for the selected booking.' => 'couponInvalid',
    'Sign in before booking so your contact details can be saved.' => 'signInToBook',
    'Sign in before rescheduling an appointment.' => 'signInToReschedule',
    'This appointment is not available for rescheduling.' => 'appointmentUnavailable',
    default => $errorMessage !== '' ? 'bookingUnavailable' : '',
};
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
require __DIR__ . '/includes/header.php';
?>
<section class="section booking-section">
    <div class="container">
        <div class="section-heading reveal is-visible">
            <div><p class="eyebrow" data-i18n="bookYourMoment">BOOK YOUR MOMENT</p><h1 data-i18n="instantBooking">A little time, just for you.</h1></div>
        </div>
        <?php if ($databaseError): ?>
            <p class="error-state" role="alert" data-i18n="databaseUnavailable">Booking is temporarily unavailable.</p>
        <?php elseif (!$salon && $errorMessage !== ''): ?>
            <p class="error-state" role="alert" data-i18n="<?= e($errorKey) ?>"><?= e($errorMessage) ?></p>
            <a class="button button--plum" href="my-bookings.php" data-i18n="viewMyBookings">View my bookings</a>
        <?php elseif (!$salon): ?>
            <p class="error-state" role="alert" data-i18n="selectSalonFirst">Choose a salon to start your booking.</p><a class="button button--plum" href="salons.php" data-i18n="exploreSalons">Explore salons</a>
        <?php elseif ($bookingId > 0): ?>
            <?php
            $whatsAppNumber = preg_replace('/\D+/', '', $salonPhone);
            $confirmationMessage = 'Hello, I just booked ' . $salonName . ' (booking #' . $bookingId . ').';
            $whatsAppUrl = $whatsAppNumber !== ''
                ? 'https://wa.me/' . $whatsAppNumber . '?text=' . rawurlencode($confirmationMessage)
                : '';
            ?>
            <div class="booking-success reveal is-visible" role="status">
                <span class="booking-success__icon" aria-hidden="true">✓</span>
                <p class="eyebrow" data-i18n="youAreBooked">YOU’RE BOOKED</p>
                <h2 data-i18n="bookingReceived">Your appointment request is on its way.</h2>
                <p><span data-i18n="bookingReference">Booking reference</span> #<?= e($bookingId) ?> · <span <?= $salonNameAttributes ?>><?= e($salonName) ?></span></p>
                <?php if ($whatsAppUrl !== ''): ?><a class="button button--plum" href="<?= e($whatsAppUrl) ?>" target="_blank" rel="noopener noreferrer" data-i18n="notifyOnWhatsApp">Notify the salon on WhatsApp</a><?php endif; ?>
                <a class="text-link" href="my-bookings.php" data-i18n="viewMyBookings">View my bookings</a>
            </div>
        <?php else: ?>
            <div class="booking-layout">
                <form class="booking-form reveal is-visible" action="booking.php?salon_id=<?= (int) $salonId ?>" method="post" data-booking-form>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="salon_id" value="<?= (int) $salonId ?>">
                    <input type="hidden" name="package_id" value="<?= (int) $packageId ?>" data-booking-package>
                    <input type="hidden" name="reschedule_id" value="<?= (int) $rescheduleId ?>" data-reschedule-id>
                    <input type="hidden" name="resolved_staff_id" value="<?= e($resolvedStaffId) ?>" data-resolved-staff>
                    <?php if ($errorMessage !== ''): ?><p class="form-message form-message--error" role="alert" data-i18n="<?= e($errorKey) ?>"><?= e($errorMessage) ?></p><?php endif; ?>
                    <section class="booking-step">
                        <div class="booking-step__heading"><span>01</span><div><h2 data-i18n="chooseService">Choose a service</h2><p <?= $salonNameAttributes ?>><?= e($salonName) ?></p></div></div>
                        <label class="form-field"><span data-i18n="service">Service</span>
                            <?php if ($packageDetails): ?><input type="hidden" name="service_id" value="<?= (int) salon_value($selectedService, ['id', 'service_id'], 0) ?>"><?php endif; ?>
                            <select <?= $packageDetails ? 'disabled' : '' ?> <?= $packageDetails ? '' : 'name="service_id"' ?> required data-booking-service>
                                <option value="" data-i18n="selectService" <?= !$selectedService ? 'selected' : '' ?>>Select a service</option>
                                <?php foreach ($services as $service):
                                    $id = (int) salon_value($service, ['id', 'service_id'], 0);
                                    $isPackageService = $packageDetails && $id === (int) salon_value($selectedService, ['id', 'service_id'], 0);
                                    if ($packageDetails && !$isPackageService) {
                                        continue;
                                    }
                                    $price = $packageDetails ? $packageDetails['price'] : (float) salon_value($service, ['price', 'cost', 'service_price'], 0);
                                    $duration = $packageDetails ? $packageDetails['duration'] : service_duration_minutes($service);
                                    $optionRecord = $packageDetails ? $packageDetails['package'] : $service;
                                    $optionName = $packageDetails
                                        ? (string) salon_value($optionRecord, ['name', 'package_name'], 'Package')
                                        : (string) salon_value($optionRecord, ['name', 'service_name'], 'Service');
                                    $optionNameEn = (string) salon_value($optionRecord, ['name_en', 'package_name_en', 'service_name_en', 'name', 'package_name', 'service_name'], $optionName);
                                    $optionNameAr = (string) salon_value($optionRecord, ['name_ar', 'package_name_ar', 'service_name_ar', 'name_en', 'package_name_en', 'service_name_en', 'name', 'package_name', 'service_name'], $optionName);
                                    $optionTextEn = $optionNameEn . ' — ' . format_price($price) . ' · ' . $duration . ' min';
                                    $optionTextAr = $optionNameAr . ' — ' . format_price($price) . ' · ' . $duration . ' دقيقة';
                                ?>
                                    <option value="<?= $id ?>" data-price="<?= e($price) ?>" data-duration="<?= $duration ?>" data-name="<?= e($optionNameEn) ?>" data-name-en="<?= e($optionNameEn) ?>" data-name-ar="<?= e($optionNameAr) ?>" data-i18n-en="<?= e($optionTextEn) ?>" data-i18n-ar="<?= e($optionTextAr) ?>" <?= (int) $serviceId === $id ? 'selected' : '' ?>>
                                        <?= e($optionTextEn) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php if ($packageDetails): ?>
                            <p class="booking-package-note"><strong data-i18n="packages">Package</strong> · <?php foreach ($packageDetails['services'] as $index => $packageService): ?><?= $index ? ' + ' : '' ?><span <?= localized_text_attributes($packageService, ['name', 'service_name'], (string) salon_value($packageService, ['name', 'service_name'], 'Service')) ?>><?= e(salon_value($packageService, ['name', 'service_name'], 'Service')) ?></span><?php endforeach; ?></p>
                        <?php endif; ?>
                    </section>
                    <section class="booking-step">
                        <div class="booking-step__heading"><span>02</span><div><h2 data-i18n="choosePro">Choose your pro</h2><p data-i18n="proOptional">Optional — we can find the best fit.</p></div></div>
                        <label class="form-field"><span data-i18n="staffMember">Beauty professional</span>
                            <select name="staff_id" data-booking-staff>
                                <option value="any" data-i18n="anyAvailable">Any available</option>
                                <?php foreach ($staffMembers as $member):
                                    $id = (int) salon_value($member, ['id', 'staff_id'], 0);
                                ?>
                                    <option value="<?= $id ?>" <?= (string) $requestedStaffId === (string) $id || $selectedStaff === (string) $id ? 'selected' : '' ?>><?= e(salon_value($member, ['name', 'full_name'], 'Beauty professional')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </section>
                    <section class="booking-step">
                        <div class="booking-step__heading"><span>03</span><div><h2 data-i18n="chooseDate">Choose a date</h2><p data-i18n="futureDatesOnly">Only future dates are available.</p></div></div>
                        <label class="form-field"><span data-i18n="appointmentDate">Appointment date</span><input type="date" name="appointment_date" min="<?= e($today) ?>" value="<?= e($selectedDate) ?>" required data-booking-date></label>
                        <label class="form-field"><span data-i18n="availableTimes">Available times</span>
                            <select name="appointment_time" required disabled data-booking-time data-selected-time="<?= e($selectedTime) ?>">
                                <option value="" data-i18n="chooseDateForTimes">Choose a date to see times</option>
                            </select>
                        </label>
                        <div class="loading-state" data-slots-loading hidden><span class="spinner" aria-hidden="true"></span><span data-i18n="loadingTimes">Finding available times…</span><span class="slot-skeleton" aria-hidden="true"><i></i><i></i><i></i></span></div>
                        <p class="form-message" data-slots-message role="status" hidden></p>
                    </section>
                    <section class="booking-step">
                        <div class="booking-step__heading"><span>04</span><div><h2 data-i18n="yourDetails">Your details</h2><p data-i18n="confirmContact">So the salon can confirm your visit.</p></div></div>
                        <label class="form-field"><span data-i18n="fullName">Full name</span><input name="client_name" type="text" autocomplete="name" maxlength="160" required value="<?= e($clientName) ?>"></label>
                        <label class="form-field"><span data-i18n="phoneNumber">Phone number</span><input name="client_phone" type="tel" autocomplete="tel" maxlength="30" required value="<?= e($clientPhone) ?>"></label>
                        <label class="form-field"><span data-i18n="notes">Notes for the salon</span><textarea name="notes" rows="3" maxlength="1500"><?= e($bookingNotes) ?></textarea></label>
                    </section>
                    <section class="booking-step">
                        <div class="booking-step__heading"><span>05</span><div><h2 data-i18n="couponCode">A little treat</h2><p data-i18n="couponIntro">Have a coupon code? Add it here.</p></div></div>
                        <div class="coupon-entry">
                            <input type="text" name="coupon_code" maxlength="80" placeholder="Enter coupon code" data-i18n-placeholder="couponPlaceholder" data-coupon-input>
                            <button class="button button--outline" type="button" data-coupon-apply data-i18n="applyCoupon">Apply</button>
                        </div>
                        <p class="form-message" data-coupon-message role="status" hidden></p>
                    </section>
                    <?php if (is_logged_in() && $loyaltyBalance > 0 && $rescheduleId === 0): ?>
                    <section class="booking-step">
                        <div class="booking-step__heading"><span>06</span><div><h2 data-i18n="redeemPoints">Redeem loyalty points</h2><p><span data-i18n="pointsAvailable">Points available</span>: <?= e(number_format($loyaltyBalance)) ?> · <span data-i18n="redeemPointsHint">Redeem points in multiples of 10. Every 10 points equals 1 EGP.</span></p></div></div>
                        <label class="form-field"><span data-i18n="redeemPoints">Redeem loyalty points</span><input type="number" name="redeem_points" min="0" max="<?= min($loyaltyBalance, (int) floor($servicePrice * 10)) ?>" step="10" value="<?= max(0, $redeemPointsInput - ($redeemPointsInput % 10)) ?>" data-points-input></label>
                    </section>
                    <?php endif; ?>
                    <button class="button button--plum booking-submit" type="submit" data-i18n="confirmBooking">Confirm booking</button>
                </form>
                <aside class="booking-summary reveal is-visible">
                    <p class="eyebrow" data-i18n="yourAppointment">YOUR APPOINTMENT</p><h2 <?= $salonNameAttributes ?>><?= e($salonName) ?></h2>
                    <div class="summary-row"><span data-i18n="service">Service</span><strong data-summary-service><?= e($selectedService ? salon_value($selectedService, ['name', 'service_name'], '') : '—') ?></strong></div>
                    <div class="summary-row"><span data-i18n="staffMember">Beauty professional</span><strong data-summary-staff data-i18n="anyAvailable">Any available</strong></div>
                    <div class="summary-row"><span data-i18n="appointmentDate">Date</span><strong data-summary-date>—</strong></div>
                    <div class="summary-row"><span data-i18n="availableTimes">Time</span><strong data-summary-time>—</strong></div>
                    <div class="summary-row"><span data-i18n="duration">Duration</span><strong data-summary-duration><?= e($serviceDuration) ?> <span data-i18n="minutes">min</span></strong></div>
                    <div class="summary-row summary-row--discount" data-summary-discount hidden><span data-i18n="discount">Discount</span><strong data-summary-discount-amount></strong></div>
                    <div class="summary-row summary-row--discount" data-summary-points hidden><span data-i18n="pointsDiscount">Points discount</span><strong data-summary-points-amount></strong></div>
                    <div class="summary-total"><span data-i18n="total">Total</span><strong data-summary-price><?= e(format_price($servicePrice)) ?></strong></div>
                    <p class="summary-note" data-i18n="pendingNote">Your appointment is requested as pending until the salon confirms.</p>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
