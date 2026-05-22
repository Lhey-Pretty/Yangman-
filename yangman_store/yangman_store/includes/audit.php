<?php
require_once __DIR__ . '/auth.php';

/**
 * Check if column exists
 */
function audit_column_exists(mysqli $conn, string $column): bool {
    $columnSafe = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `audit_logs` LIKE '{$columnSafe}'");
    return (bool)($result && $result->num_rows > 0);
}

/**
 * Check if index exists
 */
function audit_index_exists(mysqli $conn, string $indexName): bool {
    $indexSafe = $conn->real_escape_string($indexName);
    $result = $conn->query("SHOW INDEX FROM `audit_logs` WHERE Key_name = '{$indexSafe}'");
    return (bool)($result && $result->num_rows > 0);
}

/**
 * Ensure table exists
 */
function ensure_audit_logs_table(mysqli $conn): void {
    static $checked = false;
    if ($checked) return;

    $sql = "CREATE TABLE IF NOT EXISTS audit_logs (
      id BIGINT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NULL,
      branch_id INT NULL,
      action VARCHAR(120) NOT NULL,
            entity VARCHAR(80) NOT NULL DEFAULT 'system',
      entity_id INT NULL,
      details TEXT NULL,
            ip_address VARCHAR(45) NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_audit_created_at (created_at),
      INDEX idx_audit_user (user_id),
      INDEX idx_audit_branch (branch_id),
      FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
      FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
    )";

    $conn->query($sql);

    if (!audit_column_exists($conn, 'branch_id')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `branch_id` INT NULL AFTER `user_id`");
    }

    if (!audit_column_exists($conn, 'entity')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `entity` VARCHAR(80) NOT NULL DEFAULT 'system' AFTER `action`");
    }

    if (!audit_column_exists($conn, 'entity_id')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `entity_id` INT NULL AFTER `entity`");
    }

    if (!audit_column_exists($conn, 'details')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `details` TEXT NULL AFTER `entity_id`");
    }

    if (!audit_column_exists($conn, 'ip_address')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `ip_address` VARCHAR(45) NULL AFTER `details`");
    }

    // Legacy compatibility: older schema uses module/record_id/description.
    if (!audit_column_exists($conn, 'module')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `module` VARCHAR(80) NOT NULL DEFAULT 'system' AFTER `action`");
    }

    if (!audit_column_exists($conn, 'record_id')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `record_id` BIGINT NULL AFTER `module`");
    }

    if (!audit_column_exists($conn, 'description')) {
        $conn->query("ALTER TABLE `audit_logs` ADD COLUMN `description` TEXT NULL AFTER `record_id`");
    }

    $checked = true;
}

/**
 * Check if a referenced row exists for FK-safe inserts.
 */
function audit_fk_row_exists(mysqli $conn, string $table, int $id): bool {
    if ($id <= 0) {
        return false;
    }

    $tableSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    if ($tableSafe === '') {
        return false;
    }

    $stmt = $conn->prepare("SELECT id FROM `{$tableSafe}` WHERE id=? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $exists = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $exists;
}

/**
 * Execute a prepared INSERT into audit_logs with a plain values array.
 * Uses the PHP 8 spread operator so no call_user_func_array / reference tricks needed.
 */
function audit_execute_insert(mysqli $conn, string $sql, string $types, array $values): bool {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    // bind_param requires references; build them from a snapshot of $values
    // so mutations after this point cannot affect the bound data.
    $snapshot = $values;
    $refs     = [];
    foreach ($snapshot as $i => $_) {
        $refs[] = &$snapshot[$i];
    }
    $stmt->bind_param($types, ...$refs);
    try {
        $ok = $stmt->execute();
    } catch (mysqli_sql_exception $ex) {
        $ok = false;
    }
    $stmt->close();
    return $ok;
}

/**
 * WRITE AUDIT LOG
 */
function write_audit_log(mysqli $conn, string $action, string $entity, ?int $entityId = null, array $details = []): void {
    ensure_audit_logs_table($conn);

    $user = current_user();

    $userId = isset($user['id']) && (int)$user['id'] > 0 ? (int)$user['id'] : null;
    $branchId = isset($user['branch_id']) && (int)$user['branch_id'] > 0 ? (int)$user['branch_id'] : null;

    // Fallback: if user has no branch (e.g. super_admin), try to get branch_id from details
    if ($branchId === null && !empty($details['branch_id']) && (int)$details['branch_id'] > 0) {
        $branchId = (int)$details['branch_id'];
    }

    // Validate FK references so we never hit a constraint error
    if ($userId !== null && !audit_fk_row_exists($conn, 'users', $userId)) {
        $userId = null;
    }
    if ($branchId !== null && !audit_fk_row_exists($conn, 'branches', $branchId)) {
        $branchId = null;
    }

    $detailsJson = !empty($details)
        ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : null;

    // Build column list dynamically based on which columns actually exist
    $columns = [];
    $values  = [];
    $types   = '';

    $columns[] = 'user_id';   $values[] = $userId;   $types .= 'i';

    if (audit_column_exists($conn, 'branch_id')) {
        $columns[] = 'branch_id'; $values[] = $branchId; $types .= 'i';
    }

    $columns[] = 'action'; $values[] = $action; $types .= 's';

    if (audit_column_exists($conn, 'entity')) {
        $columns[] = 'entity'; $values[] = $entity; $types .= 's';
    }
    if (audit_column_exists($conn, 'module')) {
        $columns[] = 'module'; $values[] = $entity; $types .= 's';
    }
    if (audit_column_exists($conn, 'entity_id')) {
        $columns[] = 'entity_id'; $values[] = $entityId; $types .= 'i';
    }
    if (audit_column_exists($conn, 'record_id')) {
        $columns[] = 'record_id'; $values[] = $entityId; $types .= 'i';
    }
    if (audit_column_exists($conn, 'details')) {
        $columns[] = 'details'; $values[] = $detailsJson; $types .= 's';
    }
    if (audit_column_exists($conn, 'description')) {
        $columns[] = 'description'; $values[] = $detailsJson; $types .= 's';
    }
    if (audit_column_exists($conn, 'ip_address')) {
        $columns[] = 'ip_address';
        $values[]  = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $types    .= 's';
    }

    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $columnsSql   = implode(',', $columns);
    $sql          = "INSERT INTO audit_logs ($columnsSql) VALUES ($placeholders)";

    $ok = audit_execute_insert($conn, $sql, $types, $values);

    // Fallback: if FK violation, retry with user_id and branch_id nulled out
    if (!$ok) {
        $nulledValues = $values;
        // user_id is always index 0
        $nulledValues[0] = null;
        // branch_id is index 1 when it exists
        if (audit_column_exists($conn, 'branch_id') && isset($nulledValues[1])) {
            $nulledValues[1] = null;
        }
        audit_execute_insert($conn, $sql, $types, $nulledValues);
    }
}

function record_session_log(mysqli $conn, string $action, array $details = []): void {
    write_audit_log($conn, $action, 'session', null, $details);
}