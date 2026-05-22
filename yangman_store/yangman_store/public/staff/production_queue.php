<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../controllers/InventoryController.php';
require_login();
require_role(['super_admin', 'admin', 'staff']);

// Validate branch access if filtering by branch
$requestedBranchId = (int)($_GET['filter_branch'] ?? 0);
if ($requestedBranchId > 0) {
    require_branch($requestedBranchId);
}

$user = ensure_valid_user_session($conn);
if (!$user) {
  header('Location: ' . (defined('APP_BASE') ? APP_BASE : '/') . 'auth/login.php?timeout=1');
  exit;
}

$context = inventory_page_context($conn, $user);
extract($context);

render_header($mode === 'add' ? 'Production Queue' : 'Active Orders');
?>

<div class="mx-auto max-w-[1400px] space-y-5">

  <!-- Page header -->
  <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-black text-slate-900"><?= $mode === 'add' ? 'Production Queue' : 'Active Orders' ?></h1>
        <p class="mt-1 text-sm font-medium text-slate-600"><?= $isAdmin ? 'Admin view — monitor and route production work per branch.' : 'Staff view — process and update active production tasks.' ?></p>
      </div>
    </div>
  </section>

  <?php if ($msg): ?>
    <div data-alert class="rounded-xl border px-4 py-3 text-sm <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?>">
      <div class="flex items-center gap-2">
        <?php if ($msgType === 'error'): ?>
          <svg class="h-4 w-4 shrink-0 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?php else: ?>
          <svg class="h-4 w-4 shrink-0 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        <?php endif; ?>
        <?= htmlspecialchars($msg, ENT_QUOTES) ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- Stats cards (always visible) -->
  <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
    <?php
    $stats = [
      ['label' => 'Pending Orders',   'value' => (int)($statsRow['total'] ?? 0),           'color' => 'blue'],
      ['label' => 'In Production',    'value' => (int)($statsRow['in_production'] ?? 0),   'color' => 'amber'],
      ['label' => 'Ready for Pickup', 'value' => (int)($statsRow['ready_for_pickup'] ?? 0),'color' => 'rose'],
    ];
    $colorMap = [
      'blue'  => ['card' => 'bg-blue-50 border-blue-200', 'label' => 'text-blue-800', 'value' => 'text-blue-900'],
      'slate' => ['card' => 'bg-slate-50 border-slate-200', 'label' => 'text-slate-700', 'value' => 'text-slate-900'],
      'amber' => ['card' => 'bg-amber-50 border-amber-200', 'label' => 'text-amber-800', 'value' => 'text-amber-900'],
      'rose'  => ['card' => 'bg-rose-50 border-rose-200', 'label' => 'text-rose-800', 'value' => 'text-rose-900'],
    ];
    foreach ($stats as $s):
    ?>
      <div class="rounded-xl border p-4 <?= $colorMap[$s['color']]['card'] ?>">
        <p class="text-[11px] font-bold uppercase tracking-wider <?= $colorMap[$s['color']]['label'] ?>"><?= $s['label'] ?></p>
        <p class="mt-1 text-3xl font-black <?= $colorMap[$s['color']]['value'] ?>"><?= number_format($s['value']) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <?php
    $productionRows = [];
    if ($mode !== 'add' && $rows instanceof mysqli_result) {
      while ($row = $rows->fetch_assoc()) {
        $productionRows[] = $row;
      }
    }
    $currentPage = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 10;
    $totalRows = count($productionRows);
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $currentPage = min($currentPage, $totalPages);
    $pageOffset = ($currentPage - 1) * $perPage;
    $pagedRows = array_slice($productionRows, $pageOffset, $perPage);
  ?>

  <!-- JavaScript for variant loading -->
  <script>
  async function loadVariants() {
    const productId = document.getElementById('productSelect').value;
    const variantSelect = document.getElementById('variantSelect');
    if (!productId) {
      variantSelect.innerHTML = '<option value="">Select size…</option>';
      variantSelect.disabled = true;
      return;
    }
    try {
      const response = await fetch('?action=load_variants&product_id=' + encodeURIComponent(productId));
      const data = await response.json();
      if (data.success && data.variants) {
        let html = '<option value="">Select size…</option>';
        data.variants.forEach(v => {
          html += `<option value="${v.variant_id}">${v.size}${v.color ? ' - ' + v.color : ''}</option>`;
        });
        variantSelect.innerHTML = html;
        variantSelect.disabled = false;
      } else {
        variantSelect.innerHTML = '<option value="">No sizes available</option>';
        variantSelect.disabled = true;
      }
    } catch (e) {
      console.error('Error loading variants:', e);
      variantSelect.innerHTML = '<option value="">Error loading sizes</option>';
    }
  }
  </script>

  <!-- ── INVENTORY / PRODUCTION TABLE ───────────────────────────────────────────────────── -->
  <?php if ($mode !== 'add'): ?>
  <section class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
    <!-- Filter toolbar -->
    <div class="border-b border-slate-100 bg-slate-50 px-5 py-3">
      <form method="get" class="flex flex-wrap items-end gap-3">
        <input type="hidden" name="mode" value="<?= htmlspecialchars($mode, ENT_QUOTES) ?>">

        <div>
          <label class="mb-1 block text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Search Product</label>
          <input class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                 type="text" name="filter_product" value="<?= htmlspecialchars($filterProduct, ENT_QUOTES) ?>" placeholder="Product name…">
        </div>

        <?php if ($isAdmin): ?>
          <div>
            <label class="mb-1 block text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Branch</label>
            <select class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" name="filter_branch">
              <option value="0">All branches</option>
              <?php
                $bFilter = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
                while ($b = $bFilter->fetch_assoc()):
              ?>
                <option value="<?= (int)$b['id'] ?>" <?= $filterBranch === (int)$b['id'] ? 'selected' : '' ?>><?= htmlspecialchars($b['name'], ENT_QUOTES) ?></option>
              <?php endwhile; ?>
            </select>
          </div>
        <?php endif; ?>

        <button class="rounded-lg bg-slate-900 px-4 py-1.5 text-sm font-semibold text-white hover:bg-slate-700 transition" type="submit">Filter</button>
        <?php if ($filterProduct !== '' || $filterBranch > 0): ?>
          <a href="production_queue.php?mode=<?= htmlspecialchars($mode, ENT_QUOTES) ?>" class="rounded-lg border border-slate-300 px-4 py-1.5 text-sm text-slate-600 hover:bg-slate-50 transition">Reset</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-100 text-sm">
        <thead class="bg-slate-50 text-slate-600">
          <tr>
            <th class="px-4 py-3 text-left font-semibold">Image</th>
            <th class="px-4 py-3 text-left font-semibold">Product</th>
            <th class="px-4 py-3 text-left font-semibold">Size</th>
            <th class="px-4 py-3 text-center font-semibold">Qty</th>
            <?php if ($isAdmin): ?><th class="px-4 py-3 text-left font-semibold">Branch</th><?php endif; ?>
            <th class="px-4 py-3 text-left font-semibold">Status</th>
            <th class="px-4 py-3 text-left font-semibold">Updated</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-50 bg-white text-slate-700">
        <?php
          $pageRows = array_slice($productionRows, $pageOffset, $perPage);
          $rowCount = count($pageRows);
          foreach ($pageRows as $r):
        ?>
          <tr class="hover:bg-slate-50 transition">
            <td class="px-4 py-3">
              <?php if (!empty($r['image_url'])): ?>
                <?php
                  $imgPath = trim((string)$r['image_url']);
                  if (strpos($imgPath, 'uploads/') === 0) {
                    $imgPath = '../' . $imgPath;
                  } elseif (strpos($imgPath, '/') !== 0 && strpos($imgPath, 'http') !== 0) {
                    $imgPath = '../uploads/' . basename($imgPath);
                  }
                ?>
                <img src="<?= e($imgPath) ?>" alt="<?= e($r['product_name']) ?>" class="h-12 w-12 rounded-md object-cover border border-slate-200" onerror="this.style.display='none'">
              <?php else: ?>
                <div class="h-12 w-12 rounded-md bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-300">No img</div>
              <?php endif; ?>
            </td>
            <td class="px-4 py-3">
              <p class="font-bold text-slate-900"><?= htmlspecialchars($r['product_name'], ENT_QUOTES) ?></p>
              <p class="text-[11px] font-medium text-slate-600"><?= htmlspecialchars($r['sku'] ?? '', ENT_QUOTES) ?></p>
            </td>
            <td class="px-4 py-3">
              <span class="font-semibold text-slate-700">
                <?php
                  $displaySize = $r['size'] ?? ($r['selected_size'] ?? '—');
                  echo htmlspecialchars($displaySize ?: '—', ENT_QUOTES);
                ?>
              </span>
            </td>
            <td class="px-4 py-3 text-center">
              <span class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-blue-100 text-blue-700 font-bold text-sm">
                <?= (int)$r['quantity'] ?>
              </span>
            </td>
            <?php if ($isAdmin): ?>
              <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($r['branch_name'], ENT_QUOTES) ?></td>
            <?php endif; ?>
            <td class="px-4 py-3">
              <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-700">
                <?= htmlspecialchars($r['status'] ?? 'Pending', ENT_QUOTES) ?>
              </span>
            </td>
            <?php $updatedAt = $r['updated_at'] ?? $r['created_at'] ?? null; ?>
            <td class="px-4 py-3 text-xs font-medium text-slate-700"><?= $updatedAt ? date('M j, Y', strtotime($updatedAt)) : '—' ?></td>
          </tr>
        <?php endforeach; ?>

        <?php if ($rowCount === 0): ?>
          <tr>
            <td colspan="<?= $isAdmin ? 7 : 6 ?>" class="px-4 py-12 text-center text-sm text-slate-400">
              <svg class="mx-auto h-8 w-8 text-slate-200 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 7h18M3 12h18M3 17h18"/></svg>
              No production records found.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalRows > 0): ?>
      <div class="border-t border-slate-100 bg-slate-50 px-5 py-3">
        <div class="flex flex-col gap-3 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between">
          <div>
            Showing <?= min($totalRows, $pageOffset + 1) ?>-<?= min($totalRows, $pageOffset + $rowCount) ?> of <?= $totalRows ?> record(s)
            <?php if ($filterProduct !== ''): ?> · Product: "<?= htmlspecialchars($filterProduct, ENT_QUOTES) ?>"<?php endif; ?>
          </div>
          <?php if ($totalPages > 1): ?>
            <div class="flex flex-wrap items-center gap-2">
              <?php
                $queryBase = $_GET;
                unset($queryBase['page']);
                $queryBaseString = http_build_query($queryBase);
                $makePageUrl = function (int $page) use ($queryBaseString): string {
                  $query = $queryBaseString !== '' ? $queryBaseString . '&page=' . $page : 'page=' . $page;
                  return 'production_queue.php?' . $query;
                };
              ?>
              <a href="<?= htmlspecialchars($makePageUrl(max(1, $currentPage - 1)), ENT_QUOTES) ?>" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 <?= $currentPage <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-slate-100' ?>">Prev</a>
              <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="<?= htmlspecialchars($makePageUrl($p), ENT_QUOTES) ?>" class="rounded-lg px-3 py-1.5 <?= $p === $currentPage ? 'bg-slate-900 text-white' : 'border border-slate-300 bg-white hover:bg-slate-100' ?>"><?= $p ?></a>
              <?php endfor; ?>
              <a href="<?= htmlspecialchars($makePageUrl(min($totalPages, $currentPage + 1)), ENT_QUOTES) ?>" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 <?= $currentPage >= $totalPages ? 'pointer-events-none opacity-40' : 'hover:bg-slate-100' ?>">Next</a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

</div>