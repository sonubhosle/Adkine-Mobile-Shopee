<?php
/**
 * MobileShopFlat — Admin Brands Management
 * Fully featured Brand Management with Logo/Photo Uploads, Real-time Previews, Edit Modal, and Deletion
 */

$pageTitle = 'Brands';
require_once __DIR__ . '/../includes/admin-header.php';

/**
 * Handle brand logo / photo upload.
 */
function handle_brand_logo_upload(array $file, array &$errors): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Logo upload failed with error code ' . $file['error'];
        return null;
    }

    $allowed = [
        'image/jpeg'    => 'jpg',
        'image/jpg'     => 'jpg',
        'image/png'     => 'png',
        'image/webp'    => 'webp',
        'image/gif'     => 'gif',
        'image/svg+xml' => 'svg',
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowed[$mime])) {
        $errors[] = 'Only JPG, PNG, WebP, SVG, and GIF files are allowed for brand logo.';
        return null;
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        $errors[] = 'Brand logo file size must not exceed 5 MB.';
        return null;
    }

    $ext = $allowed[$mime];
    $dir = ROOT_PATH . '/uploads/brands';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $fileName = 'brand_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    $target = $dir . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        $errors[] = 'Failed to save the uploaded brand logo file.';
        return null;
    }

    return $fileName;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $errors = [];

    if ($action === 'store') {
        $name = trim((string)($_POST['name'] ?? ''));
        $slug = trim((string)($_POST['slug'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $errors[] = 'Brand name is required.';
        }

        if ($slug === '' && $name !== '') {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        }

        if ($slug !== '') {
            $baseSlug = $slug;
            $counter = 1;
            while (db_fetch_value("SELECT id FROM brands WHERE slug = ?", [$slug])) {
                $slug = $baseSlug . '-' . $counter;
                $counter++;
            }
        }

        $logoName = null;
        if (isset($_FILES['logo'])) {
            $logoName = handle_brand_logo_upload($_FILES['logo'], $errors);
        }

        if (!empty($errors)) {
            set_flash('error', implode(' ', $errors));
        } else {
            db_insert(
                "INSERT INTO brands (name, slug, logo, is_active) VALUES (?, ?, ?, ?)",
                [$name, $slug, $logoName, $isActive]
            );
            set_flash('success', "Brand '{$name}' added successfully.");
        }
        redirect(url('/admin/brands.php'));

    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $slug = trim((string)($_POST['slug'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $removeLogo = isset($_POST['remove_logo']) && (int)$_POST['remove_logo'] === 1;

        $brand = db_fetch_one("SELECT * FROM brands WHERE id = ?", [$id]);
        if (!$brand) {
            set_flash('error', 'Brand not found.');
            redirect(url('/admin/brands.php'));
        }

        if ($name === '') {
            $errors[] = 'Brand name cannot be empty.';
        }
        if ($slug === '') {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        }

        $exists = db_fetch_value("SELECT id FROM brands WHERE slug = ? AND id != ?", [$slug, $id]);
        if ($exists) {
            $errors[] = "Slug '{$slug}' is already in use by another brand.";
        }

        $newLogoName = null;
        if (isset($_FILES['logo'])) {
            $newLogoName = handle_brand_logo_upload($_FILES['logo'], $errors);
        }

        if (!empty($errors)) {
            set_flash('error', implode(' ', $errors));
        } else {
            $finalLogo = $brand['logo'];

            if ($newLogoName !== null) {
                if (!empty($brand['logo'])) {
                    $oldPath = ROOT_PATH . '/uploads/brands/' . basename($brand['logo']);
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }
                $finalLogo = $newLogoName;
            } elseif ($removeLogo) {
                if (!empty($brand['logo'])) {
                    $oldPath = ROOT_PATH . '/uploads/brands/' . basename($brand['logo']);
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }
                $finalLogo = null;
            }

            db_query(
                "UPDATE brands SET name = ?, slug = ?, logo = ?, is_active = ? WHERE id = ?",
                [$name, $slug, $finalLogo, $isActive, $id]
            );
            set_flash('success', "Brand '{$name}' updated successfully.");
        }
        redirect(url('/admin/brands.php'));

    } elseif ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        $status = (int)($_POST['is_active'] ?? 0);
        if ($id > 0) {
            db_query("UPDATE brands SET is_active = ? WHERE id = ?", [$status, $id]);
            set_flash('success', 'Brand status updated.');
        }
        redirect(url('/admin/brands.php'));

    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $prodCount = (int)db_fetch_value("SELECT COUNT(*) FROM products WHERE brand_id = ?", [$id]);

            if ($prodCount > 0) {
                db_query("UPDATE brands SET is_active = 0 WHERE id = ?", [$id]);
                set_flash('warning', "Cannot permanently delete brand: {$prodCount} assigned product(s) are linked to it. The brand has been deactivated instead.");
            } else {
                $brand = db_fetch_one("SELECT name, logo FROM brands WHERE id = ?", [$id]);
                if ($brand && !empty($brand['logo'])) {
                    $logoFile = ROOT_PATH . '/uploads/brands/' . basename($brand['logo']);
                    if (is_file($logoFile)) {
                        @unlink($logoFile);
                    }
                }
                db_query("DELETE FROM brands WHERE id = ?", [$id]);
                set_flash('success', "Brand '" . ($brand['name'] ?? 'Record') . "' permanently deleted.");
            }
        }
        redirect(url('/admin/brands.php'));
    }
}

// Fetch brands with search and pagination
$search = trim((string)($_GET['search'] ?? ''));
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;

$where = '';
$params = [];
if ($search !== '') {
    $where = "WHERE (b.name LIKE ? OR b.slug LIKE ?)";
    $params = ["%$search%", "%$search%"];
}

$total = (int)(db_fetch_value("SELECT COUNT(*) FROM brands b $where", $params) ?? 0);
$pages = max(1, (int)ceil($total / $limit));

$brands = db_fetch_all(
    "SELECT b.*, COUNT(p.id) AS product_count
     FROM brands b
     LEFT JOIN products p ON p.brand_id = b.id
     $where
     GROUP BY b.id
     ORDER BY b.name ASC
     LIMIT $limit OFFSET $offset",
    $params
);

// Summary KPIs
$kpi_total    = (int)(db_fetch_value("SELECT COUNT(*) FROM brands") ?? 0);
$kpi_active   = (int)(db_fetch_value("SELECT COUNT(*) FROM brands WHERE is_active = 1") ?? 0);
$kpi_inactive = max(0, $kpi_total - $kpi_active);
$kpi_products = (int)(db_fetch_value("SELECT COUNT(*) FROM products WHERE brand_id IS NOT NULL") ?? 0);
?>

<style>
    .brd-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .brd-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
        overflow: hidden;
    }
    .brd-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .brd-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #4f46e5;
        margin-bottom: 4px;
    }
    .brd-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .brd-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .brd-count-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 14px;
        border-radius: 9999px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        font-size: 12px;
        font-weight: 700;
        color: #475569;
    }

    /* KPIs */
    .brd-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 1024px) {
        .brd-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 560px) {
        .brd-kpi-grid { grid-template-columns: 1fr; }
    }
    .brd-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .brd-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .brd-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .brd-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .brd-kpi-hero .brd-kpi-label { color: #94a3b8; }
    .brd-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .brd-kpi-hero .brd-kpi-value { color: #ffffff; }

    /* Form */
    .brd-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .brd-card-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
    }
    .brd-form-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        padding: 20px;
    }
    @media (max-width: 900px) {
        .brd-form-grid { grid-template-columns: 1fr; }
    }
    .brd-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .brd-input {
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
    .brd-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .brd-upload-row {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .brd-preview-box {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
        padding: 4px;
    }
    .brd-upload-btn {
        flex: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 9px 12px;
        border-radius: 11px;
        border: 1px dashed #cbd5e1;
        background: #f8fafc;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: border-color .15s, background .15s;
    }
    .brd-upload-btn:hover { border-color: #4f46e5; background: #eef2ff; }
    .brd-form-foot {
        padding: 14px 20px;
        border-top: 1px solid #f1f5f9;
        background: #fafafa;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .brd-switch-wrap {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 7px 12px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        font-size: 12px;
        font-weight: 700;
        color: #334155;
        cursor: pointer;
    }

    /* Buttons */
    .brd-btn-primary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 9px 18px;
        border-radius: 11px;
        border: none;
        background: #4f46e5;
        color: #ffffff;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
        transition: background .15s;
    }
    .brd-btn-primary:hover { background: #4338ca; }
    .brd-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 13px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
    }
    .brd-btn-secondary:hover { background: #f8fafc; }
    .brd-btn-sm {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 10px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: all .15s;
    }
    .brd-btn-sm:hover { background: #f8fafc; border-color: #cbd5e1; }
    .brd-btn-sm.is-indigo { color: #4338ca; border-color: #c7d2fe; background: #eef2ff; }
    .brd-btn-sm.is-indigo:hover { background: #e0e7ff; }
    .brd-btn-sm.is-amber { color: #b45309; border-color: #fde68a; background: #fffbeb; }
    .brd-btn-sm.is-amber:hover { background: #fef3c7; }
    .brd-btn-sm.is-emerald { color: #047857; border-color: #a7f3d0; background: #ecfdf5; }
    .brd-btn-sm.is-emerald:hover { background: #d1fae5; }
    .brd-btn-sm.is-rose { color: #be123c; border-color: #fecdd3; background: #fff1f2; }
    .brd-btn-sm.is-rose:hover { background: #ffe4e6; }

    /* Table */
    .brd-table-wrap { overflow-x: auto; }
    .brd-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .brd-table th {
        background: #f8fafc;
        padding: 11px 16px;
        text-align: left;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .brd-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .brd-table tbody tr:hover { background: #f8fafc; }
    .brd-table tbody tr:last-child td { border-bottom: none; }

    .brd-logo-cell {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        padding: 4px;
        flex-shrink: 0;
    }
    .brd-slug-pill {
        display: inline-flex;
        padding: 3px 9px;
        border-radius: 7px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 12px;
        color: #475569;
    }
    .brd-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 9999px;
        border: 1px solid;
        font-size: 11px;
        font-weight: 700;
    }
    .brd-dot {
        width: 7px;
        height: 7px;
        border-radius: 9999px;
    }
    .brd-pagination {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 20px;
        border-top: 1px solid #f1f5f9;
        background: #fafafa;
    }
    .brd-page-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 34px;
        height: 34px;
        padding: 0 10px;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
    }
    .brd-page-btn.is-active {
        background: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }

    /* Modal */
    .brd-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 80;
        background: rgba(15, 23, 42, 0.55);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .brd-modal-backdrop.is-open { display: flex; }
    .brd-modal {
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 25px 50px rgba(15, 23, 42, 0.22);
        width: 100%;
        max-width: 520px;
        overflow: hidden;
    }
    .brd-hidden { display: none !important; }
</style>

<div class="brd-wrap">

  <!-- Header -->
  <div class="brd-header">
    <div>
      <div class="brd-eyebrow">
        <i data-lucide="tags" style="width:14px;height:14px;"></i>
        Catalog Setup
      </div>
      <h1 class="brd-title">Brands Management</h1>
      <p class="brd-subtitle">Manage manufacturer identities, brand logos, URL slugs, and storefront visibility.</p>
    </div>
    <span class="brd-count-pill">
      <i data-lucide="tag" style="width:14px;height:14px;color:#4f46e5;"></i>
      <?= number_format($total) ?> matching brands
    </span>
  </div>

  <!-- Summary KPIs -->
  <div class="brd-kpi-grid">
    <div class="brd-card brd-kpi brd-kpi-hero">
      <span class="brd-kpi-icon" style="background:rgba(99,102,241,0.22);color:#a5b4fc;">
        <i data-lucide="tags" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="brd-kpi-label">Total Brands</div>
        <div class="brd-kpi-value"><?= number_format($kpi_total) ?></div>
      </div>
    </div>
    <div class="brd-card brd-kpi">
      <span class="brd-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="check-circle-2" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="brd-kpi-label">Active Brands</div>
        <div class="brd-kpi-value"><?= number_format($kpi_active) ?></div>
      </div>
    </div>
    <div class="brd-card brd-kpi">
      <span class="brd-kpi-icon" style="background:#f8fafc;color:#64748b;">
        <i data-lucide="eye-off" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="brd-kpi-label">Inactive Brands</div>
        <div class="brd-kpi-value"><?= number_format($kpi_inactive) ?></div>
      </div>
    </div>
    <div class="brd-card brd-kpi">
      <span class="brd-kpi-icon" style="background:#eef2ff;color:#4f46e5;">
        <i data-lucide="smartphone" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="brd-kpi-label">Linked Products</div>
        <div class="brd-kpi-value"><?= number_format($kpi_products) ?></div>
      </div>
    </div>
  </div>

  <!-- Add New Brand -->
  <div class="brd-card">
    <div class="brd-card-head">
      <h2 class="brd-card-title">
        <i data-lucide="plus-circle" style="width:16px;height:16px;color:#4f46e5;"></i>
        Add New Brand
      </h2>
      <span style="font-size:12px;color:#64748b;">Supports PNG, JPG, WebP, SVG &amp; GIF up to 5 MB</span>
    </div>

    <form method="POST" action="<?= url('/admin/brands.php') ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="store">

      <div class="brd-form-grid">
        <div>
          <label class="brd-label">Brand Name <span style="color:#e11d48;">*</span></label>
          <input type="text" name="name" id="add_brand_name" required maxlength="150"
                 oninput="autoGenerateSlug(this.value, 'add_brand_slug')"
                 placeholder="e.g. Apple, Samsung, Nothing" class="brd-input">
        </div>

        <div>
          <label class="brd-label">URL Slug <span style="font-weight:500;text-transform:none;color:#94a3b8;">(optional)</span></label>
          <input type="text" name="slug" id="add_brand_slug" maxlength="150"
                 placeholder="auto-generated-slug" class="brd-input"
                 style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">
        </div>

        <div>
          <label class="brd-label">Brand Logo / Photo</label>
          <div class="brd-upload-row">
            <div class="brd-preview-box">
              <i data-lucide="image" id="add_logo_placeholder" style="width:18px;height:18px;color:#94a3b8;"></i>
              <img id="add_logo_preview" src="" alt="Preview" class="brd-hidden" style="width:100%;height:100%;object-fit:contain;">
            </div>
            <label class="brd-upload-btn">
              <i data-lucide="upload" style="width:14px;height:14px;color:#4f46e5;"></i>
              <span id="add_logo_label" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">Choose Logo</span>
              <input type="file" name="logo" id="add_logo_input" accept="image/jpeg,image/png,image/webp,image/svg+xml,image/gif"
                     onchange="previewBrandPhoto(this, 'add_logo_preview', 'add_logo_placeholder', 'add_logo_label')"
                     style="display:none;">
            </label>
          </div>
        </div>
      </div>

      <div class="brd-form-foot">
        <label class="brd-switch-wrap">
          <input type="checkbox" name="is_active" value="1" checked style="width:15px;height:15px;accent-color:#4f46e5;">
          <span>Active in Store Catalog</span>
        </label>
        <button type="submit" class="brd-btn-primary">
          <i data-lucide="plus" style="width:15px;height:15px;"></i>
          Add Brand
        </button>
      </div>
    </form>
  </div>

  <!-- Brand Catalog List -->
  <div class="brd-card">
    <div class="brd-card-head">
      <div>
        <h2 class="brd-card-title">
          <i data-lucide="list" style="width:16px;height:16px;color:#4f46e5;"></i>
          Brand Catalog List
        </h2>
        <p style="margin:2px 0 0;font-size:12px;color:#64748b;">Manufacturer logos, linked product counts, and active status</p>
      </div>
      <form method="GET" action="<?= url('/admin/brands.php') ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <div style="position:relative;min-width:230px;">
          <i data-lucide="search" style="width:15px;height:15px;color:#94a3b8;position:absolute;left:11px;top:50%;transform:translateY(-50%);pointer-events:none;"></i>
          <input name="search" value="<?= e($search) ?>" placeholder="Search by name or slug…" class="brd-input" style="padding-left:34px;">
        </div>
        <button type="submit" class="brd-btn-primary" style="padding:9px 14px;">Search</button>
        <?php if ($search !== ''): ?>
          <a href="<?= url('/admin/brands.php') ?>" class="brd-btn-secondary">Clear</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="brd-table-wrap">
      <table class="brd-table">
        <thead>
          <tr>
            <th>Brand &amp; Logo</th>
            <th>Slug</th>
            <th style="text-align:right;">Products</th>
            <th>Status</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($brands)): ?>
            <tr>
              <td colspan="5" style="padding:44px 16px;text-align:center;color:#94a3b8;">
                No brands found. Try a different search or add a new brand above.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($brands as $brand): ?>
              <?php
                $logoFilename = !empty($brand['logo']) ? basename($brand['logo']) : '';
                $hasLogo = $logoFilename && file_exists(ROOT_PATH . '/uploads/brands/' . $logoFilename);
                $logoUrl = $hasLogo ? url('/uploads/brands/' . $logoFilename) : '';
              ?>
              <tr>
                <td>
                  <div style="display:flex;align-items:center;gap:12px;">
                    <div class="brd-logo-cell">
                      <?php if ($hasLogo): ?>
                        <img src="<?= e($logoUrl) ?>" alt="<?= e($brand['name']) ?>" style="width:100%;height:100%;object-fit:contain;">
                      <?php else: ?>
                        <i data-lucide="tag" style="width:18px;height:18px;color:#94a3b8;"></i>
                      <?php endif; ?>
                    </div>
                    <div>
                      <div style="font-weight:800;color:#0f172a;"><?= e($brand['name']) ?></div>
                      <div style="font-size:11px;color:#94a3b8;">ID #<?= (int)$brand['id'] ?></div>
                    </div>
                  </div>
                </td>
                <td><span class="brd-slug-pill"><?= e($brand['slug']) ?></span></td>
                <td style="text-align:right;font-weight:800;color:#0f172a;font-variant-numeric:tabular-nums;">
                  <?= (int)$brand['product_count'] ?>
                </td>
                <td>
                  <?php if ($brand['is_active']): ?>
                    <span class="brd-status-pill" style="background:#ecfdf5;color:#047857;border-color:#a7f3d0;">
                      <span class="brd-dot" style="background:#10b981;"></span> Active
                    </span>
                  <?php else: ?>
                    <span class="brd-status-pill" style="background:#f8fafc;color:#64748b;border-color:#e2e8f0;">
                      <span class="brd-dot" style="background:#94a3b8;"></span> Inactive
                    </span>
                  <?php endif; ?>
                </td>
                <td style="text-align:right;">
                  <div style="display:inline-flex;align-items:center;gap:6px;">
                    <button type="button"
                            onclick='openEditBrandModal(<?= json_encode($brand, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, <?= json_encode($logoUrl) ?>)'
                            class="brd-btn-sm is-indigo">
                      <i data-lucide="pencil" style="width:12px;height:12px;"></i> Edit
                    </button>

                    <form method="POST" action="<?= url('/admin/brands.php') ?>" style="display:inline-block;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle_status">
                      <input type="hidden" name="id" value="<?= (int)$brand['id'] ?>">
                      <input type="hidden" name="is_active" value="<?= $brand['is_active'] ? '0' : '1' ?>">
                      <?php if ($brand['is_active']): ?>
                        <button type="submit" class="brd-btn-sm is-amber">
                          <i data-lucide="ban" style="width:12px;height:12px;"></i> Deactivate
                        </button>
                      <?php else: ?>
                        <button type="submit" class="brd-btn-sm is-emerald">
                          <i data-lucide="check-circle" style="width:12px;height:12px;"></i> Activate
                        </button>
                      <?php endif; ?>
                    </form>

                    <form method="POST" action="<?= url('/admin/brands.php') ?>" style="display:inline-block;"
                          onsubmit="return confirm('Are you sure you want to delete brand \'<?= e(addslashes($brand['name'])) ?>\'? <?= (int)$brand['product_count'] > 0 ? 'It has ' . (int)$brand['product_count'] . ' products and will be safely deactivated.' : 'This action cannot be undone.' ?>')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$brand['id'] ?>">
                      <button type="submit" class="brd-btn-sm is-rose">
                        <i data-lucide="trash-2" style="width:12px;height:12px;"></i> Delete
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="brd-pagination">
      <span style="font-size:12px;font-weight:600;color:#64748b;">
        Showing <?= count($brands) ?> of <?= number_format($total) ?> brands · Page <?= $page ?> of <?= $pages ?>
      </span>
      <?php if ($pages > 1): ?>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <?php for ($p = 1; $p <= $pages; $p++): ?>
            <a href="<?= url('/admin/brands.php?page=' . $p . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="brd-page-btn <?= $p === $page ? 'is-active' : '' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Edit Brand Modal -->
<div id="editBrandModal" class="brd-modal-backdrop" onclick="if(event.target === this) closeEditBrandModal()">
  <div class="brd-modal">
    <div class="brd-card-head">
      <h3 class="brd-card-title">
        <i data-lucide="pencil" style="width:16px;height:16px;color:#4f46e5;"></i>
        Edit Brand
      </h3>
      <button type="button" onclick="closeEditBrandModal()" class="brd-btn-sm">
        <i data-lucide="x" style="width:14px;height:14px;"></i>
      </button>
    </div>

    <form method="POST" action="<?= url('/admin/brands.php') ?>" enctype="multipart/form-data" style="padding:20px;display:flex;flex-direction:column;gap:14px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" id="edit_brand_id">

      <div style="padding:14px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;">
        <label class="brd-label">Brand Photo / Logo</label>
        <div style="display:flex;align-items:center;gap:14px;">
          <div class="brd-preview-box" style="width:58px;height:58px;background:#ffffff;">
            <img id="edit_logo_preview" src="" alt="Brand Logo" class="brd-hidden" style="width:100%;height:100%;object-fit:contain;">
            <i data-lucide="image" id="edit_logo_placeholder" style="width:22px;height:22px;color:#cbd5e1;"></i>
          </div>
          <div style="flex:1;display:flex;flex-direction:column;gap:8px;">
            <label class="brd-upload-btn" style="flex:none;width:fit-content;">
              <i data-lucide="upload" style="width:14px;height:14px;color:#4f46e5;"></i>
              <span id="edit_logo_label">Change Photo</span>
              <input type="file" name="logo" id="edit_logo_input" accept="image/jpeg,image/png,image/webp,image/svg+xml,image/gif"
                     onchange="previewBrandPhoto(this, 'edit_logo_preview', 'edit_logo_placeholder', 'edit_logo_label')"
                     style="display:none;">
            </label>
            <div id="edit_remove_logo_wrap" class="brd-hidden">
              <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:#be123c;cursor:pointer;">
                <input type="checkbox" name="remove_logo" id="edit_remove_logo" value="1">
                <span>Remove current logo</span>
              </label>
            </div>
          </div>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
        <div>
          <label class="brd-label">Brand Name *</label>
          <input type="text" name="name" id="edit_brand_name" required maxlength="150" class="brd-input">
        </div>
        <div>
          <label class="brd-label">URL Slug *</label>
          <input type="text" name="slug" id="edit_brand_slug" required maxlength="150" class="brd-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">
        </div>
      </div>

      <label class="brd-switch-wrap" style="width:fit-content;">
        <input type="checkbox" name="is_active" id="edit_brand_active" value="1" style="width:15px;height:15px;accent-color:#4f46e5;">
        <span>Active in Store Catalog</span>
      </label>

      <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:12px;border-top:1px solid #f1f5f9;">
        <button type="button" onclick="closeEditBrandModal()" class="brd-btn-secondary">Cancel</button>
        <button type="submit" class="brd-btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function autoGenerateSlug(text, targetInputId) {
    var target = document.getElementById(targetInputId);
    if (!target) return;
    target.value = text.toLowerCase().trim().replace(/[^a-z0-9\s-]/g, '').replace(/[\s-]+/g, '-');
}

function previewBrandPhoto(input, imgElementId, placeholderId, labelId) {
    if (input.files && input.files[0]) {
        var file = input.files[0];
        var reader = new FileReader();
        reader.onload = function(e) {
            var img = document.getElementById(imgElementId);
            var placeholder = document.getElementById(placeholderId);
            var label = document.getElementById(labelId);
            if (img) { img.src = e.target.result; img.classList.remove('brd-hidden'); }
            if (placeholder) { placeholder.classList.add('brd-hidden'); }
            if (label) { label.textContent = file.name; }
        };
        reader.readAsDataURL(file);
    }
}

function openEditBrandModal(brand, logoUrl) {
    document.getElementById('edit_brand_id').value = brand.id;
    document.getElementById('edit_brand_name').value = brand.name || '';
    document.getElementById('edit_brand_slug').value = brand.slug || '';
    document.getElementById('edit_brand_active').checked = parseInt(brand.is_active, 10) === 1;

    var fileInput = document.getElementById('edit_logo_input');
    if (fileInput) fileInput.value = '';
    var fileLabel = document.getElementById('edit_logo_label');
    if (fileLabel) fileLabel.textContent = 'Change Photo';

    var removeCheckbox = document.getElementById('edit_remove_logo');
    if (removeCheckbox) removeCheckbox.checked = false;

    var previewImg = document.getElementById('edit_logo_preview');
    var placeholder = document.getElementById('edit_logo_placeholder');
    var removeWrap = document.getElementById('edit_remove_logo_wrap');

    if (logoUrl && logoUrl.trim() !== '') {
        previewImg.src = logoUrl;
        previewImg.classList.remove('brd-hidden');
        placeholder.classList.add('brd-hidden');
        if (removeWrap) removeWrap.classList.remove('brd-hidden');
    } else {
        previewImg.src = '';
        previewImg.classList.add('brd-hidden');
        placeholder.classList.remove('brd-hidden');
        if (removeWrap) removeWrap.classList.add('brd-hidden');
    }

    document.getElementById('editBrandModal').classList.add('is-open');
    if (window.lucide) lucide.createIcons();
}

function closeEditBrandModal() {
    document.getElementById('editBrandModal').classList.remove('is-open');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeEditBrandModal();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
