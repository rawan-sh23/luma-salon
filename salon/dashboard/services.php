<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Services';
$services = [];
$packages = [];
$editService = [];
$errorMessage = '';

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your session expired. Refresh and try again.');
            }
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'service_delete') {
                dashboard_delete_scoped($pdo, 'services', (int) ($_POST['record_id'] ?? 0), $salonId);
                dashboard_flash('success', 'Service removed.');
            } elseif ($action === 'service_save') {
                $name = trim((string) ($_POST['name'] ?? ''));
                $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
                $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
                if ($name === '' || strlen($name) > 160 || $price === false || $price < 0 || !$duration || $duration > 720) {
                    throw new RuntimeException('Enter a service name, non-negative price, and duration up to 720 minutes.');
                }
                $serviceColumns = db_table_columns($pdo, 'services');
                foreach ([['name', 'service_name', 'title'], ['price', 'cost', 'service_price'], ['duration_minutes', 'duration', 'service_duration']] as $requiredField) {
                    if (!db_pick_column($serviceColumns, $requiredField)) {
                        throw new RuntimeException('The services table is missing required name, price, or duration fields.');
                    }
                }
                $fields = [
                    [['name', 'service_name', 'title'], $name],
                    [['description', 'details'], trim((string) ($_POST['description'] ?? ''))],
                    [['price', 'cost', 'service_price'], $price],
                    [['duration_minutes', 'duration', 'service_duration'], $duration],
                    [['category', 'type'], trim((string) ($_POST['category'] ?? ''))],
                    [['image', 'image_url', 'photo'], trim((string) ($_POST['image'] ?? ''))],
                ];
                $recordId = (int) ($_POST['record_id'] ?? 0);
                if ($recordId > 0) {
                    dashboard_update_scoped($pdo, 'services', $recordId, $salonId, $fields);
                } else {
                    dashboard_insert_values($pdo, 'services', $salonId, $fields);
                }
                dashboard_flash('success', 'Service saved.');
            } elseif ($action === 'package_delete') {
                dashboard_delete_scoped($pdo, 'packages', (int) ($_POST['record_id'] ?? 0), $salonId);
                dashboard_flash('success', 'Package removed.');
            } elseif ($action === 'package_save') {
                dashboard_optional_tables($pdo);
                $serviceIds = dashboard_id_list($_POST['service_ids'] ?? []);
                $packageName = trim((string) ($_POST['package_name'] ?? ''));
                $packagePrice = filter_var($_POST['package_price'] ?? null, FILTER_VALIDATE_FLOAT);
                if (count($serviceIds) < 2 || $packageName === '' || strlen($packageName) > 160
                    || $packagePrice === false || $packagePrice < 0) {
                    throw new RuntimeException('Choose at least two services and enter a valid package name and price.');
                }
                $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
                $priceStatement = $pdo->prepare(
                    'SELECT COALESCE(SUM(price), 0) FROM services WHERE salon_id = ? AND id IN (' . $placeholders . ')'
                );
                $priceStatement->execute(array_merge([$salonId], $serviceIds));
                if ((float) $priceStatement->fetchColumn() <= $packagePrice) {
                    throw new RuntimeException('The package price must be lower than the combined service prices.');
                }
                $fields = [
                    [['name', 'package_name'], $packageName],
                    [['description'], trim((string) ($_POST['package_description'] ?? ''))],
                    [['price'], $packagePrice],
                    [['service_ids'], json_encode($serviceIds, JSON_THROW_ON_ERROR)],
                    [['is_active', 'active'], 1],
                ];
                dashboard_insert_values($pdo, 'packages', $salonId, $fields);
                dashboard_flash('success', 'Package saved.');
            } else {
                throw new RuntimeException('Unsupported service action.');
            }
            header('Location: services.php');
            exit;
        }

        $services = dashboard_records($pdo, 'services', $salonId);
        dashboard_optional_tables($pdo);
        $packages = dashboard_records($pdo, 'packages', $salonId);
        $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
        foreach ($services as $service) {
            if ((int) salon_value($service, ['id', 'service_id'], 0) === $editId) {
                $editService = $service;
                break;
            }
        }
    } catch (PDOException $exception) {
        error_log('Dashboard services error: ' . $exception->getMessage());
        $errorMessage = 'Services could not be loaded or saved. Check the services table columns.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }
}

