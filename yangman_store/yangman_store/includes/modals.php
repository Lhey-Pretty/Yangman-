<?php
// ============================================================
//  modals.php – REQ #6 : Modal infrastructure
//  Provides: render_modal_open(), render_modal_close(),
//            render_modal_js(), render_confirm_modal()
// ============================================================

/**
 * Output the overlay + modal wrapper opening tags.
 * Caller adds form/content, then calls render_modal_close().
 */
function render_modal_open(string $modalId, string $title, string $size = 'md'): void {
    $sizeClass = match($size) {
        'sm'  => 'max-w-sm',
        'lg'  => 'max-w-2xl',
        'xl'  => 'max-w-4xl',
        default => 'max-w-lg',
    };
    ?>
    <!-- Overlay -->
    <div id="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>-overlay"
         class="fixed inset-0 z-40 hidden bg-slate-900/50 transition-opacity duration-200 opacity-0"
         data-modal-overlay="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"></div>

    <!-- Modal panel -->
    <div id="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"
         data-modal="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"
         class="fixed left-1/2 top-1/2 z-50 hidden w-full <?= $sizeClass ?>
                -translate-x-1/2 -translate-y-1/2 transform
                rounded-xl border border-slate-200 bg-white shadow-2xl
                transition-all duration-200 scale-95">

      <!-- Header -->
      <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
        <h2 class="text-lg font-bold text-slate-900"><?= htmlspecialchars($title, ENT_QUOTES) ?></h2>
        <button type="button"
                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                data-modal-close="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"
                aria-label="Close modal">
          <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
          </svg>
        </button>
      </div>

      <!-- Body starts here — caller adds content -->
      <div class="max-h-[70vh] overflow-y-auto px-6 py-4">
    <?php
}

/**
 * Close the modal body and add footer action buttons.
 */
function render_modal_close(
    string $modalId,
    string $submitText  = 'Save',
    string $cancelText  = 'Cancel',
    string $submitClass = 'bg-slate-900 text-white hover:bg-slate-700'
): void {
    ?>
      </div><!-- /body -->

      <!-- Footer -->
      <div class="flex items-center justify-end gap-3 border-t border-slate-200 px-6 py-4">
        <button type="button"
                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                data-modal-close="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>">
          <?= htmlspecialchars($cancelText, ENT_QUOTES) ?>
        </button>
        <button type="submit"
                class="rounded-lg px-4 py-2 text-sm font-semibold transition <?= htmlspecialchars($submitClass, ENT_QUOTES) ?>">
          <?= htmlspecialchars($submitText, ENT_QUOTES) ?>
        </button>
      </div>
    </div><!-- /modal panel -->
    <?php
}

/**
 * Render a standalone confirmation modal (no form – uses JS onclick).
 */
function render_confirm_modal(
    string $modalId,
    string $title   = 'Confirm Action',
    string $message = 'Are you sure?',
    string $confirmText = 'Confirm',
    string $confirmClass = 'bg-rose-600 text-white hover:bg-rose-700'
): void {
    ?>
    <div id="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>-overlay"
         class="fixed inset-0 z-40 hidden bg-slate-900/50 opacity-0 transition-opacity duration-200"
         data-modal-overlay="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"></div>

    <div id="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"
         data-modal="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"
         class="fixed left-1/2 top-1/2 z-50 hidden w-full max-w-sm
                -translate-x-1/2 -translate-y-1/2 transform
                rounded-xl border border-slate-200 bg-white shadow-2xl scale-95">
      <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
        <h2 class="text-lg font-bold text-slate-900"><?= htmlspecialchars($title, ENT_QUOTES) ?></h2>
        <button type="button" data-modal-close="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"
                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100">
          <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
          </svg>
        </button>
      </div>
      <div class="px-6 py-4">
        <p class="text-sm text-slate-600" id="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>-msg">
          <?= htmlspecialchars($message, ENT_QUOTES) ?>
        </p>
      </div>
      <div class="flex items-center justify-end gap-3 border-t border-slate-200 px-6 py-4">
        <button type="button" data-modal-close="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>"
                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
          Cancel
        </button>
        <button type="button"
                id="<?= htmlspecialchars($modalId, ENT_QUOTES) ?>-confirm-btn"
                class="rounded-lg px-4 py-2 text-sm font-semibold <?= htmlspecialchars($confirmClass, ENT_QUOTES) ?>">
          <?= htmlspecialchars($confirmText, ENT_QUOTES) ?>
        </button>
      </div>
    </div>
    <?php
}

/**
 * Emit the modal JS engine – call once per page, at bottom of body.
 * REQ #6 : Modal open/close/backdrop/keyboard support
 */
function render_modal_js(): void {
    ?>
<script>
(function () {
  /* ── Core open/close ── */
  function openModal(id, opts) {
    const el  = document.getElementById(id);
    const ov  = document.getElementById(id + '-overlay');
    if (!el || !ov) return;
    el.classList.remove('hidden');
    ov.classList.remove('hidden');
    requestAnimationFrame(() => {
      ov.classList.remove('opacity-0');
      el.classList.remove('scale-95');
      el.classList.add('scale-100');
    });
    // Prefill fields if opts.data is provided
    if (opts && opts.data) {
      Object.entries(opts.data).forEach(([k, v]) => {
        const field = el.querySelector('[name="' + k + '"]');
        if (field) field.value = v;
      });
    }
    if (opts && opts.msg) {
      const msgEl = document.getElementById(id + '-msg');
      if (msgEl) msgEl.textContent = opts.msg;
    }
    if (opts && opts.onConfirm) {
      const btn = document.getElementById(id + '-confirm-btn');
      if (btn) {
        btn.onclick = function () { opts.onConfirm(); closeModal(id); };
      }
    }
  }

  function closeModal(id) {
    const el = document.getElementById(id);
    const ov = document.getElementById(id + '-overlay');
    if (!el || !ov) return;
    ov.classList.add('opacity-0');
    el.classList.remove('scale-100');
    el.classList.add('scale-95');
    setTimeout(() => {
      el.classList.add('hidden');
      ov.classList.add('hidden');
    }, 200);
  }

  /* ── Delegate open triggers ── */
  document.addEventListener('click', function (e) {
    const opener = e.target.closest('[data-modal-open]');
    if (opener) {
      const id = opener.getAttribute('data-modal-open');
      const data = opener.dataset.modalData ? JSON.parse(opener.dataset.modalData) : null;
      openModal(id, data ? { data } : null);
    }

    const closer = e.target.closest('[data-modal-close]');
    if (closer) closeModal(closer.getAttribute('data-modal-close'));

    // Click overlay to close
    const overlay = e.target.closest('[data-modal-overlay]');
    if (overlay && overlay === e.target) closeModal(overlay.getAttribute('data-modal-overlay'));
  });

  /* ── Keyboard: Escape closes topmost modal ── */
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    const open = [...document.querySelectorAll('[data-modal]')]
      .filter(m => !m.classList.contains('hidden'));
    if (open.length) closeModal(open[open.length - 1].id);
  });

  /* ── Expose globally ── */
  window.openModal  = openModal;
  window.closeModal = closeModal;
})();
</script>
    <?php
}

// Legacy aliases (keep backward-compat with existing pages)
function render_modal_header(string $title, string $modalId): void {
    render_modal_open($modalId, $title);
}
function render_modal_footer(string $submitText = 'Save', string $cancelText = 'Cancel'): void {
    // legacy: derive modalId from nearest ancestor – not ideal but safe
    render_modal_close('', $submitText, $cancelText);
}
