<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin']);

$user = current_user();
$msg = '';

$requiredSections = [
  'hero_title' => ['Manage sales, stock, and custom orders in one system.', 'This platform supports branch-level inventory, role-based user access, POS-style sales entries, order management, and activity audit logs.', null, 'Get Started', 'index.php', 0, 1],
  'features' => ['Included Features', 'Dashboard with sales charts|Point of Sale (POS)|Products and inventory|Online/customized orders|Custom shirt workflow|Audit trail monitoring', null, null, null, 1, 1],
  'tagline' => ['Built for multi-branch operations', '11-branch shirt customization and inventory system', null, null, null, 2, 1],
  'stats_branches' => ['11 Branches', 'Serving all major areas in Oriental Mindoro', null, '🏪', null, 3, 1],
  'stats_inventory' => ['Live Inventory', 'Check stock levels before you order', null, '📦', null, 4, 1],
  'stats_custom' => ['Custom Shirts', 'Submit your design, get a quote fast', null, '🎨', null, 5, 1],
  'products' => ['Featured Products', 'Explore our available shirt designs and styles.', null, 'Browse All Products →', 'shop.php', 6, 1],
  'custom_order' => ['Design Your Own Shirt', 'Upload your design, pick colors & sizes, and submit a custom order in minutes. We\'ll quote you fast.', null, 'Start Custom Order →', 'customer_canvasing.php', 7, 1],
  'how_it_works' => ['How It Works', 'Simple, fast, and transparent — from selection to delivery.', null, null, null, 8, 1],
  'how_steps' => ['Steps', 'Choose a Shirt::Browse ready-made items or pick a base for your custom design.|Place Your Order::Submit details, preferred size and color, and payment method.|Track & Receive::Get real-time status updates until your order is ready.', null, null, null, 9, 1],
  'branches' => ['Our Branches', 'Find us across Oriental Mindoro.', null, null, null, 10, 1],
  'branch_list' => ['Branch List', 'Gloria|Pinamalayan|Bongabong|Naujan|Socorro|Calapan|Bansud|Bulalacao|Baco|Victoria|Roxas', null, null, null, 11, 1],
  'support' => ['Need Help?', 'We\'re here to assist with orders, customization, and branch inquiries.', null, null, null, 12, 1],
  'support_hours' => ['⏰ Business Hours', 'Monday to Saturday · 8:00 AM – 6:00 PM', null, null, null, 13, 1],
  'support_contact' => ['📞 Contact Us', 'Email: support@yangman.local|Phone: 0917-000-0000', null, null, null, 14, 1],
  'support_bulk' => ['🎓 Bulk Orders', 'Schools and events? We offer custom packages. Get in touch!', null, null, null, 15, 1],
];

