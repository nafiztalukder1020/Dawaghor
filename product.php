<?php
// ============================================================
//  product.php — Single Product Detail Page
//  Features: Product info, Add to Cart, Reviews, Related
// ============================================================
require_once 'includes/db.php';
require_once 'includes/functions.php';

// ── Get product by slug ──────────────────────────────────────
$slug = trim($_GET['slug'] ?? '');
if (!$slug) { header('Location: shop.php'); exit; }

$slugEsc = $conn->real_escape_string($slug);
$product = null;
$res = $conn->query(
    "SELECT p.*, c.name AS cat_name, c.slug AS cat_slug, c.icon AS cat_icon
     FROM products p
     JOIN categories c ON c.id = p.category_id
     WHERE p.slug = '{$slugEsc}' AND p.status = 1
     LIMIT 1"
);
if ($res) $product = $res->fetch_assoc();
if (!$product) {
    header('Location: shop.php');
    exit;
}

$pageTitle = $product['name'];

// ── Reviews ──────────────────────────────────────────────────
$pid      = (int)$product['id'];
$reviewRes = $conn->query(
    "SELECT r.*, u.name AS user_name
     FROM reviews r
     LEFT JOIN users u ON u.id = r.user_id
     WHERE r.product_id = {$pid} AND r.status = 1
     ORDER BY r.created_at DESC
     LIMIT 10"
);
$reviews = $reviewRes ? $reviewRes->fetch_all(MYSQLI_ASSOC) : [];

// Average rating
$ratingRes = $conn->query("SELECT AVG(rating) as avg_r, COUNT(*) as total FROM reviews WHERE product_id={$pid} AND status=1");
$ratingRow = $ratingRes ? $ratingRes->fetch_assoc() : ['avg_r'=>0,'total'=>0];
$avgRating = round((float)$ratingRow['avg_r'], 1);
$ratingTotal = (int)$ratingRow['total'];

// ── Related products (same category, exclude current) ────────
$catId   = (int)$product['category_id'];
$relRes  = $conn->query(
    "SELECT p.*, c.name AS cat_name
     FROM products p JOIN categories c ON c.id=p.category_id
     WHERE p.category_id={$catId} AND p.id != {$pid} AND p.status=1
     ORDER BY RAND() LIMIT 6"
);
$related = $relRes ? $relRes->fetch_all(MYSQLI_ASSOC) : [];

// ── Handle review POST ────────────────────────────────────────
$reviewMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (!isLoggedIn()) {
        $reviewMsg = '<div class="alert alert-error">Please <a href="login.php">login</a> to submit a review.</div>';
    } else {
        $rating  = max(1, min(5, (int)$_POST['rating']));
        $comment = $conn->real_escape_string(trim($_POST['comment'] ?? ''));
        $uid     = (int)$_SESSION['user']['id'];
        // Check if already reviewed
        $check = $conn->query("SELECT id FROM reviews WHERE product_id={$pid} AND user_id={$uid}");
        if ($check && $check->num_rows > 0) {
            $reviewMsg = '<div class="alert alert-error">You have already reviewed this product.</div>';
        } else {
            $conn->query("INSERT INTO reviews (product_id, user_id, rating, comment) VALUES ({$pid},{$uid},{$rating},'{$comment}')");
            $reviewMsg = '<div class="alert alert-success">Thank you! Your review has been submitted.</div>';
            header("Location: product.php?slug={$slug}#reviews");
            exit;
        }
    }
}

// Pricing
$hasDiscount = $product['discount_price'] && $product['discount_price'] < $product['price'];
$unitPrice   = $hasDiscount ? $product['discount_price'] : $product['price'];
$discPct     = $hasDiscount ? discountPercent($product['price'], $product['discount_price']) : 0;
$inStock     = (int)$product['stock'] > 0;
$imgSrc      = productImage($product['image']);

require_once 'includes/header.php';
?>

