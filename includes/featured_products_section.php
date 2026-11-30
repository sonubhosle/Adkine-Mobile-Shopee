<?php
/* Featured Products Showcase — data + view */

// Fetch Featured Products
$featuredProducts = db_fetch_all(
    "SELECT p.*, c.name as category_name, b.name as brand_name,
            COALESCE(i.current_stock, 0) as stock
     FROM products p
     LEFT JOIN categories c ON p.category_id = c.id
     LEFT JOIN brands b ON p.brand_id = b.id
     LEFT JOIN inventory i ON (p.id = i.product_id AND i.variant_id IS NULL)
     WHERE p.is_active = 1 AND p.is_featured = 1
     ORDER BY p.id DESC
     LIMIT 8"
);
?>
<section class="py-14 bg-white border-t border-slate-200">
    <div class="">
        <div class="px-6 flex justify-between items-end mb-8">
            <div>
                <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Handpicked Deals</span>
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">Featured Electronics</h2>
            </div>
            <a href="<?= url('/shop.php') ?>" class="text-xs font-bold text-blue-600 hover:underline flex items-center gap-1">
                <span>See More</span>
                <i data-lucide="arrow-right" class="w-4 h-4"></i>
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-4 gap-6">
            <?php foreach ($featuredProducts as $prod): ?>
                <?php
                    // Parse specifications JSON for quick-spec chips
                    $specs = [];
                    if (!empty($prod['specifications'])) {
                        $decoded = json_decode($prod['specifications'], true);
                        if (is_array($decoded)) {
                            $specs = $decoded;
                        }
                    }
                    // Discount percentage
                    $discountPct = 0;
                    if (!empty($prod['sale_price']) && $prod['sale_price'] < $prod['base_price'] && $prod['base_price'] > 0) {
                        $discountPct = round((($prod['base_price'] - $prod['sale_price']) / $prod['base_price']) * 100);
                    }
                    // Stock status
                    $inStock = (int)($prod['stock'] ?? 0) > 0;
                ?>
                <div class="group bg-white rounded-[2px] border border-slate-200/90 hover:border-blue-300 hover:shadow-xl hover:shadow-slate-200/50 transition-all duration-200 flex flex-col p-3 max-w-[200px] mx-auto">

                    <!-- Product Image + Badges wrapper -->
                    <div class="relative">
                        <!-- Image (overflow-hidden only here, badges are outside it) -->
                        <div class="rounded-2xl overflow-hidden" style="height:340px;">
                            <a href="<?= url('/product.php?slug=' . $prod['slug']) ?>" class="block w-full h-full bg-slate-50">
                                <?php
                                    $thumb = $prod['thumbnail'] ?? '';
                                    if (is_string($thumb) && str_starts_with($thumb, '/')) {
                                        $thumb = ltrim($thumb, '/');
                                    }
                                    $thumbPath = dirname(__DIR__) . '/' . $thumb;
                                    if (!empty($thumb) && file_exists($thumbPath)):
                                ?>
                                    <img src="<?= url($thumb) ?>"
                                         alt="<?= e($prod['name']) ?> - Buy Online at <?= e(setting('site_name', 'Adkine Mobile Shopee')) ?>"
                                         loading="lazy" decoding="async"
                                         class="w-full h-full object-cover">
                                <?php else: ?>
                                    <div class="flex items-center justify-center w-full h-full text-blue-400" aria-hidden="true">
                                        <i data-lucide="smartphone" class="w-16 h-16"></i>
                                    </div>
                                <?php endif; ?>
                            </a>
                        </div>

                        <!-- Badges: outside overflow-hidden so they always show -->
                        <div style="position:absolute; top:8px; left:8px; right:8px; display:flex; justify-content:space-between; align-items:flex-start; z-index:20;">
                            <span style="background:rgba(255,255,255,0.93); padding:4px 10px; border-radius:8px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:0.05em; color:#1e293b; box-shadow:0 1px 4px rgba(0,0,0,0.15);">
                                <?= e($prod['brand_name'] ?? 'Brand') ?>
                            </span>
                            <div style="display:flex; flex-direction:column; align-items:flex-end; gap:4px;">
                                <?php if ($discountPct > 0): ?>
                                    <span style="background:#ef4444; color:#fff; padding:2px 8px; border-radius:6px; font-size:10px; font-weight:800; box-shadow:0 1px 4px rgba(0,0,0,0.15);">
                                        -<?= $discountPct ?>%
                                    </span>
                                <?php endif; ?>
                                <?php if (!$inStock): ?>
                                    <span style="background:rgba(15,23,42,0.80); color:#fff; padding:2px 8px; border-radius:6px; font-size:10px; font-weight:700; box-shadow:0 1px 4px rgba(0,0,0,0.15);">
                                        Out of Stock
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Details -->
                    <div class="pb-4 mt-3 flex-1 flex flex-col">

                        <!-- Category + Name -->
                        <div class="text-[10px] text-slate-400 font-medium uppercase tracking-wide"><?= e($prod['category_name'] ?? '') ?></div>
                        <h3 class="font-bold text-sm text-slate-900 group-hover:text-blue-600 transition mt-0.5 line-clamp-2 leading-snug">
                            <a href="<?= url('/product.php?slug=' . $prod['slug']) ?>">
                                <?= e($prod['name']) ?>
                            </a>
                        </h3>

                

                        <!-- Quick Spec Chips (from specifications JSON) -->
                        <?php
                            $specChipKeys = ['RAM', 'Storage', 'Battery', 'Display', 'Camera', 'Processor'];
                            $chips = [];
                            foreach ($specChipKeys as $key) {
                                foreach ($specs as $k => $v) {
                                    if (stripos($k, $key) !== false && !empty($v)) {
                                        $chips[] = ['label' => $key, 'value' => $v];
                                        break;
                                    }
                                }
                            }
                            // Fallback: show first 3 spec pairs if no known keys matched
                            if (empty($chips) && !empty($specs)) {
                                foreach (array_slice($specs, 0, 3) as $k => $v) {
                                    if (!empty($v)) $chips[] = ['label' => $k, 'value' => $v];
                                }
                            }
                        ?>
                        <?php if (!empty($chips)): ?>
                            <div class="flex flex-wrap gap-1 mt-2">
                                <?php foreach (array_slice($chips, 0, 3) as $chip): ?>
                                    <span class="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[10px] font-semibold border border-blue-100">
                                        <?= e($chip['label']) ?>: <?= e(is_array($chip['value']) ? implode(', ', $chip['value']) : $chip['value']) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Warranty & SKU row -->
                        <div class="flex items-center gap-3 mt-2">
                            <?php if (!empty($prod['warranty_months']) && $prod['warranty_months'] > 0): ?>
                                <span class="inline-flex items-center gap-1 text-[10px] text-emerald-600 font-semibold">
                                    <i data-lucide="shield-check" class="w-3 h-3"></i>
                                    <?= (int)$prod['warranty_months'] ?> mo warranty
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($prod['model_number'])): ?>
                                <span class="text-[10px] text-slate-400 font-medium truncate">
                                    <?= e($prod['model_number']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- Price + Action -->
                        <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between">
                            <div>
                                <div class="text-base font-extrabold text-slate-900">
                                    <?= format_currency($prod['sale_price'] ?? $prod['base_price']) ?>
                                </div>
                                <?php if ($discountPct > 0): ?>
                                    <div class="text-[11px] text-slate-400 line-through leading-none">
                                        <?= format_currency($prod['base_price']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($prod['has_variants'])): ?>
                                <a href="<?= url('/product.php?slug=' . $prod['slug']) ?>"
                                   class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-700 font-bold text-xs transition">
                                    Options
                                </a>
                            <?php elseif ($inStock): ?>
                                <button onclick="addToCart(<?= (int)$prod['id'] ?>)"
                                        class="p-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-md shadow-blue-500/20 transition"
                                        title="Add to Cart">
                                    <i data-lucide="shopping-bag" class="w-4 h-4"></i>
                                </button>
                            <?php else: ?>
                                <a href="<?= url('/product.php?slug=' . $prod['slug']) ?>"
                                   class="px-3 py-2 rounded-xl bg-slate-100 text-slate-400 font-bold text-xs cursor-not-allowed">
                                    View
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
