<?php
// ============================================================
//  shop.php — MediShop Product Listing Page
//  Features: Category filter, Search, Price range,
//            Prescription filter, Sort, Pagination
// ============================================================
$pageTitle = 'Shop';
require_once 'includes/db.php';
require_once 'includes/functions.php';

// ── Read & Sanitize GET params ───────────────────────────────
$search    = trim($_GET['q']   ?? '');
$catSlug   = trim($_GET['cat'] ?? '');
$sort      = trim($_GET['sort'] ?? 'latest');
$rxFilter  = trim($_GET['rx']  ?? '');          // 'yes' | 'no' | ''
$minPrice  = (float)($_GET['min'] ?? 0);
$maxPrice  = (float)($_GET['max'] ?? 9999);
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 12;
$offset    = ($page - 1) * $perPage;

// Escape for SQL
$searchEsc  = $conn->real_escape_string($search);
$catSlugEsc = $conn->real_escape_string($catSlug);

// ── Build WHERE clause ───────────────────────────────────────
$where = ["p.status = 1"];

if ($searchEsc !== '') {
    $where[] = "(p.name LIKE '%{$searchEsc}%' OR p.brand LIKE '%{$searchEsc}%' OR p.description LIKE '%{$searchEsc}%')";
}
if ($catSlugEsc !== '') {
    $where[] = "c.slug = '{$catSlugEsc}'";
}
if ($rxFilter === 'yes') {
    $where[] = "p.requires_prescription = 1";
} elseif ($rxFilter === 'no') {
    $where[] = "p.requires_prescription = 0";
}
if ($minPrice > 0) {
    $where[] = "COALESCE(p.discount_price, p.price) >= {$minPrice}";
}
if ($maxPrice < 9999) {
    $where[] = "COALESCE(p.discount_price, p.price) <= {$maxPrice}";
}

$whereSQL = implode(' AND ', $where);

// ── Sort ─────────────────────────────────────────────────────
$sortSQL = match($sort) {
    'price_low'  => 'COALESCE(p.discount_price, p.price) ASC',
    'price_high' => 'COALESCE(p.discount_price, p.price) DESC',
    'name_az'    => 'p.name ASC',
    'name_za'    => 'p.name DESC',
    'discount'   => '(p.price - COALESCE(p.discount_price, p.price)) DESC',
    default      => 'p.created_at DESC',   // 'latest'
};

// ── Count total results ──────────────────────────────────────
$countRes   = $conn->query(
    "SELECT COUNT(*) as total
     FROM products p
     JOIN categories c ON c.id = p.category_id
     WHERE {$whereSQL}"
);
$totalRows  = (int)($countRes->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, ceil($totalRows / $perPage));
$page       = min($page, $totalPages);   // clamp

// ── Fetch products ───────────────────────────────────────────
$products = [];
$prodRes  = $conn->query(
    "SELECT p.*, c.name AS cat_name, c.slug AS cat_slug
     FROM products p
     JOIN categories c ON c.id = p.category_id
     WHERE {$whereSQL}
     ORDER BY {$sortSQL}
     LIMIT {$perPage} OFFSET {$offset}"
);
if ($prodRes) {
    $products = $prodRes->fetch_all(MYSQLI_ASSOC);
}

// ── All categories for sidebar ───────────────────────────────
$categories = getCategories();

// Active category name for breadcrumb
$activeCatName = '';
if ($catSlug) {
    foreach ($categories as $c) {
        if ($c['slug'] === $catSlug) { $activeCatName = $c['name']; break; }
    }
}

// ── Category product counts ──────────────────────────────────
$catCounts = [];
$ccRes = $conn->query(
    "SELECT c.slug, COUNT(p.id) as cnt
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id AND p.status = 1
     WHERE c.status = 1
     GROUP BY c.id"
);
if ($ccRes) {
    while ($row = $ccRes->fetch_assoc()) {
        $catCounts[$row['slug']] = $row['cnt'];
    }
}

// ── Price range bounds ───────────────────────────────────────
$priceRes  = $conn->query("SELECT MIN(COALESCE(discount_price,price)) as mn, MAX(COALESCE(discount_price,price)) as mx FROM products WHERE status=1");
$priceRow  = $priceRes ? $priceRes->fetch_assoc() : ['mn'=>0,'mx'=>9999];
$globalMin = (float)($priceRow['mn'] ?? 0);
$globalMax = (float)($priceRow['mx'] ?? 9999);

