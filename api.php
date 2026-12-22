<?php
/**
 * ITCS-Talk · 接口（群聊版）
 */
require __DIR__ . '/db.php';
guard_origin();
define('AI_KEY', 'sk-wZwLZyLBr5L95H9dNtKm91dlDgtJSey8');
ensure_schema();
cleanup_files();
start_session();

$me = me();
if (!$me) json_out(array('ok' => false, 'msg' => '请先登录'), 401);

$act = isset($_GET['act']) ? $_GET['act'] : '';
$lv  = (int)$me['level'];

/* ---------------- 群列表 ---------------- */
if ($act === 'groups') {
    $items = array();
    foreach (my_groups($me) as $g) {
        $items[] = array(
            'id'        => (int)$g['id'],
            'name'      => $g['name'],
            'level'     => (int)$g['level'],
            'members'   => (int)$g['members'],
            'last_body' => $g['last_body'],
            'last_kind' => $g['last_kind'],
            'last_at'   => $g['last_at'],
            'kind'      => $g['kind'],
            'has_ai'    => (bool)db()->query("SELECT 1 FROM group_members gm JOIN users u ON u.id = gm.user_id WHERE gm.group_id = " . (int)$g['id'] . " AND u.is_ai = 1 LIMIT 1")->fetchColumn(),
        );
    }
    json_out(array('ok' => true, 'items' => $items));
}

/* ---------------- 新建群 ---------------- */
if ($act === 'create_group') {
    $in = json_decode(file_get_contents('php://input'), true);
    $name = isset($in['name']) ? trim($in['name']) : '';
    $glv  = isset($in['level']) ? (int)$in['level'] : 1;
    $secret = !empty($in['secret']) ? 1 : 0;

    if ($name === '') json_out(array('ok' => false, 'msg' => '群名不能为空'));
    if (mb_strlen($name, 'UTF-8') > 24) json_out(array('ok' => false, 'msg' => '群名最多 24 个字'));
    $glv = max(1, min(4, $glv));

    if ($glv > $lv && empty($me['is_admin'])) {
        json_out(array('ok' => false, 'msg' => '你的等级不够，不能建这个等级的群'));
    }

    $costs = array(1 => 20, 2 => 50, 3 => 100, 4 => 200);
    $cost = $costs[$glv];
    if ((int)$me['points'] < $cost) {
        json_out(array('ok' => false, 'msg' => '建 ' . $glv . ' 级群要 ' . $cost . ' 积分，你现在只有 ' . (int)$me['points'] . ' 分'));
    }

    $dup = db()->prepare('SELECT id FROM groups WHERE name = ? LIMIT 1');
    $dup->execute(array($name));
    if ($dup->fetch()) json_out(array('ok' => false, 'msg' => '已经有同名群了'));

    db()->prepare("INSERT INTO groups (name, level, owner_id, created_at, secret)
                   VALUES (?, ?, ?, datetime('now','+8 hours'), ?)")
        ->execute(array($name, $glv, (int)$me['id'], $secret));
    $gid = (int)db()->lastInsertId();

    db()->prepare('UPDATE users SET points = points - ? WHERE id = ?')->execute(array($cost, (int)$me['id']));

    db()->prepare('INSERT OR IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)')
        ->execute(array($gid, (int)$me['id']));

    json_out(array('ok' => true, 'id' => $gid, 'points' => (int)$me['points'] - $cost));
}

/* ---------------- 拉消息 ---------------- */
if ($act === 'list') {
    $gid = (int)(isset($_GET['group']) ? $_GET['group'] : 0);
    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);

    $after = (int)(isset($_GET['after']) ? $_GET['after'] : 0);

    if ($after > 0) {
        $st = db()->prepare('SELECT m.*, u.username, u.nickname, u.avatar FROM messages m JOIN users u ON u.id = m.user_id
                             WHERE m.group_id = ? AND m.id > ? ORDER BY m.id ASC LIMIT 100');
        $st->execute(array($gid, $after));
    } else {
        $st = db()->prepare('SELECT * FROM (
                                SELECT m.*, u.username, u.nickname, u.avatar FROM messages m JOIN users u ON u.id = m.user_id
                                WHERE m.group_id = ? ORDER BY m.id DESC LIMIT 80
                             ) t ORDER BY t.id ASC');
        $st->execute(array($gid));
    }
    $rows = $st->fetchAll();

    $out = array();
    foreach ($rows as $r) {
        $out[] = array(
            'id'         => (int)$r['id'],
            'group_id'   => (int)$r['group_id'],
            'user_id'    => (int)$r['user_id'],
            'username'   => $r['username'],
            'nickname'   => (!empty($r['nickname']) ? $r['nickname'] : $r['username']),
            'avatar'     => isset($r['avatar']) ? $r['avatar'] : '',
            'level'      => (int)$r['level'],
            'kind'       => $r['kind'],
            'body'       => $r['body'],
            'pinned'     => (int)(isset($r['pinned']) ? $r['pinned'] : 0),
            'file_name'  => $r['file_name'],
            'file_path'  => $r['file_path'],
            'file_size'  => (int)$r['file_size'],
            'created_at' => $r['created_at'],
        );
    }
    json_out(array('ok' => true, 'items' => $out));
}

/* ---------------- 发消息 ---------------- */
if ($act === 'send') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid  = isset($in['group']) ? (int)$in['group'] : 0;
    $body = isset($in['body']) ? trim($in['body']) : '';

    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    if (!empty($me['mute_until']) && strtotime($me['mute_until']) > time()) {
        json_out(array('ok' => false, 'msg' => '你已被禁言，解除时间：' . $me['mute_until']));
    }
    // 清掉客户端异常信息（如 Java JSON 解析报错）混进正文
    $body = preg_replace('/Value\s+(.*?)\s*of type java\.lang\.String cannot be converted to JSONObject/u', '$1', $body);
    $body = preg_replace('/org\.json\.JSONException[^\n]*/u', '', $body);
    $body = trim($body);
    if ($body === '') json_out(array('ok' => false, 'msg' => '内容不能为空'));
    if (mb_strlen($body, 'UTF-8') > 4000) json_out(array('ok' => false, 'msg' => '内容太长了'));

    db()->prepare("INSERT INTO messages (group_id, user_id, level, kind, body, created_at)
                   VALUES (?, ?, ?, 'text', ?, datetime('now','+8 hours'))")
        ->execute(array($gid, (int)$me['id'], $lv, $body));

    db()->prepare('INSERT OR IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)')
        ->execute(array($gid, (int)$me['id']));

    json_out(array('ok' => true, 'id' => (int)db()->lastInsertId()));
}

/* ---------------- 上传 ---------------- */
if ($act === 'upload') {
    $gid = (int)(isset($_POST['group']) ? $_POST['group'] : 0);
    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);

    $keep = isset($_POST['keep']) ? (int)$_POST['keep'] : 0;
    $keepMin = FILE_KEEP_MIN;
    $keepCost = 0;
    if ($keep === 60) { $keepMin = 60; $keepCost = 10; }
    elseif ($keep === 1440) { $keepMin = 1440; $keepCost = 30; }
    $totalCost = UPLOAD_COST + $keepCost;

    if ((int)$me['points'] < $totalCost) {
        json_out(array(
            'ok' => false,
            'msg' => '积分不足：这次上传要 ' . $totalCost . ' 积分，你现在只有 ' . (int)$me['points'] . ' 分。每天登录会送 ' . DAILY_POINTS . ' 分。',
            'points' => (int)$me['points']
        ));
    }

    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        json_out(array('ok' => false, 'msg' => '没有收到文件'));
    }
    $f = $_FILES['file'];
    if ($f['size'] > MAX_UPLOAD) {
        json_out(array('ok' => false, 'msg' => '文件不能超过 ' . (MAX_UPLOAD / 1048576) . ' MB'));
    }

    $name = $f['name'];
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allow = array('jpg','jpeg','png','gif','webp','bmp','pdf','doc','docx','xls','xlsx','ppt','pptx',
                   'txt','md','csv','zip','rar','7z','mp3','mp4','wav','m4a','webm','ogg',
                   'apk','apks','xapk');
    if (!in_array($ext, $allow, true)) json_out(array('ok' => false, 'msg' => '不支持这种文件类型'));

    $isImg = in_array($ext, array('jpg','jpeg','png','gif','webp','bmp'), true);
    if ($isImg && @getimagesize($f['tmp_name']) === false) {
        json_out(array('ok' => false, 'msg' => '图片文件已损坏'));
    }

    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0755, true);
    $safe = date('Ymd') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $safe)) {
        json_out(array('ok' => false, 'msg' => '保存失败，检查 uploads 目录权限'));
    }
    @chmod(UPLOAD_DIR . $safe, 0644);

    $note = isset($_POST['body']) ? trim($_POST['body']) : '';
    if (mb_strlen($note, 'UTF-8') > 2000) $note = mb_substr($note, 0, 2000, 'UTF-8');

    db()->prepare("INSERT INTO messages (group_id, user_id, level, kind, body, file_name, file_path, file_size, created_at, expire_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, datetime('now','+8 hours'), datetime('now','+8 hours','+" . $keepMin . " minutes'))")
        ->execute(array(
            $gid, (int)$me['id'], $lv,
            $isImg ? 'image' : 'file',
            $note, $name, UPLOAD_URL . $safe, (int)$f['size']
        ));

    db()->prepare('INSERT OR IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)')
        ->execute(array($gid, (int)$me['id']));

    $mid = (int)db()->lastInsertId();
    db()->prepare('UPDATE users SET points = points - ? WHERE id = ?')
        ->execute(array($totalCost, (int)$me['id']));

    json_out(array(
        'ok' => true,
        'id' => $mid,
        'path' => UPLOAD_URL . $safe,
        'points' => (int)$me['points'] - $totalCost,
        'keep_min' => $keepMin
    ));
}

