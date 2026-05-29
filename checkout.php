<?php
// ============================================================
//  checkout.php — MediShop Checkout Page
// ============================================================
$pageTitle = 'Checkout';
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) { redirect('login.php?redirect=checkout.php'); }

$uid = (int)$_SESSION['user']['id'];

// Fetch cart
$stmt = $conn->prepare(
    "SELECT c.id AS cart_id, c.quantity,
            p.id, p.name, p.slug, p.image,
            p.price, p.discount_price, p.stock, p.requires_prescription
     FROM cart c JOIN products p ON p.id = c.product_id
     WHERE c.user_id = ? ORDER BY c.added_at DESC"
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$cartItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if (empty($cartItems)) { redirect('cart.php'); }

// Totals
$subtotal = 0;
foreach ($cartItems as $item) {
    $subtotal += ($item['discount_price'] ?: $item['price']) * $item['quantity'];
}
$deliveryCharge = $subtotal >= 500 ? 0 : 60;
$grandTotal     = $subtotal + $deliveryCharge;

// User data
$userData = $conn->query("SELECT * FROM users WHERE id={$uid}")->fetch_assoc();

$errors = [];
$form   = [
    'name'    => $userData['name']    ?? '',
    'phone'   => $userData['phone']   ?? '',
    'address' => $userData['address'] ?? '',
    'city'    => '',
    'note'    => '',
    'payment' => 'cod',
];

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['name']    = trim($_POST['name']    ?? '');
    $form['phone']   = trim($_POST['phone']   ?? '');
    $form['address'] = trim($_POST['address'] ?? '');
    $form['city']    = trim($_POST['city']    ?? '');
    $form['note']    = trim($_POST['note']    ?? '');
    $form['payment'] = trim($_POST['payment'] ?? 'cod');

    if (strlen($form['name'])    < 2)  $errors['name']    = 'Full name is required.';
    if (!preg_match('/^01[0-9]{9}$/', $form['phone']))
                                       $errors['phone']   = 'Enter a valid 11-digit phone number.';
    if (strlen($form['address']) < 10) $errors['address'] = 'Please enter your full address.';
    if (!$form['city'])                $errors['city']    = 'Please select your city/district.';
    if (!in_array($form['payment'], ['cod','bkash','nagad','card']))
                                       $errors['payment'] = 'Select a payment method.';

    if (empty($errors)) {
        foreach ($cartItems as $item) {
            if ($item['quantity'] > $item['stock']) {
                $errors['stock'] = htmlspecialchars($item['name']) . ' is out of stock.';
                break;
            }
        }
    }

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $nE = $conn->real_escape_string($form['name']);
            $pH = $conn->real_escape_string($form['phone']);
            $aD = $conn->real_escape_string($form['address'].', '.$form['city']);
            $nO = $conn->real_escape_string($form['note']);
            $pY = $conn->real_escape_string($form['payment']);

            $conn->query("INSERT INTO orders (user_id,customer_name,phone,address,total,payment_method,note)
                          VALUES ({$uid},'{$nE}','{$pH}','{$aD}',{$grandTotal},'{$pY}','{$nO}')");
            $orderId = $conn->insert_id;

            foreach ($cartItems as $item) {
                $pid = (int)$item['id'];
                $qty = (int)$item['quantity'];
                $nm  = $conn->real_escape_string($item['name']);
                $pr  = (float)($item['discount_price'] ?: $item['price']);
                $conn->query("INSERT INTO order_items (order_id,product_id,name,price,quantity) VALUES ({$orderId},{$pid},'{$nm}',{$pr},{$qty})");
                $conn->query("UPDATE products SET stock=stock-{$qty} WHERE id={$pid}");
            }
            $conn->query("DELETE FROM cart WHERE user_id={$uid}");
            $conn->commit();
            $_SESSION['last_order_id'] = $orderId;
            redirect('order-success.php');
        } catch (Exception $e) {
            $conn->rollback();
            $errors['general'] = 'Order placement failed. Please try again.';
        }
    }
}

$districts = ['Barisal','Bhola','Bogra','Brahmanbaria','Chandpur','Chittagong',
              'Comilla','Cox\'s Bazar','Dhaka','Dinajpur','Faridpur','Feni',
              'Gaibandha','Gazipur','Habiganj','Jamalpur','Jessore','Jhalokati',
              'Jhenaidah','Joypurhat','Khagrachhari','Khulna','Kishoreganj',
              'Kurigram','Kushtia','Lakshmipur','Lalmonirhat','Manikganj',
              'Meherpur','Moulvibazar','Munshiganj','Mymensingh','Naogaon',
              'Narail','Narayanganj','Narsingdi','Natore','Netrokona',
              'Nilphamari','Noakhali','Pabna','Panchagarh','Patuakhali',
              'Pirojpur','Rajshahi','Rangamati','Rangpur','Satkhira',
              'Sherpur','Sirajganj','Sunamganj','Sylhet','Tangail',
              'Thakurgaon','Other'];
