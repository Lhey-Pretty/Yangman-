<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin', 'staff', 'cashier']);
// Validate branch access
$requestedBranchId = (int)($_GET['branch_id'] ?? $_POST['branch_id'] ?? 0);
if ($requestedBranchId > 0) {
    require_branch($requestedBranchId);
}
$user = current_user();
$userRole = $user['role'] ?? '';
$canAccessAllBranches = in_array($userRole, ['super_admin', 'admin'], true);
$fixedBranchId = $canAccessAllBranches ? 0 : (int)($user['branch_id'] ?? 0);

$msg = '';
$msgType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerName = trim($_POST['customer_name'] ?? 'Walk-in');
    $branchId = $fixedBranchId > 0 ? $fixedBranchId : (int)$_POST['branch_id'];
    $desc = trim($_POST['design_description']);
    $type = trim($_POST['shirt_type']);
    $size = trim($_POST['shirt_size']);
    $color = trim($_POST['shirt_color']);
    $placement = trim($_POST['print_placement']);

    $isBranchAllowed = true;
    if ($fixedBranchId > 0 && $branchId !== $fixedBranchId) {
      $isBranchAllowed = false;
    }

    if ($msgType === 'error' && $msg !== '') {
      // upload error already set
    } elseif (!$isBranchAllowed) {
      $msg = 'Error: You can only manage customization for your assigned branch.';
      $msgType = 'error';
    } else {
      $orderNo = 'CNV-' . date('YmdHis') . '-' . random_int(100, 999);
      $img = trim($_POST['image_url'] ?? '');
      if (!empty($_FILES['reference_image']['name']) && is_uploaded_file($_FILES['reference_image']['tmp_name'])) {
        $uploadError = null;
        $img = store_uploaded_image(
          $_FILES['reference_image'],
          __DIR__ . '/../uploads/customizations/',
          'uploads/customizations',
          'cust_ref_' . $orderNo,
          ['jpg', 'jpeg', 'png', 'webp'],
          5 * 1024 * 1024,
          $uploadError
        );
        if (!$img) {
          $msg = $uploadError ?: 'Invalid image upload.';
          $msgType = 'error';
        }
      }

      if ($msgType === 'error' && $msg !== '') {
        // upload error already set
      } else {
        // Create the order on the fly
        $stmtOrd = $conn->prepare("INSERT INTO orders (order_no, client_user_id, customer_name, branch_id, sales_source, order_type, status, subtotal, total_amount, payment_status) VALUES (?, NULL, ?, ?, 'canvasing', 'customized', 'pending', 0, 0, 'unpaid')");
        $stmtOrd->bind_param('ssi', $orderNo, $customerName, $branchId);
        
        if ($stmtOrd->execute()) {
          $orderId = (int)$stmtOrd->insert_id;
          $stmtOrd->close();
          write_audit_log($conn, 'CREATE_ORDER', 'orders', $orderId, [
            'order_no' => $orderNo,
            'branch_id' => $branchId,
            'sales_source' => 'canvasing',
            'order_type' => 'customized',
          ]);
      $defaultQuantity = 1;
      $defaultFabricType = null;
      $defaultPrintType = null;
      $defaultQuotedPrice = 0.00;
      $defaultPaymentStatus = 'unpaid';
      $defaultDownPayment = 0.00;
      $defaultTargetDate = null;
      $defaultWorkStatus = 'pending';

      $stmt = $conn->prepare('INSERT INTO customization_requests (order_id, quantity, shirt_type, shirt_size, shirt_color, fabric_type, print_type, print_placement, design_description, image_url, quoted_price, payment_status, down_payment, target_date, work_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity), shirt_type=VALUES(shirt_type), shirt_size=VALUES(shirt_size), shirt_color=VALUES(shirt_color), fabric_type=VALUES(fabric_type), print_type=VALUES(print_type), print_placement=VALUES(print_placement), design_description=VALUES(design_description), image_url=VALUES(image_url), quoted_price=VALUES(quoted_price), payment_status=VALUES(payment_status), down_payment=VALUES(down_payment), target_date=VALUES(target_date), work_status=VALUES(work_status)');
      $stmt->bind_param('iissssssssdsdss', $orderId, $defaultQuantity, $type, $size, $color, $defaultFabricType, $defaultPrintType, $placement, $desc, $img, $defaultQuotedPrice, $defaultPaymentStatus, $defaultDownPayment, $defaultTargetDate, $defaultWorkStatus);
      if ($stmt->execute()) {
        $msg = 'Customization saved.';
        write_audit_log($conn, 'UPSERT_CUSTOMIZATION', 'customization_requests', null, [
          'order_id' => $orderId,
          'shirt_type' => $type,
          'shirt_size' => $size,
          'shirt_color' => $color,
          'print_placement' => $placement,
          'image_url' => $img,
        ]);
      } else {
        $msg = 'Error saving customization: ' . $conn->error;
        $msgType = 'error';
      }
    } else {
      $msg = 'Error creating order: ' . $conn->error;
      $msgType = 'error';
    }
  }
}
}
$clients = $conn->query("SELECT id, full_name FROM users WHERE role='client' ORDER BY full_name");
$branches = $fixedBranchId > 0
  ? $conn->query('SELECT id, name FROM branches WHERE id=' . $fixedBranchId . ' AND deleted_at IS NULL ORDER BY name')
  : $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');

