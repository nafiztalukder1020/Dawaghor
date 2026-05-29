<?php
$pageTitle = 'Home';
require_once 'includes/db.php';
require_once 'includes/functions.php';

$bannerRes = $conn->query("SELECT * FROM banners WHERE status=1 ORDER BY sort_order ASC");
$banners   = $bannerRes ? $bannerRes->fetch_all(MYSQLI_ASSOC) : [];
$categories = getCategories();

$featuredRes = $conn->query(
  "SELECT p.*, c.name AS cat_name FROM products p
   JOIN categories c ON c.id=p.category_id
   WHERE p.status=1 ORDER BY p.created_at DESC LIMIT 10"
);
$featured = $featuredRes ? $featuredRes->fetch_all(MYSQLI_ASSOC) : [];

$discountRes = $conn->query(
  "SELECT p.*, c.name AS cat_name FROM products p
   JOIN categories c ON c.id=p.category_id
   WHERE p.status=1 AND p.discount_price IS NOT NULL
   ORDER BY (p.price - p.discount_price) DESC LIMIT 8"
);
$discounted = $discountRes ? $discountRes->fetch_all(MYSQLI_ASSOC) : [];

require_once 'includes/header.php';
?>

<style>
/* ── Homepage Styles ── */
.hero-section { padding: 10px 0 0; }
.hero-layout  { display: grid; gap: 10px; }

