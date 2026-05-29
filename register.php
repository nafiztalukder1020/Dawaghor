<?php
// ============================================================
//  register.php — MediShop User Registration
// ============================================================
$pageTitle = 'Create Account';
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Already logged in
if (isLoggedIn()) redirect('account.php');

$errors  = [];
$success = false;
$form    = ['name'=>'','email'=>'','phone'=>''];

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $phone    = trim($_POST['phone']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm']  ?? '');
    $agree    = isset($_POST['agree']);

    $form = ['name' => htmlspecialchars($name), 'email' => htmlspecialchars($email), 'phone' => htmlspecialchars($phone)];

    // ── Validation ───────────────────────────────────────────
    if (!$name || strlen($name) < 2)
        $errors['name'] = 'Full name must be at least 2 characters.';

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL))
        $errors['email'] = 'Please enter a valid email address.';

    if ($phone && !preg_match('/^01[0-9]{9}$/', $phone))
        $errors['phone'] = 'Enter a valid 11-digit Bangladeshi phone number.';

    if (strlen($password) < 8)
        $errors['password'] = 'Password must be at least 8 characters.';
    elseif (!preg_match('/[A-Z]/', $password))
        $errors['password'] = 'Password must contain at least one uppercase letter.';
    elseif (!preg_match('/[0-9]/', $password))
        $errors['password'] = 'Password must contain at least one number.';

    if ($password !== $confirm)
        $errors['confirm'] = 'Passwords do not match.';

    if (!$agree)
        $errors['agree'] = 'You must agree to the Terms & Conditions.';

    // Check email duplicate
    if (empty($errors['email'])) {
        $emailEsc = $conn->real_escape_string($email);
        $exists = $conn->query("SELECT id FROM users WHERE email='{$emailEsc}' LIMIT 1");
        if ($exists && $exists->num_rows > 0)
            $errors['email'] = 'This email is already registered. <a href="login.php">Login instead?</a>';
    }

    // ── Insert ───────────────────────────────────────────────
    if (empty($errors)) {
        $nameEsc  = $conn->real_escape_string($name);
        $emailEsc = $conn->real_escape_string($email);
        $phoneEsc = $conn->real_escape_string($phone);
        $hash     = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $hashEsc  = $conn->real_escape_string($hash);

        $ok = $conn->query(
            "INSERT INTO users (name, email, phone, password, role)
             VALUES ('{$nameEsc}','{$emailEsc}','{$phoneEsc}','{$hashEsc}','customer')"
        );

        if ($ok) {
            $uid = $conn->insert_id;
            // Auto-login after register
            $_SESSION['user'] = [
                'id'    => $uid,
                'name'  => $name,
                'email' => $email,
                'role'  => 'customer',
            ];

            // Merge guest cart
            $sid        = session_id();
            $guestItems = $conn->query("SELECT product_id, quantity FROM cart WHERE session_id='{$sid}'");
            if ($guestItems && $guestItems->num_rows > 0) {
                while ($gi = $guestItems->fetch_assoc()) {
                    $pid = (int)$gi['product_id'];
                    $qty = (int)$gi['quantity'];
                    $conn->query(
                        "INSERT INTO cart (user_id, product_id, quantity)
                         VALUES ({$uid},{$pid},{$qty})
                         ON DUPLICATE KEY UPDATE quantity = quantity + {$qty}"
                    );
                }
                $conn->query("DELETE FROM cart WHERE session_id='{$sid}'");
            }

            setFlash('success', "Welcome to MediShop, {$name}! 🎉 Your account has been created.");
            redirect('account.php');
        } else {
            $errors['general'] = 'Registration failed. Please try again.';
        }
    }
}

require_once 'includes/header.php';
?>

