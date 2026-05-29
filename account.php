<?php
// ============================================================
//  account.php — MediShop User Dashboard
//  Tabs: Overview, My Orders, Profile Edit, Change Password
// ============================================================
$pageTitle = 'My Account';
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) { redirect('login.php?redirect=account.php'); }

$uid  = (int)$_SESSION['user']['id'];
$tab  = trim($_GET['tab'] ?? 'overview');
$msg  = '';
$errors = [];

// ── Fetch user ────────────────────────────────────────────────
$user = $conn->query("SELECT * FROM users WHERE id={$uid}")->fetch_assoc();

// ── Fetch orders ──────────────────────────────────────────────
$ordersRes = $conn->query(
    "SELECT o.*, COUNT(oi.id) as item_count
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.id
     WHERE o.user_id = {$uid}
     GROUP BY o.id
     ORDER BY o.created_at DESC"
);
$orders = $ordersRes ? $ordersRes->fetch_all(MYSQLI_ASSOC) : [];

// ── Order stats ───────────────────────────────────────────────
$totalOrders    = count($orders);
$totalSpent     = array_sum(array_column($orders, 'total'));
$pendingOrders  = count(array_filter($orders, fn($o) => $o['order_status'] === 'pending'));
$deliveredOrders= count(array_filter($orders, fn($o) => $o['order_status'] === 'delivered'));

// ── Handle Profile Update ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $tab  = 'profile';
    $name = trim($_POST['name'] ?? '');
    $phone= trim($_POST['phone']?? '');
    $addr = trim($_POST['address']?? '');

    if (strlen($name) < 2) $errors['name'] = 'Name must be at least 2 characters.';
    if ($phone && !preg_match('/^01[0-9]{9}$/', $phone)) $errors['phone'] = 'Enter valid 11-digit phone.';

    if (empty($errors)) {
        $nE = $conn->real_escape_string($name);
        $pH = $conn->real_escape_string($phone);
        $aD = $conn->real_escape_string($addr);
        $conn->query("UPDATE users SET name='{$nE}', phone='{$pH}', address='{$aD}' WHERE id={$uid}");
        $_SESSION['user']['name'] = $name;
        $user['name']    = $name;
        $user['phone']   = $phone;
        $user['address'] = $addr;
        $msg = '<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Profile updated successfully!</div>';
    }
}

// ── Handle Password Change ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $tab     = 'password';
    $current = trim($_POST['current_password'] ?? '');
    $newpw   = trim($_POST['new_password']     ?? '');
    $confirm = trim($_POST['confirm_password'] ?? '');

    if (!password_verify($current, $user['password'])) $errors['current'] = 'Current password is incorrect.';
    if (strlen($newpw) < 8)                            $errors['new']     = 'Password must be at least 8 characters.';
    if ($newpw !== $confirm)                           $errors['confirm'] = 'Passwords do not match.';

    if (empty($errors)) {
        $hash = $conn->real_escape_string(password_hash($newpw, PASSWORD_BCRYPT, ['cost'=>12]));
        $conn->query("UPDATE users SET password='{$hash}' WHERE id={$uid}");
        $msg = '<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Password changed successfully!</div>';
    }
}

// ── Single order detail (AJAX-style param) ────────────────────
$viewOrderId = (int)($_GET['order'] ?? 0);
$orderDetail = null;
$orderItems  = [];
if ($viewOrderId) {
    $tab = 'orders';
    $orderDetail = $conn->query(
        "SELECT * FROM orders WHERE id={$viewOrderId} AND user_id={$uid}"
    )->fetch_assoc();
    if ($orderDetail) {
        $orderItems = $conn->query(
            "SELECT oi.*, p.image, p.slug FROM order_items oi
             LEFT JOIN products p ON p.id=oi.product_id
             WHERE oi.order_id={$viewOrderId}"
        )->fetch_all(MYSQLI_ASSOC);
    }
}