// Helper to build query string keeping current filters
function shopUrl(array $overrides = []): string {
    $params = array_filter([
        'q'    => $_GET['q']   ?? '',
        'cat'  => $_GET['cat'] ?? '',
        'sort' => $_GET['sort'] ?? '',
        'rx'   => $_GET['rx']  ?? '',
        'min'  => $_GET['min'] ?? '',
        'max'  => $_GET['max'] ?? '',
        'page' => $_GET['page'] ?? '',
    ]);
    $params = array_merge($params, $overrides);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== '0' && !($v === 'latest' || $v === '1'));
    return 'shop.php' . ($params ? '?' . http_build_query($params) : '');
}

require_once 'includes/header.php';
?>

<!-- ══════════════════════════════════════════════════════════
     BREADCRUMB
══════════════════════════════════════════════════════════ -->
<div class="breadcrumb-bar">
  <div class="container breadcrumb-inner">
    <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="shop.php">Shop</a>
    <?php if ($activeCatName): ?>
      <i class="fa-solid fa-chevron-right"></i>
      <span><?= htmlspecialchars($activeCatName) ?></span>
    <?php endif; ?>
    <?php if ($search): ?>
      <i class="fa-solid fa-chevron-right"></i>
      <span>Search: "<?= htmlspecialchars($search) ?>"</span>
    <?php endif; ?>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     SHOP LAYOUT