$sectionGuides = [
  'hero_title' => [
    'label' => 'Hero Banner',
    'summary' => 'Main top section on landing page.',
    'description_hint' => 'Use plain paragraph text.',
    'description_example' => 'Fast ordering, real-time inventory, and custom shirt design in one place.',
    'title_placeholder' => 'Your Shirts, Your Way',
    'description_placeholder' => 'Fast ordering, real-time inventory, and custom shirt design in one place.',
    'button_text_placeholder' => 'Get Started',
    'button_link_placeholder' => 'index.php',
    'image_url_placeholder' => 'https://yourdomain.com/hero-image.jpg',
  ],
  'tagline' => [
    'label' => 'Tagline',
    'summary' => 'Small heading/badge text near hero.',
    'description_hint' => 'Use plain short text.',
    'description_example' => '11-branch shirt customization and inventory system',
    'title_placeholder' => 'Online Ordering & Custom Shirts',
  ],
  'features' => [
    'label' => 'Features List',
    'summary' => 'Feature cards/list shown in landing page.',
    'description_hint' => 'Separate items using pipe | character.',
    'description_example' => 'Multi-branch management|POS & inventory|Custom shirt orders',
  ],
  'stats_branches' => [
    'label' => 'Stats Card: Branches',
    'summary' => 'First stats card in strip section.',
    'description_hint' => 'Short supporting line only.',
    'description_example' => 'Serving all major areas in Oriental Mindoro',
    'button_text_label' => 'Icon (emoji/text)',
    'button_text_placeholder' => '🏪',
  ],
  'stats_inventory' => [
    'label' => 'Stats Card: Inventory',
    'summary' => 'Second stats card in strip section.',
    'description_hint' => 'Short supporting line only.',
    'description_example' => 'Check stock levels before you order',
    'button_text_label' => 'Icon (emoji/text)',
    'button_text_placeholder' => '📦',
  ],
  'stats_custom' => [
    'label' => 'Stats Card: Custom',
    'summary' => 'Third stats card in strip section.',
    'description_hint' => 'Short supporting line only.',
    'description_example' => 'Submit your design, get a quote fast',
    'button_text_label' => 'Icon (emoji/text)',
    'button_text_placeholder' => '🎨',
  ],
  'products' => [
    'label' => 'Products Section Header',
    'summary' => 'Heading/intro/CTA for featured products block.',
    'description_hint' => 'Use plain text.',
    'description_example' => 'Explore our available shirt designs and styles.',
    'button_text_placeholder' => 'Browse All Products →',
    'button_link_placeholder' => 'shop.php',
  ],
  'custom_order' => [
    'label' => 'Custom Order CTA',
    'summary' => 'Call-to-action block before features.',
    'description_hint' => 'Use plain text paragraph.',
    'description_example' => 'Upload your design and submit a custom order in minutes.',
    'button_text_placeholder' => 'Start Custom Order →',
    'button_link_placeholder' => 'customer_canvasing.php',
  ],
  'how_it_works' => [
    'label' => 'How It Works Header',
    'summary' => 'Title and short intro for the steps section.',
    'description_hint' => 'Use plain sentence text.',
    'description_example' => 'Simple, fast, and transparent — from selection to delivery.',
  ],
  'how_steps' => [
    'label' => 'How It Works Steps',
    'summary' => 'Step cards content.',
    'description_hint' => 'Format: Step Title::Step Description and separate each step with |',
    'description_example' => 'Choose a Shirt::Browse ready-made items.|Place Your Order::Submit your details.|Track & Receive::Monitor status updates.',
  ],
  'branches' => [
    'label' => 'Branches Header',
    'summary' => 'Title and subtitle for branches section.',
    'description_hint' => 'Use plain sentence text.',
    'description_example' => 'Find us across Oriental Mindoro.',
  ],
  'branch_list' => [
    'label' => 'Branch Names',
    'summary' => 'List of branch names shown in one line.',
    'description_hint' => 'Separate branch names using pipe | character.',
    'description_example' => 'Gloria|Pinamalayan|Bongabong|Naujan',
  ],
  'support' => [
    'label' => 'Support Header',
    'summary' => 'Title and subtitle for support section.',
    'description_hint' => 'Use plain sentence text.',
    'description_example' => 'We\'re here to assist with orders and inquiries.',
  ],
  'support_hours' => [
    'label' => 'Support Card: Business Hours',
    'summary' => 'Business hours support card content.',
    'description_hint' => 'Use plain text.',
    'description_example' => 'Monday to Saturday · 8:00 AM – 6:00 PM',
  ],
  'support_contact' => [
    'label' => 'Support Card: Contact',
    'summary' => 'Contact lines rendered as separate lines.',
    'description_hint' => 'Separate lines using pipe | character.',
    'description_example' => 'Email: support@yangman.local|Phone: 0917-000-0000',
  ],
  'support_bulk' => [
    'label' => 'Support Card: Bulk Orders',
    'summary' => 'Bulk orders support card content.',
    'description_hint' => 'Use plain sentence text.',
    'description_example' => 'Schools and events? We offer custom packages.',
  ],
];

$seedStmt = $conn->prepare('INSERT INTO landing_page_content (section_key, section_title, section_description, image_url, button_text, button_link, display_order, is_visible) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE section_key = section_key');
if ($seedStmt) {
  foreach ($requiredSections as $sectionKey => [$sectionTitle, $sectionDescription, $imageUrl, $buttonText, $buttonLink, $displayOrder, $isVisible]) {
    $seedStmt->bind_param('ssssssii', $sectionKey, $sectionTitle, $sectionDescription, $imageUrl, $buttonText, $buttonLink, $displayOrder, $isVisible);
    $seedStmt->execute();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $sectionTitle = trim($_POST['section_title'] ?? '');
        $sectionDescription = trim($_POST['section_description'] ?? '');
        $imageUrl = trim($_POST['image_url'] ?? '');
        $buttonText = trim($_POST['button_text'] ?? '');
        $buttonLink = trim($_POST['button_link'] ?? '');
        $displayOrder = (int)($_POST['display_order'] ?? 0);
        $isVisible = isset($_POST['is_visible']) ? 1 : 0;
        
        // Handle featured products if this is the products section
        $featuredProducts = $_POST['featured_products'] ?? [];
        $sectionKey = trim($_POST['section_key'] ?? '');
        if ($sectionKey === 'products' && !empty($featuredProducts)) {
            $selectedIds = array_filter(array_map(function($id) { return (int)$id; }, (array)$featuredProducts), function($id) { return $id > 0; });
            $buttonText = 'featured:' . implode(',', array_slice(array_unique($selectedIds), 0, 4));
        } elseif ($sectionKey === 'products' && empty($featuredProducts)) {
            // Clear featured products if none selected
            $buttonText = '';
        }

        if ($sectionTitle === '') {
            $msg = 'Section title is required.';
        } else {
            $stmt = $conn->prepare('UPDATE landing_page_content SET section_title=?, section_description=?, image_url=?, button_text=?, button_link=?, display_order=?, is_visible=?, updated_by=? WHERE id=?');
            $stmt->bind_param('sssssiiii', $sectionTitle, $sectionDescription, $imageUrl, $buttonText, $buttonLink, $displayOrder, $isVisible, $user['id'], $id);
            
            if ($stmt->execute()) {
                $msg = 'Landing page section updated successfully.';
                write_audit_log($conn, 'UPDATE_LANDING_CONTENT', 'landing_page_content', $id, [
                    'section_title' => $sectionTitle,
                    'is_visible' => $isVisible,
                ]);
            } else {
                $msg = 'Error: ' . $conn->error;
            }
        }
    }
}

