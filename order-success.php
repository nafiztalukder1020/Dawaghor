<?php
// ============================================================
//  order-success.php — Order Confirmation Page
// ============================================================
$pageTitle = 'Order Confirmed!';
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) { redirect('login.php'); }

$orderId = (int)($_SESSION['last_order_id'] ?? 0);
if (!$orderId) { redirect('account.php'); }

// Clear last_order_id so user can't refresh and see it again
unset($_SESSION['last_order_id']);

$uid = (int)$_SESSION['user']['id'];

// Fetch order
$order = $conn->query(
    "SELECT * FROM orders WHERE id={$orderId} AND user_id={$uid}"
)->fetch_assoc();
if (!$order) { redirect('account.php'); }

// Fetch order items
$items = $conn->query(
    "SELECT oi.*, p.image, p.slug FROM order_items oi
     LEFT JOIN products p ON p.id=oi.product_id
     WHERE oi.order_id={$orderId}"
)->fetch_all(MYSQLI_ASSOC);

$paymentLabels = [
    'cod'   => 'Cash on Delivery',
    'bkash' => 'bKash',
    'nagad' => 'Nagad',
    'card'  => 'Credit/Debit Card',
];

require_once 'includes/header.php';
?>

<!-- Step indicator -->
<div class="checkout-steps">
  <div class="container">
    <div class="steps-row">
      <div class="step done"><div class="step__circle"><i class="fa-solid fa-cart-shopping"></i></div><span>Cart</span></div>
      <div class="step__line done"></div>
      <div class="step done"><div class="step__circle"><i class="fa-solid fa-file-lines"></i></div><span>Checkout</span></div>
      <div class="step__line done"></div>
      <div class="step active"><div class="step__circle"><i class="fa-solid fa-circle-check"></i></div><span>Confirmed</span></div>
    </div>
  </div>
</div>