══════════════════════════════════════════════════════════ -->
<div class="container shop-layout">

  <!-- ── SIDEBAR ─────────────────────────────────────────── -->
  <aside class="shop-sidebar" id="shopSidebar">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <div class="sidebar-panel" id="sidebarPanel">

      <!-- Header (mobile only) -->
      <div class="sidebar-mob-header">
        <span><i class="fa-solid fa-sliders"></i> Filters</span>
        <button class="sidebar-close" id="sidebarClose"><i class="fa-solid fa-xmark"></i></button>
      </div>

      <!-- ── Filter form ── -->
      <form method="GET" action="shop.php" id="filterForm">
        <!-- Keep search & sort values -->
        <?php if ($search): ?><input type="hidden" name="q" value="<?= htmlspecialchars($search) ?>"/><?php endif; ?>
        <?php if ($sort && $sort !== 'latest'): ?><input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>"/><?php endif; ?>

        <!-- Categories -->
        <div class="sidebar-widget">
          <h4 class="sidebar-widget__title">
            <i class="fa-solid fa-table-cells"></i> Categories
          </h4>
          <ul class="cat-filter-list">
            <li>
              <a href="shop.php<?= $search ? '?q='.urlencode($search) : '' ?>"
                 class="cat-filter-item <?= !$catSlug ? 'active' : '' ?>">
                <span>All Categories</span>
                <span class="cat-count"><?= $totalRows ?></span>
              </a>
            </li>
            <?php foreach ($categories as $cat): ?>
              <?php
                $cnt  = $catCounts[$cat['slug']] ?? 0;
                $href = shopUrl(['cat' => $cat['slug'], 'page' => '']);
              ?>
              <li>
                <a href="<?= htmlspecialchars($href) ?>"
                   class="cat-filter-item <?= $catSlug === $cat['slug'] ? 'active' : '' ?>">
                  <span><i class="fa-solid <?= htmlspecialchars($cat['icon']) ?>"></i> <?= htmlspecialchars($cat['name']) ?></span>
                  <span class="cat-count"><?= $cnt ?></span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>

        <!-- Price Range -->
        <div class="sidebar-widget">
          <h4 class="sidebar-widget__title"><i class="fa-solid fa-tag"></i> Price Range</h4>
          <div class="price-range">
            <div class="price-range__inputs">
              <div class="price-input-wrap">
                <span><?= CURRENCY ?></span>
                <input type="number" name="min" id="priceMin"
                       value="<?= $minPrice > 0 ? $minPrice : '' ?>"
                       placeholder="<?= (int)$globalMin ?>"
                       min="0" step="1"/>
              </div>
              <span class="price-range__sep">—</span>
              <div class="price-input-wrap">
                <span><?= CURRENCY ?></span>
                <input type="number" name="max" id="priceMax"
                       value="<?= $maxPrice < 9999 ? $maxPrice : '' ?>"
                       placeholder="<?= (int)$globalMax ?>"
                       min="0" step="1"/>
              </div>
            </div>
            <button type="submit" name="cat" value="<?= htmlspecialchars($catSlug) ?>"
                    class="btn btn--primary btn--sm btn--full" style="margin-top:10px">
              Apply Price
            </button>
          </div>
        </div>

        <!-- Prescription Filter -->
        <div class="sidebar-widget">
          <h4 class="sidebar-widget__title"><i class="fa-solid fa-file-prescription"></i> Prescription</h4>
          <div class="radio-list">
            <label class="radio-item <?= $rxFilter === '' ? 'active' : '' ?>">
              <input type="radio" name="rx" value="" <?= $rxFilter === '' ? 'checked' : '' ?> onchange="this.form.submit()"/>
              All Medicines
            </label>
            <label class="radio-item <?= $rxFilter === 'no' ? 'active' : '' ?>">
              <input type="radio" name="rx" value="no" <?= $rxFilter === 'no' ? 'checked' : '' ?> onchange="this.form.submit()"/>
              <i class="fa-solid fa-circle-check" style="color:var(--green)"></i> No Prescription Needed
            </label>
            <label class="radio-item <?= $rxFilter === 'yes' ? 'active' : '' ?>">
              <input type="radio" name="rx" value="yes" <?= $rxFilter === 'yes' ? 'checked' : '' ?> onchange="this.form.submit()"/>
              <i class="fa-solid fa-file-prescription" style="color:var(--accent)"></i> Prescription Required
            </label>
          </div>
        </div>

      </form><!-- /filterForm -->

      <!-- Clear All Filters -->
      <?php if ($search || $catSlug || $rxFilter || $minPrice > 0 || $maxPrice < 9999): ?>
        <div class="sidebar-widget">
          <a href="shop.php" class="btn btn--outline btn--sm btn--full">
            <i class="fa-solid fa-rotate-left"></i> Clear All Filters
          </a>
        </div>
      <?php endif; ?>

    </div><!-- /sidebar-panel -->
  </aside>

  <!-- ── MAIN CONTENT ────────────────────────────────────── -->
  <div class="shop-main">

    <!-- Top bar: results + sort -->
    <div class="shop-topbar">
      <div class="shop-topbar__left">
        <!-- Mobile filter toggle -->
        <button class="btn btn--outline btn--sm filter-toggle-btn" id="filterToggleBtn">
          <i class="fa-solid fa-sliders"></i> Filters
        </button>

        <p class="results-count">
          <?php if ($totalRows > 0): ?>
            Showing <strong><?= ($offset + 1) ?>–<?= min($offset + $perPage, $totalRows) ?></strong>
            of <strong><?= $totalRows ?></strong> products
            <?php if ($activeCatName): ?>in <strong><?= htmlspecialchars($activeCatName) ?></strong><?php endif; ?>
            <?php if ($search): ?>for "<strong><?= htmlspecialchars($search) ?></strong>"<?php endif; ?>
          <?php else: ?>
            <strong>0</strong> products found
          <?php endif; ?>
        </p>
      </div>

      <div class="shop-topbar__right">
        <!-- Sort -->
        <form method="GET" action="shop.php" id="sortForm">
          <?php if ($search):  ?><input type="hidden" name="q"   value="<?= htmlspecialchars($search) ?>"/><?php endif; ?>
          <?php if ($catSlug): ?><input type="hidden" name="cat" value="<?= htmlspecialchars($catSlug) ?>"/><?php endif; ?>
          <?php if ($rxFilter):?><input type="hidden" name="rx"  value="<?= htmlspecialchars($rxFilter) ?>"/><?php endif; ?>
          <?php if ($minPrice):?><input type="hidden" name="min" value="<?= $minPrice ?>"/><?php endif; ?>
          <?php if ($maxPrice < 9999):?><input type="hidden" name="max" value="<?= $maxPrice ?>"/><?php endif; ?>
          <select name="sort" class="sort-select" onchange="this.form.submit()" aria-label="Sort by">
            <option value="latest"     <?= $sort==='latest'     ?'selected':'' ?>>Latest</option>
            <option value="price_low"  <?= $sort==='price_low'  ?'selected':'' ?>>Price: Low to High</option>
            <option value="price_high" <?= $sort==='price_high' ?'selected':'' ?>>Price: High to Low</option>
            <option value="name_az"    <?= $sort==='name_az'    ?'selected':'' ?>>Name: A → Z</option>
            <option value="name_za"    <?= $sort==='name_za'    ?'selected':'' ?>>Name: Z → A</option>
            <option value="discount"   <?= $sort==='discount'   ?'selected':'' ?>>Best Discount</option>
          </select>
        </form>

        <!-- Grid / List view toggle -->
        <div class="view-toggle">
          <button class="view-btn active" id="gridViewBtn" title="Grid view">
            <i class="fa-solid fa-grip"></i>
          </button>
          <button class="view-btn" id="listViewBtn" title="List view">
            <i class="fa-solid fa-list"></i>
          </button>
        </div>
      </div>
    </div><!-- /shop-topbar -->

    <!-- Active filters pills -->
    <?php $hasFilters = $search || $catSlug || $rxFilter || $minPrice > 0 || $maxPrice < 9999; ?>
    <?php if ($hasFilters): ?>
    <div class="active-filters">
      <span class="active-filters__label">Active:</span>
      <?php if ($catSlug && $activeCatName): ?>
        <a href="<?= shopUrl(['cat'=>'','page'=>'']) ?>" class="filter-pill">
          <?= htmlspecialchars($activeCatName) ?> <i class="fa-solid fa-xmark"></i>
        </a>
      <?php endif; ?>
      <?php if ($search): ?>
        <a href="<?= shopUrl(['q'=>'','page'=>'']) ?>" class="filter-pill">
          "<?= htmlspecialchars($search) ?>" <i class="fa-solid fa-xmark"></i>
        </a>
      <?php endif; ?>
      <?php if ($rxFilter): ?>
        <a href="<?= shopUrl(['rx'=>'','page'=>'']) ?>" class="filter-pill">
          <?= $rxFilter === 'yes' ? 'Rx Required' : 'No Rx' ?> <i class="fa-solid fa-xmark"></i>
        </a>
      <?php endif; ?>
      <?php if ($minPrice > 0 || $maxPrice < 9999): ?>
        <a href="<?= shopUrl(['min'=>'','max'=>'','page'=>'']) ?>" class="filter-pill">
          <?= CURRENCY ?><?= (int)$minPrice ?> – <?= CURRENCY ?><?= $maxPrice < 9999 ? (int)$maxPrice : '∞' ?>
          <i class="fa-solid fa-xmark"></i>
        </a>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Product Grid -->
    <?php if (!empty($products)): ?>
      <div class="product-grid shop-grid" id="productGrid">
        <?php foreach ($products as $p): ?>
          <?php include 'includes/product_card.php'; ?>
        <?php endforeach; ?>
      </div>

    <!-- Empty state -->
    <?php else: ?>
      <div class="empty-state">
        <div class="empty-state__icon"><i class="fa-solid fa-box-open"></i></div>
        <h3>No Products Found</h3>
        <p>
          <?php if ($search): ?>
            We couldn't find any medicines matching "<strong><?= htmlspecialchars($search) ?></strong>".
          <?php elseif ($catSlug): ?>
            No products in this category yet.
          <?php else: ?>
            No products match your current filters.
          <?php endif; ?>
        </p>
        <a href="shop.php" class="btn btn--primary">
          <i class="fa-solid fa-rotate-left"></i> Clear Filters
        </a>
      </div>
    <?php endif; ?>

    <!-- ── PAGINATION ────────────────────────────────────── -->
    <?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Page navigation">
      <!-- Prev -->
      <?php if ($page > 1): ?>
        <a href="<?= shopUrl(['page' => $page - 1]) ?>" class="page-btn page-btn--nav" aria-label="Previous">
          <i class="fa-solid fa-chevron-left"></i>
        </a>
      <?php else: ?>
        <span class="page-btn page-btn--nav disabled"><i class="fa-solid fa-chevron-left"></i></span>
      <?php endif; ?>

      <!-- Page numbers -->
      <?php
        $range  = 2;
        $start  = max(1, $page - $range);
        $end    = min($totalPages, $page + $range);
      ?>
      <?php if ($start > 1): ?>
        <a href="<?= shopUrl(['page'=>1]) ?>" class="page-btn">1</a>
        <?php if ($start > 2): ?><span class="page-ellipsis">…</span><?php endif; ?>
      <?php endif; ?>

      <?php for ($i = $start; $i <= $end; $i++): ?>
        <a href="<?= shopUrl(['page'=>$i]) ?>"
           class="page-btn <?= $i === $page ? 'active' : '' ?>"
           aria-current="<?= $i === $page ? 'page' : 'false' ?>">
          <?= $i ?>
        </a>
      <?php endfor; ?>

      <?php if ($end < $totalPages): ?>
        <?php if ($end < $totalPages - 1): ?><span class="page-ellipsis">…</span><?php endif; ?>
        <a href="<?= shopUrl(['page'=>$totalPages]) ?>" class="page-btn"><?= $totalPages ?></a>
      <?php endif; ?>

      <!-- Next -->
      <?php if ($page < $totalPages): ?>
        <a href="<?= shopUrl(['page' => $page + 1]) ?>" class="page-btn page-btn--nav" aria-label="Next">
          <i class="fa-solid fa-chevron-right"></i>
        </a>
      <?php else: ?>
        <span class="page-btn page-btn--nav disabled"><i class="fa-solid fa-chevron-right"></i></span>
      <?php endif; ?>
    </nav>
    <?php endif; ?>

  </div><!-- /shop-main -->
