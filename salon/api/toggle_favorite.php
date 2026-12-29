<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Unsupported request method.']);
    exit;
}
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Sign in to save favorite salons.']);
    exit;
}
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['error' => 'Your session expired. Refresh and try again.']);
    exit;
}
$salonId = filter_var($_POST['salon_id'] ?? null, FILTER_VALIDATE_INT);
if (!$salonId || $salonId < 1) {
    http_response_code(400);
    echo json_encode(['error' => 'Choose a valid salon.']);
    exit;
}

try {
    $pdo = get_db();
    $columns = db_table_columns($pdo, 'favorites');
    if (!in_array('user_id', $columns, true) || !in_array('salon_id', $columns, true)) {
        throw new RuntimeException('The favorites table is missing required columns.');
    }
    $salonStatement = $pdo->prepare('SELECT id FROM salons WHERE id = :salon_id');
    $salonStatement->execute(['salon_id' => $salonId]);
    if (!$salonStatement->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['error' => 'Salon not found.']);
        exit;
    }

    $favoriteStatement = $pdo->prepare(
        'SELECT 1 FROM favorites WHERE user_id = :user_id AND salon_id = :salon_id LIMIT 1'
    );
    $favoriteStatement->execute(['user_id' => current_user_id(), 'salon_id' => $salonId]);
    if ($favoriteStatement->fetchColumn()) {
        $remove = $pdo->prepare('DELETE FROM favorites WHERE user_id = :user_id AND salon_id = :salon_id');
        $remove->execute(['user_id' => current_user_id(), 'salon_id' => $salonId]);
        $favorite = false;
    } else {
        db_insert_record($pdo, 'favorites', ['user_id' => current_user_id(), 'salon_id' => $salonId], ['user_id', 'salon_id']);
        $favorite = true;
    }

    echo json_encode(['favorite' => $favorite], JSON_THROW_ON_ERROR);
} catch (PDOException $exception) {
    error_log('Favorite toggle database error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Favorites are temporarily unavailable.']);
} catch (RuntimeException $exception) {
    error_log('Favorite toggle error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['error' => $exception->getMessage()]);
}
