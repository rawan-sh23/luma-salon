<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Explore salons — Luma';
$activePage = 'salons';
$databaseError = false;
$salons = [];
$servicesBySalon = [];
$selectedCity = trim((string) ($_GET['city'] ?? ''));
if (strlen($selectedCity) > 100) {
    $selectedCity = '';
}

try {
    $pdo = get_db();
    $salons = load_salons($selectedCity);
    $cityStatement = $pdo->prepare("SELECT DISTINCT city FROM salons WHERE city IS NOT NULL AND city <> '' ORDER BY city");
    $cityStatement->execute();
    $cities = $cityStatement->fetchAll(PDO::FETCH_COLUMN);
    $serviceStatement = $pdo->query('SELECT salon_id, name, category, price FROM services ORDER BY id');
    foreach ($serviceStatement->fetchAll(PDO::FETCH_ASSOC) as $service) {
        $salonId = (int) $service['salon_id'];
        $category = trim((string) ($service['category'] ?? ''));
        $servicesBySalon[$salonId]['search'][] = trim((string) $service['name'] . ' ' . $category);
        if ($category !== '') {
            $servicesBySalon[$salonId]['categories'][$category] = $category;
        }
        $price = (float) $service['price'];
        if (!isset($servicesBySalon[$salonId]['starting_price']) || $price < $servicesBySalon[$salonId]['starting_price']) {
            $servicesBySalon[$salonId]['starting_price'] = $price;
        }
    }
} catch (PDOException $exception) {
    error_log('Salon listing database error: ' . $exception->getMessage());
    $databaseError = true;
}

$categories = [];
// Font Awesome classes use the shared bilingual category key, not the stored label.
$categoryIcons = [
    'braids' => 'fa-grip-lines',
    'haircut' => 'fa-scissors',
    'nails' => 'fa-hand-sparkles',
    'manicure' => 'fa-hand-sparkles',
    'pedicure' => 'fa-hand-sparkles',
    'makeup' => 'fa-wand-magic-sparkles',
    'lashes' => 'fa-eye',
    'eyebrows' => 'fa-eye',
    'hairStyling' => 'fa-wand-magic-sparkles',
    'color' => 'fa-palette',
    'skincare' => 'fa-leaf',
    'facial' => 'fa-face-smile',
    'massage' => 'fa-hands',
    'spa' => 'fa-spa',
    'waxing' => 'fa-feather',
    'beautyWellness' => 'fa-sparkles',
];
foreach ($salons as &$salon) {
    $salonId = (int) salon_value($salon, ['id', 'salon_id'], 0);
    $serviceData = $servicesBySalon[$salonId] ?? [];
    $salon['service_categories'] = implode(' ', array_values($serviceData['categories'] ?? []));
    $salon['service_search'] = implode(' ', $serviceData['search'] ?? []);
    if (isset($serviceData['starting_price'])) {
        $salon['starting_price'] = $serviceData['starting_price'];
    }
    $category = trim((string) salon_value($salon, ['category', 'salon_category', 'type', 'specialty']));
    $serviceCategoryValues = $serviceData['categories'] ?? [];
    if ($serviceCategoryValues) {
        foreach ($serviceCategoryValues as $serviceCategory) {
            $categories[$serviceCategory] = $serviceCategory;
        }
    } elseif ($category !== '') {
        $categories[$category] = $category;
    }
}
unset($salon);
natcasesort($categories);

$sort = (string) ($_GET['sort'] ?? 'top_rated');
if (!in_array($sort, ['top_rated', 'most_booked', 'newest'], true)) {
    $sort = 'top_rated';
}
sort_salons($salons, $sort);
$query = trim((string) ($_GET['q'] ?? ''));
$selectedCategory = (string) ($_GET['category'] ?? '');
$selectedRating = (string) ($_GET['rating'] ?? '');
$selectedPrice = (string) ($_GET['max_price'] ?? '');

require __DIR__ . '/includes/header.php';
?>
<section class="salons-page-hero section-mesh">
    <div class="container reveal">
        <p class="eyebrow" data-i18n="salonsEyebrow">THE GOOD PEOPLE</p>
        <h1 data-i18n="salonsTitle">Your next favorite <em>salon</em> is here.</h1>
        <p data-i18n="salonsCopy">A thoughtful edit of beauty and wellness spots, all in one place.</p>
    </div>
</section>
<?php if (!$databaseError && $categories): ?>
    <section class="section section--compact">
        <div class="container">
            <div class="section-heading reveal">
                <div class="section-heading__text"><p class="eyebrow" data-i18n="categories">Categories</p><h2 data-i18n="categoryTitle">What are you in the mood for?</h2></div>
            </div>
            <div class="category-row reveal" aria-label="Popular beauty services" data-i18n-aria-label="popularBeautyServices">
                <?php foreach ($categories as $category):
                    $categoryUrl = 'salons.php?category=' . rawurlencode($category);
                    if ($selectedCity !== '') {
                        $categoryUrl .= '&city=' . rawurlencode($selectedCity);
                    }
                    $isActiveCategory = strcasecmp($selectedCategory, $category) === 0;
                    $categoryKey = category_translation_key($category);
                    $categoryIcon = $categoryIcons[$categoryKey] ?? 'fa-wand-magic-sparkles';
                ?>
                    <a class="category-chip<?= $isActiveCategory ? ' is-active' : '' ?>" href="<?= e($categoryUrl) ?>" <?= $isActiveCategory ? 'aria-current="page"' : '' ?>>
                        <span class="category-chip__icon" aria-hidden="true"><i class="fa-solid <?= e($categoryIcon) ?>"></i></span><span <?= $categoryKey ? 'data-i18n="' . e($categoryKey) . '"' : localized_text_attributes(['category' => $category], ['category'], $category) ?>><?= e($category) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>