<div class="container success-page">

  <!-- Success hero -->
  <div class="success-hero">
    <div class="success-hero__anim">
      <div class="success-circle">
        <i class="fa-solid fa-circle-check"></i>
      </div>
    </div>
    <h1>Order Placed Successfully! 🎉</h1>
    <p>Thank you, <strong><?= htmlspecialchars($order['customer_name']) ?></strong>! Your order has been received and is being processed.</p>
    <div class="order-id-badge">
      Order ID: <strong>#<?= str_pad($orderId, 6, '0', STR_PAD_LEFT) ?></strong>
    </div>
  </div>

  <div class="success-layout">

    <!-- Order Details -->
    <div class="success-main">

      <!-- Order Info Card -->
      <div class="success-card">
        <h3 class="success-card__title"><i class="fa-solid fa-circle-info"></i> Order Information</h3>
        <div class="info-grid">
          <div class="info-item">
            <span class="info-label"><i class="fa-solid fa-hashtag"></i> Order ID</span>
            <span class="info-value">#<?= str_pad($orderId, 6, '0', STR_PAD_LEFT) ?></span>
          </div>
          <div class="info-item">
            <span class="info-label"><i class="fa-solid fa-calendar"></i> Order Date</span>
            <span class="info-value"><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></span>
          </div>
          <div class="info-item">
            <span class="info-label"><i class="fa-solid fa-credit-card"></i> Payment</span>
            <span class="info-value"><?= htmlspecialchars($paymentLabels[$order['payment_method']] ?? $order['payment_method']) ?></span>
          </div>
          <div class="info-item">
            <span class="info-label"><i class="fa-solid fa-truck-fast"></i> Status</span>
            <span class="info-value status status--pending">Pending</span>
          </div>
          <div class="info-item">
            <span class="info-label"><i class="fa-solid fa-location-dot"></i> Deliver To</span>
            <span class="info-value"><?= htmlspecialchars($order['address']) ?></span>
          </div>
          <div class="info-item">
            <span class="info-label"><i class="fa-solid fa-phone"></i> Phone</span>
            <span class="info-value"><?= htmlspecialchars($order['phone']) ?></span>
          </div>
        </div>
      </div>

      <!-- Ordered Items -->
      <div class="success-card">
        <h3 class="success-card__title"><i class="fa-solid fa-box"></i> Ordered Items</h3>
        <div class="ordered-items">
          <?php foreach ($items as $item):
            $imgSrc = productImage($item['image'] ?? 'default.png');
          ?>
          <div class="ordered-item">
            <div class="ordered-item__img">
              <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($item['name']) ?>"/>
            </div>
            <div class="ordered-item__info">
              <span class="ordered-item__name"><?= htmlspecialchars($item['name']) ?></span>
              <span class="ordered-item__meta">Qty: <?= $item['quantity'] ?> &times; <?= price($item['price']) ?></span>
            </div>
            <span class="ordered-item__total"><?= price($item['price'] * $item['quantity']) ?></span>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- Total summary -->
        <div class="items-total-box">
          <div class="items-total-row">
            <span>Subtotal</span>
            <span><?= price($order['total'] - ($order['total'] >= 500 ? 0 : 60)) ?></span>
          </div>
          <div class="items-total-row">
            <span>Delivery</span>
            <span><?= $order['total'] >= 560 ? price(60) : '<span class="free-tag">FREE</span>' ?></span>
          </div>
          <div class="items-total-row grand">
            <span>Total Paid</span>
            <span><?= price($order['total']) ?></span>
          </div>
        </div>
      </div>

      <!-- Payment Instructions (if not COD) -->
      <?php if ($order['payment_method'] !== 'cod'): ?>
      <div class="success-card payment-instr-card">
        <h3 class="success-card__title"><i class="fa-solid fa-circle-info"></i> Payment Instructions</h3>
        <?php if ($order['payment_method'] === 'bkash'): ?>
          <p>Please send <strong><?= price($order['total']) ?></strong> to bKash merchant: <strong>01700-000000</strong></p>
          <p>Reference: <strong>#<?= str_pad($orderId, 6, '0', STR_PAD_LEFT) ?></strong></p>
        <?php elseif ($order['payment_method'] === 'nagad'): ?>
          <p>Please send <strong><?= price($order['total']) ?></strong> to Nagad merchant: <strong>01700-000001</strong></p>
          <p>Reference: <strong>#<?= str_pad($orderId, 6, '0', STR_PAD_LEFT) ?></strong></p>
        <?php elseif ($order['payment_method'] === 'card'): ?>
          <p>Please complete your card payment. Our team will contact you to process the payment securely.</p>
        <?php endif; ?>
      </div>
      <?php endif; ?>

    </div>

    <!-- Right: What's Next -->
    <aside class="success-aside">

      <!-- What happens next -->
      <div class="success-card">
        <h3 class="success-card__title"><i class="fa-solid fa-list-check"></i> What Happens Next?</h3>
        <div class="next-steps">
          <div class="next-step active">
            <div class="next-step__dot"><i class="fa-solid fa-circle-check"></i></div>
            <div><strong>Order Placed</strong><p>We've received your order</p></div>
          </div>
          <div class="next-step">
            <div class="next-step__dot pending"><span>2</span></div>
            <div><strong>Processing</strong><p>Our pharmacists are preparing your order</p></div>
          </div>
          <div class="next-step">
            <div class="next-step__dot pending"><span>3</span></div>
            <div><strong>Shipped</strong><p>Your order is on the way</p></div>
          </div>
          <div class="next-step">
            <div class="next-step__dot pending"><span>4</span></div>
            <div><strong>Delivered</strong><p>Delivered to your doorstep</p></div>
          </div>
        </div>
      </div>

      <!-- Need help -->
      <div class="success-card help-card">
        <h3 class="success-card__title"><i class="fa-solid fa-headset"></i> Need Help?</h3>
        <p>If you have any questions about your order, contact us:</p>
        <a href="tel:01700000000" class="help-link"><i class="fa-solid fa-phone"></i> 01700-000000</a>
        <a href="mailto:support@medishop.com" class="help-link"><i class="fa-solid fa-envelope"></i> support@medishop.com</a>
      </div>

      <!-- Action buttons -->
      <div class="success-actions">
        <a href="account.php" class="btn btn--primary btn--full">
          <i class="fa-solid fa-box"></i> Track My Order
        </a>
        <a href="shop.php" class="btn btn--outline btn--full" style="margin-top:10px">
          <i class="fa-solid fa-pills"></i> Continue Shopping
        </a>
      </div>

    </aside>
  </div>

</div>

<?php require_once 'includes/footer.php'; ?>

<style>
.checkout-steps{background:var(--white);border-bottom:1px solid var(--gray-200);padding:14px 0}
.steps-row{display:flex;align-items:center;justify-content:center;max-width:480px;margin:0 auto}
.step{display:flex;flex-direction:column;align-items:center;gap:5px;font-size:.72rem;font-weight:700;color:var(--gray-400)}
.step__circle{width:36px;height:36px;border-radius:50%;background:var(--gray-200);color:var(--gray-600);display:flex;align-items:center;justify-content:center;font-size:.9rem}
.step.done .step__circle{background:var(--green-light);color:var(--green)}
.step.active .step__circle{background:var(--green);color:var(--white);box-shadow:0 4px 12px rgba(27,138,76,.3)}
.step.done span,.step.active span{color:var(--green)}
.step__line{flex:1;height:2px;background:var(--gray-200);margin:0 6px;margin-bottom:18px}
.step__line.done{background:var(--green)}

.success-page{padding:24px 0 48px}