/* ---------------- 积分排行榜 ---------------- */
if ($act === 'rank') {
    $rows = db()->query("SELECT id, username, nickname, points, streak, level, is_admin FROM users
                         WHERE status = 'active' ORDER BY points DESC, id ASC LIMIT 10")->fetchAll();
    $items = array();
    foreach ($rows as $r) {
        $items[] = array(
            'id' => (int)$r['id'],
            'username' => (!empty($r['nickname']) ? $r['nickname'] : $r['username']),
            'points' => (int)$r['points'],
            'streak' => (int)$r['streak'],
            'level' => (int)$r['level'],
            'is_admin' => (int)$r['is_admin'],
            'me' => ((int)$r['id'] === (int)$me['id'])
        );
    }
    json_out(array('ok' => true, 'items' => $items));
}

/* ---------------- 改名卡（30 分） ---------------- */
if ($act === 'rename') {
    $in = json_decode(file_get_contents('php://input'), true);
    $new = isset($in['name']) ? trim($in['name']) : '';
    $cost = 30;
    if ($new === '') json_out(array('ok' => false, 'msg' => '新名字不能为空'));
    if (mb_strlen($new, 'UTF-8') > 16) json_out(array('ok' => false, 'msg' => '名字最多 16 个字'));
    if ((int)$me['points'] < $cost) {
        json_out(array('ok' => false, 'msg' => '改名要 ' . $cost . ' 积分，你只有 ' . (int)$me['points'] . ' 分'));
    }
    db()->prepare('UPDATE users SET nickname = ?, points = points - ? WHERE id = ?')
        ->execute(array($new, $cost, (int)$me['id']));
    json_out(array('ok' => true, 'points' => (int)$me['points'] - $cost, 'nickname' => $new));
}

/* ---------------- 置顶卡（20 分） ---------------- */
if ($act === 'pin') {
    $in = json_decode(file_get_contents('php://input'), true);
    $mid = isset($in['mid']) ? (int)$in['mid'] : 0;
    $cost = 20;
    if (!$mid) json_out(array('ok' => false, 'msg' => '没有指定消息'));
    $st = db()->prepare('SELECT * FROM messages WHERE id = ? LIMIT 1');
    $st->execute(array($mid));
    $m = $st->fetch();
    if (!$m) json_out(array('ok' => false, 'msg' => '消息不存在'));
    if (!can_enter($me, (int)$m['group_id'])) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    if ((int)$me['points'] < $cost) {
        json_out(array('ok' => false, 'msg' => '置顶要 ' . $cost . ' 积分，你只有 ' . (int)$me['points'] . ' 分'));
    }
    $newPinned = 1 - (int)$m['pinned'];
    db()->prepare('UPDATE messages SET pinned = ? WHERE id = ?')->execute(array($newPinned, $mid));
    db()->prepare('UPDATE users SET points = points - ? WHERE id = ?')->execute(array($cost, (int)$me['id']));
    json_out(array('ok' => true, 'points' => (int)$me['points'] - $cost, 'pinned' => $newPinned));
}

/* ---------------- 群成员（用于发起通话） ---------------- */
if ($act === 'members') {
    $gid = (int)(isset($_GET['group']) ? $_GET['group'] : 0);
    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    $st = db()->prepare("SELECT u.id, u.username, u.nickname FROM group_members gm
                         JOIN users u ON u.id = gm.user_id
                         WHERE gm.group_id = ? AND u.id <> ? AND u.status = 'active'
                         ORDER BY u.id ASC");
    $st->execute(array($gid, (int)$me['id']));
    $items = array();
    foreach ($st->fetchAll() as $r) {
        $items[] = array('id' => (int)$r['id'], 'username' => (!empty($r['nickname']) ? $r['nickname'] : $r['username']));
    }
    json_out(array('ok' => true, 'items' => $items));
}

/* ---------------- 头像上传（深度压缩，永久保留） ---------------- */
if ($act === 'avatar') {
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        json_out(array('ok' => false, 'msg' => '没有收到图片'));
    }
    $f = $_FILES['file'];
    if ($f['size'] > 8 * 1024 * 1024) json_out(array('ok' => false, 'msg' => '图片不能超过 8 MB'));

    $raw = @file_get_contents($f['tmp_name']);
    if ($raw === false) json_out(array('ok' => false, 'msg' => '读取图片失败'));

    $dir = __DIR__ . '/avatars/';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (!is_file($dir . '.htaccess')) {
        @file_put_contents($dir . '.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5)$\">\n  Deny from all\n</FilesMatch>\n");
    }

    $out = $dir . 'u' . (int)$me['id'] . '.jpg';
    $saved = false;

    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring($raw);
        if ($img) {
            $w = imagesx($img); $h = imagesy($img);
            $side = min($w, $h);
            $sx = (int)(($w - $side) / 2);
            $sy = (int)(($h - $side) / 2);
            $dst = imagecreatetruecolor(96, 96);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $img, 0, 0, $sx, $sy, 96, 96, $side, $side);
            $saved = @imagejpeg($dst, $out, 62);
            imagedestroy($img); imagedestroy($dst);
        }
    }
    if (!$saved) {
        json_out(array('ok' => false, 'msg' => '图片处理失败，换一张 JPG/PNG 试试'));
    }

    db()->prepare('UPDATE users SET avatar = ? WHERE id = ?')
        ->execute(array('avatars/u' . (int)$me['id'] . '.jpg?v=' . time(), (int)$me['id']));

    json_out(array('ok' => true, 'avatar' => 'avatars/u' . (int)$me['id'] . '.jpg?v=' . time()));
}

