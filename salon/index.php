<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Luma — Beauty, booked beautifully';
$activePage = 'home';
$databaseError = false;

try {
    $allSalons = load_salons();
} catch (PDOException $exception) {
    error_log('Salon homepage database error: ' . $exception->getMessage());
    $allSalons = [];
    $databaseError = true;
}

$featuredSalons = $allSalons;
$topSalons = $allSalons;
$newSalons = $allSalons;
sort_salons($featuredSalons, 'top_rated');
sort_salons($topSalons, 'top_rated');
sort_salons($newSalons, 'newest');
$featuredSalons = array_slice($featuredSalons, 0, 4);
$topSalons = array_slice($topSalons, 0, 4);
$newSalons = array_slice($newSalons, 0, 4);

require __DIR__ . '/includes/header.php';
?>
<section class="hero section-mesh">
    <div class="hero__art" aria-hidden="true"></div>
    <div class="container hero__inner">
        <div class="hero__copy reveal">
            <p class="eyebrow" data-i18n="heroEyebrow">YOUR BEAUTY, YOUR WAY</p>
            <h1 data-i18n="heroTitle">Make time for <em>feeling</em> like you.</h1>
            <p data-i18n="heroCopy">Discover the city’s best beauty and wellness spots, and book a little moment just for you.</p>
            <form class="hero-search" data-search-form action="salons.php" method="get" role="search">
                <span class="hero-search__icon" aria-hidden="true">⌕</span>
                <input type="search" name="q" data-salon-search data-i18n-placeholder="searchPlaceholder" placeholder="Search for a service or salon..." aria-label="Search salons" data-i18n-aria-label="searchLabel">
                <button class="button button--plum" type="submit"><span data-i18n="searchButton">Find your moment</span><span aria-hidden="true">↗</span></button>
            </form>
            <div class="hero__note"><span aria-hidden="true">✦ ✦ ✦</span><span data-i18n="heroNote">A little self-care looks good on you.</span></div>
        </div>
    </div>
</section>

<section class="section section--compact">
    <div class="container">
        <div class="section-heading reveal">
            <div class="section-heading__text"><p class="eyebrow" data-i18n="categories">Categories</p><h2 data-i18n="categoryTitle">What are you in the mood for?</h2></div>
            <a class="text-link" href="salons.php"><span data-i18n="viewAll">View all</span><span aria-hidden="true">↗</span></a>
        </div>
        <div class="category-row reveal" aria-label="Popular beauty services" data-i18n-aria-label="popularBeautyServices">
            <button type="button" class="category-chip" data-category-chip="Braids" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-grip-lines"></i></span><span data-i18n="braids">Braids</span></button>
            <button type="button" class="category-chip" data-category-chip="Haircut" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-scissors"></i></span><span data-i18n="haircut">Haircut</span></button>
            <button type="button" class="category-chip" data-category-chip="Nails" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-hand-sparkles"></i></span><span data-i18n="nails">Nails</span></button>
            <button type="button" class="category-chip" data-category-chip="Makeup" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-wand-magic-sparkles"></i></span><span data-i18n="makeup">Makeup</span></button>
            <button type="button" class="category-chip" data-category-chip="Lashes" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-eye"></i></span><span data-i18n="lashes">Lashes</span></button>
            <button type="button" class="category-chip" data-category-chip="Hair color" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-palette"></i></span><span data-i18n="color">Hair color</span></button>
            <button type="button" class="category-chip" data-category-chip="Skincare" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-leaf"></i></span><span data-i18n="skincare">Skincare</span></button>
            <button type="button" class="category-chip" data-category-chip="Massage" aria-pressed="false"><span class="category-chip__icon" aria-hidden="true"><i class="fa-solid fa-hands"></i></span><span data-i18n="massage">Massage</span></button>
        </div>
    </div>
</section>

<?php if ($databaseError): ?>
    <div class="container"><p class="error-state" role="alert" data-i18n="databaseUnavailable">We couldn’t load salons right now. Please try again in a little while.</p></div>
<?php endif; ?>

<section class="section section--cream">
    <div class="container">
        <div class="section-heading reveal">
            <div class="section-heading__text"><p class="eyebrow" data-i18n="featuredEyebrow">THE GOOD STUFF</p><h2 data-i18n="featuredTitle">A few favorites, <em>just for you</em></h2></div>
            <a class="text-link" href="salons.php"><span data-i18n="viewAll">View all</span><span aria-hidden="true">↗</span></a>
        </div>
        <?php if ($featuredSalons): ?>
            <div class="salon-grid">
                <?php foreach ($featuredSalons as $index => $salon): salon_card($salon, $index, $index === 0); endforeach; ?>
            </div>
        <?php elseif (!$databaseError): ?>
            <p class="empty-state" data-i18n="noSalons">No salons match those filters yet. Try adjusting your search.</p>
        <?php endif; ?>
    </div>
