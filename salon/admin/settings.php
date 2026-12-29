<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_helpers.php';
$context = admin_context();
$pageTitle = 'Global settings';
$activePage = 'settings';
$pdo = $context['pdo'];
$values = ['site_name' => 'Luma', 'platform_fee_percent' => '0', 'support_email' => ''];
$error = '';
if ($pdo instanceof PDO) {
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your form expired. Refresh and try again.');
            }
            $siteName = trim((string) ($_POST['site_name'] ?? ''));
            $fee = trim((string) ($_POST['platform_fee_percent'] ?? ''));
            $supportEmail = trim((string) ($_POST['support_email'] ?? ''));
            if ($siteName === '' || !is_numeric($fee) || (float) $fee < 0 || (float) $fee > 100
                || ($supportEmail !== '' && !filter_var($supportEmail, FILTER_VALIDATE_EMAIL))) {
                throw new RuntimeException('Enter a site name, a fee between 0 and 100, and a valid support email.');
            }
            $save = $pdo->prepare(
                'INSERT INTO global_settings (setting_key, setting_value) VALUES (:setting_key, :setting_value)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach ([
                'site_name' => $siteName,
                'platform_fee_percent' => number_format((float) $fee, 2, '.', ''),
                'support_email' => $supportEmail,
            ] as $key => $value) {
                $save->execute(['setting_key' => $key, 'setting_value' => $value]);
            }
            dashboard_flash('success', 'Global settings saved.');
            header('Location: settings.php');
            exit;
        }
        $rows = $pdo->query('SELECT setting_key, setting_value FROM global_settings')->fetchAll();
        foreach ($rows as $row) {
            if (array_key_exists($row['setting_key'], $values)) {
                $values[$row['setting_key']] = (string) $row['setting_value'];
            }
        }
    } catch (PDOException $exception) {
        error_log('Admin settings database error: ' . $exception->getMessage());
        $error = 'Global settings could not be loaded. Apply the database migration and try again.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}
require __DIR__ . '/header.php';
dashboard_show_flash();
?>
<?php if ($context['error'] !== ''): ?><div class="dashboard-alert" role="alert"><?= e($context['error']) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="dashboard-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="dashboard-form-card">
    <h2 data-i18n="globalSettings">Global settings</h2>
    <p class="dashboard-heading__description" data-i18n="platformData">Platform data</p>
    <form method="post" class="dashboard-form-grid" data-dashboard-submit>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label class="form-field"><span data-i18n="siteName">Site name</span><input name="site_name" value="<?= e($values['site_name']) ?>" required></label>
        <label class="form-field"><span data-i18n="platformFee">Platform fee (%)</span><input type="number" name="platform_fee_percent" min="0" max="100" step="0.01" value="<?= e($values['platform_fee_percent']) ?>" required></label>
        <label class="form-field"><span data-i18n="supportEmail">Support email</span><input type="email" name="support_email" value="<?= e($values['support_email']) ?>"></label>
        <div class="dashboard-form-actions form-field--wide"><button class="button button--primary" type="submit" data-i18n="save">Save</button></div>
    </form>
</section>
<?php require __DIR__ . '/footer.php'; ?>