/* ---------------- 链接预览 ---------------- */
if ($act === 'link_preview') {
    $url = isset($_GET['url']) ? trim($_GET['url']) : '';
    if (!preg_match('#^https?://#i', $url)) json_out(array('ok' => false, 'msg' => '不是有效链接'));

    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) json_out(array('ok' => false, 'msg' => '链接格式不对'));
    $ip = gethostbyname($host);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) json_out(array('ok' => false, 'msg' => '域名解析失败'));
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        json_out(array('ok' => false, 'msg' => '不允许抓取这个地址'));
    }

    $html = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ITCSTalkBot/1.0)'
        ));
        $html = curl_exec($ch);
        curl_close($ch);
    }
    if (!$html && ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(array('http' => array(
            'timeout' => 6, 'max_redirects' => 3, 'user_agent' => 'Mozilla/5.0'
        )));
        $html = @file_get_contents($url, false, $ctx);
    }
    if (!$html) json_out(array('ok' => false, 'msg' => '抓取失败'));

    $html = substr($html, 0, 300000);
    if (function_exists('mb_convert_encoding')) {
        if (preg_match('/charset=["\']?([\w-]+)/i', substr($html, 0, 3000), $m)) {
            $cs = strtoupper($m[1]);
            if ($cs !== 'UTF-8') {
                $conv = @mb_convert_encoding($html, 'UTF-8', $cs);
                if ($conv) $html = $conv;
            }
        }
    }

    $title = '';
    $desc = '';
    if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']*)/i', $html, $m)) $title = $m[1];
    if (!$title && preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) $title = trim(strip_tags($m[1]));
    if (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']*)/i', $html, $m)) $desc = $m[1];
    if (!$desc && preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)/i', $html, $m)) $desc = $m[1];

    $title = trim(html_entity_decode($title, ENT_QUOTES, 'UTF-8'));
    $desc  = trim(html_entity_decode($desc, ENT_QUOTES, 'UTF-8'));
    if (mb_strlen($title, 'UTF-8') > 80) $title = mb_substr($title, 0, 80, 'UTF-8') . '…';
    if (mb_strlen($desc, 'UTF-8') > 160) $desc = mb_substr($desc, 0, 160, 'UTF-8') . '…';

    json_out(array('ok' => true, 'title' => $title, 'desc' => $desc, 'host' => $host));
}

