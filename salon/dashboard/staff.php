<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Our team';
$staffMembers = [];
$services = [];
$editMember = [];
$errorMessage = '';
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        $services = dashboard_records($pdo, 'services', $salonId, 'name ASC');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your session expired. Refresh and try again.');
            }
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'delete') {
                dashboard_delete_scoped($pdo, 'staff', (int) ($_POST['record_id'] ?? 0), $salonId);
                dashboard_flash('success', 'Team member removed.');
            } elseif ($action === 'save') {
                $name = trim((string) ($_POST['name'] ?? ''));
                $start = trim((string) ($_POST['start_time'] ?? ''));
                $end = trim((string) ($_POST['end_time'] ?? ''));
                $workingDays = dashboard_id_list($_POST['working_days'] ?? []);
                $serviceIds = dashboard_id_list($_POST['service_ids'] ?? []);
                if ($name === '' || strlen($name) > 160 || !preg_match('/^\d{2}:\d{2}$/', $start)
                    || !preg_match('/^\d{2}:\d{2}$/', $end) || $start >= $end || !$workingDays) {
                    throw new RuntimeException('Enter a name, valid working hours, and at least one working day.');
                }
                $columns = db_table_columns($pdo, 'staff');
                foreach ([
                    ['name', 'full_name'], ['specialization', 'specialty'], ['bio', 'description'],
                    ['avatar', 'avatar_url', 'image_url'], ['working_days', 'days_available'],
                    ['start_time'], ['end_time'], ['service_ids', 'services', 'assigned_services'],
                ] as $requiredField) {
                    if (!db_pick_column($columns, $requiredField)) {
                        throw new RuntimeException('The staff table does not support all requested staff profile fields.');
                    }
                }
                $fields = [
                    [['name', 'full_name'], $name],
                    [['specialization', 'specialty'], trim((string) ($_POST['specialization'] ?? ''))],
                    [['bio', 'description'], trim((string) ($_POST['bio'] ?? ''))],
                    [['avatar', 'avatar_url', 'image_url'], trim((string) ($_POST['avatar'] ?? ''))],
                    [['working_days', 'days_available'], json_encode($workingDays, JSON_THROW_ON_ERROR)],
                    [['start_time'], $start . ':00'],
                    [['end_time'], $end . ':00'],
                    [['service_ids', 'services', 'assigned_services'], json_encode($serviceIds, JSON_THROW_ON_ERROR)],
                ];
                $recordId = (int) ($_POST['record_id'] ?? 0);
                if ($recordId > 0) {
                    dashboard_update_scoped($pdo, 'staff', $recordId, $salonId, $fields);
                } else {
                    dashboard_insert_values($pdo, 'staff', $salonId, $fields);
                }
                dashboard_flash('success', 'Team member saved.');
            } else {
                throw new RuntimeException('Unsupported staff action.');
            }
            header('Location: staff.php');
            exit;
        }
        $staffMembers = dashboard_records($pdo, 'staff', $salonId, 'name ASC');
        $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
        foreach ($staffMembers as $member) {
            if ((int) salon_value($member, ['id', 'staff_id'], 0) === $editId) {
                $editMember = $member;
                break;
            }
        }
    } catch (PDOException $exception) {
        error_log('Dashboard staff error: ' . $exception->getMessage());
        $errorMessage = 'Team members could not be loaded or saved. Check the staff table.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }
}
$selectedDays = array_map('intval', dashboard_id_list(salon_value($editMember, ['working_days', 'days_available'], [])));
$selectedServices = dashboard_id_list(salon_value($editMember, ['service_ids', 'services', 'assigned_services'], []));

