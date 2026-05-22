<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// If user confirms logout, destroy session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'confirm_logout') {
	if (!empty($_SESSION['user'])) {
		record_session_log($conn, 'LOGOUT', [
			'email' => $_SESSION['user']['email'] ?? null,
			'role' => $_SESSION['user']['role'] ?? null,
		]);
	}
	session_destroy();
	header('Location: ../landing.php');
	exit;
}

// Show confirmation page
$user = $_SESSION['user'] ?? null;
if (!$user) {
	header('Location: ../landing.php');
	exit;
}

render_header('Confirm Logout');
?>

<div class="flex min-h-screen items-center justify-center bg-slate-50 px-4">
	<div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
		<div class="mb-6 text-center">
			<div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-amber-100">
				<svg class="h-8 w-8 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
					<path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
			</div>
			<h2 class="text-2xl font-bold text-slate-900">Confirm Logout</h2>
		</div>

		<p class="mb-6 text-center text-slate-600">
			Are you sure you want to log out? You will need to log in again to access your account.
		</p>

		<div class="mb-4 rounded-lg border border-slate-200 bg-slate-50 p-3">
			<p class="text-sm text-slate-700">
				<span class="font-semibold">Account:</span> <?= e($user['email'] ?? 'Unknown') ?>
			</p>
		</div>

		<form method="post" class="space-y-3">
			<input type="hidden" name="action" value="confirm_logout">
			
			<button type="submit" class="w-full rounded-lg bg-rose-600 px-4 py-2 font-semibold text-white hover:bg-rose-700">
				Yes, Logout
			</button>
			
			<a href="javascript:history.back()" class="block w-full rounded-lg border border-slate-300 bg-white px-4 py-2 text-center font-semibold text-slate-700 hover:bg-slate-50">
				Cancel
			</a>
		</form>
	</div>
</div>

<?php render_footer();
