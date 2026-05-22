<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../controllers/ReportController.php';
require_login();
require_role(['super_admin', 'admin', 'staff']);

$user = ensure_valid_user_session($conn);
if (!$user) {
    header('Location: index.php?timeout=1');
    exit;
}

$context = report_page_context($conn, $user);
extract($context);

if (isset($_GET['format']) && $_GET['format'] === 'print') {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title><?= e($reportTitle) ?></title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .print-container { max-width: 900px; margin: 20px auto; padding: 20px; }
            h1 { text-align: center; margin-bottom: 10px; font-size: 24px; }
            .print-meta { text-align: center; font-size: 12px; color: #666; margin-bottom: 20px; }
            table { width: 100%; border-collapse: collapse; margin-top: 20px; }
            th, td { padding: 8px; border: 1px solid #ddd; text-align: left; }
            th { background-color: #f0f0f0; font-weight: bold; }
            tr:nth-child(even) { background-color: #fafafa; }
            .total-row { font-weight: bold; background-color: #eee; }
            @media print { 
                body { background: white; }
                .print-container { margin: 0; }
            }
        </style>
    </head>
    <body>
        <div class="print-container">
            <h1><?= e($reportTitle) ?></h1>
            <div class="print-meta">
                Generated: <?= date('Y-m-d H:i:s') ?> | Period: <?= e($dateFrom) ?> to <?= e($dateTo) ?>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <?php if ($reportType === 'sales'): ?>
                            <th>Date</th>
                            <th>Branch</th>
                            <th>Orders</th>
                            <th>Total Sales</th>
                            <th>Discount</th>
                            <th>Avg Value</th>
                        <?php elseif ($reportType === 'audit'): ?>
                            <th>Date/Time</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>Entity</th>
                            <th>Branch</th>
                        <?php elseif ($reportType === 'inventory'): ?>
                            <th>SKU</th>
                            <th>Product</th>
                            <th>Branch</th>
                            <th>On Hand</th>
                            <th>Reorder Level</th>
                            <th>Shortage</th>
                            <th>Unit Price</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData as $row): ?>
                        <tr>
                            <?php if ($reportType === 'sales'): ?>
                                <td><?= e($row['sale_date']) ?></td>
                                <td><?= e($row['branch_name'] ?? 'N/A') ?></td>
                                <td><?= (int)$row['total_orders'] ?></td>
                                <td>₱<?= number_format((float)$row['total_sales'], 2) ?></td>
                                <td>₱<?= number_format((float)$row['total_discount'], 2) ?></td>
                                <td>₱<?= number_format((float)$row['avg_order_value'], 2) ?></td>
                            <?php elseif ($reportType === 'audit'): ?>
                                <td><?= e($row['created_at']) ?></td>
                                <td><?= e($row['user_name'] ?? 'System') ?></td>
                                <td><?= e($row['action']) ?></td>
                                <td><?= e($row['entity']) ?></td>
                                <td><?= e($row['branch_name'] ?? '-') ?></td>
                            <?php elseif ($reportType === 'inventory'): ?>
                                <td><?= e($row['sku']) ?></td>
                                <td><?= e($row['product_name']) ?></td>
                                <td><?= e($row['branch_name']) ?></td>
                                <td>—</td>
                                <td>—</td>
                                <td>—</td>
                                <td>₱<?= number_format((float)$row['price'], 2) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <script>
            window.print();
        </script>
    </body>
    </html>
    <?php
    exit;
}

render_header('Generate Report');
?>
<section class="ui-panel p-5">
    <h2 class="text-xl font-bold text-slate-900">Generate Report</h2>
    <p class="mt-1 text-sm text-slate-500">Select report type and date range.</p>

    <form method="get" class="mt-4 grid gap-3 sm:grid-cols-6">
        <select class="soft-input" name="type" onchange="this.form.submit()">
            <option value="sales" <?= $reportType === 'sales' ? 'selected' : '' ?>>Sales Report</option>
            <option value="audit" <?= $reportType === 'audit' ? 'selected' : '' ?>>Audit Log</option>
            <option value="inventory" <?= $reportType === 'inventory' ? 'selected' : '' ?>>Inventory</option>
        </select>
        <select class="soft-input" name="preset" onchange="this.form.submit()">
            <option value="custom" <?= $preset === 'custom' ? 'selected' : '' ?>>Custom</option>
            <option value="today" <?= $preset === 'today' ? 'selected' : '' ?>>Today</option>
            <option value="week" <?= $preset === 'week' ? 'selected' : '' ?>>This Week</option>
            <option value="month" <?= $preset === 'month' ? 'selected' : '' ?>>This Month</option>
            <option value="year" <?= $preset === 'year' ? 'selected' : '' ?>>This Year</option>
        </select>
        <input id="date_from" class="soft-input" type="text" name="date_from" value="<?= e($dateFrom) ?>">
        <input id="date_to" class="soft-input" type="text" name="date_to" value="<?= e($dateTo) ?>">
        <?php if (!empty($isSuperAdmin)): ?>
            <select class="soft-input" name="branch_id">
                <option value="0">All Branches</option>
                <?php foreach ($branchOptions as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $branchId === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <input type="hidden" name="branch_id" value="<?= (int)$branchId ?>">
            <div class="soft-input" aria-hidden="true"><?php
                echo e($userBranchName ?: ($branchOptions[0]['name'] ?? 'Assigned Branch'));
            ?></div>
        <?php endif; ?>
        <button class="soft-button" type="submit">Filter</button>
    </form>

    <?php if (!empty($needsBranch)): ?>
        <div class="mt-4 rounded-md bg-rose-50 border border-rose-100 p-3 text-rose-700">
            <strong>Notice:</strong> Your account is not assigned to a branch. Sales reports require a branch assignment. Please ask a super admin to assign your account to a branch.
        </div>
    <?php endif; ?>

    <div class="mt-4 flex gap-2">
        <a href="?type=<?= e($reportType) ?>&preset=<?= e($preset) ?>&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>&branch_id=<?= $branchId ?>&format=print" class="inline-flex items-center rounded-lg bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:from-blue-700 hover:to-indigo-700">
            🖨️ Print / PDF
        </a>
    </div>

    <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white/90 shadow-sm">
        <table class="w-full divide-y divide-slate-200 text-sm text-slate-900">
            <thead class="bg-slate-100">
                <tr>
                    <?php if ($reportType === 'sales'): ?>
                        <th class="px-4 py-3 text-left font-semibold">Date</th>
                        <th class="px-4 py-3 text-left font-semibold">Branch</th>
                        <th class="px-4 py-3 text-right font-semibold">Orders</th>
                        <th class="px-4 py-3 text-right font-semibold">Total Sales</th>
                        <th class="px-4 py-3 text-right font-semibold">Discount</th>
                        <th class="px-4 py-3 text-right font-semibold">Avg Value</th>
                    <?php elseif ($reportType === 'audit'): ?>
                        <th class="px-4 py-3 text-left font-semibold">Date/Time</th>
                        <th class="px-4 py-3 text-left font-semibold">User</th>
                        <th class="px-4 py-3 text-left font-semibold">Action</th>
                        <th class="px-4 py-3 text-left font-semibold">Entity</th>
                        <th class="px-4 py-3 text-left font-semibold">Branch</th>
                    <?php elseif ($reportType === 'inventory'): ?>
                        <th class="px-4 py-3 text-left font-semibold">SKU</th>
                        <th class="px-4 py-3 text-left font-semibold">Product</th>
                        <th class="px-4 py-3 text-left font-semibold">Branch</th>
                        <th class="px-4 py-3 text-right font-semibold">On Hand</th>
                        <th class="px-4 py-3 text-right font-semibold">Reorder</th>
                        <th class="px-4 py-3 text-right font-semibold">Shortage</th>
                        <th class="px-4 py-3 text-right font-semibold">Price</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                <?php foreach ($reportData as $row): ?>
                    <tr class="hover:bg-slate-50">
                        <?php if ($reportType === 'sales'): ?>
                            <td class="px-4 py-3"><?= e($row['sale_date']) ?></td>
                            <td class="px-4 py-3"><?= e($row['branch_name'] ?? 'N/A') ?></td>
                            <td class="px-4 py-3 text-right"><?= (int)$row['total_orders'] ?></td>
                            <td class="px-4 py-3 text-right">₱<?= number_format((float)$row['total_sales'], 2) ?></td>
                            <td class="px-4 py-3 text-right">₱<?= number_format((float)$row['total_discount'], 2) ?></td>
                            <td class="px-4 py-3 text-right">₱<?= number_format((float)$row['avg_order_value'], 2) ?></td>
                        <?php elseif ($reportType === 'audit'): ?>
                            <td class="px-4 py-3"><?= e($row['created_at']) ?></td>
                            <td class="px-4 py-3"><?= e($row['user_name'] ?? 'System') ?></td>
                            <td class="px-4 py-3"><?= e($row['action']) ?></td>
                            <td class="px-4 py-3"><?= e($row['entity']) ?></td>
                            <td class="px-4 py-3"><?= e($row['branch_name'] ?? '-') ?></td>
                        <?php elseif ($reportType === 'inventory'): ?>
                            <td class="px-4 py-3"><?= e($row['sku']) ?></td>
                            <td class="px-4 py-3"><?= e($row['product_name']) ?></td>
                            <td class="px-4 py-3"><?= e($row['branch_name']) ?></td>
                            <td class="px-4 py-3 text-right"><?= (int)$row['qty_on_hand'] ?></td>
                            <td class="px-4 py-3 text-right"><?= (int)$row['reorder_level'] ?></td>
                            <td class="px-4 py-3 text-right font-semibold <?= (int)$row['shortage_qty'] > 0 ? 'text-red-600' : '' ?>"><?= max(0, (int)$row['shortage_qty']) ?></td>
                            <td class="px-4 py-3 text-right">₱<?= number_format((float)$row['price'], 2) ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($reportData)): ?>
                    <tr>
                        <td colspan="10" class="px-4 py-3 text-center text-slate-500">No data found for selected period.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
    <!-- Flatpickr CSS/JS for nicer date-range selection -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/plugins/rangePlugin.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function(){
            if (typeof flatpickr !== 'undefined' && typeof rangePlugin !== 'undefined') {
                try {
                    flatpickr("#date_from", {
                        dateFormat: "Y-m-d",
                        allowInput: true,
                        plugins: [new rangePlugin({ input: "#date_to" })]
                    });
                    // ensure date_to also has a basic flatpickr as fallback
                    flatpickr("#date_to", { dateFormat: "Y-m-d", allowInput: true });
                } catch (e) {
                    console.error('Flatpickr init error', e);
                }
            }
        });
    </script>
<?php render_footer();
