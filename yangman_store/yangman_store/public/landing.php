<?php
$hasDb = file_exists(__DIR__ . '/../includes/db.php');
if ($hasDb) require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

$loggedIn = isset($_SESSION['user']);
$styleVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();

function le(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

// Build a web-accessible URL for a local uploads path based on current script location
function uploads_url(string $relPath): string {
  $relPath = ltrim($relPath, '/');
  if (!isset($_SERVER['SCRIPT_NAME'])) return 'uploads/' . $relPath;
  $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
  if ($base === '\\' || $base === '.') $base = '';
  return $base . '/uploads/' . $relPath;
}

function resolve_image_url(string $path): string {
  $path = trim($path);
  if ($path === '') return '';
  if (preg_match('#^https?://#i', $path)) return $path;
  $path = preg_replace('#^\./+#', '', $path);
  $path = preg_replace('#^\.\./+#', '', $path);
  if (strpos($path, 'uploads/') === 0) {
    return uploads_url(basename($path));
  }
  return uploads_url(basename($path));
}

function lc(array $content, string $key, string $field, string $default = ''): string {
  return trim((string)($content[$key][$field] ?? '')) ?: $default;
}

// ── Default content ──────────────────────────────────────
$content = [
  'hero_title' => [
    'section_title'       => 'Your Shirts, Your Way',
    'section_description' => 'Fast ordering, real-time inventory, and custom shirt design — all in one platform built for Yangman\'s 11 branches across Oriental Mindoro.',
    'button_text'         => 'Get Started',
    'button_link'         => 'auth/login.php',
    'image_url'           => 'uploads/IMG_20260430_091656_758.jpg',
  ],
  'tagline' => [
    'section_title'       => 'Online Ordering & Custom Shirts',
    'section_description' => 'Discover ready-made designs or customize your own',
  ],
  'features' => [
    'section_title'       => 'Why Yangman?',
    'section_description' => 'Multi-branch management|Real-time POS & inventory|Custom shirt orders|Online shop with cart|Audit trail & reports|11 branches covered',
  ],
  'products' => [
    'section_title'       => 'Featured Products',
    'section_description' => 'Explore our available shirt designs and styles.',
    'button_text'         => 'Browse All Products →',
    'button_link'         => 'auth/login.php',
  ],
  'custom_order' => [
    'section_title'       => 'Design Your Own Shirt',
    'section_description' => 'Upload your design, pick colors & sizes, and submit a custom order in minutes. We\'ll quote you fast.',
    'button_text'         => 'Start Custom Order →',
    'button_link'         => 'auth/login.php',
  ],
  'stats_branches' => [
    'section_title'       => '11 Branches',
    'section_description' => 'Serving all major areas in Oriental Mindoro',
    'button_text'         => '🏪',
  ],
  'stats_inventory' => [
    'section_title'       => 'Live Inventory',
    'section_description' => 'Check stock levels before you order',
    'button_text'         => '📦',
  ],
  'stats_custom' => [
    'section_title'       => 'Custom Shirts',
    'section_description' => 'Submit your design, get a quote fast',
    'button_text'         => '🎨',
  ],
  'how_it_works' => [
    'section_title'       => 'How It Works',
    'section_description' => 'Simple, fast, and transparent — from selection to delivery.',
  ],
  'how_steps' => [
    'section_title'       => 'Steps',
    'section_description' => 'Choose a Shirt::Browse ready-made items or pick a base for your custom design.|Place Your Order::Submit details, preferred size and color, and payment method.|Track & Receive::Get real-time status updates until your order is ready.',
  ],
  'branches' => [
    'section_title'       => 'Our Branches',
    'section_description' => 'Find us across Oriental Mindoro.',
  ],
  'branch_list' => [
    'section_title'       => 'Branch List',
    'section_description' => 'Gloria|Pinamalayan|Bongabong|Naujan|Socorro|Calapan|Bansud|Bulalacao|Baco|Victoria|Roxas',
  ],
  'support' => [
    'section_title'       => 'Need Help?',
    'section_description' => 'We\'re here to assist with orders, customization, and branch inquiries.',
  ],
  'support_hours' => [
    'section_title'       => '⏰ Business Hours',
    'section_description' => 'Monday to Saturday · 8:00 AM – 6:00 PM',
  ],
  'support_contact' => [
    'section_title'       => '📞 Contact Us',
    'section_description' => 'Email: support@yangman.local|Phone: 0917-000-0000',
  ],
  'support_bulk' => [
    'section_title'       => '🎓 Bulk Orders',
    'section_description' => 'Schools and events? We offer custom packages. Get in touch!',
  ],
];

// ── Pull live content from DB ────────────────────────────
if (isset($conn) && $conn instanceof mysqli) {
    $res = $conn->query('SELECT section_key, section_title, section_description, image_url, button_text, button_link FROM landing_page_content WHERE is_visible=1 ORDER BY display_order ASC');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $key = (string)($row['section_key'] ?? '');
            if ($key === '') continue;
            $content[$key] = [
                'section_title'       => (string)($row['section_title'] ?? ''),
                'section_description' => (string)($row['section_description'] ?? ''),
                'image_url'           => (string)($row['image_url'] ?? ''),
                'button_text'         => (string)($row['button_text'] ?? ''),
                'button_link'         => (string)($row['button_link'] ?? ''),
            ];
        }
    }
}

