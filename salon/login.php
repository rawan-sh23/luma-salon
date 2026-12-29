<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/booking_helpers.php';
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Sign in — Luma';
$activePage = '';
$errorMessage = '';
$errorKey = '';
$email = trim((string) ($_POST['email'] ?? ''));
$registered = isset($_GET['registered']) && $_GET['registered'] === '1';

if (is_logged_in()) {
    header('Location: ' . authenticated_home_path());
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Your session expired. Refresh the page and try again.';
        $errorKey = 'sessionExpired';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $errorMessage = 'Enter a valid email address and password.';
            $errorKey = 'loginFieldsInvalid';
        } else {
            try {
                $pdo = get_db();
                $columns = db_table_columns($pdo, 'users');
                $emailColumn = db_pick_column($columns, ['email']);
                $passwordColumn = db_pick_column($columns, ['password', 'password_hash']);
                $idColumn = db_pick_column($columns, ['id', 'user_id']);
                if (!$emailColumn || !$passwordColumn || !$idColumn) {
                    throw new RuntimeException('The users table does not have the required login columns.');
                }
                $statement = $pdo->prepare('SELECT * FROM users WHERE `' . $emailColumn . '` = :email LIMIT 1');
                $statement->execute(['email' => $email]);
                $user = $statement->fetch();
                $isBanned = $user && filter_var(salon_value($user, ['is_banned'], false), FILTER_VALIDATE_BOOLEAN);
                if (!$user || $isBanned || !password_verify($password, (string) $user[$passwordColumn])) {
                    $errorMessage = 'The email or password is not correct.';
                    $errorKey = 'invalidCredentials';
                } else {
                    session_regenerate_id(true);
                    $role = (string) salon_value($user, ['role'], 'client');
                    $_SESSION['user_id'] = (int) $user[$idColumn];
                    $_SESSION['role'] = $role;
                    $_SESSION['user'] = [
                        'id' => (int) $user[$idColumn],
                        'name' => (string) salon_value($user, ['name', 'full_name', 'username'], ''),
                        'email' => (string) $user[$emailColumn],
                        'phone' => (string) salon_value($user, ['phone', 'phone_number'], ''),
                        'salon_id' => (int) salon_value($user, ['salon_id'], 0),
                        'role' => $role,
                    ];

                    header('Location: ' . authenticated_home_path($role));
                    exit;
                }
            } catch (PDOException $exception) {
                error_log('Account login database error: ' . $exception->getMessage());
                $errorMessage = 'Sign in is temporarily unavailable. Please try again.';
                $errorKey = 'loginUnavailable';
            } catch (RuntimeException $exception) {
                error_log('Account login error: ' . $exception->getMessage());
                $errorMessage = 'Sign in is unavailable because the user table is not ready.';
                $errorKey = 'usersTableUnavailable';
            }
        }
    }
}

require __DIR__ . '/includes/header.php';
?>
<section class="auth-section">
    <div class="auth-card reveal is-visible">
        <p class="eyebrow" data-i18n="welcomeBack">WELCOME BACK</p>
        <h1 data-i18n="signIn">Sign in</h1>
        <p class="auth-card__intro" data-i18n="loginIntro">Your favorite people and your next little moment are waiting.</p>
        <?php if ($registered): ?><p class="form-message form-message--success" role="status" data-i18n="accountCreated">Your account is ready. Sign in to continue.</p><?php endif; ?>
        <?php if ($errorMessage !== ''): ?><p class="form-message form-message--error" role="alert" data-i18n="<?= e($errorKey) ?>"><?= e($errorMessage) ?></p><?php endif; ?>
        <form method="post" action="login.php" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label class="form-field"><span data-i18n="emailAddress">Email address</span><input name="email" type="email" autocomplete="email" maxlength="190" required value="<?= e($email) ?>"></label>
            <label class="form-field"><span data-i18n="password">Password</span><input name="password" type="password" autocomplete="current-password" required></label>
            <button class="button button--plum" type="submit" data-i18n="signIn">Sign in</button>
        </form>
        <p class="auth-card__switch"><span data-i18n="newToLuma">New to Luma?</span> <a href="register.php" data-i18n="createAccount">Create your account</a></p>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
