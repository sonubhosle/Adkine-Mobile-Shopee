<?php
/* Category Section — data + view */

// Fetch Categories with Live Product Count
$categories = db_fetch_all(
    "SELECT c.*, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON (c.id = p.category_id AND p.is_active = 1)
     WHERE c.is_active = 1
     GROUP BY c.id
     ORDER BY c.display_order ASC"
);

// Category Theme Mapping (icons, accent colours)
$categoryThemeMap = [
    'smartphones'        => ['icon' => 'smartphone',        'bg' => 'bg-blue-50 text-blue-600 border-blue-200/60 group-hover:bg-blue-600 group-hover:text-white',       'accent' => 'from-blue-600/10 via-indigo-600/5 to-transparent'],
    'chargers-adapters'  => ['icon' => 'zap',               'bg' => 'bg-amber-50 text-amber-600 border-amber-200/60 group-hover:bg-amber-500 group-hover:text-white',   'accent' => 'from-amber-600/10 via-orange-600/5 to-transparent'],
    'earphones-audio'    => ['icon' => 'headphones',        'bg' => 'bg-violet-50 text-violet-600 border-violet-200/60 group-hover:bg-violet-600 group-hover:text-white','accent' => 'from-violet-600/10 via-purple-600/5 to-transparent'],
    'bluetooth-devices'  => ['icon' => 'volume-2',          'bg' => 'bg-cyan-50 text-cyan-600 border-cyan-200/60 group-hover:bg-cyan-600 group-hover:text-white',       'accent' => 'from-cyan-600/10 via-blue-600/5 to-transparent'],
    'smartwatches'       => ['icon' => 'watch',             'bg' => 'bg-rose-50 text-rose-600 border-rose-200/60 group-hover:bg-rose-600 group-hover:text-white',       'accent' => 'from-rose-600/10 via-pink-600/5 to-transparent'],
    'mobile-covers'      => ['icon' => 'shield',            'bg' => 'bg-emerald-50 text-emerald-600 border-emerald-200/60 group-hover:bg-emerald-600 group-hover:text-white','accent' => 'from-emerald-600/10 via-teal-600/5 to-transparent'],
    'tempered-glass'     => ['icon' => 'sparkles',          'bg' => 'bg-sky-50 text-sky-600 border-sky-200/60 group-hover:bg-sky-600 group-hover:text-white',           'accent' => 'from-sky-600/10 via-indigo-600/5 to-transparent'],
    'batteries-powerbanks'=>['icon' => 'battery-charging',  'bg' => 'bg-amber-50 text-amber-700 border-amber-300/60 group-hover:bg-amber-600 group-hover:text-white',   'accent' => 'from-amber-600/10 via-yellow-600/5 to-transparent'],
    'spare-parts'        => ['icon' => 'cpu',               'bg' => 'bg-indigo-50 text-indigo-600 border-indigo-200/60 group-hover:bg-indigo-600 group-hover:text-white','accent' => 'from-indigo-600/10 via-blue-600/5 to-transparent'],
];
?>
<section class="py-14 sm:py-16 bg-slate-50 border-b border-slate-200/80">
    <div class="px-4 sm:px-6">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end gap-3 mb-8">
            <div>
         
                <h2 class="text-2xl  font-black text-slate-900 tracking-tight">Browse by Category</h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-xl">
                    Discover verified smartphones, OEM charging gear, studio audio, and technician-grade spare parts.
                </p>
            </div>
            <a href="<?= url('/shop.php') ?>" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200/90 text-slate-800 hover:text-blue-600 font-bold text-xs shadow-2xs hover:shadow-xs transition-all duration-200 group shrink-0 focus-visible:ring-2 focus-visible:ring-blue-600">
                <span>View All Products</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5 text-slate-400 group-hover:text-blue-600 group-hover:translate-x-1 transition-all"></i>
            </a>
        </div>
        <!-- 5 Category Cards Per Row: Mobile (Image on Top, Label Middle, Button Below) | Desktop (Horizontal) -->
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3 sm:gap-3.5">
            <?php foreach ($categories as $cat): ?>
                <a href="<?= url('/shop.php?category=' . $cat['slug']) ?>" 
                   class="group bg-white rounded-2xl border border-slate-200/80 hover:border-blue-400/80 shadow-2xs hover:shadow-lg hover:shadow-blue-500/10 p-3 sm:p-3.5 transition-all duration-300 flex flex-col sm:flex-row items-center sm:items-center text-center sm:text-left gap-2.5 sm:gap-3 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-blue-600 overflow-hidden">
                    
                    <!-- Category Image: On Top in Mobile, Left in Desktop -->
                    <div class="w-16 h-16 sm:w-14 sm:h-14 lg:w-16 lg:h-16 rounded-xl overflow-hidden bg-slate-50 border border-slate-100 flex items-center justify-center p-1.5 shrink-0 group-hover:scale-105 transition-transform duration-300">
                        <?php if (!empty($cat['image']) && file_exists(dirname(__DIR__) . '/uploads/categories/' . $cat['image'])): ?>
                            <img src="<?= url('/uploads/categories/' . $cat['image']) ?>" alt="<?= e($cat['name']) ?>" loading="lazy" decoding="async" class="w-full h-full object-cover rounded-lg">
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center bg-slate-100 text-slate-400 rounded-lg">
                                <i data-lucide="layout-grid" class="w-6 h-6"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    <!-- Category Name (Label) & Below Button -->
                    <div class="min-w-0 flex-1 flex flex-col items-center sm:items-start justify-center w-full">
                        <h3 class="font-bold text-xs sm:text-sm text-slate-900 group-hover:text-blue-600 transition-colors line-clamp-1 sm:truncate text-center sm:text-left w-full" title="<?= e($cat['name']) ?>">
                            <?= e($cat['name']) ?>
                        </h3>
                        <span class="inline-flex items-center justify-center gap-1 mt-2 sm:mt-1.5 px-3 sm:px-2.5 py-1.5 sm:py-1 rounded-xl sm:rounded-lg bg-slate-900 group-hover:bg-blue-600 text-white font-bold text-[10px] sm:text-[11px] w-full sm:w-fit transition-colors shadow-2xs">
                            <span>Explore</span>
                            <i data-lucide="arrow-right" class="w-3 h-3 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true"></i>
                        </span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
