<?php
/* Brands Section — data + view */

// Fetch Brands
$brands = db_fetch_all(
    "SELECT * FROM brands WHERE is_active = 1 ORDER BY name ASC"
);
?>
<section class="py-10 bg-white border-t border-slate-200">
    <div class="px-6">
        <div class="flex justify-between items-center mb-5">
            <div>
                <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Trusted Partners</span>
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">Shop by Brand</h2>
            </div>
            <a href="<?= url('/shop.php') ?>" class="text-xs font-bold text-blue-600 hover:underline flex items-center gap-1">
                <span>See More</span>
                <i data-lucide="arrow-right" class="w-4 h-4"></i>
            </a>
        </div>

        <style>
            @keyframes brandMarquee {
                0% { transform: translateX(0); }
                100% { transform: translateX(-50%); }
            }
            .brand-marquee-track {
                display: flex;
                width: max-content;
                padding-right: 0.75rem;
                animation: brandMarquee 25s linear infinite;
            }
            .brand-marquee-track:hover {
                animation-play-state: paused;
            }
        </style>

        <div class="overflow-hidden py-1">
            <div class="brand-marquee-track gap-1">
                <?php for ($loop = 0; $loop < 2; $loop++): ?>
                    <?php foreach ($brands as $b): ?>
                        <?php
                            $bLogo = !empty($b['logo']) ? basename($b['logo']) : '';
                            $hasLogo = $bLogo && file_exists(dirname(__DIR__) . '/uploads/brands/' . $bLogo);
                        ?>
                        <a href="<?= url('/shop.php?brand=' . $b['slug']) ?>"
                           class="group shrink-0 w-28 sm:w-32 flex flex-col items-center justify-center p-3 rounded-[2px] bg-white border border-slate-200 hover:border-blue-300 hover:shadow-sm transition text-center"
                           title="<?= e($b['name']) ?>">
                            <?php if ($hasLogo): ?>
                                <img src="<?= url('/uploads/brands/' . e($bLogo)) ?>"
                                     alt="<?= e($b['name']) ?>"
                                     loading="lazy" decoding="async"
                                     class="h-8 max-w-[70px] object-contain mb-1.5">
                                <span class="text-[11px] font-bold text-slate-700 group-hover:text-blue-600 transition truncate w-full"><?= e($b['name']) ?></span>
                            <?php else: ?>
                                <span class="text-xs font-bold text-slate-800 group-hover:text-blue-600 transition truncate w-full"><?= e($b['name']) ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                <?php endfor; ?>
            </div>
        </div>
    </div>
</section>
