<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart-functions.php';

session_init();

$slug = trim($_GET['slug'] ?? '');
$id = (int)($_GET['id'] ?? 0);

if (!empty($slug)) {
    $product = db_fetch_one(
        "SELECT p.*, c.name as category_name, c.slug as category_slug, b.name as brand_name, b.slug as brand_slug,
                COALESCE(i.current_stock, 0) as stock
         FROM products p
         LEFT JOIN categories c ON p.category_id = c.id
         LEFT JOIN brands b ON p.brand_id = b.id
         LEFT JOIN inventory i ON (p.id = i.product_id AND i.variant_id IS NULL)
         WHERE p.slug = ? AND p.is_active = 1
         LIMIT 1",
        [$slug]
    );
} elseif ($id > 0) {
    $product = db_fetch_one(
        "SELECT p.*, c.name as category_name, c.slug as category_slug, b.name as brand_name, b.slug as brand_slug,
                COALESCE(i.current_stock, 0) as stock
         FROM products p
         LEFT JOIN categories c ON p.category_id = c.id
         LEFT JOIN brands b ON p.brand_id = b.id
         LEFT JOIN inventory i ON (p.id = i.product_id AND i.variant_id IS NULL)
         WHERE p.id = ? AND p.is_active = 1
         LIMIT 1",
        [$id]
    );
} else {
    redirect('/shop.php');
}

if (!$product) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><body><h1>Product Not Found</h1><p><a href="' . url('/shop.php') . '">Return to shop</a></p></body></html>';
    exit;
}

$productId = (int)$product['id'];

// Variants
$variants = db_fetch_all(
    "SELECT * FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY additional_price ASC",
    [$productId]
);

// Specs
$specifications = [];
if (!empty($product['specifications'])) {
    $specifications = json_decode($product['specifications'], true) ?: [];
}

// Reviews
$reviews = db_fetch_all(
    "SELECT r.*, u.full_name as user_name 
     FROM product_reviews r 
     JOIN users u ON r.user_id = u.id 
     WHERE r.product_id = ? AND r.status = 'approved' 
     ORDER BY r.id DESC",
    [$productId]
);

$avgRating = 0;
if (!empty($reviews)) {
    $sum = array_sum(array_column($reviews, 'rating'));
    $avgRating = round($sum / count($reviews), 1);
}

// Gallery Images (thumbnail + images JSON)
$galleryImages = [];
$normalizeImg = static function (?string $path): ?string {
    if (empty($path)) return null;
    $clean = ltrim(trim($path), '/');
    return file_exists(__DIR__ . '/' . $clean) ? $clean : null;
};
if ($mainThumb = $normalizeImg($product['thumbnail'] ?? '')) {
    $galleryImages[] = $mainThumb;
}
if (!empty($product['images'])) {
    $extraImgs = json_decode($product['images'], true);
    if (is_array($extraImgs)) {
        foreach ($extraImgs as $img) {
            if (is_string($img) && ($norm = $normalizeImg($img)) && !in_array($norm, $galleryImages, true)) {
                $galleryImages[] = $norm;
            }
        }
    }
}

// Recommendations: prioritise the same category, then the same brand and
// featured products. This fallback keeps the section useful for sparse
// categories while never recommending the item currently being viewed.
$relatedProducts = db_fetch_all(
    "SELECT p.*, b.name AS brand_name
     FROM products p
     LEFT JOIN brands b ON p.brand_id = b.id
     WHERE p.is_active = 1 AND p.id != ?
     ORDER BY (p.category_id = ?) DESC,
              (p.brand_id = ?) DESC,
              p.is_featured DESC,
              p.id DESC
     LIMIT 4",
    [$productId, (int)$product['category_id'], (int)$product['brand_id']]
);

// Discount calculation
$hasSale = !empty($product['sale_price']) && $product['sale_price'] < $product['base_price'];
$effectivePrice = (float)($hasSale ? $product['sale_price'] : $product['base_price']);
$discountPct = ($hasSale && $product['base_price'] > 0)
    ? (int)round((($product['base_price'] - $product['sale_price']) / $product['base_price']) * 100)
    : 0;