</section>

<section class="section section-mesh">
    <div class="container">
        <div class="section-heading reveal">
            <div class="section-heading__text"><p class="eyebrow" data-i18n="topRatedEyebrow">LOVED BY LOCALS</p><h2 data-i18n="topRatedTitle">The highest-rated near you</h2></div>
            <a class="text-link" href="salons.php?sort=top_rated"><span data-i18n="viewAll">View all</span><span aria-hidden="true">↗</span></a>
        </div>
        <?php if ($topSalons): ?>
            <div class="salon-grid">
                <?php foreach ($topSalons as $index => $salon): salon_card($salon, $index + 1); endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section section--cream">
    <div class="container">
        <div class="section-heading reveal">
            <div class="section-heading__text"><p class="eyebrow" data-i18n="newEyebrow">FRESH FINDS</p><h2 data-i18n="newTitle">New on Luma</h2></div>
            <a class="text-link" href="salons.php?sort=newest"><span data-i18n="viewAll">View all</span><span aria-hidden="true">↗</span></a>
        </div>
        <?php if ($newSalons): ?>
            <div class="salon-grid">
                <?php foreach ($newSalons as $index => $salon): salon_card($salon, $index + 2); endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-heading reveal">
            <div class="section-heading__text"><p class="eyebrow" data-i18n="howEyebrow">SO EASY, IT’S LOVELY</p><h2 data-i18n="howTitle">Your next self-care moment is three steps away.</h2></div>
        </div>
        <div class="steps-grid">
            <article class="step-card reveal"><span class="step-card__number">01</span><span class="step-card__icon" aria-hidden="true">⌕</span><h3 data-i18n="stepSearch">Find your place</h3><p data-i18n="stepSearchCopy">Explore standout salons and services around you.</p></article>
            <article class="step-card reveal"><span class="step-card__number">02</span><span class="step-card__icon" aria-hidden="true">▦</span><h3 data-i18n="stepBook">Pick your moment</h3><p data-i18n="stepBookCopy">Choose a service, a time, and the person you love.</p></article>
            <article class="step-card reveal"><span class="step-card__number">03</span><span class="step-card__icon" aria-hidden="true">✧</span><h3 data-i18n="stepEnjoy">Show up & glow</h3><p data-i18n="stepEnjoyCopy">That’s it. Your only job is to enjoy the moment.</p></article>
        </div>
    </div>
</section>

<section class="section section--cream">
    <div class="container">
        <div class="section-heading reveal">
            <div class="section-heading__text"><p class="eyebrow" data-i18n="testimonialsEyebrow">A LITTLE LOVE</p><h2 data-i18n="testimonialsTitle">Good days, according to you.</h2></div>
        </div>
        <div class="testimonial-grid">
            <article class="testimonial-card reveal"><div class="testimonial-card__stars" aria-label="5 out of 5 stars">★★★★★</div><blockquote data-i18n="testimonialOne">Booking my regulars has never been this easy. I found my favorite stylist in minutes.</blockquote><div class="testimonial-card__person"><span class="testimonial-card__avatar">MA</span><strong data-i18n="testimonialByOne">Mariam A.</strong></div></article>
            <article class="testimonial-card reveal"><div class="testimonial-card__stars" aria-label="5 out of 5 stars">★★★★★</div><blockquote data-i18n="testimonialTwo">The photos, reviews, and clear pricing made choosing my new nail place so simple.</blockquote><div class="testimonial-card__person"><span class="testimonial-card__avatar">NH</span><strong data-i18n="testimonialByTwo">Nour H.</strong></div></article>
            <article class="testimonial-card reveal"><div class="testimonial-card__stars" aria-label="5 out of 5 stars">★★★★★</div><blockquote data-i18n="testimonialThree">A lovely experience from the first search to the appointment. Luma just gets it.</blockquote><div class="testimonial-card__person"><span class="testimonial-card__avatar">LS</span><strong data-i18n="testimonialByThree">Layla S.</strong></div></article>
        </div>
    </div>
</section>

<section class="section section--compact">
    <div class="container">
        <div class="cta-panel reveal">
            <div><p class="eyebrow" data-i18n="exploreEyebrow">YOUR NEXT APPOINTMENT</p><h2 data-i18n="exploreTitle">Find your kind of <em>glow</em>.</h2></div>
            <a class="button button--rose" href="salons.php"><span data-i18n="findASalon">Find a salon</span><span aria-hidden="true">↗</span></a>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
