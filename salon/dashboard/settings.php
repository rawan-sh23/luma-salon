<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Settings';
$hours = [];
$bufferTime = 0;
$slotStep = 15;
$errorMessage = '';
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        $salonColumns = db_table_columns($pdo, 'salons');
        $settingsColumns = db_table_columns($pdo, 'settings');
        $settingKeyColumn = db_pick_column($settingsColumns, ['setting_key', 'key', 'name']);
        $settingValueColumn = db_pick_column($settingsColumns, ['setting_value', 'value']);
        $settingsSalonColumn = db_pick_column($settingsColumns, ['salon_id']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your session expired. Refresh and try again.');
            }
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'salon') {
                $name = trim((string) ($_POST['name'] ?? ''));
                if ($name === '' || strlen($name) > 160) {
                    throw new RuntimeException('Enter a salon name up to 160 characters.');
                }
                if (!db_pick_column($salonColumns, ['name', 'salon_name', 'title'])) {
                    throw new RuntimeException('The salons table cannot store the salon name.');
                }
                $imagePath = dashboard_upload_image($_FILES['cover_image'] ?? [], 'salon-covers');
                $fields = [
                    [['name', 'salon_name', 'title'], $name],
                    [['address', 'address_line', 'street'], trim((string) ($_POST['address'] ?? ''))],
                    [['phone', 'phone_number', 'contact_phone'], trim((string) ($_POST['phone'] ?? ''))],
                    [['instagram', 'instagram_url', 'social_instagram'], trim((string) ($_POST['instagram'] ?? ''))],
                ];
                if ($imagePath !== '') {
                    if (!db_pick_column($salonColumns, ['cover_image', 'image_url', 'image', 'photo'])) {
                        dashboard_remove_upload($imagePath);
                        throw new RuntimeException('The salons table cannot store a cover image.');
                    }
                    $fields[] = [['cover_image', 'image_url', 'image', 'photo'], $imagePath];
                }
                dashboard_update_by_id($pdo, 'salons', $salonId, $fields);
                dashboard_flash('success', 'Salon information saved.');
            } elseif ($action === 'hours') {
                $workingColumns = db_table_columns($pdo, 'working_hours');
                $dayColumn = db_pick_column($workingColumns, ['day_of_week', 'day', 'weekday']);
                $idColumn = db_pick_column($workingColumns, ['id', 'working_hour_id']);
                if (!$dayColumn || !in_array('salon_id', $workingColumns, true)) {
                    throw new RuntimeException('The working_hours table cannot store a weekly schedule.');
                }
                $current = $pdo->prepare('SELECT * FROM working_hours WHERE salon_id = :salon_id');
                $current->execute(['salon_id' => $salonId]);
                $existing = $current->fetchAll();
                foreach ($days as $index => $day) {
                    $input = $_POST['hours'][$index] ?? [];
                    $closed = isset($input['closed']);
                    $start = trim((string) ($input['start'] ?? '09:00'));
                    $end = trim((string) ($input['end'] ?? '17:00'));
                    if (!$closed && (!preg_match('/^\d{2}:\d{2}$/', $start)
                        || !preg_match('/^\d{2}:\d{2}$/', $end) || $start >= $end)) {
                        throw new RuntimeException('Enter valid opening and closing times for every open day.');
                    }
                    $row = null;
                    foreach ($existing as $existingRow) {
                        $value = strtolower((string) salon_value($existingRow, ['day_of_week', 'day', 'weekday'], ''));
                        if ($value === (string) $index || $value === strtolower($day) || $value === strtolower(substr($day, 0, 3))) {
                            $row = $existingRow;
                            break;
                        }
                    }
                    $fields = [
                        [[$dayColumn], (string) $index],
                        [['start_time', 'open_time', 'opening_time'], $closed ? '09:00:00' : $start . ':00'],
                        [['end_time', 'close_time', 'closing_time'], $closed ? '17:00:00' : $end . ':00'],
                        [['is_closed'], $closed ? 1 : 0],
                    ];
                    if ($row && $idColumn) {
                        $recordId = (int) $row[$idColumn];
                        $mapped = [];
                        foreach ($fields as [$candidates, $value]) {
                            $column = db_pick_column($workingColumns, $candidates);
                            if ($column && $column !== $dayColumn) {
                                $mapped[] = [$column, $value];
                            }
                        }
                        dashboard_update_scoped($pdo, 'working_hours', $recordId, $salonId, $mapped);
                    } else {
                        dashboard_insert_values($pdo, 'working_hours', $salonId, $fields);
                    }
                }
                dashboard_flash('success', 'Weekly hours saved.');
            } elseif ($action === 'options') {
                $bufferTime = filter_var($_POST['buffer_time'] ?? null, FILTER_VALIDATE_INT);
                $slotStep = filter_var($_POST['slot_step'] ?? null, FILTER_VALIDATE_INT);
                if ($bufferTime === false || $bufferTime < 0 || $bufferTime > 180
                    || $slotStep === false || $slotStep < 5 || $slotStep > 120) {
                    throw new RuntimeException('Buffer time must be 0–180 minutes and slot step 5–120 minutes.');
                }
                $salonBufferColumn = db_pick_column($salonColumns, ['buffer_time', 'buffer_minutes']);
                $salonStepColumn = db_pick_column($salonColumns, ['slot_step', 'slot_step_minutes']);
                foreach (['buffer_time' => $bufferTime, 'slot_step' => $slotStep] as $key => $value) {
                    $salonColumn = $key === 'buffer_time' ? $salonBufferColumn : $salonStepColumn;
                    if ($salonColumn) {
                        dashboard_update_by_id($pdo, 'salons', $salonId, [[$salonColumn, $value]]);
                        continue;
                    }
                    if (!$settingKeyColumn || !$settingValueColumn || !$settingsSalonColumn) {
                        throw new RuntimeException('The salon or settings table cannot store buffer and slot-step options.');
                    }
                    $lookup = $pdo->prepare(
                        'SELECT 1 FROM settings WHERE `' . $settingKeyColumn . '` = :setting_key AND salon_id = :salon_id LIMIT 1'
                    );
                    $lookup->execute(['setting_key' => $key, 'salon_id' => $salonId]);
                    if ($lookup->fetchColumn()) {
                        $update = $pdo->prepare(
                            'UPDATE settings SET `' . $settingValueColumn . '` = :setting_value
                             WHERE `' . $settingKeyColumn . '` = :setting_key AND salon_id = :salon_id'
                        );
                        $update->execute(['setting_value' => (string) $value, 'setting_key' => $key, 'salon_id' => $salonId]);
                    } else {
                        db_insert_record($pdo, 'settings', [
                            $settingsSalonColumn => $salonId,
                            $settingKeyColumn => $key,
                            $settingValueColumn => (string) $value,
                        ], [$settingsSalonColumn, $settingKeyColumn, $settingValueColumn]);
                    }
                }
                dashboard_flash('success', 'Booking options saved.');
            } else {
                throw new RuntimeException('Unsupported settings action.');
            }
            header('Location: settings.php');
            exit;
        }

        $hoursStatement = $pdo->prepare('SELECT * FROM working_hours WHERE salon_id = :salon_id');
        $hoursStatement->execute(['salon_id' => $salonId]);
        $hours = $hoursStatement->fetchAll();
        $salonBufferColumn = db_pick_column($salonColumns, ['buffer_time', 'buffer_minutes']);
        $salonStepColumn = db_pick_column($salonColumns, ['slot_step', 'slot_step_minutes']);
        if ($salonBufferColumn) {
            $bufferTime = (int) $context['salon'][$salonBufferColumn];
        }
        if ($salonStepColumn) {
            $slotStep = (int) $context['salon'][$salonStepColumn];
        }
        if ($settingKeyColumn && $settingValueColumn && $settingsSalonColumn) {
            $options = $pdo->prepare(
                'SELECT `' . $settingKeyColumn . '` AS setting_key, `' . $settingValueColumn . '` AS setting_value
                 FROM settings WHERE salon_id = :salon_id'
            );
            $options->execute(['salon_id' => $salonId]);
            foreach ($options->fetchAll() as $option) {
                if ($option['setting_key'] === 'buffer_time' && !$salonBufferColumn) {
                    $bufferTime = (int) $option['setting_value'];
                }
                if ($option['setting_key'] === 'slot_step' && !$salonStepColumn) {
                    $slotStep = (int) $option['setting_value'];
                }
            }
        }
    } catch (PDOException $exception) {
        error_log('Dashboard settings error: ' . $exception->getMessage());
        $errorMessage = 'Settings could not be loaded or saved. Verify salon, working-hours, and settings columns.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }
}