$payLabels = ['cod'=>'Cash on Delivery','bkash'=>'bKash','nagad'=>'Nagad','card'=>'Card'];
$statusColors = [
    'pending'    => '#ff6f00',
    'processing' => '#1565c0',
    'shipped'    => '#6a1b9a',
    'delivered'  => '#1b8a4c',
    'cancelled'  => '#e53935',
];

require_once 'includes/header.php';
?>

<div class="breadcrumb-bar">
  <div class="container breadcrumb-inner">
    <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
    <i class="fa-solid fa-chevron-right"></i>
    <span>My Account</span>
  </div>
</div>

<div class="container account-page">

  <!-- ── Sidebar ── -->
  <aside class="account-sidebar">
    <div class="account-user-card">
      <div class="account-avatar"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
      <div class="account-user-info">
        <strong><?= htmlspecialchars($user['name']) ?></strong>
        <span><?= htmlspecialchars($user['email']) ?></span>
      </div>
    </div>

    <nav class="account-nav">
      <a href="account.php?tab=overview"  class="account-nav__item <?= $tab==='overview' ?'active':'' ?>">
        <i class="fa-solid fa-gauge"></i> Dashboard
      </a>
      <a href="account.php?tab=orders"    class="account-nav__item <?= $tab==='orders'  ?'active':'' ?>">
        <i class="fa-solid fa-box"></i> My Orders
        <?php if ($pendingOrders): ?><span class="nav-badge"><?= $pendingOrders ?></span><?php endif; ?>
      </a>
      <a href="account.php?tab=profile"   class="account-nav__item <?= $tab==='profile' ?'active':'' ?>">
        <i class="fa-solid fa-user-pen"></i> Edit Profile
      </a>
      <a href="account.php?tab=password"  class="account-nav__item <?= $tab==='password'?'active':'' ?>">
        <i class="fa-solid fa-lock"></i> Change Password
      </a>
      <a href="shop.php" class="account-nav__item">
        <i class="fa-solid fa-pills"></i> Browse Medicines
      </a>
      <a href="logout.php" class="account-nav__item account-nav__item--danger">
        <i class="fa-solid fa-right-from-bracket"></i> Logout
      </a>
    </nav>
  </aside>

  <!-- ── Main Content ── -->
  <div class="account-main">
    <?= $msg ?>

    <!-- ════════════════ OVERVIEW TAB ════════════════ -->
    <?php if ($tab === 'overview'): ?>

      <h2 class="account-title">
        <i class="fa-solid fa-gauge"></i>
        Welcome back, <?= htmlspecialchars(explode(' ', $user['name'])[0]) ?>! 👋
      </h2>

      <!-- Stats -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-card__icon" style="background:#e3f2fd;color:#1565c0">
            <i class="fa-solid fa-box"></i>
          </div>
          <div class="stat-card__data">
            <span class="stat-value"><?= $totalOrders ?></span>
            <span class="stat-label">Total Orders</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon" style="background:var(--green-light);color:var(--green)">
            <i class="fa-solid fa-bangladeshi-taka-sign"></i>
          </div>
          <div class="stat-card__data">
            <span class="stat-value"><?= price($totalSpent) ?></span>
            <span class="stat-label">Total Spent</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon" style="background:#fff3e0;color:#e65100">
            <i class="fa-solid fa-clock"></i>
          </div>
          <div class="stat-card__data">
            <span class="stat-value"><?= $pendingOrders ?></span>
            <span class="stat-label">Pending Orders</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon" style="background:var(--green-light);color:var(--green-dark)">
            <i class="fa-solid fa-circle-check"></i>
          </div>
          <div class="stat-card__data">
            <span class="stat-value"><?= $deliveredOrders ?></span>
            <span class="stat-label">Delivered</span>
          </div>
        </div>
      </div>

      <!-- Recent orders (latest 3) -->
      <?php if (!empty($orders)): ?>
        <div class="account-section">
          <div class="account-section__header">
            <h3><i class="fa-solid fa-clock-rotate-left"></i> Recent Orders</h3>
            <a href="account.php?tab=orders" class="view-all-link">View All <i class="fa-solid fa-arrow-right"></i></a>
          </div>
          <div class="orders-table-wrap">
            <table class="orders-table">
              <thead>
                <tr>
                  <th>Order ID</th>
                  <th>Date</th>
                  <th>Items</th>
                  <th>Total</th>
                  <th>Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach (array_slice($orders, 0, 3) as $ord): ?>
                  <tr>
                    <td><strong>#<?= str_pad($ord['id'],6,'0',STR_PAD_LEFT) ?></strong></td>
                    <td><?= date('d M Y', strtotime($ord['created_at'])) ?></td>
                    <td><?= $ord['item_count'] ?> item<?= $ord['item_count']!=1?'s':'' ?></td>
                    <td><strong><?= price($ord['total']) ?></strong></td>
                    <td><span class="status status--<?= $ord['order_status'] ?>"><?= ucfirst($ord['order_status']) ?></span></td>
                    <td><a href="account.php?tab=orders&order=<?= $ord['id'] ?>" class="btn btn--outline btn--sm">Details</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php else: ?>
        <div class="empty-orders">
          <i class="fa-solid fa-box-open"></i>
          <p>You haven't placed any orders yet.</p>
          <a href="shop.php" class="btn btn--primary btn--sm">Start Shopping</a>
        </div>
      <?php endif; ?>

      <!-- Account info summary -->
      <div class="account-section">
        <div class="account-section__header">
          <h3><i class="fa-solid fa-user"></i> Account Details</h3>
          <a href="account.php?tab=profile" class="view-all-link">Edit <i class="fa-solid fa-pen"></i></a>
        </div>
        <div class="info-summary">
          <div class="info-summary__item">
            <span><i class="fa-solid fa-user"></i> Name</span>
            <strong><?= htmlspecialchars($user['name']) ?></strong>
          </div>
          <div class="info-summary__item">
            <span><i class="fa-solid fa-envelope"></i> Email</span>
            <strong><?= htmlspecialchars($user['email']) ?></strong>
          </div>
          <div class="info-summary__item">
            <span><i class="fa-solid fa-phone"></i> Phone</span>
            <strong><?= $user['phone'] ? htmlspecialchars($user['phone']) : '<em style="color:var(--text-muted)">Not set</em>' ?></strong>
          </div>
          <div class="info-summary__item">
            <span><i class="fa-solid fa-location-dot"></i> Address</span>
            <strong><?= $user['address'] ? htmlspecialchars($user['address']) : '<em style="color:var(--text-muted)">Not set</em>' ?></strong>
          </div>
        </div>
      </div>

    <!-- ════════════════ ORDERS TAB ════════════════ -->
    <?php elseif ($tab === 'orders'): ?>

      <?php if ($orderDetail): ?>
        <!-- Single order detail -->
        <div class="account-title-row">
          <h2 class="account-title"><i class="fa-solid fa-box"></i> Order #<?= str_pad($viewOrderId,6,'0',STR_PAD_LEFT) ?></h2>
          <a href="account.php?tab=orders" class="btn btn--outline btn--sm">
            <i class="fa-solid fa-arrow-left"></i> Back to Orders
          </a>
        </div>

        <!-- Order status timeline -->
        <?php
          $statuses = ['pending','processing','shipped','delivered'];
          $curIdx   = array_search($orderDetail['order_status'], $statuses);
          if ($orderDetail['order_status'] === 'cancelled') $curIdx = -1;
        ?>
        <?php if ($orderDetail['order_status'] !== 'cancelled'): ?>
        <div class="order-timeline">
          <?php foreach ($statuses as $idx => $st): ?>
            <div class="timeline-step <?= $idx <= $curIdx ? 'done' : '' ?> <?= $idx === $curIdx ? 'active' : '' ?>">
              <div class="timeline-step__dot">
                <?php if ($idx < $curIdx): ?><i class="fa-solid fa-check"></i>
                <?php elseif ($idx === $curIdx): ?><i class="fa-solid fa-circle"></i>
                <?php else: ?><span><?= $idx+1 ?></span><?php endif; ?>
              </div>
              <span><?= ucfirst($st) ?></span>
            </div>
            <?php if ($idx < count($statuses)-1): ?><div class="timeline-line <?= $idx < $curIdx ? 'done' : '' ?>"></div><?php endif; ?>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
          <div class="alert alert-error"><i class="fa-solid fa-ban"></i> This order was cancelled.</div>
        <?php endif; ?>

        <div class="order-detail-grid">
          <div class="order-detail-section">
            <h4>Order Items</h4>
            <div class="ordered-items">
              <?php foreach ($orderItems as $item): ?>
                <div class="ordered-item">
                  <div class="ordered-item__img"><img src="<?= htmlspecialchars(productImage($item['image']??'default.png')) ?>" alt=""/></div>
                  <div class="ordered-item__info">
                    <span class="ordered-item__name"><?= htmlspecialchars($item['name']) ?></span>
                    <span class="ordered-item__meta">Qty: <?= $item['quantity'] ?> &times; <?= price($item['price']) ?></span>
                  </div>
                  <span class="ordered-item__total"><?= price($item['price']*$item['quantity']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="items-total-box">
              <div class="items-total-row grand"><span>Total</span><span><?= price($orderDetail['total']) ?></span></div>
            </div>
          </div>
          <div class="order-detail-section">
            <h4>Order Information</h4>
            <div class="info-summary">
              <div class="info-summary__item"><span>Order ID</span><strong>#<?= str_pad($viewOrderId,6,'0',STR_PAD_LEFT) ?></strong></div>
              <div class="info-summary__item"><span>Date</span><strong><?= date('d M Y, h:i A', strtotime($orderDetail['created_at'])) ?></strong></div>
              <div class="info-summary__item"><span>Payment</span><strong><?= $payLabels[$orderDetail['payment_method']]??$orderDetail['payment_method'] ?></strong></div>
              <div class="info-summary__item"><span>Status</span><strong><span class="status status--<?= $orderDetail['order_status'] ?>"><?= ucfirst($orderDetail['order_status']) ?></span></strong></div>
              <div class="info-summary__item"><span>Deliver To</span><strong><?= htmlspecialchars($orderDetail['address']) ?></strong></div>
              <div class="info-summary__item"><span>Phone</span><strong><?= htmlspecialchars($orderDetail['phone']) ?></strong></div>
              <?php if ($orderDetail['note']): ?>
                <div class="info-summary__item"><span>Note</span><strong><?= htmlspecialchars($orderDetail['note']) ?></strong></div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <?php if (in_array($orderDetail['order_status'], ['pending','processing'])): ?>
          <div class="alert alert-info" style="margin-top:12px">
            <i class="fa-solid fa-circle-info"></i>
            Need to cancel or modify this order? Call us at <strong>01700-000000</strong> as soon as possible.
          </div>
        <?php endif; ?>

      <?php else: ?>
        <!-- All orders list -->
        <h2 class="account-title"><i class="fa-solid fa-box"></i> My Orders</h2>
        <?php if (!empty($orders)): ?>
          <div class="orders-table-wrap">
            <table class="orders-table">
              <thead>
                <tr>
                  <th>Order ID</th>
                  <th>Date</th>
                  <th>Items</th>
                  <th>Total</th>
                  <th>Payment</th>
                  <th>Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($orders as $ord): ?>
                  <tr>
                    <td><strong>#<?= str_pad($ord['id'],6,'0',STR_PAD_LEFT) ?></strong></td>
                    <td><?= date('d M Y', strtotime($ord['created_at'])) ?></td>
                    <td><?= $ord['item_count'] ?> item<?= $ord['item_count']!=1?'s':'' ?></td>
                    <td><strong><?= price($ord['total']) ?></strong></td>
                    <td><?= $payLabels[$ord['payment_method']]??$ord['payment_method'] ?></td>
                    <td><span class="status status--<?= $ord['order_status'] ?>"><?= ucfirst($ord['order_status']) ?></span></td>
                    <td><a href="account.php?tab=orders&order=<?= $ord['id'] ?>" class="btn btn--outline btn--sm">Details</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <div class="empty-orders">
            <i class="fa-solid fa-box-open"></i>
            <p>No orders yet. Start shopping to place your first order!</p>
            <a href="shop.php" class="btn btn--primary">Browse Medicines</a>
          </div>
        <?php endif; ?>
      <?php endif; ?>

    <!-- ════════════════ PROFILE TAB ════════════════ -->
    <?php elseif ($tab === 'profile'): ?>
      <h2 class="account-title"><i class="fa-solid fa-user-pen"></i> Edit Profile</h2>

      <form method="POST" class="profile-form">
        <div class="form-group <?= isset($errors['name'])?'has-error':'' ?>">
          <label><i class="fa-solid fa-user"></i> Full Name *</label>
          <input type="text" name="name" class="form-control <?= isset($errors['name'])?'error':'' ?>"
                 value="<?= htmlspecialchars($user['name']) ?>" required/>
          <?php if (isset($errors['name'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['name'] ?></span><?php endif; ?>
        </div>

        <div class="form-group">
          <label><i class="fa-solid fa-envelope"></i> Email Address</label>
          <input type="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" disabled
                 style="background:var(--gray-50);color:var(--text-muted)"/>
          <small style="color:var(--text-muted);font-size:.75rem">Email cannot be changed. Contact support if needed.</small>
        </div>

        <div class="form-group <?= isset($errors['phone'])?'has-error':'' ?>">
          <label><i class="fa-solid fa-phone"></i> Phone Number</label>
          <input type="tel" name="phone" class="form-control <?= isset($errors['phone'])?'error':'' ?>"
                 value="<?= htmlspecialchars($user['phone']??'') ?>" placeholder="01XXXXXXXXX" maxlength="11"/>
          <?php if (isset($errors['phone'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['phone'] ?></span><?php endif; ?>
        </div>

        <div class="form-group">
          <label><i class="fa-solid fa-location-dot"></i> Default Delivery Address</label>
          <textarea name="address" class="form-control" rows="3"
                    placeholder="House/Flat, Road, Area, District…"><?= htmlspecialchars($user['address']??'') ?></textarea>
        </div>

        <div class="form-group">
          <label><i class="fa-solid fa-calendar"></i> Member Since</label>
          <input type="text" class="form-control" value="<?= date('d M Y', strtotime($user['created_at'])) ?>"
                 disabled style="background:var(--gray-50);color:var(--text-muted)"/>
        </div>

        <button type="submit" name="update_profile" class="btn btn--primary">
          <i class="fa-solid fa-floppy-disk"></i> Save Changes
        </button>
      </form>

    <!-- ════════════════ PASSWORD TAB ════════════════ -->
    <?php elseif ($tab === 'password'): ?>
      <h2 class="account-title"><i class="fa-solid fa-lock"></i> Change Password</h2>

      <form method="POST" class="profile-form">
        <div class="form-group <?= isset($errors['current'])?'has-error':'' ?>">
          <label>Current Password *</label>
          <div class="password-wrap">
            <input type="password" name="current_password" class="form-control <?= isset($errors['current'])?'error':'' ?>"
                   placeholder="Enter current password" required/>
            <button type="button" class="toggle-pw" onclick="togglePw('current_password','ic1')">
              <i class="fa-solid fa-eye" id="ic1"></i>
            </button>
          </div>
          <?php if (isset($errors['current'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['current'] ?></span><?php endif; ?>
        </div>

        <div class="form-group <?= isset($errors['new'])?'has-error':'' ?>">
          <label>New Password *</label>
          <div class="password-wrap">
            <input type="password" name="new_password" class="form-control <?= isset($errors['new'])?'error':'' ?>"
                   placeholder="Min 8 chars" required oninput="checkStrength(this.value)"/>
            <button type="button" class="toggle-pw" onclick="togglePw('new_password','ic2')">
              <i class="fa-solid fa-eye" id="ic2"></i>
            </button>
          </div>
          <?php if (isset($errors['new'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['new'] ?></span><?php endif; ?>
          <div class="strength-meter" id="strengthMeter" style="display:none">
            <div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
            <span class="strength-label" id="strengthLabel"></span>
          </div>
        </div>

        <div class="form-group <?= isset($errors['confirm'])?'has-error':'' ?>">
          <label>Confirm New Password *</label>
          <div class="password-wrap">
            <input type="password" name="confirm_password" class="form-control <?= isset($errors['confirm'])?'error':'' ?>"
                   placeholder="Repeat new password" required/>
            <button type="button" class="toggle-pw" onclick="togglePw('confirm_password','ic3')">
              <i class="fa-solid fa-eye" id="ic3"></i>
            </button>
          </div>
          <?php if (isset($errors['confirm'])): ?><span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['confirm'] ?></span><?php endif; ?>
        </div>

        <button type="submit" name="change_password" class="btn btn--primary">
          <i class="fa-solid fa-shield-halved"></i> Update Password
        </button>
      </form>
    <?php endif; ?>

  </div><!-- /account-main -->
</div><!-- /container -->

<?php require_once 'includes/footer.php'; ?>

<style>
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--gray-200);padding:10px 0}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:.82rem;color:var(--text-muted)}
.breadcrumb-inner a{color:var(--green);font-weight:600}.breadcrumb-inner i.fa-chevron-right{font-size:.65rem;color:var(--gray-400)}
.breadcrumb-inner span{color:var(--text);font-weight:600}

.account-page{display:grid;grid-template-columns:1fr;gap:20px;padding:24px 0 48px;align-items:start}

/* Sidebar */
.account-sidebar{background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);overflow:hidden}
.account-user-card{background:linear-gradient(135deg,var(--green),var(--green-dark));padding:20px;display:flex;align-items:center;gap:12px}
.account-avatar{width:50px;height:50px;border-radius:50%;background:rgba(255,255,255,.2);color:var(--white);font-size:1.3rem;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.account-user-info strong{display:block;color:var(--white);font-size:.95rem;font-weight:700}
.account-user-info span{font-size:.75rem;color:rgba(255,255,255,.75)}
.account-nav{display:flex;flex-direction:column}
.account-nav__item{display:flex;align-items:center;gap:10px;padding:13px 16px;font-size:.88rem;font-weight:600;color:var(--text);border-bottom:1px solid var(--gray-100);transition:background var(--transition),color var(--transition);position:relative}
.account-nav__item i{width:18px;text-align:center;color:var(--green)}
.account-nav__item:hover{background:var(--green-light);color:var(--green)}
.account-nav__item.active{background:var(--green-light);color:var(--green);font-weight:700}
.account-nav__item.active::before{content:'';position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--green);border-radius:0 2px 2px 0}
.account-nav__item--danger{color:var(--red)}.account-nav__item--danger i{color:var(--red)}
.account-nav__item--danger:hover{background:#fce8e8;color:var(--red)}
.nav-badge{margin-left:auto;background:var(--red);color:var(--white);font-size:.65rem;font-weight:800;padding:1px 7px;border-radius:999px}

/* Main */
.account-main{min-height:400px}
.account-title{font-family:var(--font-head);font-size:1.15rem;font-weight:700;display:flex;align-items:center;gap:10px;margin-bottom:20px;color:var(--text)}
.account-title i{color:var(--green)}
.account-title-row{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px}
.account-title-row .account-title{margin-bottom:0}

/* Stats */
.stats-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:24px}
.stat-card{background:var(--white);border-radius:var(--radius);border:1px solid var(--gray-200);padding:16px;display:flex;align-items:center;gap:12px}
.stat-card__icon{width:46px;height:46px;border-radius:var(--radius);display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0}
.stat-value{display:block;font-family:var(--font-head);font-size:1.2rem;font-weight:700;color:var(--text)}
.stat-label{font-size:.72rem;color:var(--text-muted);font-weight:600}

/* Section */
.account-section{background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);padding:16px;margin-bottom:16px}
.account-section__header{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px}
.account-section__header h3{font-family:var(--font-head);font-size:.95rem;font-weight:700;display:flex;align-items:center;gap:7px}
.account-section__header h3 i{color:var(--green)}
.view-all-link{font-size:.8rem;color:var(--green);font-weight:700;display:flex;align-items:center;gap:4px}
.view-all-link:hover{text-decoration:underline}

/* Orders table */
.orders-table-wrap{overflow-x:auto}
.orders-table{width:100%;border-collapse:collapse;font-size:.84rem;min-width:500px}
.orders-table th{background:var(--gray-50);padding:10px 12px;text-align:left;font-weight:700;font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:var(--text-muted);border-bottom:1px solid var(--gray-200)}
.orders-table td{padding:11px 12px;border-bottom:1px solid var(--gray-100);vertical-align:middle}
.orders-table tr:hover td{background:var(--gray-50)}

/* Info summary */
.info-summary{display:flex;flex-direction:column;gap:2px}
.info-summary__item{display:flex;flex-wrap:wrap;align-items:baseline;gap:8px;padding:10px 0;border-bottom:1px solid var(--gray-100);font-size:.88rem}
.info-summary__item:last-child{border-bottom:none}
.info-summary__item span{color:var(--text-muted);min-width:90px;display:flex;align-items:center;gap:6px;font-size:.82rem}
.info-summary__item span i{color:var(--green)}
.info-summary__item strong{color:var(--text)}

/* Empty orders */
.empty-orders{text-align:center;padding:40px 20px;background:var(--white);border-radius:var(--radius-lg);border:1px dashed var(--gray-400)}
.empty-orders i{font-size:2.5rem;color:var(--gray-400);margin-bottom:12px;display:block}
.empty-orders p{color:var(--text-muted);margin-bottom:16px}

/* Order timeline */
.order-timeline{display:flex;align-items:center;background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);padding:20px;margin-bottom:16px;overflow-x:auto}
.timeline-step{display:flex;flex-direction:column;align-items:center;gap:6px;font-size:.72rem;font-weight:700;color:var(--gray-400);flex-shrink:0;min-width:60px}
.timeline-step__dot{width:32px;height:32px;border-radius:50%;background:var(--gray-200);display:flex;align-items:center;justify-content:center;font-size:.8rem;color:var(--gray-600);transition:all .3s}
.timeline-step.done .timeline-step__dot{background:var(--green-light);color:var(--green)}
.timeline-step.active .timeline-step__dot{background:var(--green);color:var(--white);box-shadow:0 4px 12px rgba(27,138,76,.3)}
.timeline-step.done,.timeline-step.active{color:var(--green)}
.timeline-line{flex:1;height:2px;background:var(--gray-200);margin:0 4px;margin-bottom:18px;min-width:20px;transition:background .3s}
.timeline-line.done{background:var(--green)}

/* Order detail */
.order-detail-grid{display:grid;grid-template-columns:1fr;gap:16px}
.order-detail-section{background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);padding:16px}
.order-detail-section h4{font-family:var(--font-head);font-size:.92rem;font-weight:700;margin-bottom:14px;color:var(--text)}
.ordered-items{display:flex;flex-direction:column;gap:10px;margin-bottom:14px}
.ordered-item{display:flex;align-items:center;gap:10px}
.ordered-item__img{width:46px;height:46px;background:var(--gray-100);border-radius:var(--radius-sm);overflow:hidden;flex-shrink:0}
.ordered-item__img img{width:100%;height:100%;object-fit:contain;padding:4px}
.ordered-item__info{flex:1}
.ordered-item__name{display:block;font-size:.85rem;font-weight:700;color:var(--text)}
.ordered-item__meta{font-size:.75rem;color:var(--text-muted)}
.ordered-item__total{font-size:.9rem;font-weight:700;color:var(--green);flex-shrink:0}
.items-total-box{background:var(--gray-50);border-radius:var(--radius-sm);padding:12px}
.items-total-row{display:flex;justify-content:space-between;font-size:.85rem;color:var(--text-muted)}
.items-total-row.grand{padding-top:8px;border-top:1px solid var(--gray-200);margin-top:6px}
.items-total-row.grand span{font-weight:800;color:var(--green);font-size:1rem}

/* Profile form */
.profile-form{background:var(--white);border-radius:var(--radius-lg);border:1px solid var(--gray-200);padding:20px;max-width:540px}
.form-group{margin-bottom:16px}
.form-group label{display:flex;align-items:center;gap:6px;font-weight:700;font-size:.88rem;margin-bottom:6px}
.form-group label i{color:var(--green)}
.form-control{width:100%;padding:11px 14px;border:2px solid var(--gray-200);border-radius:var(--radius);font-size:.92rem;transition:border-color var(--transition);outline:none;font-family:var(--font-body)}
.form-control:focus{border-color:var(--green)}.form-control.error{border-color:var(--red)}
textarea.form-control{resize:vertical;min-height:80px}
.field-error{font-size:.78rem;color:var(--red);margin-top:5px;display:flex;align-items:center;gap:4px}
.password-wrap{position:relative}
.password-wrap .form-control{padding-right:46px}
.toggle-pw{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--gray-400);cursor:pointer;font-size:1rem;padding:4px;transition:color var(--transition)}
.toggle-pw:hover{color:var(--green)}
.strength-meter{margin-top:8px}
.strength-bar{height:5px;background:var(--gray-200);border-radius:999px;overflow:hidden;margin-bottom:4px}
.strength-fill{height:100%;border-radius:999px;transition:width .4s,background .4s;width:0}
.strength-label{font-size:.72rem;font-weight:700}

@media(min-width:768px){
  .account-page{grid-template-columns:220px 1fr}
  .stats-grid{grid-template-columns:repeat(4,1fr)}
  .order-detail-grid{grid-template-columns:1fr 1fr}
}
@media(min-width:1024px){.account-page{grid-template-columns:240px 1fr;gap:24px}}
</style>

<script>
function togglePw(id, iconId) {
  const inp = document.getElementById(id) || document.querySelector('[name="'+id+'"]');
  const icon = document.getElementById(iconId);
  if (!inp) return;
  const show = inp.type==='password';
  inp.type = show ? 'text' : 'password';
  if (icon) icon.className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
}

function checkStrength(pw) {
  const meter = document.getElementById('strengthMeter');
  const fill  = document.getElementById('strengthFill');
  const label = document.getElementById('strengthLabel');
  if (!pw) { if(meter) meter.style.display='none'; return; }
  if(meter) meter.style.display='block';
  const score = [pw.length>=8, /[A-Z]/.test(pw), /[0-9]/.test(pw), /[^a-zA-Z0-9]/.test(pw), pw.length>=12].filter(Boolean).length;
  const levels=[{w:'20%',c:'#e53935',t:'Very Weak'},{w:'40%',c:'#ff6f00',t:'Weak'},{w:'60%',c:'#f59e0b',t:'Fair'},{w:'80%',c:'#1b8a4c',t:'Strong'},{w:'100%',c:'#0f5c30',t:'Very Strong'}];
  const lvl=levels[Math.max(0,score-1)];
  if(fill){fill.style.width=lvl.w;fill.style.background=lvl.c;}
  if(label){label.textContent=lvl.t;label.style.color=lvl.c;}
}
</script>