</div><!-- /shop-layout -->

<?php require_once 'includes/footer.php'; ?>


<!-- ══════════════════════════════════════════════════════════
     SHOP PAGE STYLES
══════════════════════════════════════════════════════════ -->
<style>
/* Breadcrumb */
.breadcrumb-bar {
  background: var(--white);
  border-bottom: 1px solid var(--gray-200);
  padding: 10px 0;
}
.breadcrumb-inner {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: .82rem;
  color: var(--text-muted);
}
.breadcrumb-inner a { color: var(--green); font-weight: 600; }
.breadcrumb-inner a:hover { text-decoration: underline; }
.breadcrumb-inner i.fa-chevron-right { font-size: .65rem; color: var(--gray-400); }
.breadcrumb-inner span { color: var(--text); font-weight: 600; }

/* ── Shop Layout ── */
.shop-layout {
  display: grid;
  grid-template-columns: 1fr;
  gap: 20px;
  padding-top: 20px;
  padding-bottom: 40px;
  align-items: start;
}

/* ── Sidebar ── */
.shop-sidebar { position: relative; }

/* Mobile: sidebar is a drawer */
.sidebar-overlay {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,.5);
  z-index: 1000;
  backdrop-filter: blur(3px);
}
.sidebar-overlay.open { display: block; }

