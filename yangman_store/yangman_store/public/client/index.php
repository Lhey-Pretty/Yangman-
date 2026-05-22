<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['client']);

$user = current_user();
$userId = (int)$user['id'];

// 1. My Orders - Count by status
$totalOrders = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE client_user_id=$userId AND deleted_at IS NULL")->fetch_assoc()['c'] ?? 0;
$pendingOrders = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE client_user_id=$userId AND status='pending' AND deleted_at IS NULL")->fetch_assoc()['c'] ?? 0;
$completedOrders = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE client_user_id=$userId AND status IN ('completed','ready_for_pickup') AND deleted_at IS NULL")->fetch_assoc()['c'] ?? 0;

// 2. My Spending - Total amount spent
$totalSpent = (float)$conn->query("SELECT COALESCE(SUM(IF(amount_paid >= total_amount AND total_amount > 0, total_amount, amount_paid)),0) t FROM orders WHERE client_user_id=$userId AND deleted_at IS NULL")->fetch_assoc()['t'] ?? 0;

// 3. Recent Orders - Pagination
$orderPage = max(1, (int)($_GET['order_page'] ?? 1));
$orderPerPage = 5;
$orderTotalCount = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE client_user_id=$userId AND deleted_at IS NULL")->fetch_assoc()['c'] ?? 0;
$orderTotalPages = max(1, (int)ceil($orderTotalCount / $orderPerPage));
if ($orderPage > $orderTotalPages) { $orderPage = $orderTotalPages; }
$orderOffset = ($orderPage - 1) * $orderPerPage;

