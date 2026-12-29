<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_helpers.php';
$context = admin_context();
$pageTitle = 'Manage salons';
$activePage = 'salons';
$pdo = $context['pdo'];
if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!dashboard_csrf_post()) {
        dashboard_flash('error', 'Your form expired. Refresh and try again.');
    } else {
        try {
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'save') {
                $salonId = (int) ($_POST['salon_id'] ?? 0);
                $name = trim((string) ($_POST['name'] ?? ''));
                if ($name === '') {
                    throw new RuntimeException('Salon name is required.');
                }
                $fields = [
                    'name' => $name,
                    'description' => trim((string) ($_POST['description'] ?? '')),
                    'category' => trim((string) ($_POST['category'] ?? '')),
                    'address' => trim((string) ($_POST['address'] ?? '')),
                    'city' => trim((string) ($_POST['city'] ?? '')),
                    'phone' => trim((string) ($_POST['phone'] ?? '')),
                    'instagram' => trim((string) ($_POST['instagram'] ?? '')),
                    'cover_image' => trim((string) ($_POST['cover_image'] ?? '')),
                ];
                if ($salonId > 0) {
                    $sets = [];
                    foreach (array_keys($fields) as $field) {
                        $sets[] = "`$field` = :$field";
                    }
                    $fields['salon_id'] = $salonId;
                    $statement = $pdo->prepare('UPDATE salons SET ' . implode(', ', $sets) . ' WHERE id = :salon_id');
                    $statement->execute($fields);
                } else {
                    $columns = array_keys($fields);
                    $statement = $pdo->prepare(
                        'INSERT INTO salons (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')'
                    );
                    $statement->execute($fields);
                }
                dashboard_flash('success', 'Salon saved.');
            } elseif ($action === 'owner') {
                $salonId = (int) ($_POST['salon_id'] ?? 0);
                $ownerId = (int) ($_POST['owner_id'] ?? 0);
                $pdo->beginTransaction();
                admin_assign_salon_owner($pdo, $salonId, $ownerId > 0 ? $ownerId : null);
                $pdo->commit();
                dashboard_flash('success', 'Salon owner updated.');
            } elseif ($action === 'delete') {
                $salonId = (int) ($_POST['salon_id'] ?? 0);
                $check = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE salon_id = :salon_id');
                $check->execute(['salon_id' => $salonId]);
                if ((int) $check->fetchColumn() > 0) {
                    throw new RuntimeException('This salon has booking history and cannot be deleted.');
                }
                $delete = $pdo->prepare('DELETE FROM salons WHERE id = :salon_id');
                $delete->execute(['salon_id' => $salonId]);
                dashboard_flash('success', 'Salon deleted.');
            } else {
                throw new RuntimeException('Unsupported salon action.');
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            dashboard_flash('error', $exception->getMessage());
        }
    }
    header('Location: salons.php');
    exit;
}
$salons = [];
$owners = [];
$editSalon = null;
if ($pdo instanceof PDO) {
    $salons = $pdo->query(
        'SELECT s.*, u.name AS owner_name, u.email AS owner_email
         FROM salons s LEFT JOIN users u ON u.id = s.owner_id ORDER BY s.created_at DESC'
    )->fetchAll();
    $owners = $pdo->query(
        "SELECT id, name, email, salon_id FROM users WHERE role = 'salon_owner' AND COALESCE(is_banned, 0) = 0 ORDER BY name"
    )->fetchAll();
    if (isset($_GET['edit'])) {
        $statement = $pdo->prepare('SELECT * FROM salons WHERE id = :id LIMIT 1');
        $statement->execute(['id' => (int) $_GET['edit']]);
        $editSalon = $statement->fetch() ?: null;
    }
}
require __DIR__ . '/header.php';
dashboard_show_flash();
?>
<?php if ($context['error'] !== ''): ?><div class="dashboard-alert" role="alert"><?= e($context['error']) ?></div><?php endif; ?>
<section class="dashboard-grid">
    <article class="dashboard-form-card">
        <h2 data-i18n="<?= $editSalon ? 'edit' : 'addSalon' ?>"><?= $editSalon ? 'Edit salon' : 'Add salon' ?></h2>
        <form method="post" class="dashboard-form-grid" data-dashboard-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save"><input type="hidden" name="salon_id" value="<?= (int) ($editSalon['id'] ?? 0) ?>">
            <?php foreach ([
                ['name', 'salonName', 'text'], ['category', 'category', 'text'], ['city', 'city', 'text'],
                ['address', 'address', 'text'], ['phone', 'phoneNumber', 'tel'], ['instagram', 'instagramHandle', 'text'],
                ['cover_image', 'image', 'url'],
            ] as [$field, $translation, $type]): ?>
                <label class="form-field"><span data-i18n="<?= e($translation) ?>"><?= e($translation) ?></span><input type="<?= e($type) ?>" name="<?= e($field) ?>" value="<?= e($editSalon[$field] ?? '') ?>" <?= $field === 'name' ? 'required' : '' ?>></label>
            <?php endforeach; ?>
            <label class="form-field form-field--wide"><span data-i18n="salonDescription">Salon description</span><textarea name="description" rows="3"><?= e($editSalon['description'] ?? '') ?></textarea></label>
            <div class="dashboard-form-actions form-field--wide"><button class="button button--primary" type="submit" data-i18n="save">Save</button><?php if ($editSalon): ?><a class="button button--outline" href="salons.php" data-i18n="cancel">Cancel</a><?php endif; ?></div>
        </form>
    </article>
    <article class="dashboard-panel">
        <h2 data-i18n="allSalons">All salons</h2>
        <?php if (!$salons): ?><div class="dashboard-empty"><span data-i18n="adminNoSalons">No salons found.</span></div><?php else: ?>
            <div class="dashboard-records"><?php foreach ($salons as $salon): ?>
                <div class="dashboard-record">
                    <div><h3 <?= localized_text_attributes($salon, ['name'], (string) $salon['name']) ?>><?= e($salon['name']) ?></h3><p><?= e(trim(($salon['address'] ?? '') . ' ' . ($salon['city'] ?? ''))) ?> · <?= e($salon['owner_name'] ?? 'Unassigned') ?></p></div>
                    <div class="dashboard-record__actions">
                        <a class="button button--small button--outline" href="salons.php?edit=<?= (int) $salon['id'] ?>" data-i18n="edit">Edit</a>
                        <form method="post" data-admin-inline data-dashboard-submit data-confirm="Delete this salon? This cannot be undone." data-i18n-confirm="deleteSalonConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="salon_id" value="<?= (int) $salon['id'] ?>"><button class="button button--small button--outline" type="submit" data-i18n="delete">Delete</button></form>
                    </div>
                    <form method="post" class="dashboard-filter-bar" data-dashboard-submit>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="owner"><input type="hidden" name="salon_id" value="<?= (int) $salon['id'] ?>">
                        <label class="form-field"><span data-i18n="ownerAccount">Salon owner</span><select name="owner_id"><option value="0" data-i18n="unassigned">Unassigned</option><?php foreach ($owners as $owner): if ((int) ($owner['salon_id'] ?? 0) > 0 && (int) $owner['salon_id'] !== (int) $salon['id']) continue; ?><option value="<?= (int) $owner['id'] ?>" <?= (int) $salon['owner_id'] === (int) $owner['id'] ? 'selected' : '' ?>><?= e($owner['name'] . ' · ' . $owner['email']) ?></option><?php endforeach; ?></select></label>
                        <button class="button button--small button--primary" type="submit" data-i18n="save">Save</button>
                    </form>
                </div>
            <?php endforeach; ?></div>
        <?php endif; ?>
    </article>
</section>
<?php require __DIR__ . '/footer.php'; ?>
