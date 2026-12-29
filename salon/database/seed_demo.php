<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$pdo = get_db();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$columnExists = static function (string $table, string $column) use ($pdo): bool {
    $statement = $pdo->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
    );
    $statement->execute(['table_name' => $table, 'column_name' => $column]);
    return (bool) $statement->fetchColumn();
};

if (!$columnExists('users', 'salon_id')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN salon_id INT UNSIGNED NULL AFTER role');
}
$index = $pdo->query(
    "SELECT 1 FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_users_salon' LIMIT 1"
);
if (!$index->fetchColumn()) {
    $pdo->exec('ALTER TABLE users ADD INDEX idx_users_salon (salon_id)');
}
if (!$columnExists('reviews', 'client_name')) {
    $pdo->exec('ALTER TABLE reviews ADD COLUMN client_name VARCHAR(160) NULL AFTER comment');
}

$salonSeeds = [
    [
        'name' => 'صالون لمسة جمال',
        'city' => 'خانيونس',
        'address' => 'شارع عمر المختار',
        'phone' => '970599111111',
        'instagram' => 'lamsa_beauty',
        'rating' => 4.8,
        'image' => 'https://images.unsplash.com/photo-1560066984-138dadb4c035?auto=format&fit=crop&w=1200&q=85',
    ],
    [
        'name' => 'صالون رويال',
        'city' => 'غزة',
        'address' => 'شارع الجلاء',
        'phone' => '970599222222',
        'instagram' => 'royal_salon',
        'rating' => 4.6,
        'image' => 'https://images.unsplash.com/photo-1521590832167-7bcbfaa6381f?auto=format&fit=crop&w=1200&q=85',
    ],
    [
        'name' => 'صالون سحر الأنوثة',
        'city' => 'رفح',
        'address' => 'شارع الوحدة',
        'phone' => '970599333333',
        'instagram' => 'sehr_salon',
        'rating' => 4.9,
        'image' => 'https://images.unsplash.com/photo-1600948836101-f9ffda59d250?auto=format&fit=crop&w=1200&q=85',
    ],
    [
        'name' => 'صالون النخبة',
        'city' => 'دير البلح',
        'address' => 'شارع الثلاثيني',
        'phone' => '970599444444',
        'instagram' => 'nokhba_salon',
        'rating' => 4.5,
        'image' => 'https://images.unsplash.com/photo-1487412947147-5cebf100ffc2?auto=format&fit=crop&w=1200&q=85',
    ],
];

$serviceSeeds = [
    ['name' => 'قص شعر', 'price' => 50, 'duration' => 45, 'category' => 'Haircut'],
    ['name' => 'صبغ شعر', 'price' => 150, 'duration' => 120, 'category' => 'Color'],
    ['name' => 'مكياج سهرة', 'price' => 200, 'duration' => 90, 'category' => 'Makeup'],
    ['name' => 'مناكير', 'price' => 60, 'duration' => 45, 'category' => 'Nails'],
    ['name' => 'تنظيف بشرة', 'price' => 100, 'duration' => 60, 'category' => 'Skincare'],
    ['name' => 'تركيب رموش', 'price' => 120, 'duration' => 60, 'category' => 'Lashes'],
];

$staffSeeds = [
    ['name' => 'أ. سارة', 'specialization' => 'خبيرة تجميل', 'rating' => 4.9, 'avatar' => 1, 'services' => [0, 2, 4, 5]],
    ['name' => 'أ. ليلى', 'specialization' => 'مصممة مكياج', 'rating' => 4.8, 'avatar' => 5, 'services' => [2, 3, 5]],
    ['name' => 'أ. ريم', 'specialization' => 'مختصة شعر', 'rating' => 4.7, 'avatar' => 9, 'services' => [0, 1, 4]],
];

$reviewRatings = [
    [5, 5, 5, 5, 4],
    [5, 5, 5, 4, 4],
    [5, 5, 5, 5, 5, 5, 5, 5, 5, 4],
    [5, 5, 4, 4],
];
$reviewerNames = ['دانا', 'نور', 'مريم', 'لين', 'هبة', 'يارا', 'سمر', 'رنا', 'لمى', 'آية'];
$reviewComments = [
    'تجربة رائعة من أول لحظة، والنتيجة أجمل مما توقعت. أكيد رح أرجع مرة ثانية.',
    'المكان مرتب والموظفات لطيفات جداً، الخدمة كانت احترافية والموعد مضبوط.',
    'شغلهم ناعم ومرتب والأسعار واضحة. أنصح فيه لكل اللي بدوروا على عناية مميزة.',
    'استقبال جميل واهتمام بالتفاصيل، طلعت مبسوطة كثير من النتيجة.',
    'من أحلى التجارب اللي جربتها، تعامل راقٍ وخدمة بتستاهل.',
    'حجزت بسهولة وكانت الأخصائية شاطرة وسمعت كل اللي طلبته.',
    'صالون نظيف ومريح والنتيجة طلعت طبيعية وأنيقة.',
    'الخدمة ممتازة والطاقم متعاون، برجع لهم بكل تأكيد.',
    'اهتمام حلو بالتفاصيل والوقت، تجربة بتنعاد.',
    'شغل متقن وأجواء مريحة، كثير انبسطت بالزيارة.',
];

