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

foreach ([
    'salons' => [
        'name_ar' => 'VARCHAR(160) NULL AFTER name',
        'name_en' => 'VARCHAR(160) NULL AFTER name_ar',
        'description_ar' => 'TEXT NULL AFTER description',
        'description_en' => 'TEXT NULL AFTER description_ar',
    ],
    'services' => [
        'name_ar' => 'VARCHAR(160) NULL AFTER name',
        'name_en' => 'VARCHAR(160) NULL AFTER name_ar',
        'description_ar' => 'TEXT NULL AFTER description',
        'description_en' => 'TEXT NULL AFTER description_ar',
    ],
] as $table => $columns) {
    foreach ($columns as $column => $definition) {
        if (!$columnExists($table, $column)) {
            $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
        }
    }
}

$salonSeed = [
    'name_ar' => 'صالون لومينا للتجميل',
    'name_en' => 'Lumina Beauty Salon',
    'description_ar' => 'صالون لومينا للتجميل يقدم خدمات متكاملة للعناية بالمرأة، بما في ذلك قص وصبغ الشعر، المكياج، العناية بالأظافر والبشرة، وجميع خدمات التجميل بأحدث التقنيات وأيدي خبيرات متخصصات.',
    'description_en' => 'Lumina Beauty Salon offers comprehensive beauty services for women, including haircuts, hair coloring, makeup, nail care, skincare, and all beauty services using the latest techniques by specialized experts.',
    'city' => 'خانيونس',
    'address' => 'شارع عمر المختار - مقابل البلدية، خانيونس',
    'phone' => '970599123456',
    'instagram' => 'lumina_salon',
    'cover_image' => 'https://images.unsplash.com/photo-1560066984-138dadb4c035?auto=format&fit=crop&w=800&q=80',
    'rating' => 4.9,
];

$serviceSeeds = [
    ['key' => 'haircut_styling', 'name_ar' => 'قص وتصفيف شعر', 'name_en' => 'Haircut & Styling', 'price' => 70, 'duration' => 45, 'category' => 'Haircut'],
    ['key' => 'full_color', 'name_ar' => 'صبغ شعر كامل', 'name_en' => 'Full Hair Color', 'price' => 180, 'duration' => 120, 'category' => 'Color'],
    ['key' => 'highlights', 'name_ar' => 'هايلايت / بالياج', 'name_en' => 'Highlights / Balayage', 'price' => 220, 'duration' => 150, 'category' => 'Color'],
    ['key' => 'evening_makeup', 'name_ar' => 'مكياج سهرة', 'name_en' => 'Evening Makeup', 'price' => 200, 'duration' => 90, 'category' => 'Makeup'],
    ['key' => 'bridal_makeup', 'name_ar' => 'مكياج عروس', 'name_en' => 'Bridal Makeup', 'price' => 500, 'duration' => 180, 'category' => 'Makeup'],
    ['key' => 'classic_manicure', 'name_ar' => 'مناكير عادي', 'name_en' => 'Classic Manicure', 'price' => 60, 'duration' => 45, 'category' => 'Nails'],
    ['key' => 'gel_manicure', 'name_ar' => 'مناكير جل', 'name_en' => 'Gel Manicure', 'price' => 90, 'duration' => 60, 'category' => 'Nails'],
    ['key' => 'deep_facial', 'name_ar' => 'تنظيف بشرة عميق', 'name_en' => 'Deep Facial', 'price' => 120, 'duration' => 60, 'category' => 'Skincare'],
    ['key' => 'eyelash_extensions', 'name_ar' => 'تركيب رموش', 'name_en' => 'Eyelash Extensions', 'price' => 100, 'duration' => 90, 'category' => 'Lashes'],
    ['key' => 'hair_treatment', 'name_ar' => 'حمام كريم', 'name_en' => 'Hair Treatment', 'price' => 130, 'duration' => 60, 'category' => 'Haircut'],
];