<div class="auth-page">
  <div class="container">
    <div class="auth-card auth-card--wide">

      <!-- Logo -->
      <div class="auth-card__logo">
        <div class="auth-logo-icon"><i class="fa-solid fa-briefcase-medical"></i></div>
        <span>Medi<strong>Shop</strong></span>
      </div>

      <h1 class="auth-card__title">Create Your Account</h1>
      <p class="auth-card__sub">Join MediShop for faster checkout & order tracking</p>

      <!-- General error -->
      <?php if (!empty($errors['general'])): ?>
        <div class="alert alert-error"><?= $errors['general'] ?></div>
      <?php endif; ?>

      <!-- Register Form -->
      <form method="POST" action="register.php" novalidate id="registerForm">

        <!-- Two-column on desktop -->
        <div class="form-row-2">

          <!-- Full Name -->
          <div class="form-group <?= isset($errors['name']) ? 'has-error' : '' ?>">
            <label for="name"><i class="fa-solid fa-user"></i> Full Name *</label>
            <input type="text" name="name" id="name" class="form-control <?= isset($errors['name'])?'error':'' ?>"
                   placeholder="e.g. Rahim Uddin"
                   value="<?= $form['name'] ?>"
                   required autocomplete="name"/>
            <?php if (isset($errors['name'])): ?>
              <span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['name'] ?></span>
            <?php endif; ?>
          </div>

          <!-- Phone -->
          <div class="form-group <?= isset($errors['phone']) ? 'has-error' : '' ?>">
            <label for="phone"><i class="fa-solid fa-phone"></i> Phone Number</label>
            <input type="tel" name="phone" id="phone" class="form-control <?= isset($errors['phone'])?'error':'' ?>"
                   placeholder="01XXXXXXXXX"
                   value="<?= $form['phone'] ?>"
                   autocomplete="tel" maxlength="11"/>
            <?php if (isset($errors['phone'])): ?>
              <span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['phone'] ?></span>
            <?php endif; ?>
          </div>

        </div>

        <!-- Email -->
        <div class="form-group <?= isset($errors['email']) ? 'has-error' : '' ?>">
          <label for="email"><i class="fa-solid fa-envelope"></i> Email Address *</label>
          <input type="email" name="email" id="email" class="form-control <?= isset($errors['email'])?'error':'' ?>"
                 placeholder="you@example.com"
                 value="<?= $form['email'] ?>"
                 required autocomplete="email"/>
          <?php if (isset($errors['email'])): ?>
            <span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['email'] ?></span>
          <?php endif; ?>
        </div>

        <div class="form-row-2">

          <!-- Password -->
          <div class="form-group <?= isset($errors['password']) ? 'has-error' : '' ?>">
            <label for="password"><i class="fa-solid fa-lock"></i> Password *</label>
            <div class="password-wrap">
              <input type="password" name="password" id="password"
                     class="form-control <?= isset($errors['password'])?'error':'' ?>"
                     placeholder="Min 8 chars, 1 uppercase, 1 number"
                     required autocomplete="new-password"
                     oninput="checkStrength(this.value)"/>
              <button type="button" class="toggle-pw" onclick="togglePw('password','pwIcon1')">
                <i class="fa-solid fa-eye" id="pwIcon1"></i>
              </button>
            </div>
            <?php if (isset($errors['password'])): ?>
              <span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['password'] ?></span>
            <?php endif; ?>
            <!-- Strength meter -->
            <div class="strength-meter" id="strengthMeter" style="display:none">
              <div class="strength-bar">
                <div class="strength-fill" id="strengthFill"></div>
              </div>
              <span class="strength-label" id="strengthLabel"></span>
            </div>
          </div>

          <!-- Confirm Password -->
          <div class="form-group <?= isset($errors['confirm']) ? 'has-error' : '' ?>">
            <label for="confirm"><i class="fa-solid fa-lock-open"></i> Confirm Password *</label>
            <div class="password-wrap">
              <input type="password" name="confirm" id="confirm"
                     class="form-control <?= isset($errors['confirm'])?'error':'' ?>"
                     placeholder="Repeat your password"
                     required autocomplete="new-password"/>
              <button type="button" class="toggle-pw" onclick="togglePw('confirm','pwIcon2')">
                <i class="fa-solid fa-eye" id="pwIcon2"></i>
              </button>
            </div>
            <?php if (isset($errors['confirm'])): ?>
              <span class="field-error"><i class="fa-solid fa-circle-xmark"></i> <?= $errors['confirm'] ?></span>
            <?php endif; ?>
          </div>

        </div>

        <!-- Password rules hint -->
        <div class="pw-rules">
          <span id="rule-len"  class="pw-rule"><i class="fa-solid fa-circle"></i> At least 8 characters</span>
          <span id="rule-upper"class="pw-rule"><i class="fa-solid fa-circle"></i> One uppercase letter</span>
          <span id="rule-num"  class="pw-rule"><i class="fa-solid fa-circle"></i> One number</span>
        </div>

        <!-- Terms & Conditions -->
        <div class="form-check <?= isset($errors['agree']) ? 'has-error' : '' ?>" style="margin-bottom:6px">
          <input type="checkbox" name="agree" id="agree" <?= isset($_POST['agree'])?'checked':'' ?>/>
          <label for="agree">
            I agree to the <a href="terms.php" target="_blank">Terms & Conditions</a>
            and <a href="privacy.php" target="_blank">Privacy Policy</a>
          </label>
        </div>
        <?php if (isset($errors['agree'])): ?>
          <span class="field-error" style="margin-bottom:14px;display:block">
            <i class="fa-solid fa-circle-xmark"></i> <?= $errors['agree'] ?>
          </span>
        <?php endif; ?>

        <!-- Submit -->
        <button type="submit" class="btn btn--primary btn--full auth-submit" id="submitBtn">
          <i class="fa-solid fa-user-plus"></i> Create My Account
        </button>

      </form>

      <!-- Divider -->
      <div class="auth-divider"><span>or</span></div>

      <!-- Login link -->
      <p class="auth-switch">
        Already have an account?
        <a href="login.php">Login here</a>
      </p>

    </div><!-- /auth-card -->
  </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<style>
