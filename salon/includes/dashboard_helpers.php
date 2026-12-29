<?php
declare(strict_types=1);

require_once __DIR__ . '/booking_helpers.php';
require_once __DIR__ . '/auth.php';

function dashboard_require_access(): void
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
        error_log('Dashboard access database error: ' . $exception->getMessage());
        http_response_code(503);
        exit('The dashboard is temporarily unavailable.');
    }

    if (current_user_role() === 'admin') {
        header('Location: ../admin/index.php');
        exit;
    }

    if (current_user_role() !== 'salon_owner') {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

function dashboard_context(): array
{
    dashboard_require_access();
    $context = ['pdo' => null, 'salon' => null, 'salon_id' => 0, 'error' => ''];
    try {
        $pdo = get_db();
        $userId = current_user_id();
        $userColumns = db_table_columns($pdo, 'users');
        if ($userId === null || !in_array('salon_id', $userColumns, true)) {
            throw new RuntimeException('The owner account is missing its salon assignment.');
        }
        $ownerStatement = $pdo->prepare(
            'SELECT salon_id FROM users WHERE id = :user_id AND role = :role LIMIT 1'
        );
        $ownerStatement->execute(['user_id' => $userId, 'role' => 'salon_owner']);
        $salonId = (int) $ownerStatement->fetchColumn();
        if ($salonId < 1) {
            throw new RuntimeException('No salon is linked to this account yet.');
        }
        $statement = $pdo->prepare('SELECT * FROM salons WHERE id = :salon_id LIMIT 1');
        $statement->execute(['salon_id' => $salonId]);
        $salon = $statement->fetch() ?: null;
        if (!$salon || ((int) salon_value($salon, ['owner_id'], 0) > 0
            && (int) salon_value($salon, ['owner_id'], 0) !== $userId)) {
            throw new RuntimeException('This salon is not assigned to your account.');
        }

        $context['pdo'] = $pdo;
        $context['salon'] = $salon;
        $context['salon_id'] = $salonId;
    } catch (PDOException $exception) {
        error_log('Dashboard database error: ' . $exception->getMessage());
        $context['error'] = 'databaseUnavailable';
    } catch (RuntimeException $exception) {
        $context['error'] = $exception->getMessage();
    }

    return $context;
}

function dashboard_optional_tables(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS packages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            salon_id INT NOT NULL,
            name VARCHAR(160) NOT NULL,
            description TEXT NULL,
            price DECIMAL(10,2) NOT NULL DEFAULT 0,
            service_ids JSON NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_packages_salon (salon_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS gallery (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            salon_id INT NOT NULL,
            image_path VARCHAR(500) NOT NULL,
            caption VARCHAR(255) NULL,
            image_type VARCHAR(32) NOT NULL DEFAULT \'work\',
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_gallery_salon (salon_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function dashboard_reminder_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS appointment_reminder_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            salon_id INT NOT NULL,
            appointment_id INT NOT NULL,
            reminder_type VARCHAR(16) NOT NULL,
            reminder_date DATE NOT NULL,
            sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_appointment_reminder (appointment_id, reminder_type, reminder_date),
            INDEX idx_reminder_salon (salon_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function dashboard_id_list(mixed $value): array
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : preg_split('/[,\s]+/', $value);
    }
    if (!is_array($value)) {
        return [];
    }

    return array_values(array_unique(array_filter(
        array_map(static fn (mixed $id): int => (int) $id, $value),
        static fn (int $id): bool => $id > 0
    )));
}

function dashboard_insert_values(PDO $pdo, string $table, int $salonId, array $fields): string
{
    $columns = db_table_columns($pdo, $table);
    $values = [];
    if (in_array('salon_id', $columns, true)) {
        $values['salon_id'] = $salonId;
    }
    foreach ($fields as $field) {
        [$candidateList, $value] = $field;
        $candidateList = is_array($candidateList) ? $candidateList : [$candidateList];
        $column = db_pick_column($columns, $candidateList);
        if ($column !== null) {
            $values[$column] = $value;
        }
    }
    if (!$values) {
        throw new RuntimeException('This table does not have compatible fields.');
    }

    return db_insert_record($pdo, $table, $values);
}

function dashboard_primary_key_candidates(string $table): array
{
    $singularIds = [
        'salons' => 'salon_id',
        'services' => 'service_id',
        'staff' => 'staff_id',
        'appointments' => 'appointment_id',
        'reviews' => 'review_id',
        'coupons' => 'coupon_id',
        'working_hours' => 'working_hour_id',
        'packages' => 'package_id',
        'gallery' => 'gallery_id',
    ];
    return ['id', $singularIds[$table] ?? $table . '_id'];
}

function dashboard_update_scoped(
    PDO $pdo,
    string $table,
    int $recordId,
    int $salonId,
    array $fields
): int {
    $columns = db_table_columns($pdo, $table);
    $idColumn = db_pick_column($columns, dashboard_primary_key_candidates($table));
    if (!$idColumn || !in_array('salon_id', $columns, true)) {
        throw new RuntimeException('This table cannot be safely updated by salon.');
    }
    $values = [];
    foreach ($fields as $field) {
        [$candidates, $value] = $field;
        $column = db_pick_column($columns, is_array($candidates) ? $candidates : [$candidates]);
        if ($column !== null) {
            $values[$column] = $value;
        }
    }

    return db_update_record($pdo, $table, $values, [
        $idColumn => $recordId,
        'salon_id' => $salonId,
    ]);
}

function dashboard_update_by_id(PDO $pdo, string $table, int $recordId, array $fields): int
{
    $columns = db_table_columns($pdo, $table);
    $idColumn = db_pick_column($columns, dashboard_primary_key_candidates($table));
    if (!$idColumn || $recordId < 1) {
        throw new RuntimeException('This record cannot be safely updated.');
    }
    $values = [];
    foreach ($fields as $field) {
        [$candidates, $value] = $field;
        $column = db_pick_column($columns, is_array($candidates) ? $candidates : [$candidates]);
        if ($column !== null) {
            $values[$column] = $value;
        }
    }
    return db_update_record($pdo, $table, $values, [$idColumn => $recordId]);
}

function dashboard_records(PDO $pdo, string $table, int $salonId, string $order = 'id DESC', int $limit = 0): array
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        throw new RuntimeException('An unsupported dashboard query was requested.');
    }
    $requestedOrder = [];
    foreach (preg_split('/\s*,\s*/', trim($order)) ?: [] as $term) {
        if (!preg_match('/^([A-Za-z0-9_]+)(?:\s+(DESC|ASC))?$/i', $term, $matches)) {
            throw new RuntimeException('An unsupported dashboard query was requested.');
        }
        $requestedOrder[] = [
            'column' => $matches[1],
            'direction' => strtoupper($matches[2] ?? 'ASC'),
        ];
    }
    if (!$requestedOrder) {
        throw new RuntimeException('An unsupported dashboard query was requested.');
    }

    $columns = db_table_columns($pdo, $table);
    if (!$columns || !in_array('salon_id', $columns, true)) {
        throw new RuntimeException('The "' . $table . '" table is unavailable or missing salon_id.');
    }
    $resolvedOrder = [];
    foreach ($requestedOrder as $term) {
        $orderCandidates = [$term['column']];
        if ($term['column'] === 'name') {
            $orderCandidates = ['name', 'service_name', 'full_name', 'title', 'code', 'coupon_code'];
        } elseif ($term['column'] === 'id') {
            $orderCandidates = ['id', 'appointment_id', 'service_id', 'staff_id', 'review_id', 'coupon_id'];
        } elseif ($term['column'] === 'created_at') {
            $orderCandidates = ['created_at', 'id', 'appointment_id'];
        }
        $orderColumn = db_pick_column($columns, $orderCandidates);
        if ($orderColumn !== null) {
            $resolvedOrder[$orderColumn] = '`' . $orderColumn . '` ' . $term['direction'];
        }
    }
    if (!$resolvedOrder) {
        $fallbackColumn = db_pick_column($columns, ['id', 'created_at', 'name', 'service_name']);
        if ($fallbackColumn !== null) {
            $resolvedOrder[$fallbackColumn] = '`' . $fallbackColumn . '` ' . $requestedOrder[0]['direction'];
        }
    }

    $sql = 'SELECT * FROM `' . $table . '` WHERE salon_id = :salon_id';
    if ($resolvedOrder) {
        $sql .= ' ORDER BY ' . implode(', ', $resolvedOrder);
    }
    if ($limit > 0) {
        $sql .= ' LIMIT ' . min(100, $limit);
    }
    $statement = $pdo->prepare($sql);
    $statement->execute(['salon_id' => $salonId]);
    return $statement->fetchAll();
}

function dashboard_lock_salon(PDO $pdo, int $salonId): bool
{
    $columns = db_table_columns($pdo, 'salons');
    $idColumn = db_pick_column($columns, dashboard_primary_key_candidates('salons'));
    if (!$idColumn) {
        throw new RuntimeException('The salons table has no supported ID column.');
    }
    $statement = $pdo->prepare('SELECT `' . $idColumn . '` FROM salons WHERE `' . $idColumn . '` = :salon_id FOR UPDATE');
    $statement->execute(['salon_id' => $salonId]);
    return (bool) $statement->fetchColumn();
}

function dashboard_status_key(string $status): string
{
    $status = strtolower(trim($status));
    if ($status === 'canceled') {
        $status = 'cancelled';
    }
    return 'status' . ucfirst($status);
}

function dashboard_delete_scoped(PDO $pdo, string $table, int $recordId, int $salonId): int
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        throw new RuntimeException('An unsupported database table was requested.');
    }
    $columns = db_table_columns($pdo, $table);
    $idColumn = db_pick_column($columns, dashboard_primary_key_candidates($table));
    if (!$idColumn || !in_array('salon_id', $columns, true)) {
        throw new RuntimeException('This table cannot be safely changed by salon.');
    }
    $statement = $pdo->prepare(
        'DELETE FROM `' . $table . '` WHERE `' . $idColumn . '` = :record_id AND salon_id = :salon_id'
    );
    $statement->execute(['record_id' => $recordId, 'salon_id' => $salonId]);
    return $statement->rowCount();
}

