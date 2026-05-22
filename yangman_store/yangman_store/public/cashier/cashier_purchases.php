<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'cashier']);

$user = current_user();
$fixedBranchId = (int)($user['branch_id'] ?? 0);
// Validate branch access
$requestedBranchId = (int)($_GET['branch_id'] ?? $_POST['branch_id'] ?? $fixedBranchId);
require_branch($requestedBranchId);
$search = trim($_GET['q'] ?? '');

$where = [];
$params = [];
$types  = '';

if ($fixedBranchId > 0) {
    $where[] = 'o.branch_id = ?';
    $params[] = $fixedBranchId;
    $types .= 'i';
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(p.name LIKE ? OR o.order_no LIKE ?)';
    array_push($params, $like, $like);
    $types .= 'ss';
}
$where[] = 'NOT (o.status="pending" AND o.payment_status="unpaid" AND o.sales_source="pos")';
$whereSql = implode(' AND ', $where);

$itemsStmt = $conn->prepare(
    'SELECT oi.id, oi.quantity, oi.unit_price, oi.line_total, oi.selected_size,
            p.name product_name,
            pv.size AS variant_size, pv.color AS variant_color,
            o.order_no, o.payment_method, o.payment_status, o.created_at,
            COALESCE(u.full_name, NULLIF(NULLIF(o.customer_name, "0"), "")) AS client_name
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN products p ON p.id = oi.product_id
     LEFT JOIN product_variants pv ON pv.id = oi.variant_id
     LEFT JOIN users u ON u.id = o.client_user_id
     WHERE ' . $whereSql . '
     ORDER BY oi.id DESC
     LIMIT 300'
);
if ($params) {
    $itemsStmt->bind_param($types, ...$params);
}
$itemsStmt->execute();
$items = $itemsStmt->get_result();

render_header('Cashier Purchases');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Purchase History</h2>
  <p class="mt-1 text-sm text-slate-500">View all cashier purchase transactions and item details.</p>

  <form method="get" class="mt-4 grid gap-3 sm:grid-cols-2">
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" name="q" value="<?= e($search) ?>" placeholder="Search by item name or receipt ID">
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Search</button>
  </form>
</section>

<section class="mt-5 rounded-2xl border border-slate-200 bg-white shadow-sm">
  <?php if ($items->num_rows === 0): ?>
    <div class="px-6 py-14 text-center">
      <p class="text-lg font-semibold text-slate-800">No Purchase Records</p>
      <p class="mt-1 text-sm text-slate-500">No purchase rows match your current filter.</p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-100 text-slate-700">
          <tr>
            <th class="px-4 py-3 text-left font-semibold">Item</th>
            <th class="px-4 py-3 text-left font-semibold">Receipt</th>
            <th class="px-4 py-3 text-left font-semibold">Customer</th>
            <th class="px-4 py-3 text-right font-semibold">Qty</th>
            <th class="px-4 py-3 text-right font-semibold">Unit Price</th>
            <th class="px-4 py-3 text-right font-semibold">Tax</th>
            <th class="px-4 py-3 text-right font-semibold">Total</th>
            <th class="px-4 py-3 text-left font-semibold">Payment</th>
            <th class="px-4 py-3 text-left font-semibold">Date</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
          <?php while ($row = $items->fetch_assoc()): ?>
            <?php $tax = (float)$row['line_total'] * 0.12; ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3">
                <div class="font-semibold"><?= e($row['product_name']) ?></div>
                <?php
                  $sDetails = [];
                  if (!empty($row['variant_size'])) $sDetails[] = 'Size: ' . $row['variant_size'];
                  elseif (!empty($row['selected_size'])) $sDetails[] = 'Size: ' . $row['selected_size'];
                  if (!empty($row['variant_color'])) $sDetails[] = 'Color: ' . $row['variant_color'];
                  if ($sDetails):
                ?>
                  <div class="text-[11px] text-slate-500"><?= e(implode(' | ', $sDetails)) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3"><?= e($row['order_no']) ?></td>
              <td class="px-4 py-3 font-medium text-slate-700"><?= e($row['client_name'] ?? 'Walk-in') ?></td>
              <td class="px-4 py-3 text-right"><?= (int)$row['quantity'] ?></td>
              <td class="px-4 py-3 text-right">₱<?= number_format((float)$row['unit_price'], 2) ?></td>
              <td class="px-4 py-3 text-right">₱<?= number_format($tax, 2) ?></td>
              <td class="px-4 py-3 text-right font-semibold">₱<?= number_format((float)$row['line_total'], 2) ?></td>
              <td class="px-4 py-3"><?= e(($row['payment_method'] ?? '-') . ' / ' . $row['payment_status']) ?></td>
              <td class="px-4 py-3"><?= e($row['created_at']) ?></td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php render_footer();