<section class="section">
    <div class="container">
        <?php if ($databaseError): ?>
            <p class="error-state" role="alert" data-i18n="databaseUnavailable">We couldn’t load salons right now. Please try again in a little while.</p>
        <?php else: ?>
            <div class="explore-layout">
                <aside class="filters reveal">
                    <h2 data-i18n="filters">Filters</h2>
                    <form action="salons.php" method="get" data-filters-form>
                        <input type="hidden" name="sort" value="<?= e($sort) ?>">
                        <div class="filter-field">
                            <label for="salon-search" data-i18n="searchLabel">Search salons</label>
                            <input id="salon-search" name="q" type="search" value="<?= e($query) ?>" placeholder="Salon or service" data-i18n-placeholder="searchPlaceholder" aria-label="Search salons" data-i18n-aria-label="searchLabel">
                        </div>
                        <div class="filter-field">
                            <label for="city-filter" data-i18n="city">City or area</label>
                            <select id="city-filter" name="city">
                                <option value="" data-i18n="allCities" <?= $selectedCity === '' ? 'selected' : '' ?>>All cities</option>
                                <?php if ($selectedCity !== '' && !in_array($selectedCity, $cities, true)): ?>
                                    <option value="<?= e($selectedCity) ?>" selected><?= e($selectedCity) ?></option>
                                <?php endif; ?>
                                <?php foreach ($cities as $city): ?>
                                    <option value="<?= e($city) ?>" <?= $selectedCity === $city ? 'selected' : '' ?>><?= e($city) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-field">
                            <label for="category-filter" data-i18n="category">Service</label>
                            <select id="category-filter" name="category">
                                <option value="" data-i18n="allCategories" <?= $selectedCategory === '' ? 'selected' : '' ?>>All services</option>
                                <?php foreach ($categories as $category): ?>
                                    <?php $categoryKey = category_translation_key($category); ?>
                                    <option value="<?= e($category) ?>" <?= $selectedCategory === $category ? 'selected' : '' ?> <?= $categoryKey ? 'data-i18n="' . e($categoryKey) . '"' : localized_text_attributes(['category' => $category], ['category'], $category) ?>><?= e($category) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-field">
                            <label for="rating-filter" data-i18n="rating">Minimum rating</label>
                            <select id="rating-filter" name="rating">
                                <option value="" data-i18n="anyRating" <?= $selectedRating === '' ? 'selected' : '' ?>>Any rating</option>
                                <option value="4" data-i18n="fourPlus" <?= $selectedRating === '4' ? 'selected' : '' ?>>4+ stars</option>
                                <option value="3" data-i18n="threePlus" <?= $selectedRating === '3' ? 'selected' : '' ?>>3+ stars</option>
                            </select>
                        </div>
                        <div class="filter-field">
                            <label for="price-filter" data-i18n="priceRange">Price range</label>
                            <select id="price-filter" name="max_price">
                                <option value="" data-i18n="anyPrice" <?= $selectedPrice === '' ? 'selected' : '' ?>>Any price</option>
                                <option value="500" data-i18n="under500" <?= $selectedPrice === '500' ? 'selected' : '' ?>>Under 500 EGP</option>
                                <option value="1000" data-i18n="under1000" <?= $selectedPrice === '1000' ? 'selected' : '' ?>>Under 1,000 EGP</option>
                            </select>
                        </div>
                        <div class="filter-actions">
                            <button class="button button--plum" type="submit" data-i18n="applyFilters">Apply filters</button>
                            <a class="clear-link" href="salons.php" data-i18n="clearFilters">Clear all</a>
                        </div>
                    </form>
                </aside>
                <div class="explore-results reveal">
                    <div class="results-bar">
                        <span><strong data-results-count><?= e(count($salons)) ?></strong> <span data-i18n="results">salons to explore</span></span>
                        <form class="filter-field" action="salons.php" method="get">
                            <input type="hidden" name="q" value="<?= e($query) ?>">
                            <input type="hidden" name="city" value="<?= e($selectedCity) ?>">
                            <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
                            <input type="hidden" name="rating" value="<?= e($selectedRating) ?>">
                            <input type="hidden" name="max_price" value="<?= e($selectedPrice) ?>">
                            <label for="sort-filter" data-i18n="sortBy">Sort by</label>
                            <select id="sort-filter" name="sort" data-sort-selector>
                                <option value="top_rated" data-i18n="topRated" <?= $sort === 'top_rated' ? 'selected' : '' ?>>Top rated</option>
                                <option value="most_booked" data-i18n="mostBooked" <?= $sort === 'most_booked' ? 'selected' : '' ?>>Most booked</option>
                                <option value="newest" data-i18n="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                            </select>
                        </form>
                    </div>
                    <div class="salon-grid explore-grid">
                        <?php foreach ($salons as $index => $salon): salon_card($salon, $index, false); endforeach; ?>
                    </div>
                    <p class="empty-state" data-empty-state <?= $salons ? 'hidden' : '' ?>>
                        <span class="empty-state__icon" aria-hidden="true">✧</span>
                        <span data-i18n="noSalons">No salons match those filters yet. Try adjusting your search.</span>
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