// Pagination for landing content sections
$page = max(1, (int)($_GET['page'] ?? $_POST['page'] ?? 1));
$perPage = 1;
$countResult = $conn->query('SELECT COUNT(*) as cnt FROM landing_page_content');
$totalSections = $countResult ? (int)($countResult->fetch_assoc()['cnt'] ?? 0) : 0;
$totalPages = max(1, (int)ceil($totalSections / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$sections = $conn->query('SELECT * FROM landing_page_content ORDER BY display_order ASC LIMIT ' . $perPage . ' OFFSET ' . $offset);

render_header('Landing Page Content');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Landing Page Content Manager</h2>
  <p class="mt-1 text-sm text-slate-500">Edit the content displayed on the public landing page.</p>
  <?php if ($msg): ?><div data-alert class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div><?php endif; ?>
</section>

<?php while($section = $sections->fetch_assoc()): ?>
<?php
  $sectionKey = (string)($section['section_key'] ?? '');
  $guide = $sectionGuides[$sectionKey] ?? [];
  $guideLabel = (string)($guide['label'] ?? 'Landing Section');
  $guideSummary = (string)($guide['summary'] ?? 'Editable section shown on the landing page.');
  $descriptionHint = (string)($guide['description_hint'] ?? 'Use plain text.');
  $descriptionExample = (string)($guide['description_example'] ?? '');
  $titlePlaceholder = (string)($guide['title_placeholder'] ?? 'Section title');
  $descriptionPlaceholder = (string)($guide['description_placeholder'] ?? 'Section description/content');
  $imageUrlPlaceholder = (string)($guide['image_url_placeholder'] ?? 'https://yourdomain.com/image.jpg');
  $buttonTextPlaceholder = (string)($guide['button_text_placeholder'] ?? "e.g. 'Learn More'");
  $buttonLinkPlaceholder = (string)($guide['button_link_placeholder'] ?? "e.g. 'index.php'");
  $buttonTextLabel = (string)($guide['button_text_label'] ?? 'Button Text (optional)');
?>
<section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2">
    <p class="text-xs font-semibold uppercase tracking-wide text-sky-700"><?= e($guideLabel) ?></p>
    <p class="text-xs text-sky-800 mt-1"><?= e($guideSummary) ?></p>
  </div>
  <form method="post" class="space-y-4">
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= (int)$section['id'] ?>">
    <input type="hidden" name="section_key" value="<?= e($sectionKey) ?>">
    <input type="hidden" name="page" value="<?= $page ?>">

    <div class="grid gap-4 sm:grid-cols-2">
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1">Section Key</label>
        <input class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm" type="text" value="<?= e($sectionKey) ?>" disabled>
        <p class="text-xs text-slate-500 mt-1">This identifies the section (read-only)</p>
      </div>
      
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1">Display Order</label>
        <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="number" name="display_order" value="<?= (int)$section['display_order'] ?>" required>
      </div>
    </div>

    <div>
      <label class="block text-sm font-semibold text-slate-700 mb-1">Section Title</label>
      <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" name="section_title" value="<?= e($section['section_title']) ?>" placeholder="<?= e($titlePlaceholder) ?>" required>
    </div>

    <div>
      <label class="block text-sm font-semibold text-slate-700 mb-1">Description / Content</label>
      <p class="text-xs text-slate-500 mb-2"><?= e($descriptionHint) ?></p>
      <?php if ($descriptionExample !== ''): ?>
        <p class="text-xs text-slate-400 mb-2">Example: <code><?= e($descriptionExample) ?></code></p>
      <?php endif; ?>
      <textarea class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" name="section_description" rows="4" placeholder="<?= e($descriptionPlaceholder) ?>"><?= e($section['section_description']) ?></textarea>
    </div>

    <div>
      <label class="block text-sm font-semibold text-slate-700 mb-1">Image URL (optional)</label>
      <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="url" name="image_url" value="<?= e($section['image_url'] ?? '') ?>" placeholder="<?= e($imageUrlPlaceholder) ?>">
    </div>

    <?php if ($sectionKey === 'products'): ?>
    <div class="border-t border-slate-200 pt-4 mt-4">
      <label class="block text-sm font-semibold text-slate-700 mb-3">Featured Products</label>
      <p class="text-xs text-slate-600 mb-3">Select up to 4 products to feature. Leave unchecked to show the 4 most recent products.</p>
      <div class="grid gap-3 max-h-64 overflow-y-auto">
        <?php 
          $productsRes = $conn->query('SELECT id, COALESCE(NULLIF(name,""), product_name) dname, price, is_active FROM products WHERE deleted_at IS NULL ORDER BY name');
          if ($productsRes && $productsRes->num_rows > 0):
            $selectedIds = !empty($section['button_text']) && strpos($section['button_text'], 'featured:') === 0 
              ? explode(',', str_replace('featured:', '', $section['button_text']))
              : [];
        ?>
        <?php while ($product = $productsRes->fetch_assoc()): ?>
          <label class="flex items-center gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
            <input type="checkbox" name="featured_products[]" value="<?= (int)$product['id'] ?>" 
              <?= in_array((string)$product['id'], array_map('trim', $selectedIds), true) ? 'checked' : '' ?>
              class="rounded border-slate-300">
            <div>
              <p class="text-sm font-medium text-slate-900"><?= e($product['dname']) ?></p>
              <p class="text-xs text-slate-500">₱<?= number_format((float)$product['price'], 2) ?> <?= $product['is_active'] ? '' : '(inactive)' ?></p>
            </div>
          </label>
        <?php endwhile; ?>
        <?php endif; ?>
      </div>
      <p class="text-xs text-slate-500 mt-3">💡 Tip: Select the products you want to feature on the landing page. If none are selected, the system will show the 4 most recent active products.</p>
    </div>
    <?php endif; ?>

    <div class="grid gap-4 sm:grid-cols-2">
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1"><?= e($buttonTextLabel) ?></label>
        <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" name="button_text" value="<?= e($section['button_text'] ?? '') ?>" placeholder="<?= e($buttonTextPlaceholder) ?>">
      </div>

      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1">Button Link (optional)</label>
        <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" name="button_link" value="<?= e($section['button_link'] ?? '') ?>" placeholder="<?= e($buttonLinkPlaceholder) ?>">
      </div>
    </div>

    <div class="flex items-center gap-3">
      <label class="flex items-center gap-2 cursor-pointer">
        <input type="checkbox" name="is_visible" value="1" <?= $section['is_visible'] ? 'checked' : '' ?> class="rounded border-slate-300">
        <span class="text-sm font-semibold text-slate-700">Visible on landing page</span>
      </label>
    </div>

    <div class="flex gap-2 pt-4">
      <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Save Changes</button>
      <p class="text-xs text-slate-500 self-center">Last updated: <?= e($section['updated_at']) ?></p>
    </div>
  </form>
</section>
<?php endwhile; ?>

<div class="mt-6 flex flex-col items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white px-4 py-4 sm:flex-row">
  <div class="text-sm text-slate-600">
    Showing <?= ((($page - 1) * 6) + 1) ?> to <?= min($page * 6, $totalSections) ?> of <?= $totalSections ?> sections
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="flex gap-2">
    <?php if ($page > 1): ?>
      <a href="?page=<?= ($page - 1) ?>" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
        ← Previous
      </a>
    <?php else: ?>
      <span class="inline-flex items-center rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm font-medium text-slate-400">← Previous</span>
    <?php endif; ?>
    
    <div class="flex gap-1">
      <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <?php if ($i === $page): ?>
          <span class="inline-flex items-center rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white"><?= $i ?></span>
        <?php else: ?>
          <a href="?page=<?= $i ?>" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            <?= $i ?>
          </a>
        <?php endif; ?>
      <?php endfor; ?>
    </div>
    
    <?php if ($page < $totalPages): ?>
      <a href="?page=<?= ($page + 1) ?>" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
        Next →
      </a>
    <?php else: ?>
      <span class="inline-flex items-center rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm font-medium text-slate-400">Next →</span>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php render_footer();
