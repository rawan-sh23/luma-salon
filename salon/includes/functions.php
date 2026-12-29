<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_price(mixed $price, string $currency = 'ILS'): string
{
    if (!is_numeric($price)) {
        return '';
    }

    return number_format((float) $price, 0) . ' ' . $currency;
}

function get_stars(mixed $rating): string
{
    $rating = max(0, min(5, (int) round((float) $rating)));
    return str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
}

function salon_value(array $salon, array $keys, mixed $default = ''): mixed
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $salon) && $salon[$key] !== null && $salon[$key] !== '') {
            return $salon[$key];
        }
    }

    return $default;
}

function localized_text_attributes(array $record, array $keys, string $fallback = ''): string
{
    // Keep bilingual database fields switchable without reloading the current page.
    $localizedValues = [];
    foreach (['en', 'ar'] as $language) {
        $localizedKeys = array_map(
            static fn (string $key): string => $key . '_' . $language,
            $keys
        );
        if ($language === 'ar') {
            $localizedKeys = array_merge($localizedKeys, array_map(
                static fn (string $key): string => $key . '_en',
                $keys
            ));
        }
        $localizedValues[$language] = (string) salon_value(
            $record,
            array_merge($localizedKeys, $keys),
            $fallback
        );
    }

    return 'data-i18n-en="' . e($localizedValues['en']) . '" data-i18n-ar="' . e($localizedValues['ar']) . '"';
}

function category_translation_key(string $category): ?string
{
    // Normalize common English and Arabic category labels to the shared translation keys.
    $normalized = function_exists('mb_strtolower')
        ? mb_strtolower(trim($category), 'UTF-8')
        : strtolower(trim($category));
    $normalized = preg_replace('/[\s_-]+/u', ' ', $normalized) ?? $normalized;

    $aliases = [
        'braids' => 'braids', 'braid' => 'braids', 'ضفائر' => 'braids', 'ضفيرة' => 'braids',
        'haircut' => 'haircut', 'hair cut' => 'haircut', 'قص الشعر' => 'haircut', 'قص' => 'haircut',
        'nails' => 'nails', 'nail' => 'nails', 'الأظافر' => 'nails', 'اظافر' => 'nails',
        'makeup' => 'makeup', 'make up' => 'makeup', 'المكياج' => 'makeup', 'مكياج' => 'makeup',
        'lashes' => 'lashes', 'eyelashes' => 'lashes', 'الرموش' => 'lashes', 'رموش' => 'lashes',
        'hair color' => 'color', 'hair colouring' => 'color', 'hair coloring' => 'color',
        'color' => 'color', 'صبغة الشعر' => 'color', 'صبغة' => 'color',
        'skincare' => 'skincare', 'skin care' => 'skincare', 'العناية بالبشرة' => 'skincare',
        'massage' => 'massage', 'المساج' => 'massage', 'تدليك' => 'massage',
        'facial' => 'facial', 'facials' => 'facial', 'عناية بالوجه' => 'facial', 'الوجه' => 'facial',
        'waxing' => 'waxing', 'إزالة الشعر' => 'waxing', 'ازالة الشعر' => 'waxing',
        'eyebrows' => 'eyebrows', 'brows' => 'eyebrows', 'الحواجب' => 'eyebrows',
        'hair styling' => 'hairStyling', 'hairstyling' => 'hairStyling', 'تصفيف الشعر' => 'hairStyling',
        'spa' => 'spa', 'سبا' => 'spa',
        'manicure' => 'manicure', 'مانيكير' => 'manicure',
        'pedicure' => 'pedicure', 'باديكير' => 'pedicure',
        'beauty & wellness' => 'beautyWellness', 'beauty and wellness' => 'beautyWellness',
        'الجمال والعناية' => 'beautyWellness', 'الجمال والعافية' => 'beautyWellness',
    ];

    return $aliases[$normalized] ?? null;
}

