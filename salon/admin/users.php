<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_helpers.php';
$context = admin_context();
$pageTitle = 'Manage users';
$activePage = 'users';
$pdo = $context['pdo'];
$selfId = (int) current_user_id();

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!dashboard_csrf_post()) {
        dashboard_flash('error', 'Your form expired. Refresh and try again.');
    } else {
        try {
            $action = (string) ($_POST['action'] ?? '');
            $userId = (int) ($_POST['user_id'] ?? 0);
            if ($action === 'create') {
                $name = trim((string) ($_POST['name'] ?? ''));
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                $password = (string) ($_POST['password'] ?? '');
                $role = (string) ($_POST['role'] ?? 'client');
                if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8
                    || !in_array($role, ['client', 'salon_owner', 'admin'], true)) {
                    throw new RuntimeException('Enter a valid name, email, password (8+ characters), and role.');
                }
                $pdo->beginTransaction();
                $insert = $pdo->prepare(
                    'INSERT INTO users (name, email, phone, password_hash, role, salon_id, is_banned)
                     VALUES (:name, :email, :phone, :password_hash, :role, NULL, 0)'
                );
                $insert->execute([
                    'name' => $name, 'email' => $email, 'phone' => trim((string) ($_POST['phone'] ?? '')),
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role,
                ]);
                $newUserId = (int) $pdo->lastInsertId();
                $salonId = (int) ($_POST['salon_id'] ?? 0);
                if ($role === 'salon_owner' && $salonId > 0) {
                    admin_assign_salon_owner($pdo, $salonId, $newUserId);
                } elseif ($role === 'salon_owner') {
                    throw new RuntimeException('A salon owner must be assigned to a salon.');
                }
                $pdo->commit();
                dashboard_flash('success', 'User created.');
            } elseif (in_array($action, ['update', 'ban', 'unban', 'delete'], true)) {
                $pdo->beginTransaction();
                $lookup = $pdo->prepare('SELECT id, role, salon_id, COALESCE(is_banned, 0) AS is_banned FROM users WHERE id = :id FOR UPDATE');
                $lookup->execute(['id' => $userId]);
                $existing = $lookup->fetch();
                if (!$existing) {
                    throw new RuntimeException('User not found.');
                }
                $role = (string) $existing['role'];
                if ($userId === $selfId && in_array($action, ['ban', 'delete'], true)) {
                    throw new RuntimeException('You cannot ban or remove your own administrator account.');
                }
                if ($role === 'admin' && in_array($action, ['ban', 'delete'], true)
                    && !admin_has_other_active_admin($pdo, $userId)) {
                    throw new RuntimeException('Keep at least one active administrator account.');
                }
                if ($action === 'ban' || $action === 'unban') {
                    $update = $pdo->prepare('UPDATE users SET is_banned = :is_banned WHERE id = :id');
                    $update->execute(['is_banned' => $action === 'ban' ? 1 : 0, 'id' => $userId]);
                    dashboard_flash('success', $action === 'ban' ? 'User banned.' : 'User unbanned.');
                } elseif ($action === 'update') {
                    if ($userId === $selfId && ($_POST['role'] ?? $role) !== 'admin') {
                        throw new RuntimeException('You cannot change your own administrator role.');
                    }
                    $newRole = (string) ($_POST['role'] ?? 'client');
                    $salonId = (int) ($_POST['salon_id'] ?? 0);
                    if (!in_array($newRole, ['client', 'salon_owner', 'admin'], true)) {
                        throw new RuntimeException('Invalid user role.');
                    }
                    if ($role === 'admin' && $newRole !== 'admin' && !admin_has_other_active_admin($pdo, $userId)) {
                        throw new RuntimeException('Keep at least one active administrator account.');
                    }
                    if ($role === 'salon_owner' && $newRole !== 'salon_owner') {
                        admin_detach_owned_salons($pdo, $userId);
                    }
                    if ($newRole === 'salon_owner') {
                        if ($salonId < 1) {
                            throw new RuntimeException('A salon owner must be assigned to a salon.');
                        }
                        $setOwnerRole = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                        $setOwnerRole->execute(['role' => $newRole, 'id' => $userId]);
                        admin_assign_salon_owner($pdo, $salonId, $userId);
                    } else {
                        $detach = $pdo->prepare('UPDATE users SET salon_id = NULL WHERE id = :id');
                        $detach->execute(['id' => $userId]);
                    }
                    if ($newRole !== 'salon_owner') {
                        $update = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                        $update->execute(['role' => $newRole, 'id' => $userId]);
                    }
                    dashboard_flash('success', 'User updated.');
                } else {
                    $reviewCheck = $pdo->prepare('SELECT COUNT(*) FROM reviews WHERE user_id = :user_id');
                    $reviewCheck->execute(['user_id' => $userId]);
                    if ((int) $reviewCheck->fetchColumn() > 0) {
                        throw new RuntimeException('This user has reviews and cannot be removed. Ban the account instead.');
                    }
                    if ($role === 'salon_owner') {
                        admin_detach_owned_salons($pdo, $userId);
                    }
                    $delete = $pdo->prepare('DELETE FROM users WHERE id = :id');
                    $delete->execute(['id' => $userId]);
                    dashboard_flash('success', 'User removed.');
                }
                $pdo->commit();
            } else {
                throw new RuntimeException('Unsupported user action.');
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            dashboard_flash('error', $exception->getMessage());
        }
    }
    header('Location: users.php');
    exit;
}

