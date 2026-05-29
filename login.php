<?php
// ============================================================
//  login.php — MediShop User Login
// ============================================================
$pageTitle = 'Login';
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Already logged in → redirect
if (isLoggedIn()) {
    redirect(isAdmin() ? 'admin/index.php' : 'account.php');
}

$redirect = trim($_GET['redirect'] ?? 'account.php');
$errors   = [];
$formEmail = '';

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);
    $formEmail = htmlspecialchars($email);

    // Validate
    if (!$email)    $errors[] = 'Email address is required.';
    if (!$password) $errors[] = 'Password is required.';

    if (empty($errors)) {
        $emailEsc = $conn->real_escape_string($email);
        $user = $conn->query(
            "SELECT id, name, email, password, role, status
             FROM users WHERE email = '{$emailEsc}' LIMIT 1"
        )->fetch_assoc();

        if (!$user || !password_verify($password, $user['password'])) {
            $errors[] = 'Invalid email or password. Please try again.';
        } elseif ($user['status'] == 0) {
            $errors[] = 'Your account has been suspended. Please contact support.';
        } else {
            // ── Login success ────────────────────────────────
            $_SESSION['user'] = [
                'id'    => $user['id'],
                'name'  => $user['name'],
                'email' => $user['email'],
                'role'  => $user['role'],
            ];

            // Merge guest cart into user cart
            $sid = session_id();
            $uid = (int)$user['id'];
            $guestItems = $conn->query(
                "SELECT product_id, quantity FROM cart WHERE session_id='{$sid}'"
            );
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

            // Remember me cookie (7 days)
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                setcookie('remember_token', $token, time() + 86400 * 7, '/', '', false, true);
                // In production: store token hash in DB for validation
            }

            setFlash('success', 'Welcome back, ' . $user['name'] . '! 👋');
            redirect($user['role'] === 'admin' ? 'admin/index.php' : $redirect);
        }
    }
}

require_once 'includes/header.php';
?>

<div class="auth-page">
  <div class="container">
    <div class="auth-card">

      <!-- Logo -->
      <div class="auth-card__logo">
        <div class="auth-logo-icon"><i class="fa-solid fa-briefcase-medical"></i></div>
        <span>Medi<strong>Shop</strong></span>
      </div>

      <h1 class="auth-card__title">Welcome Back</h1>
      <p class="auth-card__sub">Login to your account to continue</p>

      <!-- Errors -->
      <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
          <?php foreach ($errors as $e): ?>
            <div><i class="fa-solid fa-circle-xmark"></i> <?= $e ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Login Form -->
      <form method="POST" action="login.php<?= $redirect !== 'account.php' ? '?redirect='.urlencode($redirect) : '' ?>" novalidate>

        <div class="form-group">
          <label for="email"><i class="fa-solid fa-envelope"></i> Email Address</label>
          <input type="email" name="email" id="email" class="form-control"
                 placeholder="you@example.com"
                 value="<?= $formEmail ?>"
                 required autocomplete="email"/>
        </div>

        <div class="form-group">
          <div class="password-label-row">
            <label for="password"><i class="fa-solid fa-lock"></i> Password</label>
            <a href="forgot-password.php" class="forgot-link">Forgot password?</a>
          </div>
          <div class="password-wrap">
            <input type="password" name="password" id="password" class="form-control"
                   placeholder="Enter your password"
                   required autocomplete="current-password"/>
            <button type="button" class="toggle-pw" id="togglePw" aria-label="Show password">
              <i class="fa-solid fa-eye" id="pwIcon"></i>
            </button>
          </div>
        </div>

        <div class="form-check">
          <input type="checkbox" name="remember" id="remember"/>
          <label for="remember">Keep me logged in for 7 days</label>
        </div>

        <button type="submit" class="btn btn--primary btn--full auth-submit">
          <i class="fa-solid fa-right-to-bracket"></i> Login to My Account
        </button>

      </form>

      <!-- Divider -->
      <div class="auth-divider"><span>or</span></div>

      <!-- Register link -->
      <p class="auth-switch">
        Don't have an account?
        <a href="register.php">Create a free account</a>
      </p>

      <!-- Demo credentials (remove in production) -->
      <div class="demo-box">
        <p><i class="fa-solid fa-circle-info"></i> <strong>Demo Credentials</strong></p>
        <div class="demo-credentials">
          <div>
            <span>Admin:</span>
            <code>admin@medishop.com</code> /
            <code>Admin@1234</code>
          </div>
        </div>
      </div>

    </div><!-- /auth-card -->
  </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<style>
