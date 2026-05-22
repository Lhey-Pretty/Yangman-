<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../controllers/CanvasingController.php';
require_login();
require_role(['client']);

$user = ensure_valid_user_session($conn);
if (!$user) {
  header('Location: index.php?timeout=1');
  exit;
}

$context = canvasing_page_context($conn, $user);
extract($context);

render_header('Custom Shirt Order');
?>

<div class="mx-auto max-w-3xl space-y-6">

  <!-- Page Header -->
  <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex items-center gap-4">
      <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-slate-100 text-2xl">👕</div>
      <div>
        <h2 class="text-xl font-bold text-slate-900">Custom Shirt Order</h2>
        <p class="mt-0.5 text-sm text-slate-500">Fill in your shirt details and upload an inspiration photo. Our team will get back to you with a quote.</p>
      </div>
    </div>
  </div>

  <?php if ($msg): ?>
    <div data-alert class="rounded-xl border px-4 py-3 text-sm font-medium
      <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?>">
      <?= htmlspecialchars($msg, ENT_QUOTES) ?>
    </div>
  <?php endif; ?>

  <!-- Custom Order Form -->
  <form method="post" enctype="multipart/form-data" class="space-y-0 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">

    <!-- Section 1: Your Info -->
    <div class="border-b border-slate-100 px-6 py-5">
      <h3 class="mb-4 flex items-center gap-2 text-sm font-bold text-slate-900">
        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-900 text-[11px] font-black text-white">1</span>
        Your Information
      </h3>
      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Full Name <span class="text-rose-500">*</span></label>
          <input class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200"
                 type="text" name="full_name" placeholder="Your full name" required
                 value="<?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES) ?>">
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Contact Number</label>
          <input class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200"
                 type="tel" name="contact_no" placeholder="e.g. 09XX-XXX-XXXX">
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Preferred Branch <span class="text-rose-500">*</span></label>
          <select class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200" name="branch_id" required>
            <option value="">Select branch…</option>
            <?php while($b=$branches->fetch_assoc()): ?>
              <option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars($b['name'], ENT_QUOTES) ?></option>
            <?php endwhile; ?>
          </select>
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Target Date</label>
          <input class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200"
                 type="date" name="target_date" min="<?= date('Y-m-d') ?>">
        </div>
      </div>
    </div>

    <!-- Section 2: Shirt Specs -->
    <div class="border-b border-slate-100 px-6 py-5">
      <h3 class="mb-4 flex items-center gap-2 text-sm font-bold text-slate-900">
        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-900 text-[11px] font-black text-white">2</span>
        Shirt Specifications
      </h3>
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Shirt Type</label>
          <select class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200" name="shirt_type">
            <option>Round Neck</option>
            <option>Polo</option>
            <option>V-neck</option>
            <option>Hoodie</option>
            <option>Long Sleeve</option>
            <option>Other</option>
          </select>
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Size</label>
          <select class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200" name="shirt_size">
            <option>XS</option><option>S</option><option>M</option><option>L</option>
            <option>XL</option><option>XXL</option><option>XXXL</option><option>Assorted / Multiple</option>
          </select>
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Shirt Color</label>
          <input class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200"
                 type="text" name="shirt_color" placeholder="e.g. White, Black">
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Quantity</label>
          <input class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200"
                 type="number" name="quantity" min="1" value="1">
          <p class="mt-1 text-[10px] text-slate-400 leading-tight">For multiple sizes, select 'Assorted' and specify in Notes.</p>
        </div>
      </div>

      <!-- Print Placement -->
      <div class="mt-4">
        <label class="mb-2 block text-xs font-semibold text-slate-600">Print Placement</label>
        <div class="flex flex-wrap gap-2">
          <?php foreach (['Front only', 'Back only', 'Front & Back', 'Left chest', 'Right chest', 'Sleeve', 'Full print'] as $pl): ?>
            <label class="placement-chip flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:border-slate-400 hover:bg-slate-100 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white">
              <input type="radio" name="print_placement" value="<?= $pl ?>" class="hidden">
              <?= $pl ?>
            </label>
          <?php endforeach; ?>
          <input class="rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-200"
                 type="text" name="print_placement_other" placeholder="Other placement…">
        </div>
      </div>
    </div>

    <!-- Section 3: Design Details -->
    <div class="border-b border-slate-100 px-6 py-5">
      <h3 class="mb-4 flex items-center gap-2 text-sm font-bold text-slate-900">
        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-900 text-[11px] font-black text-white">3</span>
        Design Details
      </h3>
      <div class="space-y-4">
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Design Description <span class="text-rose-500">*</span></label>
          <textarea class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200"
                    rows="4" name="design_description" placeholder="Describe your design: text, colors, style, font, layout, etc." required></textarea>
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-600">Additional Notes & Size Breakdown</label>
          <textarea class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-200"
                    rows="2" name="additional_notes" placeholder="e.g. 5 Medium and 5 Large. Rush order?"></textarea>
        </div>
      </div>
    </div>

    <!-- Section 4: Reference Image -->
    <div class="border-b border-slate-100 px-6 py-5">
      <h3 class="mb-4 flex items-center gap-2 text-sm font-bold text-slate-900">
        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-900 text-[11px] font-black text-white">4</span>
        Inspiration Photo
        <span class="text-xs font-normal text-slate-400">(optional but recommended)</span>
      </h3>
      <div class="grid gap-4 sm:grid-cols-2">
        <!-- Upload Zone -->
        <div>
          <div id="dropZone" class="group relative flex min-h-[160px] cursor-pointer flex-col items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 px-5 py-6 text-center transition hover:border-slate-400 hover:bg-slate-100">
            <svg class="h-9 w-9 text-slate-300 transition group-hover:text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
            <p class="mt-2 text-sm font-semibold text-slate-600">Drop photo here or click to upload</p>
            <p class="mt-1 text-xs text-slate-400">JPG, PNG, WEBP accepted</p>
            <input class="absolute inset-0 h-full w-full cursor-pointer opacity-0" type="file" name="reference_image" accept=".jpg,.jpeg,.png,.webp" id="fileInput">
          </div>
          <p class="mt-2 text-xs text-slate-400" id="fileLabel">No file chosen</p>
        </div>

        <!-- Preview -->
        <div>
          <div id="imgPreviewWrap" class="flex min-h-[160px] items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
            <div id="previewEmpty" class="p-6 text-center">
              <svg class="mx-auto h-8 w-8 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5l5.5-5.5 4 4L17 11l4 4M4 7h16a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1V8a1 1 0 011-1z"/></svg>
              <p class="mt-2 text-xs text-slate-400">Preview will appear here</p>
            </div>
            <img id="imgPreview" class="hidden h-full w-full object-cover" src="" alt="Preview">
          </div>
        </div>
      </div>
    </div>

    <!-- Submit -->
    <div class="px-6 py-5">
      <button class="w-full rounded-xl bg-slate-900 py-3 text-sm font-bold text-white transition hover:bg-slate-700 active:scale-[0.99]" type="submit">
        Submit Custom Order
      </button>
    </div>
  </form>

  <!-- Past Custom Orders -->
  <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
    <div class="border-b border-slate-100 bg-slate-50/60 px-5 py-4">
      <h3 class="text-sm font-bold text-slate-900">My Custom Orders</h3>
    </div>

    <?php
      $rowCount = 0;
      $allRows = [];
      while ($r = $rows->fetch_assoc()) { $allRows[] = $r; $rowCount++; }
    ?>

    <?php if ($rowCount === 0): ?>
      <div class="px-5 py-12 text-center">
        <svg class="mx-auto h-12 w-12 text-slate-200" fill="none" stroke="currentColor" stroke-width="1.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
        <p class="mt-3 text-sm text-slate-500">No custom orders yet. Submit your first one above!</p>
      </div>
    <?php else: ?>
      <div class="divide-y divide-slate-100">
        <?php foreach ($allRows as $r):
          $wStatus = $r['work_status'] ?? 'pending';
          $orderStatus = $r['status'] ?? 'pending';

          $wConfig = [
            'pending'     => ['label' => 'Pending',       'color' => 'bg-slate-100 text-slate-600'],
            'in_progress' => ['label' => 'In Progress',   'color' => 'bg-amber-100 text-amber-700'],
            'ready'       => ['label' => 'Ready',         'color' => 'bg-teal-100 text-teal-700'],
          ];
          $oConfig = [
            'pending'          => ['label' => 'Pending',          'color' => 'bg-amber-100 text-amber-700'],
            'approved'         => ['label' => 'Confirmed',        'color' => 'bg-blue-100 text-blue-700'],
            'processing'       => ['label' => 'In Production',    'color' => 'bg-indigo-100 text-indigo-700'],
            'ready_for_pickup' => ['label' => 'Ready for Pickup', 'color' => 'bg-teal-100 text-teal-700'],
            'completed'        => ['label' => 'Completed',        'color' => 'bg-emerald-100 text-emerald-700'],
            'cancelled'        => ['label' => 'Cancelled',        'color' => 'bg-rose-100 text-rose-700'],
          ];
          $wc = $wConfig[$wStatus]    ?? ['label' => ucfirst($wStatus),    'color' => 'bg-slate-100 text-slate-600'];
          $oc = $oConfig[$orderStatus] ?? ['label' => ucfirst($orderStatus), 'color' => 'bg-slate-100 text-slate-600'];
        ?>
        <div class="px-5 py-4">
          <!-- Top row: ref no + badges -->
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-mono text-sm font-bold text-slate-800"><?= htmlspecialchars($r['order_no'], ENT_QUOTES) ?></span>
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $oc['color'] ?>"><?= $oc['label'] ?></span>
              <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $wc['color'] ?>">Work: <?= $wc['label'] ?></span>
              <?php if ((float)($r['quoted_price'] ?? 0) > 0): ?>
                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-700">₱<?= number_format((float)$r['quoted_price'], 2) ?></span>
              <?php else: ?>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-500">Quote: TBD</span>
              <?php endif; ?>
            </div>
          </div>

          <!-- Shirt details -->
          <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
            <span class="font-semibold text-slate-800">
              <?= htmlspecialchars(($r['shirt_type'] ?? '—'), ENT_QUOTES) ?>
              <?php if (!empty($r['shirt_size'])): ?>
                · <span class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-bold text-indigo-700"><?= htmlspecialchars($r['shirt_size'], ENT_QUOTES) ?></span>
              <?php endif; ?>
            </span>
            <?php if (!empty($r['shirt_color'])): ?>
              <span class="text-slate-500">Color: <span class="font-medium text-slate-700"><?= htmlspecialchars($r['shirt_color'], ENT_QUOTES) ?></span></span>
            <?php endif; ?>
            <?php if (!empty($r['quantity'])): ?>
              <span class="text-slate-500">Qty: <span class="font-medium text-slate-700"><?= (int)$r['quantity'] ?></span></span>
            <?php endif; ?>
            <?php if (!empty($r['print_placement'])): ?>
              <span class="text-slate-500">Print: <span class="font-medium text-slate-700"><?= htmlspecialchars($r['print_placement'], ENT_QUOTES) ?></span></span>
            <?php endif; ?>
          </div>

          <?php if (!empty($r['design_description'])): ?>
            <p class="mt-1.5 text-xs text-slate-500 line-clamp-2"><?= htmlspecialchars($r['design_description'], ENT_QUOTES) ?></p>
          <?php endif; ?>

          <!-- Bottom row: dates + image link -->
          <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400">
            <div class="flex gap-3">
              <span>Submitted: <span class="text-slate-600"><?= $r['created_at'] ? date('M j, Y', strtotime($r['created_at'])) : '—' ?></span></span>
              <?php if ($r['target_date']): ?>
                <span>Target: <span class="font-medium text-slate-600"><?= date('M j, Y', strtotime($r['target_date'])) ?></span></span>
              <?php endif; ?>
            </div>
            <?php if (!empty($r['image_url'])): ?>
              <a href="<?= e(app_url($r['image_url'])) ?>" target="_blank"
                 class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition">
                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                View Reference Photo
              </a>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

