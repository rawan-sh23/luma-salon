<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function db_table_columns(PDO $pdo, string $table): array
{
    $statement = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
    );
    $statement->execute(['table_name' => $table]);
    return array_column($statement->fetchAll(), 'COLUMN_NAME');
}

function db_pick_column(array $columns, array $candidates): ?string
{
    foreach ($candidates as $candidate) {
        if (in_array($candidate, $columns, true)) {
            return $candidate;
        }
    }

    return null;
}

function db_column_is_nullable(PDO $pdo, string $table, string $column): bool
{
    $statement = $pdo->prepare(
        'SELECT IS_NULLABLE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
    );
    $statement->execute(['table_name' => $table, 'column_name' => $column]);
    return strtoupper((string) $statement->fetchColumn()) === 'YES';
}

function db_insert_record(PDO $pdo, string $table, array $values, array $requiredColumns = []): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        throw new RuntimeException('An unsupported database table was requested.');
    }

    $columns = db_table_columns($pdo, $table);
    if (!$columns) {
        throw new RuntimeException('The required database table "' . $table . '" is unavailable.');
    }

    foreach ($requiredColumns as $requiredColumn) {
        if (!in_array($requiredColumn, $columns, true) || !array_key_exists($requiredColumn, $values)) {
            throw new RuntimeException('The database table "' . $table . '" is missing a required booking column.');
        }
    }

    $insertValues = [];
    foreach ($values as $column => $value) {
        if (in_array($column, $columns, true)) {
            $insertValues[$column] = $value;
        }
    }

    if (!$insertValues) {
        throw new RuntimeException('No compatible columns were found in the "' . $table . '" table.');
    }

    $quotedColumns = array_map(static function (string $column): string {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $column)) {
            throw new RuntimeException('An unsupported database column was returned by the schema.');
        }
        return '`' . $column . '`';
    }, array_keys($insertValues));
    $placeholders = array_map(static fn (string $column): string => ':' . $column, array_keys($insertValues));
    $statement = $pdo->prepare(
        'INSERT INTO `' . $table . '` (' . implode(', ', $quotedColumns) . ')
         VALUES (' . implode(', ', $placeholders) . ')'
    );
    $statement->execute($insertValues);

    return $pdo->lastInsertId();
}

function db_update_record(PDO $pdo, string $table, array $values, array $where): int
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        throw new RuntimeException('An unsupported database table was requested.');
    }

    $columns = db_table_columns($pdo, $table);
    $updates = array_filter(
        $values,
        static fn (mixed $value, string $column): bool => in_array($column, $columns, true),
        ARRAY_FILTER_USE_BOTH
    );
    if (!$updates || !$where) {
        throw new RuntimeException('The requested database update is incomplete.');
    }

    $sets = [];
    $parameters = [];
    foreach ($updates as $column => $value) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $column)) {
            throw new RuntimeException('An unsupported database column was returned by the schema.');
        }
        $placeholder = 'set_' . $column;
        $sets[] = '`' . $column . '` = :' . $placeholder;
        $parameters[$placeholder] = $value;
    }

    $conditions = [];
    $whereIndex = 0;
    foreach ($where as $column => $value) {
        if (!in_array($column, $columns, true) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
            throw new RuntimeException('A required database condition is unavailable.');
        }
        $placeholder = 'where_' . $whereIndex++;
        $conditions[] = '`' . $column . '` = :' . $placeholder;
        $parameters[$placeholder] = $value;
    }

    $statement = $pdo->prepare(
        'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . implode(' AND ', $conditions)
    );
    $statement->execute($parameters);
    return $statement->rowCount();
}

function service_duration_minutes(array $service): int
{
    $duration = salon_value($service, ['duration_minutes', 'duration', 'service_duration'], 30);
    if (preg_match('/^(\d{1,2}):(\d{2})$/', (string) $duration, $timeParts)) {
        return min(720, max(1, (int) $timeParts[1] * 60 + (int) $timeParts[2]));
    }
    if (preg_match('/\d+/', (string) $duration, $matches)) {
        return min(720, max(1, (int) $matches[0]));
    }

    return 30;
}

