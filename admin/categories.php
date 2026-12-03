<?php
/**
 * MobileShopFlat — Admin Categories Management
 */

$pageTitle = 'Categories';
require_once __DIR__ . '/../includes/admin-header.php';

function category_slug(string $value): string
{
    return strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $value), '-'));
}

function store_category_image(array $upload): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) throw new RuntimeException('The category image could not be uploaded.');
    if (($upload['size'] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('Category images must be 5 MB or smaller.');

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($extensions[$mime])) throw new RuntimeException('Use a JPG, PNG, WebP, or GIF image.');

    $directory = __DIR__ . '/../uploads/categories';
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) throw new RuntimeException('The category image folder is not available.');

    $filename = 'cat_' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($upload['tmp_name'], $directory . '/' . $filename)) throw new RuntimeException('The category image could not be saved.');
    return $filename;
}

function remove_category_image(?string $filename): void
{
    if (!$filename) return;
    $path = __DIR__ . '/../uploads/categories/' . basename($filename);
    if (is_file($path)) @unlink($path);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'store' || $action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $slug = trim((string) ($_POST['slug'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? '')) ?: null;
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            if ($name === '') throw new RuntimeException('Category name is required.');

            $slug = $slug === '' ? category_slug($name) : category_slug($slug);
            if ($slug === '') throw new RuntimeException('Enter a valid category name or slug.');

            $duplicate = db_fetch_value('SELECT id FROM categories WHERE slug = ?' . ($action === 'update' ? ' AND id != ?' : ''), $action === 'update' ? [$slug, $id] : [$slug]);
            if ($duplicate) throw new RuntimeException('That category slug is already in use.');

            if ($action === 'store') {
                $image = store_category_image($_FILES['image'] ?? []);
                db_query('INSERT INTO categories (name, slug, description, image, is_active) VALUES (?, ?, ?, ?, ?)', [$name, $slug, $description, $image, $isActive]);
                set_flash('success', 'Category added successfully.');
            } else {
                if ($id <= 0) throw new RuntimeException('Invalid category.');
                $category = db_fetch_one('SELECT image FROM categories WHERE id = ?', [$id]);
                if (!$category) throw new RuntimeException('Category not found.');
                $newImage = store_category_image($_FILES['image'] ?? []);
                $image = $newImage ?? $category['image'];
                db_query('UPDATE categories SET name = ?, slug = ?, description = ?, image = ?, is_active = ? WHERE id = ?', [$name, $slug, $description, $image, $isActive, $id]);
                if ($newImage && $category['image'] !== $newImage) remove_category_image($category['image']);
                set_flash('success', 'Category updated.');
            }
        } elseif ($action === 'deactivate') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Invalid category.');
            db_query('UPDATE categories SET is_active = 0 WHERE id = ?', [$id]);
            set_flash('success', 'Category deactivated.');
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Invalid category.');
            $category = db_fetch_one('SELECT id, name, image FROM categories WHERE id = ?', [$id]);
            if (!$category) throw new RuntimeException('Category not found.');
            $prodCount = (int) (db_fetch_value('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]) ?? 0);
            if ($prodCount > 0) {
                throw new RuntimeException("Cannot delete '{$category['name']}' because {$prodCount} product(s) are assigned to it. Deactivate it or reassign products first.");
            }
            db_query('DELETE FROM categories WHERE id = ?', [$id]);
            remove_category_image($category['image']);
            set_flash('success', "Category '{$category['name']}' deleted.");
        }
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
    }
    redirect(url('/admin/categories.php'));
}