$pageTitle = $product['name'];
$metaDescription = !empty($product['short_desc']) 
    ? $product['short_desc'] 
    : 'Buy ' . $product['name'] . ' online at best price with warranty at ' . setting('site_name', 'Adkine Mobile Shopee') . '.';
$canonicalUrl = absolute_url('/product.php?slug=' . $product['slug']);
$ogType = 'product';
// Correct OG image URL handling (avoid double slashes)
$ogImage = '';
if (!empty($product['thumbnail'])) {
    $ogThumb = $product['thumbnail'];
    if (is_string($ogThumb) && str_starts_with($ogThumb, '/')) {
        $ogThumb = ltrim($ogThumb, '/');
    }
    $ogImage = absolute_url($ogThumb);
}


// Technical SEO Schema: Google Product & BreadcrumbList
$prodPrice = (float)($product['sale_price'] ?? $product['base_price']);
$offers = [
    '@type' => 'Offer',
    'price' => number_format($prodPrice, 2, '.', ''),
    'priceCurrency' => 'INR',
    'availability' => 'https://schema.org/InStock',
    'url' => $canonicalUrl,
    'priceValidUntil' => date('Y-12-31'),
];

$productSchema = [
    '@type' => 'Product',
    'name' => $product['name'],
    'image' => $ogImage ?: absolute_url('/public/assets/og-preview.svg'),
    'description' => !empty($product['short_desc']) ? $product['short_desc'] : $product['name'],
    'sku' => !empty($product['sku']) ? $product['sku'] : ('PROD-' . $product['id']),
    'brand' => [
        '@type' => 'Brand',
        'name' => $product['brand_name'] ?? 'Generic'
    ],
    'offers' => $offers
];

if (!empty($reviews)) {
    $productSchema['aggregateRating'] = [
        '@type' => 'AggregateRating',
        'ratingValue' => $avgRating,
        'reviewCount' => count($reviews),
        'bestRating' => '5',
        'worstRating' => '1'
    ];
}

$breadcrumbSchema = [
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        [
            '@type' => 'ListItem',
            'position' => 1,
            'name' => 'Home',
            'item' => absolute_url('/index.php')
        ],
        [
            '@type' => 'ListItem',
            'position' => 2,
            'name' => 'Products',
            'item' => absolute_url('/shop.php')
        ],
        [
            '@type' => 'ListItem',
            'position' => 3,
            'name' => $product['category_name'],
            'item' => absolute_url('/shop.php?category=' . $product['category_slug'])
        ],
        [
            '@type' => 'ListItem',
            'position' => 4,
            'name' => $product['name'],
            'item' => $canonicalUrl
        ]
    ]
];

$pageSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [$productSchema, $breadcrumbSchema]
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="bg-white">
    <div class="px-6  py-3">
        <!-- Breadcrumbs -->
        <nav class="flex items-center gap-2 text-xs text-slate-500 overflow-x-auto whitespace-nowrap" aria-label="Breadcrumb">
            <a href="<?= url('/index.php') ?>" class="hover:text-blue-600 transition flex items-center gap-1">
                <i data-lucide="home" class="w-3.5 h-3.5"></i>
                <span>Home</span>
            </a>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-300 shrink-0"></i>
            <a href="<?= url('/shop.php') ?>" class="hover:text-blue-600 transition">Shop</a>
            <?php if (!empty($product['category_name'])): ?>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-300 shrink-0"></i>
                <a href="<?= url('/shop.php?category=' . $product['category_slug']) ?>" class="hover:text-blue-600 transition"><?= e($product['category_name']) ?></a>
            <?php endif; ?>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-300 shrink-0"></i>
            <span class="text-slate-900 font-semibold truncate"><?= e($product['name']) ?></span>
        </nav>
    </div>
</div>

