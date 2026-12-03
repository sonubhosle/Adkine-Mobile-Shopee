<?php
/**
 * MobileShopFlat — Admin Product Create
 */

$pageTitle = 'Add Product';
require_once __DIR__ . '/../includes/admin-header.php';
require_once __DIR__ . '/../includes/inventory-functions.php';

function generate_unique_product_sku(?string $title = null): string {
    $prefix = strtoupper(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)$title), '-'));
    if (strlen($prefix) > 24) {
        $prefix = rtrim(substr($prefix, 0, 24), '-');
    }
    if ($prefix === '') {
        $prefix = 'PROD';
    }
    do {
        $candidate = $prefix . '-' . strtoupper(bin2hex(random_bytes(2)));
        $exists = db_fetch_value("SELECT id FROM products WHERE sku = ?", [$candidate]);
    } while ($exists);
    return $candidate;
}

function upload_variant_image_entry(?string $tmpName, int $error, int $size): ?string {
    if ($error !== UPLOAD_ERR_OK || !$tmpName || !is_uploaded_file($tmpName)) {
        return null;
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmpName);
    finfo_close($finfo);
    if (!isset($allowed[$mime]) || $size > 5 * 1024 * 1024) {
        return null;
    }
    $dir = ROOT_PATH . '/uploads/products';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fileName = 'var_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (move_uploaded_file($tmpName, $dir . '/' . $fileName)) {
        return '/uploads/products/' . $fileName;
    }
    return null;
}