function load_salons(?string $city = null): array
{
    $pdo = get_db();
    $statement = $city !== null && $city !== ''
        ? $pdo->prepare('SELECT * FROM salons WHERE city = :city')
        : $pdo->prepare('SELECT * FROM salons');
    $statement->execute($city !== null && $city !== '' ? ['city' => $city] : []);
    return $statement->fetchAll();
}

function salon_name(array $salon): string
{
    return (string) salon_value($salon, ['name', 'salon_name', 'title'], '');
}

function salon_location(array $salon): string
{
    $city = (string) salon_value($salon, ['city', 'city_name', 'location', 'area'], '');
    $address = (string) salon_value($salon, ['address', 'address_line', 'street'], '');

    if ($city !== '' && $address !== '' && stripos($address, $city) === false) {
        return $address . ', ' . $city;
    }

    return $address !== '' ? $address : $city;
}

function salon_rating(array $salon): float
{
    return (float) salon_value($salon, ['average_rating', 'rating', 'stars'], 0);
}

function salon_review_count(array $salon): int
{
    return (int) salon_value($salon, ['review_count', 'reviews_count', 'total_reviews'], 0);
}

function salon_image(array $salon, int $index = 0): string
{
    $image = salon_value($salon, ['cover_image', 'image_url', 'image', 'photo', 'cover', 'logo']);
    $hasSafeScheme = is_string($image) && preg_match('/^https?:\/\//i', $image);
    $isRelativePath = is_string($image) && $image !== '' && !str_contains($image, "\0")
        && !str_starts_with($image, '//') && !preg_match('/^[a-z][a-z0-9+.-]*:/i', $image);
    if ($hasSafeScheme || $isRelativePath) {
        return $image;
    }

    $fallbacks = [
        'https://images.unsplash.com/photo-1560066984-138dadb4c035?auto=format&fit=crop&w=960&q=85',
        'https://images.unsplash.com/photo-1521590832167-7bcbfaa6381f?auto=format&fit=crop&w=960&q=85',
        'https://images.unsplash.com/photo-1600948836101-f9ffda59d250?auto=format&fit=crop&w=960&q=85',
        'https://images.unsplash.com/photo-1487412947147-5cebf100ffc2?auto=format&fit=crop&w=960&q=85',
    ];

    return $fallbacks[$index % count($fallbacks)];
}

