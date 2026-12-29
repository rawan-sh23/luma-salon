<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/booking_helpers.php';

$salonId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$pageTitle = 'Salon details — Luma';
$activePage = 'salons';
$databaseError = false;
$salon = null;
$services = [];
$staffMembers = [];
$hours = [];
$reviews = [];
$packages = [];
$reviewCount = 0;
$gallery = [];
$averageRating = 0.0;

if ($salonId) {
    try {
        $pdo = get_db();
        $salonStatement = $pdo->prepare('SELECT * FROM salons WHERE id = :salon_id LIMIT 1');
        $salonStatement->execute(['salon_id' => $salonId]);
        $salon = $salonStatement->fetch() ?: null;
        if ($salon) {
            $pageTitle = salon_name($salon) . ' — Luma';
            $pageTitleAr = (string) salon_value(
                $salon,
                ['name_ar', 'salon_name_ar', 'title_ar', 'name_en', 'salon_name_en', 'name', 'salon_name', 'title'],
                'Luma'
            ) . ' — لوما';
            $serviceStatement = $pdo->prepare('SELECT * FROM services WHERE salon_id = :salon_id ORDER BY id');
            $serviceStatement->execute(['salon_id' => $salonId]);
            $services = $serviceStatement->fetchAll();

            if (db_table_columns($pdo, 'packages')) {
                $packageStatement = $pdo->prepare('SELECT * FROM packages WHERE salon_id = :salon_id AND is_active = 1 ORDER BY id DESC');
                $packageStatement->execute(['salon_id' => $salonId]);
                foreach ($packageStatement->fetchAll() as $packageRow) {
                    $packageDetails = load_salon_package(
                        $pdo,
                        $salonId,
                        (int) salon_value($packageRow, ['id', 'package_id'], 0)
                    );
                    if ($packageDetails) {
                        $packages[] = $packageDetails;
                    }
                }
            }

            $staffStatement = $pdo->prepare('SELECT * FROM staff WHERE salon_id = :salon_id ORDER BY id');
            $staffStatement->execute(['salon_id' => $salonId]);
            $staffMembers = $staffStatement->fetchAll();

            $hoursStatement = $pdo->prepare('SELECT * FROM working_hours WHERE salon_id = :salon_id');
            $hoursStatement->execute(['salon_id' => $salonId]);
            $hours = $hoursStatement->fetchAll();

            $reviewColumns = db_table_columns($pdo, 'reviews');
            $visibilityColumn = db_pick_column($reviewColumns, ['is_approved', 'approved', 'is_visible']);
            $reviewStatusColumn = db_pick_column($reviewColumns, ['status']);
            $reviewFilter = $visibilityColumn
                ? ' AND `' . $visibilityColumn . '` = 1'
                : ($reviewStatusColumn ? " AND LOWER(`" . $reviewStatusColumn . "`) = 'approved'" : '');
            $reviewSummary = $pdo->prepare(
                'SELECT COUNT(*) AS review_count, AVG(rating) AS average_rating FROM reviews WHERE salon_id = :salon_id' . $reviewFilter
            );
            $reviewSummary->execute(['salon_id' => $salonId]);
            $summary = $reviewSummary->fetch() ?: [];
            $reviewCount = (int) salon_value($summary, ['review_count'], 0);
            $averageRating = (float) salon_value($summary, ['average_rating'], salon_rating($salon));

            $reviewStatement = $pdo->prepare(
                'SELECT * FROM reviews WHERE salon_id = :salon_id' . $reviewFilter . ' ORDER BY created_at DESC LIMIT 30'
            );
            $reviewStatement->execute(['salon_id' => $salonId]);
            $reviews = $reviewStatement->fetchAll();

            if (db_table_columns($pdo, 'gallery')) {
                $galleryStatement = $pdo->prepare('SELECT image_path, caption FROM gallery WHERE salon_id = :salon_id ORDER BY sort_order ASC, id DESC');
                $galleryStatement->execute(['salon_id' => $salonId]);
                foreach ($galleryStatement->fetchAll() as $galleryItem) {
                    if ((string) salon_value($galleryItem, ['image_path'], '') !== '') {
                        $gallery[] = [
                            'path' => (string) $galleryItem['image_path'],
                            'caption' => (string) salon_value($galleryItem, ['caption'], ''),
                            'type' => (string) salon_value($galleryItem, ['image_type'], 'work'),
                        ];
                    }
                }
            }

            $rawGallery = salon_value($salon, ['gallery', 'gallery_images'], '');
            if (is_string($rawGallery) && $rawGallery !== '') {
                $decodedGallery = json_decode($rawGallery, true);
                if (is_array($decodedGallery)) {
                    foreach (array_values(array_filter($decodedGallery, 'is_string')) as $imagePath) {
                        $gallery[] = ['path' => $imagePath, 'caption' => '', 'type' => 'work'];
                    }
                }
            }
        }
    } catch (PDOException $exception) {
        error_log('Salon details database error: ' . $exception->getMessage());
        $databaseError = true;
    }
}