sort($districts);

require_once 'includes/header.php';
?>

<div class="breadcrumb-bar">
  <div class="container breadcrumb-inner">
    <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <a href="cart.php">Cart</a>
    <i class="fa-solid fa-chevron-right"></i>
    <span>Checkout</span>
  </div>
</div>

<div class="checkout-steps">
  <div class="container">
    <div class="steps-row">
      <div class="step done"><div class="step__circle"><i class="fa-solid fa-cart-shopping"></i></div><span>Cart</span></div>
      <div class="step__line done"></div>
      <div class="step active"><div class="step__circle"><i class="fa-solid fa-file-lines"></i></div><span>Checkout</span></div>
      <div class="step__line"></div>
      <div class="step"><div class="step__circle"><i class="fa-solid fa-circle-check"></i></div><span>Confirmed</span></div>
    </div>
  </div>
</div>

<div class="container checkout-page">
  <?php if (!empty($errors['general'])): ?><div class="alert alert-error"><?= $errors['general'] ?></div><?php endif; ?>
  <?php if (!empty($errors['stock'])): ?><div class="alert alert-error"><?= $errors['stock'] ?></div><?php endif; ?>

  <form method="POST" action="checkout.php" id="checkoutForm">
  <div class="checkout-layout">

    <div class="checkout-left">

      <!-- Delivery -->
      <div class="checkout-section">
        <h3 class="checkout-section__title">
          <span class="section-num">1</span>
          <i class="fa-solid fa-location-dot"></i> Delivery Information
        </h3>

        <div class="form-row-2">
          <div class="form-group">
            <label>Full Name *</label>
            <input type="text" name="name" class="form-control <?= isset($errors['name'])?'error':'' ?>"
                   placeholder="Recipient full name" value="<?= htmlspecialchars($form['name']) ?>" required/>
            <?php if (isset($errors['name'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['name'] ?></span><?php endif; ?>
          </div>
          <div class="form-group">
            <label>Phone Number *</label>
            <div class="phone-input-wrap">
              <span class="phone-prefix">+880</span>
              <input type="tel" name="phone" class="form-control <?= isset($errors['phone'])?'error':'' ?>"
                     placeholder="01XXXXXXXXX" value="<?= htmlspecialchars($form['phone']) ?>" maxlength="11" required/>
            </div>
            <?php if (isset($errors['phone'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['phone'] ?></span><?php endif; ?>
          </div>
        </div>

        <div class="form-group">
          <label>Full Address *</label>
          <textarea name="address" class="form-control <?= isset($errors['address'])?'error':'' ?>"
                    rows="3" placeholder="House/Flat no, Road, Area, Thana…" required><?= htmlspecialchars($form['address']) ?></textarea>
          <?php if (isset($errors['address'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['address'] ?></span><?php endif; ?>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label>District / City *</label>
            <select name="city" class="form-control <?= isset($errors['city'])?'error':'' ?>" required>
              <option value="">— Select District —</option>
              <?php foreach ($districts as $d): ?>
                <option value="<?= $d ?>" <?= $form['city']===$d?'selected':'' ?>><?= $d ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (isset($errors['city'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['city'] ?></span><?php endif; ?>
          </div>
          <div class="form-group">
            <label>Country</label>
            <input type="text" class="form-control" value="Bangladesh" readonly style="background:var(--gray-50);color:var(--text-muted)"/>
          </div>
        </div>

        <div class="form-group">
          <label>Order Note <small style="font-weight:400;color:var(--text-muted)">(optional)</small></label>
          <textarea name="note" class="form-control" rows="2" placeholder="Special delivery instructions…"><?= htmlspecialchars($form['note']) ?></textarea>
        </div>
      </div>

      <!-- Payment -->
      <div class="checkout-section">
        <h3 class="checkout-section__title">
          <span class="section-num">2</span>
          <i class="fa-solid fa-credit-card"></i> Payment Method
        </h3>

        <div class="payment-options">
          <label class="payment-option <?= $form['payment']==='cod'?'active':'' ?>">
            <input type="radio" name="payment" value="cod" <?= $form['payment']==='cod'?'checked':'' ?>/>
            <div class="payment-option__icon" style="background:#2e7d32"><i class="fa-solid fa-money-bill-wave"></i></div>
            <div class="payment-option__info"><strong>Cash on Delivery</strong><span>Pay when you receive your order</span></div>
            <div class="payment-option__check"><i class="fa-solid fa-circle-check"></i></div>
          </label>

          <label class="payment-option <?= $form['payment']==='bkash'?'active':'' ?>">
            <input type="radio" name="payment" value="bkash" <?= $form['payment']==='bkash'?'checked':'' ?>/>
            <div class="payment-option__icon" style="background:#e2136e"><span style="font-weight:800">bK</span></div>
            <div class="payment-option__info"><strong>bKash</strong><span>Pay via bKash mobile banking</span></div>
            <div class="payment-option__check"><i class="fa-solid fa-circle-check"></i></div>
          </label>

          <label class="payment-option <?= $form['payment']==='nagad'?'active':'' ?>">
            <input type="radio" name="payment" value="nagad" <?= $form['payment']==='nagad'?'checked':'' ?>/>
            <div class="payment-option__icon" style="background:#f6821f"><span style="font-weight:800">NG</span></div>
            <div class="payment-option__info"><strong>Nagad</strong><span>Pay via Nagad mobile banking</span></div>
            <div class="payment-option__check"><i class="fa-solid fa-circle-check"></i></div>
          </label>

          <label class="payment-option <?= $form['payment']==='card'?'active':'' ?>">
            <input type="radio" name="payment" value="card" <?= $form['payment']==='card'?'checked':'' ?>/>
            <div class="payment-option__icon" style="background:#1a1f71;font-size:1.3rem"><i class="fa-brands fa-cc-visa"></i></div>
            <div class="payment-option__info"><strong>Credit / Debit Card</strong><span>Visa, Mastercard accepted</span></div>
            <div class="payment-option__check"><i class="fa-solid fa-circle-check"></i></div>
          </label>
        </div>

        <div class="payment-instructions" id="instr-bkash" style="display:none">
          <i class="fa-solid fa-circle-info"></i>
          <div><strong>bKash Instructions:</strong><p>Send to: <strong>01700-000000</strong> (Merchant). Use order number as reference.</p></div>
        </div>
        <div class="payment-instructions" id="instr-nagad" style="display:none">
          <i class="fa-solid fa-circle-info"></i>
          <div><strong>Nagad Instructions:</strong><p>Send to: <strong>01700-000001</strong> (Merchant). Use order number as reference.</p></div>
        </div>
        <div class="payment-instructions" id="instr-card" style="display:none">
          <i class="fa-solid fa-circle-info"></i>
          <div><strong>Card Payment:</strong><p>You will be redirected to our secure payment gateway after placing the order.</p></div>
        </div>
      </div>
    </div>

    <!-- Summary -->
    <aside class="checkout-summary">
      <h3 class="checkout-summary__title"><i class="fa-solid fa-receipt"></i> Order Summary</h3>

      <div class="summary-items">
        <?php foreach ($cartItems as $item):
          $unit     = $item['discount_price'] ?: $item['price'];
          $rowTotal = $unit * $item['quantity'];
          $imgSrc   = productImage($item['image']);
        ?>
        <div class="summary-item">
          <div class="summary-item__img">
            <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($item['name']) ?>"/>
            <span class="summary-item__qty"><?= $item['quantity'] ?></span>
          </div>
          <div class="summary-item__info">
            <span class="summary-item__name"><?= htmlspecialchars($item['name']) ?></span>
            <?php if ($item['requires_prescription']): ?><span class="rx-pill-sm"><i class="fa-solid fa-file-prescription"></i> Rx</span><?php endif; ?>
          </div>
          <span class="summary-item__total"><?= price($rowTotal) ?></span>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="summary-divider"></div>
      <div class="summary-totals">
        <div class="summary-total-row"><span>Subtotal</span><span><?= price($subtotal) ?></span></div>
        <div class="summary-total-row"><span>Delivery</span><span><?= $deliveryCharge > 0 ? price($deliveryCharge) : '<span class="free-tag">FREE</span>' ?></span></div>
        <div class="summary-total-row grand"><span>Grand Total</span><span><?= price($grandTotal) ?></span></div>
      </div>

      <button type="submit" class="btn btn--primary btn--full place-order-btn" id="placeOrderBtn">
        <i class="fa-solid fa-lock"></i> Place Order &mdash; <?= price($grandTotal) ?>
      </button>
      <p class="checkout-note"><i class="fa-solid fa-shield-halved"></i> 100% Secure &amp; Encrypted</p>
      <a href="cart.php" class="edit-cart-link"><i class="fa-solid fa-pen-to-square"></i> Edit Cart</a>
    </aside>

  </div>
  </form>
</div>

<?php require_once 'includes/footer.php'; ?>

<style>
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--gray-200);padding:10px 0}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:.82rem;color:var(--text-muted)}
.breadcrumb-inner a{color:var(--green);font-weight:600}.breadcrumb-inner i.fa-chevron-right{font-size:.65rem;color:var(--gray-400)}.breadcrumb-inner span{color:var(--text);font-weight:600}
.checkout-steps{background:var(--white);border-bottom:1px solid var(--gray-200);padding:14px 0}
.steps-row{display:flex;align-items:center;justify-content:center;max-width:480px;margin:0 auto}
.step{display:flex;flex-direction:column;align-items:center;gap:5px;font-size:.72rem;font-weight:700;color:var(--gray-400)}
.step__circle{width:36px;height:36px;border-radius:50%;background:var(--gray-200);color:var(--gray-600);display:flex;align-items:center;justify-content:center;font-size:.9rem;transition:all .3s}
.step.done .step__circle{background:var(--green-light);color:var(--green)}
.step.active .step__circle{background:var(--green);color:var(--white);box-shadow:0 4px 12px rgba(27,138,76,.3)}
.step.done span,.step.active span{color:var(--green)}
.step__line{flex:1;height:2px;background:var(--gray-200);margin:0 6px;margin-bottom:18px;transition:background .3s}
.step__line.done{background:var(--green)}
.checkout-page{padding:24px 0 48px}
.checkout-layout{display:grid;grid-template-columns:1fr;gap:20px;align-items:start}
.checkout-section{background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);padding:20px;margin-bottom:16px}
.checkout-section:last-child{margin-bottom:0}
.checkout-section__title{font-family:var(--font-head);font-size:1rem;font-weight:700;display:flex;align-items:center;gap:10px;margin-bottom:20px}
.checkout-section__title i{color:var(--green)}
.section-num{width:26px;height:26px;background:var(--green);color:var(--white);border-radius:50%;font-size:.8rem;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.form-row-2{display:grid;grid-template-columns:1fr;gap:0}
.form-group{margin-bottom:16px}
.form-group label{display:block;font-weight:700;font-size:.88rem;margin-bottom:6px}
.form-control{width:100%;padding:11px 14px;border:2px solid var(--gray-200);border-radius:var(--radius);font-size:.92rem;transition:border-color var(--transition);outline:none;font-family:var(--font-body);background:var(--white);color:var(--text)}
.form-control:focus{border-color:var(--green)}.form-control.error{border-color:var(--red)}
textarea.form-control{resize:vertical;min-height:80px}
.field-error{font-size:.78rem;color:var(--red);margin-top:5px;display:flex;align-items:center;gap:4px}
.phone-input-wrap{display:flex;border:2px solid var(--gray-200);border-radius:var(--radius);overflow:hidden;transition:border-color var(--transition)}
.phone-input-wrap:focus-within{border-color:var(--green)}
.phone-prefix{padding:0 10px;font-size:.82rem;color:var(--text-muted);background:var(--gray-50);display:flex;align-items:center;border-right:1px solid var(--gray-200);white-space:nowrap}
.phone-input-wrap .form-control{border:none!important}
.payment-options{display:flex;flex-direction:column;gap:10px}
.payment-option{display:flex;align-items:center;gap:12px;padding:14px 16px;border:2px solid var(--gray-200);border-radius:var(--radius);cursor:pointer;transition:border-color var(--transition),background var(--transition)}
.payment-option input[type="radio"]{display:none}
.payment-option:hover{border-color:var(--green-mid);background:var(--green-light)}
.payment-option.active{border-color:var(--green);background:var(--green-light)}
.payment-option__icon{width:42px;height:42px;border-radius:var(--radius-sm);display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0;color:var(--white)}
.payment-option__info{flex:1}.payment-option__info strong{display:block;font-size:.9rem;font-weight:700;color:var(--text)}
.payment-option__info span{font-size:.78rem;color:var(--text-muted)}
.payment-option__check{color:var(--gray-200);font-size:1.2rem;transition:color var(--transition)}
.payment-option.active .payment-option__check{color:var(--green)}
.payment-instructions{display:flex;gap:10px;align-items:flex-start;background:#e3f2fd;border:1px solid #90caf9;border-radius:var(--radius);padding:12px 14px;margin-top:12px;font-size:.82rem}
.payment-instructions i{color:#1565c0;flex-shrink:0;margin-top:2px}
.payment-instructions strong{display:block;margin-bottom:4px;color:#1565c0}
.payment-instructions p{color:#37474f;margin:0;line-height:1.5}
.checkout-summary{background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);padding:20px;position:sticky;top:calc(var(--header-h)+16px)}
.checkout-summary__title{font-family:var(--font-head);font-size:1rem;font-weight:700;display:flex;align-items:center;gap:8px;margin-bottom:16px}
.checkout-summary__title i{color:var(--green)}
.summary-items{display:flex;flex-direction:column;gap:10px;margin-bottom:14px;max-height:260px;overflow-y:auto}
.summary-item{display:flex;align-items:center;gap:10px}
.summary-item__img{width:46px;height:46px;background:var(--gray-100);border-radius:var(--radius-sm);overflow:hidden;flex-shrink:0;position:relative}
.summary-item__img img{width:100%;height:100%;object-fit:contain;padding:4px}
.summary-item__qty{position:absolute;top:-4px;right:-4px;width:18px;height:18px;background:var(--green);color:var(--white);border-radius:50%;font-size:.65rem;font-weight:800;display:flex;align-items:center;justify-content:center}
.summary-item__info{flex:1;min-width:0}
.summary-item__name{font-size:.82rem;font-weight:700;color:var(--text);display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rx-pill-sm{font-size:.65rem;color:var(--accent);font-weight:700;background:var(--accent-light);padding:1px 5px;border-radius:999px;display:inline-flex;align-items:center;gap:3px}
.summary-item__total{font-size:.88rem;font-weight:700;color:var(--text);flex-shrink:0}
.summary-divider{height:1px;background:var(--gray-200);margin:14px 0}
.summary-totals{display:flex;flex-direction:column;gap:8px;margin-bottom:16px}
.summary-total-row{display:flex;justify-content:space-between;font-size:.88rem;color:var(--text-muted)}
.summary-total-row span:last-child{font-weight:700;color:var(--text)}
.summary-total-row.grand{padding-top:10px;border-top:2px solid var(--gray-200);margin-top:4px}
.summary-total-row.grand span:first-child{font-size:1rem;font-weight:700;color:var(--text)}
.summary-total-row.grand span:last-child{font-size:1.15rem;font-weight:800;color:var(--green)}
.free-tag{background:var(--green-light);color:var(--green);font-size:.75rem;font-weight:800;padding:2px 8px;border-radius:999px}
.place-order-btn{height:52px;font-size:.95rem;margin-bottom:10px;box-shadow:0 4px 16px rgba(27,138,76,.3)}
.place-order-btn:hover{box-shadow:0 6px 24px rgba(27,138,76,.4);transform:translateY(-1px)}
.checkout-note{text-align:center;font-size:.75rem;color:var(--text-muted);display:flex;align-items:center;justify-content:center;gap:6px;margin-bottom:12px}
.checkout-note i{color:var(--green)}
.edit-cart-link{display:flex;align-items:center;justify-content:center;gap:6px;font-size:.82rem;color:var(--green);font-weight:700}
.edit-cart-link:hover{text-decoration:underline}
@media(min-width:480px){.form-row-2{grid-template-columns:1fr 1fr;gap:12px}}
@media(min-width:900px){.checkout-layout{grid-template-columns:1fr 380px;gap:24px}}
</style>

<script>
document.addEventListener('DOMContentLoaded',()=>{
  const opts  = document.querySelectorAll('.payment-option');
  const instrs = ['bkash','nagad','card'];
  opts.forEach(opt=>{
    opt.addEventListener('click',()=>{
      opts.forEach(o=>o.classList.remove('active'));
      opt.classList.add('active');
      const val = opt.querySelector('input').value;
      instrs.forEach(k=>{ const el=document.getElementById('instr-'+k); if(el) el.style.display='none'; });
      const instr=document.getElementById('instr-'+val);
      if(instr) instr.style.display='flex';
    });
  });
  // Show on load if pre-selected
  const checked=document.querySelector('.payment-option input:checked')?.value;
  if(checked&&instrs.includes(checked)){ const el=document.getElementById('instr-'+checked); if(el) el.style.display='flex'; }

  document.getElementById('checkoutForm')?.addEventListener('submit',function(){
    const btn=document.getElementById('placeOrderBtn');
    btn.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Placing Order...';
    btn.disabled=true;
  });
});
</script>