$hoursByDay = [];
foreach ($hours as $row) {
    $dayValue = strtolower(trim((string) salon_value($row, ['day_of_week', 'day', 'weekday'], '')));
    foreach ($days as $index => $day) {
        if ($dayValue === (string) $index || $dayValue === strtolower($day) || $dayValue === strtolower(substr($day, 0, 3))) {
            $hoursByDay[$index] = $row;
        }
    }
}

dashboard_page_start($pageTitle, 'settings', $context);
dashboard_show_flash();
if ($errorMessage !== ''): ?><p class="dashboard-alert" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if ($context['error'] === ''): ?>
<section class="dashboard-grid">
    <section class="dashboard-form-card"><h2 data-i18n="salonSettings">Salon settings</h2>
        <form method="post" action="settings.php" enctype="multipart/form-data" data-dashboard-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="salon">
            <div class="dashboard-form-grid">
                <label class="form-field form-field--wide"><span data-i18n="salonName">Salon name</span><input name="name" maxlength="160" required value="<?= e(salon_value($context['salon'], ['name', 'salon_name', 'title'], '')) ?>"></label>
                <label class="form-field form-field--wide"><span data-i18n="address">Address</span><input name="address" value="<?= e(salon_value($context['salon'], ['address', 'address_line', 'street'], '')) ?>"></label>
                <label class="form-field"><span data-i18n="phoneNumber">Phone number</span><input name="phone" type="tel" value="<?= e(salon_value($context['salon'], ['phone', 'phone_number', 'contact_phone'], '')) ?>"></label>
                <label class="form-field"><span data-i18n="instagram">Instagram</span><input name="instagram" value="<?= e(salon_value($context['salon'], ['instagram', 'instagram_url', 'social_instagram'], '')) ?>"></label>
                <label class="form-field form-field--wide"><span data-i18n="coverImage">Cover image</span><input name="cover_image" type="file" accept="image/jpeg,image/png,image/webp"><small data-i18n="imageUploadNote">JPG, PNG, or WebP, up to 8 MB.</small></label>
            </div><div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Save</button></div>
        </form>
    </section>
    <section class="dashboard-form-card"><h2 data-i18n="bookingOptions">Booking options</h2>
        <form method="post" action="settings.php" data-dashboard-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="options">
            <div class="dashboard-form-grid">
                <label class="form-field"><span data-i18n="bufferTime">Buffer time (minutes)</span><input name="buffer_time" type="number" min="0" max="180" value="<?= $bufferTime ?>" required></label>
                <label class="form-field"><span data-i18n="slotStep">Slot step (minutes)</span><input name="slot_step" type="number" min="5" max="120" value="<?= $slotStep ?>" required></label>
            </div><div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Save</button></div>
        </form>
    </section>
