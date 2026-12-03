<?php
/**
 * MobileShopFlat — Admin Product Edit & Variants
 */

$pageTitle = 'Edit Product';
require_once __DIR__ . '/../includes/admin-header.php';
require_once __DIR__ . '/../includes/inventory-functions.php';

$id = (int)($_GET['id'] ?? 0);
$product = db_fetch_one("SELECT * FROM products WHERE id = ?", [$id]);

if (!$product) {
    set_flash('error', 'Product not found.');
    redirect(url('/admin/products.php'));
}

$errors = [];

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $subAction = $_POST['sub_action'] ?? 'update_product';

    if ($subAction === 'update_product') {
        $name = trim((string)($_POST['name'] ?? ''));
        $sku = strtoupper(trim((string)($_POST['sku'] ?? '')));
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $brandId = (int)($_POST['brand_id'] ?? 0);
        $modelNumber = trim((string)($_POST['model_number'] ?? '')) ?: null;
        $barcode = trim((string)($_POST['barcode'] ?? '')) ?: null;
        $basePrice = (float)($_POST['base_price'] ?? 0);
        $salePriceInput = trim((string)($_POST['sale_price'] ?? ''));
        $salePrice = $salePriceInput !== '' ? (float)$salePriceInput : null;
        $costPrice = (float)($product['cost_price'] ?? 0);
        $warrantyMonths = max(0, (int)($_POST['warranty_months'] ?? 12));
        $shortDesc = null;
        $description = trim((string)($_POST['description'] ?? '')) ?: null;
        $specifications = trim((string)($_POST['specifications'] ?? '')) ?: null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
        $hasVariants = isset($_POST['has_variants']) ? 1 : 0;

        if ($name === '' || mb_strlen($name) > 200) {
            $errors[] = 'A valid product name is required.';
        }
        if ($sku === '' || mb_strlen($sku) > 100) {
            $errors[] = 'A valid unique SKU is required.';
        } else {
            $exists = db_fetch_value("SELECT id FROM products WHERE sku = ? AND id != ?", [$sku, $id]);
            if ($exists) {
                $errors[] = 'SKU is already in use by another product.';
            }
        }
        if ($categoryId <= 0) $errors[] = 'Category is required.';
        if ($brandId <= 0) $errors[] = 'Brand is required.';
        if ($basePrice <= 0) $errors[] = 'Base price must be greater than zero.';
        if ($salePrice !== null && $salePrice >= $basePrice) {
            $errors[] = 'Sale price must be lower than base price.';
        }

        $newThumbnail = null;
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
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $fileName = 'prod_' . bin2hex(random_bytes(8)) . '.' . $ext;
                $target = $dir . '/' . $fileName;
                if (move_uploaded_file($file['tmp_name'], $target)) {
                    $newThumbnail = '/uploads/products/' . $fileName;
                }
            }
        }

        if (empty($errors)) {
            $slug = $name === $product['name'] ? $product['slug'] : strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));

            $discountPercent = null;
            if ($salePrice !== null && $salePrice < $basePrice && $basePrice > 0) {
                $discountPercent = round((($basePrice - $salePrice) / $basePrice) * 100, 2);
            }

            db_query(
                'UPDATE products SET category_id = ?, brand_id = ?, name = ?, slug = ?, sku = ?, model_number = ?, barcode = ?, short_desc = ?, description = ?, specifications = ?, base_price = ?, sale_price = ?, cost_price = ?, has_variants = ?, is_featured = ?, is_active = ?, warranty_months = ?, discount_percent = ?' . ($newThumbnail !== null ? ', thumbnail = ?' : '') . ' WHERE id = ?',
                array_merge([
                    $categoryId, $brandId, $name, $slug, $sku, $modelNumber, $barcode,
                    $shortDesc, $description, $specifications,
                    $basePrice, $salePrice, $costPrice, $hasVariants,
                    $isFeatured, $isActive, $warrantyMonths, $discountPercent,
                ], $newThumbnail !== null ? [$newThumbnail] : [], [$id])
            );

            if ($newThumbnail !== null && !empty($product['thumbnail']) && file_exists(ROOT_PATH . $product['thumbnail'])) {
                @unlink(ROOT_PATH . $product['thumbnail']);
            }

            set_flash('success', 'Product updated successfully.');
            redirect(url('/admin/product-edit.php?id=' . $id));
        }
    } elseif ($subAction === 'add_variant') {
        $variantName = trim((string)($_POST['variant_name'] ?? ''));
        $vSku = strtoupper(trim((string)($_POST['sku'] ?? '')));
        $vModel = trim((string)($_POST['model_number'] ?? '')) ?: null;
        $vBarcode = trim((string)($_POST['barcode'] ?? '')) ?: null;
        $vBaseInput = trim((string)($_POST['base_price'] ?? ''));
        $vSaleInput = trim((string)($_POST['sale_price'] ?? ''));
        $vBasePrice = $vBaseInput !== '' ? max(0, (float)$vBaseInput) : null;
        $vSalePrice = $vSaleInput !== '' ? max(0, (float)$vSaleInput) : null;
        $vDiscPct = ($vBasePrice !== null && $vBasePrice > 0 && $vSalePrice !== null && $vSalePrice < $vBasePrice)
            ? round((($vBasePrice - $vSalePrice) / $vBasePrice) * 100, 2)
            : null;
        $vWarranty = trim((string)($_POST['warranty_months'] ?? '')) !== '' ? max(0, (int)$_POST['warranty_months']) : (int)$product['warranty_months'];
        $addPrice = ($vBasePrice !== null && $vBasePrice > (float)$product['base_price']) ? round($vBasePrice - (float)$product['base_price'], 2) : max(0, (float)($_POST['additional_price'] ?? 0));
        $initStock = max(0, (int)($_POST['initial_stock'] ?? 0));
        $attrRaw = trim((string)($_POST['attributes'] ?? '')) ?: null;

        if ($vSku === '' && $variantName !== '') {
            $vSlug = strtoupper(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $variantName), '-'));
            $vSku = strtoupper(substr((string)$product['sku'], 0, 10)) . '-' . (substr($vSlug, 0, 12) ?: 'VAR') . '-' . strtoupper(bin2hex(random_bytes(2)));
        }

        $vImage = null;
        if (isset($_FILES['variant_image']) && $_FILES['variant_image']['error'] === UPLOAD_ERR_OK) {
            $vf = $_FILES['variant_image'];
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $vf['tmp_name']);
            finfo_close($finfo);
            if (isset($allowed[$mime]) && $vf['size'] <= 5 * 1024 * 1024) {
                $dir = ROOT_PATH . '/uploads/products';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $vFileName = 'var_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                if (move_uploaded_file($vf['tmp_name'], $dir . '/' . $vFileName)) {
                    $vImage = '/uploads/products/' . $vFileName;
                }
            }
        }

        if ($variantName === '' || $vSku === '') {
            $errors[] = 'Variant name and SKU are required.';
        } else {
            $vExists = db_fetch_value("SELECT id FROM product_variants WHERE sku = ?", [$vSku]);
            if ($vExists) {
                $errors[] = 'Variant SKU already exists.';
            } else {
                $vId = db_insert(
                    "INSERT INTO product_variants (product_id, variant_name, model_number, sku, barcode, additional_price, base_price, sale_price, discount_percent, warranty_months, image, attributes, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
                    [$id, $variantName, $vModel, $vSku, $vBarcode, $addPrice, $vBasePrice, $vSalePrice, $vDiscPct, $vWarranty, $vImage, $attrRaw]
                );
                db_insert(
                    "INSERT INTO inventory (product_id, variant_id, current_stock, min_stock_threshold) VALUES (?, ?, ?, 5)",
                    [$id, $vId, $initStock]
                );
                if ($initStock > 0) {
                    db_query(
                        "INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, cost_per_unit, reference_id, reference_type, notes, created_by) VALUES (?, ?, 'opening_stock', ?, ?, 'OPENING', 'system', 'Opening variant inventory', ?)",
                        [$id, $vId, $initStock, (float)$product['cost_price'], auth_id()]
                    );
                }
                set_flash('success', 'Variant added successfully.');
                redirect(url('/admin/product-edit.php?id=' . $id));
            }
        }
    } elseif ($subAction === 'update_variant') {
        $variantId = (int)($_POST['variant_id'] ?? 0);
        $variantName = trim((string)($_POST['variant_name'] ?? ''));
        $vSku = strtoupper(trim((string)($_POST['sku'] ?? '')));
        $vModel = trim((string)($_POST['model_number'] ?? '')) ?: null;
        $vBarcode = trim((string)($_POST['barcode'] ?? '')) ?: null;
        $vBaseInput = trim((string)($_POST['base_price'] ?? ''));
        $vSaleInput = trim((string)($_POST['sale_price'] ?? ''));
        $vBasePrice = $vBaseInput !== '' ? max(0, (float)$vBaseInput) : null;
        $vSalePrice = $vSaleInput !== '' ? max(0, (float)$vSaleInput) : null;
        $vDiscPct = ($vBasePrice !== null && $vBasePrice > 0 && $vSalePrice !== null && $vSalePrice < $vBasePrice)
            ? round((($vBasePrice - $vSalePrice) / $vBasePrice) * 100, 2)
            : null;
        $vWarranty = trim((string)($_POST['warranty_months'] ?? '')) !== '' ? max(0, (int)$_POST['warranty_months']) : (int)$product['warranty_months'];
        $addPrice = ($vBasePrice !== null && $vBasePrice > (float)$product['base_price']) ? round($vBasePrice - (float)$product['base_price'], 2) : max(0, (float)($_POST['additional_price'] ?? 0));
        $attrRaw = trim((string)($_POST['attributes'] ?? '')) ?: null;
        $vActive = isset($_POST['is_active']) ? 1 : 0;

        $vNewImage = null;
        if (isset($_FILES['variant_image']) && $_FILES['variant_image']['error'] === UPLOAD_ERR_OK) {
            $vf = $_FILES['variant_image'];
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $vf['tmp_name']);
            finfo_close($finfo);
            if (isset($allowed[$mime]) && $vf['size'] <= 5 * 1024 * 1024) {
                $dir = ROOT_PATH . '/uploads/products';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $vFileName = 'var_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                if (move_uploaded_file($vf['tmp_name'], $dir . '/' . $vFileName)) {
                    $vNewImage = '/uploads/products/' . $vFileName;
                }
            }
        }

        db_query(
            "UPDATE product_variants SET variant_name = ?, model_number = ?, sku = ?, barcode = ?, additional_price = ?, base_price = ?, sale_price = ?, discount_percent = ?, warranty_months = ?, attributes = ?, is_active = ?" . ($vNewImage !== null ? ", image = ?" : "") . " WHERE id = ? AND product_id = ?",
            array_merge(
                [$variantName, $vModel, $vSku, $vBarcode, $addPrice, $vBasePrice, $vSalePrice, $vDiscPct, $vWarranty, $attrRaw, $vActive],
                $vNewImage !== null ? [$vNewImage] : [],
                [$variantId, $id]
            )
        );
        set_flash('success', 'Variant updated.');
        redirect(url('/admin/product-edit.php?id=' . $id));
    } elseif ($subAction === 'deactivate_variant') {
        $variantId = (int)($_POST['variant_id'] ?? 0);
        db_query("UPDATE product_variants SET is_active = 0 WHERE id = ? AND product_id = ?", [$variantId, $id]);
        set_flash('success', 'Variant deactivated.');
        redirect(url('/admin/product-edit.php?id=' . $id));
    }

    $product = db_fetch_one("SELECT * FROM products WHERE id = ?", [$id]);
}