$heroTitle   = lc($content, 'hero_title', 'section_title', 'Your Shirts, Your Way');
$heroDesc    = lc($content, 'hero_title', 'section_description', '');
$heroBtnText = lc($content, 'hero_title', 'button_text', 'Get Started');
$heroBtnLink = 'auth/login.php';
$heroImage   = resolve_image_url(lc($content, 'hero_title', 'image_url', 'uploads/IMG_20260430_091656_758.jpg'));

$taglineTitle = lc($content, 'tagline', 'section_title', 'Online Ordering & Custom Shirts');
$taglineText  = lc($content, 'tagline', 'section_description', '');

$featuresTitle = lc($content, 'features', 'section_title', 'Why Yangman?');
$featuresRaw   = lc($content, 'features', 'section_description', '');
$featuresList  = array_values(array_filter(array_map('trim', explode('|', $featuresRaw ?: 'Multi-branch management|POS & inventory|Custom shirt orders'))));
if (!$featuresList) $featuresList = ['Multi-branch management', 'POS & inventory', 'Custom shirt orders'];

$productsTitle = lc($content, 'products', 'section_title', 'Featured Products');
$productsDesc = lc($content, 'products', 'section_description', 'Explore our available shirt designs and styles.');
$productsBtnText = lc($content, 'products', 'button_text', 'Browse All Products →');
$productsBtnLink = $loggedIn ? 'client/shop.php' : 'auth/login.php';

$customTitle = lc($content, 'custom_order', 'section_title', 'Design Your Own Shirt');
$customDesc = lc($content, 'custom_order', 'section_description', 'Upload your design, pick colors & sizes, and submit a custom order in minutes. We\'ll quote you fast.');
$customBtnText = lc($content, 'custom_order', 'button_text', 'Start Custom Order →');
$customBtnLink = $loggedIn ? 'client/customer_canvasing.php' : 'auth/login.php';

$statsBranchesTitle = lc($content, 'stats_branches', 'section_title', '11 Branches');
$statsBranchesDesc = lc($content, 'stats_branches', 'section_description', 'Serving all major areas in Oriental Mindoro');
$statsBranchesIcon = lc($content, 'stats_branches', 'button_text', '🏪');

$statsInventoryTitle = lc($content, 'stats_inventory', 'section_title', 'Live Inventory');
$statsInventoryDesc = lc($content, 'stats_inventory', 'section_description', 'Check stock levels before you order');
$statsInventoryIcon = lc($content, 'stats_inventory', 'button_text', '📦');

$statsCustomTitle = lc($content, 'stats_custom', 'section_title', 'Custom Shirts');
$statsCustomDesc = lc($content, 'stats_custom', 'section_description', 'Submit your design, get a quote fast');
$statsCustomIcon = lc($content, 'stats_custom', 'button_text', '🎨');

$howTitle = lc($content, 'how_it_works', 'section_title', 'How It Works');
$howDesc = lc($content, 'how_it_works', 'section_description', 'Simple, fast, and transparent — from selection to delivery.');
$stepsRaw = lc($content, 'how_steps', 'section_description', 'Choose a Shirt::Browse ready-made items or pick a base for your custom design.|Place Your Order::Submit details, preferred size and color, and payment method.|Track & Receive::Get real-time status updates until your order is ready.');
$steps = [];
foreach (array_values(array_filter(array_map('trim', explode('|', $stepsRaw)))) as $index => $rawStep) {
  $parts = explode('::', $rawStep, 2);
  $steps[] = [
    sprintf('%02d', $index + 1),
    trim($parts[0] ?? ''),
    trim($parts[1] ?? ''),
  ];
}
if (!$steps) {
  $steps = [
    ['01', 'Choose a Shirt', 'Browse ready-made items or pick a base for your custom design.'],
    ['02', 'Place Your Order', 'Submit details, preferred size and color, and payment method.'],
    ['03', 'Track & Receive', 'Get real-time status updates until your order is ready.'],
  ];
}