$staffSeeds = [
    [
        'name' => 'أ. سارة',
        'specialization' => 'خبيرة قص وصبغ الشعر',
        'bio' => 'خبرة 8 سنوات',
        'avatar' => 'https://i.pravatar.cc/150?img=1',
        'rating' => 4.9,
        'services' => ['haircut_styling', 'full_color', 'highlights', 'hair_treatment'],
    ],
    [
        'name' => 'أ. ليلى',
        'specialization' => 'خبيرة مكياج',
        'bio' => 'خبرة 5 سنوات',
        'avatar' => 'https://i.pravatar.cc/150?img=2',
        'rating' => 4.8,
        'services' => ['evening_makeup', 'bridal_makeup'],
    ],
    [
        'name' => 'أ. نور',
        'specialization' => 'أخصائية أظافر وعناية بالبشرة',
        'bio' => 'خبرة 6 سنوات',
        'avatar' => 'https://i.pravatar.cc/150?img=3',
        'rating' => 4.7,
        'services' => ['classic_manicure', 'gel_manicure', 'deep_facial'],
    ],
];

$galleryImages = [
    'https://images.unsplash.com/photo-1522337360788-8b13dee7a37e?auto=format&fit=crop&w=800&q=80',
    'https://images.unsplash.com/photo-1600948836101-f9ffda59d250?auto=format&fit=crop&w=800&q=80',
    'https://images.unsplash.com/photo-1595476108010-b4d1f102b1b1?auto=format&fit=crop&w=800&q=80',
];