<div class="space-y-10">

    <!-- Product Main Showcase -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 bg-white p-4 rounded-[2px] border border-slate-200/80 shadow-xs items-start">

        <!-- Left Column: Compact Sticky Gallery -->
        <div class="lg:col-span-4 lg:sticky lg:top-24 space-y-3 ">
            <div class="relative w-full h-64   flex items-center justify-center p-4 overflow-hidden">
                <?php if (!empty($galleryImages)): ?>
                    <img id="mainProductImage"
                         src="<?= url($galleryImages[0]) ?>"
                         alt="<?= e($product['name']) ?>"
                         decoding="async" fetchpriority="high"
                         class="max-h-full max-w-full object-contain transition-opacity duration-200">
                <?php else: ?>
                    <div class="w-36 h-36 rounded-3xl bg-white shadow-sm border border-slate-100 flex items-center justify-center text-blue-500">
                        <i data-lucide="smartphone" class="w-20 h-20"></i>
                    </div>
                <?php endif; ?>

                <!-- Top-left Brand Badge -->
                <span class="absolute top-3 left-3 px-2.5 py-1 rounded-lg bg-slate-900 text-white text-[10px] font-extrabold uppercase tracking-wider shadow-sm">
                    <?= e($product['brand_name'] ?? 'Brand') ?>
                </span>

                <!-- Top-right Discount Badge -->
                <?php if ($discountPct > 0): ?>
                    <span class="absolute top-3 right-3 px-2.5 py-1 rounded-lg bg-rose-500 text-white text-[10px] font-extrabold uppercase tracking-wider shadow-sm">
                        -<?= $discountPct ?>% OFF
                    </span>
                <?php endif; ?>
            </div>

            <!-- Gallery Thumbnails (if multiple images) -->
            <?php if (count($galleryImages) > 1): ?>
                <div class="flex items-center gap-2.5 overflow-x-auto pb-1">
                    <?php foreach ($galleryImages as $gIdx => $gImg): ?>
                        <button type="button"
                                onclick="switchGalleryImage('<?= url($gImg) ?>', this)"
                                class="gallery-thumb shrink-0 w-16 h-16 rounded-xl bg-slate-50 border-2 p-1.5 flex items-center justify-center transition <?= $gIdx === 0 ? 'border-blue-600' : 'border-slate-200 hover:border-slate-300' ?>">
                            <img src="<?= url($gImg) ?>" alt="Thumbnail <?= $gIdx + 1 ?>" class="max-h-full max-w-full object-contain">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Mini Trust Strip -->
            <div class="grid grid-cols-3 gap-2 pt-1 text-center">
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                    <i data-lucide="shield-check" class="w-4 h-4 text-emerald-600 mx-auto mb-1"></i>
                    <div class="text-[10px] font-bold text-slate-700"><?= (int)($product['warranty_months'] ?? 12) ?> Mo Warranty</div>
                </div>
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                    <i data-lucide="badge-check" class="w-4 h-4 text-blue-600 mx-auto mb-1"></i>
                    <div class="text-[10px] font-bold text-slate-700">100% Genuine</div>
                </div>
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                    <i data-lucide="truck" class="w-4 h-4 text-indigo-600 mx-auto mb-1"></i>
                    <div class="text-[10px] font-bold text-slate-700">Fast Delivery</div>
                </div>
            </div>
        </div>

        <!-- Right Column: Product Info & Purchase Box -->
        <div class="lg:col-span-8 space-y-4">

            <!-- Title, Rating & Meta -->
            <div>
                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                    <?php if (!empty($product['category_name'])): ?>
                        <a href="<?= url('/shop.php?category=' . $product['category_slug']) ?>" class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 text-[10px] font-bold uppercase tracking-wider hover:bg-blue-100 transition">
                            <?= e($product['category_name']) ?>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($product['is_featured'])): ?>
                        <span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 text-[10px] font-bold uppercase tracking-wider">
                            Featured
                        </span>
                    <?php endif; ?>
                </div>

                <h1 class="text-lg sm:text-xl font-black text-slate-900 tracking-tight leading-snug">
                    <?= e($product['name']) ?>
                </h1>

                <div class="flex flex-wrap items-center gap-2.5 mt-2 text-[11px]">
                    <a href="#reviewsSection" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-bold hover:bg-emerald-100 transition">
                        <span><?= $avgRating > 0 ? $avgRating : '5.0' ?></span>
                        <i data-lucide="star" class="w-3 h-3 fill-emerald-600 text-emerald-600"></i>
                    </a>
                    <a href="#reviewsSection" class="text-slate-500 hover:text-blue-600 font-medium">
                        <?= count($reviews) ?> <?= count($reviews) === 1 ? 'Review' : 'Reviews' ?>
                    </a>
                    <span class="text-slate-300">|</span>
                    <span class="text-slate-500">SKU: <code class="font-mono text-slate-700 font-semibold"><?= e($product['sku']) ?></code></span>
                    <?php if (!empty($product['model_number'])): ?>
                        <span class="text-slate-300">|</span>
                        <span class="text-slate-500">Model: <strong class="text-slate-700"><?= e($product['model_number']) ?></strong></span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Price Box -->
            <div class="p-3 sm:p-3.5 rounded-xl bg-slate-50 border border-slate-200/70 space-y-0.5">
                <div class="flex flex-wrap items-baseline gap-2.5">
                    <span id="displayPrice"
                          class="text-xl sm:text-2xl font-black text-slate-900"
                          data-base-price="<?= $effectivePrice ?>">
                        <?= format_currency($effectivePrice) ?>
                    </span>
                    <?php if ($hasSale): ?>
                        <span class="text-xs text-slate-400 line-through font-medium">
                            <?= format_currency($product['base_price']) ?>
                        </span>
                        <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[11px] font-extrabold">
                            <?= $discountPct ?>% off &bull; Save <?= format_currency($product['base_price'] - $product['sale_price']) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="text-[11px] text-slate-500 font-medium">Inclusive of all taxes (GST 18%)</div>
            </div>

            <!-- Short Description -->
            <?php if (!empty($product['short_desc'])): ?>
                <p class="text-xs text-slate-600 leading-relaxed">
                    <?= e($product['short_desc']) ?>
                </p>
            <?php endif; ?>

            <!-- Key Highlights (top 4 specs) -->
            <?php if (!empty($specifications)): ?>
                <div class="space-y-1.5">
                    <div class="text-[11px] font-extrabold text-slate-800 uppercase tracking-wider">Key Highlights</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                        <?php foreach (array_slice($specifications, 0, 4, true) as $hKey => $hVal): ?>
                            <div class="flex items-center gap-1.5 px-2.5 py-2 rounded-lg bg-slate-50/80 border border-slate-100 text-[11px]">
                                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-blue-600 shrink-0"></i>
                                <span class="text-slate-500 font-medium"><?= e(ucwords(str_replace('_', ' ', (string)$hKey))) ?>:</span>
                                <span class="text-slate-900 font-bold truncate"><?= e(is_array($hVal) ? implode(', ', $hVal) : (string)$hVal) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Purchase Form: Variants, Quantity & Buttons -->
            <form id="addToCartForm" class="space-y-4 pt-2 border-t border-slate-100">
                <?php if (!empty($variants)): ?>
                    <div class="space-y-2">
                        <label class="block text-[11px] font-extrabold text-slate-900 uppercase tracking-wider">
                            Select Variant / Option
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <?php foreach ($variants as $idx => $v): ?>
                                <label class="relative flex items-center justify-between p-2.5 rounded-xl border-2 border-slate-200 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50/40 hover:border-blue-400 cursor-pointer transition">
                                    <div class="flex items-center gap-2">
                                        <input type="radio"
                                               name="variant_id"
                                               value="<?= (int)$v['id'] ?>"
                                               data-additional="<?= (float)$v['additional_price'] ?>"
                                               <?= $idx === 0 ? 'checked' : '' ?>
                                               onchange="updateVariantPrice(this)"
                                               class="text-blue-600 focus:ring-blue-500">
                                        <span class="text-[11px] font-bold text-slate-900"><?= e($v['variant_name']) ?></span>
                                    </div>
                                    <?php if ($v['additional_price'] > 0): ?>
                                        <span class="text-[11px] font-bold text-blue-600">+<?= format_currency($v['additional_price']) ?></span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Quantity & Stock -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <label for="quantityInput" class="text-[11px] font-bold text-slate-700 uppercase tracking-wider">Qty</label>
                        <div class="inline-flex items-center border border-slate-200 rounded-lg p-0.5 bg-white">
                            <button type="button" onclick="adjustQty(-1)" aria-label="Decrease quantity" class="w-7 h-7 flex items-center justify-center text-slate-600 hover:bg-slate-100 rounded-md transition">
                                <i data-lucide="minus" class="w-3.5 h-3.5"></i>
                            </button>
                            <input type="number" id="quantityInput" name="quantity" value="1" min="1" max="10" aria-label="Selected quantity" class="w-9 text-center text-xs font-bold text-slate-900 border-0 bg-transparent">
                            <button type="button" onclick="adjustQty(1)" aria-label="Increase quantity" class="w-7 h-7 flex items-center justify-center text-slate-600 hover:bg-slate-100 rounded-md transition">
                                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 text-[11px] font-bold text-emerald-600">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" aria-hidden="true"></span>
                        <span>
                            <?php if (!empty($product['stock']) && (int)$product['stock'] > 0): ?>
                                In Stock (<?= (int)$product['stock'] ?> available) &bull; Ready to Dispatch
                            <?php else: ?>
                                In Stock &amp; Ready for Immediate Dispatch
                            <?php endif; ?>
                        </span>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                    <button type="button" onclick="handleProductAddToCart(false)" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 active:scale-[0.99] text-white font-bold text-xs shadow-md shadow-indigo-600/20 transition inline-flex items-center justify-center gap-2">
                        <i data-lucide="shopping-bag" class="w-3.5 h-3.5"></i>
                        <span>Add to Cart</span>
                    </button>
                    <button type="button" onclick="handleProductAddToCart(true)" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-black active:scale-[0.99] text-white font-bold text-xs shadow-md shadow-slate-900/20 transition inline-flex items-center justify-center gap-2">
                        <i data-lucide="zap" class="w-3.5 h-3.5 text-amber-400"></i>
                        <span>Buy Now</span>
                    </button>
                </div>
            </form>

            <!-- E-Commerce Delivery & Service Guarantees -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-3 border-t border-slate-100">
                <div class="flex items-center gap-1.5 text-[11px] text-slate-600">
                    <i data-lucide="truck" class="w-3.5 h-3.5 text-blue-600 shrink-0"></i>
                    <span>Free Delivery &gt; ₹2,000</span>
                </div>
                <div class="flex items-center gap-1.5 text-[11px] text-slate-600">
                    <i data-lucide="rotate-ccw" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>7-Day Replacement</span>
                </div>
                <div class="flex items-center gap-1.5 text-[11px] text-slate-600">
                    <i data-lucide="credit-card" class="w-3.5 h-3.5 text-indigo-600 shrink-0"></i>
                    <span>UPI / Cards / COD</span>
                </div>
                <div class="flex items-center gap-1.5 text-[11px] text-slate-600">
                    <i data-lucide="lock" class="w-3.5 h-3.5 text-slate-600 shrink-0"></i>
                    <span>100% Secure Checkout</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Recommended Products -->
    <?php if (!empty($relatedProducts)): ?>
        <section class="space-y-5" aria-labelledby="recommendedProductsTitle">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Recommended for you</span>
                    <h2 id="recommendedProductsTitle" class="text-xl font-black text-slate-900 tracking-tight">You may also like</h2>
                </div>
                <a href="<?= url('/shop.php?category=' . $product['category_slug']) ?>" class="text-xs font-bold text-blue-600 hover:underline flex items-center gap-1">
                    <span>View All</span>
                    <i data-lucide="arrow-right" class="w-4 h-4"></i>
                </a>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                <?php foreach ($relatedProducts as $rel): ?>
                    <?php
                        $relThumb = ltrim((string)($rel['thumbnail'] ?? ''), '/');
                        $hasRelThumb = !empty($relThumb) && file_exists(__DIR__ . '/' . $relThumb);
                        $relPrice = ($rel['sale_price'] && $rel['sale_price'] < $rel['base_price']) ? $rel['sale_price'] : $rel['base_price'];
                    ?>
                    <a href="<?= url('/product.php?slug=' . $rel['slug']) ?>" class="group bg-white rounded-2xl border border-slate-200 hover:border-blue-300 hover:shadow-lg transition p-4 flex flex-col">
                        <div class="h-36 rounded-xl bg-slate-50 flex items-center justify-center p-3 mb-3 overflow-hidden">
                            <?php if ($hasRelThumb): ?>
                                <img src="<?= url($relThumb) ?>" alt="<?= e($rel['name']) ?>" loading="lazy" class="max-h-full max-w-full object-contain">
                            <?php else: ?>
                                <i data-lucide="smartphone" class="w-10 h-10 text-blue-400"></i>
                            <?php endif; ?>
                        </div>
                        <div class="text-[10px] font-bold text-slate-400 uppercase"><?= e($rel['brand_name'] ?? '') ?></div>
                        <div class="font-bold text-xs text-slate-900 group-hover:text-blue-600 transition line-clamp-2 mt-0.5 flex-1">
                            <?= e($rel['name']) ?>
                        </div>
                        <div class="mt-2 pt-2 border-t border-slate-100 font-extrabold text-sm text-slate-900">
                            <?= format_currency($relPrice) ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Description & Technical Specifications -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
        <!-- Specifications Table -->
        <div class="<?= !empty($product['description']) ? 'lg:col-span-7' : 'lg:col-span-12' ?> bg-white p-6 sm:p-8  space-y-5">
            <div>
                <h2 class="text-xl font-black text-slate-900 tracking-tight">Technical Specifications</h2>
                <p class="text-xs text-slate-500 mt-0.5">Verified hardware and engineering details</p>
            </div>

            <?php if (!empty($specifications)): ?>
                <div class="overflow-hidden rounded-2xl border border-slate-100">
                    <table class="w-full text-left text-xs border-collapse" aria-label="Product Technical Specifications">
                        <tbody>
                            <?php foreach ($specifications as $specKey => $specVal): ?>
                                <tr class="border-b border-slate-100 last:border-b-0 hover:bg-slate-50/70 transition">
                                    <th scope="row" class="py-3 px-4 font-bold text-slate-600 bg-slate-50/80 w-2/5 sm:w-1/3 uppercase tracking-wider text-[11px]">
                                        <?= e(ucwords(str_replace('_', ' ', (string)$specKey))) ?>
                                    </th>
                                    <td class="py-3 px-4 text-slate-900 font-semibold">
                                        <?= e(is_array($specVal) ? implode(', ', $specVal) : (string)$specVal) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-xs text-slate-400">Detailed specifications will be updated shortly.</p>
            <?php endif; ?>
        </div>

        <!-- Product Overview -->
        <?php if (!empty($product['description'])): ?>
            <div class="lg:col-span-5 bg-white p-6 sm:p-8 rounded-3xl border border-slate-200/80 shadow-xs space-y-4">
                <div>
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">Overview &amp; Features</h2>
                    <p class="text-xs text-slate-500 mt-0.5">What makes this device stand out</p>
                </div>
                <div class="text-sm text-slate-600 leading-relaxed space-y-3 prose prose-slate max-w-none">
                    <?= $product['description'] ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Customer Reviews -->
    <div id="reviewsSection" class="bg-white p-6 sm:p-8  space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4  ">
            <div>
                <h2 class="text-xl font-black text-slate-900 tracking-tight">Customer Reviews</h2>
                <p class="text-xs text-slate-500 mt-0.5">Verified feedback from buyers</p>
            </div>
            <div class="flex items-center gap-3 bg-slate-50 px-4 py-2.5 ">
                <div class="text-2xl font-black text-slate-900"><?= $avgRating > 0 ? $avgRating : '5.0' ?></div>
                <div>
                    <div class="flex items-center gap-0.5 text-amber-400">
                        <?php for ($s = 1; $s <= 5; $s++): ?>
                            <i data-lucide="star" class="w-3.5 h-3.5 fill-amber-400 text-amber-400"></i>
                        <?php endfor; ?>
                    </div>
                    <div class="text-[11px] text-slate-500 font-medium mt-0.5">Based on <?= count($reviews) ?> reviews</div>
                </div>
            </div>
        </div>

        <?php if (!empty($reviews)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($reviews as $rev): ?>
                    <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-100 space-y-2">
                        <div class="flex items-center justify-between">
                            <div class="font-bold text-xs text-slate-900"><?= e($rev['user_name'] ?? 'Verified Buyer') ?></div>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">
                                <?= (int)$rev['rating'] ?> ★
                            </span>
                        </div>
                        <?php if (!empty($rev['title'])): ?>
                            <div class="font-semibold text-xs text-slate-800"><?= e($rev['title']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($rev['comment'])): ?>
                            <p class="text-xs text-slate-600 leading-relaxed"><?= e($rev['comment']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="text-center py-8 text-slate-400 text-xs">
                No customer reviews yet. Be the first to review this product after purchase!
            </div>
        <?php endif; ?>
    </div>

</div>

<script>
function switchGalleryImage(src, btn) {
    const mainImg = document.getElementById('mainProductImage');
    if (mainImg) mainImg.src = src;
    document.querySelectorAll('.gallery-thumb').forEach(el => {
        el.classList.remove('border-blue-600');
        el.classList.add('border-slate-200');
    });
    if (btn) {
        btn.classList.remove('border-slate-200');
        btn.classList.add('border-blue-600');
    }
}

function adjustQty(amount) {
    const input = document.getElementById('quantityInput');
    let val = parseInt(input.value) || 1;
    val = Math.max(1, Math.min(10, val + amount));
    input.value = val;
}

function updateVariantPrice(radio) {
    const priceEl = document.getElementById('displayPrice');
    const base = parseFloat(priceEl.getAttribute('data-base-price'));
    const add = parseFloat(radio.getAttribute('data-additional')) || 0;
    const finalPrice = base + add;
    priceEl.textContent = '₹' + finalPrice.toLocaleString('en-IN', { minimumFractionDigits: 2 });
}

document.addEventListener('DOMContentLoaded', () => {
    const checkedVariant = document.querySelector('input[name="variant_id"]:checked');
    if (checkedVariant) updateVariantPrice(checkedVariant);
});

async function handleProductAddToCart(buyNow = false) {
    const qty = parseInt(document.getElementById('quantityInput').value) || 1;
    const variantEl = document.querySelector('input[name="variant_id"]:checked');
    const variantId = variantEl ? variantEl.value : null;

    try {
        const formData = new FormData();
        formData.append('product_id', <?= $productId ?>);
        if (variantId) formData.append('variant_id', variantId);
        formData.append('quantity', qty);
        formData.append('_csrf_token', '<?= csrf_token() ?>');

        const res = await fetch('<?= url('/actions/cart-add.php') ?>', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        });
        const data = await res.json();
        if (data.status) {
            if (buyNow) {
                window.location.href = '<?= url('/checkout.php') ?>';
            } else {
                window.location.reload();
            }
        } else {
            alert(data.message || 'Could not add item to cart.');
        }
    } catch (e) {
        console.error(e);
        alert('An error occurred.');
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