$categories = db_fetch_all("SELECT id, name FROM categories WHERE is_active=1 ORDER BY name");
$brands     = db_fetch_all("SELECT id, name FROM brands WHERE is_active=1 ORDER BY name");
$variants   = db_fetch_all(
    "SELECT v.*, COALESCE(i.current_stock, 0) AS stock
     FROM product_variants v
     LEFT JOIN inventory i ON i.variant_id = v.id
     WHERE v.product_id = ?
     ORDER BY v.id",
    [$id]
);
$stock = (int)(db_fetch_value("SELECT current_stock FROM inventory WHERE product_id = ? AND variant_id IS NULL", [$id]) ?? 0);

$selCatId    = (int)$product['category_id'];
$selCatLabel = 'Select category';
foreach ($categories as $c) {
    if ((int)$c['id'] === $selCatId) { $selCatLabel = $c['name']; break; }
}
$selBrandId    = (int)$product['brand_id'];
$selBrandLabel = 'Select brand';
foreach ($brands as $b) {
    if ((int)$b['id'] === $selBrandId) { $selBrandLabel = $b['name']; break; }
}
?>

<style>
    .pedt-wrap {
        max-width: 1120px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 32px;
    }
    .pedt-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        overflow: hidden;
    }
    .pedt-back {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        font-weight: 700;
        color: #64748b;
        text-decoration: none;
    }
    .pedt-back:hover { color: #4f46e5; }
    .pedt-title {
        margin: 6px 0 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
    }
    .pedt-sub {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .pedt-sec {
        padding: 22px 24px;
        border-bottom: 1px solid #f1f5f9;
    }
    .pedt-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }
    .pedt-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 768px) {
        .pedt-grid-2, .pedt-grid-3 { grid-template-columns: 1fr; }
    }
    .pedt-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .pedt-input, .pedt-textarea {
        width: 100%;
        padding: 9px 12px;
        border-radius: 11px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 13px;
        font-weight: 500;
        color: #0f172a;
        outline: none;
    }
    .pedt-input:focus, .pedt-textarea:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .pedt-input[readonly] {
        background: #f8fafc;
        color: #059669;
        font-weight: 800;
    }

    /* Custom Dropdown */
    .pedt-select { position: relative; width: 100%; }
    .pedt-select-btn {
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
    .pedt-select.is-open .pedt-select-btn {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .pedt-select-menu {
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
    .pedt-select.is-open .pedt-select-menu { display: block; }
    .pedt-select-opt {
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
    .pedt-select-opt:hover { background: #f8fafc; color: #0f172a; }
    .pedt-select-opt.is-selected {
        background: #eef2ff;
        color: #4338ca;
        font-weight: 700;
    }

    .pedt-dropzone {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 16px;
        padding: 16px 18px;
        border-radius: 14px;
        border: 1.5px dashed #cbd5e1;
        background: #f8fafc;
        cursor: pointer;
        transition: border-color .15s, background .15s;
    }
    .pedt-dropzone:hover,
    .pedt-dropzone.is-dragover {
        border-color: #4f46e5;
        background: #eef2ff;
    }
    .pedt-thumb-box {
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
    .pedt-upload-pill {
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
    }
    .pedt-toggle-card {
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
        transition: border-color .15s, background .15s;
    }
    .pedt-toggle-card:hover { border-color: #cbd5e1; background: #f8fafc; }
    .pedt-toggle-card.is-checked.tone-emerald { border-color: #6ee7b7; background: #ecfdf5; }
    .pedt-toggle-card.is-checked.tone-amber { border-color: #fcd34d; background: #fffbeb; }
    .pedt-toggle-card.is-checked.tone-indigo { border-color: #a5b4fc; background: #eef2ff; }
    .pedt-toggle-meta {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    .pedt-toggle-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .pedt-toggle-input {
        position: absolute;
        top: 50%;
        left: 50%;
        width: 1px;
        height: 1px;
        margin: 0;
        opacity: 0;
        pointer-events: none;
    }
    .pedt-pill-switch {
        width: 42px;
        height: 24px;
        border-radius: 9999px;
        background: #cbd5e1;
        position: relative;
        flex-shrink: 0;
        transition: background .18s;
    }
    .pedt-pill-switch::after {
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
    .pedt-toggle-card.is-checked.tone-emerald .pedt-pill-switch { background: #10b981; }
    .pedt-toggle-card.is-checked.tone-amber .pedt-pill-switch { background: #f59e0b; }
    .pedt-toggle-card.is-checked.tone-indigo .pedt-pill-switch { background: #4f46e5; }
    .pedt-toggle-card.is-checked .pedt-pill-switch::after { transform: translateX(18px); }
    .pedt-btn-primary {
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
    .pedt-btn-primary:hover { background: #4338ca; }
    .pedt-btn-secondary {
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

<div class="pedt-wrap">
  <div>
    <a href="<?= url('/admin/products.php') ?>" class="pedt-back">
      <i data-lucide="arrow-left" style="width:14px;height:14px;"></i>
      Back to Products List
    </a>
    <h1 class="pedt-title">Edit <?= e($product['name']) ?></h1>
    <p class="pedt-sub">
      Current base stock: <strong style="color:#0f172a;"><?= (int)$stock ?></strong> ·
      Manage stock movements in <a href="<?= url('/admin/inventory.php') ?>" style="color:#4f46e5;font-weight:700;">Inventory</a>.
    </p>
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

  <form method="POST" action="<?= url('/admin/product-edit.php?id=' . $id) ?>" enctype="multipart/form-data" class="pedt-card">
    <?= csrf_field() ?>
    <input type="hidden" name="sub_action" value="update_product">

    <section class="pedt-sec">
      <div class="pedt-grid-2">
        <div>
          <label class="pedt-label">Product Name <span style="color:#e11d48;">*</span></label>
          <input name="name" required maxlength="200" value="<?= e($product['name']) ?>" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">SKU <span style="color:#e11d48;">*</span></label>
          <input name="sku" required maxlength="100" value="<?= e($product['sku']) ?>"
                 class="pedt-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:700;">
        </div>

        <div>
          <label class="pedt-label">Category <span style="color:#e11d48;">*</span></label>
          <div class="pedt-select" data-pedt-select>
            <input type="hidden" name="category_id" value="<?= $selCatId ?>">
            <button type="button" class="pedt-select-btn" aria-expanded="false">
              <span data-pedt-label><?= e($selCatLabel) ?></span>
              <i data-lucide="chevron-down" style="width:15px;height:15px;color:#64748b;"></i>
            </button>
            <div class="pedt-select-menu">
              <?php foreach ($categories as $category): ?>
                <button type="button" class="pedt-select-opt <?= $selCatId === (int)$category['id'] ? 'is-selected' : '' ?>"
                        data-value="<?= (int)$category['id'] ?>" data-label="<?= e($category['name']) ?>">
                  <?= e($category['name']) ?>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div>
          <label class="pedt-label">Brand <span style="color:#e11d48;">*</span></label>
          <div class="pedt-select" data-pedt-select>
            <input type="hidden" name="brand_id" value="<?= $selBrandId ?>">
            <button type="button" class="pedt-select-btn" aria-expanded="false">
              <span data-pedt-label><?= e($selBrandLabel) ?></span>
              <i data-lucide="chevron-down" style="width:15px;height:15px;color:#64748b;"></i>
            </button>
            <div class="pedt-select-menu">
              <?php foreach ($brands as $brand): ?>
                <button type="button" class="pedt-select-opt <?= $selBrandId === (int)$brand['id'] ? 'is-selected' : '' ?>"
                        data-value="<?= (int)$brand['id'] ?>" data-label="<?= e($brand['name']) ?>">
                  <?= e($brand['name']) ?>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="pedt-sec">
      <div class="pedt-grid-3">
        <div>
          <label class="pedt-label">Base Price (₹) <span style="color:#e11d48;">*</span></label>
          <input type="number" name="base_price" id="pedtBasePrice" min="0.01" step="0.01" required
                 value="<?= e((string)$product['base_price']) ?>" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Sale Price (₹)</label>
          <input type="number" name="sale_price" id="pedtSalePrice" min="0.01" step="0.01"
                 value="<?= e((string)($product['sale_price'] ?? '')) ?>" placeholder="Optional" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Discount (%) — Auto Calculated</label>
          <input type="text" id="pedtDiscountDisplay" readonly value="0%" class="pedt-input">
          <div id="pedtDiscountHint" style="font-size:11px;color:#64748b;margin-top:4px;"></div>
        </div>
        <div>
          <label class="pedt-label">Warranty (Months)</label>
          <input type="number" name="warranty_months" min="0" max="120" value="<?= (int)$product['warranty_months'] ?>" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Barcode</label>
          <input name="barcode" maxlength="100" value="<?= e($product['barcode'] ?? '') ?>" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Model Number</label>
          <input name="model_number" maxlength="100" value="<?= e($product['model_number'] ?? '') ?>" class="pedt-input">
        </div>
      </div>
    </section>

    <section class="pedt-sec" style="display:flex;flex-direction:column;gap:16px;">
      <div>
        <label class="pedt-label">Full Description</label>
        <textarea name="description" rows="3" class="pedt-textarea"><?= e($product['description'] ?? '') ?></textarea>
      </div>
      <div>
        <label class="pedt-label">Specifications (JSON)</label>
        <textarea name="specifications" rows="3" class="pedt-textarea" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;background:#f8fafc;"><?= e($product['specifications'] ?? '') ?></textarea>
      </div>

      <div class="pedt-dropzone" id="pedtDropzone">
        <div class="pedt-thumb-box">
          <?php if ($product['thumbnail']): ?>
            <img id="pedtThumbPreview" src="<?= asset($product['thumbnail']) ?>" alt="Thumbnail" style="width:100%;height:100%;object-fit:cover;">
            <i data-lucide="image-plus" id="pedtThumbPlaceholder" style="display:none;width:24px;height:24px;color:#94a3b8;"></i>
          <?php else: ?>
            <img id="pedtThumbPreview" src="" alt="Thumbnail" style="display:none;width:100%;height:100%;object-fit:cover;">
            <i data-lucide="image-plus" id="pedtThumbPlaceholder" style="width:24px;height:24px;color:#94a3b8;"></i>
          <?php endif; ?>
        </div>
        <div style="flex:1;min-width:190px;">
          <div id="pedtFileTitle" style="font-size:13px;font-weight:700;color:#0f172a;">Drop new thumbnail here or click to replace</div>
          <div id="pedtFileMeta" style="font-size:12px;color:#64748b;margin-top:2px;">JPG, PNG, or WebP · Maximum 5 MB</div>
        </div>
        <span class="pedt-upload-pill">
          <i data-lucide="upload" style="width:14px;height:14px;color:#4f46e5;"></i>
          Change Image
        </span>
        <input type="file" name="image" id="pedtFileInput" accept="image/jpeg,image/png,image/webp" style="display:none;">
      </div>

      <div class="pedt-grid-3">
        <label class="pedt-toggle-card tone-emerald <?= $product['is_active'] ? 'is-checked' : '' ?>" data-pedt-toggle>
          <input type="checkbox" name="is_active" value="1" <?= $product['is_active'] ? 'checked' : '' ?> class="pedt-toggle-input">
          <div class="pedt-toggle-meta">
            <span class="pedt-toggle-icon" style="background:#d1fae5;color:#047857;">
              <i data-lucide="store" style="width:18px;height:18px;"></i>
            </span>
            <div>
              <div style="font-size:13px;font-weight:800;color:#0f172a;">Active in store</div>
              <div style="font-size:11px;color:#64748b;">Visible to shoppers</div>
            </div>
          </div>
          <span class="pedt-pill-switch"></span>
        </label>

        <label class="pedt-toggle-card tone-amber <?= $product['is_featured'] ? 'is-checked' : '' ?>" data-pedt-toggle>
          <input type="checkbox" name="is_featured" value="1" <?= $product['is_featured'] ? 'checked' : '' ?> class="pedt-toggle-input">
          <div class="pedt-toggle-meta">
            <span class="pedt-toggle-icon" style="background:#fef3c7;color:#b45309;">
              <i data-lucide="star" style="width:18px;height:18px;"></i>
            </span>
            <div>
              <div style="font-size:13px;font-weight:800;color:#0f172a;">Featured product</div>
              <div style="font-size:11px;color:#64748b;">Homepage spotlight</div>
            </div>
          </div>
          <span class="pedt-pill-switch"></span>
        </label>

        <label class="pedt-toggle-card tone-indigo <?= $product['has_variants'] ? 'is-checked' : '' ?>" data-pedt-toggle>
          <input type="checkbox" name="has_variants" value="1" <?= $product['has_variants'] ? 'checked' : '' ?> class="pedt-toggle-input">
          <div class="pedt-toggle-meta">
            <span class="pedt-toggle-icon" style="background:#e0e7ff;color:#4338ca;">
              <i data-lucide="layers" style="width:18px;height:18px;"></i>
            </span>
            <div>
              <div style="font-size:13px;font-weight:800;color:#0f172a;">Has variants</div>
              <div style="font-size:11px;color:#64748b;">RAM, storage &amp; colors</div>
            </div>
          </div>
          <span class="pedt-pill-switch"></span>
        </label>
      </div>
    </section>

    <div style="padding:16px 24px;background:#fafafa;display:flex;justify-content:space-between;align-items:center;">
      <a href="<?= url('/admin/products.php') ?>" class="pedt-btn-secondary">Cancel</a>
      <button type="submit" class="pedt-btn-primary">
        <i data-lucide="save" style="width:15px;height:15px;"></i>
        Save Changes
      </button>
    </div>
  </form>

  <!-- Product Variants Section -->
  <section class="pedt-card" style="padding:24px;">
    <div style="margin-bottom:16px;">
      <h2 style="margin:0;font-size:16px;font-weight:800;color:#0f172a;">Product Variants</h2>
      <p style="margin:4px 0 0;font-size:12px;color:#64748b;">Manage SKU variations (RAM, Storage, Color). Adjust stock quantities in Inventory.</p>
    </div>

    <?php if (!empty($variants)): ?>
      <div style="display:flex;flex-direction:column;gap:12px;margin-bottom:20px;">
        <?php foreach ($variants as $variant): ?>
          <?php
            $vBase = $variant['base_price'] !== null ? (float)$variant['base_price'] : null;
            $vSale = $variant['sale_price'] !== null ? (float)$variant['sale_price'] : null;
            $vDisc = ($vBase && $vSale && $vSale < $vBase) ? round((($vBase - $vSale) / $vBase) * 100, 2) : (float)($variant['discount_percent'] ?? 0);
          ?>
          <form method="POST" action="<?= url('/admin/product-edit.php?id=' . $id) ?>" enctype="multipart/form-data"
                style="display:flex;flex-direction:column;gap:10px;padding:14px;border-radius:12px;border:1px solid #e2e8f0;background:#f8fafc;">
            <?= csrf_field() ?>
            <input type="hidden" name="sub_action" value="update_variant">
            <input type="hidden" name="variant_id" value="<?= (int)$variant['id'] ?>">

            <div style="display:grid;grid-template-columns:1.5fr 1.2fr 1fr 0.8fr 0.7fr;gap:10px;">
              <div>
                <label class="pedt-label">Variant Name</label>
                <input name="variant_name" required maxlength="200" value="<?= e($variant['variant_name']) ?>" class="pedt-input">
              </div>
              <div>
                <label class="pedt-label">SKU</label>
                <input name="sku" required maxlength="100" value="<?= e($variant['sku']) ?>" class="pedt-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">
              </div>
              <div>
                <label class="pedt-label">Model No.</label>
                <input name="model_number" maxlength="100" value="<?= e($variant['model_number'] ?? '') ?>" class="pedt-input">
              </div>
              <div>
                <label class="pedt-label">Warranty (Mo)</label>
                <input name="warranty_months" type="number" min="0" max="120" value="<?= (int)($variant['warranty_months'] ?? $product['warranty_months']) ?>" class="pedt-input">
              </div>
              <div>
                <label class="pedt-label">Stock</label>
                <input readonly value="<?= (int)$variant['stock'] ?>" class="pedt-input">
              </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr 0.9fr 1.2fr auto;gap:10px;align-items:end;">
              <div>
                <label class="pedt-label">Base Price (₹)</label>
                <input name="base_price" type="number" min="0" step="0.01" value="<?= $vBase !== null ? e((string)$vBase) : '' ?>" placeholder="0.00" class="pedt-input">
              </div>
              <div>
                <label class="pedt-label">Sale Price (₹)</label>
                <input name="sale_price" type="number" min="0" step="0.01" value="<?= $vSale !== null ? e((string)$vSale) : '' ?>" placeholder="Optional" class="pedt-input">
              </div>
              <div>
                <label class="pedt-label">Discount</label>
                <input readonly value="<?= $vDisc > 0 ? $vDisc . '% OFF' : '0%' ?>" class="pedt-input">
              </div>
              <div>
                <label class="pedt-label">Variant Image</label>
                <div style="display:flex;align-items:center;gap:8px;">
                  <?php if (!empty($variant['image'])): ?>
                    <img src="<?= asset($variant['image']) ?>" alt="" style="width:36px;height:36px;border-radius:8px;object-fit:cover;border:1px solid #e2e8f0;">
                  <?php endif; ?>
                  <input type="file" name="variant_image" accept="image/jpeg,image/png,image/webp" class="pedt-input" style="padding:5px;font-size:11px;">
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:10px;">
                <label style="display:flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:#334155;">
                  <input type="checkbox" name="is_active" value="1" <?= $variant['is_active'] ? 'checked' : '' ?>> Active
                </label>
                <button type="submit" class="pedt-btn-primary" style="padding:8px 14px;background:#0f172a;">Save</button>
              </div>
            </div>
          </form>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p style="font-size:13px;color:#94a3b8;margin:0 0 18px;">No variants created for this product yet.</p>
    <?php endif; ?>

    <div style="padding-top:18px;border-top:1px solid #f1f5f9;">
      <h3 style="margin:0 0 12px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.06em;color:#64748b;">Add New Variant</h3>
      <form method="POST" action="<?= url('/admin/product-edit.php?id=' . $id) ?>" enctype="multipart/form-data" class="pedt-grid-3">
        <?= csrf_field() ?>
        <input type="hidden" name="sub_action" value="add_variant">

        <div>
          <label class="pedt-label">Variant Name <span style="color:#e11d48;">*</span></label>
          <input name="variant_name" id="pedtNewVarName" required maxlength="200" placeholder="e.g. 256GB Natural Titanium" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">SKU (Auto-Generated)</label>
          <input name="sku" id="pedtNewVarSku" required maxlength="100" placeholder="Auto from variant title" class="pedt-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;text-transform:uppercase;font-weight:700;">
        </div>
        <div>
          <label class="pedt-label">Model No.</label>
          <input name="model_number" maxlength="100" placeholder="Optional" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Base Price (₹)</label>
          <input name="base_price" id="pedtNewVarBase" type="number" min="0" step="0.01" placeholder="0.00" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Sale Price (₹)</label>
          <input name="sale_price" id="pedtNewVarSale" type="number" min="0" step="0.01" placeholder="Optional" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Discount (%) — Auto</label>
          <input type="text" id="pedtNewVarDisc" readonly value="0%" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Warranty (Months)</label>
          <input name="warranty_months" type="number" min="0" max="120" value="<?= (int)$product['warranty_months'] ?>" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Opening Stock</label>
          <input name="initial_stock" type="number" min="0" value="0" class="pedt-input">
        </div>
        <div>
          <label class="pedt-label">Attributes (JSON)</label>
          <input name="attributes" placeholder='{"storage":"256GB"}' class="pedt-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">
        </div>
        <div style="grid-column:1 / -1;">
          <label class="pedt-label">Variant Image (Optional)</label>
          <input type="file" name="variant_image" accept="image/jpeg,image/png,image/webp" class="pedt-input" style="padding:8px;">
        </div>
        <div style="grid-column:1 / -1;">
          <button type="submit" class="pedt-btn-primary">
            <i data-lucide="plus" style="width:14px;height:14px;"></i>
            Add Variant
          </button>
        </div>
      </form>
    </div>
  </section>
</div>

<script>
(function () {
  var selects = document.querySelectorAll('[data-pedt-select]');
  function closeAll(except) {
    selects.forEach(function (el) {
      if (el !== except) {
        el.classList.remove('is-open');
        var b = el.querySelector('.pedt-select-btn');
        if (b) b.setAttribute('aria-expanded', 'false');
      }
    });
  }
  selects.forEach(function (el) {
    var btn = el.querySelector('.pedt-select-btn');
    var input = el.querySelector('input[type="hidden"]');
    var lbl = el.querySelector('[data-pedt-label]');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = !el.classList.contains('is-open');
      closeAll(el);
      el.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    el.querySelectorAll('.pedt-select-opt').forEach(function (opt) {
      opt.addEventListener('click', function () {
        if (input) input.value = opt.getAttribute('data-value') || '';
        if (lbl) lbl.textContent = opt.getAttribute('data-label') || '';
        el.querySelectorAll('.pedt-select-opt').forEach(function (o) {
          o.classList.toggle('is-selected', o === opt);
        });
        closeAll(null);
      });
    });
  });
  document.addEventListener('click', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(null); });

  var baseInput = document.getElementById('pedtBasePrice');
  var saleInput = document.getElementById('pedtSalePrice');
  var discDisplay = document.getElementById('pedtDiscountDisplay');
  var discHint = document.getElementById('pedtDiscountHint');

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

  var dropzone = document.getElementById('pedtDropzone');
  var fileInput = document.getElementById('pedtFileInput');
  var previewImg = document.getElementById('pedtThumbPreview');
  var placeholder = document.getElementById('pedtThumbPlaceholder');
  var fileTitle = document.getElementById('pedtFileTitle');
  var fileMeta = document.getElementById('pedtFileMeta');

  function handleFile(file) {
    if (!file) return;
    var kb = Math.round(file.size / 1024);
    fileTitle.textContent = file.name;
    fileMeta.textContent = (kb >= 1024 ? (kb / 1024).toFixed(2) + ' MB' : kb + ' KB') + ' · Ready to upload';
    var reader = new FileReader();
    reader.onload = function (e) {
      previewImg.src = e.target.result;
      previewImg.style.display = 'block';
      if (placeholder) placeholder.style.display = 'none';
    };
    reader.readAsDataURL(file);
  }
  if (dropzone && fileInput) {
    dropzone.addEventListener('click', function () { fileInput.click(); });
    fileInput.addEventListener('change', function () {
      if (fileInput.files && fileInput.files[0]) handleFile(fileInput.files[0]);
    });
    dropzone.addEventListener('dragover', function (e) { e.preventDefault(); dropzone.classList.add('is-dragover'); });
    dropzone.addEventListener('dragleave', function () { dropzone.classList.remove('is-dragover'); });
    dropzone.addEventListener('drop', function (e) {
      e.preventDefault();
      dropzone.classList.remove('is-dragover');
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
        fileInput.files = e.dataTransfer.files;
        handleFile(e.dataTransfer.files[0]);
      }
    });
  }

  document.querySelectorAll('[data-pedt-toggle]').forEach(function (card) {
    var cb = card.querySelector('input[type="checkbox"]');
    if (!cb) return;
    card.classList.toggle('is-checked', cb.checked);
    cb.addEventListener('change', function () {
      card.classList.toggle('is-checked', cb.checked);
    });
  });

  // Add New Variant: auto-generate SKU from variant title & live discount
  var newVarName = document.getElementById('pedtNewVarName');
  var newVarSku  = document.getElementById('pedtNewVarSku');
  var newVarBase = document.getElementById('pedtNewVarBase');
  var newVarSale = document.getElementById('pedtNewVarSale');
  var newVarDisc = document.getElementById('pedtNewVarDisc');

  if (newVarName && newVarSku) {
    var vChars = 'ABCDEF0123456789';
    var vSuf = '';
    for (var i = 0; i < 4; i++) vSuf += vChars.charAt(Math.floor(Math.random() * vChars.length));
    var vEdited = false;
    var prodSkuPrefix = <?= json_encode(strtoupper(substr((string)$product['sku'], 0, 10))) ?>;
    newVarSku.addEventListener('input', function () { vEdited = true; });
    newVarName.addEventListener('input', function () {
      if (!vEdited) {
        var clean = newVarName.value.toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 14);
        newVarSku.value = (clean ? (prodSkuPrefix + '-' + clean) : prodSkuPrefix) + '-' + vSuf;
      }
    });
  }

  function syncNewVarDisc() {
    if (!newVarBase || !newVarSale || !newVarDisc) return;
    var b = parseFloat(newVarBase.value) || 0;
    var s = parseFloat(newVarSale.value) || 0;
    newVarDisc.value = (b > 0 && s > 0 && s < b) ? (((b - s) / b) * 100).toFixed(2) + '% OFF' : '0%';
  }
  if (newVarBase && newVarSale) {
    newVarBase.addEventListener('input', syncNewVarDisc);
    newVarSale.addEventListener('input', syncNewVarDisc);
  }
})();
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