</section>
<section class="dashboard-form-card" style="margin-top:16px"><h2 data-i18n="workingHours">Working hours</h2>
    <form method="post" action="settings.php" data-dashboard-submit>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="hours">
        <div class="dashboard-hours-list"><?php foreach ($days as $index => $day):
            $row = $hoursByDay[$index] ?? [];
            $closed = !$row || working_hours_closed($row);
        ?>
            <div class="dashboard-hours-row"><strong data-i18n="day<?= $index ?>"><?= e($day) ?></strong>
                <label><span data-i18n="startTime">Start time</span><input name="hours[<?= $index ?>][start]" type="time" value="<?= e(substr((string) salon_value($row, ['start_time', 'open_time'], '09:00'), 0, 5)) ?>" <?= $closed ? 'disabled' : '' ?>></label>
                <label><span data-i18n="endTime">End time</span><input name="hours[<?= $index ?>][end]" type="time" value="<?= e(substr((string) salon_value($row, ['end_time', 'close_time'], '17:00'), 0, 5)) ?>" <?= $closed ? 'disabled' : '' ?>></label>
                <label class="dashboard-closed-toggle"><input type="checkbox" name="hours[<?= $index ?>][closed]" value="1" <?= $closed ? 'checked' : '' ?> data-closed-toggle><span data-i18n="closed">Closed</span></label>
            </div>
        <?php endforeach; ?></div><div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Save hours</button></div>
    </form>
</section>
<?php endif; ?>
<?php dashboard_page_end(); ?>