.sidebar-panel {
  position: fixed;
  top: 0; left: 0;
  width: min(300px, 88vw);
  height: 100dvh;
  background: var(--white);
  z-index: 1001;
  overflow-y: auto;
  transform: translateX(-100%);
  transition: transform .3s cubic-bezier(.4,0,.2,1);
  padding-bottom: 40px;
}
.sidebar-panel.open { transform: translateX(0); }

.sidebar-mob-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 16px;
  background: var(--green);
  color: var(--white);
  font-weight: 700;
  font-size: .95rem;
  position: sticky;
  top: 0;
  z-index: 2;
}
.sidebar-close {
  background: rgba(255,255,255,.2);
  border: none;
  color: var(--white);
  width: 30px; height: 30px;
  border-radius: 50%;
  cursor: pointer;
  font-size: 1rem;
  display: flex; align-items: center; justify-content: center;
}

/* Sidebar widget */
.sidebar-widget {
  padding: 16px;
  border-bottom: 1px solid var(--gray-100);
}
.sidebar-widget__title {
  font-family: var(--font-head);
  font-size: .88rem;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 12px;
  display: flex;
  align-items: center;
  gap: 8px;
}
.sidebar-widget__title i { color: var(--green); }

/* Category filter list */
.cat-filter-list { display: flex; flex-direction: column; gap: 2px; }
.cat-filter-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 10px;
  border-radius: var(--radius-sm);
  font-size: .85rem;
  color: var(--text);
  transition: background var(--transition), color var(--transition);
  cursor: pointer;
}
.cat-filter-item:hover { background: var(--green-light); color: var(--green); }
.cat-filter-item.active {
  background: var(--green);
  color: var(--white);
  font-weight: 700;
}
.cat-filter-item.active .cat-count { background: rgba(255,255,255,.25); color: var(--white); }
.cat-filter-item i { width: 16px; text-align: center; font-size: .85rem; }
.cat-count {
  background: var(--gray-100);
  color: var(--text-muted);
  font-size: .7rem;
  font-weight: 700;
  padding: 2px 7px;
  border-radius: 999px;
  flex-shrink: 0;
}

