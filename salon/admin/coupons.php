<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_helpers.php';
$context = admin_context();
$pageTitle = 'All coupons';
$activePage = 'coupons';
$coupons = $context['pdo'] instanceof PDO ? $context['pdo']->query(
    'SELECT c.*, s.name AS salon_name FROM coupons c LEFT JOIN salons s ON s.id = c.salon_id ORDER BY c.created_at DESC LIMIT 500'
)->fetchAll() : [];
require __DIR__ . '/header.php';
?>
<?php if ($context['error'] !== ''): ?><div class="dashboard-alert" role="alert"><?= e($context['error']) ?></div><?php endif; ?>
<section class="dashboard-panel">
    <h2 data-i18n="allCoupons">All coupons</h2>
    <?php if (!$coupons): ?><div class="dashboard-empty" data-i18n="adminNoCoupons">No coupons found.</div><?php else: ?>
    <div class="dashboard-table-wrap"><table class="dashboard-table">
        <thead><tr><th data-i18n="couponCode">Code</th><th data-i18n="salonName">Salon</th><th data-i18n="discount">Discount</th><th data-i18n="validUntil">Valid until</th><th data-i18n="usageCount">Usage</th><th data-i18n="status">Status</th></tr></thead>
        <tbody><?php foreach ($coupons as $coupon): ?><tr>
            <td><?= e($coupon['code']) ?></td><td><?= e($coupon['salon_name'] ?? '') ?></td>
            <td><?= e($coupon['discount_value']) ?><?= ($coupon['discount_type'] ?? 'percentage') === 'percentage' ? '%' : ' ILS' ?></td>
            <td><?= e($coupon['valid_until']) ?></td><td><?= (int) $coupon['used_count'] ?> / <?= (int) $coupon['usage_limit'] ?></td>
            <td><span data-i18n="<?= (int) ($coupon['is_active'] ?? 0) === 1 ? 'active' : 'inactive' ?>"><?= (int) ($coupon['is_active'] ?? 0) === 1 ? 'Active' : 'Inactive' ?></span></td>
        </tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
