<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/booking_helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Create your account — Luma';
$activePage = '';
$errorMessage = '';
$errorKey = '';
$name = trim((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$role = (string) ($_POST['role'] ?? 'client');
$salonName = trim((string) ($_POST['salon_name'] ?? ''));
$salonCity = trim((string) ($_POST['salon_city'] ?? ''));
$salonAddress = trim((string) ($_POST['salon_address'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Your session expired. Refresh the page and try again.';
        $errorKey = 'sessionExpired';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirmation = (string) ($_POST['password_confirmation'] ?? '');
        if (!in_array($role, ['client', 'salon_owner'], true)
            || $name === '' || strlen($name) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 190 || !preg_match('/^[0-9+().\-\s]{6,30}$/', $phone)) {
            $errorMessage = 'Check your name, email, and phone number.';
            $errorKey = 'accountFieldsInvalid';
        } elseif ($role === 'salon_owner' && ($salonName === '' || strlen($salonName) > 160
            || $salonCity === '' || strlen($salonCity) > 100 || strlen($salonAddress) > 255)) {
            $errorMessage = 'Enter a salon name and city to create your owner account.';
            $errorKey = 'salonFieldsInvalid';
        } elseif (strlen($password) < 8) {
            $errorMessage = 'Choose a password with at least 8 characters.';
            $errorKey = 'passwordTooShort';
        } elseif ($password !== $confirmation) {
            $errorMessage = 'The passwords do not match.';
            $errorKey = 'passwordMismatch';
        } else {
            try {
                $pdo = get_db();
                $columns = db_table_columns($pdo, 'users');
                $nameColumn = db_pick_column($columns, ['name', 'full_name', 'username']);
                $emailColumn = db_pick_column($columns, ['email']);
                $passwordColumn = db_pick_column($columns, ['password', 'password_hash']);
                $phoneColumn = db_pick_column($columns, ['phone', 'phone_number']);
                if (!$nameColumn || !$emailColumn || !$passwordColumn || !$phoneColumn || !in_array('role', $columns, true)) {
                    throw new RuntimeException('The users table does not have the required account columns.');
                }

                $duplicate = $pdo->prepare('SELECT 1 FROM users WHERE `' . $emailColumn . '` = :email LIMIT 1');
                $duplicate->execute(['email' => $email]);
                if ($duplicate->fetchColumn()) {
                    $errorMessage = 'An account with this email already exists.';
                    $errorKey = 'emailAlreadyRegistered';
                } else {
                    $pdo->beginTransaction();
                    $values = [
                        $nameColumn => $name,
                        $emailColumn => $email,
                        $passwordColumn => password_hash($password, PASSWORD_DEFAULT),
                        'role' => $role,
                        $phoneColumn => $phone,
                    ];
                    $userId = db_insert_record($pdo, 'users', $values, [$nameColumn, $emailColumn, $passwordColumn, 'role']);
                    if ($role === 'salon_owner') {
                        $salonColumns = db_table_columns($pdo, 'salons');
                        if (!in_array('salon_id', $columns, true)
                            || !in_array('owner_id', $salonColumns, true)
                            || !in_array('name', $salonColumns, true)) {
                            throw new RuntimeException('The salons table does not have the required owner columns.');
                        }
                        $salonId = db_insert_record($pdo, 'salons', [
                            'owner_id' => (int) $userId,
                            'name' => $salonName,
                            'city' => $salonCity,
                            'address' => $salonAddress,
                        ], ['owner_id', 'name']);
                        $link = $pdo->prepare('UPDATE users SET salon_id = :salon_id WHERE id = :user_id');
                        $link->execute(['salon_id' => (int) $salonId, 'user_id' => (int) $userId]);
                    }
                    $pdo->commit();
                    header('Location: login.php?registered=1');
                    exit;
                }
            } catch (PDOException $exception) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Account registration database error: ' . $exception->getMessage());
                $errorMessage = 'We could not create your account right now. Please try again.';
                $errorKey = 'registrationUnavailable';
            } catch (RuntimeException $exception) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Account registration error: ' . $exception->getMessage());
                $errorMessage = 'Account registration is unavailable because the account tables are not ready.';
                $errorKey = 'accountTablesUnavailable';
            }
        }
    }
}

require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
    <div class="auth-card reveal is-visible">
        <p class="eyebrow" data-i18n="joinLuma">A LITTLE MORE YOU-TIME</p>
        <h1 data-i18n="createAccount">Create your account</h1>
        <p class="auth-card__intro" data-i18n="registerIntro">Save your favorites and keep every appointment in one lovely place.</p>
        <?php if ($errorMessage !== ''): ?><p class="form-message form-message--error" role="alert" data-i18n="<?= e($errorKey) ?>"><?= e($errorMessage) ?></p><?php endif; ?>
        <form method="post" action="register.php" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label class="form-field"><span data-i18n="accountType">Account type</span>
                <select name="role" data-account-role>
                    <option value="client" <?= $role === 'client' ? 'selected' : '' ?> data-i18n="clientAccount">Client</option>
                    <option value="salon_owner" <?= $role === 'salon_owner' ? 'selected' : '' ?> data-i18n="salonOwnerAccount">Salon owner</option>
                </select>
            </label>
            <label class="form-field"><span data-i18n="fullName">Full name</span><input name="name" type="text" autocomplete="name" maxlength="160" required value="<?= e($name) ?>"></label>
            <label class="form-field"><span data-i18n="emailAddress">Email address</span><input name="email" type="email" autocomplete="email" maxlength="190" required value="<?= e($email) ?>"></label>
            <label class="form-field"><span data-i18n="phoneNumber">Phone number</span><input name="phone" type="tel" autocomplete="tel" maxlength="30" required value="<?= e($phone) ?>"></label>
            <fieldset class="form-stack" data-owner-fields>
                <legend data-i18n="salonDetailsForOwners">Salon details (for owners)</legend>
                <label class="form-field"><span data-i18n="salonName">Salon name</span><input name="salon_name" type="text" maxlength="160" value="<?= e($salonName) ?>"></label>
                <label class="form-field"><span data-i18n="city">City or area</span><input name="salon_city" type="text" maxlength="100" value="<?= e($salonCity) ?>"></label>
                <label class="form-field"><span data-i18n="address">Address</span><input name="salon_address" type="text" maxlength="255" value="<?= e($salonAddress) ?>"></label>
            </fieldset>
            <label class="form-field"><span data-i18n="password">Password</span><input name="password" type="password" autocomplete="new-password" minlength="8" required></label>
            <label class="form-field"><span data-i18n="confirmPassword">Confirm password</span><input name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required></label>
            <button class="button button--plum" type="submit" data-i18n="createAccount">Create your account</button>
        </form>
        <p class="auth-card__switch"><span data-i18n="alreadyMember">Already have an account?</span> <a href="login.php" data-i18n="signIn">Sign in</a></p>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