dashboard_page_start($pageTitle, 'staff', $context);
dashboard_show_flash();
if ($errorMessage !== ''): ?><p class="dashboard-alert" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if ($context['error'] === ''): ?>
<section class="dashboard-grid">
    <section class="dashboard-form-card">
        <h2 data-i18n="<?= $editMember ? 'editStaffMember' : 'addStaffMember' ?>"><?= $editMember ? 'Edit team member' : 'Add team member' ?></h2>
        <form method="post" action="staff.php" data-dashboard-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save">
            <input type="hidden" name="record_id" value="<?= (int) salon_value($editMember, ['id', 'staff_id'], 0) ?>">
            <div class="dashboard-form-grid">
                <label class="form-field"><span data-i18n="name">Name</span><input name="name" maxlength="160" required value="<?= e(salon_value($editMember, ['name', 'full_name'], '')) ?>"></label>
                <label class="form-field"><span data-i18n="specialization">Specialization</span><input name="specialization" value="<?= e(salon_value($editMember, ['specialization', 'specialty'], '')) ?>"></label>
                <label class="form-field form-field--wide"><span data-i18n="bio">Bio</span><textarea name="bio" rows="3"><?= e(salon_value($editMember, ['bio', 'description'], '')) ?></textarea></label>
                <label class="form-field form-field--wide"><span data-i18n="avatar">Avatar URL</span><input name="avatar" type="url" value="<?= e(salon_value($editMember, ['avatar', 'avatar_url', 'image_url'], '')) ?>"></label>
                <fieldset class="form-field form-field--wide"><legend data-i18n="workingDays">Working days</legend>
                    <div class="dashboard-days"><?php foreach ($days as $index => $day): ?><label><input type="checkbox" name="working_days[]" value="<?= $index ?>" <?= in_array($index, $selectedDays, true) ? 'checked' : '' ?>> <span data-i18n="day<?= $index ?>"><?= e($day) ?></span></label><?php endforeach; ?></div>
                </fieldset>
                <label class="form-field"><span data-i18n="startTime">Start time</span><input name="start_time" type="time" required value="<?= e(substr((string) salon_value($editMember, ['start_time'], '09:00'), 0, 5)) ?>"></label>
                <label class="form-field"><span data-i18n="endTime">End time</span><input name="end_time" type="time" required value="<?= e(substr((string) salon_value($editMember, ['end_time'], '17:00'), 0, 5)) ?>"></label>
                <label class="form-field form-field--wide"><span data-i18n="assignedServices">Assigned services</span><select name="service_ids[]" multiple size="4">
                    <?php foreach ($services as $service): $serviceId = (int) salon_value($service, ['id', 'service_id'], 0); ?><option value="<?= $serviceId ?>" <?= in_array($serviceId, $selectedServices, true) ? 'selected' : '' ?>><?= e(salon_value($service, ['name', 'service_name'], 'Service')) ?></option><?php endforeach; ?>
                </select></label>
            </div>
            <div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Save</button><?php if ($editMember): ?><a class="button button--outline" href="staff.php" data-i18n="cancel">Cancel</a><?php endif; ?></div>
        </form>
    </section>
    <section class="dashboard-panel">
        <h2 data-i18n="staff">Our team</h2>
        <?php if ($staffMembers): ?><div class="dashboard-records">
            <?php foreach ($staffMembers as $member): $id = (int) salon_value($member, ['id', 'staff_id'], 0); ?>
                <article class="dashboard-record"><div><h3><?= e(salon_value($member, ['name', 'full_name'], 'Team member')) ?></h3><p><?= e(salon_value($member, ['specialization', 'specialty'], '')) ?></p></div>
                    <div class="dashboard-record__actions"><a class="button button--small button--outline" href="staff.php?edit=<?= $id ?>" data-i18n="edit">Edit</a>
                        <form method="post" action="staff.php" data-dashboard-submit data-confirm="Remove this team member?" data-i18n-confirm="removeTeamMemberConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="record_id" value="<?= $id ?>"><button class="button button--small button--text" type="submit" data-i18n="delete">Delete</button></form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div><?php else: ?><p class="dashboard-empty" data-i18n="noStaff">The salon team will be listed here soon.</p><?php endif; ?>
    </section>
</section>
<?php endif; ?>
<?php dashboard_page_end(); ?>