try {
    $pdo->beginTransaction();

    $salonLookup = $pdo->prepare(
        'SELECT id, owner_id FROM salons
         WHERE name = :base_ar OR name = :base_en OR name_ar = :name_ar OR name_en = :name_en
         ORDER BY id FOR UPDATE'
    );
    $salonLookup->execute([
        'base_ar' => $salonSeed['name_ar'],
        'base_en' => $salonSeed['name_en'],
        'name_ar' => $salonSeed['name_ar'],
        'name_en' => $salonSeed['name_en'],
    ]);
    $matchingSalons = $salonLookup->fetchAll();
    if (count($matchingSalons) !== 1) {
        throw new RuntimeException('Expected exactly one Lumina salon record; no data was seeded.');
    }
    $salonId = (int) $matchingSalons[0]['id'];
    $ownerId = (int) ($matchingSalons[0]['owner_id'] ?? 0);

    if ($ownerId < 1) {
        $linkedOwners = $pdo->prepare(
            "SELECT id FROM users WHERE role = 'salon_owner' AND salon_id = :salon_id ORDER BY id FOR UPDATE"
        );
        $linkedOwners->execute(['salon_id' => $salonId]);
        $matchingOwners = $linkedOwners->fetchAll(PDO::FETCH_COLUMN);
        if (count($matchingOwners) !== 1) {
            throw new RuntimeException('Could not unambiguously identify the salon owner; no data was seeded.');
        }
        $ownerId = (int) $matchingOwners[0];
    }

    $ownerLookup = $pdo->prepare('SELECT role, salon_id FROM users WHERE id = :owner_id FOR UPDATE');
    $ownerLookup->execute(['owner_id' => $ownerId]);
    $owner = $ownerLookup->fetch();
    if (!$owner || $owner['role'] !== 'salon_owner') {
        throw new RuntimeException('The matched salon owner account is missing or is not a salon owner.');
    }
    if ($owner['salon_id'] !== null && (int) $owner['salon_id'] > 0 && (int) $owner['salon_id'] !== $salonId) {
        throw new RuntimeException('The matched owner is linked to a different salon; no data was seeded.');
    }

    $salonUpdate = $pdo->prepare(
        'UPDATE salons SET owner_id = :owner_id, name = :name, name_ar = :name_ar, name_en = :name_en,
         description = :description, description_ar = :description_ar, description_en = :description_en,
         city = :city, address = :address, phone = :phone, instagram = :instagram,
         cover_image = :cover_image, rating = :rating
         WHERE id = :salon_id'
    );
    $salonUpdate->execute([
        'owner_id' => $ownerId,
        'name' => $salonSeed['name_ar'],
        'name_ar' => $salonSeed['name_ar'],
        'name_en' => $salonSeed['name_en'],
        'description' => $salonSeed['description_ar'],
        'description_ar' => $salonSeed['description_ar'],
        'description_en' => $salonSeed['description_en'],
        'city' => $salonSeed['city'],
        'address' => $salonSeed['address'],
        'phone' => $salonSeed['phone'],
        'instagram' => $salonSeed['instagram'],
        'cover_image' => $salonSeed['cover_image'],
        'rating' => $salonSeed['rating'],
        'salon_id' => $salonId,
    ]);

    if ($owner['salon_id'] === null || (int) $owner['salon_id'] === 0) {
        $linkOwner = $pdo->prepare('UPDATE users SET salon_id = :salon_id WHERE id = :owner_id');
        $linkOwner->execute(['salon_id' => $salonId, 'owner_id' => $ownerId]);
    }

    $serviceIds = [];
    $serviceLookup = $pdo->prepare(
        'SELECT id FROM services
         WHERE salon_id = :salon_id
           AND (name = :base_ar OR name = :base_en OR name_ar = :name_ar OR name_en = :name_en)
         ORDER BY id FOR UPDATE'
    );
    $serviceUpdate = $pdo->prepare(
        'UPDATE services SET name = :name, name_ar = :name_ar, name_en = :name_en,
         price = :price, duration_minutes = :duration, category = :category
         WHERE id = :id AND salon_id = :salon_id'
    );
    $serviceInsert = $pdo->prepare(
        'INSERT INTO services (salon_id, name, name_ar, name_en, price, duration_minutes, category)
         VALUES (:salon_id, :name, :name_ar, :name_en, :price, :duration, :category)'
    );
    foreach ($serviceSeeds as $service) {
        $serviceLookup->execute([
            'salon_id' => $salonId,
            'base_ar' => $service['name_ar'],
            'base_en' => $service['name_en'],
            'name_ar' => $service['name_ar'],
            'name_en' => $service['name_en'],
        ]);
        $matchingServices = $serviceLookup->fetchAll(PDO::FETCH_COLUMN);
        if (count($matchingServices) > 1) {
            throw new RuntimeException('Duplicate service names were found for ' . $service['name_ar'] . '.');
        }
        $values = [
            'salon_id' => $salonId,
            'name' => $service['name_ar'],
            'name_ar' => $service['name_ar'],
            'name_en' => $service['name_en'],
            'price' => $service['price'],
            'duration' => $service['duration'],
            'category' => $service['category'],
        ];
        if ($matchingServices) {
            $values['id'] = (int) $matchingServices[0];
            $serviceUpdate->execute($values);
            $serviceId = $values['id'];
        } else {
            $serviceInsert->execute($values);
            $serviceId = (int) $pdo->lastInsertId();
        }
        $serviceIds[$service['key']] = $serviceId;
    }

    $staffLookup = $pdo->prepare('SELECT id FROM staff WHERE salon_id = :salon_id AND name = :name ORDER BY id FOR UPDATE');
    $staffUpdate = $pdo->prepare(
        'UPDATE staff SET name = :name, specialization = :specialization, bio = :bio, avatar = :avatar, rating = :rating,
         working_days = :working_days, start_time = :start_time, end_time = :end_time, service_ids = :service_ids
         WHERE id = :id AND salon_id = :salon_id'
    );
    $staffInsert = $pdo->prepare(
        'INSERT INTO staff
         (salon_id, name, specialization, bio, avatar, rating, working_days, start_time, end_time, service_ids)
         VALUES (:salon_id, :name, :specialization, :bio, :avatar, :rating, :working_days, :start_time, :end_time, :service_ids)'
    );
    foreach ($staffSeeds as $member) {
        $staffLookup->execute(['salon_id' => $salonId, 'name' => $member['name']]);
        $matchingStaff = $staffLookup->fetchAll(PDO::FETCH_COLUMN);
        if (count($matchingStaff) > 1) {
            throw new RuntimeException('Duplicate staff names were found for ' . $member['name'] . '.');
        }
        $values = [
            'salon_id' => $salonId,
            'name' => $member['name'],
            'specialization' => $member['specialization'],
            'bio' => $member['bio'],
            'avatar' => $member['avatar'],
            'rating' => $member['rating'],
            'working_days' => json_encode([0, 1, 2, 3, 4, 5, 6], JSON_THROW_ON_ERROR),
            'start_time' => '10:00:00',
            'end_time' => '20:00:00',
            'service_ids' => json_encode(array_map(
                static fn (string $serviceKey): int => $serviceIds[$serviceKey],
                $member['services']
            ), JSON_THROW_ON_ERROR),
        ];
        if ($matchingStaff) {
            $values['id'] = (int) $matchingStaff[0];
            $staffUpdate->execute($values);
        } else {
            $staffInsert->execute($values);
        }
    }

    $hoursLookup = $pdo->prepare('SELECT id FROM working_hours WHERE salon_id = :salon_id AND day_of_week = :day');
    $hoursUpdate = $pdo->prepare(
        'UPDATE working_hours SET start_time = :start_time, end_time = :end_time, is_closed = 0
         WHERE salon_id = :salon_id AND day_of_week = :day'
    );
    $hoursInsert = $pdo->prepare(
        'INSERT INTO working_hours (salon_id, day_of_week, start_time, end_time, is_closed)
         VALUES (:salon_id, :day, :start_time, :end_time, 0)'
    );
    for ($day = 0; $day <= 6; $day++) {
        $startTime = $day === 5 ? '14:00:00' : '10:00:00';
        $hoursLookup->execute(['salon_id' => $salonId, 'day' => $day]);
        if ($hoursLookup->fetchColumn()) {
            $hoursUpdate->execute([
                'start_time' => $startTime,
                'end_time' => '20:00:00',
                'salon_id' => $salonId,
                'day' => $day,
            ]);
        } else {
            $hoursInsert->execute([
                'salon_id' => $salonId,
                'day' => $day,
                'start_time' => $startTime,
                'end_time' => '20:00:00',
            ]);
        }
    }

    $galleryLookup = $pdo->prepare('SELECT id FROM gallery WHERE salon_id = :salon_id AND image_path = :image_path ORDER BY id FOR UPDATE');
    $galleryUpdate = $pdo->prepare(
        'UPDATE gallery SET image_type = :image_type, sort_order = :sort_order
         WHERE id = :id AND salon_id = :salon_id'
    );
    $galleryInsert = $pdo->prepare(
        'INSERT INTO gallery (salon_id, image_path, image_type, sort_order)
         VALUES (:salon_id, :image_path, :image_type, :sort_order)'
    );
    foreach ($galleryImages as $sortOrder => $imagePath) {
        $galleryLookup->execute(['salon_id' => $salonId, 'image_path' => $imagePath]);
        $galleryId = (int) $galleryLookup->fetchColumn();
        if ($galleryId > 0) {
            $galleryUpdate->execute([
                'image_type' => 'work',
                'sort_order' => $sortOrder,
                'id' => $galleryId,
                'salon_id' => $salonId,
            ]);
        } else {
            $galleryInsert->execute([
                'salon_id' => $salonId,
                'image_path' => $imagePath,
                'image_type' => 'work',
                'sort_order' => $sortOrder,
            ]);
        }
    }

    $pdo->commit();
    echo json_encode([
        'status' => 'success',
        'salon_id' => $salonId,
        'owner_id' => $ownerId,
        'services' => count($serviceSeeds),
        'staff' => count($staffSeeds),
        'working_days' => 7,
        'gallery_images' => count($galleryImages),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Lumina seed failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
