<?php
/**
 * 整站备份打包（只有 xiaoyi 能用）
 *   backup.php          显示入口
 *   backup.php?go=1     打包并把 zip 放到 data/ 下
 */
require __DIR__ . '/db.php';
ensure_schema();
start_session();
guard_origin();

$me = me();
if (!$me || ($me['username'] !== 'xiaoyi' && empty($me['is_admin']))) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<meta charset="utf-8"><body style="background:#0a1f27;color:#e8f6f8;font-family:sans-serif;padding:40px">只对 xiaoyi 开放</body>';
    exit;
}

$root = __DIR__;

$notice = "═══════════════════════════════════════════════\n"
        . "  ⚠️ 转域名 / 换网址之前，必须改这些地方  ⚠️\n"
        . "═══════════════════════════════════════════════\n\n"
        . "【第一处，最重要】db.php 第 12 行附近：\n"
        . "    define('SITE_ORIGIN', 'https://mctalk.great-site.net');\n"
        . "  这个常量是所有接口的跨域白名单总开关，改了这一行，\n"
        . "  全站接口的来源校验就都跟着改了。\n\n"
        . "【第二处】new.php 顶部有一份内联的域名数组（不依赖 db.php）：\n"
        . "    array('https://mctalk.great-site.net', 'http://mctalk.great-site.net')\n\n"
        . "【第三处】sou_api.php 顶部：\n"
        . "    \$__allow = array('https://mctalk.great-site.net', 'http://mctalk.great-site.net');\n"
        . "    以及下面 header('Access-Control-Allow-Origin: ...') 里的默认值\n\n"
        . "【第四处】danmu.php / chat_signal.php 里的：\n"
        . "    header('Access-Control-Allow-Origin: https://mctalk.great-site.net');\n\n"
        . "【第五处】下载与更新地址（App 靠这些地址下载和检查更新）：\n"
        . "    update.json     里的 url\n"
        . "    update_pad.json 里的 url\n"
        . "    upload_pad.php  里的 url（每次上传会自动重写，改完常量后重传一次即可）\n\n"
        . "═══════════════════════════════════════════════\n"
        . "  改完怎么验证：\n"
        . "  1. 浏览器正常打开站点，功能正常 → 同源请求不受影响\n"
        . "  2. 用别的域名/工具带 Origin 头请求 api.php?act=groups\n"
        . "     应该返回 403 cross-origin denied\n"
        . "  3. 自己域名请求正常返回数据 → 白名单改对了\n"
        . "═══════════════════════════════════════════════\n\n"
        . "备份时间：" . date('Y-m-d H:i:s') . "\n"
        . "备份来源：https://mctalk.great-site.net\n";

if (!isset($_GET['go'])) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>整站备份</title>'
       . '<body style="background:#0a1f27;color:#e8f6f8;font-family:sans-serif;padding:30px;line-height:2">'
       . '<h2>整站备份</h2><p style="color:#7ba4ae">打包整个 htdocs 到 data/site_backup_日期时间.zip</p>'
       . '<p><a href="?go=1" style="color:#5fd0e0;font-size:17px">点这里开始打包</a></p></body>';
    exit;
}

@set_time_limit(300);
$zipPath = $root . '/data/site_backup_' . date('Ymd_His') . '.zip';
if (!is_dir($root . '/data')) @mkdir($root . '/data', 0755, true);

$z = new ZipArchive();
if ($z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'msg' => 'open zip failed'));
    exit;
}
$z->addFromString('⚠️⚠️转域名必改_跨域白名单在哪.txt', $notice);

$n = 0; $skip = 0;
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($it as $f) {
    if (!$f->isFile()) continue;
    $path = $f->getPathname();
    $rel  = str_replace('\\', '/', substr($path, strlen($root) + 1));
    if (strpos($rel, 'data/') === 0 && substr($rel, -4) === '.zip') { $skip++; continue; }  // 跳过旧备份
    if (substr($rel, -4) === '.new') { $skip++; continue; }                                  // 上传临时文件
    if ($rel === 'backup.php') { $skip++; continue; }                                        // 备份脚本自己
    if (isset($_GET['skipbig']) && ($rel === 'index.html' || strpos($rel,'.bak') !== false)) { $skip++; continue; }
    $z->addFile($path, $rel);
    $n++;
}
$z->close();

header('Content-Type: application/json; charset=utf-8');
echo json_encode(array(
    'ok'   => true,
    'zip'  => 'data/' . basename($zipPath),
    'files' => $n,
    'skip'  => $skip,
    'size'  => filesize($zipPath)
), JSON_UNESCAPED_UNICODE);