function salon_card(array $salon, int $index = 0, bool $recommended = false): void
{
    $name = salon_name($salon);
    $location = salon_location($salon);
    $rating = salon_rating($salon);
    $category = (string) salon_value($salon, ['category', 'salon_category', 'type', 'specialty'], '');
    $serviceCategories = (string) salon_value($salon, ['service_categories'], $category);
    $serviceSearch = (string) salon_value($salon, ['service_search'], '');
    $city = (string) salon_value($salon, ['city', 'city_name', 'location', 'area'], '');
    $price = salon_value($salon, ['starting_price', 'price_from', 'min_price']);
    $salonId = (int) salon_value($salon, ['id', 'salon_id'], 0);
    $detailsUrl = $salonId > 0 ? 'salon-details.php?id=' . $salonId : 'salons.php';
    $bookingUrl = $salonId > 0 ? 'booking.php?salon_id=' . $salonId : $detailsUrl;
    $isFavorite = in_array($salonId, salon_favorite_ids(), true);
    $categoryTranslation = category_translation_key($category);
    ?>
    <article class="salon-card reveal"
        data-search="<?= e($name . ' ' . salon_location($salon) . ' ' . $category . ' ' . $serviceSearch) ?>"
        data-city="<?= e($city) ?>"
        data-category="<?= e($serviceCategories) ?>" data-rating="<?= e($rating) ?>"
        data-price="<?= e(is_numeric($price) ? $price : '') ?>">
        <div class="salon-card__media">
            <a class="salon-card__image-link" href="<?= e($detailsUrl) ?>" aria-label="<?= e($name !== '' ? $name : 'Beauty studio') ?>">
                <img class="salon-card__image" src="<?= e(salon_image($salon, $index)) ?>" alt="<?= e($name !== '' ? $name : 'Beauty studio') ?>" loading="lazy">
                <?php if ($recommended): ?>
                    <span class="salon-card__badge" data-i18n="highlyRecommended">Highly recommended</span>
                <?php endif; ?>
                <span class="salon-card__category"><?php if ($category !== ''): ?><span <?= $categoryTranslation ? 'data-i18n="' . e($categoryTranslation) . '"' : localized_text_attributes($salon, ['category', 'salon_category', 'type', 'specialty'], $category) ?>><?= e($category) ?></span><?php else: ?><span data-i18n="beautyWellness">Beauty & wellness</span><?php endif; ?></span>
            </a>
            <?php if ($salonId > 0): ?>
                <button class="salon-card__favorite" type="button" data-favorite-toggle="<?= $salonId ?>"
                    aria-label="Add to favorites" data-i18n-aria-label="addFavorite"
                    aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"><?= $isFavorite ? '♥' : '♡' ?></button>
            <?php endif; ?>
        </div>
        <div class="salon-card__body">
            <div class="salon-card__heading">
                <h3><?php if ($name !== ''): ?><span <?= localized_text_attributes($salon, ['name', 'salon_name', 'title'], $name) ?>><?= e($name) ?></span><?php else: ?><span data-i18n="salonFallbackName">Beauty studio</span><?php endif; ?></h3>
                <span class="salon-card__rating"><span aria-label="Rating"><?= e(get_stars($rating)) ?></span>
                    <strong><?= e(number_format($rating, 1)) ?></strong></span>
            </div>
            <p class="salon-card__location"><span aria-hidden="true">⌖</span> <?php if ($location !== ''): ?><?= e($location) ?><?php else: ?><span data-i18n="locationAvailable">Location available soon</span><?php endif; ?></p>
            <div class="salon-card__meta">
                <span><?= e(number_format(salon_review_count($salon))) ?> <span data-i18n="reviews">reviews</span></span>
                <?php if ($price !== ''): ?>
                    <span><?= e(format_price($price)) ?> <span data-i18n="from">from</span></span>
                <?php endif; ?>
            </div>
            <a class="button button--small button--outline salon-card__action" href="<?= e($bookingUrl) ?>" data-i18n="bookNow">Book now</a>
        </div>
    </article>
    <?php
}

function sort_salons(array &$salons, string $sort): void
{
    usort($salons, static function (array $a, array $b) use ($sort): int {
        if ($sort === 'newest') {
            $aDate = salon_sort_date($a);
            $bDate = salon_sort_date($b);
            return $bDate <=> $aDate;
        }

        if ($sort === 'most_booked') {
            return (int) salon_value($b, ['booking_count', 'appointments_count', 'total_bookings'], 0)
                <=> (int) salon_value($a, ['booking_count', 'appointments_count', 'total_bookings'], 0);
        }

        return salon_rating($b) <=> salon_rating($a);
    });
}

function salon_sort_date(array $salon): int
{
    $date = salon_value($salon, ['created_at', 'created', 'id'], 0);
    if (is_numeric($date)) {
        return (int) $date;
    }

    $timestamp = strtotime((string) $date);
    return $timestamp === false ? 0 : $timestamp;
}

function salon_favorite_ids(): array
{
    static $favoriteIds = null;
    if ($favoriteIds !== null) {
        return $favoriteIds;
    }

    $favoriteIds = [];
    if (!function_exists('current_user_id') || current_user_id() === null) {
        return $favoriteIds;
    }

    try {
        $statement = get_db()->prepare('SELECT salon_id FROM favorites WHERE user_id = :user_id');
        $statement->execute(['user_id' => current_user_id()]);
        $favoriteIds = array_map('intval', array_column($statement->fetchAll(), 'salon_id'));
    } catch (PDOException $exception) {
        error_log('Favorite list lookup error: ' . $exception->getMessage());
    }

    return $favoriteIds;
}