/* Price inputs */
.price-range__inputs {
  display: flex;
  align-items: center;
  gap: 8px;
}
.price-range__sep { color: var(--gray-400); font-size: .85rem; flex-shrink: 0; }
.price-input-wrap {
  flex: 1;
  display: flex;
  align-items: center;
  border: 1.5px solid var(--gray-200);
  border-radius: var(--radius-sm);
  overflow: hidden;
  transition: border-color var(--transition);
}
.price-input-wrap:focus-within { border-color: var(--green); }
.price-input-wrap span {
  padding: 0 7px;
  font-size: .8rem;
  color: var(--text-muted);
  background: var(--gray-50);
  border-right: 1px solid var(--gray-200);
  height: 36px;
  display: flex; align-items: center;
}
.price-input-wrap input {
  flex: 1;
  border: none;
  padding: 0 8px;
  height: 36px;
  font-size: .85rem;
  outline: none;
  width: 60px;
}

/* Radio list */
.radio-list { display: flex; flex-direction: column; gap: 4px; }
.radio-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px 10px;
  border-radius: var(--radius-sm);
  font-size: .85rem;
  cursor: pointer;
  transition: background var(--transition);
}
.radio-item:hover { background: var(--green-light); }
.radio-item.active { background: var(--green-light); color: var(--green); font-weight: 700; }
.radio-item input[type="radio"] { accent-color: var(--green); }

/* ── Shop Main ── */
.shop-topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 14px;
  padding: 12px 14px;
  background: var(--white);
  border-radius: var(--radius);
  border: 1px solid var(--gray-200);
}
.shop-topbar__left {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.shop-topbar__right {
  display: flex;
  align-items: center;
  gap: 10px;
}
.results-count { font-size: .85rem; color: var(--text-muted); }
.results-count strong { color: var(--text); }
.filter-toggle-btn { display: flex; }   /* always show on mobile */

.sort-select {
  border: 1.5px solid var(--gray-200);
  border-radius: var(--radius-sm);
  padding: 7px 12px;
  font-size: .85rem;
  outline: none;
  cursor: pointer;
  background: var(--white);
  color: var(--text);
  transition: border-color var(--transition);
}
.sort-select:focus { border-color: var(--green); }

.view-toggle { display: flex; gap: 2px; }
.view-btn {
  width: 34px; height: 34px;
  border-radius: var(--radius-sm);
  border: 1.5px solid var(--gray-200);
  background: var(--white);
  color: var(--text-muted);
  cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  font-size: .85rem;
  transition: all var(--transition);
}
.view-btn.active { background: var(--green); border-color: var(--green); color: var(--white); }

/* Active filter pills */
.active-filters {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}
.active-filters__label { font-size: .78rem; color: var(--text-muted); font-weight: 700; }
.filter-pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 4px 10px;
  background: var(--green-light);
  color: var(--green-dark);
  border-radius: 999px;
  font-size: .78rem;
  font-weight: 700;
  transition: background var(--transition);
}
.filter-pill:hover { background: var(--green); color: var(--white); }
.filter-pill i { font-size: .65rem; }

/* Shop grid (overrides product-grid for 3-col on tablet) */
.shop-grid { grid-template-columns: repeat(2, 1fr); }

/* Empty state */
.empty-state {
  text-align: center;
  padding: 60px 20px;
  background: var(--white);
  border-radius: var(--radius-lg);
  border: 1px dashed var(--gray-400);
}
.empty-state__icon {
  font-size: 3rem;
  color: var(--gray-400);
  margin-bottom: 16px;
}
.empty-state h3 { font-family: var(--font-head); font-size: 1.2rem; margin-bottom: 8px; }
.empty-state p  { color: var(--text-muted); font-size: .9rem; margin-bottom: 20px; }