$ordersSql = "SELECT o.id, o.order_no FROM orders o WHERE o.order_type='customized'";
if ($fixedBranchId > 0) {
  $ordersSql .= ' AND o.branch_id=' . $fixedBranchId;
}
$ordersSql .= ' ORDER BY o.id DESC';
$orders = $conn->query($ordersSql);

// Search and pagination for requests list
$q             = trim($_GET['q'] ?? '');
$filterStatus  = trim($_GET['status'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$perPage       = 10;

$allowedStatuses = ['pending', 'in_progress', 'ready'];

$reqWhereParts  = ['1=1'];
$reqParams      = [];
$reqTypes       = '';

if ($fixedBranchId > 0) {
    $reqWhereParts[] = 'o.branch_id = ?';
    $reqParams[]     = $fixedBranchId;
    $reqTypes       .= 'i';
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $reqWhereParts[] = "(o.order_no LIKE ? OR COALESCE(NULLIF(o.customer_name,'0'), u.full_name, 'Walk-in') LIKE ?)";
    array_push($reqParams, $like, $like);
    $reqTypes .= 'ss';
}
if ($filterStatus !== '' && in_array($filterStatus, $allowedStatuses, true)) {
    $reqWhereParts[] = 'cr.work_status = ?';
    $reqParams[]     = $filterStatus;
    $reqTypes       .= 's';
}
$reqWhereSql = implode(' AND ', $reqWhereParts);

$countReqStmt = $conn->prepare(
    "SELECT COUNT(*) c FROM customization_requests cr
     JOIN orders o ON cr.order_id = o.id
     LEFT JOIN users u ON o.client_user_id = u.id
     WHERE {$reqWhereSql}"
);
if ($reqParams) { $countReqStmt->bind_param($reqTypes, ...$reqParams); }
$countReqStmt->execute();
$totalReqs  = (int)($countReqStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countReqStmt->close();

$totalPages = max(1, (int)ceil($totalReqs / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$reqRowsParams = array_merge($reqParams, [$perPage, $offset]);
$reqRowsTypes  = $reqTypes . 'ii';
$reqStmt = $conn->prepare(
    "SELECT cr.*, o.order_no, o.created_at as order_date,
            COALESCE(NULLIF(o.customer_name,'0'), u.full_name, 'Walk-in') as client_name
     FROM customization_requests cr
     JOIN orders o ON cr.order_id = o.id
     LEFT JOIN users u ON o.client_user_id = u.id
     WHERE {$reqWhereSql}
     ORDER BY cr.id DESC
     LIMIT ? OFFSET ?"
);
$reqStmt->bind_param($reqRowsTypes, ...$reqRowsParams);
$reqStmt->execute();
$requests = $reqStmt->get_result();

render_header('Customization');
?>
<div class="mx-auto max-w-7xl space-y-6">

  <!-- Header -->
  <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div class="flex items-center gap-4">
        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 text-2xl border border-indigo-100">✦</div>
        <div>
          <div class="inline-flex items-center rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.28em] text-indigo-700">Custom orders</div>
          <h2 class="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Custom Shirt Requests</h2>
        </div>
      </div>
      <button onclick="document.getElementById('addCustomModal').showModal()" class="rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-bold text-slate-900 shadow-sm hover:bg-slate-50 hover:shadow-md transition flex items-center gap-2">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path></svg>
        Add Manual Order
      </button>
    </div>

    <!-- Search & Filter -->
    <form method="get" class="mt-5 flex flex-wrap items-center gap-3">
      <input class="min-w-56 rounded-lg border border-slate-300 px-3 py-2 text-sm" type="search" name="q" value="<?= e($q) ?>" placeholder="Search order no. or customer...">
      <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="status">
        <option value="">All Statuses</option>
        <option value="pending"     <?= $filterStatus === 'pending'     ? 'selected' : '' ?>>Pending</option>
        <option value="in_progress" <?= $filterStatus === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
        <option value="ready"       <?= $filterStatus === 'ready'       ? 'selected' : '' ?>>Ready</option>
      </select>
      <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" type="submit">Search</button>
      <?php if ($q !== '' || $filterStatus !== ''): ?>
        <a href="?" class="text-sm text-slate-500 hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <p class="mt-2 text-xs text-slate-500"><?= number_format($totalReqs) ?> request(s) found</p>
  </section>

  <?php if ($msg): ?>
    <div data-alert class="rounded-2xl border px-4 py-3 text-sm font-medium shadow-sm <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800' ?>">
      <?= e($msg) ?>
    </div>
  <?php endif; ?>

  <!-- Table -->
  <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-slate-100 bg-slate-50">
          <tr>
            <th class="px-6 py-4 text-[11px] font-bold uppercase tracking-wider text-slate-500">Order No</th>
            <th class="px-6 py-4 text-[11px] font-bold uppercase tracking-wider text-slate-500">Client Name</th>
            <th class="px-6 py-4 text-[11px] font-bold uppercase tracking-wider text-slate-500">Shirt Details</th>
            <th class="px-6 py-4 text-[11px] font-bold uppercase tracking-wider text-slate-500">Status</th>
            <th class="px-6 py-4 text-[11px] font-bold uppercase tracking-wider text-slate-500 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php while($row = $requests->fetch_assoc()): ?>
          <tr class="transition hover:bg-slate-50">
            <td class="px-6 py-4 font-bold text-slate-900"><?= e($row['order_no']) ?></td>
            <td class="px-6 py-4">
              <div class="font-bold text-slate-900"><?= e($row['client_name']) ?></div>
              <div class="text-[11px] font-medium text-slate-500 mt-0.5"><?= date('M j, Y', strtotime($row['order_date'])) ?></div>
            </td>
            <td class="px-6 py-4">
              <div class="font-bold text-slate-900"><?= e($row['shirt_type'] ?: 'Any') ?></div>
              <div class="text-[11px] font-medium text-slate-600 mt-0.5">Size: <?= e($row['shirt_size'] ?: 'Any') ?> &middot; Color: <?= e($row['shirt_color'] ?: 'Any') ?></div>
            </td>
            <td class="px-6 py-4">
              <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider border <?= $row['work_status'] === 'pending' ? 'bg-amber-100 text-amber-800 border-amber-200' : ($row['work_status'] === 'ready' ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-blue-100 text-blue-800 border-blue-200') ?>">
                <?= e($row['work_status']) ?>
              </span>
            </td>
            <td class="px-6 py-4 text-right">
              <button onclick="viewDetails(<?= htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8') ?>)" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-900 shadow-sm transition hover:bg-slate-50 hover:shadow-md">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                View
              </button>
            </td>
          </tr>
          <?php endwhile; ?>
          <?php if($requests->num_rows === 0): ?>
          <tr><td colspan="5" class="px-6 py-12 text-center text-sm font-medium text-slate-500">No customization requests found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-5 py-3 text-sm text-slate-600">
    <span><?= number_format($totalReqs) ?> requests · page <?= $page ?> of <?= $totalPages ?></span>
    <div class="flex flex-wrap gap-1">
      <?php for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
           class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $page ? 'bg-slate-900 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-100' ?>">
          <?= $p ?>
        </a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- Add Manual Order Modal -->
<dialog id="addCustomModal" class="m-auto w-full max-w-4xl rounded-3xl bg-white p-0 shadow-2xl backdrop:bg-slate-900/60 backdrop:backdrop-blur-sm" style="border: 1px solid #e2e8f0;">
  <div class="p-6 sm:p-8">
    <div class="mb-6 flex items-center justify-between border-b border-slate-100 pb-4">
      <h3 class="text-xl font-bold text-slate-900 tracking-tight">Manual Customization Entry</h3>
      <button onclick="document.getElementById('addCustomModal').close()" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900 transition">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
      </button>
    </div>
    
    <form method="post" enctype="multipart/form-data" class="space-y-6">
      <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-4">
          <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900">
            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-black text-indigo-700">1</span>
            Client Information
          </h3>
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-900">Client Name</label>
              <input class="w-full rounded-xl border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm placeholder-slate-400 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" type="text" name="customer_name" placeholder="Enter customer name..." required>
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-900">Branch</label>
              <?php if ($fixedBranchId > 0): ?>
                <?php $branchRow = $branches->fetch_assoc(); ?>
                <input type="hidden" name="branch_id" value="<?= (int)$branchRow['id'] ?>">
                <div class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm text-slate-700 font-semibold">
                  <?= e($branchRow['name']) ?>
                </div>
              <?php else: ?>
                <select class="w-full rounded-xl border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="branch_id" required>
                  <option value="">Select branch...</option>
                  <?php while($b=$branches->fetch_assoc()): ?>
                    <option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option>
                  <?php endwhile; ?>
                </select>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="space-y-4">
          <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900">
            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-black text-indigo-700">2</span>
            Shirt specifications
          </h3>
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-900">Shirt Type</label>
              <input class="w-full rounded-xl border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm placeholder-slate-400 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="shirt_type" placeholder="Round neck, polo, hoodie...">
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-900">Size</label>
              <input class="w-full rounded-xl border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm placeholder-slate-400 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="shirt_size" placeholder="S, M, L, XL...">
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-900">Color</label>
              <input class="w-full rounded-xl border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm placeholder-slate-400 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="shirt_color" placeholder="White, Black, Maroon...">
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-900">Placement</label>
              <input class="w-full rounded-xl border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm placeholder-slate-400 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="print_placement" placeholder="Front, back, sleeve...">
            </div>
          </div>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-[1.15fr_0.85fr]">
        <div class="space-y-4">
          <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900">
            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-black text-indigo-700">3</span>
            Design details
          </h3>
          <div>
            <label class="mb-1 block text-xs font-bold text-slate-900">Design Description</label>
            <textarea class="w-full rounded-2xl border border-slate-300 bg-white text-slate-900 px-3 py-2.5 text-sm placeholder-slate-400 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" name="design_description" rows="5" placeholder="Color, text, style, layout, instructions..." required></textarea>
          </div>
        </div>

        <div class="space-y-4">
          <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900">
            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-black text-indigo-700">4</span>
            Inspiration photo
          </h3>
          <div class="relative overflow-hidden rounded-3xl border-2 border-dashed border-slate-300 bg-slate-50 px-5 py-6 text-center hover:border-indigo-400 hover:bg-indigo-50 transition" id="dropZone">
            <svg class="mx-auto h-10 w-10 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
            <p class="mt-3 text-sm font-bold text-slate-900">Drop a photo here or click to upload</p>
            <p class="mt-1 text-xs font-medium text-slate-500">JPG, PNG, WEBP.</p>
            <input class="absolute inset-0 h-full w-full cursor-pointer opacity-0" type="file" name="reference_image" accept=".jpg,.jpeg,.png,.webp" id="fileInput">
          </div>
          <div class="flex items-center justify-between text-[11px] font-medium text-slate-600">
            <span id="fileLabel">No file chosen</span>
            <span>Optional</span>
          </div>
          <div id="imgPreviewWrap" class="flex h-48 w-full items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 text-center text-sm">
            <div id="previewEmpty" class="p-6">
              <p class="font-medium text-slate-500">Preview shows here.</p>
            </div>
            <img id="imgPreview" class="hidden h-full w-full object-contain" src="" alt="Preview">
          </div>
        </div>
      </div>

      <div class="pt-4 border-t border-slate-100 flex justify-end gap-3">
        <button type="button" onclick="document.getElementById('addCustomModal').close()" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50 transition">Cancel</button>
        <button class="rounded-xl bg-slate-900 px-6 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-slate-800 transition" type="submit">Save Customization</button>
      </div>
    </form>
  </div>
</dialog>

<!-- View Details Modal -->
<dialog id="viewDetailsModal" class="m-auto w-full max-w-2xl rounded-3xl bg-white p-0 shadow-2xl backdrop:bg-slate-900/60 backdrop:backdrop-blur-sm" style="border: 1px solid #e2e8f0;">
  <div class="p-6 sm:p-8">
    <div class="mb-6 flex items-center justify-between border-b border-slate-100 pb-4">
      <div>
        <h3 class="text-xl font-bold text-slate-900 tracking-tight" id="vdTitle">Order Details</h3>
        <p class="text-xs font-medium text-slate-600 mt-1" id="vdClientName"></p>
      </div>
      <button onclick="document.getElementById('viewDetailsModal').close()" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900 transition">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
      </button>
    </div>
    
    <div class="space-y-6 text-sm">
      <div class="grid grid-cols-2 gap-4 sm:grid-cols-4 rounded-2xl bg-slate-50 p-4 border border-slate-100">
        <div><strong class="text-slate-500 block text-[10px] font-bold uppercase tracking-wider mb-1">Shirt Type</strong><span id="vdType" class="font-bold text-slate-900"></span></div>
        <div><strong class="text-slate-500 block text-[10px] font-bold uppercase tracking-wider mb-1">Size</strong><span id="vdSize" class="font-bold text-slate-900"></span></div>
        <div><strong class="text-slate-500 block text-[10px] font-bold uppercase tracking-wider mb-1">Color</strong><span id="vdColor" class="font-bold text-slate-900"></span></div>
        <div><strong class="text-slate-500 block text-[10px] font-bold uppercase tracking-wider mb-1">Placement</strong><span id="vdPlacement" class="font-bold text-slate-900"></span></div>
      </div>
      
      <div>
        <strong class="text-slate-500 block text-[10px] font-bold uppercase tracking-wider mb-2">Design Instructions</strong>
        <div id="vdDesc" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-slate-900 leading-relaxed whitespace-pre-wrap font-medium"></div>
      </div>
      
      <div>
        <strong class="text-slate-500 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider mb-2">
          Reference Image
          <a id="vdDownload" href="#" download class="text-indigo-600 hover:underline hidden text-[10px] font-bold lowercase">download</a>
        </strong>
        <div id="vdImgWrap" class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
          <img id="vdImg" src="" class="w-full object-contain max-h-[400px]" alt="Reference" onerror="this.src='https://placehold.co/600x400/f1f5f9/94a3b8?text=Image+Not+Found'">
        </div>
        <p id="vdNoImg" class="text-slate-500 italic hidden text-sm font-medium">No reference image provided.</p>
      </div>
    </div>
  </div>
</dialog>

<script>
function viewDetails(data) {
    document.getElementById('vdTitle').textContent = 'Order #' + data.order_no;
    document.getElementById('vdClientName').textContent = 'Client: ' + data.client_name;
    document.getElementById('vdType').textContent = data.shirt_type || 'N/A';
    document.getElementById('vdSize').textContent = data.shirt_size || 'N/A';
    document.getElementById('vdColor').textContent = data.shirt_color || 'N/A';
    document.getElementById('vdPlacement').textContent = data.print_placement || 'N/A';
    document.getElementById('vdDesc').textContent = data.design_description || 'No specific instructions provided.';
    
    var baseUrl = "<?= app_url('') ?>";
    if (data.image_url) {
        var fullUrl = baseUrl.replace(/\/+$/, '') + '/' + data.image_url.replace(/^\/+/, '');
        document.getElementById('vdImg').src = fullUrl;
        document.getElementById('vdDownload').href = fullUrl;
        document.getElementById('vdDownload').classList.remove('hidden');
        document.getElementById('vdImgWrap').classList.remove('hidden');
        document.getElementById('vdNoImg').classList.add('hidden');
    } else {
        document.getElementById('vdImg').src = "";
        document.getElementById('vdDownload').href = "#";
        document.getElementById('vdDownload').classList.add('hidden');
        document.getElementById('vdImgWrap').classList.add('hidden');
        document.getElementById('vdNoImg').classList.remove('hidden');
    }
    
    document.getElementById('viewDetailsModal').showModal();
}

(function(){
  var fi = document.getElementById('fileInput');
  var fl = document.getElementById('fileLabel');
  var prev = document.getElementById('imgPreview');
  var empty = document.getElementById('previewEmpty');
  var dropZone = document.getElementById('dropZone');

  if (fi && fl && prev && empty) {
    fi.addEventListener('change', function(){
      var hasFile = !!fi.files[0];
      fl.textContent = hasFile ? fi.files[0].name : 'No file chosen';
      if (hasFile) {
        var reader = new FileReader();
        reader.onload = function(e){
          prev.src = e.target.result;
          prev.classList.remove('hidden');
          empty.classList.add('hidden');
        };
        reader.readAsDataURL(fi.files[0]);
      } else {
        prev.src = '';
        prev.classList.add('hidden');
        empty.classList.remove('hidden');
      }
    });
  }

  if (dropZone && fi) {
    dropZone.addEventListener('dragover', function(ev){ ev.preventDefault(); dropZone.classList.add('is-dragging'); });
    dropZone.addEventListener('dragleave', function(){ dropZone.classList.remove('is-dragging'); });
    dropZone.addEventListener('drop', function(ev){
      ev.preventDefault();
      dropZone.classList.remove('is-dragging');
      if (ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files[0]) {
        fi.files = ev.dataTransfer.files;
        fi.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  }
})();
</script>
<?php render_footer(); ?>
