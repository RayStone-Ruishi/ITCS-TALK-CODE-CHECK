<?php
/**
 * 秘密页面：只有 xiaoyi 登录后能进。
 *   secret.php              列表
 *   secret.php?open=文件名    在浏览器里直接打开（内联）
 *   secret.php?dl=文件名      下载
 */
require __DIR__ . '/db.php';
guard_origin();
ensure_schema();
start_session();

$me = me();
if (!$me || ($me['username'] !== 'xiaoyi' && empty($me['is_admin']))) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><body style="background:#0a1f27;color:#e8f6f8;font-family:sans-serif;padding:40px;text-align:center">'
       . '<h2>这个页面只对 xiaoyi 开放</h2><p style="color:#7ba4ae">请先用 xiaoyi 账号登录。</p>'
       . '<p><a href="/index.php" style="color:#5fd0e0">去登录</a></p></body>';
    exit;
}

$dir = __DIR__ . '/secret';
if (!is_dir($dir)) @mkdir($dir, 0755, true);

/* 取文件（只允许 secret 目录下的 html） */
foreach (array('open', 'dl') as $act) {
    if (isset($_GET[$act])) {
        $f = basename($_GET[$act]);
        $p = $dir . '/' . $f;
        if (!is_file($p) || strtolower(pathinfo($f, PATHINFO_EXTENSION)) !== 'html') {
            http_response_code(404); echo '没有这个文件'; exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        if ($act === 'dl') header('Content-Disposition: attachment; filename="' . $f . '"');
        header('Cache-Control: no-store');
        readfile($p);
        exit;
    }
}

/* 列表 */
$files = array();
if (is_dir($dir)) {
    foreach (scandir($dir) as $f) {
        if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'html') {
            $files[] = array('name' => $f, 'size' => filesize($dir . '/' . $f), 'time' => filemtime($dir . '/' . $f));
        }
    }
    usort($files, function($a, $b){ return $b['time'] - $a['time']; });
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>秘密页面</title>
<style>
  *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
  body{margin:0;min-height:100vh;background:linear-gradient(160deg,#081c23,#0d2c36 60%,#123843);
       color:#e8f6f8;font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;
       padding:calc(22px + env(safe-area-inset-top)) 16px 30px}
  .wrap{max-width:520px;margin:0 auto}
  h1{font-size:19px;margin:0 0 4px}
  .sub{font-size:12.5px;color:#7ba4ae;margin:0 0 20px}
  .item{padding:15px 16px;border-radius:14px;background:rgba(255,255,255,.055);
        border:1px solid rgba(95,208,224,.18);margin-bottom:12px}
  .fn{font-size:14.5px;font-weight:600;word-break:break-all}
  .meta{font-size:11.5px;color:#6d949d;margin:5px 0 12px}
  .row{display:flex;gap:10px}
  .row a,.row button{flex:1;padding:12px;border:0;border-radius:10px;text-align:center;
        font-size:14px;font-weight:600;text-decoration:none;cursor:pointer}
  .dl{background:linear-gradient(135deg,#2a4c58,#1d3a44);color:#cfeef5;border:1px solid rgba(95,208,224,.3)}
  .op{background:linear-gradient(135deg,#18a0b8,#0e7c8c);color:#fff}
  .empty{padding:40px 0;text-align:center;color:#6d949d;font-size:13px}
</style>
</head>
<body>
<div class="wrap">
  <h1>秘密页面</h1>
  <p class="sub"><?= h($me['username']) ?> · 只有你能看到 · 共 <?= count($files) ?> 个文件</p>
  <?php if (!$files): ?>
    <div class="empty">还没有文件。把 .html 放到 secret 目录里就会出现在这里。</div>
  <?php endif; ?>
  <?php foreach ($files as $f): ?>
    <div class="item">
      <div class="fn"><?= h($f['name']) ?></div>
      <div class="meta"><?= round($f['size']/1024, 1) ?> KB · <?= date('Y-m-d H:i', $f['time']) ?></div>
      <div class="row">
        <a class="dl" href="secret.php?dl=<?= urlencode($f['name']) ?>">下载</a>
        <a class="op" href="secret.php?open=<?= urlencode($f['name']) ?>" target="_blank">直接打开</a>
      </div>
    </div>
  <?php endforeach; ?>
</div>
</body>
</html>
