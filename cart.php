<?php
// ============================================================
//  cart.php — MediShop Shopping Cart
//  Features: Item list, Qty +/-, Remove, Order Summary,
//            Coupon code, Proceed to Checkout
// ============================================================
$pageTitle = 'My Cart';
require_once 'includes/db.php';
require_once 'includes/functions.php';

// ── Fetch cart items ─────────────────────────────────────────
$uid  = isLoggedIn() ? (int)$_SESSION['user']['id'] : null;
$sid  = session_id();

if ($uid) {
    $stmt = $conn->prepare(
        "SELECT c.id AS cart_id, c.quantity,
                p.id, p.name, p.slug, p.image,
                p.price, p.discount_price, p.stock,
                p.requires_prescription,
                cat.name AS cat_name
         FROM cart c
         JOIN products  p   ON p.id   = c.product_id
         JOIN categories cat ON cat.id = p.category_id
         WHERE c.user_id = ?
         ORDER BY c.added_at DESC"
    );
    $stmt->bind_param('i', $uid);
} else {
    $stmt = $conn->prepare(
        "SELECT c.id AS cart_id, c.quantity,
                p.id, p.name, p.slug, p.image,
                p.price, p.discount_price, p.stock,
                p.requires_prescription,
                cat.name AS cat_name
         FROM cart c
         JOIN products  p   ON p.id   = c.product_id
         JOIN categories cat ON cat.id = p.category_id
         WHERE c.session_id = ?
         ORDER BY c.added_at DESC"
    );
    $stmt->bind_param('s', $sid);
}
$stmt->execute();
$cartItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Totals ───────────────────────────────────────────────────
$subtotal   = 0;
$savedTotal = 0;
foreach ($cartItems as $item) {
    $unit     = $item['discount_price'] ?: $item['price'];
    $subtotal += $unit * $item['quantity'];
    if ($item['discount_price']) {
        $savedTotal += ($item['price'] - $item['discount_price']) * $item['quantity'];
    }
}

// Delivery charge
$freeDeliveryThreshold = 500;
$deliveryCharge        = $subtotal >= $freeDeliveryThreshold || empty($cartItems) ? 0 : 60;
$grandTotal            = $subtotal + $deliveryCharge;

require_once 'includes/header.php';
?>

<!-- Breadcrumb -->
<div class="breadcrumb-bar">
  <div class="container breadcrumb-inner">
    <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <span>My Cart</span>
  </div>
</div>

