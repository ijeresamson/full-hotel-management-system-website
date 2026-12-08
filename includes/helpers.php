<?php
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money($amount): string
{
    return CURRENCY . number_format((float)$amount, 2);
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function absolute_url(string $path): string
{
    $scheme = !empty($_SERVER['HTTPS']) ? 'https' : 'http';
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . url($path);
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function setting(string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT `key`, `value` FROM settings')->fetchAll() as $row) {
            $cache[$row['key']] = $row['value'];
        }
    }
    return $cache[$key] ?? $default;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $ok = isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
    if (!$ok) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh and try again.');
    }
}

function flash_set(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['m' => $message, 't' => $type];
}

function flash_get(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function status_label(string $s): string
{
    return ucwords(str_replace('_', ' ', $s));
}

function badge(string $s): string
{
    return '<span class="badge ' . e($s) . '">' . e(status_label($s)) . '</span>';
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

// ---- Authentication and permissions ----

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $user = null;
    if ($user === null) {
        $st = db()->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email, r.slug AS role
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.is_active = 1 AND u.deleted_at IS NULL'
        );
        $st->execute([$_SESSION['user_id']]);
        $user = $st->fetch() ?: false;
    }
    return $user ?: null;
}

function user_can(string $permission): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $st = db()->prepare(
        'SELECT 1 FROM role_permissions rp
         JOIN permissions p ON p.id = rp.permission_id
         JOIN users u ON u.role_id = rp.role_id
         WHERE u.id = ? AND p.slug = ? LIMIT 1'
    );
    $st->execute([$user['id'], $permission]);
    return (bool)$st->fetchColumn();
}

function require_perm(string $permission): void
{
    if (!current_user()) {
        redirect(url('admin/login.php'));
    }
    if (!user_can($permission)) {
        deny_access($permission);
    }
}

function audit(string $action, string $entity, ?int $entityId, $old = null, $new = null): void
{
    $st = db()->prepare(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values,
                                 ip_address, user_agent, request_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $_SESSION['user_id'] ?? null,
        $action,
        $entity,
        $entityId,
        $old !== null ? json_encode($old) : null,
        $new !== null ? json_encode($new) : null,
        $_SERVER['REMOTE_ADDR'] ?? null,
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        bin2hex(random_bytes(16)),
    ]);
}

// ---- Shared helpers for admin pages ----

function admin_post_only(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect(url('admin/index.php'));
    }
}

function count_active_admins(): int
{
    return (int)db()->query(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.slug = 'admin' AND u.is_active = 1 AND u.deleted_at IS NULL"
    )->fetchColumn();
}

function new_password_hash(string $password): string
{
    return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

function csv_out(string $filename, array $header, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $header);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}


// ---- Access denied page (shown instead of a plain error) ----

function deny_access(string $permission): void
{
    http_response_code(403);
    $st = db()->prepare(
        'SELECT r.name FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
         WHERE p.slug = ? ORDER BY r.name'
    );
    $st->execute([$permission]);
    $roles = array_column($st->fetchAll(), 'name');
    $lab = db()->prepare('SELECT label FROM permissions WHERE slug = ?');
    $lab->execute([$permission]);
    $action = lcfirst((string)$lab->fetchColumn()) ?: 'use this area';
    $role = status_label(current_user()['role'] ?? 'guest');
    $who = $roles ? implode(', ', $roles) : 'an administrator';

    admin_header('Access restricted', '');
    echo '<div class="access-card">
            <div class="access-icon">&#128274;</div>
            <h2>This action is not available for your role</h2>
            <p>Your account (<strong>' . e($role) . '</strong>) cannot ' . e($action) . '.</p>
            <p class="muted">Only ' . e($who) . ' can make this change. If you need it, ask an administrator.</p>
            <div class="access-actions">
              <a class="btn btn-gold btn-sm" href="' . e(url('admin/index.php')) . '">Back to dashboard</a>
              <a class="btn btn-outline btn-sm" style="color:var(--gold-deep)" href="javascript:history.back()">Go back</a>
            </div>
          </div>';
    admin_footer();
    exit;
}

// ---- Image uploads ----

function save_image_file(string $tmp, int $size, int $error, string $subdir): string
{
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('An image could not be uploaded. Check the file size limit on this server.');
    }
    if ($size > 5 * 1024 * 1024) {
        throw new RuntimeException('Each image must be 5 MB or smaller.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || @getimagesize($tmp) === false) {
        throw new RuntimeException('Only JPG, PNG or WEBP images are allowed.');
    }
    $dir = __DIR__ . '/../public/assets/uploads/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('The upload folder could not be created.');
    }
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
        throw new RuntimeException('The image could not be saved.');
    }
    return 'uploads/' . $subdir . '/' . $name;   // relative to public/assets/
}

/** Single upload from a form field. Returns null when nothing was chosen. */
function save_upload(string $field, string $subdir = 'rooms'): ?string
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    return save_image_file($f['tmp_name'], (int)$f['size'], (int)$f['error'], $subdir);
}

/** Several uploads from a multiple-file field (name="gallery[]"). Returns saved paths. */
function save_uploads(string $field, string $subdir = 'rooms'): array
{
    $saved = [];
    if (empty($_FILES[$field]['name']) || !is_array($_FILES[$field]['name'])) {
        return $saved;
    }
    foreach ($_FILES[$field]['name'] as $i => $name) {
        if ($_FILES[$field]['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $saved[] = save_image_file($_FILES[$field]['tmp_name'][$i], (int)$_FILES[$field]['size'][$i],
                                   (int)$_FILES[$field]['error'][$i], $subdir);
    }
    return $saved;
}

function delete_upload(?string $path): void
{
    if ($path && str_starts_with($path, 'uploads/')) {
        $file = __DIR__ . '/../public/assets/' . $path;
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