function dashboard_upload_image(array $file, string $folder): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
        throw new RuntimeException('Choose an image smaller than 8 MB.');
    }
    $temporaryPath = (string) ($file['tmp_name'] ?? '');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Upload a JPG, PNG, or WebP image.');
    }

    $relativeFolder = 'uploads/' . trim($folder, '/');
    $absoluteFolder = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeFolder);
    if (!is_dir($absoluteFolder) && !mkdir($absoluteFolder, 0755, true) && !is_dir($absoluteFolder)) {
        throw new RuntimeException('The image upload folder could not be created.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($temporaryPath, $absoluteFolder . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('The image could not be saved.');
    }

    return $relativeFolder . '/' . $filename;
}

function dashboard_remove_upload(string $path): void
{
    if (!preg_match('#^uploads/gallery/[a-f0-9]{32}\.(?:jpg|png|webp)$#', $path)) {
        return;
    }
    $absolutePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_file($absolutePath)) {
        unlink($absolutePath);
    }
}

function dashboard_page_start(string $title, string $active, array $context): void
{
    $user = current_user();
    $salonName = $context['salon'] ? salon_name($context['salon']) : 'Salon dashboard';
    $titleKey = [
        'index' => 'overview',
        'appointments' => 'appointments',
        'coupons' => 'coupons',
        'gallery' => 'gallery',
        'reviews' => 'reviews',
        'services' => 'services',
        'settings' => 'settings',
        'staff' => 'staff',
    ][$active] ?? 'dashboard';
    ?>
    <!doctype html>
    <html lang="en" dir="ltr" data-theme="light">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title data-i18n-title="<?= e($titleKey) ?>" data-i18n-title-suffix="Luma"><?= e($title) ?> — Luma</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Tajawal:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="../assets/css/style.css">
        <link rel="stylesheet" href="../assets/css/dashboard.css">
        <script src="../assets/js/theme.js" defer></script>
        <script src="../assets/js/i18n.js" defer></script>
        <script src="../assets/js/dashboard.js" defer></script>
    </head>
    <body class="dashboard-body">
    <div class="dashboard-shell">
        <aside class="dashboard-sidebar" aria-label="Dashboard navigation" data-i18n-aria-label="dashboardNavigation">
            <a class="brand dashboard-brand" href="index.php"><span class="brand__mark" aria-hidden="true">L</span><span class="brand__name">luma<span>.</span></span></a>
            <p class="dashboard-sidebar__salon" <?= $context['salon'] ? localized_text_attributes($context['salon'], ['name', 'salon_name', 'title'], $salonName) : '' ?>><?= e($salonName) ?></p>
            <nav class="dashboard-nav">
                <?php
                $links = [
                    'index' => ['index.php', 'overview', '◈'],
                    'appointments' => ['appointments.php', 'appointments', '◷'],
                    'services' => ['services.php', 'services', '✦'],
                    'staff' => ['staff.php', 'staff', '♙'],
                    'reviews' => ['reviews.php', 'reviewsTab', '★'],
                    'coupons' => ['coupons.php', 'coupons', '％'],
                    'settings' => ['settings.php', 'settings', '⚙'],
                    'gallery' => ['gallery.php', 'gallery', '▧'],
                ];
                foreach ($links as $key => [$href, $translation, $icon]):
                ?>
                    <a class="dashboard-nav__link <?= $active === $key ? 'is-active' : '' ?>" href="<?= e($href) ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>>
                        <span class="dashboard-nav__icon" aria-hidden="true"><?= e($icon) ?></span><span data-i18n="<?= e($translation) ?>"><?= e(ucfirst($translation)) ?></span>
                    </a>
                <?php endforeach; ?>
                <a class="dashboard-nav__link" href="../favorites.php"><span class="dashboard-nav__icon" aria-hidden="true">♡</span><span data-i18n="favorites">Favorites</span></a>
            </nav>
            <div class="dashboard-sidebar__bottom"><a href="../salon-details.php?id=<?= (int) $context['salon_id'] ?>" target="_blank" rel="noopener" data-i18n="viewSalon">View salon</a></div>
        </aside>
        <div class="dashboard-main">
            <header class="dashboard-topbar">
                <div><p class="eyebrow" data-i18n="businessWorkspace">BUSINESS WORKSPACE</p><h1 data-i18n="<?= e(match ($active) {
                    'index' => 'overview',
                    'appointments' => 'appointments',
                    'services' => 'services',
                    'staff' => 'staff',
                    'reviews' => 'reviewsTab',
                    'coupons' => 'coupons',
                    'settings' => 'settings',
                    'gallery' => 'gallery',
                    default => 'dashboard'
                }) ?>"><?= e($title) ?></h1></div>
                <div class="dashboard-topbar__actions">
                    <button class="icon-button language-toggle" type="button" aria-label="Switch language"><span>عربي</span></button>
                    <button class="icon-button theme-toggle" type="button" aria-label="Switch color theme" data-i18n-aria-label="switchTheme"><span class="theme-toggle__icon" aria-hidden="true">☾</span></button>
                    <span class="dashboard-user"><?= e(salon_value($user, ['name', 'full_name', 'email'], 'Account')) ?></span>
                    <form action="../logout.php" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button class="button button--small button--outline" type="submit" data-i18n="signOut">Sign out</button></form>
                </div>
            </header>
            <main class="dashboard-content">
                <?php if ($context['error'] !== ''): ?>
                    <div class="dashboard-alert" role="alert">
                        <?= e($context['error'] === 'databaseUnavailable' ? 'The dashboard database is unavailable. Check that the salon tables exist and try again.' : $context['error']) ?>
                    </div>
                <?php endif; ?>
    <?php
}