/* Banner */
.hero-slider {
  border-radius: 14px;
  overflow: hidden;
  position: relative;
  min-height: 170px;
  aspect-ratio: 16/7;
  background: linear-gradient(135deg, #1b8a4c, #0f5c30);
}
.banner-slide {
  position: absolute; inset: 0;
  display: flex; align-items: center;
  padding: 20px 22px;
  opacity: 0;
  transition: opacity .7s ease;
}
.banner-slide.active { opacity: 1; }
.banner-slide > img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.banner-slide__bg { position: absolute; inset: 0; }
.banner-slide__content { position: relative; z-index: 2; color: #fff; max-width: 70%; }
.banner-tag {
  display: inline-block;
  background: rgba(255,255,255,.2);
  backdrop-filter: blur(4px);
  border: 1px solid rgba(255,255,255,.3);
  border-radius: 999px;
  font-size: .68rem; font-weight: 700;
  padding: 3px 10px;
  margin-bottom: 8px;
  color: #fff;
}
.banner-slide__content h2 {
  font-family: var(--font-head);
  font-size: 1.1rem; font-weight: 700;
  line-height: 1.25;
  margin-bottom: 5px;
  text-shadow: 0 2px 10px rgba(0,0,0,.3);
}
.banner-slide__content p { font-size: .76rem; opacity: .9; margin-bottom: 12px; line-height: 1.4; }
.banner-slide__art { position: absolute; right: 14px; bottom: 8px; font-size: 4.5rem; opacity: .13; color: #fff; z-index: 1; }
.btn--white { background: #fff; color: var(--green); border-color: #fff; font-weight: 700; font-size: .8rem; padding: 7px 14px; }
.btn--white:hover { background: var(--green-light); }
.banner-dots { position: absolute; bottom: 10px; left: 50%; transform: translateX(-50%); display: flex; gap: 5px; z-index: 5; }
.banner-dots span { width: 6px; height: 6px; border-radius: 50%; background: rgba(255,255,255,.45); cursor: pointer; transition: all .3s; }
.banner-dots span.active { background: #fff; width: 14px; border-radius: 3px; }
.slider-arrow {
  position: absolute; top: 50%; transform: translateY(-50%);
  width: 28px; height: 28px; border-radius: 50%;
  background: rgba(255,255,255,.25); backdrop-filter: blur(4px);
  border: none; color: #fff; font-size: .8rem; cursor: pointer;
  z-index: 10; display: flex; align-items: center; justify-content: center;
  transition: background .2s;
}
.slider-arrow:hover { background: rgba(255,255,255,.4); }
.slider-arrow--prev { left: 8px; }
.slider-arrow--next { right: 8px; }

/* Trust strip */
.trust-strip { background: var(--white); border-top: 1px solid var(--gray-200); border-bottom: 1px solid var(--gray-200); padding: 10px 0; overflow-x: auto; margin: 10px 0 0; }
.trust-strip__inner { display: flex; gap: 0; min-width: max-content; }
.trust-item { display: flex; align-items: center; gap: 8px; padding: 4px 16px; border-right: 1px solid var(--gray-200); flex-shrink: 0; }
.trust-item:last-child { border-right: none; }
.trust-item i { font-size: 1.2rem; color: var(--green); }
.trust-item strong { display: block; font-size: .8rem; font-weight: 700; }
.trust-item span { font-size: .7rem; color: var(--text-muted); }

/* Section header */
.section-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
.section-header .section__title { margin-bottom: 0; }
.view-all { font-size: .8rem; font-weight: 700; color: var(--green); display: flex; align-items: center; gap: 4px; white-space: nowrap; }
.view-all:hover { color: var(--green-dark); }

/* Rx banner */
.rx-banner {
  background: linear-gradient(135deg, #1b8a4c, #0f5c30);
  color: #fff; border-radius: var(--radius-lg);
  padding: 16px 18px;
  display: flex; align-items: center; gap: 12px;
  margin: 0 0 6px; flex-wrap: wrap;
}
.rx-banner__icon { width: 46px; height: 46px; background: rgba(255,255,255,.15); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0; }
.rx-banner__text h3 { font-family: var(--font-head); font-size: .95rem; font-weight: 700; }
.rx-banner__text p  { font-size: .78rem; opacity: .85; margin-top: 2px; }

/* Promo duo */
.promo-duo { display: grid; gap: 10px; margin: 16px 0; }
.promo-duo__card { border-radius: var(--radius-lg); padding: 20px 18px; display: flex; justify-content: space-between; align-items: center; transition: transform var(--transition); color: var(--text); }
.promo-duo__card:hover { transform: translateY(-2px); }
.promo-duo__card span { font-size: .7rem; font-weight: 700; opacity: .7; text-transform: uppercase; }
.promo-duo__card h3 { font-family: var(--font-head); font-size: 1rem; font-weight: 700; margin: 3px 0; }
.promo-duo__card p { font-size: .76rem; opacity: .7; margin-bottom: 12px; }
.promo-duo__icon { font-size: 3.5rem; opacity: .3; }

/* Why section */
.why-section { background: var(--green-light); }
.why-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.why-card { background: var(--white); border-radius: var(--radius); padding: 16px 12px; text-align: center; box-shadow: var(--shadow-sm); transition: transform var(--transition); }
.why-card:hover { transform: translateY(-3px); box-shadow: var(--shadow); }
.why-card__icon { width: 50px; height: 50px; background: var(--green-light); color: var(--green); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; margin: 0 auto 12px; }
.why-card h4 { font-family: var(--font-head); font-size: .85rem; font-weight: 700; margin-bottom: 6px; }
.why-card p  { font-size: .74rem; color: var(--text-muted); line-height: 1.5; }

/* App banner */
.app-banner { background: linear-gradient(135deg, #0f2318, #1b8a4c); color: #fff; border-radius: var(--radius-lg); padding: 22px 18px; display: flex; align-items: center; justify-content: space-between; gap: 16px; margin: 16px 0 28px; overflow: hidden; position: relative; }
.app-banner__text h3 { font-family: var(--font-head); font-size: 1.05rem; font-weight: 700; margin-bottom: 5px; }
.app-banner__text p  { font-size: .78rem; opacity: .8; margin-bottom: 14px; }
.app-banner__btns { display: flex; gap: 8px; flex-wrap: wrap; }
.store-btn { display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.25); padding: 8px 13px; border-radius: var(--radius); color: #fff; transition: background .2s; }
.store-btn:hover { background: rgba(255,255,255,.22); }
.store-btn i     { font-size: 1.3rem; }
.store-btn span  { display: block; font-size: .62rem; opacity: .8; }
.store-btn strong{ display: block; font-size: .82rem; font-weight: 700; }
.app-banner__art { font-size: 7rem; opacity: .1; position: absolute; right: -8px; bottom: -14px; color: #fff; }

/* ── RESPONSIVE ── */
@media (min-width: 640px) {
  .promo-duo { grid-template-columns: 1fr 1fr; }
  .why-grid  { grid-template-columns: repeat(2, 1fr); }
}
@media (min-width: 768px) {
  .hero-slider { min-height: 240px; aspect-ratio: 16/6; }
  .banner-slide__content h2 { font-size: 1.6rem; }
  .banner-slide__content p  { font-size: .9rem; }
  .banner-slide__art { font-size: 8rem; }
  .trust-strip__inner { min-width: auto; justify-content: center; }
  .why-grid { grid-template-columns: repeat(4, 1fr); }
}
@media (min-width: 1024px) {
  .hero-layout { grid-template-columns: 1fr 220px; }
  .hero-side   { display: flex; flex-direction: column; gap: 8px; }
  .hero-slider { min-height: 300px; aspect-ratio: unset; }
  .banner-slide__content h2 { font-size: 2rem; }
}
</style>

<!-- Hero Banner -->
<section class="hero-section">
  <div class="container">
    <div class="hero-layout">
      <div class="hero-slider banner-slider">
        <?php if (empty($banners)): ?>
          <div class="banner-slide active">
            <div class="banner-slide__bg" style="background:linear-gradient(135deg,#1b8a4c,#0f5c30)"></div>
            <div class="banner-slide__content">
              <span class="banner-tag">🔥 Special Offer</span>
              <h2>Your Health,<br>Our Priority</h2>
              <p>Quality medicines delivered to your doorstep</p>
              <a href="shop.php" class="btn btn--white">Shop Now <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="banner-slide__art">💊</div>
          </div>
          <div class="banner-slide">
            <div class="banner-slide__bg" style="background:linear-gradient(135deg,#ff6f00,#e65100)"></div>
            <div class="banner-slide__content">
              <span class="banner-tag">💊 New Arrivals</span>
              <h2>Up to 20% Off<br>on Vitamins</h2>
              <p>Stay healthy, save more daily</p>
              <a href="shop.php?cat=vitamins" class="btn btn--white">Explore <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="banner-slide__art">⭐</div>
          </div>
          <div class="banner-slide">
            <div class="banner-slide__bg" style="background:linear-gradient(135deg,#1565c0,#0d47a1)"></div>
            <div class="banner-slide__content">
              <span class="banner-tag">🚚 Free Delivery</span>
              <h2>Order Over ৳500,<br>Deliver Free</h2>
              <p>Fast and safe delivery countrywide</p>
              <a href="shop.php" class="btn btn--white">Order Now <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="banner-slide__art">🚚</div>
          </div>
        <?php else: ?>
          <?php foreach ($banners as $i => $banner): ?>
            <div class="banner-slide <?= $i===0?'active':'' ?>">
              <img src="<?= SITE_URL.'/images/banner/'.htmlspecialchars($banner['image']) ?>" alt="<?= htmlspecialchars($banner['title']??'') ?>" loading="<?= $i?'lazy':'eager' ?>"/>
              <div class="banner-slide__content">
                <?php if ($banner['title']): ?><h2><?= htmlspecialchars($banner['title']) ?></h2><?php endif; ?>
                <?php if ($banner['subtitle']): ?><p><?= htmlspecialchars($banner['subtitle']) ?></p><?php endif; ?>
                <a href="<?= htmlspecialchars($banner['link']) ?>" class="btn btn--white">Shop Now <i class="fa-solid fa-arrow-right"></i></a>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>

        <div class="banner-dots">
          <?php $total = empty($banners) ? 3 : count($banners); for ($i=0;$i<$total;$i++): ?>
            <span class="<?= $i===0?'active':'' ?>"></span>
          <?php endfor; ?>
        </div>
        <button class="slider-arrow slider-arrow--prev" aria-label="Prev"><i class="fa-solid fa-chevron-left"></i></button>
        <button class="slider-arrow slider-arrow--next" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
      </div>

      <!-- Side promo (desktop only) -->
      <div class="hero-side" style="display:none">
        <a href="shop.php?cat=vitamins" style="display:flex;align-items:center;justify-content:space-between;padding:14px;border-radius:12px;background:linear-gradient(135deg,#1b8a4c,#0f5c30);color:#fff;font-size:.82rem">
          <div><span style="opacity:.8;font-size:.7rem">Daily Vitamins</span><strong style="display:block;font-family:var(--font-head)">Up to 20% Off</strong></div>
          <i class="fa-solid fa-star-of-life" style="font-size:1.8rem;opacity:.4"></i>
        </a>
        <a href="shop.php?cat=baby-care" style="display:flex;align-items:center;justify-content:space-between;padding:14px;border-radius:12px;background:linear-gradient(135deg,#ff6f00,#e65100);color:#fff;font-size:.82rem">
          <div><span style="opacity:.8;font-size:.7rem">Baby & Mother</span><strong style="display:block;font-family:var(--font-head)">Special Care</strong></div>
          <i class="fa-solid fa-baby" style="font-size:1.8rem;opacity:.4"></i>
        </a>
        <a href="shop.php?cat=surgical" style="display:flex;align-items:center;justify-content:space-between;padding:14px;border-radius:12px;background:linear-gradient(135deg,#1565c0,#0d47a1);color:#fff;font-size:.82rem">
          <div><span style="opacity:.8;font-size:.7rem">Surgical</span><strong style="display:block;font-family:var(--font-head)">Equipment</strong></div>
          <i class="fa-solid fa-kit-medical" style="font-size:1.8rem;opacity:.4"></i>
        </a>
      </div>
    </div>
  </div>
</section>

<!-- Trust Strip -->
<div class="trust-strip">
  <div class="container trust-strip__inner">
    <div class="trust-item"><i class="fa-solid fa-truck-fast"></i><div><strong>Fast Delivery</strong><span>Order before 6 PM</span></div></div>
    <div class="trust-item"><i class="fa-solid fa-shield-halved"></i><div><strong>100% Genuine</strong><span>Verified medicines</span></div></div>
    <div class="trust-item"><i class="fa-solid fa-rotate-left"></i><div><strong>Easy Return</strong><span>7-day return policy</span></div></div>
    <div class="trust-item"><i class="fa-solid fa-headset"></i><div><strong>24/7 Support</strong><span>Always here for you</span></div></div>
  </div>
</div>

<!-- Categories -->
<section class="section">
  <div class="container">
    <h2 class="section__title">Shop by Category</h2>
    <div class="cat-grid">
      <?php foreach ($categories as $cat): ?>
        <a href="shop.php?cat=<?= $cat['slug'] ?>" class="cat-card">
          <div class="cat-card__icon"><i class="fa-solid <?= htmlspecialchars($cat['icon']) ?>"></i></div>
          <div class="cat-card__name"><?= htmlspecialchars($cat['name']) ?></div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Offer Strip -->
<div class="container">
  <div class="offer-strip">
    <i class="fa-solid fa-bolt"></i>
    <div><h3>Flash Offer — Today Only!</h3><p>Get extra 10% off. Use code: <strong>MEDI10</strong></p></div>
    <a href="shop.php" class="btn btn--white btn--sm" style="margin-left:auto;flex-shrink:0">Shop Now</a>
  </div>
</div>

<!-- Featured Products -->
<section class="section">
  <div class="container">
    <div class="section-header">
      <h2 class="section__title">Latest Medicines</h2>
      <a href="shop.php" class="view-all">View All <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="product-grid">
      <?php foreach ($featured as $p): include 'includes/product_card.php'; endforeach; ?>
      <?php if (empty($featured)): ?><p style="color:var(--text-muted);font-size:.88rem">No products yet. Add from admin panel.</p><?php endif; ?>
    </div>
  </div>
</section>

<!-- Rx Banner -->
<div class="container">
  <div class="rx-banner">
    <div class="rx-banner__icon"><i class="fa-solid fa-file-prescription"></i></div>
    <div class="rx-banner__text">
      <h3>Need Prescription Medicines?</h3>
      <p>Upload your prescription and we'll prepare your order safely.</p>
    </div>
    <a href="login.php" class="btn btn--white btn--sm" style="flex-shrink:0;margin-left:auto"><i class="fa-solid fa-upload"></i> Upload Rx</a>
  </div>
</div>

<!-- Discounted Products -->
<?php if (!empty($discounted)): ?>
<section class="section">
  <div class="container">
    <div class="section-header">
      <h2 class="section__title" style="color:var(--red)"><i class="fa-solid fa-fire fa-sm"></i> Hot Deals</h2>
      <a href="shop.php?sort=discount" class="view-all">View All <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="product-grid">
      <?php foreach ($discounted as $p): include 'includes/product_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- Promo Duo -->
<div class="container">
  <div class="promo-duo">
    <a href="shop.php?cat=vitamins" class="promo-duo__card" style="background:linear-gradient(135deg,#e8f5ee,#b2dfdb)">
      <div><span>Daily Wellness</span><h3>Vitamins & Supplements</h3><p>Boost immunity & energy</p><span class="btn btn--primary btn--sm">Shop Now</span></div>
      <i class="fa-solid fa-star-of-life promo-duo__icon" style="color:#1b8a4c"></i>
    </a>
    <a href="shop.php?cat=skin-care" class="promo-duo__card" style="background:linear-gradient(135deg,#fff3e0,#ffe0b2)">
      <div><span>Glow Up</span><h3>Skin Care Range</h3><p>Dermatologist-approved</p><span class="btn btn--accent btn--sm">Shop Now</span></div>
      <i class="fa-solid fa-hand-sparkles promo-duo__icon" style="color:#ff6f00"></i>
    </a>
  </div>
</div>

<!-- Why Us -->
<section class="section why-section">
  <div class="container">
    <h2 class="section__title" style="justify-content:center;margin-bottom:20px">Why Choose <?= SITE_NAME ?>?</h2>
    <div class="why-grid">
      <div class="why-card"><div class="why-card__icon"><i class="fa-solid fa-certificate"></i></div><h4>Licensed Pharmacy</h4><p>All products from government-licensed manufacturers.</p></div>
      <div class="why-card"><div class="why-card__icon"><i class="fa-solid fa-user-doctor"></i></div><h4>Expert Pharmacists</h4><p>Certified pharmacists review every prescription order.</p></div>
      <div class="why-card"><div class="why-card__icon"><i class="fa-solid fa-lock"></i></div><h4>Secure Payments</h4><p>bKash, Nagad, Card or Cash on Delivery — your choice.</p></div>
      <div class="why-card"><div class="why-card__icon"><i class="fa-solid fa-temperature-low"></i></div><h4>Cold-Chain Storage</h4><p>Temperature-sensitive medicines stored with proper care.</p></div>
    </div>
  </div>
</section>

<!-- App Banner -->
<div class="container">
  <div class="app-banner">
    <div class="app-banner__text">
      <h3>Download Our App</h3>
      <p>Order faster. Get exclusive app-only offers.</p>
      <div class="app-banner__btns">
        <a href="#" class="store-btn"><i class="fa-brands fa-google-play"></i><div><span>Get it on</span><strong>Google Play</strong></div></a>
        <a href="#" class="store-btn"><i class="fa-brands fa-apple"></i><div><span>Download on</span><strong>App Store</strong></div></a>
      </div>
    </div>
    <div class="app-banner__art"><i class="fa-solid fa-mobile-screen-button"></i></div>
  </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const slides = document.querySelectorAll('.banner-slide');
  const dots   = document.querySelectorAll('.banner-dots span');
  let current  = 0, timer;

  function goTo(idx) {
    slides[current]?.classList.remove('active');
    dots[current]?.classList.remove('active');
    current = (idx + slides.length) % slides.length;
    slides[current]?.classList.add('active');
    dots[current]?.classList.add('active');
  }
  function startAuto() { timer = setInterval(() => goTo(current + 1), 4500); }

  if (slides.length > 0) { goTo(0); startAuto(); }
  dots.forEach((d, i) => d.addEventListener('click', () => { clearInterval(timer); goTo(i); startAuto(); }));
  document.querySelector('.slider-arrow--prev')?.addEventListener('click', () => { clearInterval(timer); goTo(current - 1); startAuto(); });
  document.querySelector('.slider-arrow--next')?.addEventListener('click', () => { clearInterval(timer); goTo(current + 1); startAuto(); });

  // Show desktop side cards on lg screens
  if (window.innerWidth >= 1024) {
    document.querySelector('.hero-side').style.display = 'flex';
  }
});
</script>