<!-- Breadcrumb -->
<div class="breadcrumb-bar">
  <div class="container breadcrumb-inner">
    <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="shop.php">Shop</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="shop.php?cat=<?= urlencode($product['cat_slug']) ?>"><?= htmlspecialchars($product['cat_name']) ?></a>
    <i class="fa-solid fa-chevron-right"></i>
    <span><?= htmlspecialchars($product['name']) ?></span>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     PRODUCT DETAIL
══════════════════════════════════════════════════════════ -->
<div class="container product-detail-wrap">

  <!-- ── Product Main ── -->
  <div class="product-detail">

    <!-- Image Panel -->
    <div class="product-gallery">
      <div class="product-gallery__main" id="mainImg">
        <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($product['name']) ?>" id="mainImage" loading="eager"/>
        <?php if ($hasDiscount): ?>
          <span class="product-gallery__badge">-<?= $discPct ?>% OFF</span>
        <?php endif; ?>
        <?php if ($product['requires_prescription']): ?>
          <span class="product-gallery__rx"><i class="fa-solid fa-file-prescription"></i> Rx Required</span>
        <?php endif; ?>
        <?php if (!$inStock): ?>
          <div class="product-gallery__oos">Out of Stock</div>
        <?php endif; ?>
      </div>
      <!-- Thumbnails placeholder (can add more images later) -->
      <div class="product-gallery__thumbs">
        <div class="thumb active" onclick="changeImg(this, '<?= htmlspecialchars($imgSrc) ?>')">
          <img src="<?= htmlspecialchars($imgSrc) ?>" alt=""/>
        </div>
      </div>
    </div>

    <!-- Info Panel -->
    <div class="product-info">

      <!-- Category tag -->
      <a href="shop.php?cat=<?= urlencode($product['cat_slug']) ?>" class="product-info__cat">
        <i class="fa-solid <?= htmlspecialchars($product['cat_icon']) ?>"></i>
        <?= htmlspecialchars($product['cat_name']) ?>
      </a>

      <h1 class="product-info__name"><?= htmlspecialchars($product['name']) ?></h1>

      <?php if ($product['brand']): ?>
        <p class="product-info__brand">Brand: <strong><?= htmlspecialchars($product['brand']) ?></strong></p>
      <?php endif; ?>

      <!-- Rating summary -->
      <?php if ($ratingTotal > 0): ?>
        <div class="product-info__rating">
          <div class="stars-display">
            <?php for ($s = 1; $s <= 5; $s++): ?>
              <i class="fa-<?= $s <= round($avgRating) ? 'solid' : 'regular' ?> fa-star"></i>
            <?php endfor; ?>
          </div>
          <span><?= $avgRating ?> (<?= $ratingTotal ?> review<?= $ratingTotal !== 1 ? 's' : '' ?>)</span>
        </div>
      <?php endif; ?>

      <!-- Price -->
      <div class="product-info__price">
        <span class="price-current"><?= price($unitPrice) ?></span>
        <?php if ($hasDiscount): ?>
          <span class="price-old"><?= price($product['price']) ?></span>
          <span class="price-save">Save <?= price($product['price'] - $product['discount_price']) ?></span>
        <?php endif; ?>
      </div>

      <!-- Stock status -->
      <div class="product-info__stock <?= $inStock ? 'in' : 'out' ?>">
        <i class="fa-solid <?= $inStock ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
        <?= $inStock ? "In Stock ({$product['stock']} available)" : 'Out of Stock' ?>
      </div>

      <?php if ($product['requires_prescription']): ?>
        <div class="rx-notice">
          <i class="fa-solid fa-triangle-exclamation"></i>
          <div>
            <strong>Prescription Required</strong>
            <p>Please upload your prescription or consult a doctor before purchasing this medicine.</p>
          </div>
        </div>
      <?php endif; ?>

      <!-- Add to Cart -->
      <?php if ($inStock && !$product['requires_prescription']): ?>
        <div class="product-info__actions">
          <div class="qty-selector">
            <button type="button" class="qty-btn" id="qtyMinus" onclick="changeQty(-1)">
              <i class="fa-solid fa-minus"></i>
            </button>
            <input type="number" id="qtyInput" value="1" min="1" max="<?= $product['stock'] ?>" readonly/>
            <button type="button" class="qty-btn" id="qtyPlus" onclick="changeQty(1)">
              <i class="fa-solid fa-plus"></i>
            </button>
          </div>
          <button class="btn btn--primary btn--cart-main"
                  data-add-cart="<?= $pid ?>"
                  id="addCartBtn">
            <i class="fa-solid fa-cart-plus"></i> Add to Cart
          </button>
          <a href="cart.php" class="btn btn--outline btn--cart-main">
            <i class="fa-solid fa-bolt"></i> Buy Now
          </a>
        </div>

      <?php elseif ($product['requires_prescription'] && $inStock): ?>
        <div class="product-info__actions" style="flex-wrap:wrap;gap:10px">
          <a href="upload-prescription.php?product=<?= $pid ?>" class="btn btn--primary btn--cart-main">
            <i class="fa-solid fa-upload"></i> Upload Prescription
          </a>
          <a href="shop.php" class="btn btn--outline btn--sm">
            <i class="fa-solid fa-arrow-left"></i> Back to Shop
          </a>
        </div>
      <?php else: ?>
        <button class="btn btn--full" disabled style="background:var(--gray-200);color:var(--gray-600);cursor:not-allowed;padding:14px;border-radius:var(--radius);font-weight:700;">
          <i class="fa-solid fa-ban"></i> Out of Stock
        </button>
      <?php endif; ?>

      <!-- Delivery info -->
      <div class="delivery-info">
        <div class="delivery-info__item">
          <i class="fa-solid fa-truck-fast"></i>
          <div><strong>Fast Delivery</strong><span>Order before 6 PM for same-day dispatch</span></div>
        </div>
        <div class="delivery-info__item">
          <i class="fa-solid fa-rotate-left"></i>
          <div><strong>Easy Returns</strong><span>7-day return policy on eligible items</span></div>
        </div>
        <div class="delivery-info__item">
          <i class="fa-solid fa-shield-halved"></i>
          <div><strong>100% Genuine</strong><span>Sourced from licensed manufacturers</span></div>
        </div>
      </div>

    </div><!-- /product-info -->
  </div><!-- /product-detail -->

  <!-- ── TABS: Description / Reviews ── -->
  <div class="product-tabs" id="tabs">
    <div class="product-tabs__nav">
      <button class="tab-btn active" data-tab="description">
        <i class="fa-solid fa-file-lines"></i> Description
      </button>
      <button class="tab-btn" data-tab="reviews" id="reviewsTab">
        <i class="fa-solid fa-star"></i> Reviews
        <?php if ($ratingTotal > 0): ?>
          <span class="tab-badge"><?= $ratingTotal ?></span>
        <?php endif; ?>
      </button>
    </div>

    <!-- Description Tab -->
    <div class="tab-content active" id="tab-description">
      <?php if ($product['description']): ?>
        <div class="product-description">
          <?= nl2br(htmlspecialchars($product['description'])) ?>
        </div>
      <?php else: ?>
        <p class="text-muted" style="padding:20px 0">No description available for this product.</p>
      <?php endif; ?>

      <!-- Quick info table -->
      <table class="product-info-table">
        <tr>
          <th>Product Name</th>
          <td><?= htmlspecialchars($product['name']) ?></td>
        </tr>
        <?php if ($product['brand']): ?>
        <tr>
          <th>Brand / Manufacturer</th>
          <td><?= htmlspecialchars($product['brand']) ?></td>
        </tr>
        <?php endif; ?>
        <tr>
          <th>Category</th>
          <td><a href="shop.php?cat=<?= urlencode($product['cat_slug']) ?>"><?= htmlspecialchars($product['cat_name']) ?></a></td>
        </tr>
        <tr>
          <th>Prescription Required</th>
          <td><?= $product['requires_prescription'] ? '<span style="color:var(--accent);font-weight:700">Yes</span>' : '<span style="color:var(--green);font-weight:700">No</span>' ?></td>
        </tr>
        <tr>
          <th>Availability</th>
          <td><?= $inStock ? "<span style='color:var(--green);font-weight:700'>In Stock ({$product['stock']} units)</span>" : "<span style='color:var(--red);font-weight:700'>Out of Stock</span>" ?></td>
        </tr>
      </table>
    </div>

    <!-- Reviews Tab -->
    <div class="tab-content" id="tab-reviews" id="reviews">
      <?= $reviewMsg ?>

      <!-- Rating Summary -->
      <?php if ($ratingTotal > 0): ?>
        <div class="rating-summary">
          <div class="rating-summary__score">
            <span class="big-score"><?= $avgRating ?></span>
            <div class="stars-display big">
              <?php for ($s = 1; $s <= 5; $s++): ?>
                <i class="fa-<?= $s <= round($avgRating) ? 'solid' : 'regular' ?> fa-star"></i>
              <?php endfor; ?>
            </div>
            <span class="score-sub"><?= $ratingTotal ?> review<?= $ratingTotal !== 1 ? 's' : '' ?></span>
          </div>
          <div class="rating-bars">
            <?php for ($s = 5; $s >= 1; $s--): ?>
              <?php
                $cntRes = $conn->query("SELECT COUNT(*) as c FROM reviews WHERE product_id={$pid} AND rating={$s} AND status=1");
                $cnt    = (int)($cntRes->fetch_assoc()['c'] ?? 0);
                $pct    = $ratingTotal > 0 ? round(($cnt / $ratingTotal) * 100) : 0;
              ?>
              <div class="rating-bar-row">
                <span><?= $s ?> <i class="fa-solid fa-star"></i></span>
                <div class="rating-bar-track">
                  <div class="rating-bar-fill" style="width:<?= $pct ?>%"></div>
                </div>
                <span><?= $cnt ?></span>
              </div>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- Review List -->
      <?php if (!empty($reviews)): ?>
        <div class="review-list">
          <?php foreach ($reviews as $r): ?>
            <div class="review-card">
              <div class="review-card__header">
                <div class="reviewer-avatar">
                  <?= strtoupper(substr($r['user_name'] ?? 'A', 0, 1)) ?>
                </div>
                <div>
                  <strong><?= htmlspecialchars($r['user_name'] ?? 'Anonymous') ?></strong>
                  <div class="stars-display sm">
                    <?php for ($s = 1; $s <= 5; $s++): ?>
                      <i class="fa-<?= $s <= $r['rating'] ? 'solid' : 'regular' ?> fa-star"></i>
                    <?php endfor; ?>
                  </div>
                </div>
                <span class="review-date"><?= date('d M Y', strtotime($r['created_at'])) ?></span>
              </div>
              <?php if ($r['comment']): ?>
                <p class="review-comment"><?= nl2br(htmlspecialchars($r['comment'])) ?></p>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="no-reviews">No reviews yet. Be the first to review this product!</p>
      <?php endif; ?>

      <!-- Write Review Form -->
      <div class="write-review" id="writeReview">
        <h4><i class="fa-solid fa-pen-to-square"></i> Write a Review</h4>
        <?php if (!isLoggedIn()): ?>
          <div class="alert alert-info">
            <a href="login.php">Login</a> to submit your review.
          </div>
        <?php else: ?>
          <form method="POST" action="product.php?slug=<?= urlencode($slug) ?>#reviews" class="review-form">
            <div class="form-group">
              <label>Your Rating *</label>
              <div class="star-rating-input" id="starInput">
                <?php for ($s = 1; $s <= 5; $s++): ?>
                  <input type="radio" name="rating" id="star<?= $s ?>" value="<?= $s ?>"/>
                  <label for="star<?= $s ?>"><i class="fa-solid fa-star"></i></label>
                <?php endfor; ?>
              </div>
            </div>
            <div class="form-group">
              <label for="comment">Your Review</label>
              <textarea name="comment" id="comment" class="form-control" rows="4"
                        placeholder="Share your experience with this product…"></textarea>
            </div>
            <button type="submit" name="submit_review" class="btn btn--primary">
              <i class="fa-solid fa-paper-plane"></i> Submit Review
            </button>
          </form>
        <?php endif; ?>
      </div>

    </div><!-- /tab-reviews -->
  </div><!-- /product-tabs -->

  <!-- ── RELATED PRODUCTS ── -->
  <?php if (!empty($related)): ?>
    <section class="related-section">
      <h2 class="section__title">Related Products</h2>
      <div class="product-grid related-grid">
        <?php foreach ($related as $p): ?>
          <?php include 'includes/product_card.php'; ?>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

