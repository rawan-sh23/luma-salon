<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

function current_user_id(): ?int
{
    return is_logged_in() ? (int) $_SESSION['user_id'] : null;
}

function current_user(): array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function current_user_role(): ?string
{
    $role = $_SESSION['user']['role'] ?? $_SESSION['role'] ?? null;
    return is_string($role) ? $role : null;
}

function refresh_session_account(): bool
{
    if (!is_logged_in()) {
        return false;
    }

    $statement = get_db()->prepare(
        'SELECT id, name, email, phone, role, salon_id, is_banned FROM users WHERE id = :user_id LIMIT 1'
    );
    $statement->execute(['user_id' => current_user_id()]);
    $account = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$account || (int) $account['is_banned'] === 1) {
        $_SESSION = [];
        return false;
    }

    $_SESSION['role'] = $account['role'];
    $_SESSION['user'] = array_merge(current_user(), $account);
    return true;
}

function require_role(string $role): void
{
    require_roles($role);
}

function require_roles(string|array $roles, string $loginPath = 'login.php'): void
{
    if (!is_logged_in()) {
        header('Location: ' . $loginPath);
        exit;
    }

    try {
        if (!refresh_session_account()) {
            header('Location: ' . $loginPath);
            exit;
        }
    } catch (PDOException $exception) {
        error_log('Role verification database error: ' . $exception->getMessage());
        http_response_code(503);
        exit('Account verification is temporarily unavailable.');
    }

    $allowedRoles = is_array($roles) ? $roles : [$roles];
    if (!in_array(current_user_role(), $allowedRoles, true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

function authenticated_home_path(?string $role = null): string
{
    $role = $role ?? current_user_role();
    return match ($role) {
        'admin' => 'admin/index.php',
        'salon_owner' => 'dashboard/index.php',
        default => 'index.php',
    };
}