<div class="container cart-page">

  <?php if (empty($cartItems)): ?>
  <!-- ══════════════════════════════════════════════════════
       EMPTY CART
  ════════════════════════════════════════════════════════ -->
  <div class="cart-empty">
    <div class="cart-empty__icon">
      <i class="fa-solid fa-cart-shopping"></i>
    </div>
    <h2>Your Cart is Empty</h2>
    <p>Looks like you haven't added any medicines yet.<br>Browse our shop and find what you need.</p>
    <a href="shop.php" class="btn btn--primary">
      <i class="fa-solid fa-pills"></i> Browse Medicines
    </a>
  </div>

  <?php else: ?>
  <!-- ══════════════════════════════════════════════════════
       CART LAYOUT
  ════════════════════════════════════════════════════════ -->
  <div class="cart-layout">

    <!-- ── LEFT: Cart Items ─────────────────────────────── -->
    <div class="cart-items-col">

      <!-- Header row -->
      <div class="cart-header">
        <h2 class="cart-header__title">
          <i class="fa-solid fa-cart-shopping"></i>
          My Cart
          <span class="cart-header__count"><?= count($cartItems) ?> item<?= count($cartItems) !== 1 ? 's' : '' ?></span>
        </h2>
        <a href="shop.php" class="btn btn--outline btn--sm">
          <i class="fa-solid fa-plus"></i> Add More
        </a>
      </div>

      <!-- Free delivery progress bar -->
      <?php if ($subtotal < $freeDeliveryThreshold): ?>
        <?php $remaining = $freeDeliveryThreshold - $subtotal; $pct = min(100, ($subtotal / $freeDeliveryThreshold) * 100); ?>
        <div class="delivery-progress">
          <div class="delivery-progress__bar">
            <div class="delivery-progress__fill" style="width:<?= $pct ?>%"></div>
          </div>
          <p>
            <i class="fa-solid fa-truck-fast"></i>
            Add <strong><?= price($remaining) ?></strong> more for <strong>FREE delivery!</strong>
          </p>
        </div>
      <?php else: ?>
        <div class="delivery-progress delivery-progress--done">
          <i class="fa-solid fa-circle-check"></i>
          <strong>You qualify for FREE delivery!</strong>
        </div>
      <?php endif; ?>

      <!-- Cart Item List -->
      <div class="cart-list" id="cartList">
        <?php foreach ($cartItems as $item):
          $unit      = $item['discount_price'] ?: $item['price'];
          $rowTotal  = $unit * $item['quantity'];
          $hasDisc   = $item['discount_price'] && $item['discount_price'] < $item['price'];
          $imgSrc    = productImage($item['image']);
        ?>
        <div class="cart-item-card" data-cart-row data-cart-id="<?= $item['cart_id'] ?>">

          <!-- Image -->
          <a href="product.php?slug=<?= urlencode($item['slug']) ?>" class="cart-item__img-wrap">
            <img src="<?= htmlspecialchars($imgSrc) ?>"
                 alt="<?= htmlspecialchars($item['name']) ?>" loading="lazy"/>
          </a>

          <!-- Details -->
          <div class="cart-item__details">
            <span class="cart-item__cat"><?= htmlspecialchars($item['cat_name']) ?></span>
            <a href="product.php?slug=<?= urlencode($item['slug']) ?>">
              <h3 class="cart-item__name"><?= htmlspecialchars($item['name']) ?></h3>
            </a>

            <?php if ($item['requires_prescription']): ?>
              <span class="rx-pill"><i class="fa-solid fa-file-prescription"></i> Rx Required</span>
            <?php endif; ?>

            <!-- Price -->
            <div class="cart-item__price-row">
              <span class="cart-item__unit-price"><?= price($unit) ?> each</span>
              <?php if ($hasDisc): ?>
                <span class="cart-item__old-price"><?= price($item['price']) ?></span>
              <?php endif; ?>
            </div>

            <!-- Mobile: qty + total row -->
            <div class="cart-item__bottom">
              <!-- Qty controls -->
              <div class="cart-qty">
                <button class="qty-btn"
                        data-qty-action="dec"
                        data-cart-id="<?= $item['cart_id'] ?>"
                        aria-label="Decrease quantity">
                  <i class="fa-solid fa-minus"></i>
                </button>
                <span class="qty-value" data-qty-display><?= $item['quantity'] ?></span>
                <button class="qty-btn <?= $item['quantity'] >= $item['stock'] ? 'disabled' : '' ?>"
                        data-qty-action="inc"
                        data-cart-id="<?= $item['cart_id'] ?>"
                        aria-label="Increase quantity"
                        <?= $item['quantity'] >= $item['stock'] ? 'disabled' : '' ?>>
                  <i class="fa-solid fa-plus"></i>
                </button>
              </div>

              <!-- Row total -->
              <span class="cart-item__row-total" data-row-total>
                <?= price($rowTotal) ?>
              </span>

              <!-- Remove -->
              <button class="cart-item__remove"
                      data-qty-action="remove"
                      data-cart-id="<?= $item['cart_id'] ?>"
                      title="Remove item"
                      aria-label="Remove <?= htmlspecialchars($item['name']) ?>">
                <i class="fa-solid fa-trash-can"></i>
              </button>
            </div>

          </div><!-- /cart-item__details -->
        </div><!-- /cart-item-card -->
        <?php endforeach; ?>
      </div><!-- /cart-list -->

      <!-- Coupon Code -->
      <div class="coupon-box">
        <div class="coupon-box__inner">
          <i class="fa-solid fa-ticket"></i>
          <input type="text" id="couponInput" placeholder="Have a coupon code?" class="coupon-input"/>
          <button class="btn btn--outline btn--sm" id="applyCoupon">Apply</button>
        </div>
        <div id="couponMsg"></div>
      </div>

      <!-- Continue shopping link -->
      <div style="text-align:center;padding:10px 0">
        <a href="shop.php" class="continue-shopping">
          <i class="fa-solid fa-arrow-left"></i> Continue Shopping
        </a>
      </div>

    </div><!-- /cart-items-col -->

    <!-- ── RIGHT: Order Summary ──────────────────────────── -->
    <aside class="order-summary" id="orderSummary">
      <h3 class="order-summary__title">
        <i class="fa-solid fa-receipt"></i> Order Summary
      </h3>

      <div class="summary-rows">
        <div class="summary-row">
          <span>Subtotal (<?= count($cartItems) ?> items)</span>
          <span id="summarySubtotal"><?= price($subtotal) ?></span>
        </div>
        <?php if ($savedTotal > 0): ?>
        <div class="summary-row summary-row--save">
          <span><i class="fa-solid fa-tag"></i> You Save</span>
          <span id="summarySave">-<?= price($savedTotal) ?></span>
        </div>
        <?php endif; ?>
        <div class="summary-row" id="deliveryRow">
          <span>Delivery Charge</span>
          <span id="summaryDelivery">
            <?= $deliveryCharge > 0 ? price($deliveryCharge) : '<span class="free-badge">FREE</span>' ?>
          </span>
        </div>
        <div class="summary-row summary-row--total" id="totalRow">
          <span>Total</span>
          <span id="summaryTotal" data-cart-total><?= price($grandTotal) ?></span>
        </div>
      </div>

      <?php if ($subtotal < $freeDeliveryThreshold): ?>
        <p class="summary-delivery-note">
          <i class="fa-solid fa-info-circle"></i>
          Add <?= price($freeDeliveryThreshold - $subtotal) ?> more to get FREE delivery
        </p>
      <?php endif; ?>

      <!-- Checkout Button -->
      <?php if (isLoggedIn()): ?>
        <a href="checkout.php" class="btn btn--primary btn--full checkout-btn">
          <i class="fa-solid fa-lock"></i> Proceed to Checkout
        </a>
      <?php else: ?>
        <a href="login.php?redirect=checkout.php" class="btn btn--primary btn--full checkout-btn">
          <i class="fa-solid fa-right-to-bracket"></i> Login to Checkout
        </a>
        <p class="summary-login-note">
          <a href="register.php">New here? Create an account</a> for faster checkout & order tracking.
        </p>
      <?php endif; ?>

      <!-- Payment methods -->
      <div class="payment-methods">
        <p>We Accept</p>
        <div class="payment-icons">
          <span><i class="fa-solid fa-money-bill-wave"></i> COD</span>
          <span>bKash</span>
          <span>Nagad</span>
          <span><i class="fa-brands fa-cc-visa"></i></span>
          <span><i class="fa-brands fa-cc-mastercard"></i></span>
        </div>
      </div>

      <!-- Trust badges -->
      <div class="trust-badges">
        <div class="trust-badge">
          <i class="fa-solid fa-lock"></i>
          <span>Secure Checkout</span>
        </div>
        <div class="trust-badge">
          <i class="fa-solid fa-shield-halved"></i>
          <span>100% Genuine</span>
        </div>
        <div class="trust-badge">
          <i class="fa-solid fa-rotate-left"></i>
          <span>Easy Returns</span>
        </div>
      </div>

    </aside><!-- /order-summary -->

  </div><!-- /cart-layout -->
  <?php endif; ?>