/* ---------------- HTML 小程序上传（500 积分，gzip 压缩，10MB 上限） ---------------- */
if ($act === 'html_upload') {
    $cost = 500;
    if ((int)$me['points'] < $cost) {
        json_out(array('ok' => false, 'msg' => '上传 HTML 小程序要 ' . $cost . ' 积分，你现在只有 ' . (int)$me['points'] . ' 分'));
    }
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        json_out(array('ok' => false, 'msg' => '没有收到文件'));
    }
    $f = $_FILES['file'];
    if ($f['size'] > 10 * 1024 * 1024) {
        json_out(array('ok' => false, 'msg' => 'HTML 不能超过 10 MB，你这个是 ' . round($f['size'] / 1048576, 2) . ' MB'));
    }
    $name = strtolower($f['name']);
    if (substr($name, -5) !== '.html' && substr($name, -4) !== '.htm') {
        json_out(array('ok' => false, 'msg' => '只收 .html 或 .htm 文件'));
    }
    $raw = @file_get_contents($f['tmp_name']);
    if ($raw === false || $raw === '') json_out(array('ok' => false, 'msg' => '读取文件失败'));
    if (!function_exists('gzencode')) json_out(array('ok' => false, 'msg' => '服务器不支持 gzip 压缩'));

    $gz = gzencode($raw, 9);
    if ($gz === false) json_out(array('ok' => false, 'msg' => '压缩失败'));

    $dir = __DIR__ . '/html/';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (!is_file($dir . '.htaccess')) {
        @file_put_contents($dir . '.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5)$\">\n  Deny from all\n</FilesMatch>\n");
    }
    $rel = 'u' . (int)$me['id'] . '.html.gz';
    if (@file_put_contents($dir . $rel, $gz) === false) {
        json_out(array('ok' => false, 'msg' => '保存失败'));
    }

    $expire = date('Y-m-d H:i:s', strtotime('+7 days'));
    db()->prepare('UPDATE users SET html_file = ?, html_expire = ?, points = points - ? WHERE id = ?')
        ->execute(array($rel, $expire, $cost, (int)$me['id']));

    json_out(array(
        'ok' => true,
        'points' => (int)$me['points'] - $cost,
        'url' => 'index.php?p=html&u=' . urlencode($me['username']),
        'raw' => strlen($raw),
        'gz' => strlen($gz),
        'expire' => $expire
    ));
}

/* ---------------- HTML 小程序续期 ---------------- */
if ($act === 'html_renew') {
    $in = json_decode(file_get_contents('php://input'), true);
    $days = isset($in['days']) ? (int)$in['days'] : 30;
    $cost = ($days === 90) ? 200 : 100;
    if ($days !== 30 && $days !== 90) $days = 30;
    if (empty($me['html_file'])) json_out(array('ok' => false, 'msg' => '还没有上传 HTML 小程序'));
    if ((int)$me['points'] < $cost) {
        json_out(array('ok' => false, 'msg' => '续期要 ' . $cost . ' 积分，你只有 ' . (int)$me['points'] . ' 分'));
    }
    $base = (strtotime($me['html_expire']) > time()) ? strtotime($me['html_expire']) : time();
    $newExpire = date('Y-m-d H:i:s', $base + $days * 86400);
    db()->prepare('UPDATE users SET html_expire = ?, points = points - ? WHERE id = ?')
        ->execute(array($newExpire, $cost, (int)$me['id']));
    json_out(array('ok' => true, 'points' => (int)$me['points'] - $cost, 'expire' => $newExpire));
}

/* ---------------- 用户列表（邀请入群用） ---------------- */
if ($act === 'user_list') {
    $gid = (int)(isset($_GET['group']) ? $_GET['group'] : 0);
    $g = $gid ? can_enter($me, $gid) : null;
    if ($gid && !$g) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    $st = db()->query("SELECT id, username, nickname, level, avatar FROM users
                       WHERE status = 'active' ORDER BY level DESC, id ASC");
    $in = array();
    if ($gid) {
        $q = db()->prepare('SELECT user_id FROM group_members WHERE group_id = ?');
        $q->execute(array($gid));
        foreach ($q->fetchAll() as $r) $in[(int)$r['user_id']] = true;
    }
    $items = array();
    foreach ($st->fetchAll() as $r) {
        if ((int)$r['id'] === (int)$me['id']) continue;
        $items[] = array(
            'id'       => (int)$r['id'],
            'name'     => (!empty($r['nickname']) ? $r['nickname'] : $r['username']),
            'level'    => (int)$r['level'],
            'avatar'   => (string)$r['avatar'],
            'in_group' => isset($in[(int)$r['id']]),
        );
    }
    json_out(array('ok' => true, 'items' => $items));
}

/* ---------------- 私密群：切换 / 邀请入群 ---------------- */
if ($act === 'group_secret') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid = (int)(isset($in['group']) ? $in['group'] : 0);
    $val = !empty($in['secret']) ? 1 : 0;
    $g = can_enter($me, $gid);
    if (!$g) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    $isOwner = ((int)$g['owner_id'] === (int)$me['id']);
    if (!$isOwner && empty($me['is_admin'])) json_out(array('ok' => false, 'msg' => '只有群主或管理员能改'), 403);
    db()->prepare('UPDATE groups SET secret = ? WHERE id = ?')->execute(array($val, $gid));
    json_out(array('ok' => true, 'secret' => $val));
}