function appointment_duration_minutes(array $appointment, int $fallback): int
{
    $duration = salon_value($appointment, ['duration_minutes', 'duration'], null);
    if ($duration === null || $duration === '') {
        return max(1, $fallback);
    }
    if (is_numeric($duration)) {
        return max(1, (int) $duration);
    }
    if (preg_match('/^(\d{1,2}):(\d{2})$/', (string) $duration, $matches)) {
        return max(1, ((int) $matches[1] * 60) + (int) $matches[2]);
    }
    if (preg_match('/\d+/', (string) $duration, $matches)) {
        return max(1, (int) $matches[0]);
    }

    return max(1, $fallback);
}

function load_salon_package(PDO $pdo, int $salonId, int $packageId): ?array
{
    if ($salonId < 1 || $packageId < 1 || !db_table_columns($pdo, 'packages')) {
        return null;
    }
    $statement = $pdo->prepare(
        'SELECT * FROM packages WHERE id = :package_id AND salon_id = :salon_id AND is_active = 1 LIMIT 1'
    );
    $statement->execute(['package_id' => $packageId, 'salon_id' => $salonId]);
    $package = $statement->fetch();
    if (!$package) {
        return null;
    }

    $storedIds = $package['service_ids'] ?? [];
    if (is_string($storedIds)) {
        $storedIds = json_decode($storedIds, true);
    }
    $serviceIds = is_array($storedIds)
        ? array_values(array_unique(array_filter(array_map('intval', $storedIds), static fn (int $id): bool => $id > 0)))
        : [];
    if (count($serviceIds) < 2) {
        return null;
    }
    $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
    $servicesStatement = $pdo->prepare(
        'SELECT * FROM services WHERE salon_id = ? AND id IN (' . $placeholders . ')'
    );
    $servicesStatement->execute(array_merge([$salonId], $serviceIds));
    $serviceRows = $servicesStatement->fetchAll();
    $servicesById = [];
    foreach ($serviceRows as $service) {
        $servicesById[(int) salon_value($service, ['id', 'service_id'], 0)] = $service;
    }
    if (count($servicesById) !== count($serviceIds)) {
        return null;
    }
    $services = [];
    $duration = 0;
    $combinedPrice = 0.0;
    foreach ($serviceIds as $serviceId) {
        $services[] = $servicesById[$serviceId];
        $duration += service_duration_minutes($servicesById[$serviceId]);
        $combinedPrice += (float) salon_value($servicesById[$serviceId], ['price', 'cost', 'service_price'], 0);
    }
    $price = (float) salon_value($package, ['price'], 0);
    if ($price < 0 || $price >= $combinedPrice) {
        return null;
    }

    return [
        'package' => $package,
        'services' => $services,
        'service_ids' => $serviceIds,
        'price' => $price,
        'duration' => min(720, max(1, $duration)),
        'savings' => round($combinedPrice - $price, 2),
    ];
}

function valid_booking_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false
        && $parsed->format('Y-m-d') === $date
        && $date >= (new DateTimeImmutable('today'))->format('Y-m-d');
}

function working_hours_closed(array $row): bool
{
    $closedValue = strtolower((string) salon_value($row, ['is_closed'], '0'));
    return filter_var($closedValue, FILTER_VALIDATE_BOOLEAN)
        || in_array($closedValue, ['closed', 'off'], true);
}