$recentOrdersResult = $conn->query("
	SELECT id, order_no, total_amount, status, created_at 
	FROM orders 
	WHERE client_user_id=$userId AND deleted_at IS NULL
	ORDER BY created_at DESC 
	LIMIT $orderPerPage OFFSET $orderOffset
");

// 4. Custom Requests - Pagination
$customPage = max(1, (int)($_GET['custom_page'] ?? 1));
$customPerPage = 5;
$customTotalCount = (int)$conn->query("
	SELECT COUNT(*) c FROM customization_requests cr
	JOIN orders o ON o.id = cr.order_id
	WHERE o.client_user_id=$userId AND o.deleted_at IS NULL
")->fetch_assoc()['c'] ?? 0;
$customTotalPages = max(1, (int)ceil($customTotalCount / $customPerPage));
if ($customPage > $customTotalPages) { $customPage = $customTotalPages; }
$customOffset = ($customPage - 1) * $customPerPage;

$customRequestsResult = $conn->query("
	SELECT cr.id, cr.design_description, cr.work_status, cr.quoted_price, o.order_no, o.created_at
	FROM customization_requests cr
	JOIN orders o ON o.id = cr.order_id
	WHERE o.client_user_id=$userId AND o.deleted_at IS NULL
	ORDER BY o.created_at DESC
	LIMIT $customPerPage OFFSET $customOffset
");

function client_order_status_label(string $status): string {
	$labels = [
		'pending' => 'Pending',
		'approved' => 'Confirmed',
		'processing' => 'In Production',
		'ready_for_pickup' => 'Ready for Pickup',
		'completed' => 'Completed',
		'cancelled' => 'Cancelled',
	];
	return $labels[$status] ?? ucwords(str_replace('_', ' ', $status));
}

// 5. Cart / Favorites - Optional feature (stored as wishlist_items if needed)
// For now, we'll show it as a placeholder

render_header('Client Dashboard');
?>

<div class="grid gap-8">
	<!-- Section 1: My Orders -->
	<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
		<h2 class="text-lg font-bold text-slate-900">📦 My Orders</h2>
		<div class="mt-4 grid grid-cols-3 gap-6">
			<div class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-center">
				<p class="text-sm text-slate-600">Total Orders</p>
				<p class="mt-2 text-3xl font-bold text-slate-900"><?= $totalOrders ?></p>
			</div>
			<div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-center">
				<p class="text-sm text-amber-700">Pending Orders</p>
				<p class="mt-2 text-3xl font-bold text-amber-900"><?= $pendingOrders ?></p>
			</div>
			<div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-center">
				<p class="text-sm text-emerald-700">Completed Orders</p>
				<p class="mt-2 text-3xl font-bold text-emerald-900"><?= $completedOrders ?></p>
			</div>
		</div>
	</section>

	<!-- Section 2: My Spending -->
	<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
		<h2 class="text-lg font-bold text-slate-900">💰 My Spending</h2>
		<div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-6">
			<p class="text-sm text-blue-600">Total Amount Spent</p>
			<p class="mt-2 text-4xl font-bold text-blue-900">₱ <?= number_format($totalSpent, 2) ?></p>
		</div>
	</section>

	<!-- Section 3: Recent Orders -->
	<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
		<h2 class="text-lg font-bold text-slate-900">📄 Recent Orders</h2>
		<div class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
			<table class="w-full divide-y divide-slate-200 text-sm">
				<thead class="bg-slate-100">
					<tr>
						<th class="px-4 py-3 text-left font-semibold">Order #</th>
						<th class="px-4 py-3 text-left font-semibold">Date</th>
						<th class="px-4 py-3 text-left font-semibold">Amount</th>
						<th class="px-4 py-3 text-left font-semibold">Status</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-slate-100 bg-white">
					<?php 
					$hasOrders = false;
					while ($order = $recentOrdersResult->fetch_assoc()): 
						$hasOrders = true;
						$statusColor = match($order['status']) {
							'pending' => 'bg-amber-100 text-amber-800',
							'approved' => 'bg-blue-100 text-blue-800',
							'processing' => 'bg-indigo-100 text-indigo-800',
							'ready_for_pickup' => 'bg-teal-100 text-teal-800',
							'completed' => 'bg-emerald-100 text-emerald-800',
							'cancelled' => 'bg-rose-100 text-rose-800',
							default => 'bg-slate-100 text-slate-800'
						};
					?>
						<tr class="hover:bg-slate-50">
							<td class="px-4 py-3 font-medium"><?= e($order['order_no']) ?></td>
							<td class="px-4 py-3 text-xs"><?= e(date('M d, Y', strtotime($order['created_at']))) ?></td>
							<td class="px-4 py-3">₱ <?= number_format($order['total_amount'], 2) ?></td>
							<td class="px-4 py-3">
								<span class="rounded-full px-3 py-1 text-xs font-semibold <?= $statusColor ?>">
									<?= e(client_order_status_label((string)$order['status'])) ?>
								</span>
							</td>
						</tr>
					<?php endwhile; ?>
					<?php if (!$hasOrders): ?>
						<tr>
							<td colspan="4" class="px-4 py-8 text-center text-slate-500">
								No orders yet. <a href="shop.php" class="text-blue-600 hover:underline">Start shopping!</a>
							</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php if ($orderTotalPages > 1): ?>
		<div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
			<span><?= number_format($orderTotalCount) ?> orders · page <?= $orderPage ?> of <?= $orderTotalPages ?></span>
			<div class="flex flex-wrap gap-1">
				<?php if ($orderPage > 1): ?>
					<a href="?<?= http_build_query(array_merge($_GET, ['order_page' => 1])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						‹‹
					</a>
					<a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $orderPage - 1])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						‹
					</a>
				<?php endif; ?>
				<?php for ($p = max(1, $orderPage - 2); $p <= min($orderTotalPages, $orderPage + 2); $p++): ?>
					<a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $p])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $orderPage ? 'bg-blue-600 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-100' ?>">
						<?= $p ?>
					</a>
				<?php endfor; ?>
				<?php if ($orderPage < $orderTotalPages): ?>
					<a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $orderPage + 1])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						›
					</a>
					<a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $orderTotalPages])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						››
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php endif; ?>
	</section>

	<!-- Section 4: Custom Requests -->
	<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
		<h2 class="text-lg font-bold text-slate-900">🎨 Custom Requests</h2>
		<div class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
			<table class="w-full divide-y divide-slate-200 text-sm">
				<thead class="bg-slate-100">
					<tr>
						<th class="px-4 py-3 text-left font-semibold">Order #</th>
						<th class="px-4 py-3 text-left font-semibold">Date</th>
						<th class="px-4 py-3 text-left font-semibold">Status</th>
						<th class="px-4 py-3 text-left font-semibold">Quoted Price</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-slate-100 bg-white">
					<?php 
					$hasRequests = false;
					while ($req = $customRequestsResult->fetch_assoc()): 
						$hasRequests = true;
						$statusColor = match($req['work_status']) {
							'pending' => 'bg-amber-100 text-amber-800',
							'in_progress' => 'bg-blue-100 text-blue-800',
							'ready' => 'bg-emerald-100 text-emerald-800',
							default => 'bg-slate-100 text-slate-800'
						};
					?>
						<tr class="hover:bg-slate-50">
							<td class="px-4 py-3 font-medium"><?= e($req['order_no']) ?></td>
							<td class="px-4 py-3 text-xs"><?= e(date('M d, Y', strtotime($req['created_at']))) ?></td>
							<td class="px-4 py-3">
								<span class="rounded-full px-3 py-1 text-xs font-semibold <?= $statusColor ?>">
									<?= ucfirst(str_replace('_', ' ', $req['work_status'])) ?>
								</span>
							</td>
							<td class="px-4 py-3">₱ <?= number_format($req['quoted_price'] ?? 0, 2) ?></td>
						</tr>
					<?php endwhile; ?>
					<?php if (!$hasRequests): ?>
						<tr>
							<td colspan="4" class="px-4 py-8 text-center text-slate-500">
								No custom requests yet. <a href="customer_canvasing.php" class="text-blue-600 hover:underline">Submit a custom order!</a>
							</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php if ($customTotalPages > 1): ?>
		<div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
			<span><?= number_format($customTotalCount) ?> requests · page <?= $customPage ?> of <?= $customTotalPages ?></span>
			<div class="flex flex-wrap gap-1">
				<?php if ($customPage > 1): ?>
					<a href="?<?= http_build_query(array_merge($_GET, ['custom_page' => 1])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						‹‹
					</a>
					<a href="?<?= http_build_query(array_merge($_GET, ['custom_page' => $customPage - 1])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						‹
					</a>
				<?php endif; ?>
				<?php for ($p = max(1, $customPage - 2); $p <= min($customTotalPages, $customPage + 2); $p++): ?>
					<a href="?<?= http_build_query(array_merge($_GET, ['custom_page' => $p])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $customPage ? 'bg-purple-600 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-100' ?>">
						<?= $p ?>
					</a>
				<?php endfor; ?>
				<?php if ($customPage < $customTotalPages): ?>
					<a href="?<?= http_build_query(array_merge($_GET, ['custom_page' => $customPage + 1])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						›
					</a>
					<a href="?<?= http_build_query(array_merge($_GET, ['custom_page' => $customTotalPages])) ?>"
					   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
						››
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php endif; ?>
	</section>

	<!-- Section 5: Quick Actions -->
	<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
		<h2 class="text-lg font-bold text-slate-900">❤️ Quick Links</h2>
		<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
			<a href="shop.php" class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-center hover:bg-blue-100">
				<p class="font-semibold text-blue-900">🛍️ Shop Products</p>
				<p class="text-sm text-blue-700">Browse our collection</p>
			</a>
			<a href="customer_canvasing.php" class="rounded-lg border border-purple-200 bg-purple-50 p-4 text-center hover:bg-purple-100">
				<p class="font-semibold text-purple-900">🎨 Custom Order</p>
				<p class="text-sm text-purple-700">Submit custom shirt request</p>
			</a>
			<a href="my_orders.php" class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-center hover:bg-emerald-100">
				<p class="font-semibold text-emerald-900">📦 View All Orders</p>
				<p class="text-sm text-emerald-700">Full order history</p>
			</a>
		</div>
	</section>
</div>

<?php render_footer();
