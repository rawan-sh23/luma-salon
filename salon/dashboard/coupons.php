<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Coupons';
$coupons = [];
$editCoupon = [];
$errorMessage = '';

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        $columns = db_table_columns($pdo, 'coupons');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your session expired. Refresh and try again.');
            }
            $action = (string) ($_POST['action'] ?? '');
            $recordId = (int) ($_POST['record_id'] ?? 0);
            if ($action === 'delete') {
                dashboard_delete_scoped($pdo, 'coupons', $recordId, $salonId);
            } elseif ($action === 'save') {
                $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
                $discount = filter_var($_POST['discount'] ?? null, FILTER_VALIDATE_FLOAT);
                $maxUses = filter_var($_POST['max_uses'] ?? null, FILTER_VALIDATE_INT);
                $expiry = trim((string) ($_POST['expires_at'] ?? ''));
                if (!preg_match('/^[A-Z0-9_-]{3,80}$/', $code) || $discount === false || $discount <= 0 || $discount > 100
                    || $maxUses === false || $maxUses < 0
                    || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
                    throw new RuntimeException('Enter a valid coupon code, discount up to 100%, expiry date, and usage limit.');
                }
                $fields = [
                    [['code', 'coupon_code'], $code],
                    [['discount_value', 'discount', 'discount_percentage', 'discount_percent', 'amount'], $discount],
                    [['discount_type', 'type'], 'percentage'],
                    [['valid_until', 'expires_at', 'end_date'], $expiry],
                    [['usage_limit', 'max_uses'], $maxUses],
                    [['is_active', 'active'], 1],
                    [['status'], 'active'],
                    [['used_count', 'usage_count', 'times_used'], 0],
                ];
                foreach ([['code', 'coupon_code'], ['discount_value', 'discount', 'discount_percentage', 'discount_percent'], ['valid_until', 'expires_at', 'end_date'], ['usage_limit', 'max_uses']] as $required) {
                    if (!db_pick_column($columns, $required)) {
                        throw new RuntimeException('The coupons table is missing a required coupon field.');
                    }
                }
                if ($recordId > 0) {
                    $codeColumn = db_pick_column($columns, ['code', 'coupon_code']);
                    $idColumn = db_pick_column($columns, dashboard_primary_key_candidates('coupons'));
                    if ($codeColumn && $idColumn) {
                        $duplicate = $pdo->prepare(
                            'SELECT 1 FROM coupons WHERE UPPER(`' . $codeColumn . '`) = :code
                             AND `' . $idColumn . '` <> :record_id AND salon_id = :salon_id LIMIT 1'
                        );
                        $duplicate->execute(['code' => $code, 'record_id' => $recordId, 'salon_id' => $salonId]);
                        if ($duplicate->fetchColumn()) {
                            throw new RuntimeException('That coupon code is already in use.');
                        }
                    }
                    $fields = array_values(array_filter(
                        $fields,
                        static fn (array $field): bool => !in_array('used_count', $field[0], true)
                            && !in_array('usage_count', $field[0], true)
                            && !in_array('times_used', $field[0], true)
                    ));
                    dashboard_update_scoped($pdo, 'coupons', $recordId, $salonId, $fields);
                } else {
                    $codeColumn = db_pick_column($columns, ['code', 'coupon_code']);
                    if ($codeColumn) {
                        $duplicate = $pdo->prepare(
                            'SELECT 1 FROM coupons WHERE UPPER(`' . $codeColumn . '`) = :code AND salon_id = :salon_id LIMIT 1'
                        );
                        $duplicate->execute(['code' => $code, 'salon_id' => $salonId]);
                        if ($duplicate->fetchColumn()) {
                            throw new RuntimeException('That coupon code is already in use.');
                        }
                    }
                    dashboard_insert_values($pdo, 'coupons', $salonId, $fields);
                }
            } else {
                throw new RuntimeException('Unsupported coupon action.');
            }
            dashboard_flash('success', $action === 'delete' ? 'Coupon removed.' : 'Coupon saved.');
            header('Location: coupons.php');
            exit;
        }
        $coupons = dashboard_records($pdo, 'coupons', $salonId, 'id DESC', 200);
        $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
        foreach ($coupons as $coupon) {
            if ((int) salon_value($coupon, ['id', 'coupon_id'], 0) === $editId) {
                $editCoupon = $coupon;
                break;
            }
        }
    } catch (PDOException $exception) {
        error_log('Dashboard coupons error: ' . $exception->getMessage());
        $errorMessage = 'Coupons could not be loaded or saved.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }
}