$branchesTitle = lc($content, 'branches', 'section_title', 'Our Branches');
$branchesDesc = lc($content, 'branches', 'section_description', 'Find us across Oriental Mindoro.');
$branchListRaw = lc($content, 'branch_list', 'section_description', 'Gloria|Pinamalayan|Bongabong|Naujan|Socorro|Calapan|Bansud|Bulalacao|Baco|Victoria|Roxas');
$branchListItems = array_values(array_filter(array_map('trim', explode('|', $branchListRaw))));
$branchListText = $branchListItems ? implode(' · ', $branchListItems) : 'Gloria · Pinamalayan · Bongabong · Naujan · Socorro · Calapan · Bansud · Bulalacao · Baco · Victoria · Roxas';

$supportTitle = lc($content, 'support', 'section_title', 'Need Help?');
$supportDesc = lc($content, 'support', 'section_description', 'We\'re here to assist with orders, customization, and branch inquiries.');

$supportHoursTitle = lc($content, 'support_hours', 'section_title', '⏰ Business Hours');
$supportHoursDesc = lc($content, 'support_hours', 'section_description', 'Monday to Saturday · 8:00 AM – 6:00 PM');

$supportContactTitle = lc($content, 'support_contact', 'section_title', '📞 Contact Us');
$supportContactRaw = lc($content, 'support_contact', 'section_description', 'Email: support@yangman.local|Phone: 0917-000-0000');
$supportContactDesc = implode('<br>', array_map('le', array_values(array_filter(array_map('trim', explode('|', $supportContactRaw))))));
if ($supportContactDesc === '') {
  $supportContactDesc = 'Email: support@yangman.local<br>Phone: 0917-000-0000';
}

$supportBulkTitle = lc($content, 'support_bulk', 'section_title', '🎓 Bulk Orders');
$supportBulkDesc = lc($content, 'support_bulk', 'section_description', 'Schools and events? We offer custom packages. Get in touch!');

// Pull live products (up to 4) and normalize image URLs
$liveProducts = [];
if (isset($conn) && $conn instanceof mysqli) {
  // Check if featured products are configured in landing content
  $featuredRes = $conn->query('SELECT button_text FROM landing_page_content WHERE section_key="products" AND is_visible=1 LIMIT 1');
  $featuredProductIds = [];
  if ($featuredRes && $row = $featuredRes->fetch_assoc()) {
    $buttonText = (string)($row['button_text'] ?? '');
    if (strpos($buttonText, 'featured:') === 0) {
      $featuredProductIds = array_filter(array_map('intval', explode(',', str_replace('featured:', '', $buttonText))));
    }
  }
  
  // Query products
  if (!empty($featuredProductIds)) {
    // Use selected featured products in specified order
    $placeholders = implode(',', array_map('intval', $featuredProductIds));
    $pRes = $conn->query('SELECT COALESCE(NULLIF(name,""), product_name) dname, price, image_url FROM products WHERE id IN (' . $placeholders . ') AND is_active=1 AND deleted_at IS NULL AND image_url != "" LIMIT 4');
  } else {
    // Fallback to 4 most recent active products
    $pRes = $conn->query('SELECT COALESCE(NULLIF(name,""), product_name) dname, price, image_url FROM products WHERE is_active=1 AND deleted_at IS NULL AND image_url != "" ORDER BY id DESC LIMIT 4');
  }
  
  if ($pRes) {
    while ($p = $pRes->fetch_assoc()) {
      $img = trim((string)($p['image_url'] ?? ''));
      if ($img === '') continue;
      $p['image_url'] = resolve_image_url($img);
      $liveProducts[] = $p;
    }
  }
}

// Fallback product showcase — use real uploaded images when available
$_uploadedImg = file_exists(__DIR__ . '/uploads/IMG_20260430_091656_758.jpg')
    ? 'uploads/IMG_20260430_091656_758.jpg'
    : 'https://placehold.co/700x400/f1f5f9/94a3b8?text=No+Image';

$fallbackProducts = [
    ['dname' => 'Classic Black Tee', 'price' => 350, 'image_url' => $_uploadedImg],
    ['dname' => 'White Premium Tee', 'price' => 390, 'image_url' => $_uploadedImg],
    ['dname' => 'Navy Polo Shirt',   'price' => 520, 'image_url' => $_uploadedImg],
    ['dname' => 'Gray Hoodie',       'price' => 780, 'image_url' => $_uploadedImg],
];
$displayProducts = count($liveProducts) >= 2 ? $liveProducts : $fallbackProducts;