$search = trim((string) ($_GET['search'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;
$where = $search === '' ? '' : 'WHERE c.name LIKE ? OR c.slug LIKE ? OR c.description LIKE ?';
$params = $search === '' ? [] : ["%{$search}%", "%{$search}%", "%{$search}%"];
$total = (int) (db_fetch_value("SELECT COUNT(*) FROM categories c {$where}", $params) ?? 0);
$pages = max(1, (int) ceil($total / $limit));
$categories = db_fetch_all(
    "SELECT c.*, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     {$where}
     GROUP BY c.id
     ORDER BY c.name ASC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

// Summary KPIs
$kpi_total    = (int)(db_fetch_value("SELECT COUNT(*) FROM categories") ?? 0);
$kpi_active   = (int)(db_fetch_value("SELECT COUNT(*) FROM categories WHERE is_active = 1") ?? 0);
$kpi_inactive = max(0, $kpi_total - $kpi_active);
$kpi_products = (int)(db_fetch_value("SELECT COUNT(*) FROM products WHERE category_id IS NOT NULL") ?? 0);
?>

<style>
    .cat-wrap {
        max-width: 1380px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        padding-bottom: 28px;
    }
    .cat-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
        overflow: hidden;
    }
    .cat-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
    }
    .cat-eyebrow {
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
    .cat-title {
        margin: 0;
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.02em;
        line-height: 1.2;
    }
    .cat-subtitle {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .cat-count-pill {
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
    .cat-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }
    @media (max-width: 1024px) {
        .cat-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 560px) {
        .cat-kpi-grid { grid-template-columns: 1fr; }
    }
    .cat-kpi {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .cat-kpi-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border-color: #0f172a;
        color: #ffffff;
    }
    .cat-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .cat-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        margin-bottom: 3px;
    }
    .cat-kpi-hero .cat-kpi-label { color: #94a3b8; }
    .cat-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    .cat-kpi-hero .cat-kpi-value { color: #ffffff; }

    /* Form */
    .cat-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .cat-card-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
    }
    .cat-form-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        padding: 20px;
    }
    @media (max-width: 1024px) {
        .cat-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .cat-form-grid { grid-template-columns: 1fr; }
    }
    .cat-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 6px;
    }
    .cat-input {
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
    .cat-input:focus {
        border-color: #4f46e5;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .cat-upload-row {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .cat-preview-box {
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
    }
    .cat-upload-btn {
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
    }
    .cat-upload-btn:hover { border-color: #4f46e5; background: #eef2ff; }
    .cat-form-foot {
        padding: 14px 20px;
        border-top: 1px solid #f1f5f9;
        background: #fafafa;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .cat-switch-wrap {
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
    .cat-btn-primary {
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
    }
    .cat-btn-primary:hover { background: #4338ca; }
    .cat-btn-secondary {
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
    .cat-btn-secondary:hover { background: #f8fafc; }
    .cat-btn-sm {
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
    }
    .cat-btn-sm.is-indigo { color: #4338ca; border-color: #c7d2fe; background: #eef2ff; }
    .cat-btn-sm.is-indigo:hover { background: #e0e7ff; }
    .cat-btn-sm.is-amber { color: #b45309; border-color: #fde68a; background: #fffbeb; }
    .cat-btn-sm.is-amber:hover { background: #fef3c7; }
    .cat-btn-sm.is-rose { color: #be123c; border-color: #fecdd3; background: #fff1f2; }
    .cat-btn-sm.is-rose:hover { background: #ffe4e6; }

    /* Table */
    .cat-table-wrap { overflow-x: auto; }
    .cat-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .cat-table th {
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
    .cat-table td {
        padding: 13px 16px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        vertical-align: middle;
    }
    .cat-table tbody tr:hover { background: #f8fafc; }
    .cat-table tbody tr:last-child td { border-bottom: none; }

    .cat-img-cell {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
    }
    .cat-slug-pill {
        display: inline-flex;
        padding: 3px 9px;
        border-radius: 7px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 12px;
        color: #475569;
    }
    .cat-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 9999px;
        border: 1px solid;
        font-size: 11px;
        font-weight: 700;
    }
    .cat-dot {
        width: 7px;
        height: 7px;
        border-radius: 9999px;
    }
    .cat-pagination {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 20px;
        border-top: 1px solid #f1f5f9;
        background: #fafafa;
    }
    .cat-page-btn {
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
    .cat-page-btn.is-active {
        background: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }

    /* Modal */
    .cat-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 80;
        background: rgba(15, 23, 42, 0.55);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .cat-modal-backdrop.is-open { display: flex; }
    .cat-modal {
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 25px 50px rgba(15, 23, 42, 0.22);
        width: 100%;
        max-width: 540px;
        overflow: hidden;
    }
    .cat-hidden { display: none !important; }
</style>

<div class="cat-wrap">

  <!-- Header -->
  <div class="cat-header">
    <div>
      <div class="cat-eyebrow">
        <i data-lucide="layers-3" style="width:14px;height:14px;"></i>
        Catalog Setup
      </div>
      <h1 class="cat-title">Categories Management</h1>
      <p class="cat-subtitle">Organize product groupings, descriptions, URL slugs, and category imagery.</p>
    </div>
    <span class="cat-count-pill">
      <i data-lucide="folder" style="width:14px;height:14px;color:#4f46e5;"></i>
      <?= number_format($total) ?> matching categories
    </span>
  </div>

  <!-- Summary KPIs -->
  <div class="cat-kpi-grid">
    <div class="cat-card cat-kpi cat-kpi-hero">
      <span class="cat-kpi-icon" style="background:rgba(99,102,241,0.22);color:#a5b4fc;">
        <i data-lucide="layers-3" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cat-kpi-label">Total Categories</div>
        <div class="cat-kpi-value"><?= number_format($kpi_total) ?></div>
      </div>
    </div>
    <div class="cat-card cat-kpi">
      <span class="cat-kpi-icon" style="background:#ecfdf5;color:#059669;">
        <i data-lucide="check-circle-2" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cat-kpi-label">Active Categories</div>
        <div class="cat-kpi-value"><?= number_format($kpi_active) ?></div>
      </div>
    </div>
    <div class="cat-card cat-kpi">
      <span class="cat-kpi-icon" style="background:#f8fafc;color:#64748b;">
        <i data-lucide="eye-off" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cat-kpi-label">Inactive Categories</div>
        <div class="cat-kpi-value"><?= number_format($kpi_inactive) ?></div>
      </div>
    </div>
    <div class="cat-card cat-kpi">
      <span class="cat-kpi-icon" style="background:#eef2ff;color:#4f46e5;">
        <i data-lucide="package" style="width:20px;height:20px;"></i>
      </span>
      <div>
        <div class="cat-kpi-label">Linked Products</div>
        <div class="cat-kpi-value"><?= number_format($kpi_products) ?></div>
      </div>
    </div>
  </div>

  <!-- Add Category Form -->
  <div class="cat-card">
    <div class="cat-card-head">
      <h2 class="cat-card-title">
        <i data-lucide="folder-plus" style="width:16px;height:16px;color:#4f46e5;"></i>
        Add New Category
      </h2>
      <span style="font-size:12px;color:#64748b;">JPG, PNG, WebP or GIF up to 5 MB</span>
    </div>

    <form method="POST" action="<?= url('/admin/categories.php') ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="store">

      <div class="cat-form-grid">
        <div>
          <label class="cat-label">Category Name <span style="color:#e11d48;">*</span></label>
          <input name="name" required maxlength="150" placeholder="e.g. Smartphones"
                 oninput="catAutoSlug(this.value, 'add_cat_slug')" class="cat-input">
        </div>
        <div>
          <label class="cat-label">URL Slug <span style="font-weight:500;text-transform:none;color:#94a3b8;">(optional)</span></label>
          <input name="slug" id="add_cat_slug" maxlength="150" placeholder="auto-generated"
                 class="cat-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">
        </div>
        <div>
          <label class="cat-label">Description</label>
          <input name="description" maxlength="1000" placeholder="Short category summary…" class="cat-input">
        </div>
        <div>
          <label class="cat-label">Category Image</label>
          <div class="cat-upload-row">
            <div class="cat-preview-box">
              <i data-lucide="image" id="add_cat_placeholder" style="width:18px;height:18px;color:#94a3b8;"></i>
              <img id="add_cat_preview" src="" alt="Preview" class="cat-hidden" style="width:100%;height:100%;object-fit:cover;">
            </div>
            <label class="cat-upload-btn">
              <i data-lucide="upload" style="width:14px;height:14px;color:#4f46e5;"></i>
              <span id="add_cat_label" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">Choose Image</span>
              <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif"
                     onchange="previewCatImage(this, 'add_cat_preview', 'add_cat_placeholder', 'add_cat_label')"
                     style="display:none;">
            </label>
          </div>
        </div>
      </div>

      <div class="cat-form-foot">
        <label class="cat-switch-wrap">
          <input type="checkbox" name="is_active" value="1" checked style="width:15px;height:15px;accent-color:#4f46e5;">
          <span>Active in Storefront</span>
        </label>
        <button type="submit" class="cat-btn-primary">
          <i data-lucide="plus" style="width:15px;height:15px;"></i>
          Add Category
        </button>
      </div>
    </form>
  </div>

  <!-- Category List -->
  <div class="cat-card">
    <div class="cat-card-head">
      <div>
        <h2 class="cat-card-title">
          <i data-lucide="list" style="width:16px;height:16px;color:#4f46e5;"></i>
          Category Catalog
        </h2>
        <p style="margin:2px 0 0;font-size:12px;color:#64748b;">Update category details, imagery, and availability</p>
      </div>
      <form method="GET" action="<?= url('/admin/categories.php') ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <div style="position:relative;min-width:230px;">
          <i data-lucide="search" style="width:15px;height:15px;color:#94a3b8;position:absolute;left:11px;top:50%;transform:translateY(-50%);pointer-events:none;"></i>
          <input name="search" value="<?= e($search) ?>" placeholder="Search categories…" class="cat-input" style="padding-left:34px;">
        </div>
        <button type="submit" class="cat-btn-primary" style="padding:9px 14px;">Search</button>
        <?php if ($search !== ''): ?>
          <a href="<?= url('/admin/categories.php') ?>" class="cat-btn-secondary">Clear</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="cat-table-wrap">
      <table class="cat-table">
        <thead>
          <tr>
            <th>Category &amp; Image</th>
            <th>Slug</th>
            <th style="text-align:right;">Products</th>
            <th>Status</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($categories)): ?>
            <tr>
              <td colspan="5" style="padding:44px 16px;text-align:center;color:#94a3b8;">
                No categories found.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($categories as $category): ?>
              <?php
                $imgFile = !empty($category['image']) ? basename($category['image']) : '';
                $hasImg  = $imgFile && is_file(__DIR__ . '/../uploads/categories/' . $imgFile);
                $imgUrl  = $hasImg ? url('/uploads/categories/' . rawurlencode($imgFile)) : '';
              ?>
              <tr>
                <td>
                  <div style="display:flex;align-items:center;gap:12px;">
                    <div class="cat-img-cell">
                      <?php if ($hasImg): ?>
                        <img src="<?= e($imgUrl) ?>" alt="<?= e($category['name']) ?>" style="width:100%;height:100%;object-fit:cover;">
                      <?php else: ?>
                        <i data-lucide="folder" style="width:18px;height:18px;color:#94a3b8;"></i>
                      <?php endif; ?>
                    </div>
                    <div style="min-width:0;">
                      <div style="font-weight:800;color:#0f172a;"><?= e($category['name']) ?></div>
                      <?php if (!empty($category['description'])): ?>
                        <div style="font-size:12px;color:#64748b;max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                          <?= e($category['description']) ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  </div>
                </td>
                <td><span class="cat-slug-pill"><?= e($category['slug']) ?></span></td>
                <td style="text-align:right;font-weight:800;color:#0f172a;font-variant-numeric:tabular-nums;">
                  <?= (int)$category['product_count'] ?>
                </td>
                <td>
                  <?php if ($category['is_active']): ?>
                    <span class="cat-status-pill" style="background:#ecfdf5;color:#047857;border-color:#a7f3d0;">
                      <span class="cat-dot" style="background:#10b981;"></span> Active
                    </span>
                  <?php else: ?>
                    <span class="cat-status-pill" style="background:#f8fafc;color:#64748b;border-color:#e2e8f0;">
                      <span class="cat-dot" style="background:#94a3b8;"></span> Inactive
                    </span>
                  <?php endif; ?>
                </td>
                <td style="text-align:right;">
                  <div style="display:inline-flex;align-items:center;gap:6px;">
                    <button type="button"
                            onclick='openEditCatModal(<?= json_encode($category, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, <?= json_encode($imgUrl) ?>)'
                            class="cat-btn-sm is-indigo">
                      <i data-lucide="pencil" style="width:12px;height:12px;"></i> Edit
                    </button>

                    <?php if ($category['is_active']): ?>
                      <form method="POST" action="<?= url('/admin/categories.php') ?>" style="display:inline-block;"
                            onsubmit="return confirm('Deactivate this category?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="deactivate">
                        <input type="hidden" name="id" value="<?= (int)$category['id'] ?>">
                        <button type="submit" class="cat-btn-sm is-amber">
                          <i data-lucide="ban" style="width:12px;height:12px;"></i> Deactivate
                        </button>
                      </form>
                    <?php endif; ?>

                    <form method="POST" action="<?= url('/admin/categories.php') ?>" style="display:inline-block;"
                          onsubmit="return confirm('Permanently delete category <?= e(addslashes($category['name'])) ?>?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$category['id'] ?>">
                      <button type="submit" class="cat-btn-sm is-rose">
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

    <div class="cat-pagination">
      <span style="font-size:12px;font-weight:600;color:#64748b;">
        Showing <?= count($categories) ?> of <?= number_format($total) ?> categories · Page <?= $page ?> of <?= $pages ?>
      </span>
      <?php if ($pages > 1): ?>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <?php for ($p = 1; $p <= $pages; $p++): ?>
            <a href="<?= url('/admin/categories.php?page=' . $p . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="cat-page-btn <?= $p === $page ? 'is-active' : '' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Edit Category Modal -->
<div id="editCatModal" class="cat-modal-backdrop" onclick="if(event.target === this) closeEditCatModal()">
  <div class="cat-modal">
    <div class="cat-card-head">
      <h3 class="cat-card-title">
        <i data-lucide="pencil" style="width:16px;height:16px;color:#4f46e5;"></i>
        Edit Category
      </h3>
      <button type="button" onclick="closeEditCatModal()" class="cat-btn-sm">
        <i data-lucide="x" style="width:14px;height:14px;"></i>
      </button>
    </div>

    <form method="POST" action="<?= url('/admin/categories.php') ?>" enctype="multipart/form-data" style="padding:20px;display:flex;flex-direction:column;gap:14px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" id="edit_cat_id">

      <div style="padding:14px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;display:flex;align-items:center;gap:14px;">
        <div class="cat-preview-box" style="width:56px;height:56px;background:#ffffff;">
          <img id="edit_cat_preview" src="" alt="Category Image" class="cat-hidden" style="width:100%;height:100%;object-fit:cover;">
          <i data-lucide="image" id="edit_cat_placeholder" style="width:22px;height:22px;color:#cbd5e1;"></i>
        </div>
        <label class="cat-upload-btn" style="flex:none;">
          <i data-lucide="upload" style="width:14px;height:14px;color:#4f46e5;"></i>
          <span id="edit_cat_label">Change Image</span>
          <input type="file" name="image" id="edit_cat_input" accept="image/jpeg,image/png,image/webp,image/gif"
                 onchange="previewCatImage(this, 'edit_cat_preview', 'edit_cat_placeholder', 'edit_cat_label')"
                 style="display:none;">
        </label>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
        <div>
          <label class="cat-label">Category Name *</label>
          <input type="text" name="name" id="edit_cat_name" required maxlength="150" class="cat-input">
        </div>
        <div>
          <label class="cat-label">URL Slug *</label>
          <input type="text" name="slug" id="edit_cat_slug" required maxlength="150" class="cat-input" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">
        </div>
      </div>

      <div>
        <label class="cat-label">Description</label>
        <input type="text" name="description" id="edit_cat_desc" maxlength="1000" placeholder="Optional details" class="cat-input">
      </div>

      <label class="cat-switch-wrap" style="width:fit-content;">
        <input type="checkbox" name="is_active" id="edit_cat_active" value="1" style="width:15px;height:15px;accent-color:#4f46e5;">
        <span>Active in Storefront</span>
      </label>

      <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:12px;border-top:1px solid #f1f5f9;">
        <button type="button" onclick="closeEditCatModal()" class="cat-btn-secondary">Cancel</button>
        <button type="submit" class="cat-btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function catAutoSlug(text, targetId) {
    var el = document.getElementById(targetId);
    if (!el) return;
    el.value = text.toLowerCase().trim().replace(/[^a-z0-9\s-]/g, '').replace(/[\s-]+/g, '-');
}

function previewCatImage(input, imgId, placeholderId, labelId) {
    if (input.files && input.files[0]) {
        var file = input.files[0];
        var reader = new FileReader();
        reader.onload = function(e) {
            var img = document.getElementById(imgId);
            var ph = document.getElementById(placeholderId);
            var lbl = document.getElementById(labelId);
            if (img) { img.src = e.target.result; img.classList.remove('cat-hidden'); }
            if (ph) { ph.classList.add('cat-hidden'); }
            if (lbl) { lbl.textContent = file.name; }
        };
        reader.readAsDataURL(file);
    }
}

function openEditCatModal(cat, imgUrl) {
    document.getElementById('edit_cat_id').value = cat.id;
    document.getElementById('edit_cat_name').value = cat.name || '';
    document.getElementById('edit_cat_slug').value = cat.slug || '';
    document.getElementById('edit_cat_desc').value = cat.description || '';
    document.getElementById('edit_cat_active').checked = parseInt(cat.is_active, 10) === 1;

    var fileInput = document.getElementById('edit_cat_input');
    if (fileInput) fileInput.value = '';
    var fileLabel = document.getElementById('edit_cat_label');
    if (fileLabel) fileLabel.textContent = 'Change Image';

    var img = document.getElementById('edit_cat_preview');
    var ph  = document.getElementById('edit_cat_placeholder');
    if (imgUrl && imgUrl.trim() !== '') {
        img.src = imgUrl;
        img.classList.remove('cat-hidden');
        ph.classList.add('cat-hidden');
    } else {
        img.src = '';
        img.classList.add('cat-hidden');
        ph.classList.remove('cat-hidden');
    }

    document.getElementById('editCatModal').classList.add('is-open');
    if (window.lucide) lucide.createIcons();
}

function closeEditCatModal() {
    document.getElementById('editCatModal').classList.remove('is-open');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeEditCatModal();
});
</script>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
