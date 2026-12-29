<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['errorKey' => 'methodNotAllowed']);
    exit;
}
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['errorKey' => 'signInToReview']);
    exit;
}
if (!verify_csrf_token($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    http_response_code(403);
    echo json_encode(['errorKey' => 'sessionExpired']);
    exit;
}

$appointmentId = filter_input(INPUT_POST, 'appointment_id', FILTER_VALIDATE_INT);
$rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
$comment = trim((string) ($_POST['comment'] ?? ''));
if (!$appointmentId || !$rating || $rating < 1 || $rating > 5 || $comment === '' || strlen($comment) > 2000) {
    http_response_code(422);
    echo json_encode(['errorKey' => 'reviewFieldsInvalid']);
    exit;
}

try {
    $pdo = get_db();
    $appointmentStatement = $pdo->prepare(
        'SELECT id, salon_id, status FROM appointments
         WHERE id = :appointment_id AND user_id = :user_id LIMIT 1'
    );
    $appointmentStatement->execute([
        'appointment_id' => $appointmentId,
        'user_id' => current_user_id(),
    ]);
    $appointment = $appointmentStatement->fetch();
    if (!$appointment || strtolower((string) $appointment['status']) !== 'completed') {
        http_response_code(403);
        echo json_encode(['errorKey' => 'reviewCompletedOnly']);
        exit;
    }

    $pdo->beginTransaction();
    $lockedAppointment = $pdo->prepare(
        'SELECT id FROM appointments
         WHERE id = :appointment_id AND user_id = :user_id AND LOWER(status) = :status
         FOR UPDATE'
    );
    $lockedAppointment->execute([
        'appointment_id' => $appointmentId,
        'user_id' => current_user_id(),
        'status' => 'completed',
    ]);
    if (!$lockedAppointment->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(403);
        echo json_encode(['errorKey' => 'reviewCompletedOnly']);
        exit;
    }

    $columns = db_table_columns($pdo, 'reviews');
    $appointmentColumn = db_pick_column($columns, ['appointment_id']);
    $userColumn = db_pick_column($columns, ['user_id', 'client_id']);
    $ratingColumn = db_pick_column($columns, ['rating', 'stars']);
    $commentColumn = db_pick_column($columns, ['comment', 'review']);
    if (!$appointmentColumn || !$userColumn || !$ratingColumn || !$commentColumn) {
        throw new RuntimeException('The reviews table is missing required review fields.');
    }
    $existingStatement = $pdo->prepare(
        'SELECT 1 FROM reviews WHERE `' . $appointmentColumn . '` = :appointment_id
         AND `' . $userColumn . '` = :user_id LIMIT 1'
    );
    $existingStatement->execute([
        'appointment_id' => $appointmentId,
        'user_id' => current_user_id(),
    ]);
    if ($existingStatement->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['errorKey' => 'reviewAlreadySubmitted']);
        exit;
    }

    $values = [];
    foreach ([
        ['user_id', 'client_id', current_user_id()],
        ['salon_id', null, (int) $appointment['salon_id']],
        ['appointment_id', null, $appointmentId],
        ['rating', null, $rating],
        ['comment', 'review', $comment],
        ['created_at', 'created', date('Y-m-d H:i:s')],
    ] as [$primary, $alternate, $value]) {
        $column = db_pick_column($columns, array_filter([$primary, $alternate]));
        if ($column !== null) {
            $values[$column] = $value;
        }
    }
    $approvalColumn = db_pick_column($columns, ['is_approved', 'approved', 'is_visible']);
    if ($approvalColumn !== null) {
        $values[$approvalColumn] = 0;
    } elseif (in_array('status', $columns, true)) {
        $values['status'] = 'pending';
    }
    db_insert_record($pdo, 'reviews', $values, [$userColumn, $appointmentColumn, $ratingColumn, $commentColumn]);
    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Your review has been saved.']);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Review submission database error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['errorKey' => 'reviewSaveUnavailable']);
} catch (RuntimeException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Review submission error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['errorKey' => 'reviewSaveUnavailable']);
}
