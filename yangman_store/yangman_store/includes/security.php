<?php

function ensure_valid_user_session(mysqli $conn): ?array {
    $user = current_user();
    if (!$user || empty($user['id'])) {
        return null;
    }

    $userId = (int)$user['id'];
    $stmt = $conn->prepare('SELECT id, full_name, email, role, branch_id FROM users WHERE id=? LIMIT 1');
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        session_unset();
        session_destroy();
        return null;
    }

    $_SESSION['user'] = array_merge($user, [
        'id' => (int)$row['id'],
        'name' => $row['full_name'] ?: ($user['name'] ?? ''),
        'email' => $row['email'] ?? ($user['email'] ?? ''),
        'role' => $row['role'] ?? ($user['role'] ?? ''),
        'branch_id' => $row['branch_id'] !== null ? (int)$row['branch_id'] : null,
    ]);

    return $_SESSION['user'];
}

function store_uploaded_image(array $file, string $targetDir, string $publicPathPrefix, string $filenamePrefix, array $allowedExtensions, int $maxBytes, ?string &$error = null): ?string {
    $error = null;

    // Sanitize the prefix so a future caller can't inject path separators
    $filenamePrefix = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $filenamePrefix);

    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        $error = 'No file uploaded.';
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $error = 'Upload failed. Please try again.';
        return null;
    }

    if (($file['size'] ?? 0) > $maxBytes) {
        $error = 'File too large. Max ' . (int)ceil($maxBytes / 1024 / 1024) . 'MB allowed.';
        return null;
    }

    $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        $error = 'Invalid file type.';
        return null;
    }

    $mimeMap = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
    ];
    if (isset($mimeMap[$extension]) && function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? finfo_file($finfo, $file['tmp_name']) : null;
        if ($finfo) {
            finfo_close($finfo);
        }
        if ($detectedMime && $detectedMime !== $mimeMap[$extension]) {
            $error = 'Uploaded file does not match the selected image type.';
            return null;
        }
    }

    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        $error = 'Unable to prepare upload directory.';
        return null;
    }

    $filename = $filenamePrefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $destination = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error = 'Unable to save uploaded file.';
        return null;
    }

    return rtrim($publicPathPrefix, '/\\') . '/' . $filename;
}