/* Hero */
.success-hero{text-align:center;padding:32px 20px 24px}
.success-hero__anim{margin-bottom:20px}
.success-circle{width:80px;height:80px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:2.5rem;color:var(--green);margin:0 auto;animation:popIn .5s cubic-bezier(.175,.885,.32,1.275)}
@keyframes popIn{from{transform:scale(0);opacity:0}to{transform:scale(1);opacity:1}}
.success-hero h1{font-family:var(--font-head);font-size:1.5rem;font-weight:700;margin-bottom:10px;color:var(--text)}
.success-hero p{color:var(--text-muted);font-size:.92rem;margin-bottom:16px;line-height:1.6}
.order-id-badge{display:inline-flex;align-items:center;gap:6px;background:var(--green-light);color:var(--green-dark);font-size:.88rem;font-weight:700;padding:8px 20px;border-radius:999px;border:1px solid var(--green-mid)}

/* Layout */
.success-layout{display:grid;grid-template-columns:1fr;gap:20px;align-items:start}

/* Cards */
.success-card{background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);padding:20px;margin-bottom:16px}
.success-card:last-child{margin-bottom:0}
.success-card__title{font-family:var(--font-head);font-size:.95rem;font-weight:700;display:flex;align-items:center;gap:8px;margin-bottom:16px;color:var(--text)}
.success-card__title i{color:var(--green)}

/* Info grid */
.info-grid{display:grid;grid-template-columns:1fr;gap:10px}
.info-item{display:flex;flex-direction:column;gap:3px;padding:10px;background:var(--gray-50);border-radius:var(--radius-sm)}
.info-label{font-size:.75rem;color:var(--text-muted);display:flex;align-items:center;gap:5px}
.info-label i{color:var(--green)}
.info-value{font-size:.88rem;font-weight:700;color:var(--text)}

/* Ordered items */
.ordered-items{display:flex;flex-direction:column;gap:10px;margin-bottom:16px}
.ordered-item{display:flex;align-items:center;gap:10px}
.ordered-item__img{width:50px;height:50px;background:var(--gray-100);border-radius:var(--radius-sm);overflow:hidden;flex-shrink:0}
.ordered-item__img img{width:100%;height:100%;object-fit:contain;padding:4px}
.ordered-item__info{flex:1}
.ordered-item__name{display:block;font-size:.88rem;font-weight:700;color:var(--text)}
.ordered-item__meta{font-size:.78rem;color:var(--text-muted)}
.ordered-item__total{font-size:.92rem;font-weight:700;color:var(--green);flex-shrink:0}

/* Items total box */
.items-total-box{background:var(--gray-50);border-radius:var(--radius);padding:14px;display:flex;flex-direction:column;gap:8px}
.items-total-row{display:flex;justify-content:space-between;font-size:.85rem;color:var(--text-muted)}
.items-total-row span:last-child{font-weight:700;color:var(--text)}
.items-total-row.grand{padding-top:10px;border-top:1px solid var(--gray-200);margin-top:4px}
.items-total-row.grand span:first-child{font-weight:700;color:var(--text)}
.items-total-row.grand span:last-child{font-size:1.05rem;font-weight:800;color:var(--green)}
.free-tag{background:var(--green-light);color:var(--green);font-size:.72rem;font-weight:800;padding:2px 7px;border-radius:999px}

/* Payment instructions */
.payment-instr-card{background:var(--green-light);border-color:var(--green-mid)}
.payment-instr-card p{font-size:.88rem;color:var(--green-dark);line-height:1.6;margin-bottom:6px}

/* What's next */
.next-steps{display:flex;flex-direction:column;gap:0}
.next-step{display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-left:2px solid var(--gray-200);margin-left:11px;padding-left:20px;position:relative}
.next-step:last-child{border-left-color:transparent}
.next-step__dot{position:absolute;left:-12px;width:22px;height:22px;border-radius:50%;background:var(--gray-200);display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700;color:var(--gray-600)}
.next-step.active .next-step__dot{background:var(--green);color:var(--white);font-size:.9rem}
.next-step.active{border-left-color:var(--green)}
.next-step__dot.pending{background:var(--gray-200)}
.next-step strong{display:block;font-size:.88rem;font-weight:700;color:var(--text)}
.next-step p{font-size:.78rem;color:var(--text-muted);margin:2px 0 0;line-height:1.4}

/* Help */
.help-card p{font-size:.85rem;color:var(--text-muted);margin-bottom:12px}
.help-link{display:flex;align-items:center;gap:8px;font-size:.88rem;font-weight:700;color:var(--green);margin-bottom:8px}
.help-link:hover{text-decoration:underline}
.help-link i{width:16px;text-align:center}

.success-actions{margin-top:4px}

@media(min-width:640px){.info-grid{grid-template-columns:1fr 1fr}}
@media(min-width:900px){.success-layout{grid-template-columns:1fr 320px;gap:24px}}
@media(min-width:1024px){.success-layout{grid-template-columns:1fr 360px}}
</style>