/* Auth page (shared with login.php) */
.auth-page {
  min-height: calc(100vh - var(--header-h) - 200px);
  display: flex; align-items: center;
  padding: 32px 0 48px;
  background: linear-gradient(135deg, var(--green-light) 0%, var(--gray-50) 60%);
}
.auth-card {
  background: var(--white);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-lg);
  padding: 32px 24px;
  max-width: 440px; width: 100%;
  margin: 0 auto;
}
.auth-card--wide { max-width: 620px; }

.auth-card__logo {
  display: flex; align-items: center; gap: 10px;
  justify-content: center;
  font-family: var(--font-head); font-size: 1.4rem; color: var(--green);
  margin-bottom: 20px;
}
.auth-logo-icon {
  width: 44px; height: 44px; background: var(--green); color: var(--white);
  border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem;
}
.auth-card__logo strong { color: var(--green-dark); }
.auth-card__title { font-family: var(--font-head); font-size: 1.5rem; font-weight: 700; text-align: center; margin-bottom: 6px; }
.auth-card__sub   { text-align: center; color: var(--text-muted); font-size: .88rem; margin-bottom: 24px; }

/* Form */
.form-row-2 { display: grid; grid-template-columns: 1fr; gap: 0; }
.form-group { margin-bottom: 16px; }
.form-group label { display: flex; align-items: center; gap: 6px; font-weight: 700; font-size: .88rem; margin-bottom: 6px; }
.form-group label i { color: var(--green); font-size: .85rem; }
.form-control {
  width: 100%; padding: 12px 14px;
  border: 2px solid var(--gray-200); border-radius: var(--radius);
  font-size: .92rem; transition: border-color var(--transition); outline: none;
}
.form-control:focus { border-color: var(--green); }
.form-control.error { border-color: var(--red); }
.field-error { font-size: .78rem; color: var(--red); margin-top: 5px; display: flex; align-items: center; gap: 4px; }

/* Password */
.password-wrap { position: relative; }
.password-wrap .form-control { padding-right: 46px; }
.toggle-pw {
  position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
  background: none; border: none; color: var(--gray-400);
  cursor: pointer; font-size: 1rem; padding: 4px; transition: color var(--transition);
}
.toggle-pw:hover { color: var(--green); }

/* Strength meter */
.strength-meter { margin-top: 8px; }
.strength-bar { height: 5px; background: var(--gray-200); border-radius: 999px; overflow: hidden; margin-bottom: 4px; }
.strength-fill { height: 100%; border-radius: 999px; transition: width .4s ease, background .4s ease; width: 0; }
.strength-label { font-size: .72rem; font-weight: 700; }