</div><!-- /container -->

<!-- Sticky Add to Cart bar (mobile) -->
<?php if ($inStock && !$product['requires_prescription']): ?>
<div class="sticky-cart-bar" id="stickyCartBar">
  <div class="sticky-cart-bar__info">
    <span class="sticky-cart-bar__name"><?= htmlspecialchars($product['name']) ?></span>
    <span class="sticky-cart-bar__price"><?= price($unitPrice) ?></span>
  </div>
  <button class="btn btn--primary" data-add-cart="<?= $pid ?>" id="stickyAddBtn">
    <i class="fa-solid fa-cart-plus"></i> Add to Cart
  </button>
</div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>

<!-- ══════════════════════════════════════════════════════════
     PRODUCT PAGE STYLES
══════════════════════════════════════════════════════════ -->
<style>
/* ── Breadcrumb (reused from shop.php) ── */
.breadcrumb-bar { background:var(--white); border-bottom:1px solid var(--gray-200); padding:10px 0; }
.breadcrumb-inner { display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:.82rem; color:var(--text-muted); }
.breadcrumb-inner a { color:var(--green); font-weight:600; }
.breadcrumb-inner a:hover { text-decoration:underline; }
.breadcrumb-inner i.fa-chevron-right { font-size:.65rem; color:var(--gray-400); }
.breadcrumb-inner span { color:var(--text); font-weight:600; }

