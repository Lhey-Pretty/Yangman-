<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'cashier']);

$user = current_user();
$branchId = (int)($user['branch_id'] ?? 0);

$branch = $conn->query('SELECT name FROM branches WHERE id=' . $branchId . ' AND deleted_at IS NULL LIMIT 1')->fetch_assoc();
$rows = $conn->query('SELECT p.sku, p.name, p.size, i.qty_on_hand, i.reorder_level FROM inventory i JOIN products p ON p.id=i.product_id WHERE i.branch_id=' . $branchId . ' AND p.deleted_at IS NULL ORDER BY p.name');

render_header('Inventory Monitor');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Inventory Monitoring</h2>
  <p class="mt-1 text-sm text-slate-500">Branch: <?= e($branch['name'] ?? 'Unassigned') ?></p>
</section>
<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
<div class="overflow-x-auto">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-100 text-slate-700"><tr><th class="px-4 py-3 text-left">SKU</th><th class="px-4 py-3 text-left">Product</th><th class="px-4 py-3 text-left">Status</th></tr></thead>
<tbody class="divide-y divide-slate-100 bg-white text-slate-700">
<?php while($r=$rows->fetch_assoc()): ?>
<tr>
<td class="px-4 py-3"><?= e($r['sku']) ?></td>
<td class="px-4 py-3"><?= e($r['name'].' '.$r['size']) ?></td>
<td class="px-4 py-3">Made-to-Order</td>
</tr>
<?php endwhile; ?>
</tbody></table></div></section>
<?php render_footer();