$pdo->beginTransaction();
try {
    $eligibleUser = $pdo->query(
        "SELECT id, role FROM users WHERE role IN ('salon_owner', 'admin')
         ORDER BY CASE role WHEN 'salon_owner' THEN 0 ELSE 1 END, id LIMIT 1 FOR UPDATE"
    )->fetch(PDO::FETCH_ASSOC);
    $linkedUserId = $eligibleUser ? (int) $eligibleUser['id'] : 0;
    $ownerId = $eligibleUser && $eligibleUser['role'] === 'salon_owner' ? $linkedUserId : null;

    $salons = [];
    $findSalon = $pdo->prepare('SELECT id FROM salons WHERE name = :name ORDER BY id LIMIT 1');
    $insertSalon = $pdo->prepare(
        'INSERT INTO salons
            (owner_id, name, description, category, address, city, phone, instagram, cover_image, rating, review_count, buffer_time, slot_step)
         VALUES
            (:owner_id, :name, :description, :category, :address, :city, :phone, :instagram, :cover_image, :rating, 0, 15, 30)'
    );
    foreach ($salonSeeds as $index => $seed) {
        $findSalon->execute(['name' => $seed['name']]);
        $salonId = (int) $findSalon->fetchColumn();
        if ($salonId < 1) {
            $insertSalon->execute([
                'owner_id' => $index === 0 ? $ownerId : null,
                'name' => $seed['name'],
                'description' => 'صالون تجميل متكامل يقدم خدمات احترافية للعناية والجمال.',
                'category' => 'Beauty & Wellness',
                'address' => $seed['address'],
                'city' => $seed['city'],
                'phone' => $seed['phone'],
                'instagram' => $seed['instagram'],
                'cover_image' => $seed['image'],
                'rating' => $seed['rating'],
            ]);
            $salonId = (int) $pdo->lastInsertId();
        }
        $salons[$index] = $salonId;
    }

    if ($linkedUserId > 0) {
        $linkUser = $pdo->prepare(
            'UPDATE users SET salon_id = :salon_id
             WHERE id = :user_id AND (salon_id IS NULL OR salon_id = 0)'
        );
        $linkUser->execute(['salon_id' => $salons[0], 'user_id' => $linkedUserId]);
        if ($ownerId !== null) {
            $linkSalon = $pdo->prepare('UPDATE salons SET owner_id = :owner_id WHERE id = :salon_id AND owner_id IS NULL');
            $linkSalon->execute(['owner_id' => $ownerId, 'salon_id' => $salons[0]]);
        }
    }

    $findService = $pdo->prepare('SELECT id FROM services WHERE salon_id = :salon_id AND name = :name LIMIT 1');
    $insertService = $pdo->prepare(
        'INSERT INTO services (salon_id, name, description, price, duration_minutes, category)
         VALUES (:salon_id, :name, :description, :price, :duration, :category)'
    );
    $serviceIdsBySalon = [];
    foreach ($salons as $salonIndex => $salonId) {
        foreach ($serviceSeeds as $serviceIndex => $service) {
            $findService->execute(['salon_id' => $salonId, 'name' => $service['name']]);
            $serviceId = (int) $findService->fetchColumn();
            if ($serviceId < 1) {
                $insertService->execute([
                    'salon_id' => $salonId,
                    'name' => $service['name'],
                    'description' => 'خدمة احترافية باستخدام منتجات عالية الجودة.',
                    'price' => $service['price'],
                    'duration' => $service['duration'],
                    'category' => $service['category'],
                ]);
                $serviceId = (int) $pdo->lastInsertId();
            }
            $serviceIdsBySalon[$salonIndex][$serviceIndex] = $serviceId;
        }
    }

    $findStaff = $pdo->prepare('SELECT id FROM staff WHERE salon_id = :salon_id AND name = :name LIMIT 1');
    $insertStaff = $pdo->prepare(
        'INSERT INTO staff
            (salon_id, name, specialization, bio, avatar, rating, working_days, start_time, end_time, service_ids)
         VALUES
            (:salon_id, :name, :specialization, :bio, :avatar, :rating, :working_days, :start_time, :end_time, :service_ids)'
    );
    $staffIdsBySalon = [];
    foreach ($salons as $salonIndex => $salonId) {
        foreach ($staffSeeds as $staffIndex => $staff) {
            $findStaff->execute(['salon_id' => $salonId, 'name' => $staff['name']]);
            $staffId = (int) $findStaff->fetchColumn();
            if ($staffId < 1) {
                $assignedServices = array_map(
                    static fn (int $serviceIndex): int => $serviceIdsBySalon[$salonIndex][$serviceIndex],
                    $staff['services']
                );
                $insertStaff->execute([
                    'salon_id' => $salonId,
                    'name' => $staff['name'],
                    'specialization' => $staff['specialization'],
                    'bio' => 'خبيرة متخصصة بخبرة واسعة واهتمام بأدق التفاصيل.',
                    'avatar' => 'https://i.pravatar.cc/300?img=' . $staff['avatar'],
                    'rating' => $staff['rating'],
                    'working_days' => json_encode([0, 1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
                    'start_time' => '10:00:00',
                    'end_time' => '18:00:00',
                    'service_ids' => json_encode($assignedServices, JSON_THROW_ON_ERROR),
                ]);
                $staffId = (int) $pdo->lastInsertId();
            }
            $staffIdsBySalon[$salonIndex][$staffIndex] = $staffId;
        }
    }

    $findUser = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $insertUser = $pdo->prepare(
        'INSERT INTO users (name, email, phone, password_hash, role)
         VALUES (:name, :email, :phone, :password_hash, \'client\')'
    );
    $reviewerIdsBySalon = [];
    $createdDemoUsers = 0;
    foreach ($salons as $salonIndex => $salonId) {
        foreach ($reviewRatings[$salonIndex] as $reviewIndex => $rating) {
            $email = sprintf('luma.demo.reviewer.%d.%02d@example.invalid', $salonIndex + 1, $reviewIndex + 1);
            $findUser->execute(['email' => $email]);
            $userId = (int) $findUser->fetchColumn();
            if ($userId < 1) {
                $insertUser->execute([
                    'name' => $reviewerNames[$reviewIndex % count($reviewerNames)],
                    'email' => $email,
                    'phone' => '970599' . str_pad((string) (($salonIndex + 1) * 100 + $reviewIndex + 1), 6, '0', STR_PAD_LEFT),
                    'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                ]);
                $userId = (int) $pdo->lastInsertId();
                $createdDemoUsers++;
            }
            $reviewerIdsBySalon[$salonIndex][$reviewIndex] = $userId;

            $marker = sprintf('LUMA_DEMO_REVIEW:%d:%d', $salonIndex + 1, $reviewIndex + 1);
            $findAppointment = $pdo->prepare(
                'SELECT id FROM appointments WHERE salon_id = :salon_id AND notes = :notes LIMIT 1'
            );
            $findAppointment->execute(['salon_id' => $salonId, 'notes' => $marker]);
            $appointmentId = (int) $findAppointment->fetchColumn();
            $appointmentDate = (new DateTimeImmutable('today'))
                ->sub(new DateInterval('P' . (14 + $reviewIndex * 3) . 'D'))
                ->format('Y-m-d');
            $serviceIndex = $reviewIndex % count($serviceSeeds);
            $staffIndex = $reviewIndex % count($staffSeeds);
            if ($appointmentId < 1) {
                $insertAppointment = $pdo->prepare(
                    'INSERT INTO appointments
                        (salon_id, service_id, staff_id, user_id, client_name, client_phone, appointment_date,
                         appointment_time, status, price, duration_minutes, notes, created_at)
                     VALUES
                        (:salon_id, :service_id, :staff_id, :user_id, :client_name, :client_phone, :appointment_date,
                         :appointment_time, \'completed\', :price, :duration, :notes, :created_at)'
                );
                $insertAppointment->execute([
                    'salon_id' => $salonId,
                    'service_id' => $serviceIdsBySalon[$salonIndex][$serviceIndex],
                    'staff_id' => $staffIdsBySalon[$salonIndex][$staffIndex],
                    'user_id' => $userId,
                    'client_name' => $reviewerNames[$reviewIndex % count($reviewerNames)],
                    'client_phone' => '970599' . str_pad((string) (($salonIndex + 1) * 100 + $reviewIndex + 1), 6, '0', STR_PAD_LEFT),
                    'appointment_date' => $appointmentDate,
                    'appointment_time' => sprintf('%02d:00:00', 10 + ($reviewIndex % 7)),
                    'price' => $serviceSeeds[$serviceIndex]['price'],
                    'duration' => $serviceSeeds[$serviceIndex]['duration'],
                    'notes' => $marker,
                    'created_at' => $appointmentDate . ' 14:00:00',
                ]);
                $appointmentId = (int) $pdo->lastInsertId();
            }

            $findReview = $pdo->prepare(
                'SELECT id FROM reviews WHERE appointment_id = :appointment_id AND user_id = :user_id LIMIT 1'
            );
            $findReview->execute(['appointment_id' => $appointmentId, 'user_id' => $userId]);
            if (!$findReview->fetchColumn()) {
                $insertReview = $pdo->prepare(
                    'INSERT INTO reviews (salon_id, user_id, appointment_id, rating, comment, client_name, status, is_approved, created_at)
                     VALUES (:salon_id, :user_id, :appointment_id, :rating, :comment, :client_name, \'approved\', 1, :created_at)'
                );
                $insertReview->execute([
                    'salon_id' => $salonId,
                    'user_id' => $userId,
                    'appointment_id' => $appointmentId,
                    'rating' => $rating,
                    'comment' => $reviewComments[($salonIndex + $reviewIndex) % count($reviewComments)],
                    'client_name' => $reviewerNames[$reviewIndex % count($reviewerNames)],
                    'created_at' => $appointmentDate . ' 16:00:00',
                ]);
            }
        }
    }

    $upcomingDateOne = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    $upcomingDateTwo = (new DateTimeImmutable('today +2 days'))->format('Y-m-d');
    foreach ($salons as $salonIndex => $salonId) {
        foreach ([
            [
                'marker' => 'LUMA_DEMO_UPCOMING:' . ($salonIndex + 1) . ':1',
                'date' => $upcomingDateOne,
                'time' => '11:00:00',
                'status' => 'confirmed',
                'user_id' => $reviewerIdsBySalon[$salonIndex][0],
                'service_index' => 0,
                'staff_index' => 0,
            ],
            [
                'marker' => 'LUMA_DEMO_UPCOMING:' . ($salonIndex + 1) . ':2',
                'date' => $upcomingDateTwo,
                'time' => '14:00:00',
                'status' => 'pending',
                'user_id' => $reviewerIdsBySalon[$salonIndex][1],
                'service_index' => 2,
                'staff_index' => 1,
            ],
        ] as $booking) {
            $findAppointment = $pdo->prepare(
                'SELECT id FROM appointments WHERE salon_id = :salon_id AND notes = :notes LIMIT 1'
            );
            $findAppointment->execute(['salon_id' => $salonId, 'notes' => $booking['marker']]);
            if (!$findAppointment->fetchColumn()) {
                $serviceIndex = $booking['service_index'];
                $insertUpcoming = $pdo->prepare(
                    'INSERT INTO appointments
                        (salon_id, service_id, staff_id, user_id, client_name, client_phone, appointment_date,
                         appointment_time, status, price, duration_minutes, notes)
                     VALUES
                        (:salon_id, :service_id, :staff_id, :user_id, :client_name, :client_phone, :appointment_date,
                         :appointment_time, :status, :price, :duration, :notes)'
                );
                $insertUpcoming->execute([
                    'salon_id' => $salonId,
                    'service_id' => $serviceIdsBySalon[$salonIndex][$serviceIndex],
                    'staff_id' => $staffIdsBySalon[$salonIndex][$booking['staff_index']],
                    'user_id' => $booking['user_id'],
                    'client_name' => $reviewerNames[0],
                    'client_phone' => '970599' . str_pad((string) (($salonIndex + 1) * 100 + 1), 6, '0', STR_PAD_LEFT),
                    'appointment_date' => $booking['date'],
                    'appointment_time' => $booking['time'],
                    'status' => $booking['status'],
                    'price' => $serviceSeeds[$serviceIndex]['price'],
                    'duration' => $serviceSeeds[$serviceIndex]['duration'],
                    'notes' => $booking['marker'],
                ]);
            }
        }
    }

    $hoursUpsert = $pdo->prepare(
        'SELECT id FROM working_hours WHERE salon_id = :salon_id AND day_of_week = :day LIMIT 1'
    );
    $hoursUpdate = $pdo->prepare(
        'UPDATE working_hours SET start_time = :start_time, end_time = :end_time, is_closed = :is_closed WHERE id = :id'
    );
    $hoursInsert = $pdo->prepare(
        'INSERT INTO working_hours (salon_id, day_of_week, start_time, end_time, is_closed)
         VALUES (:salon_id, :day, :start_time, :end_time, :is_closed)'
    );
    foreach ($salons as $salonId) {
        for ($day = 0; $day <= 6; $day++) {
            $closed = $day === 6 ? 1 : 0;
            $start = '10:00:00';
            $end = $day === 5 ? '14:00:00' : '18:00:00';
            $hoursUpsert->execute(['salon_id' => $salonId, 'day' => $day]);
            $rowId = (int) $hoursUpsert->fetchColumn();
            if ($rowId > 0) {
                $hoursUpdate->execute([
                    'start_time' => $start,
                    'end_time' => $end,
                    'is_closed' => $closed,
                    'id' => $rowId,
                ]);
            } else {
                $hoursInsert->execute([
                    'salon_id' => $salonId,
                    'day' => $day,
                    'start_time' => $start,
                    'end_time' => $end,
                    'is_closed' => $closed,
                ]);
            }
        }
    }

    $settingUpsert = $pdo->prepare(
        'INSERT INTO settings (salon_id, setting_key, setting_value) VALUES (:salon_id, :setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $salonById = $pdo->prepare('SELECT name, phone, address FROM salons WHERE id = :salon_id');
    $updateSalonRating = $pdo->prepare(
        'UPDATE salons SET rating = :rating, review_count = :review_count, buffer_time = 15, slot_step = 30 WHERE id = :salon_id'
    );
    $approvedReviewStats = $pdo->prepare(
        'SELECT COUNT(*) AS review_count, AVG(rating) AS average_rating
         FROM reviews WHERE salon_id = :salon_id AND is_approved = 1'
    );
    foreach ($salons as $salonId) {
        $salonById->execute(['salon_id' => $salonId]);
        $salon = $salonById->fetch(PDO::FETCH_ASSOC);
        foreach ([
            'slot_step' => '30',
            'buffer_time' => '15',
            'salon_name' => (string) $salon['name'],
            'salon_phone' => (string) $salon['phone'],
            'salon_address' => (string) $salon['address'],
        ] as $key => $value) {
            $settingUpsert->execute(['salon_id' => $salonId, 'setting_key' => $key, 'setting_value' => $value]);
        }
        $approvedReviewStats->execute(['salon_id' => $salonId]);
        $stats = $approvedReviewStats->fetch(PDO::FETCH_ASSOC);
        $updateSalonRating->execute([
            'rating' => $stats['average_rating'] !== null ? (float) $stats['average_rating'] : 0,
            'review_count' => (int) $stats['review_count'],
            'salon_id' => $salonId,
        ]);
    }

    $couponExpiry = (new DateTimeImmutable('today'))->modify('+6 months')->format('Y-m-d');
    $couponUpsert = $pdo->prepare(
        'INSERT INTO coupons (salon_id, code, discount_value, discount_type, valid_until, usage_limit, used_count, status, is_active)
         VALUES (:salon_id, :code, :discount_value, \'percentage\', :valid_until, :usage_limit, 0, \'active\', 1)
         ON DUPLICATE KEY UPDATE discount_value = VALUES(discount_value), valid_until = VALUES(valid_until),
             usage_limit = VALUES(usage_limit), status = \'active\', is_active = 1'
    );
    $couponUpsert->execute([
        'salon_id' => $salons[0],
        'code' => 'WELCOME10',
        'discount_value' => 10,
        'valid_until' => $couponExpiry,
        'usage_limit' => 0,
    ]);
    $couponUpsert->execute([
        'salon_id' => $salons[0],
        'code' => 'SALON20',
        'discount_value' => 20,
        'valid_until' => $couponExpiry,
        'usage_limit' => 50,
    ]);

    $pdo->commit();

    $counts = [];
    foreach ([
        'salons' => 'SELECT COUNT(*) FROM salons',
        'services' => 'SELECT COUNT(*) FROM services',
        'staff' => 'SELECT COUNT(*) FROM staff',
        'appointments' => 'SELECT COUNT(*) FROM appointments',
        'reviews' => 'SELECT COUNT(*) FROM reviews',
        'coupons' => 'SELECT COUNT(*) FROM coupons',
        'working_hours' => 'SELECT COUNT(*) FROM working_hours',
        'settings' => 'SELECT COUNT(*) FROM settings',
    ] as $table => $query) {
        $counts[$table] = (int) $pdo->query($query)->fetchColumn();
    }
    echo json_encode([
        'status' => 'success',
        'salons' => count($salons),
        'demo_users_created_this_run' => $createdDemoUsers,
        'counts' => $counts,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Demo seed failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