// If products found have missing local files, try using files directly from public/uploads
$needUploadsFallback = true;
foreach ($displayProducts as $p) {
  $img = trim((string)($p['image_url'] ?? ''));
  if ($img === '') continue;
  if (preg_match('#^https?://#i', $img)) {
    // remote image exists (assume ok)
    $needUploadsFallback = false;
    break;
  }
  $local = __DIR__ . '/' . ltrim($img, '/');
  if (file_exists($local)) {
    $needUploadsFallback = false;
    break;
  }
}

if ($needUploadsFallback) {
  $uploads = glob(__DIR__ . '/uploads/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE);
  if ($uploads && count($uploads) > 0) {
    shuffle($uploads);
    foreach ($displayProducts as $index => &$product) {
      if (!isset($uploads[$index])) {
        break;
      }
      $product['image_url'] = resolve_image_url('uploads/' . basename($uploads[$index]));
    }
    unset($product);
  }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= le($heroTitle) ?> — Yangman</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css?v=<?= (int)$styleVersion ?>">
  <style>
    /* Landing-only extras */
    .fade-up { opacity: 0; transform: translateY(22px); transition: opacity 0.65s cubic-bezier(.16,1,.3,1), transform 0.65s cubic-bezier(.16,1,.3,1); }
    .fade-up.visible { opacity: 1; transform: translateY(0); }
  </style>
</head>
<body class="landing-page">

  <!-- ── HERO ──────────────────────────────────────────── -->
  <header class="landing-hero">
    <nav class="landing-nav container">
      <a href="landing.php" class="brand">Yang<span>man</span></a>
      <div class="nav-links">
        <a href="#products">Products</a>
        <a href="#custom-order">Custom</a>
        <a href="#features">Features</a>
        <a href="#how-it-works">How It Works</a>
        <a href="#branches">Branches</a>
      </div>
      <div style="display:flex;gap:0.5rem;align-items:center;">
        <?php if ($loggedIn): ?>
          <a href="auth/login.php?force_login=1" class="nav-cta">Login →</a>
        <?php else: ?>
          <a href="auth/register.php" class="btn btn-ghost" style="font-size:0.82rem;padding:0.4rem 0.85rem;">Register</a>
          <a href="auth/login.php" class="nav-cta">Login →</a>
        <?php endif; ?>
      </div>
    </nav>

    <div class="hero-content container">
      <div class="hero-copy">
        <div class="hero-badge">
          <span class="hero-badge-dot"></span>
          <?= le($taglineTitle) ?>
        </div>
        <h2><?= le($heroTitle) ?></h2>
        <p class="hero-subtitle"><?= le($heroDesc) ?></p>
        <div class="hero-actions">
          <a href="<?= le($heroBtnLink) ?>" class="btn btn-primary"><?= le($heroBtnText) ?></a>
          <a href="auth/login.php" class="btn btn-ghost">Shop Now</a>
          <a href="auth/register.php" class="btn btn-outline">Register</a>
        </div>
      </div>
      <div class="hero-image-wrap fade-up visible">
        <img src="<?= le($heroImage) ?>" alt="Yangman shirts" class="hero-image"
             onerror="this.src='https://placehold.co/1400x800/f1f5f9/94a3b8?text=Yangman+Shirts'">
      </div>
    </div>
  </header>

  <main>
    <!-- ── Stats Strip ──────────────────────────────────── -->
    <section class="section container info-strip">
      <article class="stat-card fade-up">
        <div class="stat-card-icon" style="background:#fff7ed;"><?= le($statsBranchesIcon) ?></div>
        <h3><?= le($statsBranchesTitle) ?></h3>
        <p><?= le($statsBranchesDesc) ?></p>
      </article>
      <article class="stat-card fade-up" style="transition-delay:80ms">
        <div class="stat-card-icon" style="background:#f0fdf4;"><?= le($statsInventoryIcon) ?></div>
        <h3><?= le($statsInventoryTitle) ?></h3>
        <p><?= le($statsInventoryDesc) ?></p>
      </article>
      <article class="stat-card fade-up" style="transition-delay:160ms">
        <div class="stat-card-icon" style="background:#faf5ff;"><?= le($statsCustomIcon) ?></div>
        <h3><?= le($statsCustomTitle) ?></h3>
        <p><?= le($statsCustomDesc) ?></p>
      </article>
    </section>

    <!-- ── Products ─────────────────────────────────────── -->
    <section class="section container" id="products">
      <div class="section-head fade-up">
        <h3><?= le($productsTitle) ?></h3>
        <p><?= le($productsDesc) ?></p>
      </div>
      <div class="product-grid">
        <?php foreach ($displayProducts as $i => $p): ?>
          <article class="product-card fade-up" style="transition-delay:<?= $i*70 ?>ms">
            <img src="<?= le($p['image_url']) ?>" alt="<?= le($p['dname']) ?>"
                 onerror="this.src='https://placehold.co/700x400/f1f5f9/94a3b8?text=No+Image'">
            <div class="product-info">
              <h4><?= le($p['dname']) ?></h4>
              <p class="price">&#8369;<?= number_format((float)$p['price'], 2) ?></p>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <div style="text-align:center;margin-top:1.5rem;">
        <a href="<?= le($productsBtnLink) ?>" class="btn btn-primary"><?= le($productsBtnText) ?></a>
      </div>
    </section>

    <!-- ── Custom Order CTA ─────────────────────────────── -->
    <section class="section custom-order" id="custom-order">
      <div class="container custom-order-inner">
        <div>
          <h3><?= le($customTitle) ?></h3>
          <p><?= le($customDesc) ?></p>
        </div>
        <a href="<?= le($customBtnLink) ?>" class="btn btn-primary" style="white-space:nowrap;"><?= le($customBtnText) ?></a>
      </div>
    </section>

    <!-- ── Features ─────────────────────────────────────── -->
    <section class="section container" id="features">
      <div class="section-head fade-up">
        <h3><?= le($featuresTitle) ?></h3>
        <p>Everything you need — from ordering to fulfillment.</p>
      </div>
      <div class="feature-grid">
        <?php foreach ($featuresList as $i => $fi): ?>
          <article class="feature-card fade-up" style="transition-delay:<?= $i*50 ?>ms"><?= le($fi) ?></article>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- ── How It Works ──────────────────────────────────── -->
    <section class="section section-muted" id="how-it-works">
      <div class="container">
        <div class="section-head fade-up">
          <h3><?= le($howTitle) ?></h3>
          <p><?= le($howDesc) ?></p>
        </div>
        <div class="steps-grid">
          <?php foreach ($steps as $i => $s): ?>
            <article class="step-card fade-up" style="transition-delay:<?= $i*80 ?>ms">
              <span><?= $s[0] ?></span>
              <h4><?= le($s[1]) ?></h4>
              <p><?= le($s[2]) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- ── Branches ──────────────────────────────────────── -->
    <section class="section container" id="branches">
      <div class="section-head fade-up">
        <h3><?= le($branchesTitle) ?></h3>
        <p><?= le($branchesDesc) ?></p>
      </div>
      <p class="branch-list fade-up">
        <?= le($branchListText) ?>
      </p>
    </section>

    <!-- ── Support ───────────────────────────────────────── -->
    <section class="section section-muted" id="support">
      <div class="container">
        <div class="section-head fade-up">
          <h3><?= le($supportTitle) ?></h3>
          <p><?= le($supportDesc) ?></p>
        </div>
        <div class="support-grid">
          <article class="support-card fade-up">
            <h4><?= le($supportHoursTitle) ?></h4>
            <p><?= le($supportHoursDesc) ?></p>
          </article>
          <article class="support-card fade-up" style="transition-delay:80ms">
            <h4><?= le($supportContactTitle) ?></h4>
            <p><?= $supportContactDesc ?></p>
          </article>
          <article class="support-card fade-up" style="transition-delay:160ms">
            <h4><?= le($supportBulkTitle) ?></h4>
            <p><?= le($supportBulkDesc) ?></p>
          </article>
        </div>
      </div>
    </section>
  </main>

  <footer class="landing-footer">
    <div class="container" style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
      <p>&copy; <span id="year"></span> Yangman Ordering System. All rights reserved.</p>
      <div style="display:flex;gap:1rem;">
        <a href="auth/login.php" style="color:#94a3b8;font-size:0.82rem;text-decoration:none;">Login</a>
        <a href="auth/register.php" style="color:#94a3b8;font-size:0.82rem;text-decoration:none;">Register</a>
        <a href="<?= $loggedIn ? 'client/shop.php' : 'auth/login.php' ?>" style="color:#94a3b8;font-size:0.82rem;text-decoration:none;">Shop</a>
      </div>
    </div>
  </footer>

  <script>
  document.getElementById('year').textContent = new Date().getFullYear();

  // Scroll-triggered fade-up
  var observer = new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      if(e.isIntersecting){ e.target.classList.add('visible'); observer.unobserve(e.target); }
    });
  }, { threshold: 0.12 });
  document.querySelectorAll('.fade-up').forEach(function(el){ observer.observe(el); });
  </script>
</body>
</html>