function working_windows_for_date(array $hours, string $date): array
{
    $dayIndex = (int) (new DateTimeImmutable($date))->format('w');
    $dayNumber = (int) (new DateTimeImmutable($date))->format('N');
    $dayName = strtolower((new DateTimeImmutable($date))->format('l'));
    $dayShort = substr($dayName, 0, 3);
    $windows = [];

    foreach ($hours as $row) {
        $day = strtolower(trim((string) salon_value($row, ['day_of_week', 'day', 'weekday'], '')));
        $matchesDay = $day === (string) $dayIndex || $day === (string) $dayNumber
            || $day === $dayName || $day === $dayShort;
        if (!$matchesDay || working_hours_closed($row)) {
            continue;
        }

        $start = (string) salon_value($row, ['start_time', 'open_time', 'opening_time'], '');
        $end = (string) salon_value($row, ['end_time', 'close_time', 'closing_time'], '');
        if ($start !== '' && $end !== '') {
            $windows[] = [$start, $end];
        }
    }

    return $windows;
}

function staff_is_scheduled_for_date(array $staff, string $date): bool
{
    $days = salon_value($staff, ['working_days', 'days_available', 'available_days'], null);
    if ($days === null || $days === '') {
        return true;
    }
    if (is_string($days)) {
        $decoded = json_decode($days, true);
        $days = is_array($decoded) ? $decoded : preg_split('/[,\s]+/', strtolower($days));
    }
    if (!is_array($days) || !$days) {
        return false;
    }
    $dayIndex = (int) (new DateTimeImmutable($date))->format('w');
    $dayName = strtolower((new DateTimeImmutable($date))->format('l'));
    $dayShort = substr($dayName, 0, 3);
    foreach ($days as $day) {
        $value = strtolower(trim((string) $day));
        if ($value === (string) $dayIndex || $value === $dayName || $value === $dayShort) {
            return true;
        }
    }
    return false;
}

function staff_can_perform_service(array $staff, int $serviceId): bool
{
    $assignedServices = salon_value($staff, ['service_ids', 'services', 'assigned_services'], null);
    if ($assignedServices === null || $assignedServices === '') {
        return true;
    }
    if (is_string($assignedServices)) {
        $decoded = json_decode($assignedServices, true);
        $assignedServices = is_array($decoded) ? $decoded : preg_split('/[,\s]+/', $assignedServices);
    }
    if (!is_array($assignedServices)) {
        return false;
    }
    return in_array($serviceId, array_map('intval', $assignedServices), true);
}