/* ── Product Detail Layout ── */
.product-detail-wrap { padding:20px 0 40px; }
.product-detail {
  display: grid;
  grid-template-columns: 1fr;
  gap: 24px;
  background: var(--white);
  border-radius: var(--radius-lg);
  padding: 20px;
  border: 1px solid var(--gray-200);
  margin-bottom: 24px;
}

/* ── Gallery ── */
.product-gallery__main {
  position: relative;
  background: var(--gray-100);
  border-radius: var(--radius);
  overflow: hidden;
  aspect-ratio: 1/1;
  display: flex;
  align-items: center;
  justify-content: center;
}
.product-gallery__main img {
  width: 100%; height: 100%;
  object-fit: contain;
  padding: 16px;
  transition: transform .4s ease;
}
.product-gallery__main:hover img { transform: scale(1.05); }
.product-gallery__badge {
  position: absolute; top: 12px; left: 12px;
  background: var(--red); color: var(--white);
  font-size: .8rem; font-weight: 800;
  padding: 4px 12px; border-radius: 999px;
}
.product-gallery__rx {
  position: absolute; top: 12px; right: 12px;
  background: var(--accent); color: var(--white);
  font-size: .75rem; font-weight: 700;
  padding: 4px 10px; border-radius: 999px;
}
.product-gallery__oos {
  position: absolute; inset: 0;
  background: rgba(255,255,255,.75);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.1rem; font-weight: 800; color: var(--red);
  backdrop-filter: blur(3px);
}
.product-gallery__thumbs {
  display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap;
}
.thumb {
  width: 60px; height: 60px;
  border-radius: var(--radius-sm);
  border: 2px solid var(--gray-200);
  overflow: hidden; cursor: pointer;
  transition: border-color var(--transition);
}
.thumb.active { border-color: var(--green); }
.thumb img { width: 100%; height: 100%; object-fit: contain; padding: 4px; }