</div><!-- /container -->

<?php require_once 'includes/footer.php'; ?>


<!-- ══════════════════════════════════════════════════════════
     CART PAGE STYLES
══════════════════════════════════════════════════════════ -->
<style>
/* Breadcrumb */
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--gray-200);padding:10px 0}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:.82rem;color:var(--text-muted)}
.breadcrumb-inner a{color:var(--green);font-weight:600}
.breadcrumb-inner a:hover{text-decoration:underline}
.breadcrumb-inner i.fa-chevron-right{font-size:.65rem;color:var(--gray-400)}
.breadcrumb-inner span{color:var(--text);font-weight:600}

/* ── Page wrap ── */
.cart-page { padding: 24px 0 48px; }

/* ── Empty Cart ── */
.cart-empty {
  text-align: center;
  padding: 60px 20px;
  background: var(--white);
  border-radius: var(--radius-lg);
  border: 1px dashed var(--gray-400);
  margin-top: 8px;
}
.cart-empty__icon {
  width: 80px; height: 80px;
  background: var(--green-light);
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 2rem; color: var(--green);
  margin: 0 auto 20px;
}
.cart-empty h2 { font-family: var(--font-head); font-size: 1.4rem; margin-bottom: 10px; }
.cart-empty p  { color: var(--text-muted); font-size: .9rem; margin-bottom: 24px; line-height: 1.7; }

/* ── Cart Layout ── */
.cart-layout {
  display: grid;
  grid-template-columns: 1fr;
  gap: 20px;
  align-items: start;
}

/* ── Cart Header ── */
.cart-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
}
.cart-header__title {
  font-family: var(--font-head);
  font-size: 1.1rem;
  font-weight: 700;
  display: flex; align-items: center; gap: 8px;
}
.cart-header__title i { color: var(--green); }
.cart-header__count {
  background: var(--green-light);
  color: var(--green);
  font-size: .75rem;
  font-weight: 800;
  padding: 3px 10px;
  border-radius: 999px;
}