/* Password rules */
.pw-rules {
  display: flex; flex-wrap: wrap; gap: 8px;
  margin-bottom: 16px; margin-top: -4px;
}
.pw-rule {
  font-size: .72rem; color: var(--gray-400);
  display: flex; align-items: center; gap: 4px;
  transition: color .2s;
}
.pw-rule.valid { color: var(--green); }
.pw-rule.valid i { color: var(--green); }

/* Checkbox */
.form-check {
  display: flex; align-items: flex-start; gap: 8px;
  margin-bottom: 20px; font-size: .85rem; color: var(--text-muted); cursor: pointer;
}
.form-check input[type="checkbox"] { accent-color: var(--green); width: 16px; height: 16px; margin-top: 2px; flex-shrink: 0; cursor: pointer; }
.form-check label { cursor: pointer; line-height: 1.5; }
.form-check a { color: var(--green); font-weight: 700; }

/* Submit */
.auth-submit {
  height: 50px; font-size: .98rem;
  box-shadow: 0 4px 16px rgba(27,138,76,.3); margin-bottom: 20px;
}
.auth-submit:hover { box-shadow: 0 6px 24px rgba(27,138,76,.4); transform: translateY(-1px); }

/* Divider */
.auth-divider { text-align: center; position: relative; margin: 4px 0 20px; }
.auth-divider::before { content:''; position:absolute; top:50%; left:0; right:0; height:1px; background:var(--gray-200); }
.auth-divider span { position:relative; background:var(--white); padding:0 12px; font-size:.8rem; color:var(--text-muted); }

.auth-switch { text-align:center; font-size:.88rem; color:var(--text-muted); }
.auth-switch a { color:var(--green); font-weight:700; }
.auth-switch a:hover { text-decoration:underline; }

@media (min-width: 480px) {
  .form-row-2 { grid-template-columns: 1fr 1fr; gap: 12px; }
}
</style>

<script>
// Toggle password visibility
function togglePw(inputId, iconId) {
  const input = document.getElementById(inputId);
  const icon  = document.getElementById(iconId);
  const show  = input.type === 'password';
  input.type  = show ? 'text' : 'password';
  icon.className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
}

// Password strength checker
function checkStrength(pw) {
  const meter  = document.getElementById('strengthMeter');
  const fill   = document.getElementById('strengthFill');
  const label  = document.getElementById('strengthLabel');
  const rLen   = document.getElementById('rule-len');
  const rUpper = document.getElementById('rule-upper');
  const rNum   = document.getElementById('rule-num');

  if (!pw) { meter.style.display = 'none'; return; }
  meter.style.display = 'block';

  // Rules
  const hasLen   = pw.length >= 8;
  const hasUpper = /[A-Z]/.test(pw);
  const hasNum   = /[0-9]/.test(pw);
  const hasSpec  = /[^a-zA-Z0-9]/.test(pw);

  rLen.classList.toggle('valid',   hasLen);
  rUpper.classList.toggle('valid', hasUpper);
  rNum.classList.toggle('valid',   hasNum);

  let score = [hasLen, hasUpper, hasNum, hasSpec, pw.length >= 12].filter(Boolean).length;

  const levels = [
    { w:'20%', c:'#e53935', t:'Very Weak' },
    { w:'40%', c:'#ff6f00', t:'Weak'      },
    { w:'60%', c:'#f59e0b', t:'Fair'      },
    { w:'80%', c:'#1b8a4c', t:'Strong'    },
    { w:'100%',c:'#0f5c30', t:'Very Strong'},
  ];
  const lvl = levels[Math.max(0, score - 1)];
  fill.style.width      = lvl.w;
  fill.style.background = lvl.c;
  label.textContent     = lvl.t;
  label.style.color     = lvl.c;
}

// Real-time confirm match
document.getElementById('confirm')?.addEventListener('input', function() {
  const pw = document.getElementById('password')?.value;
  this.style.borderColor = this.value === pw ? 'var(--green)' : 'var(--red)';
});

// Prevent submit if form invalid (extra client-side guard)
document.getElementById('registerForm')?.addEventListener('submit', function(e) {
  const btn = document.getElementById('submitBtn');
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating Account…';
  btn.disabled = true;
});
</script>
