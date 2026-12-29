<?php
declare(strict_types=1);

require_once __DIR__ . '/dashboard_helpers.php';

function admin_require_access(): void
{
    if (!is_logged_in()) {
        header('Location: ../login.php');
        exit;
    }

    try {
        if (!refresh_session_account()) {
            header('Location: ../login.php');
            exit;
        }
    } catch (PDOException $exception) {
        error_log('Admin access database error: ' . $exception->getMessage());
        http_response_code(503);
        exit('The admin area is temporarily unavailable.');
    }

    if (current_user_role() === 'salon_owner') {
        header('Location: ../dashboard/index.php');
        exit;
    }

    if (current_user_role() !== 'admin') {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

function admin_context(): array
{
    admin_require_access();
    try {
        return ['pdo' => get_db(), 'error' => ''];
    } catch (PDOException $exception) {
        error_log('Admin database error: ' . $exception->getMessage());
        return ['pdo' => null, 'error' => 'The platform database is unavailable.'];
    }
}

function admin_assign_salon_owner(PDO $pdo, int $salonId, ?int $ownerId): void
{
    $salonStatement = $pdo->prepare('SELECT owner_id FROM salons WHERE id = :salon_id FOR UPDATE');
    $salonStatement->execute(['salon_id' => $salonId]);
    $currentOwnerId = $salonStatement->fetchColumn();
    if ($currentOwnerId === false) {
        throw new RuntimeException('Salon not found.');
    }

    if ($ownerId !== null) {
        $userStatement = $pdo->prepare('SELECT role, salon_id FROM users WHERE id = :user_id FOR UPDATE');
        $userStatement->execute(['user_id' => $ownerId]);
        $owner = $userStatement->fetch(PDO::FETCH_ASSOC);
        if (!$owner || $owner['role'] !== 'salon_owner') {
            throw new RuntimeException('Choose an active salon-owner account.');
        }
        $previousSalonId = (int) ($owner['salon_id'] ?? 0);
        if ($previousSalonId > 0 && $previousSalonId !== $salonId) {
            $ownedSalon = $pdo->prepare('SELECT id FROM salons WHERE id = :salon_id AND owner_id = :owner_id FOR UPDATE');
            $ownedSalon->execute(['salon_id' => $previousSalonId, 'owner_id' => $ownerId]);
            if ($ownedSalon->fetchColumn() === false) {
                throw new RuntimeException('This owner is already linked to another salon.');
            }
            $detachSalon = $pdo->prepare('UPDATE salons SET owner_id = NULL WHERE id = :salon_id AND owner_id = :owner_id');
            $detachSalon->execute(['salon_id' => $previousSalonId, 'owner_id' => $ownerId]);
            $clearLink = $pdo->prepare('UPDATE users SET salon_id = NULL WHERE id = :user_id');
            $clearLink->execute(['user_id' => $ownerId]);
        }
    }

    $previousOwnerId = (int) $currentOwnerId;
    if ($previousOwnerId > 0 && $previousOwnerId !== $ownerId) {
        $detach = $pdo->prepare(
            'UPDATE users SET salon_id = NULL WHERE id = :user_id AND salon_id = :salon_id'
        );
        $detach->execute(['user_id' => $previousOwnerId, 'salon_id' => $salonId]);
    }

    if ($ownerId !== null) {
        $clearDuplicateLinks = $pdo->prepare(
            'UPDATE users SET salon_id = NULL WHERE role = :role AND salon_id = :salon_id AND id <> :owner_id'
        );
        $clearDuplicateLinks->execute(['role' => 'salon_owner', 'salon_id' => $salonId, 'owner_id' => $ownerId]);
        $clearExtraOwnership = $pdo->prepare(
            'UPDATE salons SET owner_id = NULL WHERE owner_id = :owner_id AND id <> :salon_id'
        );
        $clearExtraOwnership->execute(['owner_id' => $ownerId, 'salon_id' => $salonId]);
    } else {
        $clearLinks = $pdo->prepare(
            'UPDATE users SET salon_id = NULL WHERE role = :role AND salon_id = :salon_id'
        );
        $clearLinks->execute(['role' => 'salon_owner', 'salon_id' => $salonId]);
    }

    $updateSalon = $pdo->prepare('UPDATE salons SET owner_id = :owner_id WHERE id = :salon_id');
    $updateSalon->execute(['owner_id' => $ownerId, 'salon_id' => $salonId]);
    if ($ownerId !== null) {
        $linkOwner = $pdo->prepare('UPDATE users SET salon_id = :salon_id WHERE id = :user_id');
        $linkOwner->execute(['salon_id' => $salonId, 'user_id' => $ownerId]);
    }
}

function admin_detach_owned_salons(PDO $pdo, int $userId): void
{
    $statement = $pdo->prepare('SELECT id FROM salons WHERE owner_id = :owner_id FOR UPDATE');
    $statement->execute(['owner_id' => $userId]);
    $salonIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    if ($salonIds) {
        $clearSalons = $pdo->prepare('UPDATE salons SET owner_id = NULL WHERE owner_id = :owner_id');
        $clearSalons->execute(['owner_id' => $userId]);
    }
    $clearUser = $pdo->prepare('UPDATE users SET salon_id = NULL WHERE id = :user_id');
    $clearUser->execute(['user_id' => $userId]);
}

function admin_has_other_active_admin(PDO $pdo, int $userId): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM users
         WHERE role = :role AND COALESCE(is_banned, 0) = 0 AND id <> :user_id'
    );
    $statement->execute(['role' => 'admin', 'user_id' => $userId]);
    return (int) $statement->fetchColumn() > 0;
}