</div>

<script>
(function(){
  var fi = document.getElementById('fileInput');
  var fl = document.getElementById('fileLabel');
  var prev = document.getElementById('imgPreview');
  var previewEmpty = document.getElementById('previewEmpty');

  if (fi && fl) {
    fi.addEventListener('change', function(){
      var hasFile = !!fi.files[0];
      fl.textContent = hasFile ? fi.files[0].name : 'No file chosen';
      if (hasFile) {
        var reader = new FileReader();
        reader.onload = function(e){
          prev.src = e.target.result;
          prev.classList.remove('hidden');
          if (previewEmpty) previewEmpty.classList.add('hidden');
        };
        reader.readAsDataURL(fi.files[0]);
      } else {
        prev.src = '';
        prev.classList.add('hidden');
        if (previewEmpty) previewEmpty.classList.remove('hidden');
      }
    });
  }

  var dropZone = document.getElementById('dropZone');
  if (dropZone && fi) {
    dropZone.addEventListener('dragover', function(ev){ ev.preventDefault(); dropZone.classList.add('border-slate-400'); });
    dropZone.addEventListener('dragleave', function(){ dropZone.classList.remove('border-slate-400'); });
    dropZone.addEventListener('drop', function(ev){
      ev.preventDefault();
      dropZone.classList.remove('border-slate-400');
      if (ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files[0]) {
        fi.files = ev.dataTransfer.files;
        fi.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  }
})();
</script>

<?php render_footer(); ?>