/* ── Delivery Progress ── */
.delivery-progress {
  background: var(--white);
  border-radius: var(--radius);
  border: 1px solid var(--gray-200);
  padding: 12px 14px;
  margin-bottom: 14px;
}
.delivery-progress__bar {
  height: 6px;
  background: var(--gray-200);
  border-radius: 999px;
  overflow: hidden;
  margin-bottom: 8px;
}
.delivery-progress__fill {
  height: 100%;
  background: linear-gradient(90deg, var(--green), var(--green-mid));
  border-radius: 999px;
  transition: width .6s ease;
}
.delivery-progress p { font-size: .82rem; color: var(--text-muted); }
.delivery-progress p strong { color: var(--text); }
.delivery-progress p i { color: var(--green); margin-right: 4px; }
.delivery-progress--done {
  background: var(--green-light);
  border-color: var(--green);
  color: var(--green);
  display: flex; align-items: center; gap: 8px;
  font-size: .85rem;
}
.delivery-progress--done i { font-size: 1.1rem; }

/* ── Cart Item Card ── */
.cart-list { display: flex; flex-direction: column; gap: 10px; margin-bottom: 14px; }

.cart-item-card {
  background: var(--white);
  border-radius: var(--radius);
  border: 1px solid var(--gray-200);
  padding: 14px;
  display: flex;
  gap: 12px;
  align-items: flex-start;
  transition: border-color var(--transition), box-shadow var(--transition);
}
.cart-item-card:hover { border-color: var(--green-mid); box-shadow: var(--shadow-sm); }

/* Removing animation */
.cart-item-card.removing {
  opacity: 0;
  transform: translateX(-20px);
  transition: opacity .3s ease, transform .3s ease;
}

.cart-item__img-wrap {
  width: 80px; height: 80px;
  flex-shrink: 0;
  background: var(--gray-100);
  border-radius: var(--radius-sm);
  overflow: hidden;
  display: flex; align-items: center; justify-content: center;
}
.cart-item__img-wrap img { width: 100%; height: 100%; object-fit: contain; padding: 6px; }

.cart-item__details { flex: 1; min-width: 0; }
.cart-item__cat {
  font-size: .7rem; font-weight: 700; color: var(--green);
  text-transform: uppercase; letter-spacing: .05em;
}
.cart-item__name {
  font-family: var(--font-head);
  font-size: .9rem; font-weight: 700;
  color: var(--text);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  margin: 2px 0 4px;
}
.cart-item__name:hover { color: var(--green); }

.rx-pill {
  display: inline-flex; align-items: center; gap: 4px;
  background: var(--accent-light); color: var(--accent);
  font-size: .68rem; font-weight: 700;
  padding: 2px 8px; border-radius: 999px;
  margin-bottom: 4px;
}
.cart-item__price-row {
  display: flex; align-items: center; gap: 8px;
  margin-bottom: 8px;
}
.cart-item__unit-price { font-size: .82rem; color: var(--text-muted); }
.cart-item__old-price  { font-size: .78rem; color: var(--gray-400); text-decoration: line-through; }

/* Bottom row: qty + total + remove */
.cart-item__bottom {
  display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
}

