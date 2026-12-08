<?php
// Automatic database backup. Keeps the last 14 backups in /backups and copies
// each new one to the folder set in Settings > backup_copy_dir (for example a
// OneDrive or Google Drive folder, or an external drive), so a copy exists off this computer.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
require __DIR__ . '/../includes/bootstrap.php';

$dir = __DIR__ . '/../backups';
if (!is_dir($dir) && !mkdir($dir, 0775, true)) { exit("Cannot create backups folder.\n"); }

$bin = getenv('MYSQLDUMP_PATH') ?: (PHP_OS_FAMILY === 'Windows' ? 'C:\\xampp\\mysql\\bin\\mysqldump.exe' : 'mysqldump');
$file = $dir . DIRECTORY_SEPARATOR . 'hotel_db_' . date('Ymd_His') . '.sql';

$cmd = escapeshellarg($bin) . ' -h ' . escapeshellarg(DB_HOST) . ' -u ' . escapeshellarg(DB_USER)
     . (DB_PASS !== '' ? ' -p' . escapeshellarg(DB_PASS) : '')
     . ' --single-transaction --routines ' . escapeshellarg(DB_NAME) . ' > ' . escapeshellarg($file) . ' 2>&1';
exec($cmd, $out, $code);

if ($code !== 0 || !is_file($file) || filesize($file) < 100) {
    @unlink($file);
    exit('BACKUP FAILED: ' . implode(' ', $out) . "\n");
}
echo "Backup saved: $file\n";

// Copy off this computer, if a folder is set
$copyDir = trim((string)setting('backup_copy_dir', ''));
if ($copyDir !== '') {
    if (!is_dir($copyDir)) { @mkdir($copyDir, 0775, true); }
    $dest = rtrim($copyDir, '/\\') . DIRECTORY_SEPARATOR . basename($file);
    echo copy($file, $dest) ? "Copied to: $dest\n" : "Copy to $copyDir FAILED (check the folder exists and is writable)\n";
}

// Keep only the newest 14 local backups
$all = glob($dir . DIRECTORY_SEPARATOR . 'hotel_db_*.sql') ?: [];
rsort($all);
foreach (array_slice($all, 14) as $old) { @unlink($old); }