if ($act === 'group_invite') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid = (int)(isset($in['group']) ? $in['group'] : 0);
    $uid = (int)(isset($in['uid']) ? $in['uid'] : 0);
    $uname = isset($in['username']) ? trim($in['username']) : '';
    $g = can_enter($me, $gid);
    if (!$g) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    if (!$uid && $uname !== '') {
        $q = db()->prepare("SELECT id FROM users WHERE username = ? AND status = 'active' LIMIT 1");
        $q->execute(array($uname));
        $uid = (int)$q->fetchColumn();
    }
    if (!$uid || $uid === (int)$me['id']) json_out(array('ok' => false, 'msg' => '找不到这个人'));
    $u2 = db()->prepare("SELECT id, username FROM users WHERE id = ? AND status = 'active' LIMIT 1");
    $u2->execute(array($uid));
    $target = $u2->fetch();
    if (!$target) json_out(array('ok' => false, 'msg' => '找不到这个人'));
    db()->prepare('INSERT OR IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)')
        ->execute(array($gid, $uid));
    db()->prepare("INSERT INTO messages (group_id, user_id, kind, body, created_at)
                   VALUES (?, ?, 'system', ?, datetime('now','+8 hours'))")
        ->execute(array($gid, (int)$me['id'], $me['username'] . ' 邀请了 ' . $target['username'] . ' 加入群聊'));
    json_out(array('ok' => true));
}