$users = [];
$salons = [];
if ($pdo instanceof PDO) {
    $users = $pdo->query('SELECT id, name, email, phone, role, salon_id, COALESCE(is_banned, 0) AS is_banned, created_at FROM users ORDER BY created_at DESC')->fetchAll();
    $salons = $pdo->query('SELECT id, name, owner_id FROM salons ORDER BY name')->fetchAll();
}
require __DIR__ . '/header.php';
dashboard_show_flash();
?>
<?php if ($context['error'] !== ''): ?><div class="dashboard-alert" role="alert"><?= e($context['error']) ?></div><?php endif; ?>
<section class="dashboard-form-card" style="margin-bottom:20px">
    <h2 data-i18n="addUser">Add user</h2>
    <form method="post" class="dashboard-form-grid" data-dashboard-submit>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create">
        <label class="form-field"><span data-i18n="name">Name</span><input name="name" required></label>
        <label class="form-field"><span data-i18n="emailLabel">Email</span><input type="email" name="email" required></label>
        <label class="form-field"><span data-i18n="userPhone">Phone number</span><input name="phone"></label>
        <label class="form-field"><span data-i18n="password">Password</span><input type="password" name="password" minlength="8" required></label>
        <label class="form-field"><span data-i18n="role">Role</span><select name="role"><option value="client" data-i18n="roleClient">Client</option><option value="salon_owner" data-i18n="roleSalonOwner">Salon owner</option><option value="admin" data-i18n="roleAdmin">Administrator</option></select></label>
        <label class="form-field"><span data-i18n="salonName">Salon assignment (owner only)</span><select name="salon_id"><option value="0" data-i18n="chooseOwner">Choose owner/salon</option><?php foreach ($salons as $salon): ?><option value="<?= (int) $salon['id'] ?>" <?= localized_text_attributes($salon, ['name'], (string) $salon['name']) ?>><?= e($salon['name']) ?></option><?php endforeach; ?></select></label>
        <div class="dashboard-form-actions form-field--wide"><button class="button button--primary" type="submit" data-i18n="addUser">Add user</button></div>
    </form>
</section>
<section class="dashboard-panel">
    <h2 data-i18n="manageUsers">Manage users</h2>
    <?php if (!$users): ?><div class="dashboard-empty" data-i18n="adminNoUsers">No users found.</div><?php else: ?>
    <div class="dashboard-table-wrap"><table class="dashboard-table">
        <thead><tr><th data-i18n="name">Name</th><th data-i18n="emailLabel">Email</th><th data-i18n="role">Role</th><th data-i18n="salonName">Salon</th><th data-i18n="accountStatus">Status</th><th data-i18n="actions">Actions</th></tr></thead>
        <tbody><?php foreach ($users as $user): ?>
            <tr>
                <td><?= e($user['name']) ?></td><td><?= e($user['email']) ?></td>
                <td>
                    <form method="post" data-admin-inline data-dashboard-submit>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                        <select name="role" aria-label="User role">
                            <?php foreach (['client' => 'roleClient', 'salon_owner' => 'roleSalonOwner', 'admin' => 'roleAdmin'] as $roleOption => $translation): ?><option value="<?= e($roleOption) ?>" data-i18n="<?= e($translation) ?>" <?= $user['role'] === $roleOption ? 'selected' : '' ?>><?= e($roleOption) ?></option><?php endforeach; ?>
                        </select>
                        <select name="salon_id" aria-label="Salon assignment"><option value="0" data-i18n="unassigned">Unassigned</option><?php foreach ($salons as $salon): ?><option value="<?= (int) $salon['id'] ?>" <?= (int) ($user['salon_id'] ?? 0) === (int) $salon['id'] ? 'selected' : '' ?> <?= localized_text_attributes($salon, ['name'], (string) $salon['name']) ?>><?= e($salon['name']) ?></option><?php endforeach; ?></select>
                        <button class="button button--small button--primary" type="submit" data-i18n="save">Save</button>
                    </form>
                </td>
                <td><?php
                    $userSalon = '';
                    foreach ($salons as $salon) {
                        if ((int) ($user['salon_id'] ?? 0) === (int) $salon['id']) { $userSalon = (string) $salon['name']; break; }
                    }
                    echo e($user['role'] === 'admin' ? '—' : ($userSalon ?: 'Unassigned'));
                ?></td>
                <td><span class="status-badge" data-i18n="<?= (int) $user['is_banned'] === 1 ? 'banned' : 'active' ?>"><?= (int) $user['is_banned'] === 1 ? 'Banned' : 'Active' ?></span></td>
                <td>
                    <?php if ((int) $user['id'] !== $selfId): ?>
                        <form method="post" data-admin-inline data-dashboard-submit><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>"><input type="hidden" name="action" value="<?= (int) $user['is_banned'] === 1 ? 'unban' : 'ban' ?>"><button class="button button--small button--outline" type="submit" data-i18n="<?= (int) $user['is_banned'] === 1 ? 'unban' : 'ban' ?>"><?= (int) $user['is_banned'] === 1 ? 'Unban' : 'Ban' ?></button></form>
                        <form method="post" data-admin-inline data-dashboard-submit data-confirm="Remove this user permanently?" data-i18n-confirm="removeUserConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>"><input type="hidden" name="action" value="delete"><button class="button button--small button--outline" type="submit" data-i18n="removeUser">Remove</button></form>
                    <?php else: ?><span aria-label="Current administrator">You</span><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
