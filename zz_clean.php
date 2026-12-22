<?php
if (!isset($_GET['k']) || $_GET['k'] !== 'cl5b8f24') { http_response_code(404); exit; }
@set_time_limit(300);
require __DIR__ . '/db.php';
ensure_schema();

$src = DATA_DIR . 'itcstalk.sqlite';
$tmp = DATA_DIR . 'clean_work.sqlite';
@unlink($tmp);
if (!copy($src, $tmp)) { echo '{"ok":false,"msg":"copy fail"}'; exit; }

$pdo = new PDO('sqlite:' . $tmp);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$log = array();
foreach (array('messages','group_members','groups','votes','signals','polls') as $t) {
    try { $n = $pdo->exec("DELETE FROM $t"); $log[$t] = $n; } catch (Exception $e) { $log[$t] = 'skip'; }
}
try { $pdo->exec("DELETE FROM users"); } catch (Exception $e) {}
$hash = password_hash('admin', PASSWORD_DEFAULT);
$pdo->prepare("INSERT INTO users (username, pass_hash, level, status, is_admin, note, created_at)
               VALUES (?, ?, 4, 'active', 1, '', datetime('now','+8 hours'))")
    ->execute(array('admin', $hash));
try { $pdo->exec("VACUUM"); } catch (Exception $e) {}
$pdo = null;

/* 清空用户文件目录 */
foreach (array('uploads','avatars','watchdata','secret') as $d) {
    $dir = __DIR__ . '/' . $d;
    if (!is_dir($dir)) continue;
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..' || $f === '.htaccess') continue;
        $p = $dir . '/' . $f;
        if (is_file($p)) @unlink($p);
    }
}

/* 打干净包 */
$zipPath = DATA_DIR . 'itcs_clean_' . date('Ymd_His') . '.zip';
@unlink($zipPath);
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { echo '{"ok":false,"msg":"zip fail"}'; exit; }

$skipTop = array('index.html');                     /* 50MB 游戏页，单独保留 */
$root = __DIR__;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$n = 0;
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $path = $file->getPathname();
    $rel = ltrim(str_replace($root, '', $path), '/');
    if (in_array($rel, $skipTop, true)) continue;
    if (strpos($rel, 'data/site_backup_') === 0) continue;
    if (strpos($rel, 'data/itcs_clean_') === 0) continue;
    if ($rel === 'data/clean_work.sqlite') { $zip->addFile($path, 'data/itcstalk.sqlite'); $n++; continue; }
    if (strpos($rel, 'uploads/') === 0 || strpos($rel, 'avatars/') === 0 || strpos($rel, 'watchdata/') === 0) continue;
    if ($zip->addFile($path, $rel)) $n++;
}
/* 空目录占位 */
foreach (array('uploads/','avatars/','watchdata/') as $d) { $zip->addEmptyDir(rtrim($d,'/')); }
$zip->close();
@unlink($tmp);

echo json_encode(array('ok'=>true,'zip'=>basename($zipPath),'files'=>$n,'size'=>filesize($zipPath),'cleared'=>$log), JSON_UNESCAPED_UNICODE);