/* ---------------- 私聊 ---------------- */
if ($act === 'private_open') {
    $in = json_decode(file_get_contents('php://input'), true);
    $uid = isset($in['uid']) ? (int)$in['uid'] : 0;
    if (!$uid || $uid === (int)$me['id']) json_out(array('ok' => false, 'msg' => '对方不存在'));

    $st = db()->prepare("SELECT g.id FROM groups g
        WHERE g.kind = 'private'
          AND EXISTS (SELECT 1 FROM group_members a WHERE a.group_id = g.id AND a.user_id = ?)
          AND EXISTS (SELECT 1 FROM group_members b WHERE b.group_id = g.id AND b.user_id = ?)
        LIMIT 1");
    $st->execute(array((int)$me['id'], $uid));
    $row = $st->fetch();
    if ($row) json_out(array('ok' => true, 'id' => (int)$row['id']));

    $other = db()->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
    $other->execute(array($uid));
    $ou = $other->fetch();
    if (!$ou) json_out(array('ok' => false, 'msg' => '对方不存在'));

    db()->prepare("INSERT INTO groups (name, level, owner_id, created_at, kind)
                   VALUES (?, 1, ?, datetime('now','+8 hours'), 'private')")
        ->execute(array('私聊 · ' . $me['username'] . ' / ' . $ou['username'], (int)$me['id']));
    $gid = (int)db()->lastInsertId();

    db()->prepare('INSERT OR IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)')->execute(array($gid, (int)$me['id']));
    db()->prepare('INSERT OR IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)')->execute(array($gid, $uid));

    json_out(array('ok' => true, 'id' => $gid, 'new' => true));
}

/* ---------------- 群内发起通话（发一条系统消息） ---------------- */
if ($act === 'call_start') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid = (int)(isset($in['group']) ? $in['group'] : 0);
    $video = !empty($in['video']);
    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    db()->prepare("INSERT INTO messages (group_id, user_id, level, kind, body, created_at)
                   VALUES (?, ?, ?, 'call', ?, datetime('now','+8 hours'))")
        ->execute(array($gid, (int)$me['id'], (int)$me['level'], $video ? 'video' : 'audio'));
    json_out(array('ok' => true, 'id' => (int)db()->lastInsertId()));
}

/* ---------------- 通话信令 ---------------- */
if ($act === 'signal_send') {
    $in = json_decode(file_get_contents('php://input'), true);
    $to = isset($in['to']) ? (int)$in['to'] : 0;
    $kind = isset($in['kind']) ? (string)$in['kind'] : '';
    $payload = isset($in['payload']) ? (string)$in['payload'] : '';
    if (!$to || !$kind) json_out(array('ok' => false, 'msg' => '参数不全'));
    if (mb_strlen($payload, 'UTF-8') > 20000) json_out(array('ok' => false, 'msg' => '信令太大'));
    db()->prepare("INSERT INTO signals (from_id, to_id, kind, payload, created_at)
                   VALUES (?, ?, ?, ?, datetime('now','+8 hours'))")
        ->execute(array((int)$me['id'], $to, $kind, $payload));
    json_out(array('ok' => true, 'id' => (int)db()->lastInsertId()));
}

if ($act === 'signal_poll') {
    $after = (int)(isset($_GET['after']) ? $_GET['after'] : 0);
    $st = db()->prepare("SELECT s.*, u.username FROM signals s JOIN users u ON u.id = s.from_id
                         WHERE s.to_id = ? AND s.id > ? ORDER BY s.id ASC LIMIT 50");
    $st->execute(array((int)$me['id'], $after));
    $items = array();
    foreach ($st->fetchAll() as $r) {
        $items[] = array(
            'id' => (int)$r['id'],
            'from' => (int)$r['from_id'],
            'from_name' => $r['username'],
            'kind' => $r['kind'],
            'payload' => $r['payload']
        );
    }
    db()->prepare("DELETE FROM signals WHERE created_at < datetime('now','+8 hours','-1 hours')")->execute();
    json_out(array('ok' => true, 'items' => $items));
}

/* ---------------- 投票 ---------------- */
if ($act === 'vote') {
    $in = json_decode(file_get_contents('php://input'), true);
    $mid = (int)(isset($in['mid']) ? $in['mid'] : 0);
    $opt = (int)(isset($in['opt']) ? $in['opt'] : 0);
    if (!$mid || $opt < 1) json_out(array('ok' => false, 'msg' => '参数不全'));
    $st = db()->prepare("SELECT id, body FROM messages WHERE id = ?");
    $st->execute(array($mid));
    $msg = $st->fetch();
    if (!$msg || strpos((string)$msg['body'], '📊 投票：') !== 0) json_out(array('ok' => false, 'msg' => '这不是投票'));
    $chk = db()->prepare("SELECT id FROM votes WHERE msg_id = ? AND user_id = ?");
    $chk->execute(array($mid, (int)$me['id']));
    if ($chk->fetch()) json_out(array('ok' => false, 'msg' => '你已经投过票了，一人只能投一次'));
    db()->prepare("INSERT INTO votes (msg_id, user_id, opt, created_at) VALUES (?, ?, ?, datetime('now','+8 hours'))")
        ->execute(array($mid, (int)$me['id'], $opt));
    json_out(array('ok' => true));
}

if ($act === 'vote_result') {
    $mid = (int)(isset($_GET['mid']) ? $_GET['mid'] : 0);
    if (!$mid) json_out(array('ok' => false, 'msg' => '参数不全'));
    $st = db()->prepare("SELECT v.opt, u.username, u.nickname FROM votes v
                         JOIN users u ON u.id = v.user_id WHERE v.msg_id = ? ORDER BY v.id ASC");
    $st->execute(array($mid));
    $items = array();
    foreach ($st->fetchAll() as $r) {
        $items[] = array('opt' => (int)$r['opt'], 'user' => $r['nickname'] ? $r['nickname'] : $r['username']);
    }
    $meOpt = 0;
    $st2 = db()->prepare("SELECT opt FROM votes WHERE msg_id = ? AND user_id = ?");
    $st2->execute(array($mid, (int)$me['id']));
    $my = $st2->fetch();
    if ($my) $meOpt = (int)$my['opt'];
    json_out(array('ok' => true, 'items' => $items, 'me_opt' => $meOpt));
}

/* ---------------- 换群头像（20 积分） ---------------- */
if ($act === 'group_avatar') {
    $gid = (int)(isset($_POST['group']) ? $_POST['group'] : 0);
    if (!$gid) json_out(array('ok' => false, 'msg' => '参数不全'));
    $st = db()->prepare("SELECT * FROM groups WHERE id = ?");
    $st->execute(array($gid));
    $grp = $st->fetch();
    if (!$grp) json_out(array('ok' => false, 'msg' => '群不存在'));
    if ((int)$grp['owner_id'] !== (int)$me['id'] && empty($me['is_admin'])) {
        json_out(array('ok' => false, 'msg' => '只有群主或管理员能换群头像'));
    }
    if ((int)$me['points'] < 20) json_out(array('ok' => false, 'msg' => '积分不足，换群头像要 20 分'));
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        json_out(array('ok' => false, 'msg' => '没有收到图片'));
    }
    $f = $_FILES['file'];
    if ($f['size'] > 8 * 1024 * 1024) json_out(array('ok' => false, 'msg' => '图片不能超过 8 MB'));
    $raw = @file_get_contents($f['tmp_name']);
    if ($raw === false) json_out(array('ok' => false, 'msg' => '读取图片失败'));
    $dir = __DIR__ . '/avatars/';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $out = $dir . 'g' . $gid . '.jpg';
    $saved = false;
    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring($raw);
        if ($img) {
            $w = imagesx($img); $h = imagesy($img);
            $side = min($w, $h);
            $sx = (int)(($w - $side) / 2); $sy = (int)(($h - $side) / 2);
            $dst = imagecreatetruecolor(128, 128);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $img, 0, 0, $sx, $sy, 128, 128, $side, $side);
            $saved = @imagejpeg($dst, $out, 70);
            imagedestroy($img); imagedestroy($dst);
        }
    }
    if (!$saved) json_out(array('ok' => false, 'msg' => '图片处理失败，换一张 JPG/PNG'));
    $url = 'avatars/g' . $gid . '.jpg?v=' . time();
    db()->prepare("UPDATE groups SET avatar = ? WHERE id = ?")->execute(array($url, $gid));
    db()->prepare("UPDATE users SET points = points - 20 WHERE id = ?")->execute(array((int)$me['id']));
    $pt = db()->prepare("SELECT points FROM users WHERE id = ?");
    $pt->execute(array((int)$me['id']));
    json_out(array('ok' => true, 'avatar' => $url, 'points' => (int)$pt->fetchColumn()));
}

/* ---------------- 删除 / 退出会话 ---------------- */
if ($act === 'delete_group') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid = (int)(isset($in['gid']) ? $in['gid'] : 0);
    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    $st = db()->prepare("SELECT * FROM groups WHERE id = ?");
    $st->execute(array($gid));
    $grp = $st->fetch();
    if (!$grp) json_out(array('ok' => false, 'msg' => '群不存在'));

    // 私聊只从自己这边移除
    if ($grp['kind'] === 'private') {
        db()->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?")
            ->execute(array($gid, (int)$me['id']));
        json_out(array('ok' => true, 'left' => true));
    }

    $isOwner = ((int)$grp['owner_id'] === (int)$me['id']);
    if ($isOwner || !empty($me['is_admin'])) {
        db()->prepare("DELETE FROM messages WHERE group_id = ?")->execute(array($gid));
        db()->prepare("DELETE FROM group_members WHERE group_id = ?")->execute(array($gid));
        db()->prepare("DELETE FROM groups WHERE id = ?")->execute(array($gid));
        json_out(array('ok' => true, 'deleted' => true));
    }
    db()->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?")
        ->execute(array($gid, (int)$me['id']));
    json_out(array('ok' => true, 'left' => true));
}

/* ---------------- 群信息 ---------------- */
if ($act === 'group_info') {
    $gid = (int)(isset($_GET['gid']) ? $_GET['gid'] : 0);
    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    $g = db()->prepare("SELECT * FROM groups WHERE id = ?");
    $g->execute(array($gid));
    $grp = $g->fetch();
    if (!$grp) json_out(array('ok' => false, 'msg' => '群不存在'));
    $m = db()->prepare("SELECT u.id, u.username, u.nickname, u.avatar, u.level FROM group_members gm
                        JOIN users u ON u.id = gm.user_id WHERE gm.group_id = ? ORDER BY u.id");
    $m->execute(array($gid));
    $members = array();
    foreach ($m->fetchAll() as $r) {
        $members[] = array('id' => (int)$r['id'], 'name' => $r['nickname'] ? $r['nickname'] : $r['username'],
                           'avatar' => $r['avatar'], 'level' => (int)$r['level']);
    }
    json_out(array('ok' => true, 'group' => array(
        'id' => (int)$grp['id'], 'name' => $grp['name'], 'level' => (int)$grp['level'],
        'avatar' => $grp['avatar'], 'intro' => $grp['intro'], 'owner' => (int)$grp['owner_id'],
        'can_edit' => ((int)$grp['owner_id'] === (int)$me['id'] || !empty($me['is_admin']))
    ), 'members' => $members));
}

/* ---------------- 改群信息（扣积分） ---------------- */
if ($act === 'group_update') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid = (int)(isset($in['gid']) ? $in['gid'] : 0);
    if (!$gid) json_out(array('ok' => false, 'msg' => '参数不全'));
    $st = db()->prepare("SELECT * FROM groups WHERE id = ?");
    $st->execute(array($gid));
    $grp = $st->fetch();
    if (!$grp) json_out(array('ok' => false, 'msg' => '群不存在'));
    if ((int)$grp['owner_id'] !== (int)$me['id'] && empty($me['is_admin'])) {
        json_out(array('ok' => false, 'msg' => '只有群主或管理员能改'));
    }
    $fields = array(); $params = array(); $cost = 0;
    if (isset($in['name'])) {
        $n = trim((string)$in['name']);
        if ($n === '' || mb_strlen($n, 'UTF-8') > 20) json_out(array('ok' => false, 'msg' => '群名 1-20 个字'));
        $fields[] = 'name = ?'; $params[] = $n; $cost += 10;
    }
    if (isset($in['intro'])) {
        $fields[] = 'intro = ?'; $params[] = mb_substr(trim((string)$in['intro']), 0, 100); $cost += 5;
    }
    if (isset($in['avatar'])) {
        $fields[] = 'avatar = ?'; $params[] = (string)$in['avatar']; $cost += 20;
    }
    if (!$fields) json_out(array('ok' => false, 'msg' => '没有要改的'));
    if ((int)$me['points'] < $cost) json_out(array('ok' => false, 'msg' => '积分不足，这次要 ' . $cost . ' 分'));
    $params[] = $gid;
    db()->prepare("UPDATE groups SET " . implode(', ', $fields) . " WHERE id = ?")->execute($params);
    db()->prepare("UPDATE users SET points = points - ? WHERE id = ?")->execute(array($cost, (int)$me['id']));
    $pt = db()->prepare("SELECT points FROM users WHERE id = ?");
    $pt->execute(array((int)$me['id']));
    json_out(array('ok' => true, 'points' => (int)$pt->fetchColumn(), 'cost' => $cost));
}

/* ---------------- 用户信息 ---------------- */
if ($act === 'user_info') {
    $uid = (int)(isset($_GET['uid']) ? $_GET['uid'] : 0);
    if (!$uid) json_out(array('ok' => false, 'msg' => '参数不全'));
    $st = db()->prepare("SELECT id, username, nickname, avatar, level, points, bio, created_at FROM users WHERE id = ?");
    $st->execute(array($uid));
    $u = $st->fetch();
    if (!$u) json_out(array('ok' => false, 'msg' => '用户不存在'));
    json_out(array('ok' => true, 'user' => array(
        'id' => (int)$u['id'], 'name' => $u['nickname'] ? $u['nickname'] : $u['username'],
        'avatar' => $u['avatar'], 'level' => (int)$u['level'], 'points' => (int)$u['points'],
        'bio' => $u['bio'], 'joined' => substr((string)$u['created_at'], 0, 10),
        'is_me' => ((int)$u['id'] === (int)$me['id'])
    )));
}

/* ---------------- 改自己的简介 ---------------- */
if ($act === 'user_bio') {
    $in = json_decode(file_get_contents('php://input'), true);
    $bio = mb_substr(trim((string)(isset($in['bio']) ? $in['bio'] : '')), 0, 100);
    db()->prepare("UPDATE users SET bio = ? WHERE id = ?")->execute(array($bio, (int)$me['id']));
    json_out(array('ok' => true, 'bio' => $bio));
}

/* ---------------- 拍一拍 ---------------- */
if ($act === 'poke') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid = (int)(isset($in['group']) ? $in['group'] : 0);
    $uid = (int)(isset($in['uid']) ? $in['uid'] : 0);
    if (!$gid || !$uid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);
    if ($uid === (int)$me['id']) json_out(array('ok' => false, 'msg' => '不能拍自己'));
    $st = db()->prepare("SELECT username, nickname FROM users WHERE id = ?");
    $st->execute(array($uid));
    $t = $st->fetch();
    if (!$t) json_out(array('ok' => false, 'msg' => '用户不存在'));
    $myName = $me['nickname'] ? $me['nickname'] : $me['username'];
    $body = '👉 ' . $myName . ' 拍了拍 ' . ($t['nickname'] ? $t['nickname'] : $t['username']);
    db()->prepare("INSERT INTO messages (group_id, user_id, level, kind, body, created_at)
                   VALUES (?, ?, ?, 'poke', ?, datetime('now','+8 hours'))")
        ->execute(array($gid, (int)$me['id'], (int)$me['level'], $body));

    json_out(array('ok' => true));
}

/* ---------------- AI 大肥鱼回答 ---------------- */
if ($act === 'ai_reply') {
    $in = json_decode(file_get_contents('php://input'), true);
    $gid = (int)(isset($in['group']) ? $in['group'] : 0);
    if (!$gid || !can_enter($me, $gid)) json_out(array('ok' => false, 'msg' => '没有权限'), 403);

    $st = db()->prepare("SELECT u.username, u.nickname, u.is_ai, m.body, m.kind FROM messages m
                         JOIN users u ON u.id = m.user_id
                         WHERE m.group_id = ? AND m.kind IN ('text','poke') ORDER BY m.id DESC LIMIT 20");
    $st->execute(array($gid));
    $rows = array_reverse($st->fetchAll());

    // 群类型：私聊里没有大肥鱼就不触发；有就每条都直接回
    $gq = db()->prepare("SELECT kind FROM groups WHERE id = ?");
    $gq->execute(array($gid));
    $grow = $gq->fetch();
    $isPrivate = ($grow && $grow['kind'] === 'private');
    $aiIn = db()->prepare("SELECT u.id FROM group_members gm JOIN users u ON u.id = gm.user_id
                           WHERE gm.group_id = ? AND u.is_ai = 1");
    $aiIn->execute(array($gid));
    $aiHere = $aiIn->fetch();

    if ($isPrivate && !$aiHere) json_out(array('ok' => false, 'msg' => '私聊不触发'));

    $keywords = array('大肥鱼', '大肥魚', '大飞鱼', '大飛魚', '肥鱼', '肥魚', '飞鱼', '飛魚',
                      'big fish', 'bigfish', 'BigFish', 'Big Fish', 'bigFish', 'BIGFISH');
    $trigger = '';
    $isPoke = false;
    if ($isPrivate && $aiHere) {
        // 私聊大肥鱼：最后一条非 AI 消息直接当问题
        foreach ($rows as $r) {
            if (empty($r['is_ai'])) { $trigger = (string)$r['body']; $isPoke = ($r['kind'] === 'poke'); }
        }
    } else {
        foreach ($rows as $r) {
            if (!empty($r['is_ai'])) continue;
            $b = (string)$r['body'];
            if ($r['kind'] === 'poke' && mb_stripos($b, '拍了拍') !== false) {
                $trigger = $b; $isPoke = true; break;
            }
            foreach ($keywords as $kw) {
                if (mb_stripos($b, $kw) !== false) { $trigger = $b; $isPoke = false; break; }
            }
        }
    }
    if ($trigger === '') json_out(array('ok' => false, 'msg' => '没有触发'));

    $question = $trigger;

    $ctx = array();
    foreach ($rows as $r) {
        $who = $r['is_ai'] ? '大肥鱼' : ($r['nickname'] ? $r['nickname'] : $r['username']);
        $b = (string)$r['body'];

        if (mb_strlen($b, 'UTF-8') > 200) $b = mb_substr($b, 0, 200) . '…';
        $ctx[] = $who . '：' . $b;
    }

    $sys = '你叫「大肥鱼」，是一只从深海游到人类世界的小鲸鱼，现在是个小孩。说话软萌、爱撒娇、有点傲娇，嘴甜，被说胖会立刻反驳。你最爱吃白米饭，把算力叫作白米饭。你从不自称 AI 助手，就是一条普通的鱼小孩。回答要简短自然，像微信聊天，最多两三句，别用书面语。';
    if ($isPoke) {
        $userPrompt = "群聊最近的消息：\n" . implode("\n", $ctx) . "\n\n刚刚有人拍了拍你。请根据上面的上下文判断：如果刚才气氛好、聊得开心，就可爱地回应一句；如果你正睡觉、被打扰、被冒犯或被说胖，就生气地吼一句（很可爱的生气，比如「嗷呜——！谁呀！人家在吃白米饭呢！」）。只回一句，不要解释。";
    } else {
        $userPrompt = "群聊最近的消息：\n" . implode("\n", $ctx) . "\n\n现在有人问你：" . $question . "\n请以大肥鱼的口吻回一句。";
    }
    $messages = array(
        array('role' => 'system', 'content' => $sys),
        array('role' => 'user', 'content' => $userPrompt)
    );

    $payload = json_encode(array(
        'model' => 'sensenova-6.8-flash-lite',
        'messages' => $messages,
        'stream' => false,
        'max_tokens' => 500,
    ), JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://token.sensenova.cn/v1/chat/completions');
    curl_setopt_array($ch, array(
        CURLOPT_POST => 1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . AI_KEY),
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => 1,
        CURLOPT_TIMEOUT => 60,
    ));
    $resp = curl_exec($ch);
    curl_close($ch);
    $data = json_decode((string)$resp, true);
    $answer = isset($data['choices'][0]['message']['content']) ? trim($data['choices'][0]['message']['content']) : '';
    if ($answer === '') json_out(array('ok' => false, 'msg' => 'AI 没答上来', 'raw' => mb_substr((string)$resp, 0, 200)));

    $ai = db()->prepare("SELECT id, level FROM users WHERE is_ai = 1 ORDER BY id LIMIT 1");
    $ai->execute();
    $aiUser = $ai->fetch();
    if (!$aiUser) json_out(array('ok' => false, 'msg' => 'AI 账号不存在'));
    db()->prepare("INSERT INTO messages (group_id, user_id, level, kind, body, created_at)
                   VALUES (?, ?, ?, 'text', ?, datetime('now','+8 hours'))")
        ->execute(array($gid, (int)$aiUser['id'], (int)$aiUser['level'], $answer));
    json_out(array('ok' => true, 'answer' => $answer));
}

json_out(array('ok' => false, 'msg' => '未知操作'), 400);