function dashboard_page_end(): void
{
    ?>
            </main>
        </div>
    </div>
    </body>
    </html>
    <?php
}

function dashboard_csrf_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && verify_csrf_token($_POST['csrf_token'] ?? null);
}

function dashboard_flash(string $type, string $message): void
{
    $translationKeys = [
        'Service removed.' => 'serviceRemoved',
        'Service saved.' => 'serviceSaved',
        'Package removed.' => 'packageRemoved',
        'Package saved.' => 'packageSaved',
        'Team member removed.' => 'staffRemoved',
        'Team member saved.' => 'staffSaved',
        'Appointment completed and points awarded.' => 'appointmentCompleted',
        'Appointment updated.' => 'appointmentUpdated',
        'Appointment rescheduled.' => 'appointmentRescheduled',
        'Manual appointment added.' => 'manualAppointmentAdded',
        'Review approved.' => 'reviewApproved',
        'Review hidden.' => 'reviewHidden',
        'Coupon removed.' => 'couponRemoved',
        'Coupon saved.' => 'couponSaved',
        'Salon information saved.' => 'salonInformationSaved',
        'Weekly hours saved.' => 'weeklyHoursSaved',
        'Booking options saved.' => 'bookingOptionsSaved',
        'Gallery image uploaded.' => 'galleryImageUploaded',
        'Gallery image removed.' => 'galleryImageRemoved',
        'Reminder recorded in the application log.' => 'reminderLogged',
        'A reminder was already logged today.' => 'reminderAlreadyLogged',
    ];
    $_SESSION['dashboard_flash'] = [
        'type' => $type,
        'message' => $message,
        'translation_key' => $translationKeys[$message] ?? '',
    ];
}

function dashboard_show_flash(): void
{
    $flash = $_SESSION['dashboard_flash'] ?? null;
    unset($_SESSION['dashboard_flash']);
    if (!is_array($flash)) {
        return;
    }
    ?>
    <div class="dashboard-toast dashboard-toast--<?= e($flash['type'] ?? 'success') ?>" role="status" data-toast <?= !empty($flash['translation_key']) ? 'data-i18n="' . e($flash['translation_key']) . '"' : '' ?>>
        <?= e($flash['message'] ?? '') ?>
    </div>
    <?php
}