function salon_booking_options(PDO $pdo, int $salonId): array
{
    $options = ['buffer_time' => 0, 'slot_step' => 15];
    $salonColumns = db_table_columns($pdo, 'salons');
    $salonBufferColumn = db_pick_column($salonColumns, ['buffer_time', 'buffer_minutes']);
    $salonStepColumn = db_pick_column($salonColumns, ['slot_step', 'slot_step_minutes']);
    if ($salonBufferColumn || $salonStepColumn) {
        $salonIdColumn = db_pick_column($salonColumns, ['id', 'salon_id']);
        if ($salonIdColumn) {
            $selectColumns = array_filter([$salonBufferColumn, $salonStepColumn]);
            $statement = $pdo->prepare(
                'SELECT `' . implode('`, `', $selectColumns) . '` FROM salons WHERE `' . $salonIdColumn . '` = :salon_id'
            );
            $statement->execute(['salon_id' => $salonId]);
            $row = $statement->fetch() ?: [];
            if ($salonBufferColumn && isset($row[$salonBufferColumn])) {
                $options['buffer_time'] = (int) $row[$salonBufferColumn];
            }
            if ($salonStepColumn && isset($row[$salonStepColumn])) {
                $options['slot_step'] = (int) $row[$salonStepColumn];
            }
        }
    }

    $settingsColumns = db_table_columns($pdo, 'settings');
    $keyColumn = db_pick_column($settingsColumns, ['setting_key', 'key', 'name']);
    $valueColumn = db_pick_column($settingsColumns, ['setting_value', 'value']);
    if ($keyColumn && $valueColumn && in_array('salon_id', $settingsColumns, true)) {
        $statement = $pdo->prepare(
            'SELECT `' . $keyColumn . '` AS setting_key, `' . $valueColumn . '` AS setting_value
             FROM settings WHERE salon_id = :salon_id AND `' . $keyColumn . '` IN (\'buffer_time\', \'slot_step\')'
        );
        $statement->execute(['salon_id' => $salonId]);
        foreach ($statement->fetchAll() as $row) {
            if ($row['setting_key'] === 'buffer_time' && !$salonBufferColumn) {
                $options['buffer_time'] = (int) $row['setting_value'];
            }
            if ($row['setting_key'] === 'slot_step' && !$salonStepColumn) {
                $options['slot_step'] = (int) $row['setting_value'];
            }
        }
    }

    return [
        'buffer_time' => min(180, max(0, $options['buffer_time'])),
        'slot_step' => min(120, max(5, $options['slot_step'])),
    ];
}

function get_available_slots(
    PDO $pdo,
    int $salonId,
    int $serviceId,
    string $date,
    ?int $requestedStaffId = null,
    ?int $excludeAppointmentId = null,
    ?int $durationOverride = null
): array {
    if ($salonId < 1 || $serviceId < 1 || !valid_booking_date($date)) {
        return [];
    }

    $serviceStatement = $pdo->prepare('SELECT * FROM services WHERE id = :service_id AND salon_id = :salon_id LIMIT 1');
    $serviceStatement->execute(['service_id' => $serviceId, 'salon_id' => $salonId]);
    $service = $serviceStatement->fetch();
    if (!$service) {
        return [];
    }
    $duration = $durationOverride !== null && $durationOverride > 0
        ? min(720, $durationOverride)
        : service_duration_minutes($service);

    $hoursStatement = $pdo->prepare('SELECT * FROM working_hours WHERE salon_id = :salon_id');
    $hoursStatement->execute(['salon_id' => $salonId]);
    $hours = $hoursStatement->fetchAll();

    $staffStatement = $pdo->prepare('SELECT * FROM staff WHERE salon_id = :salon_id');
    $staffStatement->execute(['salon_id' => $salonId]);
    $staffMembers = $staffStatement->fetchAll();
    if ($requestedStaffId !== null) {
        $staffMembers = array_values(array_filter(
            $staffMembers,
            static fn (array $staff): bool => (int) salon_value($staff, ['id', 'staff_id'], 0) === $requestedStaffId
        ));
        if (!$staffMembers) {
            return [];
        }
    }

    $appointmentColumns = db_table_columns($pdo, 'appointments');
    $appointmentSalonColumn = db_pick_column($appointmentColumns, ['salon_id']);
    $appointmentDateColumn = db_pick_column($appointmentColumns, ['appointment_date', 'booking_date', 'date']);
    $appointmentStatusColumn = db_pick_column($appointmentColumns, ['status', 'booking_status']);
    if (!$appointmentSalonColumn || !$appointmentDateColumn) {
        throw new RuntimeException('The appointments table is missing its salon or date column.');
    }
    $appointmentSql = 'SELECT * FROM appointments WHERE `' . $appointmentSalonColumn . '` = :salon_id'
        . ' AND `' . $appointmentDateColumn . '` = :appointment_date';
    if ($appointmentStatusColumn) {
        $appointmentSql .= " AND (`" . $appointmentStatusColumn . "` IS NULL OR LOWER(`"
            . $appointmentStatusColumn . "`) NOT IN ('cancelled', 'canceled'))";
    }
    if ($excludeAppointmentId !== null) {
        $appointmentIdColumn = db_pick_column($appointmentColumns, ['id', 'appointment_id']);
        if ($appointmentIdColumn) {
            $appointmentSql .= ' AND `' . $appointmentIdColumn . '` <> :exclude_appointment_id';
        }
    }
    $appointmentStatement = $pdo->prepare($appointmentSql);
    $appointmentParameters = ['salon_id' => $salonId, 'appointment_date' => $date];
    if (isset($appointmentIdColumn) && $excludeAppointmentId !== null) {
        $appointmentParameters['exclude_appointment_id'] = $excludeAppointmentId;
    }
    $appointmentStatement->execute($appointmentParameters);
    $appointments = $appointmentStatement->fetchAll();

    $serviceDurations = [$serviceId => $duration];
    $durationStatement = $pdo->prepare('SELECT * FROM services WHERE id = :service_id LIMIT 1');
    foreach ($appointments as $appointment) {
        $bookedServiceId = (int) salon_value($appointment, ['service_id'], 0);
        if ($bookedServiceId > 0 && !isset($serviceDurations[$bookedServiceId])) {
            $durationStatement->execute(['service_id' => $bookedServiceId]);
            $bookedService = $durationStatement->fetch();
            $serviceDurations[$bookedServiceId] = $bookedService
                ? service_duration_minutes($bookedService)
                : 30;
        }
    }

    $candidateStaff = [];
    foreach ($staffMembers as $staff) {
        $id = (int) salon_value($staff, ['id', 'staff_id'], 0);
        if ($id > 0 && staff_can_perform_service($staff, $serviceId)) {
            $candidateStaff[$id] = $staff;
        }
    }
    if (!$candidateStaff && !$staffMembers) {
        $candidateStaff = [0 => []];
    }

    $workingHourColumns = db_table_columns($pdo, 'working_hours');
    $workingStaffColumn = db_pick_column($workingHourColumns, ['staff_id']);
    $staffSchedules = [];
    foreach ($candidateStaff as $staffId => $staffRow) {
        $staffId = $staffId > 0 ? $staffId : null;
        $staffHours = $hours;
        if ($workingStaffColumn !== null) {
            $staffHours = array_values(array_filter($hours, static function (array $row) use ($workingStaffColumn, $staffId): bool {
                $scheduledStaffId = (int) ($row[$workingStaffColumn] ?? 0);
                return $scheduledStaffId === 0 || ($staffId !== null && $scheduledStaffId === $staffId);
            }));
        }
        $windows = working_windows_for_date($staffHours, $date);
        if (is_array($staffRow) && $staffRow) {
            if (!staff_is_scheduled_for_date($staffRow, $date)) {
                $windows = [];
            } else {
                $staffStart = (string) salon_value($staffRow, ['start_time', 'open_time', 'opening_time'], '');
                $staffEnd = (string) salon_value($staffRow, ['end_time', 'close_time', 'closing_time'], '');
                if ($staffStart !== '' && $staffEnd !== '' && !working_hours_closed($staffRow)) {
                    $windows = [[$staffStart, $staffEnd]];
                }
            }
        }
        if ($windows) {
            $staffSchedules[] = [
                'id' => $staffId,
                'name' => is_array($staffRow) ? (string) salon_value($staffRow, ['name', 'full_name'], '') : '',
                'windows' => $windows,
            ];
        }
    }
    if (!$staffSchedules) {
        return [];
    }

    $bookingOptions = salon_booking_options($pdo, $salonId);
    $slotMinutes = $bookingOptions['slot_step'];
    $bufferMinutes = $bookingOptions['buffer_time'];
    $now = new DateTimeImmutable();
    $available = [];
    foreach ($staffSchedules as $schedule) {
        foreach ($schedule['windows'] as [$openingTime, $closingTime]) {
            $windowStart = new DateTimeImmutable($date . ' ' . $openingTime);
            $windowEnd = new DateTimeImmutable($date . ' ' . $closingTime);
            for ($slotStart = $windowStart; $slotStart < $windowEnd; $slotStart = $slotStart->modify('+' . $slotMinutes . ' minutes')) {
                $slotEnd = $slotStart->modify('+' . $duration . ' minutes');
                if ($slotEnd > $windowEnd || ($date === $now->format('Y-m-d') && $slotStart <= $now)) {
                    continue;
                }

                $hasConflict = false;
                foreach ($appointments as $appointment) {
                    $appointmentStaffId = (int) salon_value($appointment, ['staff_id'], 0);
                    if ($schedule['id'] !== null && $appointmentStaffId > 0 && $appointmentStaffId !== $schedule['id']) {
                        continue;
                    }
                    if ($schedule['id'] === null && $appointmentStaffId > 0 && $staffMembers) {
                        continue;
                    }

                    $appointmentTime = (string) salon_value($appointment, ['appointment_time', 'booking_time', 'time'], '');
                    if ($appointmentTime === '') {
                        continue;
                    }
                    $busyStart = new DateTimeImmutable($date . ' ' . $appointmentTime);
                    $bookedDuration = appointment_duration_minutes(
                        $appointment,
                        $serviceDurations[(int) salon_value($appointment, ['service_id'], 0)] ?? 30
                    );
                    $busyEnd = $busyStart->modify('+' . ($bookedDuration + $bufferMinutes) . ' minutes');
                    if ($slotStart < $busyEnd && $slotEnd > $busyStart) {
                        $hasConflict = true;
                        break;
                    }
                }

                if (!$hasConflict) {
                    $time = $slotStart->format('H:i');
                    if (!isset($available[$time])) {
                        $available[$time] = [
                            'time' => $time,
                            'staff_id' => $schedule['id'],
                            'staff_name' => $schedule['name'],
                        ];
                    }
                    break;
                }
            }
        }
    }

    ksort($available);
    return array_values($available);
}

function find_valid_coupon(PDO $pdo, string $code, int $salonId, float $price): ?array
{
    $code = strtoupper(trim($code));
    if ($code === '' || strlen($code) > 80) {
        return null;
    }

    $couponColumns = db_table_columns($pdo, 'coupons');
    $codeColumn = db_pick_column($couponColumns, ['code', 'coupon_code']);
    if (!$codeColumn) {
        return null;
    }
    $statement = $pdo->prepare('SELECT * FROM coupons WHERE UPPER(`' . $codeColumn . '`) = :code LIMIT 1');
    $statement->execute(['code' => $code]);
    $coupon = $statement->fetch();
    if (!$coupon) {
        return null;
    }

    $active = salon_value($coupon, ['is_active', 'active'], 1);
    if (!filter_var($active, FILTER_VALIDATE_BOOLEAN)) {
        return null;
    }
    $couponStatus = strtolower((string) salon_value($coupon, ['status'], 'active'));
    if (!in_array($couponStatus, ['active', 'enabled', 'valid'], true)) {
        return null;
    }
    $couponSalonId = (int) salon_value($coupon, ['salon_id'], 0);
    if ($couponSalonId > 0 && $couponSalonId !== $salonId) {
        return null;
    }

    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $startsAt = (string) salon_value($coupon, ['valid_from', 'starts_at', 'start_date'], '');
    $expiresAt = (string) salon_value($coupon, ['valid_until', 'expires_at', 'end_date'], '');
    if (($startsAt !== '' && substr($startsAt, 0, 10) > $today)
        || ($expiresAt !== '' && substr($expiresAt, 0, 10) < $today)) {
        return null;
    }

    $limit = (int) salon_value($coupon, ['usage_limit', 'max_uses'], 0);
    $used = (int) salon_value($coupon, ['used_count', 'usage_count', 'times_used'], 0);
    if ($limit > 0 && $used >= $limit) {
        return null;
    }

    $percentageColumn = db_pick_column($couponColumns, ['discount_percentage', 'discount_percent']);
    $value = (float) salon_value($coupon, ['discount_value', 'discount', 'discount_percentage', 'discount_percent', 'amount'], 0);
    $type = strtolower((string) salon_value($coupon, ['discount_type', 'type'], $percentageColumn ? 'percentage' : 'fixed'));
    $discount = in_array($type, ['percent', 'percentage'], true)
        ? $price * min(100, max(0, $value)) / 100
        : min($price, max(0, $value));

    if ($discount <= 0) {
        return null;
    }

    return [
        'code' => (string) salon_value($coupon, ['code'], $code),
        'discount' => round($discount, 2),
        'total' => round(max(0, $price - $discount), 2),
        'type' => $type,
        'value' => $value,
    ];
}