/* Qty controls */
.cart-qty {
  display: flex; align-items: center;
  border: 1.5px solid var(--gray-200);
  border-radius: var(--radius-sm);
  overflow: hidden;
  height: 34px;
}
.cart-qty .qty-btn {
  width: 32px; height: 100%;
  background: var(--gray-50); border: none;
  color: var(--text); font-size: .8rem;
  cursor: pointer; transition: background var(--transition);
  display: flex; align-items: center; justify-content: center;
}
.cart-qty .qty-btn:hover:not(.disabled) { background: var(--green-light); color: var(--green); }
.cart-qty .qty-btn.disabled { opacity: .4; cursor: not-allowed; }
.qty-value {
  min-width: 34px; height: 100%;
  display: flex; align-items: center; justify-content: center;
  font-size: .9rem; font-weight: 700; color: var(--text);
  border-left: 1px solid var(--gray-200);
  border-right: 1px solid var(--gray-200);
  padding: 0 4px;
}
.cart-item__row-total {
  font-family: var(--font-head);
  font-size: .95rem; font-weight: 700;
  color: var(--green); margin-left: auto;
}
.cart-item__remove {
  background: none; border: none;
  color: var(--gray-400);
  cursor: pointer; font-size: .85rem;
  padding: 6px;
  border-radius: var(--radius-sm);
  transition: color var(--transition), background var(--transition);
}
.cart-item__remove:hover { color: var(--red); background: #fce8e8; }

/* ── Coupon Box ── */
.coupon-box {
  background: var(--white);
  border-radius: var(--radius);
  border: 1px dashed var(--green);
  padding: 14px;
  margin-bottom: 14px;
}
.coupon-box__inner {
  display: flex; align-items: center; gap: 8px;
}
.coupon-box__inner i { color: var(--green); font-size: 1.1rem; flex-shrink: 0; }
.coupon-input {
  flex: 1;
  border: none; outline: none;
  font-size: .88rem; color: var(--text);
  background: transparent;
  font-family: var(--font-body);
}
.coupon-input::placeholder { color: var(--gray-400); }
#couponMsg { margin-top: 8px; font-size: .82rem; }
#couponMsg.success { color: var(--green); font-weight: 700; }
#couponMsg.error   { color: var(--red); }

.continue-shopping {
  font-size: .85rem; color: var(--green); font-weight: 700;
  display: inline-flex; align-items: center; gap: 6px;
}
.continue-shopping:hover { color: var(--green-dark); }

/* ── Order Summary ── */
.order-summary {
  background: var(--white);
  border-radius: var(--radius-lg);
  border: 1px solid var(--gray-200);
  padding: 20px;
  position: sticky;
  top: calc(var(--header-h) + 16px);
}
.order-summary__title {
  font-family: var(--font-head);
  font-size: 1rem; font-weight: 700;
  margin-bottom: 16px;
  display: flex; align-items: center; gap: 8px;
  color: var(--text);
}
.order-summary__title i { color: var(--green); }

.summary-rows { margin-bottom: 16px; }
.summary-row {
  display: flex; justify-content: space-between; align-items: center;
  padding: 9px 0;
  border-bottom: 1px solid var(--gray-100);
  font-size: .9rem;
}
.summary-row span:first-child { color: var(--text-muted); }
.summary-row span:last-child  { font-weight: 700; color: var(--text); }
.summary-row--save span:first-child { color: var(--green); }
.summary-row--save span:last-child  { color: var(--green); }
.summary-row--total {
  border-bottom: none;
  padding-top: 14px; margin-top: 4px;
  border-top: 2px solid var(--gray-200);
}
.summary-row--total span:first-child { font-size: 1rem; font-weight: 700; color: var(--text); }
.summary-row--total span:last-child  { font-size: 1.15rem; font-weight: 800; color: var(--green); }
.free-badge {
  background: var(--green-light); color: var(--green);
  font-size: .75rem; font-weight: 800;
  padding: 2px 10px; border-radius: 999px;
}
.summary-delivery-note {
  font-size: .78rem; color: var(--text-muted);
  background: var(--gray-50);
  border-radius: var(--radius-sm);
  padding: 8px 10px; margin-bottom: 14px;
  display: flex; gap: 6px; align-items: flex-start;
}
.summary-delivery-note i { color: var(--green); flex-shrink: 0; margin-top: 2px; }
.summary-login-note {
  text-align: center; font-size: .78rem;
  color: var(--text-muted); margin-top: 8px;
}
.summary-login-note a { color: var(--green); font-weight: 700; }

.checkout-btn {
  height: 50px; font-size: 1rem;
  margin-bottom: 12px;
  box-shadow: 0 4px 16px rgba(27,138,76,.3);
}
.checkout-btn:hover { box-shadow: 0 6px 24px rgba(27,138,76,.4); transform: translateY(-1px); }

/* Payment methods */
.payment-methods {
  text-align: center; border-top: 1px solid var(--gray-100);
  padding-top: 12px; margin-bottom: 14px;
}
.payment-methods p { font-size: .72rem; color: var(--text-muted); margin-bottom: 6px; }
.payment-icons {
  display: flex; justify-content: center; gap: 6px; flex-wrap: wrap;
}
.payment-icons span {
  background: var(--gray-100); color: var(--text);
  font-size: .72rem; font-weight: 700;
  padding: 4px 8px; border-radius: 4px;
}
.payment-icons i { font-size: .9rem; }

/* Trust badges */
.trust-badges {
  display: flex; justify-content: space-around;
  border-top: 1px solid var(--gray-100); padding-top: 12px;
}
.trust-badge {
  display: flex; flex-direction: column; align-items: center; gap: 4px;
  font-size: .68rem; color: var(--text-muted);
}
.trust-badge i { font-size: 1.1rem; color: var(--green); }

/* ── RESPONSIVE ── */
@media (min-width: 900px) {
  .cart-layout { grid-template-columns: 1fr 360px; gap: 24px; }
  .cart-item__img-wrap { width: 90px; height: 90px; }
  .cart-item__name { font-size: .95rem; white-space: normal; }
}
@media (min-width: 1024px) {
  .cart-layout { grid-template-columns: 1fr 380px; }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {

  // ── Qty +/- and Remove (delegated) ────────────────────────
  document.getElementById('cartList')?.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-qty-action]');
    if (!btn || btn.disabled || btn.classList.contains('disabled')) return;

    const action = btn.dataset.qtyAction;
    const cartId = btn.dataset.cartId;
    const row    = btn.closest('[data-cart-row]');

    // Optimistic: disable row buttons
    row?.querySelectorAll('[data-qty-action]').forEach(b => b.disabled = true);

    try {
      const res  = await fetch('/medishop/includes/cart_action.php', {
        method:  'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body:    `action=${action}&cart_id=${cartId}`
      });
      const data = await res.json();

      if (!data.success) {
        window.showToast?.(data.message || 'Error', 'error');
        row?.querySelectorAll('[data-qty-action]').forEach(b => b.disabled = false);
        return;
      }

      if (action === 'remove' || data.qty === 0) {
        // Animate out then remove
        row?.classList.add('removing');
        setTimeout(() => {
          row?.remove();
          checkEmptyCart();
        }, 320);
      } else {
        // Update qty display
        const qtyEl = row?.querySelector('[data-qty-display]');
        if (qtyEl) qtyEl.textContent = data.qty;

        // Update row total
        const rtEl = row?.querySelector('[data-row-total]');
        if (rtEl) rtEl.textContent = data.row_total;

        // Re-enable buttons
        row?.querySelectorAll('[data-qty-action]').forEach(b => b.disabled = false);

        // Disable + if at max (we don't have stock here, so rely on server)
        if (data.qty_maxed) {
          row?.querySelector('[data-qty-action="inc"]')?.classList.add('disabled');
        }
      }

      // Update summary total
      const totalEl = document.getElementById('summaryTotal');
      if (totalEl && data.cart_total) totalEl.textContent = data.cart_total;

      // Update subtotal (approximate without server round-trip)
      updateCartBadges(data.cart_count);

    } catch (err) {
      console.error(err);
      row?.querySelectorAll('[data-qty-action]').forEach(b => b.disabled = false);
    }
  });

  // ── Check if cart is now empty ────────────────────────────
  function checkEmptyCart() {
    const list = document.getElementById('cartList');
    if (list && list.children.length === 0) {
      location.reload();   // reload to show empty state
    }
  }

  // ── Update cart badge in header ───────────────────────────
  function updateCartBadges(count) {
    document.querySelectorAll('.cart-badge').forEach(b => {
      b.textContent = count;
      b.style.display = count > 0 ? '' : 'none';
    });
  }

  // ── Coupon code ───────────────────────────────────────────
  const VALID_COUPONS = {
    'MEDI10':  { discount: 10, type: 'percent',  label: '10% discount applied!' },
    'SAVE50':  { discount: 50, type: 'fixed',    label: '৳50 discount applied!' },
    'HEALTH5': { discount: 5,  type: 'percent',  label: '5% discount applied!' },
  };

  document.getElementById('applyCoupon')?.addEventListener('click', () => {
    const code    = document.getElementById('couponInput')?.value.trim().toUpperCase();
    const msgEl   = document.getElementById('couponMsg');
    if (!msgEl) return;

    if (!code) {
      msgEl.className = 'error';
      msgEl.textContent = 'Please enter a coupon code.';
      return;
    }

    const coupon = VALID_COUPONS[code];
    if (coupon) {
      msgEl.className = 'success';
      msgEl.innerHTML = `<i class="fa-solid fa-circle-check"></i> ${coupon.label}`;
    } else {
      msgEl.className = 'error';
      msgEl.innerHTML = `<i class="fa-solid fa-circle-xmark"></i> Invalid or expired coupon code.`;
    }
  });

  // Allow pressing Enter in coupon input
  document.getElementById('couponInput')?.addEventListener('keydown', e => {
    if (e.key === 'Enter') document.getElementById('applyCoupon')?.click();
  });

});
</script>