/* ── Auth Page ── */
.auth-page {
  min-height: calc(100vh - var(--header-h) - 200px);
  display: flex;
  align-items: center;
  padding: 32px 0 48px;
  background: linear-gradient(135deg, var(--green-light) 0%, var(--gray-50) 60%);
}
.auth-card {
  background: var(--white);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-lg);
  padding: 32px 24px;
  max-width: 440px;
  width: 100%;
  margin: 0 auto;
}

/* Logo */
.auth-card__logo {
  display: flex; align-items: center; gap: 10px;
  justify-content: center;
  font-family: var(--font-head);
  font-size: 1.4rem; color: var(--green);
  margin-bottom: 20px;
}
.auth-logo-icon {
  width: 44px; height: 44px;
  background: var(--green);
  color: var(--white); border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  font-size: 1.1rem;
}
.auth-card__logo strong { color: var(--green-dark); }

.auth-card__title {
  font-family: var(--font-head);
  font-size: 1.5rem; font-weight: 700;
  text-align: center; margin-bottom: 6px;
}
.auth-card__sub {
  text-align: center; color: var(--text-muted);
  font-size: .88rem; margin-bottom: 24px;
}

/* Form tweaks */
.form-group { margin-bottom: 16px; }
.form-group label {
  display: flex; align-items: center; gap: 6px;
  font-weight: 700; font-size: .88rem; margin-bottom: 6px;
}
.form-group label i { color: var(--green); font-size: .85rem; }
.form-control {
  width: 100%; padding: 12px 14px;
  border: 2px solid var(--gray-200);
  border-radius: var(--radius); font-size: .92rem;
  transition: border-color var(--transition); outline: none;
}
.form-control:focus { border-color: var(--green); }
.form-control.error { border-color: var(--red); }

/* Password label row */
.password-label-row {
  display: flex; justify-content: space-between; align-items: center;
  margin-bottom: 6px;
}
.password-label-row label { margin-bottom: 0; }
.forgot-link { font-size: .78rem; color: var(--green); font-weight: 700; }
.forgot-link:hover { text-decoration: underline; }

/* Password visibility toggle */
.password-wrap { position: relative; }
.password-wrap .form-control { padding-right: 46px; }
.toggle-pw {
  position: absolute; right: 12px; top: 50%;
  transform: translateY(-50%);
  background: none; border: none;
  color: var(--gray-400); cursor: pointer;
  font-size: 1rem; padding: 4px;
  transition: color var(--transition);
}
.toggle-pw:hover { color: var(--green); }

/* Checkbox */
.form-check {
  display: flex; align-items: center; gap: 8px;
  margin-bottom: 20px; font-size: .85rem; color: var(--text-muted);
  cursor: pointer;
}
.form-check input[type="checkbox"] { accent-color: var(--green); width: 16px; height: 16px; cursor: pointer; }
.form-check label { cursor: pointer; }

/* Submit */
.auth-submit {
  height: 50px; font-size: .98rem;
  box-shadow: 0 4px 16px rgba(27,138,76,.3);
  margin-bottom: 20px;
}
.auth-submit:hover { box-shadow: 0 6px 24px rgba(27,138,76,.4); transform: translateY(-1px); }

/* Divider */
.auth-divider {
  text-align: center; position: relative; margin: 4px 0 20px;
}
.auth-divider::before {
  content: '';
  position: absolute; top: 50%; left: 0; right: 0;
  height: 1px; background: var(--gray-200);
}
.auth-divider span {
  position: relative; background: var(--white);
  padding: 0 12px; font-size: .8rem; color: var(--text-muted);
}

/* Switch link */
.auth-switch {
  text-align: center; font-size: .88rem; color: var(--text-muted);
  margin-bottom: 20px;
}
.auth-switch a { color: var(--green); font-weight: 700; }
.auth-switch a:hover { text-decoration: underline; }

/* Demo box */
.demo-box {
  background: var(--gray-50); border-radius: var(--radius);
  border: 1px dashed var(--gray-400);
  padding: 12px 14px; font-size: .8rem;
}
.demo-box p { color: var(--text-muted); margin-bottom: 6px; }
.demo-box p i { color: var(--green); }
.demo-credentials { display: flex; flex-direction: column; gap: 4px; color: var(--text-muted); }
.demo-credentials code {
  background: var(--white); border: 1px solid var(--gray-200);
  border-radius: 4px; padding: 1px 6px;
  font-size: .78rem; color: var(--green-dark);
}
</style>

<script>
// Password visibility toggle
document.getElementById('togglePw')?.addEventListener('click', () => {
  const input  = document.getElementById('password');
  const icon   = document.getElementById('pwIcon');
  const isText = input.type === 'text';
  input.type   = isText ? 'password' : 'text';
  icon.className = isText ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
});

// Click demo credentials to auto-fill
document.querySelectorAll('.demo-credentials code').forEach(code => {
  code.style.cursor = 'pointer';
  code.title = 'Click to copy';
});
</script>