$errors = [];
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $name = trim((string)($_POST['name'] ?? ''));
    $skuInput = trim((string)($_POST['sku'] ?? ''));
    $sku = $skuInput !== '' ? strtoupper($skuInput) : generate_unique_product_sku($name);

    $categoryId     = (int)($_POST['category_id'] ?? 0);
    $brandId        = (int)($_POST['brand_id'] ?? 0);
    $modelNumber    = trim((string)($_POST['model_number'] ?? '')) ?: null;
    $basePrice      = (float)($_POST['base_price'] ?? 0);
    $salePriceInput = trim((string)($_POST['sale_price'] ?? ''));
    $salePrice      = $salePriceInput !== '' ? (float)$salePriceInput : null;
    $costPrice      = 0.00;
    $initialStock   = max(0, (int)($_POST['initial_stock'] ?? 0));
    $warrantyMonths = max(0, (int)($_POST['warranty_months'] ?? 12));
    $description    = trim((string)($_POST['description'] ?? '')) ?: null;
    $specifications = trim((string)($_POST['specifications'] ?? '')) ?: null;
    $isActive       = isset($_POST['is_active']) ? 1 : 0;
    $isFeatured     = isset($_POST['is_featured']) ? 1 : 0;
    $hasVariants    = isset($_POST['has_variants']) ? 1 : 0;

    $old = $_POST;

    if ($name === '' || mb_strlen($name) > 200) {
        $errors[] = 'A valid product name is required (max 200 chars).';
    }
    if (mb_strlen($sku) > 100) {
        $errors[] = 'SKU must be at most 100 characters.';
    } else {
        $exists = db_fetch_value("SELECT id FROM products WHERE sku = ?", [$sku]);
        if ($exists) {
            $errors[] = 'SKU already exists in the catalog.';
        }
    }
    if ($categoryId <= 0) {
        $errors[] = 'Please select a valid product category.';
    }
    if ($brandId <= 0) {
        $errors[] = 'Please select a valid brand.';
    }
    if ($basePrice <= 0) {
        $errors[] = 'Base price must be greater than zero.';
    }
    if ($salePrice !== null && $salePrice >= $basePrice) {
        $errors[] = 'Sale price must be lower than base price.';
    }

    // Image Upload
    $thumbnailPath = null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['image'];
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!isset($allowed[$mime])) {
            $errors[] = 'Only JPG, PNG, and WebP images are allowed.';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Product image must not exceed 5 MB.';
        } else {
            $ext = $allowed[$mime];
            $dir = ROOT_PATH . '/uploads/products';
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $fileName = 'prod_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $target = $dir . '/' . $fileName;
            if (move_uploaded_file($file['tmp_name'], $target)) {
                $thumbnailPath = '/uploads/products/' . $fileName;
            } else {
                $errors[] = 'Failed to upload image file.';
            }
        }
    }

    if (empty($errors)) {
        $baseSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        $slug = $baseSlug;
        $counter = 1;
        while (db_fetch_value("SELECT id FROM products WHERE slug = ?", [$slug])) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        db_begin();
        try {
            $discountPercent = null;
            if ($salePrice !== null && $salePrice < $basePrice && $basePrice > 0) {
                $discountPercent = round((($basePrice - $salePrice) / $basePrice) * 100, 2);
            }

            $productId = db_insert(
                'INSERT INTO products (category_id, brand_id, name, slug, sku, model_number, description, specifications, thumbnail, base_price, sale_price, cost_price, has_variants, is_featured, is_active, warranty_months, discount_percent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $categoryId, $brandId, $name, $slug, $sku, $modelNumber,
                    $description, $specifications, $thumbnailPath,
                    $basePrice, $salePrice, $costPrice, $hasVariants, $isFeatured, $isActive, $warrantyMonths, $discountPercent
                ]
            );

            if ($initialStock > 0) {
                db_insert(
                    "INSERT INTO inventory (product_id, variant_id, current_stock, min_stock_threshold) VALUES (?, NULL, ?, 5)",
                    [$productId, $initialStock]
                );
                db_query(
                    "INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, cost_per_unit, reference_id, reference_type, notes, created_by) VALUES (?, NULL, 'opening_stock', ?, ?, 'OPENING', 'system', 'Opening inventory', ?)",
                    [$productId, $initialStock, $costPrice, auth_id()]
                );
            } else {
                db_insert(
                    "INSERT INTO inventory (product_id, variant_id, current_stock, min_stock_threshold) VALUES (?, NULL, 0, 5)",
                    [$productId]
                );
            }

            // Insert submitted variants if Has Variants is enabled
            if ($hasVariants && !empty($_POST['variants']) && is_array($_POST['variants'])) {
                $vIndex = 1;
                foreach ($_POST['variants'] as $vKey => $vRow) {
                    if (!is_array($vRow)) continue;
                    $vName = trim((string)($vRow['variant_name'] ?? ''));
                    if ($vName === '') continue;

                    $vSku = strtoupper(trim((string)($vRow['sku'] ?? '')));
                    if ($vSku === '') {
                        $vSlug = strtoupper(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $vName), '-'));
                        $vSlug = substr($vSlug, 0, 14) ?: ('V' . $vIndex);
                        $vSku = $sku . '-' . $vSlug . '-' . strtoupper(bin2hex(random_bytes(2)));
                    }
                    $vExists = db_fetch_value("SELECT id FROM product_variants WHERE sku = ?", [$vSku]);
                    if ($vExists) {
                        throw new RuntimeException("Variant SKU '{$vSku}' already exists.");
                    }

                    $vModel      = trim((string)($vRow['model_number'] ?? '')) ?: null;
                    $vBaseInput  = trim((string)($vRow['base_price'] ?? ''));
                    $vSaleInput  = trim((string)($vRow['sale_price'] ?? ''));
                    $vBasePrice  = $vBaseInput !== '' ? max(0, (float)$vBaseInput) : null;
                    $vSalePrice  = $vSaleInput !== '' ? max(0, (float)$vSaleInput) : null;
                    $vDiscPct    = ($vBasePrice !== null && $vBasePrice > 0 && $vSalePrice !== null && $vSalePrice < $vBasePrice)
                        ? round((($vBasePrice - $vSalePrice) / $vBasePrice) * 100, 2)
                        : null;
                    $vWarranty   = trim((string)($vRow['warranty_months'] ?? '')) !== '' ? max(0, (int)$vRow['warranty_months']) : $warrantyMonths;
                    $vExtraPrice = ($vBasePrice !== null && $vBasePrice > $basePrice) ? round($vBasePrice - $basePrice, 2) : 0.00;
                    $vStock      = max(0, (int)($vRow['initial_stock'] ?? 0));
                    $vAttrs      = trim((string)($vRow['attributes'] ?? '')) ?: null;

                    $vImage = null;
                    if (isset($_FILES['variant_images']['error'][$vKey])) {
                        $vImage = upload_variant_image_entry(
                            $_FILES['variant_images']['tmp_name'][$vKey] ?? null,
                            (int)$_FILES['variant_images']['error'][$vKey],
                            (int)($_FILES['variant_images']['size'][$vKey] ?? 0)
                        );
                    }

                    $vId = db_insert(
                        "INSERT INTO product_variants (product_id, variant_name, model_number, sku, barcode, additional_price, base_price, sale_price, discount_percent, warranty_months, image, attributes, is_active) VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, 1)",
                        [$productId, $vName, $vModel, $vSku, $vExtraPrice, $vBasePrice, $vSalePrice, $vDiscPct, $vWarranty, $vImage, $vAttrs]
                    );
                    db_insert(
                        "INSERT INTO inventory (product_id, variant_id, current_stock, min_stock_threshold) VALUES (?, ?, ?, 5)",
                        [$productId, $vId, $vStock]
                    );
                    if ($vStock > 0) {
                        db_query(
                            "INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, cost_per_unit, reference_id, reference_type, notes, created_by) VALUES (?, ?, 'opening_stock', ?, ?, 'OPENING', 'system', 'Opening variant inventory', ?)",
                            [$productId, $vId, $vStock, $costPrice, auth_id()]
                        );
                    }
                    $vIndex++;
                }
            }

            db_commit();
            set_flash('success', 'Product created successfully.');
            redirect(url('/admin/products.php'));
        } catch (\Throwable $e) {
            db_rollback();
            if ($thumbnailPath && file_exists(ROOT_PATH . $thumbnailPath)) {
                @unlink(ROOT_PATH . $thumbnailPath);
            }
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

$categories = db_fetch_all("SELECT id, name FROM categories WHERE is_active=1 ORDER BY name");
$brands     = db_fetch_all("SELECT id, name FROM brands WHERE is_active=1 ORDER BY name");

$prefillSku = trim((string)($old['sku'] ?? ''));
if ($prefillSku === '') {
    $prefillSku = generate_unique_product_sku();
}

$selCatId    = (int)($old['category_id'] ?? 0);
$selCatLabel = 'Select category…';
foreach ($categories as $c) {
    if ((int)$c['id'] === $selCatId) { $selCatLabel = $c['name']; break; }
}
$selBrandId    = (int)($old['brand_id'] ?? 0);
$selBrandLabel = 'Select brand…';
foreach ($brands as $b) {
    if ((int)$b['id'] === $selBrandId) { $selBrandLabel = $b['name']; break; }
}
?>

<style>
    .pcrt-wrap {
        max-width: 1120px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 20px;
        padding-bottom: 32px;
    }
    .pcrt-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        overflow: hidden;
    }
    .pcrt-back {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        font-weight: 700;
        color: #64748b;
        text-decoration: none;
    }
    .pcrt-back:hover { color: #4f46e5; }
    .pcrt-title {
        margin: 6px 0 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
    }
    .pcrt-sub {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .pcrt-sec {
        padding: 22px 24px;
        border-bottom: 1px solid #f1f5f9;
    }
    .pcrt-sec:last-of-type { border-bottom: none; }
    .pcrt-sec-head {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 18px;
    }
    .pcrt-sec-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .pcrt-sec-title {
        margin: 0;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
    }
    .pcrt-sec-desc {
        margin: 2px 0 0;
        font-size: 12px;
        color: #64748b;
    }
    .pcrt-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }
    .pcrt-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 768px) {
        .pcrt-grid-2, .pcrt-grid-3 { grid-template-columns: 1fr; }
    }
    .pcrt-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .pcrt-input, .pcrt-textarea {
        width: 100%;
        padding: 9px 12px;
        border-radius: 11px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 13px;
        font-weight: 500;
        color: #0f172a;
        outline: none;
        transition: border-color .15s, box-shadow .15s;
    }
    .pcrt-input:focus, .pcrt-textarea:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .pcrt-input[readonly] {
        background: #f8fafc;
        color: #059669;
        font-weight: 800;
    }
    .pcrt-sku-row {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .pcrt-regen-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 9px 12px;
        border-radius: 11px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
    }
    .pcrt-regen-btn:hover { background: #eef2ff; border-color: #a5b4fc; color: #4338ca; }

    /* Custom Dropdown */
    .pcrt-select { position: relative; width: 100%; }
    .pcrt-select-btn {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 9px 12px;
        border-radius: 11px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        cursor: pointer;
        text-align: left;
    }
    .pcrt-select.is-open .pcrt-select-btn {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .pcrt-select-menu {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        right: 0;
        z-index: 60;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12);
        padding: 5px;
        display: none;
        max-height: 230px;
        overflow-y: auto;
    }
    .pcrt-select.is-open .pcrt-select-menu { display: block; }
    .pcrt-select-opt {
        width: 100%;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 8px 10px;
        border-radius: 8px;
        border: none;
        background: transparent;
        font-size: 13px;
        font-weight: 500;
        color: #334155;
        cursor: pointer;
        text-align: left;
    }
    .pcrt-select-opt:hover { background: #f8fafc; color: #0f172a; }
    .pcrt-select-opt.is-selected {
        background: #eef2ff;
        color: #4338ca;
        font-weight: 700;
    }

    .pcrt-dropzone {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 16px;
        padding: 16px 18px;
        border-radius: 14px;
        border: 1.5px dashed #cbd5e1;
        background: #f8fafc;
        cursor: pointer;
        transition: border-color .15s, background .15s, box-shadow .15s;
    }
    .pcrt-dropzone:hover,
    .pcrt-dropzone.is-dragover {
        border-color: #4f46e5;
        background: #eef2ff;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.10);
    }
    .pcrt-thumb-box {
        width: 72px;
        height: 72px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
    }
    .pcrt-upload-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 13px;
        border-radius: 9px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        font-size: 12px;
        font-weight: 700;
        color: #1e293b;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .pcrt-clear-file {
        display: none;
        align-items: center;
        gap: 4px;
        padding: 6px 10px;
        border-radius: 8px;
        border: 1px solid #fecdd3;
        background: #fff1f2;
        color: #be123c;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
    }
    .pcrt-clear-file.is-visible { display: inline-flex; }

    .pcrt-toggle-card {
        position: relative;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 16px;
        border-radius: 14px;
        border: 1.5px solid #e2e8f0;
        background: #ffffff;
        cursor: pointer;
        user-select: none;
        transition: border-color .15s, background .15s, box-shadow .15s;
    }
    .pcrt-toggle-card:hover { border-color: #cbd5e1; background: #f8fafc; }
    .pcrt-toggle-card.is-checked.tone-emerald { border-color: #6ee7b7; background: #ecfdf5; }
    .pcrt-toggle-card.is-checked.tone-amber { border-color: #fcd34d; background: #fffbeb; }
    .pcrt-toggle-card.is-checked.tone-indigo { border-color: #a5b4fc; background: #eef2ff; }
    .pcrt-toggle-meta {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    .pcrt-toggle-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .pcrt-toggle-input {
        position: absolute;
        top: 50%;
        left: 50%;
        width: 1px;
        height: 1px;
        margin: 0;
        opacity: 0;
        pointer-events: none;
    }
    .pcrt-pill-switch {
        width: 42px;
        height: 24px;
        border-radius: 9999px;
        background: #cbd5e1;
        position: relative;
        flex-shrink: 0;
        transition: background .18s;
    }
    .pcrt-pill-switch::after {
        content: "";
        position: absolute;
        top: 3px;
        left: 3px;
        width: 18px;
        height: 18px;
        border-radius: 9999px;
        background: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.25);
        transition: transform .18s;
    }
    .pcrt-toggle-card.is-checked.tone-emerald .pcrt-pill-switch { background: #10b981; }
    .pcrt-toggle-card.is-checked.tone-amber .pcrt-pill-switch { background: #f59e0b; }
    .pcrt-toggle-card.is-checked.tone-indigo .pcrt-pill-switch { background: #4f46e5; }
    .pcrt-toggle-card.is-checked .pcrt-pill-switch::after { transform: translateX(18px); }
    .pcrt-foot {
        padding: 16px 24px;
        border-top: 1px solid #e2e8f0;
        background: #fafafa;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }
    .pcrt-btn-primary {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 20px;
        border-radius: 11px;
        border: none;
        background: #4f46e5;
        color: #ffffff;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
    }
    .pcrt-btn-primary:hover { background: #4338ca; }
    .pcrt-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 16px;
        border-radius: 11px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
    }
</style>

<div class="pcrt-wrap">
  <div>
    <a href="<?= url('/admin/products.php') ?>" class="pcrt-back">
      <i data-lucide="arrow-left" style="width:14px;height:14px;"></i>
      Back to Products
    </a>
    <h1 class="pcrt-title">Add Product</h1>
    <p class="pcrt-sub">Create a new catalog product with auto-generated SKU and automatic discount calculation.</p>
  </div>

  <?php if (!empty($errors)): ?>
    <div style="padding:14px 18px;border-radius:12px;border:1px solid #fecdd3;background:#fff1f2;color:#be123c;font-size:13px;font-weight:600;">
      <ul style="margin:0;padding-left:18px;">
        <?php foreach ($errors as $err): ?>
          <li><?= e($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="POST" action="<?= url('/admin/product-create.php') ?>" enctype="multipart/form-data" class="pcrt-card" id="pcrtForm">
    <?= csrf_field() ?>

    <!-- Identity -->
    <section class="pcrt-sec">
      <div class="pcrt-sec-head">
        <span class="pcrt-sec-icon" style="background:#eef2ff;color:#4f46e5;">
          <i data-lucide="package" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="pcrt-sec-title">Product Identity</h2>
          <p class="pcrt-sec-desc">Name, auto-generated SKU, category, brand, and model</p>
        </div>
      </div>

      <div class="pcrt-grid-2">
        <div>
          <label class="pcrt-label">Product Name <span style="color:#e11d48;">*</span></label>
          <input name="name" id="pcrtNameInput" required maxlength="200" value="<?= e($old['name'] ?? '') ?>" placeholder="e.g. Apple iPhone 15 Pro" class="pcrt-input">
        </div>

        <div>
          <label class="pcrt-label">SKU (Auto-Generated)</label>
          <div class="pcrt-sku-row">
            <input name="sku" id="pcrtSkuInput" maxlength="100" value="<?= e($prefillSku) ?>"
                   class="pcrt-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:700;text-transform:uppercase;">
            <button type="button" id="pcrtRegenSku" class="pcrt-regen-btn" title="Generate new SKU">
              <i data-lucide="refresh-cw" style="width:13px;height:13px;"></i>
              New SKU
            </button>
          </div>
        </div>

        <div>
          <label class="pcrt-label">Category <span style="color:#e11d48;">*</span></label>
          <div class="pcrt-select" data-pcrt-select="category">
            <input type="hidden" name="category_id" id="pcrtCategoryVal" value="<?= $selCatId > 0 ? $selCatId : '' ?>">
            <button type="button" class="pcrt-select-btn" aria-expanded="false">
              <span data-pcrt-label><?= e($selCatLabel) ?></span>
              <i data-lucide="chevron-down" style="width:15px;height:15px;color:#64748b;"></i>
            </button>
            <div class="pcrt-select-menu">
              <?php foreach ($categories as $category): ?>
                <button type="button" class="pcrt-select-opt <?= $selCatId === (int)$category['id'] ? 'is-selected' : '' ?>"
                        data-value="<?= (int)$category['id'] ?>" data-label="<?= e($category['name']) ?>">
                  <?= e($category['name']) ?>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div>
          <label class="pcrt-label">Brand <span style="color:#e11d48;">*</span></label>
          <div class="pcrt-select" data-pcrt-select="brand">
            <input type="hidden" name="brand_id" id="pcrtBrandVal" value="<?= $selBrandId > 0 ? $selBrandId : '' ?>">
            <button type="button" class="pcrt-select-btn" aria-expanded="false">
              <span data-pcrt-label><?= e($selBrandLabel) ?></span>
              <i data-lucide="chevron-down" style="width:15px;height:15px;color:#64748b;"></i>
            </button>
            <div class="pcrt-select-menu">
              <?php foreach ($brands as $brand): ?>
                <button type="button" class="pcrt-select-opt <?= $selBrandId === (int)$brand['id'] ? 'is-selected' : '' ?>"
                        data-value="<?= (int)$brand['id'] ?>" data-label="<?= e($brand['name']) ?>">
                  <?= e($brand['name']) ?>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div>
          <label class="pcrt-label">Model Number</label>
          <input name="model_number" maxlength="100" value="<?= e($old['model_number'] ?? '') ?>" placeholder="Optional" class="pcrt-input">
        </div>
      </div>
    </section>

    <!-- Pricing & Inventory -->
    <section class="pcrt-sec">
      <div class="pcrt-sec-head">
        <span class="pcrt-sec-icon" style="background:#ecfdf5;color:#059669;">
          <i data-lucide="indian-rupee" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="pcrt-sec-title">Pricing &amp; Inventory</h2>
          <p class="pcrt-sec-desc">Set base price and sale price — discount % is calculated automatically</p>
        </div>
      </div>

      <div class="pcrt-grid-3">
        <div>
          <label class="pcrt-label">Base Price (₹) <span style="color:#e11d48;">*</span></label>
          <input type="number" name="base_price" id="pcrtBasePrice" min="0.01" step="0.01" required
                 value="<?= e((string)($old['base_price'] ?? '')) ?>" placeholder="0.00" class="pcrt-input">
        </div>
        <div>
          <label class="pcrt-label">Sale Price (₹)</label>
          <input type="number" name="sale_price" id="pcrtSalePrice" min="0.01" step="0.01"
                 value="<?= e((string)($old['sale_price'] ?? '')) ?>" placeholder="Optional" class="pcrt-input">
        </div>
        <div>
          <label class="pcrt-label">Discount (%) — Auto Calculated</label>
          <input type="text" name="discount_percent_display" id="pcrtDiscountDisplay" readonly
                 value="0%" class="pcrt-input">
          <div id="pcrtDiscountHint" style="font-size:11px;color:#64748b;margin-top:4px;">Enter a lower sale price to calculate savings</div>
        </div>
        <div>
          <label class="pcrt-label">Initial Stock</label>
          <input type="number" name="initial_stock" min="0" value="<?= e((string)($old['initial_stock'] ?? '0')) ?>" class="pcrt-input">
        </div>
        <div>
          <label class="pcrt-label">Warranty (Months)</label>
          <input type="number" name="warranty_months" min="0" max="120" value="<?= e((string)($old['warranty_months'] ?? '12')) ?>" class="pcrt-input">
        </div>
      </div>
    </section>

    <!-- Details -->
    <section class="pcrt-sec">
      <div class="pcrt-sec-head">
        <span class="pcrt-sec-icon" style="background:#f5f3ff;color:#7c3aed;">
          <i data-lucide="align-left" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="pcrt-sec-title">Product Details</h2>
          <p class="pcrt-sec-desc">Full description and technical specifications</p>
        </div>
      </div>

      <div style="display:flex;flex-direction:column;gap:14px;">
        <div>
          <label class="pcrt-label">Full Description</label>
          <textarea name="description" rows="4" placeholder="Describe the product and its key benefits" class="pcrt-textarea"><?= e($old['description'] ?? '') ?></textarea>
        </div>
        <div>
          <label class="pcrt-label">Specifications (JSON)</label>
          <textarea name="specifications" rows="3" placeholder='{"display":"6.1-inch","ram":"8GB"}'
                    class="pcrt-textarea" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;background:#f8fafc;"><?= e($old['specifications'] ?? '') ?></textarea>
        </div>
      </div>
    </section>

    <!-- Publishing -->
    <section class="pcrt-sec">
      <div class="pcrt-sec-head">
        <span class="pcrt-sec-icon" style="background:#fffbeb;color:#d97706;">
          <i data-lucide="image" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="pcrt-sec-title">Publishing &amp; Media</h2>
          <p class="pcrt-sec-desc">Choose a product thumbnail and store visibility</p>
        </div>
      </div>

      <div>
        <label class="pcrt-label">Product Thumbnail</label>
        <div class="pcrt-dropzone" id="pcrtDropzone">
          <div class="pcrt-thumb-box">
            <i data-lucide="image-plus" id="pcrtThumbPlaceholder" style="width:24px;height:24px;color:#94a3b8;"></i>
            <img id="pcrtThumbPreview" src="" alt="Thumbnail preview" style="display:none;width:100%;height:100%;object-fit:cover;">
          </div>
          <div style="flex:1;min-width:190px;">
            <div id="pcrtFileTitle" style="font-size:13px;font-weight:700;color:#0f172a;">Drop product image here or click to choose</div>
            <div id="pcrtFileMeta" style="font-size:12px;color:#64748b;margin-top:2px;">JPG, PNG, or WebP · Maximum 5 MB</div>
          </div>
          <div style="display:flex;align-items:center;gap:8px;">
            <span class="pcrt-upload-pill">
              <i data-lucide="upload" style="width:14px;height:14px;color:#4f46e5;"></i>
              Browse File
            </span>
            <button type="button" id="pcrtClearFile" class="pcrt-clear-file">
              <i data-lucide="x" style="width:13px;height:13px;"></i>
              Clear
            </button>
          </div>
          <input type="file" name="image" id="pcrtFileInput" accept="image/jpeg,image/png,image/webp" style="display:none;">
        </div>
      </div>

      <div class="pcrt-grid-3" style="margin-top:16px;">
        <label class="pcrt-toggle-card tone-emerald is-checked" data-pcrt-toggle>
          <input type="checkbox" name="is_active" value="1" checked class="pcrt-toggle-input">
          <div class="pcrt-toggle-meta">
            <span class="pcrt-toggle-icon" style="background:#d1fae5;color:#047857;">
              <i data-lucide="store" style="width:18px;height:18px;"></i>
            </span>
            <div>
              <div style="font-size:13px;font-weight:800;color:#0f172a;">Active in store</div>
              <div style="font-size:11px;color:#64748b;">Visible to shoppers</div>
            </div>
          </div>
          <span class="pcrt-pill-switch"></span>
        </label>

        <label class="pcrt-toggle-card tone-amber" data-pcrt-toggle>
          <input type="checkbox" name="is_featured" value="1" class="pcrt-toggle-input">
          <div class="pcrt-toggle-meta">
            <span class="pcrt-toggle-icon" style="background:#fef3c7;color:#b45309;">
              <i data-lucide="star" style="width:18px;height:18px;"></i>
            </span>
            <div>
              <div style="font-size:13px;font-weight:800;color:#0f172a;">Featured product</div>
              <div style="font-size:11px;color:#64748b;">Homepage spotlight</div>
            </div>
          </div>
          <span class="pcrt-pill-switch"></span>
        </label>

        <label class="pcrt-toggle-card tone-indigo" data-pcrt-toggle>
          <input type="checkbox" name="has_variants" id="pcrtHasVariantsCb" value="1" class="pcrt-toggle-input">
          <div class="pcrt-toggle-meta">
            <span class="pcrt-toggle-icon" style="background:#e0e7ff;color:#4338ca;">
              <i data-lucide="layers" style="width:18px;height:18px;"></i>
            </span>
            <div>
              <div style="font-size:13px;font-weight:800;color:#0f172a;">Has variants</div>
              <div style="font-size:11px;color:#64748b;">RAM, storage &amp; colors</div>
            </div>
          </div>
          <span class="pcrt-pill-switch"></span>
        </label>
      </div>

      <!-- Inline Product Variants Builder (shown when Has variants is ON) -->
      <div id="pcrtVariantsBox" style="display:none;margin-top:18px;padding:18px;border-radius:14px;border:1px solid #c7d2fe;background:#f8fafc;">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px;">
          <div>
            <div style="font-size:14px;font-weight:800;color:#0f172a;">Product Variants</div>
            <div style="font-size:12px;color:#64748b;">Add storage, RAM, or color variants (leave Variant SKU blank to auto-generate).</div>
          </div>
          <button type="button" id="pcrtAddVariantBtn" class="pcrt-btn-primary" style="padding:8px 14px;font-size:12px;">
            <i data-lucide="plus" style="width:14px;height:14px;"></i>
            Add Variant
          </button>
        </div>
        <div id="pcrtVariantsList" style="display:flex;flex-direction:column;gap:10px;"></div>
      </div>
    </section>

    <div class="pcrt-foot">
      <a href="<?= url('/admin/products.php') ?>" class="pcrt-btn-secondary">Cancel</a>
      <button type="submit" class="pcrt-btn-primary">
        <i data-lucide="plus" style="width:15px;height:15px;"></i>
        Create Product
      </button>
    </div>
  </form>
</div>

<script>
(function () {
  var selects = document.querySelectorAll('[data-pcrt-select]');
  function closeAll(except) {
    selects.forEach(function (el) {
      if (el !== except) {
        el.classList.remove('is-open');
        var b = el.querySelector('.pcrt-select-btn');
        if (b) b.setAttribute('aria-expanded', 'false');
      }
    });
  }
  selects.forEach(function (el) {
    var btn = el.querySelector('.pcrt-select-btn');
    var input = el.querySelector('input[type="hidden"]');
    var lbl = el.querySelector('[data-pcrt-label]');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = !el.classList.contains('is-open');
      closeAll(el);
      el.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    el.querySelectorAll('.pcrt-select-opt').forEach(function (opt) {
      opt.addEventListener('click', function () {
        if (input) input.value = opt.getAttribute('data-value') || '';
        if (lbl) lbl.textContent = opt.getAttribute('data-label') || '';
        el.querySelectorAll('.pcrt-select-opt').forEach(function (o) {
          o.classList.toggle('is-selected', o === opt);
        });
        closeAll(null);
      });
    });
  });
  document.addEventListener('click', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(null); });

  // Title-based auto-generated SKU
  var nameInput = document.getElementById('pcrtNameInput');
  var regenBtn  = document.getElementById('pcrtRegenSku');
  var skuInput  = document.getElementById('pcrtSkuInput');

  function makeSuffix() {
    var chars = 'ABCDEF0123456789';
    var code = '';
    for (var i = 0; i < 4; i++) {
      code += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return code;
  }

  function titleToPrefix(title) {
    var clean = (title || '')
      .toUpperCase()
      .replace(/[^A-Z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '');
    if (clean.length > 24) {
      clean = clean.slice(0, 24).replace(/-+$/g, '');
    }
    return clean || 'PROD';
  }

  if (skuInput) {
    var initialParts = skuInput.value.split('-');
    var skuSuffix = (initialParts.length > 1 && initialParts[initialParts.length - 1].length === 4)
      ? initialParts[initialParts.length - 1]
      : makeSuffix();
    var skuManuallyEdited = false;

    skuInput.addEventListener('input', function () {
      skuManuallyEdited = true;
    });

    if (nameInput) {
      nameInput.addEventListener('input', function () {
        if (!skuManuallyEdited) {
          skuInput.value = titleToPrefix(nameInput.value) + '-' + skuSuffix;
        }
      });
    }

    if (regenBtn) {
      regenBtn.addEventListener('click', function () {
        skuManuallyEdited = false;
        skuSuffix = makeSuffix();
        skuInput.value = titleToPrefix(nameInput ? nameInput.value : '') + '-' + skuSuffix;
      });
    }
  }

  // Live Discount Calculator
  var baseInput = document.getElementById('pcrtBasePrice');
  var saleInput = document.getElementById('pcrtSalePrice');
  var discDisplay = document.getElementById('pcrtDiscountDisplay');
  var discHint = document.getElementById('pcrtDiscountHint');

  function updateDiscount() {
    var base = parseFloat(baseInput.value) || 0;
    var sale = parseFloat(saleInput.value) || 0;
    if (base > 0 && sale > 0 && sale < base) {
      var pct = ((base - sale) / base) * 100;
      var saved = base - sale;
      discDisplay.value = pct.toFixed(2) + '% OFF';
      discHint.textContent = 'Customer saves ₹' + saved.toFixed(2);
      discHint.style.color = '#059669';
    } else if (base > 0 && sale >= base && saleInput.value !== '') {
      discDisplay.value = 'Invalid (Sale ≥ Base)';
      discHint.textContent = 'Sale price must be lower than base price';
      discHint.style.color = '#e11d48';
    } else {
      discDisplay.value = '0%';
      discHint.textContent = 'Enter a lower sale price to calculate savings';
      discHint.style.color = '#64748b';
    }
  }
  if (baseInput && saleInput) {
    baseInput.addEventListener('input', updateDiscount);
    saleInput.addEventListener('input', updateDiscount);
    updateDiscount();
  }

  // Custom Image Dropzone & Preview
  var dropzone = document.getElementById('pcrtDropzone');
  var fileInput = document.getElementById('pcrtFileInput');
  var previewImg = document.getElementById('pcrtThumbPreview');
  var placeholder = document.getElementById('pcrtThumbPlaceholder');
  var fileTitle = document.getElementById('pcrtFileTitle');
  var fileMeta = document.getElementById('pcrtFileMeta');
  var clearBtn = document.getElementById('pcrtClearFile');

  function showSelectedFile(file) {
    if (!file) {
      previewImg.src = '';
      previewImg.style.display = 'none';
      placeholder.style.display = 'block';
      fileTitle.textContent = 'Drop product image here or click to choose';
      fileMeta.textContent = 'JPG, PNG, or WebP · Maximum 5 MB';
      clearBtn.classList.remove('is-visible');
      return;
    }
    var kb = Math.round(file.size / 1024);
    fileTitle.textContent = file.name;
    fileMeta.textContent = (kb >= 1024 ? (kb / 1024).toFixed(2) + ' MB' : kb + ' KB') + ' · Ready to upload';
    clearBtn.classList.add('is-visible');
    var reader = new FileReader();
    reader.onload = function (e) {
      previewImg.src = e.target.result;
      previewImg.style.display = 'block';
      placeholder.style.display = 'none';
    };
    reader.readAsDataURL(file);
  }

  if (dropzone && fileInput) {
    dropzone.addEventListener('click', function (e) {
      if (e.target.closest('#pcrtClearFile')) return;
      fileInput.click();
    });
    fileInput.addEventListener('change', function () {
      showSelectedFile(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
    });
    dropzone.addEventListener('dragover', function (e) {
      e.preventDefault();
      dropzone.classList.add('is-dragover');
    });
    dropzone.addEventListener('dragleave', function () {
      dropzone.classList.remove('is-dragover');
    });
    dropzone.addEventListener('drop', function (e) {
      e.preventDefault();
      dropzone.classList.remove('is-dragover');
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
        fileInput.files = e.dataTransfer.files;
        showSelectedFile(e.dataTransfer.files[0]);
      }
    });
    if (clearBtn) {
      clearBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        fileInput.value = '';
        showSelectedFile(null);
      });
    }
  }

  // Toggle switch cards sync
  document.querySelectorAll('[data-pcrt-toggle]').forEach(function (card) {
    var cb = card.querySelector('input[type="checkbox"]');
    if (!cb) return;
    card.classList.toggle('is-checked', cb.checked);
    cb.addEventListener('change', function () {
      card.classList.toggle('is-checked', cb.checked);
    });
  });

  // Inline Product Variants Builder
  var hasVariantsCb = document.getElementById('pcrtHasVariantsCb');
  var variantsBox = document.getElementById('pcrtVariantsBox');
  var variantsList = document.getElementById('pcrtVariantsList');
  var addVariantBtn = document.getElementById('pcrtAddVariantBtn');
  var variantCounter = 0;

  function addVariantRow() {
    if (!variantsList) return;
    var idx = variantCounter++;
    var vSuffix = makeSuffix();
    var vSkuEdited = false;

    var row = document.createElement('div');
    row.style.cssText = 'display:flex;flex-direction:column;gap:12px;padding:14px;border-radius:12px;background:#ffffff;border:1px solid #e2e8f0;';
    row.innerHTML =
      '<div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;">' +
        '<div><label class="pcrt-label">Variant Title *</label>' +
        '<input name="variants[' + idx + '][variant_name]" data-v-name placeholder="e.g. 256GB Natural Titanium" class="pcrt-input"></div>' +
        '<div><label class="pcrt-label">Variant SKU (Auto)</label>' +
        '<input name="variants[' + idx + '][sku]" data-v-sku placeholder="Auto from title" class="pcrt-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;text-transform:uppercase;font-weight:700;"></div>' +
        '<div><label class="pcrt-label">Model No.</label>' +
        '<input name="variants[' + idx + '][model_number]" placeholder="e.g. A3102" class="pcrt-input"></div>' +
        '<div><label class="pcrt-label">Warranty (Months)</label>' +
        '<input type="number" name="variants[' + idx + '][warranty_months]" min="0" max="120" value="12" class="pcrt-input"></div>' +
      '</div>' +
      '<div style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;">' +
        '<div><label class="pcrt-label">Base Price (₹)</label>' +
        '<input type="number" name="variants[' + idx + '][base_price]" data-v-base min="0" step="0.01" placeholder="0.00" class="pcrt-input"></div>' +
        '<div><label class="pcrt-label">Sale Price (₹)</label>' +
        '<input type="number" name="variants[' + idx + '][sale_price]" data-v-sale min="0" step="0.01" placeholder="Optional" class="pcrt-input"></div>' +
        '<div><label class="pcrt-label">Discount (%)</label>' +
        '<input type="text" data-v-disc readonly value="0%" class="pcrt-input"></div>' +
        '<div><label class="pcrt-label">Stock</label>' +
        '<input type="number" name="variants[' + idx + '][initial_stock]" min="0" value="0" class="pcrt-input"></div>' +
        '<div><label class="pcrt-label">Attributes (JSON)</label>' +
        '<input name="variants[' + idx + '][attributes]" placeholder=\'{"storage":"256GB"}\' class="pcrt-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;"></div>' +
      '</div>' +
      '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding-top:8px;border-top:1px solid #f1f5f9;">' +
        '<label style="display:inline-flex;align-items:center;gap:10px;cursor:pointer;">' +
          '<span data-v-preview-box style="width:38px;height:38px;border-radius:9px;border:1px solid #e2e8f0;background:#f8fafc;display:inline-flex;align-items:center;justify-content:center;overflow:hidden;">' +
            '<span style="font-size:10px;color:#94a3b8;font-weight:700;">IMG</span>' +
          '</span>' +
          '<span class="pcrt-upload-pill" style="padding:6px 11px;">Choose Variant Image</span>' +
          '<span data-v-img-label style="font-size:12px;color:#64748b;">Optional (JPG, PNG, WebP)</span>' +
          '<input type="file" name="variant_images[' + idx + ']" data-v-file accept="image/jpeg,image/png,image/webp" style="display:none;">' +
        '</label>' +
        '<button type="button" class="pcrt-remove-variant" title="Remove variant" style="height:34px;padding:0 12px;border-radius:9px;border:1px solid #fecdd3;background:#fff1f2;color:#be123c;font-size:12px;font-weight:700;cursor:pointer;">Remove Variant</button>' +
      '</div>';

    var vNameEl = row.querySelector('[data-v-name]');
    var vSkuEl  = row.querySelector('[data-v-sku]');
    var vBaseEl = row.querySelector('[data-v-base]');
    var vSaleEl = row.querySelector('[data-v-sale]');
    var vDiscEl = row.querySelector('[data-v-disc]');
    var vFileEl = row.querySelector('[data-v-file]');
    var vImgLbl = row.querySelector('[data-v-img-label]');
    var vPrevBox = row.querySelector('[data-v-preview-box]');

    vSkuEl.addEventListener('input', function () { vSkuEdited = true; });
    vNameEl.addEventListener('input', function () {
      if (!vSkuEdited) {
        var prodPrefix = titleToPrefix(nameInput ? nameInput.value : '');
        var varPart = titleToPrefix(vNameEl.value).slice(0, 14);
        vSkuEl.value = (vNameEl.value.trim() ? (prodPrefix.slice(0, 10) + '-' + varPart) : prodPrefix) + '-' + vSuffix;
      }
    });

    function syncVarDisc() {
      var b = parseFloat(vBaseEl.value) || 0;
      var s = parseFloat(vSaleEl.value) || 0;
      if (b > 0 && s > 0 && s < b) {
        vDiscEl.value = (((b - s) / b) * 100).toFixed(2) + '% OFF';
      } else {
        vDiscEl.value = '0%';
      }
    }
    vBaseEl.addEventListener('input', syncVarDisc);
    vSaleEl.addEventListener('input', syncVarDisc);

    vFileEl.addEventListener('change', function () {
      if (vFileEl.files && vFileEl.files[0]) {
        var f = vFileEl.files[0];
        vImgLbl.textContent = f.name;
        var rd = new FileReader();
        rd.onload = function (ev) {
          vPrevBox.innerHTML = '<img src="' + ev.target.result + '" style="width:100%;height:100%;object-fit:cover;">';
        };
        rd.readAsDataURL(f);
      }
    });

    row.querySelector('.pcrt-remove-variant').addEventListener('click', function () {
      row.remove();
    });
    variantsList.appendChild(row);
  }

  function syncVariantsBox() {
    if (!hasVariantsCb || !variantsBox) return;
    if (hasVariantsCb.checked) {
      variantsBox.style.display = 'block';
      if (variantsList && variantsList.children.length === 0) {
        addVariantRow();
      }
    } else {
      variantsBox.style.display = 'none';
    }
  }

  if (hasVariantsCb) {
    hasVariantsCb.addEventListener('change', syncVariantsBox);
    syncVariantsBox();
  }
  if (addVariantBtn) {
    addVariantBtn.addEventListener('click', addVariantRow);
  }

  // Validate custom dropdowns before submit
  var form = document.getElementById('pcrtForm');
  if (form) {
    form.addEventListener('submit', function (e) {
      if (!document.getElementById('pcrtCategoryVal').value) {
        e.preventDefault();
        alert('Please select a product category.');
        return;
      }
      if (!document.getElementById('pcrtBrandVal').value) {
        e.preventDefault();
        alert('Please select a brand.');
      }
    });
  }
})();
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