dashboard_page_start($pageTitle, 'services', $context);
dashboard_show_flash();
if ($errorMessage !== ''): ?><p class="dashboard-alert" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if ($context['error'] === ''): ?>
<section class="dashboard-grid">
    <div>
        <section class="dashboard-form-card">
            <h2 data-i18n="<?= $editService ? 'editService' : 'addService' ?>"><?= $editService ? 'Edit service' : 'Add service' ?></h2>
            <form method="post" action="services.php" data-dashboard-submit>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="service_save">
                <input type="hidden" name="record_id" value="<?= (int) salon_value($editService, ['id', 'service_id'], 0) ?>">
                <div class="dashboard-form-grid">
                    <label class="form-field"><span data-i18n="serviceName">Service name</span><input name="name" maxlength="160" required value="<?= e(salon_value($editService, ['name', 'service_name', 'title'], '')) ?>"></label>
                    <label class="form-field"><span data-i18n="category">Category</span><input name="category" value="<?= e(salon_value($editService, ['category', 'type'], '')) ?>"></label>
                    <label class="form-field"><span data-i18n="price">Price</span><input name="price" type="number" step="0.01" min="0" required value="<?= e(salon_value($editService, ['price', 'cost', 'service_price'], '')) ?>"></label>
                    <label class="form-field"><span data-i18n="duration">Duration (minutes)</span><input name="duration" type="number" min="1" max="720" required value="<?= e(salon_value($editService, ['duration_minutes', 'duration', 'service_duration'], '30')) ?>"></label>
                    <label class="form-field form-field--wide"><span data-i18n="description">Description</span><textarea name="description" rows="3"><?= e(salon_value($editService, ['description', 'details'], '')) ?></textarea></label>
                    <label class="form-field form-field--wide"><span data-i18n="image">Image URL</span><input name="image" type="url" value="<?= e(salon_value($editService, ['image', 'image_url', 'photo'], '')) ?>"></label>
                </div>
                <div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Save</button><?php if ($editService): ?><a class="button button--outline" href="services.php" data-i18n="cancel">Cancel</a><?php endif; ?></div>
            </form>
        </section>
        <section class="dashboard-panel" style="margin-top:16px">
            <h2 data-i18n="services">Services</h2>
            <?php if ($services): ?><div class="dashboard-records">
                <?php foreach ($services as $service): $id = (int) salon_value($service, ['id', 'service_id'], 0); ?>
                    <article class="dashboard-record"><div><h3><?= e(salon_value($service, ['name', 'service_name', 'title'], 'Service')) ?></h3><p><?= e(format_price(salon_value($service, ['price', 'cost', 'service_price'], 0))) ?> · <?= e(service_duration_minutes($service)) ?> min</p></div>
                        <div class="dashboard-record__actions"><a class="button button--small button--outline" href="services.php?edit=<?= $id ?>" data-i18n="edit">Edit</a>
                            <form method="post" action="services.php" data-dashboard-submit data-confirm="Remove this service?" data-i18n-confirm="removeServiceConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="service_delete"><input type="hidden" name="record_id" value="<?= $id ?>"><button class="button button--small button--text" type="submit" data-i18n="delete">Delete</button></form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div><?php else: ?><p class="dashboard-empty" data-i18n="noServices">Services will be listed here soon.</p><?php endif; ?>
        </section>
    </div>
    <div>
        <section class="dashboard-form-card">
            <h2 data-i18n="packages">Packages</h2>
            <form method="post" action="services.php" data-dashboard-submit>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="package_save">
                <div class="dashboard-form-grid">
                    <label class="form-field form-field--wide"><span data-i18n="packageName">Package name</span><input name="package_name" maxlength="160" required></label>
                    <label class="form-field form-field--wide"><span data-i18n="selectServices">Choose two or more services</span><select name="service_ids[]" multiple size="5" required aria-label="Select services">
                        <?php foreach ($services as $service): ?><option value="<?= (int) salon_value($service, ['id', 'service_id'], 0) ?>"><?= e(salon_value($service, ['name', 'service_name'], 'Service')) ?> — <?= e(format_price(salon_value($service, ['price', 'cost'], 0))) ?></option><?php endforeach; ?>
                    </select></label>
                    <label class="form-field"><span data-i18n="packagePrice">Package price</span><input name="package_price" type="number" step="0.01" min="0" required></label>
                    <label class="form-field"><span data-i18n="description">Description</span><input name="package_description"></label>
                </div>
                <div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Save</button></div>
            </form>
            <?php if ($packages): ?><div class="dashboard-records" style="margin-top:16px"><?php foreach ($packages as $package): ?>
                <article class="dashboard-record"><div><h3><?= e(salon_value($package, ['name', 'package_name'], 'Package')) ?></h3><p><?= e(format_price(salon_value($package, ['price'], 0))) ?> · <?= count(dashboard_id_list(salon_value($package, ['service_ids'], []))) ?> services</p></div>
                    <form method="post" action="services.php" data-dashboard-submit data-confirm="Remove this package?" data-i18n-confirm="removePackageConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="package_delete"><input type="hidden" name="record_id" value="<?= (int) salon_value($package, ['id'], 0) ?>"><button class="button button--small button--text" type="submit" data-i18n="delete">Delete</button></form>
                </article>
            <?php endforeach; ?></div><?php endif; ?>
        </section>
    </div>
</section>
<?php endif; ?>
<?php dashboard_page_end(); ?>