$salonName = $salon ? salon_name($salon) : '';
$salonNameAttributes = $salon ? localized_text_attributes($salon, ['name', 'salon_name', 'title'], $salonName) : '';
$salonPhone = $salon ? (string) salon_value($salon, ['phone', 'phone_number', 'contact_phone']) : '';
$instagram = $salon ? trim((string) salon_value($salon, ['instagram', 'instagram_url', 'social_instagram'])) : '';
$instagramUrl = $instagram !== '' && !preg_match('/^https?:\/\//i', $instagram)
    ? 'https://instagram.com/' . ltrim($instagram, '@')
    : $instagram;
$weekDays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
require __DIR__ . '/includes/header.php';
?>
<?php if ($databaseError): ?>
    <section class="section"><div class="container"><p class="error-state" role="alert" data-i18n="databaseUnavailable">We couldn’t load salon details right now.</p></div></section>
<?php elseif (!$salon): ?>
    <section class="section"><div class="container"><p class="error-state" role="alert" data-i18n="salonNotFound">This salon could not be found.</p><a class="button button--plum" href="salons.php" data-i18n="exploreSalons">Explore salons</a></div></section>
<?php else: ?>
    <section class="profile-cover">
        <img class="profile-cover__image" src="<?= e(salon_image($salon)) ?>" alt="<?= e($salonName) ?>" fetchpriority="high">
        <div class="profile-cover__overlay" aria-hidden="true"></div>
        <div class="container profile-cover__content reveal is-visible">
            <div class="profile-badges"><span class="salon-card__badge" data-i18n="highlyRecommended">Highly recommended</span><span class="profile-badge" data-i18n="bestInClass">Best in class</span></div>
            <p class="eyebrow"><?= e(salon_location($salon)) ?></p>
            <h1 <?= $salonNameAttributes ?>><?= e($salonName) ?></h1>
            <div class="profile-rating"><span><?= e(get_stars($averageRating)) ?></span><strong><?= e(number_format($averageRating, 1)) ?></strong><span><?= e($reviewCount) ?> <span data-i18n="reviews">reviews</span></span></div>
        </div>
    </section>
    <section class="profile-info">
        <div class="container profile-info__grid">
            <div class="profile-info__item"><span class="profile-info__icon" aria-hidden="true">⌖</span><span><strong data-i18n="address">Address</strong><small><?= e(salon_location($salon)) ?></small></span></div>
            <?php if ($salonPhone !== ''): ?>
                <a class="profile-info__item" href="tel:<?= e($salonPhone) ?>"><span class="profile-info__icon" aria-hidden="true">⌕</span><span><strong data-i18n="phoneNumber">Phone</strong><small><?= e($salonPhone) ?></small></span></a>
            <?php endif; ?>
            <?php if ($instagramUrl !== ''): ?>
                <a class="profile-info__item" href="<?= e($instagramUrl) ?>" target="_blank" rel="noopener noreferrer"><span class="profile-info__icon" aria-hidden="true">◎</span><span><strong>Instagram</strong><small><?= e($instagram) ?></small></span></a>
            <?php endif; ?>
            <div class="profile-info__item"><span class="profile-info__icon" aria-hidden="true">◷</span><span><strong data-i18n="workingHours">Working hours</strong><small data-i18n="seeHoursBelow">See weekly schedule below</small></span></div>
        </div>
    </section>
    <section class="section profile-body">
        <div class="container">
            <div class="detail-tabs" role="tablist" aria-label="Salon information" data-i18n-aria-label="salonInformation">
                <button class="detail-tab is-active" type="button" role="tab" aria-selected="true" aria-controls="tab-services" data-tab-target="tab-services" data-i18n="services">Services</button>
                <button class="detail-tab" type="button" role="tab" aria-selected="false" aria-controls="tab-staff" data-tab-target="tab-staff" data-i18n="staff">Our team</button>
                <button class="detail-tab" type="button" role="tab" aria-selected="false" aria-controls="tab-reviews" data-tab-target="tab-reviews" data-i18n="reviewsTab">Reviews</button>
                <button class="detail-tab" type="button" role="tab" aria-selected="false" aria-controls="tab-gallery" data-tab-target="tab-gallery" data-i18n="gallery">Gallery</button>
                <button class="detail-tab" type="button" role="tab" aria-selected="false" aria-controls="tab-hours" data-tab-target="tab-hours" data-i18n="hours">Hours</button>
            </div>
            <div class="detail-tab-panel is-active" id="tab-services" role="tabpanel">
                <div class="section-heading"><div><p class="eyebrow" data-i18n="servicesMenu">THE MENU</p><h2 data-i18n="chooseYourService">Choose your service</h2></div></div>
                <?php if ($services): ?>
                    <div class="service-list">
                        <?php foreach ($services as $service):
                            $serviceId = (int) salon_value($service, ['id', 'service_id'], 0);
                            $duration = service_duration_minutes($service);
                            $servicePrice = (float) salon_value($service, ['price', 'cost', 'service_price'], 0);
                            $serviceName = (string) salon_value($service, ['name', 'service_name', 'title'], 'Service');
                            $serviceDescription = (string) salon_value($service, ['description'], '');
                            $serviceCategory = (string) salon_value($service, ['category', 'type'], 'Beauty service');
                            $serviceCategoryKey = category_translation_key($serviceCategory);
                        ?>
                            <article class="service-row reveal">
                                <div><span class="service-row__category" <?= $serviceCategoryKey ? 'data-i18n="' . e($serviceCategoryKey) . '"' : localized_text_attributes($service, ['category', 'type'], $serviceCategory) ?>><?= e($serviceCategory) ?></span><h3 <?= localized_text_attributes($service, ['name', 'service_name', 'title'], $serviceName) ?>><?= e($serviceName) ?></h3><p <?= localized_text_attributes($service, ['description'], $serviceDescription) ?>><?= e($serviceDescription) ?></p><small><?= e($duration) ?> <span data-i18n="minutes">min</span></small></div>
                                <div class="service-row__action"><strong><?= e(format_price($servicePrice)) ?></strong><a class="button button--small button--plum" href="booking.php?salon_id=<?= $salonId ?>&amp;service_id=<?= $serviceId ?>" data-i18n="book">Book</a></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty-state" data-i18n="noServices">Services will be listed here soon.</p>
                <?php endif; ?>
                <?php if ($packages): ?>
                    <section class="profile-packages">
                        <div class="section-heading"><div><p class="eyebrow" data-i18n="packages">Packages</p><h2 data-i18n="packageOffers">Service bundles, <em>beautifully priced</em></h2></div></div>
                        <div class="package-grid">
                            <?php foreach ($packages as $packageDetails):
                                $package = $packageDetails['package'];
                                $packageName = (string) salon_value($package, ['name', 'package_name'], 'Package');
                                $firstServiceId = (int) salon_value($packageDetails['services'][0], ['id', 'service_id'], 0);
                            ?>
                                <article class="package-card reveal">
                                    <span class="eyebrow" data-i18n="packages">PACKAGE</span>
                                    <h3><?= e($packageName) ?></h3>
                                    <p <?= localized_text_attributes($package, ['description'], (string) salon_value($package, ['description'], '')) ?>><?= e(salon_value($package, ['description'], '')) ?></p>
                                    <ul><?php foreach ($packageDetails['services'] as $packageService): ?><li><?= e(salon_value($packageService, ['name', 'service_name'], 'Service')) ?></li><?php endforeach; ?></ul>
                                    <div class="package-card__price"><strong><?= e(format_price($packageDetails['price'])) ?></strong><del><?= e(format_price($packageDetails['price'] + $packageDetails['savings'])) ?></del></div>
                                    <a class="button button--small button--plum" href="booking.php?salon_id=<?= $salonId ?>&amp;package_id=<?= (int) salon_value($package, ['id', 'package_id'], 0) ?>&amp;service_id=<?= $firstServiceId ?>" data-i18n="bookPackage">Book this package</a>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
            <div class="detail-tab-panel" id="tab-staff" role="tabpanel" hidden>
                <div class="section-heading"><div><p class="eyebrow" data-i18n="meetTheTeam">MEET THE TEAM</p><h2 data-i18n="ourBeautyPros">Our beauty pros</h2></div></div>
                <?php if ($staffMembers): ?>
                    <div class="staff-grid">
                        <?php foreach ($staffMembers as $member):
                            $memberId = (int) salon_value($member, ['id', 'staff_id'], 0);
                            $memberName = (string) salon_value($member, ['name', 'full_name'], 'Beauty professional');
                            $memberImage = salon_value($member, ['avatar', 'image_url', 'photo']);
                        ?>
                            <article class="staff-card reveal">
                                <img src="<?= e(salon_image(['image_url' => $memberImage], $memberId)) ?>" alt="<?= e($memberName) ?>" loading="lazy">
                                <h3><?= e($memberName) ?></h3><p><?= e(salon_value($member, ['specialization', 'specialty', 'title'], 'Beauty professional')) ?></p>
                                <span class="staff-card__rating">★ <?= e(number_format((float) salon_value($member, ['rating', 'average_rating'], 0), 1)) ?></span>
                                <a class="button button--small button--outline" href="booking.php?salon_id=<?= $salonId ?>&amp;staff_id=<?= $memberId ?>" data-i18n="bookWithPro">Book with this pro</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty-state" data-i18n="noStaff">The salon team will be listed here soon.</p>
                <?php endif; ?>
            </div>
            <div class="detail-tab-panel" id="tab-reviews" role="tabpanel" hidden>
                <div class="section-heading"><div><p class="eyebrow" data-i18n="kindWords">KIND WORDS</p><h2><span data-i18n="guestReviews">Guest reviews</span> <small class="review-average"><?= e(number_format($averageRating, 1)) ?> ★</small></h2></div></div>
                <?php if ($reviews): ?>
                    <div class="review-list">
                        <?php foreach ($reviews as $review): ?>
                            <article class="review-card reveal"><div class="review-card__top"><strong><?= e(salon_value($review, ['client_name', 'reviewer_name', 'name'], 'A Luma guest')) ?></strong><span><?= e(get_stars(salon_value($review, ['rating', 'stars'], 0))) ?></span></div><p><?= nl2br(e(salon_value($review, ['comment', 'review', 'text'], ''))) ?></p><time><?= e(salon_value($review, ['created_at', 'created'], '')) ?></time></article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty-state" data-i18n="noReviews">Be the first to share a review.</p>
                <?php endif; ?>
            </div>
            <div class="detail-tab-panel" id="tab-gallery" role="tabpanel" hidden>
                <div class="section-heading"><div><p class="eyebrow" data-i18n="galleryEyebrow">A LOOK INSIDE</p><h2 data-i18n="salonGallery">The salon gallery</h2></div></div>
                <?php if ($gallery): ?>
                    <div class="gallery-grid"><?php foreach ($gallery as $index => $image):
                        $imagePath = is_array($image) ? (string) salon_value($image, ['path'], '') : (string) $image;
                        $imageCaption = is_array($image) ? (string) salon_value($image, ['caption'], '') : '';
                        $imageType = is_array($image) ? (string) salon_value($image, ['type'], 'work') : 'work';
                    ?><figure class="salon-gallery-item"><img src="<?= e(salon_image(['image_url' => $imagePath], $index)) ?>" alt="<?= e($imageCaption !== '' ? $imageCaption : $salonName) ?>" loading="lazy"><?php if ($imageCaption !== '' || in_array($imageType, ['before', 'after'], true)): ?><figcaption><?= $imageCaption !== '' ? e($imageCaption) : '' ?><?php if (in_array($imageType, ['before', 'after'], true)): ?><span data-i18n="<?= e($imageType) ?>"><?= e(ucfirst($imageType)) ?></span><?php endif; ?></figcaption><?php endif; ?></figure><?php endforeach; ?></div>
                <?php else: ?>
                    <p class="empty-state" data-i18n="noGallery">Photos will be added to the gallery soon.</p>
                <?php endif; ?>
            </div>
            <div class="detail-tab-panel" id="tab-hours" role="tabpanel" hidden>
                <div class="section-heading"><div><p class="eyebrow" data-i18n="planYourVisit">PLAN YOUR VISIT</p><h2 data-i18n="weeklyHours">Weekly hours</h2></div></div>
                <div class="hours-list">
                    <?php foreach ($weekDays as $dayIndex => $day): ?>
                        <?php
                        $dayRows = array_values(array_filter($hours, static function (array $row) use ($dayIndex, $day): bool {
                            $value = strtolower(trim((string) salon_value($row, ['day_of_week', 'day', 'weekday'], '')));
                            return $value === (string) $dayIndex || $value === strtolower($day)
                                || $value === strtolower(substr($day, 0, 3));
                        }));
                        ?>
                        <div class="hours-row"><strong data-i18n="day<?= $dayIndex ?>"><?= e($day) ?></strong>
                            <?php if (!$dayRows || working_hours_closed($dayRows[0])): ?>
                                <span data-i18n="closed">Closed</span>
                            <?php else: ?><span><?= e(salon_value($dayRows[0], ['start_time', 'open_time'], '')) ?> — <?= e(salon_value($dayRows[0], ['end_time', 'close_time'], '')) ?></span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>
    <a class="floating-book button button--plum" href="booking.php?salon_id=<?= $salonId ?>" data-i18n="bookNow">Book now</a>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