/* Pagination */
.pagination {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 6px;
  margin-top: 28px;
  flex-wrap: wrap;
}
.page-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  min-width: 38px; height: 38px;
  padding: 0 10px;
  border-radius: var(--radius-sm);
  border: 1.5px solid var(--gray-200);
  background: var(--white);
  color: var(--text);
  font-size: .88rem;
  font-weight: 700;
  cursor: pointer;
  transition: all var(--transition);
}
.page-btn:hover:not(.disabled):not(.active) {
  border-color: var(--green);
  color: var(--green);
}
.page-btn.active {
  background: var(--green);
  border-color: var(--green);
  color: var(--white);
}
.page-btn.disabled { opacity: .4; cursor: not-allowed; pointer-events: none; }
.page-ellipsis { color: var(--text-muted); font-size: .88rem; padding: 0 4px; line-height: 38px; }

/* List view */
#productGrid.list-view {
  grid-template-columns: 1fr !important;
}
#productGrid.list-view .product-card {
  flex-direction: row;
  align-items: center;
  max-height: 140px;
}
#productGrid.list-view .product-card__img-wrap {
  width: 120px;
  flex-shrink: 0;
  padding-top: 0;
  height: 140px;
}
#productGrid.list-view .product-card__img-wrap img {
  position: static;
  width: 100%; height: 100%;
}
#productGrid.list-view .product-card__body { flex: 1; }
#productGrid.list-view .product-card__name { -webkit-line-clamp: 1; }
#productGrid.list-view .product-card__footer { padding: 10px 10px 10px 0; min-width: 130px; }
#productGrid.list-view .product-card__footer .btn { width: auto; }

/* ── RESPONSIVE ── */
@media (min-width: 640px) {
  .shop-grid { grid-template-columns: repeat(3, 1fr); }
}

@media (min-width: 768px) {
  .filter-toggle-btn { display: none; }

  /* Desktop: sidebar is always visible */
  .shop-layout { grid-template-columns: 240px 1fr; }

  .sidebar-overlay { display: none !important; }
  .sidebar-panel {
    position: static;
    transform: none !important;
    height: auto;
    width: auto;
    border-radius: var(--radius-lg);
    border: 1px solid var(--gray-200);
    overflow: visible;
    padding-bottom: 0;
  }
  .sidebar-mob-header { display: none; }

  .shop-grid { grid-template-columns: repeat(3, 1fr); }

  #productGrid.list-view .product-card__img-wrap { height: 130px; }
}

@media (min-width: 1024px) {
  .shop-layout { grid-template-columns: 260px 1fr; gap: 24px; }
  .shop-grid { grid-template-columns: repeat(3, 1fr); }
}

@media (min-width: 1280px) {
  .shop-grid { grid-template-columns: repeat(4, 1fr); }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {

  // ── Mobile Sidebar (Filter drawer) ─────────────────────────
  const sidebarPanel   = document.getElementById('sidebarPanel');
  const sidebarOverlay = document.getElementById('sidebarOverlay');
  const filterToggle   = document.getElementById('filterToggleBtn');
  const sidebarClose   = document.getElementById('sidebarClose');

  function openSidebar() {
    sidebarPanel?.classList.add('open');
    sidebarOverlay?.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
  function closeSidebar() {
    sidebarPanel?.classList.remove('open');
    sidebarOverlay?.classList.remove('open');
    document.body.style.overflow = '';
  }

  filterToggle?.addEventListener('click', openSidebar);
  sidebarClose?.addEventListener('click', closeSidebar);
  sidebarOverlay?.addEventListener('click', closeSidebar);

  // ── Grid / List view toggle ─────────────────────────────────
  const grid     = document.getElementById('productGrid');
  const gridBtn  = document.getElementById('gridViewBtn');
  const listBtn  = document.getElementById('listViewBtn');

  gridBtn?.addEventListener('click', () => {
    grid?.classList.remove('list-view');
    gridBtn.classList.add('active');
    listBtn?.classList.remove('active');
    localStorage.setItem('shopView', 'grid');
  });
  listBtn?.addEventListener('click', () => {
    grid?.classList.add('list-view');
    listBtn.classList.add('active');
    gridBtn?.classList.remove('active');
    localStorage.setItem('shopView', 'list');
  });

  // Restore saved view preference
  if (localStorage.getItem('shopView') === 'list') {
    grid?.classList.add('list-view');
    listBtn?.classList.add('active');
    gridBtn?.classList.remove('active');
  }

  // ── Scroll to top of results on filter change ───────────────
  document.getElementById('filterForm')?.addEventListener('submit', () => {
    setTimeout(() => {
      document.querySelector('.shop-topbar')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 100);
  });
});
</script>