/* ── Product Info ── */
.product-info__cat {
  display: inline-flex; align-items: center; gap: 6px;
  background: var(--green-light); color: var(--green);
  font-size: .78rem; font-weight: 700;
  padding: 4px 12px; border-radius: 999px;
  margin-bottom: 10px;
  text-transform: uppercase; letter-spacing: .05em;
}
.product-info__name {
  font-family: var(--font-head);
  font-size: 1.35rem; font-weight: 700;
  line-height: 1.3; margin-bottom: 8px;
  color: var(--text);
}
.product-info__brand { font-size: .85rem; color: var(--text-muted); margin-bottom: 8px; }
.product-info__brand strong { color: var(--text); }

.product-info__rating {
  display: flex; align-items: center; gap: 8px;
  margin-bottom: 14px; font-size: .85rem; color: var(--text-muted);
}
.stars-display { display: flex; gap: 2px; color: #f59e0b; font-size: .9rem; }
.stars-display.sm { font-size: .75rem; }
.stars-display.big { font-size: 1.2rem; }

.product-info__price {
  display: flex; align-items: baseline; gap: 10px;
  flex-wrap: wrap; margin-bottom: 14px;
}
.price-current {
  font-family: var(--font-head);
  font-size: 1.8rem; font-weight: 700; color: var(--green);
}
.price-old { font-size: 1rem; color: var(--text-muted); text-decoration: line-through; }
.price-save {
  font-size: .8rem; font-weight: 700;
  background: #fce8e8; color: var(--red);
  padding: 3px 10px; border-radius: 999px;
}

.product-info__stock {
  display: inline-flex; align-items: center; gap: 6px;
  font-size: .85rem; font-weight: 700;
  padding: 6px 14px; border-radius: 999px;
  margin-bottom: 14px;
}
.product-info__stock.in  { background: var(--green-light); color: var(--green); }
.product-info__stock.out { background: #fce8e8; color: var(--red); }

.rx-notice {
  display: flex; gap: 12px; align-items: flex-start;
  background: var(--accent-light); border: 1px solid #ffe0b2;
  border-radius: var(--radius); padding: 12px 14px;
  margin-bottom: 16px; font-size: .85rem;
}
.rx-notice i { color: var(--accent); font-size: 1.1rem; flex-shrink: 0; margin-top: 2px; }
.rx-notice strong { display: block; margin-bottom: 3px; color: var(--accent); }
.rx-notice p { color: var(--text-muted); margin: 0; }

/* Add to cart actions */
.product-info__actions {
  display: flex; gap: 10px; align-items: center;
  flex-wrap: wrap; margin-bottom: 20px;
}
.qty-selector {
  display: flex; align-items: center;
  border: 2px solid var(--gray-200);
  border-radius: var(--radius); overflow: hidden;
  height: 48px;
}
.qty-selector .qty-btn {
  width: 44px; height: 100%;
  background: var(--gray-50); border: none;
  color: var(--text); font-size: 1rem;
  cursor: pointer; transition: background var(--transition);
  display: flex; align-items: center; justify-content: center;
}
.qty-selector .qty-btn:hover { background: var(--green-light); color: var(--green); }
.qty-selector input {
  width: 52px; height: 100%;
  border: none; text-align: center;
  font-size: 1rem; font-weight: 700; outline: none;
  color: var(--text); border-left: 1px solid var(--gray-200); border-right: 1px solid var(--gray-200);
}
.btn--cart-main { height: 48px; padding: 0 20px; font-size: .95rem; }

/* Delivery info */
.delivery-info { border-top: 1px solid var(--gray-100); padding-top: 16px; display: flex; flex-direction: column; gap: 10px; }
.delivery-info__item { display: flex; gap: 10px; align-items: flex-start; }
.delivery-info__item i { color: var(--green); font-size: 1.1rem; flex-shrink: 0; margin-top: 2px; }
.delivery-info__item strong { display: block; font-size: .85rem; }
.delivery-info__item span { font-size: .78rem; color: var(--text-muted); }

/* ── TABS ── */
.product-tabs {
  background: var(--white);
  border-radius: var(--radius-lg);
  border: 1px solid var(--gray-200);
  margin-bottom: 32px;
  overflow: hidden;
}
.product-tabs__nav {
  display: flex;
  border-bottom: 2px solid var(--gray-200);
  background: var(--gray-50);
}
.tab-btn {
  padding: 14px 22px;
  font-size: .88rem; font-weight: 700;
  background: none; border: none;
  color: var(--text-muted); cursor: pointer;
  display: flex; align-items: center; gap: 6px;
  position: relative; transition: color var(--transition);
  border-bottom: 2px solid transparent;
  margin-bottom: -2px;
}
.tab-btn.active { color: var(--green); border-bottom-color: var(--green); }
.tab-badge {
  background: var(--green); color: var(--white);
  font-size: .68rem; font-weight: 800;
  padding: 1px 6px; border-radius: 999px;
}
.tab-content { display: none; padding: 24px; }
.tab-content.active { display: block; }

/* Description */
.product-description { font-size: .92rem; line-height: 1.8; color: var(--text); margin-bottom: 24px; }
.product-info-table { width: 100%; border-collapse: collapse; font-size: .88rem; }
.product-info-table th,
.product-info-table td { padding: 10px 14px; border-bottom: 1px solid var(--gray-100); text-align: left; }
.product-info-table th { width: 40%; font-weight: 700; background: var(--gray-50); color: var(--text-muted); }
.product-info-table td a { color: var(--green); }

/* Reviews */
.rating-summary {
  display: flex; gap: 24px; flex-wrap: wrap;
  background: var(--gray-50); border-radius: var(--radius);
  padding: 20px; margin-bottom: 24px;
}
.rating-summary__score { text-align: center; }
.big-score { font-family: var(--font-head); font-size: 3rem; font-weight: 700; color: var(--text); line-height: 1; }
.score-sub { font-size: .8rem; color: var(--text-muted); display: block; margin-top: 4px; }
.rating-bars { flex: 1; display: flex; flex-direction: column; gap: 6px; justify-content: center; min-width: 180px; }
.rating-bar-row { display: flex; align-items: center; gap: 8px; font-size: .8rem; color: var(--text-muted); }
.rating-bar-row > span:first-child { width: 28px; flex-shrink: 0; color: var(--text); font-weight: 700; }
.rating-bar-row > span:last-child  { width: 20px; flex-shrink: 0; text-align: right; }
.rating-bar-track { flex: 1; height: 8px; background: var(--gray-200); border-radius: 999px; overflow: hidden; }
.rating-bar-fill  { height: 100%; background: #f59e0b; border-radius: 999px; }

.review-list { display: flex; flex-direction: column; gap: 12px; margin-bottom: 28px; }
.review-card {
  background: var(--gray-50); border-radius: var(--radius);
  padding: 14px 16px;
}
.review-card__header {
  display: flex; align-items: center; gap: 10px;
  margin-bottom: 8px; flex-wrap: wrap;
}
.reviewer-avatar {
  width: 36px; height: 36px;
  background: var(--green); color: var(--white);
  border-radius: 50%; font-size: .9rem; font-weight: 800;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.review-card__header strong { font-size: .9rem; }
.review-date { font-size: .75rem; color: var(--text-muted); margin-left: auto; }
.review-comment { font-size: .85rem; color: var(--text); line-height: 1.6; }
.no-reviews { color: var(--text-muted); font-size: .9rem; padding: 16px 0; }

/* Review form */
.write-review {
  border-top: 1px solid var(--gray-200);
  padding-top: 24px; margin-top: 8px;
}
.write-review h4 {
  font-family: var(--font-head); font-size: 1rem; font-weight: 700;
  margin-bottom: 16px; display: flex; align-items: center; gap: 8px;
}
.write-review h4 i { color: var(--green); }
.review-form { display: flex; flex-direction: column; gap: 14px; }

/* Star rating input */
.star-rating-input {
  display: flex; flex-direction: row-reverse;
  gap: 4px; width: fit-content;
}
.star-rating-input input { display: none; }
.star-rating-input label {
  font-size: 1.8rem; color: var(--gray-400); cursor: pointer;
  transition: color .15s;
}
.star-rating-input label:hover,
.star-rating-input label:hover ~ label,
.star-rating-input input:checked ~ label { color: #f59e0b; }

/* ── Related Products ── */
.related-section { margin-bottom: 40px; }
.related-grid { grid-template-columns: repeat(2, 1fr); }

/* ── Sticky Cart Bar (mobile) ── */
.sticky-cart-bar {
  position: fixed;
  bottom: var(--bottom-nav);
  left: 0; right: 0;
  background: var(--white);
  border-top: 1px solid var(--gray-200);
  padding: 10px 16px;
  display: flex; align-items: center; gap: 12px;
  z-index: 700;
  box-shadow: 0 -4px 20px rgba(0,0,0,.1);
  transform: translateY(100%);
  transition: transform .3s ease;
}
.sticky-cart-bar.visible { transform: translateY(0); }
.sticky-cart-bar__info { flex: 1; overflow: hidden; }
.sticky-cart-bar__name {
  display: block; font-size: .8rem; font-weight: 700;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.sticky-cart-bar__price { font-size: .9rem; font-weight: 800; color: var(--green); }

/* ── RESPONSIVE ── */
@media (min-width: 640px) {
  .related-grid { grid-template-columns: repeat(3, 1fr); }
}
@media (min-width: 768px) {
  .sticky-cart-bar { display: none; }
  .product-detail { grid-template-columns: 1fr 1fr; gap: 32px; }
  .product-info__name { font-size: 1.6rem; }
  .related-grid { grid-template-columns: repeat(3, 1fr); }
}
@media (min-width: 1024px) {
  .product-detail { grid-template-columns: 480px 1fr; gap: 40px; }
  .product-gallery__main { aspect-ratio: 4/4; }
  .related-grid { grid-template-columns: repeat(4, 1fr); }
  .product-info__name { font-size: 1.8rem; }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {

  // ── Tab switching ─────────────────────────────────────────
  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.tab;
      document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
      document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById('tab-' + target)?.classList.add('active');
    });
  });

  // ── Quantity selector ─────────────────────────────────────
  const qtyInput = document.getElementById('qtyInput');
  const maxStock = parseInt(qtyInput?.max || 99);

  window.changeQty = function(delta) {
    if (!qtyInput) return;
    let val = parseInt(qtyInput.value) + delta;
    qtyInput.value = Math.max(1, Math.min(maxStock, val));
  };

  // ── Override add-to-cart to use qty selector ──────────────
  document.getElementById('addCartBtn')?.addEventListener('click', async function() {
    const qty = parseInt(qtyInput?.value || 1);
    const pid = this.dataset.addCart;
    const orig = this.innerHTML;
    this.disabled = true;
    this.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Adding…';

    try {
      const res = await fetch('/medishop/includes/cart_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=add&product_id=${pid}&qty=${qty}`
      });
      const data = await res.json();
      if (data.success) {
        this.innerHTML = '<i class="fa-solid fa-check"></i> Added!';
        this.style.background = 'var(--green-dark)';
        document.querySelectorAll('.cart-badge').forEach(b => b.textContent = data.cart_count);
        setTimeout(() => { this.innerHTML = orig; this.style.background = ''; this.disabled = false; }, 2000);
      }
    } catch { this.innerHTML = orig; this.disabled = false; }
  });

  // Same for sticky add button
  document.getElementById('stickyAddBtn')?.addEventListener('click', function() {
    document.getElementById('addCartBtn')?.click();
  });

  // ── Sticky bar visibility ─────────────────────────────────
  const stickyBar   = document.getElementById('stickyCartBar');
  const productInfo = document.querySelector('.product-info__actions');
  if (stickyBar && productInfo) {
    const obs = new IntersectionObserver(entries => {
      stickyBar.classList.toggle('visible', !entries[0].isIntersecting);
    }, { threshold: 0 });
    obs.observe(productInfo);
  }

  // ── Thumbnail image change ────────────────────────────────
  window.changeImg = function(el, src) {
    document.getElementById('mainImage').src = src;
    document.querySelectorAll('.thumb').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
  };

  // ── Jump to reviews tab if #reviews in URL ────────────────
  if (window.location.hash === '#reviews') {
    document.querySelector('[data-tab="reviews"]')?.click();
    document.getElementById('product-tabs')?.scrollIntoView({ behavior: 'smooth' });
  }
});
</script>