dashboard_page_start($pageTitle, 'coupons', $context);
dashboard_show_flash();
if ($errorMessage !== ''): ?><p class="dashboard-alert" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if ($context['error'] === ''): ?>
<section class="dashboard-grid">
    <section class="dashboard-form-card"><h2 data-i18n="<?= $editCoupon ? 'editCoupon' : 'createCoupon' ?>"><?= $editCoupon ? 'Edit coupon' : 'Create a coupon' ?></h2>
        <form method="post" action="coupons.php" data-dashboard-submit>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save">
            <input type="hidden" name="record_id" value="<?= (int) salon_value($editCoupon, ['id', 'coupon_id'], 0) ?>">
            <div class="dashboard-form-grid">
                <label class="form-field"><span data-i18n="couponCode">Coupon code</span><input name="code" maxlength="80" required value="<?= e(salon_value($editCoupon, ['code', 'coupon_code'], '')) ?>"></label>
                <label class="form-field"><span data-i18n="discountPercent">Discount %</span><input name="discount" type="number" step="0.01" min="0.01" max="100" required value="<?= e(salon_value($editCoupon, ['discount_value', 'discount', 'discount_percentage', 'discount_percent'], '')) ?>"></label>
                <label class="form-field"><span data-i18n="expiryDate">Expiry date</span><input name="expires_at" type="date" min="<?= e(date('Y-m-d')) ?>" required value="<?= e(substr((string) salon_value($editCoupon, ['valid_until', 'expires_at', 'end_date'], ''), 0, 10)) ?>"></label>
                <label class="form-field"><span data-i18n="maxUses">Maximum uses (0 = unlimited)</span><input name="max_uses" type="number" min="0" value="<?= e(salon_value($editCoupon, ['usage_limit', 'max_uses'], 0)) ?>" required></label>
            </div>
            <div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="save">Save</button><?php if ($editCoupon): ?><a href="coupons.php" class="button button--outline" data-i18n="cancel">Cancel</a><?php endif; ?></div>
        </form>
    </section>
    <section class="dashboard-panel"><h2 data-i18n="coupons">Coupons</h2>
        <?php if ($coupons): ?><div class="dashboard-records"><?php foreach ($coupons as $coupon): ?>
            <article class="dashboard-record"><div><h3><?= e(salon_value($coupon, ['code', 'coupon_code'], 'Coupon')) ?> · <?= e(salon_value($coupon, ['discount_value', 'discount', 'discount_percentage', 'discount_percent'], 0)) ?>%</h3><p><?= e(salon_value($coupon, ['valid_until', 'expires_at', 'end_date'], '')) ?> · <?= e(salon_value($coupon, ['used_count', 'usage_count', 'times_used'], 0)) ?>/<?= e(salon_value($coupon, ['usage_limit', 'max_uses'], '∞')) ?></p></div>
                <div class="dashboard-record__actions"><a href="coupons.php?edit=<?= (int) salon_value($coupon, ['id', 'coupon_id'], 0) ?>" class="button button--small button--outline" data-i18n="edit">Edit</a><form method="post" action="coupons.php" data-dashboard-submit data-confirm="Remove this coupon?" data-i18n-confirm="removeCouponConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="record_id" value="<?= (int) salon_value($coupon, ['id', 'coupon_id'], 0) ?>"><button class="button button--small button--text" type="submit" data-i18n="delete">Delete</button></form></div>
            </article>
        <?php endforeach; ?></div><?php else: ?><p class="dashboard-empty" data-i18n="noCoupons">Create a coupon to offer a little treat.</p><?php endif; ?>
    </section>
</section>
<?php endif; ?>
<?php dashboard_page_end(); ?>
