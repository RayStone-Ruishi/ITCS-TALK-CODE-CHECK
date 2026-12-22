<?php
/**
 * ITCS-Talk · 主入口（微信风格 · 群聊版）
 */
require __DIR__ . '/db.php';
ensure_schema();
start_session();

$p   = isset($_GET['p']) ? $_GET['p'] : 'chat';
$err = '';
$ok  = '';

/* ---------- 退出 ---------- */
if ($p === 'logout') {
    $_SESSION = array();
    session_destroy();
    header('Location: index.php?p=login');
    exit;
}

/* ---------- 注册 ---------- */
if ($p === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u  = trim(isset($_POST['username']) ? $_POST['username'] : '');
    $pw = isset($_POST['password']) ? $_POST['password'] : '';
    $p2 = isset($_POST['password2']) ? $_POST['password2'] : '';

    if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,16}$/u', $u)) {
        $err = '用户名 2–16 位，只能中英文、数字、下划线';
    } elseif (strlen($pw) < 6) {
        $err = '密码至少 6 位';
    } elseif ($pw !== $p2) {
        $err = '两次输入的密码不一致';
    } else {
        $st = db()->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $st->execute(array($u));
        if ($st->fetch()) {
            $err = '这个用户名已经被占用了';
        } else {
            $cnt = (int)db()->query('SELECT COUNT(*) AS c FROM users')->fetch()['c'];
            $first = ($cnt === 0);
            db()->prepare("INSERT INTO users (username, pass_hash, level, status, is_admin, created_at)
                           VALUES (?, ?, ?, ?, ?, datetime('now','+8 hours'))")
                ->execute(array(
                    $u,
                    password_hash($pw, PASSWORD_DEFAULT),
                    $first ? 3 : 1,
                    $first ? 'active' : 'pending',
                    $first ? 1 : 0
                ));
            $ok = $first ? '管理员账号创建成功，请直接登录' : '注册申请已提交，等待管理员审核通过后即可登录';
            $p = 'login';
        }
    }
}

/* ---------- 登录 ---------- */
if ($p === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u  = trim(isset($_POST['username']) ? $_POST['username'] : '');
    $pw = isset($_POST['password']) ? $_POST['password'] : '';

    $st = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $st->execute(array($u));
    $row = $st->fetch();

    if (!$row || !password_verify($pw, $row['pass_hash'])) {
        $err = '用户名或密码不对';
    } elseif ($row['status'] === 'pending') {
        $err = '账号还在等待管理员审核';
    } elseif ($row['status'] === 'rejected') {
        $err = '注册申请未通过';
    } elseif (!empty($row['ban_until']) && strtotime($row['ban_until']) > time()) {
        $err = '账号已被封禁，解封时间：' . $row['ban_until'];
    } else {
        $_SESSION['uid'] = (int)$row['id'];
        db()->prepare("UPDATE users SET last_seen = datetime('now','+8 hours') WHERE id = ?")->execute(array($row['id']));
        header('Location: index.php?p=chat');
        exit;
    }
}

/* ---------- 鉴权 ---------- */
$me = me();
if (in_array($p, array('chat', 'admin'), true) && !$me) {
    header('Location: index.php?p=login');
    exit;
}
if ($p === 'admin' && empty($me['is_admin'])) {
    header('Location: index.php?p=chat');
    exit;
}

/* ---------- 管理操作 ---------- */
if ($p === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && $me) {
    $act = isset($_POST['act']) ? $_POST['act'] : '';
    $uid = (int)(isset($_POST['uid']) ? $_POST['uid'] : 0);

    // 创建四级管理员
    if ($act === 'create_admin') {
        $nu = trim(isset($_POST['new_username']) ? $_POST['new_username'] : '');
        $np = isset($_POST['new_password']) ? $_POST['new_password'] : '';
        if ($nu === '' || mb_strlen($nu, 'UTF-8') > 16) {
            header('Location: index.php?p=admin&msg=' . urlencode('用户名不能为空，最多 16 个字'));
            exit;
        }
        if (strlen($np) < 4) {
            header('Location: index.php?p=admin&msg=' . urlencode('密码至少 4 位'));
            exit;
        }
        $dup = db()->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $dup->execute(array($nu));
        if ($dup->fetch()) {
            header('Location: index.php?p=admin&msg=' . urlencode('这个用户名已经有了'));
            exit;
        }
        db()->prepare("INSERT INTO users (username, nickname, pass_hash, level, status, is_admin, created_at)
                       VALUES (?, ?, ?, 4, 'active', 1, datetime('now','+8 hours'))")
            ->execute(array($nu, $nu, password_hash($np, PASSWORD_DEFAULT)));
        header('Location: index.php?p=admin&msg=' . urlencode('已创建四级管理员：' . $nu));
        exit;
    }

    // 管理员改积分：自己和别人都能改
    if ($act === 'points' && $uid) {
        $val = (int)(isset($_POST['points']) ? $_POST['points'] : 0);
        $val = max(0, min(999999, $val));
        db()->prepare('UPDATE users SET points = ? WHERE id = ?')->execute(array($val, $uid));
        header('Location: index.php?p=admin');
        exit;
    }
    if ($act === 'points_add' && $uid) {
        $d = (int)(isset($_POST['delta']) ? $_POST['delta'] : 0);
        $d = max(-999999, min(999999, $d));
        db()->prepare('UPDATE users SET points = MAX(0, points + ?) WHERE id = ?')->execute(array($d, $uid));
        header('Location: index.php?p=admin');
        exit;
    }

    if ($uid && $uid !== (int)$me['id']) {
        $trow = db()->prepare('SELECT id, is_admin FROM users WHERE id = ? LIMIT 1');
        $trow->execute(array($uid));
        $tu = $trow->fetch();
        $targetAdmin = $tu && !empty($tu['is_admin']);

        /* 禁言 / 解禁 */
        if ($act === 'mute' && !$targetAdmin) {
            $min = (int)(isset($_POST['minutes']) ? $_POST['minutes'] : 0);
            $min = max(1, min(60 * 24 * 365, $min));
            $until = date('Y-m-d H:i:s', time() + $min * 60);
            db()->prepare('UPDATE users SET mute_until = ? WHERE id = ?')->execute(array($until, $uid));
            header('Location: index.php?p=admin&msg=' . urlencode('已禁言，到 ' . $until));
            exit;
        }
        if ($act === 'unmute') {
            db()->prepare("UPDATE users SET mute_until = '' WHERE id = ?")->execute(array($uid));
            header('Location: index.php?p=admin&msg=' . urlencode('已解除禁言'));
            exit;
        }

        /* 封禁 / 解封（管理员不可封禁） */
        if ($act === 'ban' && !$targetAdmin) {
            $min = (int)(isset($_POST['minutes']) ? $_POST['minutes'] : 0);
            $min = max(1, min(60 * 24 * 365, $min));
            $until = date('Y-m-d H:i:s', time() + $min * 60);
            db()->prepare('UPDATE users SET ban_until = ? WHERE id = ?')->execute(array($until, $uid));
            header('Location: index.php?p=admin&msg=' . urlencode('已封禁，到 ' . $until));
            exit;
        }
        if ($act === 'unban') {
            db()->prepare("UPDATE users SET ban_until = '' WHERE id = ?")->execute(array($uid));
            header('Location: index.php?p=admin&msg=' . urlencode('已解除封禁'));
            exit;
        }

        /* 影视 / 音乐权限开关 */
        if ($act === 'toggle_movie') {
            db()->prepare('UPDATE users SET can_movie = 1 - can_movie WHERE id = ?')->execute(array($uid));
            header('Location: index.php?p=admin');
            exit;
        }
        if ($act === 'toggle_music') {
            db()->prepare('UPDATE users SET can_music = 1 - can_music WHERE id = ?')->execute(array($uid));
            header('Location: index.php?p=admin');
            exit;
        }

        if ($act === 'approve') {
            $lv = max(1, min(3, (int)(isset($_POST['level']) ? $_POST['level'] : 1)));
            db()->prepare("UPDATE users SET status = 'active', level = ? WHERE id = ?")->execute(array($lv, $uid));
        } elseif ($act === 'reject') {
            db()->prepare("UPDATE users SET status = 'rejected' WHERE id = ?")->execute(array($uid));
        } elseif ($act === 'level') {
            $lv = max(1, min(3, (int)(isset($_POST['level']) ? $_POST['level'] : 1)));
            db()->prepare("UPDATE users SET level = ? WHERE id = ?")->execute(array($lv, $uid));
        } elseif ($act === 'delete') {
            db()->prepare('DELETE FROM users WHERE id = ?')->execute(array($uid));
        }
    }
    header('Location: index.php?p=admin');
    exit;
}

cleanup_old();
cleanup_files();
cleanup_html();

/* ---------- 数据 ---------- */
$groups = array();
$pending = array();
$allUsers = array();
$firstGid = 0;
if ($p === 'chat' && $me) {
    $groups = my_groups($me);
    $firstGid = $groups ? (int)$groups[0]['id'] : 0;
}
/* ---------- 小程序访问 ---------- */
if ($p === 'html') {
    $uname = isset($_GET['u']) ? trim($_GET['u']) : '';
    $st = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $st->execute(array($uname));
    $ou = $st->fetch();
    $errTitle = '';
    if (!$ou || empty($ou['html_file'])) {
        $errTitle = '这个用户还没有小程序';
    } elseif (empty($ou['html_expire']) || strtotime($ou['html_expire']) < time()) {
        $errTitle = '这个小程序已经过期了';
    } else {
        $f = __DIR__ . '/html/' . basename($ou['html_file']);
        if (!is_file($f)) {
            $errTitle = '小程序文件不见了';
        } else {
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-cache');
            echo gzdecode(file_get_contents($f));
            exit;
        }
    }
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>小程序</title>'
       . '<style>body{margin:0;height:100vh;display:flex;align-items:center;justify-content:center;'
       . 'background:#313338;color:#dbdee1;font:15px/1.6 -apple-system,"PingFang SC",sans-serif;text-align:center}'
       . 'h2{font-size:20px;margin:0 0 8px}p{color:#949ba4;font-size:13px}
</style></head><body>'
       . '<div><h2>' . h($errTitle) . '</h2><p>ITCS-Talk · 小程序</p></div></body></html>';
    exit;
}

if ($p === 'admin') {
    $pending  = db()->query("SELECT * FROM users WHERE status = 'pending' ORDER BY id ASC")->fetchAll();
    $allUsers = db()->query('SELECT * FROM users ORDER BY id ASC')->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#2FA8E0">
<title><?= h(SITE_NAME) ?></title>
<script src="adapter.js"></script>
<script src="qrcodegen.js"></script>
<script src="jsqr.js"></script>
<style>
  :root{
    --bg-0:#313338; --bg-1:#2b2d31; --bg-2:#1e1f22; --bg-3:#35373c;
    --accent:#5865F2; --accent-d:#4752c4;
    --ink:#dbdee1; --ink2:#949ba4; --line:#3f4147;
    --danger:#ed4245; --ok:#3ba55c;
    --bubble-me:#5865F2; --bubble-you:#383a40;
  }
  .migrate-banner{background:linear-gradient(90deg,#f0b232,#ffd166);color:#1a1a1a;text-align:center;
    padding:9px 12px;font-size:13px;font-weight:700;letter-spacing:.3px;}
  .migrate-banner a{color:#7a3e00;text-decoration:underline;}

  .group-av{width:64px;height:64px;border-radius:16px;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;overflow:hidden;flex:0 0 auto;}
  .user-av{width:80px;height:80px;border-radius:50%;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700;overflow:hidden;margin:0 auto;}
  .group-av img,.user-av img{width:100%;height:100%;object-fit:cover;}
  .member-list{display:flex;flex-direction:column;gap:6px;}
  .member-row{display:flex;align-items:center;gap:10px;padding:8px;border-radius:8px;cursor:pointer;}
  .member-row:hover{background:var(--bg-3);}
  .member-av{width:32px;height:32px;border-radius:50%;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;overflow:hidden;flex:0 0 auto;}
  .member-av img{width:100%;height:100%;object-fit:cover;}
  .member-row span{flex:1;font-size:13.5px;}
  .member-row i{font-size:11px;color:var(--ink2);font-style:normal;}
  .poke-msg{font-size:12.5px;color:var(--ink2);text-align:center;padding:4px 0;}

  .cbtn.mic.recording{background:#ed4245;color:#fff;animation:pulse 1s infinite;}
  @keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.12)}}

  .toast{position:fixed;left:50%;bottom:84px;transform:translate(-50%,12px);opacity:0;
    background:rgba(30,31,34,.95);color:#fff;padding:10px 20px;border-radius:10px;
    font-size:13.5px;z-index:9999;transition:.25s;pointer-events:none;
    box-shadow:0 6px 20px rgba(0,0,0,.35);}
  .toast.on{opacity:1;transform:translate(-50%,0);}

  .pv-input{display:block;width:100%;margin:6px 0 12px;padding:10px 12px;border:1px solid var(--line);
    border-radius:8px;background:var(--bg-2);color:var(--ink);font:inherit;font-size:14px;outline:none;}
  .pv-input:focus{border-color:var(--accent);}
  .poll-form label{display:block;font-size:13px;font-weight:600;color:var(--ink2);margin-top:6px;}

  /* ---------- 投票 ---------- */
  .poll-title{font-weight:700;margin-bottom:8px;font-size:14px;color:var(--ink);cursor:default;}
  .vote-opt{display:block;width:100%;text-align:left;margin:8px 0;padding:12px 40px 12px 14px;border:1px solid var(--line);
    border-radius:10px;background:linear-gradient(135deg,var(--bg-3),var(--bg-2));color:var(--ink);
    cursor:pointer;font:inherit;font-size:13.5px;transition:.18s;position:relative;overflow:hidden;}
  .vote-opt:hover{border-color:var(--accent);transform:translateX(2px);box-shadow:0 2px 12px rgba(88,101,242,.18);}
  .vote-opt:active{transform:translateX(1px) scale(.995);}
  .vote-opt.picked{border-color:var(--accent);background:linear-gradient(135deg,rgba(88,101,242,.32),rgba(88,101,242,.14));font-weight:700;}
  .vote-opt.picked::after{content:'已投';position:absolute;right:12px;top:50%;transform:translateY(-50%);
    font-size:11px;font-weight:700;color:var(--accent);}
  .vote-opt:disabled{cursor:not-allowed;opacity:.78;}
  .vote-opt:disabled:hover{transform:none;box-shadow:none;border-color:var(--line);}
  .poll-result-q{font-weight:700;font-size:15px;margin-bottom:14px;color:var(--ink);}
  .poll-result-row{background:var(--bg-2);border:1px solid var(--line);border-radius:10px;padding:12px 14px;margin-bottom:8px;}
  .poll-result-row b{font-size:14px;color:var(--ink);}
  .poll-result-row .cnt{float:right;font-size:13px;font-weight:700;color:#f0b232;}
  .poll-result-row .voters{font-size:12.5px;color:var(--ink2);margin-top:6px;}

  /* ---------- 页面视图（左侧导航切换） ---------- */
  .pageview{display:none;flex:1;overflow-y:auto;padding:24px 28px 32px;}
  .pageview.on{display:block;}
  .pageview .pv-head{display:flex;align-items:center;gap:12px;margin-bottom:22px;}
  .pageview .pv-head h2{margin:0;font-size:22px;font-weight:800;color:var(--ink);letter-spacing:.3px;}
  .pageview .pv-head span{font-size:13px;color:var(--ink2);}
  .pageview .pv-back{margin-left:auto;padding:7px 16px;border:1px solid var(--line);border-radius:8px;background:transparent;color:var(--ink2);cursor:pointer;font:inherit;font-size:13px;}
  .pageview .pv-back:hover{background:var(--bg-3);color:var(--ink);}
  .pv-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;}
  .pv-card{background:var(--bg-2);border:1px solid var(--line);border-radius:12px;padding:18px;transition:.18s;}
  .pv-card:hover{transform:translateY(-2px);border-color:var(--accent);}
  .pv-card h3{margin:0 0 6px;font-size:15px;color:var(--ink);}
  .pv-card p{margin:0 0 12px;font-size:13px;line-height:1.7;color:var(--ink2);}
  .pv-card .price{display:inline-block;font-size:12px;font-weight:700;color:#f0b232;background:rgba(240,178,50,.12);padding:3px 10px;border-radius:999px;margin-bottom:12px;}
  .rank-list{display:flex;flex-direction:column;gap:8px;max-width:640px;}
  .rank-row{display:flex;align-items:center;gap:14px;background:var(--bg-2);border:1px solid var(--line);border-radius:12px;padding:13px 16px;}
  .rank-row.top1{border-color:#f0b232;background:linear-gradient(90deg,rgba(240,178,50,.14),var(--bg-2));}
  .rank-row.top2{border-color:#b9c4d0;background:linear-gradient(90deg,rgba(185,196,208,.14),var(--bg-2));}
  .rank-row.top3{border-color:#c98a4b;background:linear-gradient(90deg,rgba(201,138,75,.14),var(--bg-2));}
  .rank-no{width:34px;text-align:center;font-size:17px;font-weight:800;color:var(--ink2);}
  .rank-av{width:38px;height:38px;border-radius:50%;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;overflow:hidden;}
  .rank-av img{width:100%;height:100%;object-fit:cover;}
  .rank-name{flex:1;font-size:14.5px;font-weight:600;color:var(--ink);}
  .rank-pts{font-size:14px;font-weight:800;color:#f0b232;}
  .rank-me{font-size:11px;color:var(--accent);border:1px solid var(--accent);border-radius:4px;padding:1px 6px;margin-left:8px;font-style:normal;}

  *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
  html,body{height:100%}
  body{margin:0;color:var(--ink);overflow:hidden;background:var(--bg-0);
    font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif}

  /* 登录 / 注册 */
  .auth-wrap{height:100%;display:flex;align-items:center;justify-content:center;padding:24px;background:var(--bg-2)}
  .auth{width:min(400px,100%);background:var(--bg-0);border-radius:8px;padding:28px 24px;box-shadow:0 8px 30px rgba(0,0,0,.4)}
  .auth .brand{display:flex;align-items:center;justify-content:center;margin-bottom:20px}
  .auth .brand i{width:38px;height:38px;border-radius:8px;background:var(--accent);color:#fff;
    display:flex;align-items:center;justify-content:center;font-style:normal;font-weight:800;font-size:15px}
  .auth .brand b{font-size:17px;letter-spacing:.3px;margin-left:10px;color:#fff}
  .auth h1{font-size:20px;margin:0 0 4px;text-align:center;color:#fff}
  .auth p.sub{margin:0 0 18px;color:var(--ink2);font-size:13px;text-align:center}
  .fld{margin-bottom:14px}
  .fld label{display:block;font-size:12px;color:var(--ink2);margin-bottom:6px;font-weight:600;letter-spacing:.02em}
  .fld input{width:100%;padding:11px 12px;border:1px solid transparent;border-radius:4px;font:inherit;outline:none;background:#1e1f22;color:var(--ink)}
  .fld input:focus{border-color:var(--accent)}
  .btn{display:inline-flex;align-items:center;justify-content:center;border:0;
    background:#4e5058;color:#fff;border-radius:4px;padding:9px 15px;font:inherit;font-size:14px;cursor:pointer;text-decoration:none;transition:background .15s}
  .btn:hover{background:#5d6069}
  .btn.green{background:var(--accent);color:#fff;font-weight:600}
  .btn.green:hover{background:var(--accent-d)}
  .btn.bad{background:var(--danger);color:#fff}
  .btn.bad:hover{background:#c93b3e}
  .btn.wide{width:100%;padding:12px}
  .tip{padding:9px 12px;border-radius:4px;font-size:13px;margin-bottom:14px}
  .tip.err{background:rgba(237,66,69,.15);border:1px solid rgba(237,66,69,.4);color:#f28b8d}
  .tip.ok{background:rgba(59,165,92,.15);border:1px solid rgba(59,165,92,.4);color:#7bd88f}
  .auth .foot{text-align:center;font-size:13px;color:var(--ink2);margin-top:16px}
  .auth .foot a{color:var(--accent);text-decoration:none}

  /* 主体 */
  .app{height:100%;display:flex;background:var(--bg-0)}
  .side{width:260px;flex:0 0 260px;background:var(--bg-1);display:flex;flex-direction:column;min-width:0}
  .side-top{display:flex;align-items:center;padding:12px 10px;border-bottom:1px solid var(--bg-2)}
  .avatar{width:36px;height:36px;border-radius:50%;flex:0 0 auto;display:flex;align-items:center;justify-content:center;
    background:var(--accent);color:#fff;font-weight:700;font-size:14px;overflow:hidden}
  .side-top .who{flex:1;min-width:0;margin-left:10px}
  .side-top .who b{display:block;font-size:14px;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .side-top .who span{font-size:11px;color:var(--ink2)}
  .side-actions{display:flex}
  .ibtn{width:30px;height:30px;border-radius:4px;border:0;background:transparent;color:var(--ink2);
    cursor:pointer;font-size:14px;display:flex;align-items:center;justify-content:center;text-decoration:none}
  .ibtn:hover{background:var(--bg-3);color:var(--ink)}
  .ibtn+.ibtn{margin-left:2px}
  .new-group{margin:10px 10px 6px;padding:9px 12px;border-radius:4px;background:var(--bg-3);
    color:var(--ink2);font-size:13px;cursor:pointer;text-align:center}
  .new-group:hover{background:#3d3f45;color:var(--ink)}
  .conv{flex:1;overflow-y:auto;padding:4px 8px}
  .conv-item{display:flex;padding:8px;cursor:pointer;align-items:center;border-radius:4px;margin-bottom:2px}
  .conv-item:hover{background:var(--bg-3)}
  .conv-item.on{background:#404249}
  .conv-item .av{width:34px;height:34px;border-radius:50%;flex:0 0 auto;background:#5865f2;color:#fff;
    display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;overflow:hidden}
  .conv-item.on .av{background:var(--accent)}
  .conv-item .info{flex:1;min-width:0;margin-left:10px}
  .conv-item .info b{display:block;font-size:14px;color:var(--ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .conv-item .info span{display:block;font-size:11.5px;color:var(--ink2);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .conv-item .lv{font-size:10px;padding:1px 5px;border-radius:3px;background:var(--bg-2);color:var(--ink2);flex:0 0 auto;margin-left:6px}

  /* 左图标栏 */
  .rail{width:64px;flex:0 0 64px;background:var(--bg-2);display:flex;flex-direction:column;align-items:center;padding:10px 0;z-index:3}
  .rail-logo{width:40px;height:40px;border-radius:14px;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;margin-bottom:10px}
  .rail-btn{width:44px;height:44px;border-radius:14px;border:0;background:transparent;color:var(--ink2);font-size:20px;cursor:pointer;display:flex;align-items:center;justify-content:center;margin-bottom:6px;transition:.15s}
  .rail-btn:hover{background:var(--bg-3);color:var(--ink)}
  .rail-btn.on{background:var(--accent);color:#fff}
  .rail-sp{flex:1}
  .rail-me{width:40px;height:40px;border-radius:50%;overflow:hidden;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;cursor:pointer;margin-bottom:4px}
  .rail-me img{width:100%;height:100%;object-fit:cover;display:block}

  .side-search{padding:0 10px 8px}
  .side-search input{width:100%;padding:7px 10px;border:0;border-radius:4px;background:var(--bg-2);color:var(--ink);font:inherit;font-size:12.5px;outline:none}
  .side-search input::placeholder{color:var(--ink2)}
  .cbtn.hd{width:32px;min-width:32px;height:32px;font-size:15px}
  .typing{flex:0 0 auto;height:18px;padding:0 18px;font-size:11.5px;color:var(--ink2);line-height:18px}

  /* 浅色主题 */
  body.light{--bg-0:#ffffff;--bg-1:#f2f3f5;--bg-2:#e3e5e8;--bg-3:#e9eaed;--ink:#2e3338;--ink2:#5c6470;--bubble-you:#f2f3f5;--bubble-me:#5865F2}
  body.light .side-top .who b{color:#2e3338}
  body.light .chat-head .t b{color:#2e3338}
  body.light .msg .who b{color:#2e3338}
  body.light .card h2{color:#2e3338}
  body.light .sheet h3{color:#2e3338}
  body.light .shop-item b{color:#2e3338}
  body.light .auth h1{color:#2e3338}
  body.light .auth .brand b{color:#2e3338}
  body.light .callmask{background:#111}
  body.light .rail-logo{color:#fff}

  .main{flex:1;display:flex;flex-direction:column;background:var(--bg-0);min-width:0}
  .chat-head{flex:0 0 auto;display:flex;align-items:center;padding:10px 16px;background:var(--bg-0);
    border-bottom:1px solid var(--bg-2);box-shadow:0 1px 2px rgba(0,0,0,.2);z-index:2}
  .back-btn{display:none;border:0;background:transparent;font-size:22px;cursor:pointer;color:var(--ink);padding:0 8px}
  .chat-head .t{flex:1;min-width:0}
  .chat-head .t b{font-size:15px;color:#fff}
  .chat-head .t span{font-size:11.5px;color:var(--ink2);margin-left:8px}

  .msgs{flex:1;overflow-y:auto;padding:16px 16px 8px}
  .msg{max-width:100%;margin:0 0 14px;display:flex;align-items:flex-start}
  .msg.me{flex-direction:row-reverse}
  .msg .av{width:36px;height:36px;border-radius:50%;flex:0 0 auto;display:flex;align-items:center;justify-content:center;
    background:#5865f2;color:#fff;font-size:14px;font-weight:700;overflow:hidden}
  .msg.me .av{background:var(--accent)}
  .msg .body{max-width:calc(100% - 52px);margin-left:10px}
  .msg.me .body{margin-left:0;margin-right:10px;text-align:right}
  .msg .who{font-size:12px;color:var(--ink2);margin-bottom:3px}
  .msg .who b{color:#fff;font-size:13.5px;margin-right:6px}
  .msg.me .who{text-align:right}
  .bubble{display:inline-block;text-align:left;background:var(--bubble-you);color:var(--ink);
    border-radius:8px;padding:9px 13px;font-size:14.5px;line-height:1.55;max-width:100%;word-break:break-word}
  .msg.me .bubble{background:var(--bubble-me);color:#fff}
  .bubble .sz{color:var(--ink2);font-size:12px}
  .msg.me .bubble .sz{color:rgba(255,255,255,.75)}
  .bubble img{max-width:230px;max-height:230px;border-radius:6px;display:block;cursor:zoom-in}
  .bubble video,.bubble audio{max-width:260px;width:100%;border-radius:6px;display:block}
  .txtbox{max-width:260px;max-height:180px;overflow:auto;background:rgba(0,0,0,.2);border-radius:6px;padding:8px 10px;font-size:12.5px;white-space:pre-wrap;color:var(--ink);line-height:1.6}
  .bubble .f{display:inline-flex;align-items:center;color:var(--ink);text-decoration:none;font-size:13.5px}
  .bubble .f:hover{text-decoration:underline}
  .bubble .f.expired{color:var(--ink2);cursor:default;text-decoration:none}
  .pintag{font-size:10.5px;color:#faa61a;margin-left:6px;font-weight:600}
  .pinbtn{border:0;background:transparent;cursor:pointer;font-size:11px;opacity:.35;padding:0 4px;line-height:1}
  .pinbtn:hover{opacity:1}
  .linkcard{display:block;margin-top:8px;padding:10px 12px;background:rgba(0,0,0,.2);border-left:3px solid var(--accent);border-radius:6px;text-decoration:none;max-width:320px}
  .linkcard:hover{background:rgba(0,0,0,.3)}
  .lc-title{font-size:13.5px;font-weight:600;color:#fff;line-height:1.4;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .lc-desc{font-size:12px;color:var(--ink2);margin-top:4px;line-height:1.5;max-height:36px;overflow:hidden}
  .lc-host{font-size:11px;color:var(--ink2);margin-top:5px}
  body.light .lc-title{color:#2e3338}
  body.light .linkcard{background:rgba(0,0,0,.05)}
  /* 音乐卡片 */
  .mcard{display:flex;align-items:center;margin-top:4px;padding:13px 15px;border-radius:15px;background:linear-gradient(135deg,rgba(139,92,246,.22),rgba(236,72,153,.16));border:1px solid rgba(139,92,246,.34);width:330px;max-width:100%;cursor:pointer;position:relative;overflow:hidden;box-sizing:border-box}
  .mcard:active{transform:scale(.985)}
  .mcard .mcov{width:66px;height:66px;max-width:66px!important;max-height:66px!important;border-radius:11px;object-fit:cover;flex:none;background:#2b2d31}
  .mcard .mmain{flex:1;min-width:0;margin-left:13px}
  .mcard .mnm{font-size:15px;font-weight:700;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.35}
  .mcard .msg2{font-size:12.5px;color:#b5bac1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin-top:4px}
  .mcard .mplay{width:46px;height:46px;border-radius:50%;border:none;background:linear-gradient(135deg,#8b5cf6,#ec4899);color:#fff;font-size:17px;line-height:1;flex:none;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;box-shadow:0 3px 10px rgba(139,92,246,.4)}
  .mcard.playing{box-shadow:0 0 0 1px rgba(139,92,246,.55) inset}
  .mcard .mbar{position:absolute;left:0;bottom:0;height:2px;background:linear-gradient(90deg,#8b5cf6,#ec4899);width:0}
  /* 卡片内歌词 */
  .mcard{flex-wrap:wrap}
  .mlrc{display:none;width:100%;height:88px;overflow-y:auto;margin-top:10px;padding:4px 2px;text-align:center;-webkit-overflow-scrolling:touch;scrollbar-width:none}
  .mlrc::-webkit-scrollbar{display:none}
  .mlrc.show{display:block}
  .mlrc .ml{font-size:11.5px;line-height:1.9;color:#9aa0a8;opacity:.6;transition:all .2s}
  .mlrc .ml.on{font-size:13px;font-weight:700;color:#fff;opacity:1}
  .mlrc .mlempty{font-size:11.5px;color:#8b949e;padding:22px 0}
  /* 电影/影视卡片 */
  .vcard{display:block;margin-top:4px;border-radius:15px;overflow:hidden;width:330px;max-width:100%;background:#1a1b1f;border:1px solid rgba(37,99,235,.35);cursor:pointer;text-decoration:none;box-sizing:border-box}
  .vcard:active{transform:scale(.985)}
  .vcard .vposter{position:relative;width:100%;height:150px;overflow:hidden;background:#24262c}
  .vcard .vposter img{width:100%!important;height:100%!important;max-width:none!important;max-height:none!important;object-fit:cover;display:block;border-radius:0}
  .vcard .vposter .vshade{position:absolute;left:0;right:0;bottom:0;height:70px;background:linear-gradient(transparent,rgba(0,0,0,.75))}
  .vcard .vplay{position:absolute;right:12px;bottom:12px;width:44px;height:44px;border-radius:50%;background:rgba(37,99,235,.95);color:#fff;display:flex;align-items:center;justify-content:center;font-size:16px;box-shadow:0 3px 12px rgba(0,0,0,.45)}
  .vcard .vbody{padding:11px 14px 13px}
  .vcard .vtip{font-size:12px;color:#8b949e;line-height:1.4}
  .vcard .vname{font-size:15.5px;font-weight:700;color:#fff;margin-top:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  body.light .vcard{background:#f2f4f8;border-color:rgba(37,99,235,.28)}
  body.light .vcard .vname{color:#1f2328}
  .mcard audio{display:none}
  body.light .mcard .mnm{color:#1f2328}
  body.light .mcard .msg2{color:#5c6470}

  .callmsg{display:flex;align-items:center;flex-wrap:wrap}
  .callmsg span{flex:1;font-size:13.5px;color:var(--ink)}
  .callmsg .btn{padding:5px 12px;font-size:12px;margin-left:8px}

  .more-panel{display:none;background:var(--bg-1);border-radius:8px;margin-top:8px;padding:12px 8px}
  .more-panel.on{display:block}
  .more-grid{display:grid;grid-template-columns:repeat(4,1fr);}
  .more-item{border:0;background:transparent;color:var(--ink);font:inherit;font-size:11.5px;cursor:pointer;
    display:flex;flex-direction:column;align-items:center;padding:10px 4px;border-radius:8px}
  .more-item:hover{background:var(--bg-3)}
  .more-item i{font-style:normal;font-size:24px;line-height:1.2;margin-bottom:5px}

  .composer{flex:0 0 auto;background:var(--bg-0);padding:8px 16px 20px}
  .crow{max-width:100%;display:flex;align-items:flex-end;background:#383a40;border-radius:8px;padding:0 6px}
  .cbtn{flex:0 0 auto;height:44px;min-width:40px;border-radius:6px;border:0;background:transparent;color:var(--ink2);
    font-size:18px;cursor:pointer;display:flex;align-items:center;justify-content:center}
  .cbtn:hover{color:var(--ink)}
  .cbtn.send{background:var(--accent);color:#fff;font-weight:600;padding:0 16px;font-size:14px;border-radius:6px;margin:6px 0 6px 6px}
  .cbtn.send:hover{background:var(--accent-d)}
  #text{flex:1;min-height:44px;max-height:140px;resize:none;padding:12px 8px;border:0;background:transparent;color:var(--ink);font:inherit;font-size:15px;outline:none}

  /* 弹窗 */
  .mask{position:fixed;top:0;right:0;bottom:0;left:0;background:rgba(0,0,0,.7);display:none;z-index:50}
  .mask.on{display:block}
  .sheet{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%) scale(.96);opacity:0;pointer-events:none;
    width:min(440px,92%);background:var(--bg-0);border-radius:8px;padding:20px;z-index:60;transition:.15s;box-shadow:0 8px 40px rgba(0,0,0,.5)}
  .sheet.on{transform:translate(-50%,-50%);opacity:1;pointer-events:auto}
  .sheet h3{margin:0 0 16px;font-size:18px;text-align:center;color:#fff}
  .sheet .fld label{color:var(--ink2)}
  .sheet select,.sheet input{width:100%;padding:10px 11px;border:1px solid transparent;border-radius:4px;font:inherit;background:#1e1f22;color:var(--ink);outline:none}
  .sheet .row{display:flex;justify-content:flex-end;margin-top:18px}
  .sheet .row .btn{margin-left:8px}

  /* 管理 */
  .admin-wrap{height:100%;overflow-y:auto;background:var(--bg-2);padding:16px}
  .card{background:var(--bg-0);border-radius:8px;padding:16px;margin-bottom:14px}
  .card h2{margin:0 0 12px;font-size:15px;display:flex;align-items:center;color:#fff}
  .card h2 span{font-size:12px;color:var(--ink2);font-weight:400;margin-left:6px}
  table{width:100%;border-collapse:collapse;font-size:13.5px}
  th,td{text-align:left;padding:9px 8px;border-bottom:1px solid var(--bg-2)}
  th{color:var(--ink2);font-weight:500;font-size:12px}
  td select{background:#1e1f22;border:1px solid transparent;border-radius:4px;padding:4px 6px;font:inherit;font-size:12.5px;color:var(--ink)}
  .badge{font-size:11px;padding:1px 7px;border-radius:9px;background:var(--bg-3);color:var(--ink2)}
  .badge.a{color:#7bd88f;background:rgba(59,165,92,.15)}
  .badge.p{color:#f0b232;background:rgba(240,178,50,.15)}
  .badge.r{color:#f28b8d;background:rgba(237,66,69,.15)}
  .empty{color:var(--ink2);font-size:13.5px;text-align:center;padding:18px 0}

  /* 排行榜 / 商店 */
  .rank .rk{display:flex;align-items:center;padding:8px 2px;border-bottom:1px solid var(--bg-2);font-size:13.5px}
  .rank .rk:last-child{border:0}
  .rk-n{width:26px;text-align:center;font-weight:700;color:var(--ink2)}
  .rank .rk b{flex:1;font-weight:600;margin-left:6px}
  .rk-p{color:#f0b232;font-weight:700}
  .rk i{font-style:normal;font-size:11px;color:#fff;background:var(--accent);padding:1px 6px;border-radius:6px;margin-left:6px}
  .shop-item{padding:11px 2px;border-bottom:1px solid var(--bg-2)}
  .shop-item:last-child{border:0}
  .shop-item b{font-size:14px;color:#fff;margin-right:8px}
  .shop-item span{color:#f0b232;font-weight:700;font-size:13px}
  .shop-item p{margin:4px 0 8px;color:var(--ink2);font-size:12px;line-height:1.6}

  /* 通话 */
  .callmask{position:fixed;top:0;right:0;bottom:0;left:0;background:#000;z-index:300;display:none}
  .callmask.on{display:block}
  #callRemote{position:absolute;top:0;right:0;bottom:0;left:0;width:100%;height:100%;object-fit:contain;background:#000}
  #callLocal{position:absolute;right:14px;top:14px;width:120px;border-radius:8px;background:#111;z-index:2;box-shadow:0 4px 16px rgba(0,0,0,.5)}
  .callinfo{position:absolute;left:0;right:0;top:44%;text-align:center;color:#fff;font-size:15px;z-index:1;line-height:1.7}
  .callbtns{position:absolute;left:0;right:0;bottom:40px;display:flex;justify-content:center;z-index:2}
  .callbtns .cbtn{height:48px;min-width:64px;border-radius:24px;background:rgba(255,255,255,.18);color:#fff;border:0;margin:0 7px;font-size:13px}
  .callbtns .cbtn.send{background:var(--danger)}

  /* 来电 */
  .incoming{position:fixed;top:0;right:0;bottom:0;left:0;background:rgba(0,0,0,.75);z-index:320;display:none;align-items:center;justify-content:center}
  .incoming.on{display:flex}
  .incoming-card{width:min(320px,86%);background:var(--bg-0);border-radius:10px;padding:26px 22px;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.6)}
  .incoming-ico{font-size:38px;line-height:1;margin-bottom:10px}
  .incoming-name{font-size:19px;font-weight:700;color:#fff}
  .incoming-sub{font-size:13px;color:var(--ink2);margin-top:4px}
  .incoming-btns{display:flex;margin-top:22px}
  .incoming-btns .cbtn{flex:1;height:44px;border-radius:22px;background:#4e5058;color:#fff;border:0;font-size:14px}
  .incoming-btns .cbtn+.cbtn{margin-left:12px}
  .incoming-btns .cbtn.send{background:var(--ok)}

  /* 手机竖屏 */
  @media (max-width: 760px) and (pointer: coarse) {
    /* 左侧图标栏改成底部导航条：聊天/排行/商店/小程序/制作码/扫一扫/主题/头像全都在 */
    .rail{position:absolute;left:0;right:0;bottom:0;top:auto;width:100%;height:60px;
          flex:0 0 auto;flex-direction:row;align-items:center;justify-content:flex-start;
          padding:0 6px calc(2px + env(safe-area-inset-bottom));gap:2px;
          background:var(--bg-2);border-top:1px solid var(--bg-3);
          overflow-x:auto;overflow-y:hidden;scrollbar-width:none;z-index:30}
    .rail::-webkit-scrollbar{display:none}
    .rail-logo{display:none}
    .rail-sp{display:none}
    .rail-btn{width:46px;height:46px;min-width:46px;margin:0;font-size:20px;border-radius:12px}
    .rail-me{width:36px;height:36px;min-width:36px;margin:0 4px 0 2px}
    .side{position:absolute;top:0;right:0;bottom:calc(60px + env(safe-area-inset-bottom));left:0;width:100%;flex:1 1 100%;z-index:20}
    .main{position:absolute;top:0;right:0;bottom:0;left:0;display:none}
    body.chat-open .rail{display:none}
    body.chat-open .side{display:none}
    body.chat-open .main{display:flex}
    .back-btn{display:block;font-size:22px;padding:0 6px}
    .side-top{padding:calc(10px + env(safe-area-inset-top)) 12px 10px}
    .side-top .who b{font-size:14px}
    .ibtn{width:30px;height:30px;font-size:13px}
    .new-group{margin:0 12px 8px;padding:10px;font-size:12.5px}
    .conv-item{padding:10px 8px}
    .conv-item .av{width:36px;height:36px;font-size:13px}
    .chat-head{padding:calc(8px + env(safe-area-inset-top)) 10px 8px}
    .chat-head .t b{font-size:14px}
    .chat-head .cbtn{width:32px !important;min-width:32px !important;height:32px !important;font-size:14px !important;padding:0 !important}
    .msgs{padding:12px 10px 6px}
    .msg .av{width:30px;height:30px;font-size:12px}
    .msg .body{max-width:calc(100% - 46px);margin-left:8px}
    .msg.me .body{margin-right:8px}
    .bubble{font-size:14px;padding:8px 11px}
    .bubble img{max-width:190px;max-height:190px}
    .txtbox{max-width:210px;font-size:12px}
    .msg .who{font-size:10.5px}
    .composer{padding:8px 10px calc(8px + env(safe-area-inset-bottom))}
    .cbtn{height:40px;min-width:38px;font-size:16px}
    #text{font-size:16px;max-height:100px;padding:10px 8px}
    .cbtn.send{padding:0 14px;font-size:13.5px}
    .sheet{width:92%;left:50%;top:auto;bottom:0;transform:translate(-50%,0);border-radius:14px 14px 0 0;padding:18px 16px calc(18px + env(safe-area-inset-bottom))}
    .sheet.on{transform:translate(-50%,0)}
    .sheet select,.sheet input{font-size:16px}
    .incoming-card{width:86%;padding:22px 18px}
    .incoming-name{font-size:17px}
    #callLocal{width:88px;right:10px;top:calc(10px + env(safe-area-inset-top))}
    .callinfo{top:40%;font-size:14px;padding:0 16px}
    .callbtns{bottom:calc(30px + env(safe-area-inset-bottom))}
    .callbtns .cbtn{height:44px;min-width:58px;font-size:13px}
    .admin-wrap{padding:12px 10px}
    .card{padding:12px;border-radius:8px}
    .card h2{font-size:14px}
    table{font-size:12.5px}
    th,td{padding:7px 5px}
    .card{overflow-x:auto;-webkit-overflow-scrolling:touch}
    .card table{min-width:520px}
    .auth-wrap{padding:16px}
    .auth{padding:22px 18px}
    .auth h1{font-size:17px}
    .fld input{font-size:16px;padding:11px}
    .rank .rk{font-size:13px}
    .shop-item b{font-size:13.5px}
    .callmsg span{font-size:13px}
  }

  /* App 内不显示「下载 App」按钮 */
  body.in-app #railApp{display:none}

  @media (max-height: 460px) and (orientation: landscape) {
    .callinfo{top:34%;font-size:13px}
    .callbtns{bottom:14px}
    .callbtns .cbtn{height:38px;min-width:52px}
    #callLocal{width:80px}
  }

  /* Lucide 图标：统一 2px 描边、跟随文字色 */
  .rail-btn svg,.cbtn svg,.ibtn svg{width:20px;height:20px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;display:block}
  .more-item svg{width:22px;height:22px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;display:block;margin:0 auto 6px}
  .rail-btn.on svg,.cbtn.on svg{stroke-width:2.2}

  /* ===== shadcn/ui 语义 token 层：色值不动，只把间距/圆角/焦点/状态语义化 ===== */
  :root{
    --radius:6px;
    --ring:var(--accent);
    --sp-1:4px; --sp-2:8px; --sp-3:12px; --sp-4:16px; --sp-5:24px;
    --dur-fast:120ms; --dur-base:200ms; --dur-slow:280ms;
    --ease-out:cubic-bezier(0.16,1,0.3,1);
    --ease-spring:cubic-bezier(0.34,1.4,0.64,1);
    --focus-ring:0 0 0 2px var(--bg-0), 0 0 0 4px var(--ring);
  }
  /* Motion 时长分层：微交互快、面板中、页面慢，不再一刀切 */
  .btn,.cbtn,.ibtn,.rail-btn,.conv-item,.more-item,.member-row,.new-group,.linkcard,.shop-item{
    transition-duration:var(--dur-fast); transition-timing-function:var(--ease-out);
  }
  .sheet,.toast,.mask,.incoming-card{transition-duration:var(--dur-base); transition-timing-function:var(--ease-out)}
  .pageview,.pv-card,.rank-row{transition-duration:var(--dur-slow); transition-timing-function:var(--ease-out)}
  /* 按压回弹：只在小控件上，位移极小 */
  .btn:active,.cbtn:active,.rail-btn:active,.more-item:active,.conv-item:active{transform:scale(.97); transition-timing-function:var(--ease-spring)}
  /* 焦点环：键盘可见，鼠标不打扰 */
  .btn:focus-visible,.cbtn:focus-visible,.ibtn:focus-visible,.rail-btn:focus-visible,
  .more-item:focus-visible,.conv-item:focus-visible,.new-group:focus-visible,
  .pv-back:focus-visible,.pinbtn:focus-visible{outline:none; box-shadow:var(--focus-ring); border-radius:var(--radius)}
  /* 状态：禁用 / 加载 / 空 */
  .btn:disabled,.cbtn:disabled,.ibtn:disabled,.rail-btn:disabled{
    opacity:.45; cursor:not-allowed; pointer-events:none; transform:none;
  }
  .btn.loading{color:transparent; position:relative}
  .btn.loading::after{
    content:''; position:absolute; width:14px; height:14px; border-radius:50%;
    border:2px solid rgba(255,255,255,.4); border-top-color:#fff; animation:spin .7s linear infinite;
  }
  @keyframes spin{to{transform:rotate(360deg)}}
  .skeleton{background:linear-gradient(90deg,var(--bg-3) 25%,var(--bg-2) 37%,var(--bg-3) 63%);
    background-size:400% 100%; animation:sk 1.4s ease infinite; border-radius:var(--radius); color:transparent}
  @keyframes sk{0%{background-position:100% 50%}100%{background-position:0 50%}}
  /* 间距节奏统一到 4 的倍数 */
  .side-top{padding:var(--sp-3) var(--sp-3)}
  .chat-head{padding:var(--sp-2) var(--sp-4)}
  .msgs{padding:var(--sp-4) var(--sp-4) var(--sp-2)}
  .composer{padding:var(--sp-2) var(--sp-4) var(--sp-5)}
  .conv{padding:var(--sp-1) var(--sp-2)}
  .conv-item{padding:var(--sp-2); margin-bottom:2px}
  /* Recharts 风格的排行榜数据条 */
  .rank-row{position:relative; overflow:hidden}
  .rank-bar{position:absolute; left:0; bottom:0; height:2px; background:var(--accent); border-radius:0 2px 2px 0; transition:width var(--dur-slow) var(--ease-out)}
  .rank-row.top1 .rank-bar{background:#f0b232}
  .rank-row.top2 .rank-bar{background:#9aa4b0}
  .rank-row.top3 .rank-bar{background:#c98a4b}
  /* 尊重系统减弱动效 */
  @media (prefers-reduced-motion:reduce){
    *,*::before,*::after{animation-duration:.01ms !important; animation-iteration-count:1 !important; transition-duration:.01ms !important}
  }

  /* ===== 去塑料：中性灰阶打底，强调色只做点缀，细线分层 ===== */
  :root{
    --line:rgba(255,255,255,.055);
    --line-strong:rgba(255,255,255,.1);
    --hover:rgba(255,255,255,.032);
    --active:rgba(255,255,255,.055);
    --r:4px; --r-lg:6px;
    --accent-soft:rgba(88,101,242,.14);
    --accent-line:rgba(88,101,242,.42);
  }
  body.light{
    --line:rgba(0,0,0,.08); --line-strong:rgba(0,0,0,.14);
    --hover:rgba(0,0,0,.032); --active:rgba(0,0,0,.055);
    --accent-soft:rgba(88,101,242,.1); --accent-line:rgba(88,101,242,.34);
  }
  /* 渐变一律改纯色 */
  .migrate-banner{background:#c9963c;background-image:none}
  .vote-opt{background:var(--bg-2);border-color:var(--line);background-image:none}
  .vote-opt:hover{background:var(--hover);border-color:var(--line-strong)}
  .vote-opt.picked{background:var(--accent-soft);border-color:var(--accent-line)}
  .rank-row.top1,.rank-row.top2,.rank-row.top3{background:var(--bg-2);background-image:none;box-shadow:none}
  .rank-row.top1{border-color:rgba(240,178,50,.3);box-shadow:inset 2px 0 0 #f0b232}
  .rank-row.top2{border-color:rgba(185,196,208,.26);box-shadow:inset 2px 0 0 #b9c4d0}
  .rank-row.top3{border-color:rgba(201,138,75,.3);box-shadow:inset 2px 0 0 #c98a4b}
  .mcard{background:var(--bg-2);border:1px solid var(--line);background-image:none;border-radius:var(--r-lg)}
  .mcard .mplay{background:var(--accent-soft);color:#9aa6ff;border:1px solid var(--accent-line);box-shadow:none}
  .mcard .mbar{background:#7d88ff;opacity:.85}
  /* 圆角收紧：工具感，不再是糖果 */
  .group-av,.user-av{border-radius:var(--r-lg)}
  .rail-logo,.rail-btn,.rail-me{border-radius:var(--r)}
  .conv-item,.member-row,.more-item,.bubble,.linkcard,.txtbox,.card,.pv-card,.rank-row,.sheet,.incoming-card,.toast{border-radius:var(--r)}
  /* 阴影全撤，改 1px 细线 + 底色阶 */
  .auth{background:var(--bg-1);border:1px solid var(--line);box-shadow:none}
  .sheet{background:var(--bg-1);border:1px solid var(--line-strong);box-shadow:0 24px 64px rgba(0,0,0,.6)}
  .toast{background:#232428;border:1px solid var(--line-strong);box-shadow:0 8px 24px rgba(0,0,0,.5)}
  .pv-card:hover{background:var(--hover);border-color:var(--line-strong);transform:none}
  /* 选中态：左侧细竖条 + 极轻底，不再整块蓝 */
  .conv-item.on{background:var(--active);box-shadow:inset 2px 0 0 var(--accent)}
  .rail-btn.on{background:var(--accent-soft);color:#a2acff;box-shadow:inset 0 0 0 1px var(--accent-line)}
  .member-row:hover,.more-item:hover,.ibtn:hover,.new-group:hover{background:var(--hover)}
  /* 气泡：小圆角，自己的一侧用低饱和底 */
  .bubble{padding:8px 11px;line-height:1.5;border-radius:var(--r)}
  .msg{margin-bottom:10px}
  .msg.me .bubble{background:#3c4478;color:#eef0ff}
  /* 紧凑节奏 */
  .side-top{padding:10px;border-bottom:1px solid var(--line)}
  .chat-head{padding:8px 14px;border-bottom:1px solid var(--line)}
  .composer{padding:6px 14px 14px}
  .conv-item{padding:6px 8px;margin-bottom:1px}
  .conv{padding:4px 6px}
  .msgs{padding:14px 14px 6px}
  .composer .crow{background:#26272b;border:1px solid var(--line);border-radius:var(--r)}
  #text{padding:11px 8px;font-size:15px}
  .cbtn.send{border-radius:var(--r)}
  /* 顶部一丝高光，模拟真实材质 */
  .side,.main,.rail{box-shadow:inset 0 1px 0 rgba(255,255,255,.028)}
  .auth,.sheet,.card,.pv-card,.rank-row,.mcard,.vcard{box-shadow:inset 0 1px 0 rgba(255,255,255,.022)}
  /* 字距与数字对齐 */
  body{font-size:14.5px;letter-spacing:.006em}
  .side-top .who b,.chat-head .t b,.auth h1,.sheet h3,.pv-head h2{letter-spacing:-.006em}
  .rank-pts,.price,.badge,.rk-p,.poll-result-row .cnt{font-variant-numeric:tabular-nums}
  /* 滚动条收细 */
  ::-webkit-scrollbar{width:8px;height:8px}
  ::-webkit-scrollbar-thumb{background:rgba(255,255,255,.075);border-radius:4px}
  ::-webkit-scrollbar-thumb:hover{background:rgba(255,255,255,.13)}
  ::-webkit-scrollbar-track{background:transparent}
</style>
</head>
<body>

<?php if ($p === 'login' || $p === 'register'): ?>
<div class="auth-wrap">
  <div class="auth">
    <div class="brand"><i>IT</i><b><?= h(SITE_NAME) ?></b></div>
    <?php if ($p === 'login'): ?>
      <h1>登录</h1>
      <p class="sub">ITCS 内部交流频道</p>
      <?php if ($err): ?><div class="tip err"><?= h($err) ?></div><?php endif; ?>
      <?php if ($ok): ?><div class="tip ok"><?= h($ok) ?></div><?php endif; ?>
      <form method="post" action="index.php?p=login">
        <div class="fld"><label>用户名</label><input name="username" autocomplete="username" required></div>
        <div class="fld"><label>密码</label><input type="password" name="password" autocomplete="current-password" required></div>
        <button class="btn green wide" type="submit">登录</button>
      </form>
      <div class="foot">还没有账号？<a href="index.php?p=register">申请注册</a></div>
    <?php else: ?>
      <h1>申请注册</h1>
      <p class="sub">提交后需要管理员审核，通过后才能登录</p>
      <?php if ($err): ?><div class="tip err"><?= h($err) ?></div><?php endif; ?>
      <form method="post" action="index.php?p=register">
        <div class="fld"><label>用户名</label><input name="username" autocomplete="username" required></div>
        <div class="fld"><label>密码（至少 6 位）</label><input type="password" name="password" autocomplete="new-password" required></div>
        <div class="fld"><label>确认密码</label><input type="password" name="password2" autocomplete="new-password" required></div>
        <button class="btn green wide" type="submit">提交申请</button>
      </form>
      <div class="foot">已经有账号？<a href="index.php?p=login">去登录</a></div>
    <?php endif; ?>
  </div>
</div>

<?php elseif ($p === 'admin'): ?>
<div class="admin-wrap">
  <div class="card" style="display:flex;align-items:center">
    <b style="flex:1"><?= h(SITE_NAME) ?> · 管理</b>
    <a class="btn" href="index.php?p=chat">回到聊天</a>
    <a class="btn" href="index.php?p=logout">退出</a>
  </div>

  <?php if (isset($_GET['msg']) && $_GET['msg'] !== ''): ?>
  <div class="card" style="background:#2b3a2e;color:#7bd88f"><?= h($_GET['msg']) ?></div>
  <?php endif; ?>

  <div class="card">
    <h2>创建管理员 <span>四级 · 全部权限</span></h2>
    <form method="post" action="index.php?p=admin" style="max-width:420px">
      <input type="hidden" name="act" value="create_admin">
      <div class="fld"><label>用户名（登录用）</label><input name="new_username" maxlength="16" required></div>
      <div class="fld"><label>密码</label><input name="new_password" type="password" required></div>
      <button class="btn green" type="submit">创建四级管理员</button>
    </form>
    <p style="color:#949ba4;font-size:12px;margin:10px 0 0">创建后对方直接用这个用户名密码登录，等级四级，权限和你一样。</p>
  </div>

  <div class="card">
    <h2>待审核 <span>共 <?= count($pending) ?> 条</span></h2>
    <?php if (!$pending): ?>
      <div class="empty">暂时没有新的申请</div>
    <?php else: ?>
      <table>
        <tr><th>用户名</th><th>申请时间</th><th>分配等级</th><th>操作</th></tr>
        <?php foreach ($pending as $u): ?>
        <tr>
          <td><?= h($u['username']) ?></td>
          <td><?= h($u['created_at']) ?></td>
          <td>
            <form method="post" action="index.php?p=admin" style="display:inline">
              <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
              <input type="hidden" name="act" value="approve">
              <select name="level"><option value="1">一级</option><option value="2">二级</option><option value="3">三级</option><option value="4">四级</option></select>
              <button class="btn green" type="submit" style="padding:4px 10px;font-size:12px">通过</button>
            </form>
          </td>
          <td>
            <form method="post" action="index.php?p=admin" style="display:inline">
              <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
              <input type="hidden" name="act" value="reject">
              <button class="btn bad" type="submit" style="padding:4px 10px;font-size:12px">拒绝</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>全部用户 <span>共 <?= count($allUsers) ?> 人</span></h2>
    <table>
      <tr><th>用户名</th><th>等级</th><th>积分</th><th>状态</th><th>注册时间</th><th>操作</th></tr>
      <?php foreach ($allUsers as $u): ?>
      <tr>
        <td><?= h($u['username']) ?><?= $u['is_admin'] ? ' <span class="badge">管理员</span>' : '' ?></td>
        <td>
          <?php if ((int)$u['id'] === (int)$me['id']): ?>
            <?= h(level_name($u['level'])) ?>
          <?php else: ?>
            <form method="post" action="index.php?p=admin" style="display:inline">
              <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
              <input type="hidden" name="act" value="level">
              <select name="level" onchange="this.form.submit()">
                <?php foreach (array(1,2,3,4) as $lv): ?>
                  <option value="<?= $lv ?>" <?= (int)$u['level'] === $lv ? 'selected' : '' ?>><?= h(level_name($lv)) ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          <?php endif; ?>
        </td>
        <td>
          <form method="post" action="index.php?p=admin" style="display:inline-flex;align-items:center">
            <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
            <input type="hidden" name="act" value="points">
            <input type="number" name="points" value="<?= (int)$u['points'] ?>" min="0" max="999999"
                   style="width:76px;padding:3px 6px;font-size:12px;border:1px solid #E6EDF4;border-radius:6px">
            <button class="btn" type="submit" style="padding:4px 8px;font-size:12px">存</button>
          </form>
        </td>
        <td>
          <?php
            $cls = $u['status'] === 'active' ? 'a' : ($u['status'] === 'pending' ? 'p' : 'r');
            $txt = $u['status'] === 'active' ? '正常' : ($u['status'] === 'pending' ? '待审核' : '已拒绝');
            $muted = !empty($u['mute_until']) && strtotime($u['mute_until']) > time();
            $banned = !empty($u['ban_until']) && strtotime($u['ban_until']) > time();
          ?>
          <span class="badge <?= $cls ?>"><?= $txt ?></span>
          <?php if ($muted): ?><span class="badge r" title="到 <?= h($u['mute_until']) ?>">禁言中</span><?php endif; ?>
          <?php if ($banned): ?><span class="badge r" title="到 <?= h($u['ban_until']) ?>">封禁中</span><?php endif; ?>
          <?php if (empty($u['can_movie'])): ?><span class="badge r">禁影视</span><?php endif; ?>
          <?php if (empty($u['can_music'])): ?><span class="badge r">禁音乐</span><?php endif; ?>
        </td>
        <td><?= h($u['created_at']) ?></td>
        <td style="min-width:240px">
          <?php if ((int)$u['id'] !== (int)$me['id']): ?>
            <?php if (empty($u['is_admin'])): ?>
              <?php $muted = !empty($u['mute_until']) && strtotime($u['mute_until']) > time(); ?>
              <?php if ($muted): ?>
                <form method="post" action="index.php?p=admin" style="display:inline">
                  <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="act" value="unmute">
                  <button class="btn green" type="submit" style="padding:4px 8px;font-size:12px">解除禁言</button>
                </form>
              <?php else: ?>
                <form method="post" action="index.php?p=admin" style="display:inline-flex;align-items:center;gap:4px">
                  <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="act" value="mute">
                  <input type="number" name="minutes" value="60" min="1" title="禁言时长（分钟）"
                         style="width:64px;padding:3px 5px;font-size:12px;border:1px solid #E6EDF4;border-radius:6px">
                  <button class="btn" type="submit" style="padding:4px 8px;font-size:12px">禁言</button>
                </form>
              <?php endif; ?>

              <?php $banned = !empty($u['ban_until']) && strtotime($u['ban_until']) > time(); ?>
              <?php if ($banned): ?>
                <form method="post" action="index.php?p=admin" style="display:inline">
                  <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="act" value="unban">
                  <button class="btn green" type="submit" style="padding:4px 8px;font-size:12px">解除封禁</button>
                </form>
              <?php else: ?>
                <form method="post" action="index.php?p=admin" style="display:inline-flex;align-items:center;gap:4px"
                      onsubmit="return confirm('确定封禁这个用户？')">
                  <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="act" value="ban">
                  <input type="number" name="minutes" value="1440" min="1" title="封禁时长（分钟）"
                         style="width:64px;padding:3px 5px;font-size:12px;border:1px solid #E6EDF4;border-radius:6px">
                  <button class="btn bad" type="submit" style="padding:4px 8px;font-size:12px">封禁</button>
                </form>
              <?php endif; ?>

              <form method="post" action="index.php?p=admin" style="display:inline">
                <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="act" value="toggle_movie">
                <button class="btn" type="submit" style="padding:4px 8px;font-size:12px">
                  <?= empty($u['can_movie']) ? '开影视' : '禁影视' ?>
                </button>
              </form>
              <form method="post" action="index.php?p=admin" style="display:inline">
                <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="act" value="toggle_music">
                <button class="btn" type="submit" style="padding:4px 8px;font-size:12px">
                  <?= empty($u['can_music']) ? '开音乐' : '禁音乐' ?>
                </button>
              </form>
            <?php endif; ?>
            <form method="post" action="index.php?p=admin" style="display:inline" onsubmit="return confirm('确定删除这个用户？')">
              <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
              <input type="hidden" name="act" value="delete">
              <button class="btn bad" type="submit" style="padding:4px 10px;font-size:12px">删除</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<?php else: ?>
<div class="app">
  <nav class="rail">
    <div class="rail-logo">IT</div>
    <button class="rail-btn on" id="railChat" title="聊天"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.992 16.342a2 2 0 0 1 .094 1.167l-1.065 3.29a1 1 0 0 0 1.236 1.168l3.413-.998a2 2 0 0 1 1.099.092 10 10 0 1 0-4.777-4.719" /></svg></button>
    <button class="rail-btn" id="railRank" title="积分排行榜"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14.66V17a1 1 0 0 1-1 1 2 2 0 0 0-2 2v2" />
  <path d="M14 14.66V17a1 1 0 0 0 1 1 2 2 0 0 1 2 2v2" />
  <path d="M17.916 10H19.5A2.5 2.5 0 0 0 22 7.5V5a1 1 0 0 0-1-1h-3" />
  <path d="M4 22h16" />
  <path d="M6 9a6 6 0 0 0 12 0V3a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1z" />
  <path d="M6.084 10H4.5A2.5 2.5 0 0 1 2 7.5V5a1 1 0 0 1 1-1h3" /></svg></button>
    <button class="rail-btn" id="railShop" title="积分商店"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2.05 2.05 1.099-.028a1 1 0 0 1 1.008.815l2.69 14.347A1 1 0 0 0 7.83 18H18" />
  <path d="M4.563 5h16.435a1 1 0 0 1 .981 1.204l-1.026 6.226A2 2 0 0 1 18.962 14H6.25" />
  <circle cx="18" cy="20" r="2" />
  <circle cx="8" cy="20" r="2" /></svg></button>
    <button class="rail-btn" id="railMini" title="我的小程序"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2" ry="2" />
  <path d="M12 18h.01" /></svg></button>
    <button class="rail-btn" id="railCode" title="制作码"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a1 1 0 0 1 0-20 10 9 0 0 1 10 9 5 5 0 0 1-5 5h-2.25a1.75 1.75 0 0 0-1.4 2.8l.3.4a1.75 1.75 0 0 1-1.4 2.8z" />
  <circle cx="13.5" cy="6.5" r=".5" fill="currentColor" />
  <circle cx="17.5" cy="10.5" r=".5" fill="currentColor" />
  <circle cx="6.5" cy="12.5" r=".5" fill="currentColor" />
  <circle cx="8.5" cy="7.5" r=".5" fill="currentColor" /></svg></button>
    <button class="rail-btn" id="railScan" title="读取纸面内容"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7V5a2 2 0 0 1 2-2h2" />
  <path d="M17 3h2a2 2 0 0 1 2 2v2" />
  <path d="M21 17v2a2 2 0 0 1-2 2h-2" />
  <path d="M7 21H5a2 2 0 0 1-2-2v-2" />
  <path d="M7 12h10" /></svg></button>
    <div class="rail-sp"></div>
    <button class="rail-btn" id="railTheme" title="切换主题"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401" /></svg></button>
    <div class="rail-me" id="myAvatar" title="点头像上传头像">
      <?php if (!empty($me['avatar'])): ?>
        <img src="<?= h($me['avatar']) ?>" alt="">
      <?php else: ?>
        <?= h(mb_substr($me['username'], 0, 1, 'UTF-8')) ?>
      <?php endif; ?>
    </div>
  </nav>

  <aside class="side" id="side">
    <div class="side-top">
      <div class="who">
        <b><?= h(nick($me)) ?></b>
        <span><?= h(level_name($me['level'])) ?><?= $me['is_admin'] ? ' · 管理员' : '' ?> · 🪙 <b id="myPoints" style="color:#f0b232"><?= (int)$me['points'] ?></b> 分</span>
      </div>
      <div class="side-actions">
        <?php if ($me['is_admin']): ?><a class="ibtn" href="index.php?p=admin" title="管理">⚙</a><?php endif; ?>
        <a class="ibtn" href="index.php?p=logout" title="退出">⏻</a>
      </div>
    </div>
    <div class="side-search">
      <input id="convSearch" placeholder="搜索会话…">
    </div>
    <div class="new-group" id="btnNewGroup">＋ 新建群聊</div>
    <div class="conv" id="convList"></div>
  </aside>

  <section class="main">
    <div class="chat-head">
      <button class="back-btn" id="btnBack">‹</button>
      <div class="t"><b id="chatTitle">选择频道</b><span id="chatSub"></span></div>
      <button class="cbtn hd" id="btnMsgSearch" title="搜索消息"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 21-4.34-4.34" />
  <circle cx="11" cy="11" r="8" /></svg></button>
      <button class="cbtn hd" id="btnMembers" title="群成员"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
  <path d="M16 3.128a4 4 0 0 1 0 7.744" />
  <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
  <circle cx="9" cy="7" r="4" /></svg></button>
      <button class="cbtn hd" id="btnGroupSettings" title="群设置"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915" />
  <circle cx="12" cy="12" r="3" /></svg></button>
    </div>
    <div class="pageview" id="pageview"></div>
    <div class="msgs" id="msgs">
      <div class="empty" style="text-align:center;color:#949ba4;padding:40px 0">选一个频道开始聊天</div>
    </div>
    <div class="typing" id="typingBar"></div>
    <div class="composer">
      <div class="crow">
        <button class="cbtn" id="btnMore" title="更多功能">＋</button>
        <textarea id="text" rows="1" placeholder="输入消息…"></textarea>
        <button class="cbtn mic" id="btnMic" title="按住说话">🎤</button>
        <button class="cbtn send" id="btnSend">发送</button>
      </div>
      <div class="more-panel" id="morePanel">
        <div class="more-grid">
          <button class="more-item" data-act="file"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="18" x="3" y="3" rx="2" ry="2" />
  <circle cx="9" cy="9" r="2" />
  <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" /></svg>图片文件</button>
          <button class="more-item" data-act="voice"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384" /></svg>语音通话</button>
          <button class="more-item" data-act="video"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 13 5.223 3.482a.5.5 0 0 0 .777-.416V7.87a.5.5 0 0 0-.752-.432L16 10.5" />
  <rect x="2" y="6" width="14" height="12" rx="2" /></svg>视频通话</button>
          <button class="more-item" data-act="emoji"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 10V9" />
  <path d="M7.084 14.302a5.12 5.12 0 0 0 9.833 0 .24.24 0 0 0-.235-.302H7.32a.24.24 0 0 0-.235.302" />
  <path d="M9 10V9" />
  <circle cx="12" cy="12" r="10" /></svg>表情</button>
          <button class="more-item" data-act="files"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z" /></svg>文件库</button>
          <button class="more-item" data-act="search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 21-4.34-4.34" />
  <circle cx="11" cy="11" r="8" /></svg>搜索</button>
          <button class="more-item" data-act="poll"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v16a2 2 0 0 0 2 2h16" />
  <path d="M18 17V9" />
  <path d="M13 17V5" />
  <path d="M8 17v-3" /></svg>投票</button>
          <button class="more-item" data-act="todo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10" />
  <path d="m16 9-5.5 5.5L8 12" /></svg>待办</button>
          <button class="more-item" data-act="notice"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 6a13 13 0 0 0 8.4-2.8A1 1 0 0 1 21 4v12a1 1 0 0 1-1.6.8A13 13 0 0 0 11 14H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z" />
  <path d="M6 14a12 12 0 0 0 2.4 7.2 2 2 0 0 0 3.2-2.4A8 8 0 0 1 10 14" />
  <path d="M8 6v8" /></svg>群公告</button>
          <button class="more-item" data-act="packet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v14" />
  <path d="M20 11v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8" />
  <path d="M7.5 7a1 1 0 0 1 0-5A4.8 8 0 0 1 12 7a4.8 8 0 0 1 4.5-5 1 1 0 0 1 0 5" />
  <rect x="3" y="7" width="18" height="4" rx="1" /></svg>积分红包</button>
          <button class="more-item" data-act="mini"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2" ry="2" />
  <path d="M12 18h.01" /></svg>小程序</button>
          <button class="more-item" data-act="movie"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="18" x="3" y="3" rx="2" />
  <path d="M7 3v18" />
  <path d="M3 7.5h4" />
  <path d="M3 12h18" />
  <path d="M3 16.5h4" />
  <path d="M17 3v18" />
  <path d="M17 7.5h4" />
  <path d="M17 16.5h4" /></svg>发电影</button>
          <button class="more-item" data-act="music">发音乐</button>
          <button class="more-item" data-act="theme"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401" /></svg>主题</button>
        </div>
      </div>
    </div>
  </section>
</div>

<div class="mask" id="mask"></div>
<div class="sheet" id="sheet">
  <h3>新建群聊</h3>
  <div class="fld"><label>群名称</label><input id="gName" placeholder="例如：数学教研组" maxlength="24"></div>
  <div class="fld"><label>谁能看到这个群</label>
    <select id="gLevel">
      <option value="1">一级群 · 一级及以上可见</option>
      <?php if ((int)$me['level'] >= 2 || !empty($me['is_admin'])): ?>
      <option value="2">二级群 · 二级及以上可见</option>
      <?php endif; ?>
      <?php if ((int)$me['level'] >= 3 || !empty($me['is_admin'])): ?>
      <option value="3">三级群 · 三级及以上可见</option>
      <?php endif; ?>
      <?php if ((int)$me['level'] >= 4 || !empty($me['is_admin'])): ?>
      <option value="4">四级群 · 仅四级可见</option>
      <?php endif; ?>
    </select>
  </div>
  <div class="fld">
    <label style="display:flex;align-items:flex-start;gap:9px;cursor:pointer;line-height:1.5">
      <input type="checkbox" id="gSecret" style="margin-top:3px;width:16px;height:16px;accent-color:var(--brand);flex:none">
      <span style="font-size:13px;color:var(--ink2)">私密群 · 只有群成员能看到消息、能发言<br>
        <span style="font-size:12px;color:var(--ink3)">别人在群列表里看不到它，由群里的人自己把人拉进来</span></span>
    </label>
  </div>
  <div class="row">
    <button class="btn" id="sheetCancel">取消</button>
    <button class="btn green" id="sheetOk">创建</button>
  </div>
</div>
<input type="file" id="filePick" hidden>
<input type="file" id="avatarPick" accept="image/*" hidden>
<input type="file" id="groupAvatarPick" accept="image/*" hidden>
<input type="file" id="htmlPick" accept=".html,.htm,text/html" hidden>

<div class="mask" id="mask2"></div>
<div class="sheet" id="sheet2">
  <h3 id="sheet2Title">积分排行榜</h3>
  <div id="sheet2Body"></div>
  <div class="row"><button class="btn" id="sheet2Close">关闭</button></div>
</div>



<script>
(function(){
  var ME = { id: <?= (int)$me['id'] ?>, name: <?= json_encode($me['username'], JSON_UNESCAPED_UNICODE) ?>, level: <?= (int)$me['level'] ?> };
  var curGid = <?= (int)$firstGid ?>;
  var seen = {};
  var lastId = 0;
  var groups = [];

  var $ = function(id){ return document.getElementById(id); };
  var convList = $('convList'), msgs = $('msgs'), text = $('text'), filePick = $('filePick');

  function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function lvName(l){ return l==1?'一级':l==2?'二级':l==3?'三级':'Lv.'+l; }
  function hhmm(t){
    if (!t) return '';
    var s = String(t);
    var m = s.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    var d;
    if (m) {
      d = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]);
    } else {
      d = new Date(s);
      if (isNaN(d.getTime())) return s.slice(0, 16);
    }
    if (isNaN(d.getTime())) return s.slice(0, 16);
    var p = function(n){ return n < 10 ? '0' + n : n; };
    var now = new Date();
    var hm = p(d.getHours()) + ':' + p(d.getMinutes());
    if (d.toDateString() === now.toDateString()) return hm;
    var y = new Date(now.getTime() - 86400000);
    if (d.toDateString() === y.toDateString()) return '昨天 ' + hm;
    var md = p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + hm;
    if (d.getFullYear() !== now.getFullYear()) md = d.getFullYear() + '-' + md;
    return md;
  }
  function size(b){
    if (!b) return '';
    if (b < 1024) return b+' B';
    if (b < 1048576) return (b/1024).toFixed(1)+' KB';
    return (b/1048576).toFixed(1)+' MB';
  }

  function loadGroups(cb){
    fetch('api.php?act=groups').then(function(r){ return r.json(); }).then(function(d){
      if (!d.ok) return;
      groups = d.items || [];
      renderGroups();
      if (!curGid && groups.length) curGid = groups[0].id;
      if (cb) cb();
    }).catch(function(){});
  }

  function renderGroups(){
    /* 被邀请进新群：切群或重新打开时提示一次 */
    try {
      var prev = localStorage.getItem('itcs_known_groups');
      var curIds = groups.map(function(g){ return String(g.id); });
      if (prev) {
        var prevArr = prev.split(',');
        var added = groups.filter(function(g){ return prevArr.indexOf(String(g.id)) < 0; });
        if (added.length) {
          var nm = added.map(function(g){ return g.name; }).slice(0, 2).join('、');
          setTimeout(function(){ toast('你被邀请加入了「' + nm + '」'); }, 500);
        }
      }
      localStorage.setItem('itcs_known_groups', curIds.join(','));
    } catch(e){}
    convList.innerHTML = '';
    if (!groups.length) {
      convList.innerHTML = '<div style="padding:20px 14px;color:#8a8a8a;font-size:13px">还没有频道，点上面新建一个</div>';
      return;
    }
    groups.forEach(function(g){
      var d = document.createElement('div');
      d.className = 'conv-item' + (g.id == curGid ? ' on' : '');
      var preview = g.last_body || (g.last_kind === 'image' ? '[图片]' : (g.last_kind === 'file' ? '[文件]' : '还没有消息'));
      d.innerHTML =
        '<div class="av">' + esc(String(g.name).slice(0,1)) + '</div>' +
        '<div class="info"><b>' + esc(g.name) + '</b><span>' + esc(preview) + '</span></div>' +
        '<span class="lv">' + lvName(g.level) + '</span>';
      var lpTimer = null, lpFired = false;
      d.addEventListener('pointerdown', function () {
        lpFired = false;
        lpTimer = setTimeout(function () { lpFired = true; showConvMenu(g); }, 600);
      });
      d.addEventListener('pointerup', function () { if (lpTimer) clearTimeout(lpTimer); });
      d.addEventListener('pointerleave', function () { if (lpTimer) clearTimeout(lpTimer); });
      d.addEventListener('pointermove', function () { if (lpTimer) clearTimeout(lpTimer); });
      d.addEventListener('contextmenu', function (e) { e.preventDefault(); showConvMenu(g); });
      d.onclick = function(){
        if (lpFired) { lpFired = false; return; }
        curGid = g.id;
        renderGroups();
        openChat();
      };
      convList.appendChild(d);
    });
  }

  function openChat(){
    closePage();
    $('chatTitle').style.cursor = 'pointer';
    var g = groups.filter(function(x){ return x.id == curGid; })[0];
    $('chatTitle').textContent = g ? g.name : '选择频道';
    $('chatSub').textContent = g && g.members ? (g.members + ' 人') : '';
    if (window.innerWidth <= 760) document.body.classList.add('chat-open');
    msgs.innerHTML = '';
    seen = {};
    lastId = 0;
    loadMsgs(true);
  }

  function showConvMenu(g) {
    var html = '<div class="pv-card" style="max-width:420px">' +
      '<h3>' + esc(g.name) + '</h3>' +
      '<p>' + lvName(g.level) + ' · ' + (g.kind === 'private' ? '私聊' : '群聊') + '</p>' +
      '<button class="btn" id="convDel" style="width:100%;padding:11px;margin-top:10px;background:#ed4245;color:#fff">删除会话</button>' +
      '<button class="btn" id="convCancel" style="width:100%;padding:11px;margin-top:8px">取消</button>' +
      '</div>';
    openPage('会话操作', '', html);
    $('convCancel').onclick = closePage;
    $('convDel').onclick = function () {
      var tip = g.kind === 'private' ? '只从你的列表里移除。' : '如果是你建的群，群里所有人都会失去这个群。';
      if (!confirm('确定删除「' + g.name + '」吗？' + tip)) return;
      fetch('api.php?act=delete_group', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ gid: g.id })
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) { alert(d.msg || '删除失败'); return; }
        toast(d.deleted ? '会话已删除' : '已退出会话');
        closePage();
        if (curGid == g.id) { curGid = null; msgs.innerHTML = ''; }
        loadGroups();
      }).catch(function () { alert('删除失败'); });
    };
  }

  /* ===== 制作码 / 读取纸面内容 ===== */
  function drawCodeCanvas(text, size, qrObj) {
    var qr = qrObj || qrcode(0, 'M');
    if (!qrObj) {
      qr.addData(text);
      qr.make();
    }
    var n = qr.getModuleCount();
    var pad = 34;
    var cell = Math.floor((size - pad * 2) / n);
    var w = cell * n;
    var cv = document.createElement('canvas');
    cv.width = size; cv.height = size;
    var ctx = cv.getContext('2d');
    var g = ctx.createLinearGradient(0, 0, size, size);
    g.addColorStop(0, '#f2f9fe'); g.addColorStop(1, '#e4f1fb');
    ctx.fillStyle = g; ctx.fillRect(0, 0, size, size);
    ctx.strokeStyle = '#2FA8E0'; ctx.lineWidth = 3;
    ctx.strokeRect(10, 10, size - 20, size - 20);
    ctx.strokeStyle = 'rgba(47,168,224,.35)'; ctx.lineWidth = 1;
    ctx.strokeRect(16, 16, size - 32, size - 32);
    var ox = (size - w) / 2, oy = (size - w) / 2;
    for (var r = 0; r < n; r++) {
      for (var c = 0; c < n; c++) {
        if (!qr.isDark(r, c)) continue;
        ctx.beginPath();
        ctx.arc(ox + c * cell + cell / 2, oy + r * cell + cell / 2, cell * 0.44, 0, Math.PI * 2);
        ctx.fillStyle = ((r * 7 + c * 3) % 9 === 0) ? '#2196c9' : '#17324a';
        ctx.fill();
      }
    }
    // 中心小图标（3 格大小，不遮挡太多数据）
    var cs = cell * 3.2;
    ctx.beginPath();
    ctx.arc(size / 2, size / 2, cs / 2, 0, Math.PI * 2);
    ctx.fillStyle = '#fff'; ctx.fill();
    ctx.strokeStyle = '#2FA8E0'; ctx.lineWidth = 2; ctx.stroke();
    ctx.font = Math.round(cs * 0.52) + 'px sans-serif';
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText('🐋', size / 2, size / 2 + 1);
    return cv;
  }

  function openCodeMaker() {
    var html = '<div class="pv-card" style="max-width:640px">' +
      '<h3>制作码</h3>' +
      '<p>输入一个网址，或者上传一张图片，会生成一个专属图案码，可以保存打印。</p>' +
      '<label style="font-size:13px;color:var(--ink2)">网址</label>' +
      '<input id="codeUrl" class="pv-input" placeholder="https://...">' +
      '<div style="margin:12px 0"><button class="btn" id="codeImgBtn">上传图片</button>' +
      '<span style="font-size:12px;color:var(--ink2);margin-left:10px">图片保留 1 天</span></div>' +
      '<div id="codePreview" style="text-align:center;margin-top:6px"></div>' +
      '<button class="btn green" id="codeSave" style="width:100%;margin-top:14px;display:none">保存图片</button>' +
      '</div>';
    openPage('制作码', '生成可打印的图案码', html);

    function render(text) {
      var cv = drawCodeCanvas(text, 420);
      var box = $('codePreview');
      box.innerHTML = '';
      box.appendChild(cv);
      $('codeSave').style.display = 'block';
    }

    $('codeUrl').oninput = function () {
      var v = this.value.trim();
      if (!v) { $('codePreview').innerHTML = ''; $('codeSave').style.display = 'none'; return; }
      render(v);
    };
    function uploadImg(f) {
      var fd = new FormData();
      fd.append('file', f);
      fd.append('group', curGid || 1);
      fd.append('keep', 1440);
      fetch('api.php?act=upload', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.ok) { alert(d.msg || '上传失败'); return; }
          render(d.url || d.path || '');
          toast('大图已上传服务器（保留 1 天）');
        }).catch(function () { alert('上传失败'); });
    }
    $('codeImgBtn').onclick = function () {
      var inp = document.createElement('input');
      inp.type = 'file'; inp.accept = 'image/*';
      inp.onchange = function () {
        var f = inp.files[0];
        if (!f) return;
        var reader = new FileReader();
        reader.onload = function () {
          var dataUrl = String(reader.result || '');
          // 3KB 以内：直接嵌进码里，不走服务器
          if (f.size <= 3072) {
            var qr = null;
            try {
              qr = qrcode(0, 'L');
              qr.addData('IMG:' + dataUrl);
              qr.make();
            } catch (e) { qr = null; }
            if (qr) {
              var box = $('codePreview');
              box.innerHTML = '';
              box.appendChild(drawCodeCanvas('', 420, qr));
              $('codeSave').style.display = 'block';
              toast('小图已直接嵌进码里，不上传服务器');
              return;
            }
          }
          uploadImg(f);
        };
        reader.readAsDataURL(f);
      };
      inp.click();
    };
    $('codeSave').onclick = function () {
      var cv = $('codePreview').querySelector('canvas');
      if (!cv) return;
      var a = document.createElement('a');
      a.download = 'code-' + Date.now() + '.png';
      a.href = cv.toDataURL('image/png');
      a.click();
    };
  }

  function openMediaViewer(url, type) {
    var html = type === 'image'
      ? '<div style="text-align:center"><img src="' + esc(url) + '" style="max-width:100%;max-height:70vh;border-radius:12px"></div>'
      : '<div style="text-align:center"><video src="' + esc(url) + '" controls style="max-width:100%;max-height:70vh;border-radius:12px"></video></div>';
    openPage(type === 'image' ? '图片查看' : '视频查看', '', html);
  }

  function openScanned(url) {
    if (/^IMG:data:image\//.test(url)) {
      openMediaViewer(url.slice(4), 'image');
      return;
    }
    if (/^https?:\/\//.test(url)) {
      if (/\.(jpg|jpeg|png|gif|webp)(\?|$)/i.test(url)) { openMediaViewer(url, 'image'); return; }
      if (/\.(mp4|webm|mov)(\?|$)/i.test(url)) { openMediaViewer(url, 'video'); return; }
      window.open(url, '_blank');
      return;
    }
    alert('识别到内容：' + url);
  }

  function openScanner() {
    var html = '<div class="pv-card" style="max-width:640px;text-align:center">' +
      '<h3>读取纸面内容</h3>' +
      '<p>上传一张图案码的照片，自动识别里面的内容</p>' +
      '<button class="btn green" id="scanPick" style="padding:12px 32px">选择图片</button>' +
      '<div id="scanTip" style="margin-top:14px;font-size:13px;color:var(--ink2)"></div>' +
      '</div>';
    openPage('读取纸面内容', '', html);
    $('scanPick').onclick = function () {
      var inp = document.createElement('input');
      inp.type = 'file';
      inp.accept = 'image/*';
      inp.onchange = function () {
        var f = inp.files[0];
        if (!f) return;
        var url = URL.createObjectURL(f);
        var img = new Image();
        img.onload = function () {
          var cv = document.createElement('canvas');
          cv.width = img.width;
          cv.height = img.height;
          var ctx = cv.getContext('2d');
          ctx.drawImage(img, 0, 0);
          var data = ctx.getImageData(0, 0, cv.width, cv.height);
          var code = jsQR(data.data, data.width, data.height);
          URL.revokeObjectURL(url);
          if (code && code.data) {
            $('scanTip').textContent = '识别成功';
            openScanned(code.data);
          } else {
            $('scanTip').textContent = '没识别到图案码，换一张清楚点的';
          }
        };
        img.onerror = function () {
          URL.revokeObjectURL(url);
          $('scanTip').textContent = '图片打不开，换一张';
        };
        img.src = url;
      };
      inp.click();
    };
  }

  function openGroupInfo(gid) {
    fetch('api.php?act=group_info&gid=' + gid).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) { alert(d.msg || '加载失败'); return; }
      var g = d.group;
      var av = g.avatar ? '<img src="' + g.avatar + '">' : esc(String(g.name).slice(0, 1));
      var html = '<div class="pv-card" style="max-width:640px">' +
        '<div style="display:flex;align-items:center;gap:16px">' +
        '<div class="group-av">' + av + '</div>' +
        '<div style="flex:1"><h3 style="margin:0">' + esc(g.name) + '</h3>' +
        '<p style="margin:4px 0 0">' + lvName(g.level) + ' · ' + d.members.length + ' 人</p></div></div>' +
        (g.intro ? '<p style="margin:12px 0 0">' + esc(g.intro) + '</p>' : '') +
        '</div>' +
        '<div class="pv-card" style="max-width:640px"><h3>成员</h3><div class="member-list">' +
        d.members.map(function (m) {
          var a = m.avatar ? '<img src="' + m.avatar + '">' : esc(String(m.name).slice(0, 1));
          return '<div class="member-row" data-uid="' + m.id + '"><div class="member-av">' + a + '</div>' +
            '<span>' + esc(m.name) + '</span><i>' + lvName(m.level) + '</i></div>';
        }).join('') + '</div></div>';
      if (g.can_edit) {
        html += '<div class="pv-card" style="max-width:640px"><h3>私密群</h3>' +
          '<label style="display:flex;align-items:flex-start;gap:9px;cursor:pointer;line-height:1.5">' +
          '<input type="checkbox" id="gSecretIn" ' + (g.secret ? 'checked' : '') + ' style="margin-top:3px;width:16px;height:16px;accent-color:var(--brand);flex:none">' +
          '<span style="font-size:13px;color:var(--ink2)">只有群成员能看到消息、能发言<br>' +
          '<span style="font-size:12px;color:var(--ink3)">打开后，不在群里的人在群列表里看不到这个群，也进不来</span></span></label>' +
          '<button class="btn" id="gInviteBtn" style="width:100%;padding:11px;margin-top:12px">邀请成员入群</button></div>' +
          '<div class="pv-card" style="max-width:640px"><h3>改群信息</h3>' +
          '<label style="font-size:13px;color:var(--ink2)">群名（10 积分）</label>' +
          '<input id="gNameIn" class="pv-input" value="' + esc(g.name) + '">' +
          '<label style="font-size:13px;color:var(--ink2)">群简介（5 积分）</label>' +
          '<input id="gIntroIn" class="pv-input" value="' + esc(g.intro) + '">' +
          '<button class="btn green" id="gSave" style="width:100%;padding:11px">保存</button></div>';
      }
      openPage('群信息', esc(g.name), html);
      if (g.can_edit) {
        var gav = document.querySelector('#pageview .group-av');
        if (gav) {
          gav.style.cursor = 'pointer';
          gav.title = '点击换群头像（20 积分）';
          gav.onclick = function () { $('groupAvatarPick').click(); };
        }
      }
      Array.prototype.forEach.call(document.querySelectorAll('.member-row'), function (el) {
        el.onclick = function () { openUserInfo(el.getAttribute('data-uid')); };
      });
      if (g.can_edit && $('gSecretIn')) {
        $('gSecretIn').onchange = function () {
          var on = this.checked ? 1 : 0;
          fetch('api.php?act=group_secret', { method:'POST', headers:{'Content-Type':'application/json'},
            body: JSON.stringify({ group: gid, secret: on }) })
            .then(function(r){ return r.json(); })
            .then(function(d){
              if (!d.ok) { alert(d.msg || '改不了'); return; }
              toast(on ? '已设为私密群，只有成员能看到' : '已改成公开群');
              loadGroups();
            }).catch(function(){ alert('改不了'); });
        };
      }
      if (g.can_edit && $('gInviteBtn')) {
        $('gInviteBtn').onclick = function () {
          fetch('api.php?act=user_list&group=' + gid).then(function(r){ return r.json(); }).then(function(d){
            if (!d.ok) { alert(d.msg || '加载失败'); return; }
            if (!d.items.length) { alert('还没有别的用户可以拉'); return; }
            var rows = d.items.map(function(u){
              var av = u.avatar ? '<img src="' + u.avatar + '">' : esc(String(u.name).slice(0,1));
              return '<label class="member-row" style="cursor:pointer">' +
                '<input type="checkbox" class="invChk" value="' + u.id + '" ' + (u.in_group ? 'disabled' : '') +
                ' style="width:17px;height:17px;accent-color:var(--brand);flex:none;margin-right:2px">' +
                '<div class="member-av">' + av + '</div>' +
                '<span>' + esc(u.name) + '</span>' +
                '<i>' + (u.in_group ? '已在群里' : lvName(u.level)) + '</i></label>';
            }).join('');
            openSheet2('添加新成员',
              '<p style="margin:0 0 10px;font-size:13px;color:var(--ink3)">勾选要拉进这个群的人，可以多选</p>' +
              '<div class="member-list" style="max-height:52vh;overflow:auto">' + rows + '</div>' +
              '<div class="row" style="margin-top:14px"><button class="btn" id="invCancel">取消</button>' +
              '<button class="btn green" id="invOk">确定</button></div>');
            $('invCancel').onclick = closeSheet2;
            $('invOk').onclick = function () {
              var ids = Array.prototype.slice.call(document.querySelectorAll('.invChk:checked')).map(function(el){ return el.value; });
              if (!ids.length) { alert('先勾选要拉的人'); return; }
              var btn = $('invOk'); btn.disabled = true; btn.textContent = '正在拉…';
              var done = 0, fail = 0;
              ids.forEach(function(id){
                fetch('api.php?act=group_invite', { method:'POST', headers:{'Content-Type':'application/json'},
                  body: JSON.stringify({ group: gid, uid: parseInt(id, 10) }) })
                  .then(function(r){ return r.json(); })
                  .then(function(d){ if (d.ok) done++; else fail++; })
                  .catch(function(){ fail++; })
                  .then(function(){
                    if (done + fail < ids.length) return;
                    closeSheet2();
                    toast('拉进来 ' + done + ' 人' + (fail ? ('，' + fail + ' 个没成功') : ''));
                    openGroupInfo(gid);
                  });
              });
            };
          }).catch(function(){ alert('加载失败'); });
        };
      }
      if (g.can_edit && $('gSave')) {
        $('gSave').onclick = function () {
          fetch('api.php?act=group_update', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ gid: gid, name: $('gNameIn').value.trim(), intro: $('gIntroIn').value.trim() })
          }).then(function (r) { return r.json(); }).then(function (r2) {
            if (!r2.ok) { alert(r2.msg || '保存失败'); return; }
            $('myPoints').textContent = r2.points;
            toast('改好了，扣了 ' + r2.cost + ' 分');
            loadGroups();
            openGroupInfo(gid);
          }).catch(function () { alert('保存失败'); });
        };
      }
    }).catch(function () { alert('加载失败'); });
  }

  function openUserInfo(uid) {
    fetch('api.php?act=user_info&uid=' + uid).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) { alert(d.msg || '加载失败'); return; }
      var u = d.user;
      var av = u.avatar ? '<img src="' + u.avatar + '">' : esc(String(u.name).slice(0, 1));
      var html = '<div class="pv-card" style="max-width:520px;text-align:center">' +
        '<div class="user-av">' + av + '</div>' +
        '<h3 style="margin:10px 0 4px">' + esc(u.name) + '</h3>' +
        '<p style="margin:0">' + lvName(u.level) + ' · ' + u.points + ' 分 · ' + esc(u.joined) + ' 加入</p>' +
        (u.bio ? '<p style="margin-top:10px">' + esc(u.bio) + '</p>'
               : '<p style="margin-top:10px;color:var(--ink2)">这个人很懒，没写简介</p>') +
        '</div>';
      if (!u.is_me && curGid) {
        html += '<div style="max-width:520px;text-align:center;margin-top:12px">' +
          '<button class="btn green" id="pokeBtn" style="padding:10px 30px">👉 拍一拍</button></div>';
      }
      if (u.is_me) {
        html += '<div class="pv-card" style="max-width:520px">' +
          '<label style="font-size:13px;color:var(--ink2)">我的简介</label>' +
          '<input id="myBioIn" class="pv-input" value="' + esc(u.bio) + '" placeholder="写点什么…">' +
          '<button class="btn green" id="myBioSave" style="width:100%;padding:10px">保存简介</button></div>';
      }
      openPage('个人信息', '', html);
      if ($('pokeBtn')) {
        $('pokeBtn').onclick = function () {
          fetch('api.php?act=poke', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ group: curGid, uid: uid })
          }).then(function (r) { return r.json(); }).then(function (r2) {
            if (!r2.ok) { alert(r2.msg || '拍失败'); return; }
            toast('拍了一下 ' + u.name);
            closePage();
            loadMsgs(false);
            // 拍的是大肥鱼 → 让它按上下文决定反应
            fetch('api.php?act=ai_reply', {
              method: 'POST', headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ group: curGid })
            }).then(function (r) { return r.json(); }).then(function (r3) {
              if (r3.ok) loadMsgs(false);
            }).catch(function () {});
          }).catch(function () { alert('拍失败'); });
        };
      }
      if ($('myBioSave')) {
        $('myBioSave').onclick = function () {
          fetch('api.php?act=user_bio', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ bio: $('myBioIn').value })
          }).then(function (r) { return r.json(); }).then(function (r2) {
            if (!r2.ok) { alert(r2.msg || '保存失败'); return; }
            toast('简介已保存');
          }).catch(function () { alert('保存失败'); });
        };
      }
    }).catch(function () { alert('加载失败'); });
  }

  function renderPoll(m, bub, mine) {
    var lines = String(m.body || '').split('\n');
    var q = (lines[0] || '').replace('📊 投票：', '');
    var opts = [];
    lines.slice(1).forEach(function (l) {
      var mm = l.match(/^(\d+)\.\s*(.*)$/);
      if (mm) opts.push(mm[2].trim());
    });
    var title = document.createElement('div');
    title.className = 'poll-title';
    title.textContent = '📊 ' + q + (mine ? '（点我看结果）' : '');
    if (mine) title.onclick = function () { showVoteResult(m.id, q, opts); };
    bub.appendChild(title);
    opts.forEach(function (o, i) {
      var btn = document.createElement('button');
      btn.className = 'vote-opt';
      btn.textContent = (i + 1) + '. ' + o;
      btn.onclick = function () {
        fetch('api.php?act=vote', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ mid: m.id, opt: i + 1 })
        }).then(function (r) { return r.json(); }).then(function (d) {
          if (!d.ok) { alert(d.msg || '投票失败'); return; }
          Array.prototype.forEach.call(bub.querySelectorAll('.vote-opt'), function (b) { b.classList.remove('picked'); b.disabled = true; });
          btn.classList.add('picked');
          toast('投票成功：' + o);
        }).catch(function () { alert('投票失败'); });
      };
      bub.appendChild(btn);
    });
    // 恢复自己投过的选项（一人一票，别人不受影响）
    fetch('api.php?act=vote_result&mid=' + m.id).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok || !d.me_opt) return;
      var bs = bub.querySelectorAll('.vote-opt');
      Array.prototype.forEach.call(bs, function (b) { b.disabled = true; });
      if (bs[d.me_opt - 1]) bs[d.me_opt - 1].classList.add('picked');
    }).catch(function () {});
  }

  function showVoteResult(mid, q, opts) {
    fetch('api.php?act=vote_result&mid=' + mid).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) { alert(d.msg || '加载失败'); return; }
      var counts = {};
      opts.forEach(function (o, i) { counts[i + 1] = []; });
      d.items.forEach(function (it) { if (counts[it.opt]) counts[it.opt].push(it.user); });
      var html = '<div class="poll-result-q">📊 ' + esc(q) + '</div>';
      opts.forEach(function (o, i) {
        var arr = counts[i + 1] || [];
        html += '<div class="poll-result-row"><b>' + (i + 1) + '. ' + esc(o) + '</b>' +
          '<span class="cnt">' + arr.length + ' 票</span>' +
          (arr.length ? '<div class="voters">' + arr.map(esc).join('、') + '</div>' : '') + '</div>';
      });
      openPage('投票结果', '共 ' + d.items.length + ' 人投票', html);
    }).catch(function () { alert('加载失败'); });
  }

  /* ===== 音乐卡片：就地播放/暂停，不跳页 ===== */
  /* ===== 影视卡片：封面 + 「和我一起来看《XX》吧」，点开进播放页 ===== */
  function renderMovieCard(body, parent) {
    var inner = String(body).replace(/^\[movie\]/, '').replace(/\[\/movie\]$/, '');
    var p = inner.split('|');
    var id = decodeURIComponent(p[0] || '');
    var nm = decodeURIComponent(p[1] || '');
    var pic = decodeURIComponent(p[2] || '');

    var a = document.createElement('a');
    a.className = 'vcard';
    a.href = '/play.php?id=' + encodeURIComponent(id) + '&ep=1&name=' + encodeURIComponent(nm);
    a.target = '_blank';
    a.rel = 'noopener';

    var poster = document.createElement('div');
    poster.className = 'vposter';
    if (pic) {
      var img = document.createElement('img');
      img.loading = 'lazy';
      img.src = pic;
      img.onerror = function () { this.style.visibility = 'hidden'; };
      poster.appendChild(img);
    }
    var shade = document.createElement('div');
    shade.className = 'vshade';
    poster.appendChild(shade);
    var pb = document.createElement('div');
    pb.className = 'vplay';
    pb.textContent = '▶';
    poster.appendChild(pb);

    var bodyEl = document.createElement('div');
    bodyEl.className = 'vbody';
    var tip = document.createElement('div');
    tip.className = 'vtip';
    tip.textContent = '和我一起来看';
    var nmEl = document.createElement('div');
    nmEl.className = 'vname';
    nmEl.textContent = '《' + (nm || '这部片') + '》吧';
    bodyEl.appendChild(tip);
    bodyEl.appendChild(nmEl);

    a.appendChild(poster);
    a.appendChild(bodyEl);
    parent.appendChild(a);
  }

  function renderMusicCard(body, parent) {
    var inner = String(body).replace(/^\[music\]/, '').replace(/\[\/music\]$/, '');
    var p = inner.split('|');
    var src = p[0] || '163';
    var a = decodeURIComponent(p[1] || '');
    var b = p[2] || '';
    var nm = decodeURIComponent(p[3] || '');
    var sg = decodeURIComponent(p[4] || '');
    var pic = decodeURIComponent(p[5] || '');

    var card = document.createElement('div');
    card.className = 'mcard';

    var cov = document.createElement('img');
    cov.className = 'mcov';
    cov.loading = 'lazy';
    cov.src = pic || '';
    cov.onerror = function () { this.style.visibility = 'hidden'; };

    var main = document.createElement('div');
    main.className = 'mmain';
    var n1 = document.createElement('div');
    n1.className = 'mnm';
    n1.textContent = nm || '未知歌曲';
    var n2 = document.createElement('div');
    n2.className = 'msg2';
    n2.textContent = sg || '未知歌手';
    main.appendChild(n1); main.appendChild(n2);

    var btn = document.createElement('button');
    btn.className = 'mplay';
    btn.textContent = '▶';

    var bar = document.createElement('div');
    bar.className = 'mbar';

    var au = document.createElement('audio');
    au.preload = 'none';

    var lrcBox = document.createElement('div');
    lrcBox.className = 'mlrc';

    card.appendChild(cov); card.appendChild(main); card.appendChild(btn);
    card.appendChild(lrcBox);
    card.appendChild(bar); card.appendChild(au);
    parent.appendChild(card);

    /* ---------- 卡片内歌词（每首歌只取一次，缓存在本地） ---------- */
    var lrcLines = [], lrcAt = -1, lrcLoading = false;
    function parseLrc(txt) {
      var out = [], ls = String(txt || '').split('\n');
      for (var i = 0; i < ls.length; i++) {
        var m = ls[i].match(/^\[(\d+):(\d+(?:\.\d+)?)\](.*)$/);
        if (m) {
          var t = parseInt(m[1], 10) * 60 + parseFloat(m[2]);
          var tx = m[3].replace(/^\s+|\s+$/g, '');
          if (tx) out.push({ t: t, s: tx });
        }
      }
      return out;
    }
    function paintLrc(k) {
      var ns = lrcBox.querySelectorAll('.ml');
      for (var i = 0; i < ns.length; i++) {
        ns[i].className = (i === k) ? 'ml on' : 'ml';
      }
      if (k >= 0 && ns[k]) {
        var top = ns[k].offsetTop - lrcBox.clientHeight / 2 + ns[k].offsetHeight / 2;
        if (top < 0) top = 0;
        var maxTop = lrcBox.scrollHeight - lrcBox.clientHeight;
        if (top > maxTop) top = maxTop;
        lrcBox.scrollTop = top;
      }
    }
    function renderLrc(lines) {
      lrcLines = lines; lrcAt = -1;
      if (!lines.length) { lrcBox.innerHTML = '<div class="mlempty">暂无歌词</div>'; return; }
      var h = '';
      for (var i = 0; i < lines.length; i++) {
        h += '<div class="ml">' + esc(lines[i].s) + '</div>';
      }
      lrcBox.innerHTML = h;
      paintLrc(-1);
    }
    function loadLrc() {
      if (lrcLoading || lrcLines.length) return;
      if (!nm) { renderLrc([]); return; }
      var ck = 'lrc_' + src + '_' + nm + '|' + sg;
      try {
        var raw = localStorage.getItem(ck);
        if (raw) {
          var c = JSON.parse(raw);
          if (c && c.ts && (Date.now() - c.ts) < 604800000 && c.lrc !== undefined) {
            renderLrc(parseLrc(c.lrc));
            return;
          }
        }
      } catch (e) {}
      lrcLoading = true;
      lrcBox.innerHTML = '<div class="mlempty">歌词加载中…</div>';
      fetch('music.php?act=lyric&src=' + encodeURIComponent(src) + '&kw=' + encodeURIComponent(nm))
        .then(function (r) { return r.json(); })
        .then(function (d) {
          lrcLoading = false;
          var lrc = (d && d.code === 0) ? (d.lrc || '') : '';
          renderLrc(parseLrc(lrc));
          try { localStorage.setItem(ck, JSON.stringify({ ts: Date.now(), lrc: lrc })); } catch (e) {}
        }).catch(function () { lrcLoading = false; renderLrc([]); });
    }
    function tickLrc() {
      if (!lrcLines.length) return;
      var ct = au.currentTime || 0, k = -1;
      for (var i = 0; i < lrcLines.length; i++) { if (lrcLines[i].t <= ct) k = i; else break; }
      if (k === lrcAt) return;
      lrcAt = k;
      paintLrc(k);
    }

    var loaded = false, loading = false;
    function getUrl(cb) {
      if (loaded && au.src) { cb(au.src); return; }
      if (loading) return;
      loading = true;
      btn.textContent = '…';
      var qs = 'act=stream&src=' + encodeURIComponent(src);
      if (src === 'kuwo') qs += '&kw=' + encodeURIComponent(a) + '&n=' + (parseInt(b, 10) || 1);
      else qs += '&id=' + encodeURIComponent(a) + '&nm=' + encodeURIComponent(nm);
      fetch('music.php?' + qs)
        .then(function (r) { return r.json(); })
        .then(function (d) {
          loading = false;
          if (d && d.code === 0 && d.url) {
            loaded = true;
            au.src = d.url;
            cb(d.url);
          } else {
            btn.textContent = '▶';
            n2.textContent = '这首歌暂时打不开';
          }
        }).catch(function () {
          loading = false;
          btn.textContent = '▶';
          n2.textContent = '取播放地址失败';
        });
    }

    function markPlaying() {
      card.className = 'mcard playing';
      btn.textContent = '❚❚';
      lrcBox.className = 'mlrc show';
      loadLrc();
    }
    function markPaused() {
      card.className = 'mcard';
      btn.textContent = '▶';
    }
    function safePlay() {
      var pr = au.play();
      if (pr && pr.then) {
        pr.then(markPlaying).catch(function (err) {
          /* 浏览器还要求再点一次：给个明确提示，别静默失败 */
          markPaused();
          if (err && err.name === 'NotAllowedError') { n2.textContent = '再点一下播放'; }
        });
      } else {
        markPlaying();
      }
    }

    btn.onclick = function (e) {
      e.stopPropagation();
      if (!au.paused) {
        au.pause();
        markPaused();
        return;
      }
      /* 关键：在用户点击的同步阶段先解锁这个播放器，
         等异步取回地址后 play() 才不会被自动播放策略拦下 */
      try { var p0 = au.play(); if (p0 && p0.catch) p0.catch(function () {}); } catch (err) {}
      if (loaded && au.src) { safePlay(); return; }
      getUrl(function () { safePlay(); });
    };
    /* 长按卡片：跳到这首歌的播放页（分享页） */
    var lpTimer = null, lpFired = false, startX = 0, startY = 0;
    var shareUrl = '/music.php?src=' + encodeURIComponent(src)
      + '&nm=' + encodeURIComponent(nm) + '&sg=' + encodeURIComponent(sg) + '&pc=' + encodeURIComponent(pic);
    if (src === 'kuwo') shareUrl += '&kw=' + encodeURIComponent(a) + '&ix=' + (parseInt(b, 10) || 1);
    else shareUrl += '&s=' + encodeURIComponent(a);

    function clearLp() {
      if (lpTimer) { clearTimeout(lpTimer); lpTimer = null; }
    }
    card.addEventListener('pointerdown', function (e) {
      if (e.target === btn) return;
      lpFired = false;
      startX = e.clientX; startY = e.clientY;
      clearLp();
      lpTimer = setTimeout(function () {
        lpFired = true;
        location.href = shareUrl;
      }, 600);
    });
    card.addEventListener('pointermove', function (e) {
      if (!lpTimer) return;
      if (Math.abs(e.clientX - startX) > 10 || Math.abs(e.clientY - startY) > 10) clearLp();
    });
    card.addEventListener('pointerup', clearLp);
    card.addEventListener('pointercancel', clearLp);
    card.addEventListener('pointerleave', clearLp);

    card.onclick = function (e) {
      if (lpFired) { lpFired = false; return; }
      if (e.target === btn) return;
      btn.onclick(e);
    };
    au.addEventListener('timeupdate', function () {
      if (au.duration) bar.style.width = Math.min(100, (au.currentTime / au.duration) * 100) + '%';
      tickLrc();
    });
    au.addEventListener('ended', function () {
      card.className = 'mcard';
      btn.textContent = '▶';
      bar.style.width = '0';
      au.currentTime = 0;
    });
  }

  function renderLinkCard(url, parent) {
    var card = document.createElement('a');
    card.className = 'linkcard';
    card.href = url;
    card.target = '_blank';
    card.rel = 'noopener';
    card.innerHTML = '<div class="lc-title">加载中…</div>';
    parent.appendChild(card);
    fetch('api.php?act=link_preview&url=' + encodeURIComponent(url))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { card.parentNode && card.parentNode.removeChild(card); return; }
        card.innerHTML = '<div class="lc-title">' + esc(d.title || d.host) + '</div>' +
          (d.desc ? '<div class="lc-desc">' + esc(d.desc) + '</div>' : '') +
          '<div class="lc-host">' + esc(d.host) + '</div>';
      }).catch(function () { card.parentNode && card.parentNode.removeChild(card); });
  }

  function renderMsg(m){
    if (seen[m.id]) return;
    seen[m.id] = 1;

    var mine = (m.user_id == ME.id);
    var row = document.createElement('div');
    row.className = 'msg' + (mine ? ' me' : '');

    var av = document.createElement('div');
    av.className = 'av';
    av.style.cursor = 'pointer';
    av.onclick = function () { openUserInfo(m.user_id); };
    if (m.avatar) {
      av.innerHTML = '<img src="' + m.avatar + '" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:6px;display:block">';
    } else {
      av.textContent = String(m.nickname || m.username || '?').slice(0,1).toUpperCase();
    }

    var body = document.createElement('div');
    body.className = 'body';

    var who = document.createElement('div');
    who.className = 'who';
    who.innerHTML = '<b>' + esc(mine ? '我' : (m.nickname || m.username)) + '</b>' + hhmm(m.created_at);
    if (m.pinned) {
      var pinTag = document.createElement('span');
      pinTag.className = 'pintag';
      pinTag.textContent = '📌 已置顶';
      who.appendChild(pinTag);
    }
    var pinBtn = document.createElement('button');
    pinBtn.className = 'pinbtn';
    pinBtn.textContent = '📌';
    pinBtn.title = '置顶 / 取消置顶（20 积分）';
    pinBtn.onclick = function () {
      fetch('api.php?act=pin', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ mid: m.id })
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) { alert(d.msg || '置顶失败'); return; }
        $('myPoints').textContent = d.points;
        loadMsgs(true);
      }).catch(function () { alert('置顶失败'); });
    };
    who.appendChild(pinBtn);
    if (!mine) {
      var pmBtn = document.createElement('button');
      pmBtn.className = 'pinbtn';
      pmBtn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.992 16.342a2 2 0 0 1 .094 1.167l-1.065 3.29a1 1 0 0 0 1.236 1.168l3.413-.998a2 2 0 0 1 1.099.092 10 10 0 1 0-4.777-4.719" /></svg>';
      pmBtn.title = '和 ' + (m.nickname || m.username) + ' 私聊';
      pmBtn.onclick = function () { openPrivate(m.user_id); };
      who.appendChild(pmBtn);
    }
    body.appendChild(who);

    var bub = document.createElement('div');
    bub.className = 'bubble';

    if (m.kind === 'poke') {
      var pk = document.createElement('div');
      pk.className = 'poke-msg';
      pk.textContent = m.body;
      bub.appendChild(pk);
    } else if (m.kind === 'text' && m.body && m.body.indexOf('📊 投票：') === 0) {
      renderPoll(m, bub, mine);
    } else if (m.kind === 'image') {
      var img = document.createElement('img');
      img.src = m.file_path;
      img.loading = 'lazy';
      img.onclick = function(){ window.open(m.file_path, '_blank'); };
      bub.appendChild(img);
      if (m.body) {
        var t = document.createElement('div');
        t.style.marginTop = '6px';
        t.textContent = m.body;
        bub.appendChild(t);
      }
    } else if (m.kind === 'file') {
      if (!m.file_path) {
        var exp = document.createElement('div');
        exp.className = 'f expired';
        exp.innerHTML = '📄 ' + esc(m.file_name) + ' <span class="sz">已过期（文件只保留 10 分钟）</span>';
        bub.appendChild(exp);
      } else {
        var ext = String(m.file_name || '').split('.').pop().toLowerCase();
        var isVoice = /^voice-/.test(String(m.file_name || ''));
        var isVideo = !isVoice && ['mp4', 'webm', 'mov', 'm4v'].indexOf(ext) >= 0;
        var isAudio = isVoice || ['mp3', 'wav', 'm4a', 'ogg', 'webm'].indexOf(ext) >= 0;
        var isTxt = ['txt', 'md', 'csv', 'log', 'json'].indexOf(ext) >= 0;

        if (isVideo) {
          var v = document.createElement('video');
          v.src = m.file_path; v.controls = true; v.preload = 'metadata';
          bub.appendChild(v);
        } else if (isAudio) {
          var au = document.createElement('audio');
          au.src = m.file_path; au.controls = true;
          bub.appendChild(au);
        } else if (isTxt) {
          var box = document.createElement('div');
          box.className = 'txtbox';
          box.textContent = '加载中…';
          bub.appendChild(box);
          fetch(m.file_path).then(function (r) { return r.text(); }).then(function (t) {
            box.textContent = t.slice(0, 800) + (t.length > 800 ? '…' : '');
          }).catch(function () { box.textContent = '读取失败'; });
        } else {
          var a = document.createElement('a');
          a.className = 'f';
          a.href = m.file_path;
          a.setAttribute('download', m.file_name);
          a.innerHTML = '⬇ ' + esc(m.file_name) + ' <span class="sz">' + size(m.file_size) + '</span>';
          bub.appendChild(a);
        }
      }
      if (m.body) {
        var t2 = document.createElement('div');
        t2.style.marginTop = '6px';
        t2.textContent = m.body;
        bub.appendChild(t2);
      }
    } else if (m.kind === 'call') {
      var isVid = m.body === 'video';
      var cw = document.createElement('div');
      cw.className = 'callmsg';
      var ct = document.createElement('span');
      ct.textContent = '📞 ' + (m.username || '有人') + ' 发起了' + (isVid ? '视频' : '语音') + '通话';
      cw.appendChild(ct);
      bub.appendChild(cw);
    } else if (m.kind === 'text' && String(m.body || '').indexOf('[music]') === 0) {
      renderMusicCard(m.body, bub);
    } else if (m.kind === 'text' && String(m.body || '').indexOf('[movie]') === 0) {
      renderMovieCard(m.body, bub);
    } else {
      var t3 = document.createElement('div');
      t3.style.whiteSpace = 'pre-wrap';
      t3.textContent = m.body || '';
      bub.appendChild(t3);
      var lk = String(m.body || '').match(/https?:\/\/[^\s<>"']+/);
      if (lk) renderLinkCard(lk[0], bub);
    }

    body.appendChild(bub);
    row.appendChild(av);
    row.appendChild(body);
    msgs.appendChild(row);
  }

  function atBottom(){ return msgs.scrollHeight - msgs.scrollTop - msgs.clientHeight < 140; }
  function toBottom(){ msgs.scrollTop = msgs.scrollHeight; }

  function loadMsgs(first){
    if (!curGid) return;
    var gid = curGid;
    var url = 'api.php?act=list&group=' + gid + '&after=' + (first ? 0 : lastId);
    fetch(url).then(function(r){ return r.json(); }).then(function(d){
      if (!d.ok || gid != curGid) return;
      var stick = atBottom();
      (d.items || []).forEach(function(m){
        renderMsg(m);
        lastId = Math.max(lastId, +m.id);
      });
      if (first) toBottom(); else if (stick) toBottom();
    }).catch(function(){});
  }

  function send(){
    var v = text.value.trim();
    if (!v || !curGid) return;
    text.value = ''; grow();
    fetch('api.php?act=send', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ group: curGid, body: v })
    }).then(function(r){ return r.json(); }).then(function(d){
      if (!d.ok) { alert(d.msg || '发送失败'); return; }
      loadMsgs(false);
      loadGroups();
      var aiKw = ['大肥鱼', '大肥魚', '大飞鱼', '大飛魚', '肥鱼', '肥魚', '飞鱼', '飛魚',
                  'big fish', 'bigfish', 'BigFish', 'Big Fish', 'bigFish', 'BIGFISH'];
      var aiHit = false;
      for (var ki = 0; ki < aiKw.length; ki++) {
        if (v.toLowerCase().indexOf(aiKw[ki].toLowerCase()) >= 0) { aiHit = true; break; }
      }
      var curGroup = groups.filter(function (x) { return x.id == curGid; })[0];
      var inPrivate = curGroup && curGroup.kind === 'private';
      // 私聊里没有大肥鱼就绝不触发；只有专门和大肥鱼的私聊才回
      if (aiHit || (inPrivate && curGroup && curGroup.has_ai)) {
        toast('大肥鱼正在想…');
        fetch('api.php?act=ai_reply', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ group: curGid })
        }).then(function (r) { return r.json(); }).then(function (r2) {
          if (!r2.ok) { toast('大肥鱼没答上来：' + (r2.msg || '')); return; }
          loadMsgs(false);
        }).catch(function () { toast('大肥鱼没答上来'); });
      }
    }).catch(function(){ alert('发送失败，检查网络'); });
  }

  /* ===== 按住录音发语音（保留 10 分钟） ===== */
  var mediaRec = null, recChunks = [], recStream = null;
  var recPending = false, recStopReq = false, recStartAt = 0;
  function startRec() {
    if (!curGid) { alert('先选一个群'); return; }
    if (recPending || (mediaRec && mediaRec.state === 'recording')) return;
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
      alert('这个浏览器不支持录音，换 Chrome 试试'); return;
    }
    recPending = true; recStopReq = false;
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      recPending = false;
      /* 还没拿到麦克风就松手了，直接放弃 */
      if (recStopReq) {
        stream.getTracks().forEach(function (t) { t.stop(); });
        toast('太短了，按住多说一会儿');
        return;
      }
      recStream = stream;
      recChunks = [];
      var mime = '';
      if (MediaRecorder.isTypeSupported) {
        if (MediaRecorder.isTypeSupported('audio/webm;codecs=opus')) mime = 'audio/webm;codecs=opus';
        else if (MediaRecorder.isTypeSupported('audio/webm')) mime = 'audio/webm';
        else if (MediaRecorder.isTypeSupported('audio/mp4')) mime = 'audio/mp4';
        else if (MediaRecorder.isTypeSupported('audio/ogg')) mime = 'audio/ogg';
      }
      var mr = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
      mediaRec = mr;
      recStartAt = Date.now();
      mr.ondataavailable = function (ev) { if (ev.data && ev.data.size) recChunks.push(ev.data); };
      mr.onstop = function () {
        var type = mr.mimeType || 'audio/webm';
        var ext = type.indexOf('mp4') >= 0 ? 'm4a' : (type.indexOf('ogg') >= 0 ? 'ogg' : 'webm');
        var blob = new Blob(recChunks, { type: type });
        recChunks = [];
        if (recStream) { recStream.getTracks().forEach(function (t) { t.stop(); }); recStream = null; }
        mediaRec = null;
        if (Date.now() - recStartAt < 400 || blob.size < 1200) { toast('太短了，按住多说一会儿'); return; }
        var fd = new FormData();
        fd.append('file', blob, 'voice-' + Date.now() + '.' + ext);
        fd.append('group', curGid);
        fd.append('keep', 0);
        toast('正在发送语音…');
        fetch('api.php?act=upload', { method: 'POST', body: fd })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (!d.ok) { alert(d.msg || '发送失败'); return; }
            if (typeof d.points === 'number' && $('myPoints')) $('myPoints').textContent = d.points;
            loadMsgs(false); loadGroups();
          }).catch(function () { alert('发送失败'); });
      };
      mr.start();
      $('btnMic').classList.add('recording');
      toast('正在录音，松开发送');
    }).catch(function () { recPending = false; alert('拿不到麦克风，检查权限'); });
  }
  function stopRec() {
    $('btnMic').classList.remove('recording');
    if (recPending) { recStopReq = true; return; }
    if (mediaRec && mediaRec.state === 'recording') mediaRec.stop();
  }
  $('btnMic').addEventListener('pointerdown', function (e) { e.preventDefault(); startRec(); });
  $('btnMic').addEventListener('pointerup', function (e) { e.preventDefault(); stopRec(); });
  $('btnMic').addEventListener('pointercancel', function () { stopRec(); });
  $('btnMic').addEventListener('pointerleave', function () { if (mediaRec || recPending) stopRec(); });
  window.addEventListener('blur', function () { if (mediaRec || recPending) stopRec(); });

  function upload(file, keep){
    if (!curGid) { alert('先选一个群'); return; }
    var MAXB = 6 * 1024 * 1024;
    if (file.size > MAXB) {
      alert('文件太大：最大 6 MB，你这个是 ' + size(file.size) + '，换个小的或者压缩一下。');
      return;
    }
    var fd = new FormData();
    fd.append('file', file);
    fd.append('group', curGid);
    if (keep) fd.append('keep', keep);
    var note = text.value.trim();
    if (note) fd.append('body', note);
    text.value = ''; grow();

    var tmp = document.createElement('div');
    tmp.className = 'msg me';
    tmp.innerHTML = '<div class="av">…</div><div class="body"><div class="bubble" style="background:#e8e8e8;color:#777">正在上传 ' + esc(file.name) + '…</div></div>';
    msgs.appendChild(tmp); toBottom();

    fetch('api.php?act=upload', { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(d){
        tmp.remove();
        if (!d.ok) { alert(d.msg || '上传失败'); return; }
        if (typeof d.points === 'number' && $('myPoints')) $('myPoints').textContent = d.points;
        loadMsgs(false);
        loadGroups();
      }).catch(function(){ tmp.remove(); alert('上传失败'); });
  }

  function grow(){
    text.style.height = 'auto';
    text.style.height = Math.min(text.scrollHeight, 120) + 'px';
  }
  $('btnSend').onclick = send;
  text.addEventListener('input', grow);
  text.addEventListener('keydown', function(e){
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); }
  });
  var bfEl = $('btnFile');
  if (bfEl) bfEl.onclick = function(){ filePick.click(); };

  // 头像上传（服务器端压到 96×96，永久保留）
  $('myAvatar').onclick = function(){ $('avatarPick').click(); };
  $('avatarPick').onchange = function(){
    var f = this.files && this.files[0];
    this.value = '';
    if (!f) return;
    if (f.size > 8 * 1024 * 1024) { alert('图片不能超过 8 MB'); return; }
    var fd = new FormData();
    fd.append('file', f);
    $('myAvatar').textContent = '…';
    fetch('api.php?act=avatar', { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (!d.ok) { alert(d.msg || '上传失败'); return; }
        $('myAvatar').innerHTML = '<img src="' + d.avatar + '" style="width:100%;height:100%;object-fit:cover;display:block">';
      }).catch(function(){ alert('上传失败'); });
  };

  function toast(msg) {
    var t = document.createElement('div');
    t.className = 'toast';
    t.textContent = msg;
    document.body.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('on'); });
    setTimeout(function () {
      t.classList.remove('on');
      setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 300);
    }, 1800);
  }

  /* ===== 页面视图 ===== */
  function openPage(title, sub, html) {
    $('pageview').innerHTML = '<div class="pv-head"><h2>' + title + '</h2>' +
      (sub ? '<span>' + sub + '</span>' : '') +
      '<button class="pv-back" id="pvBack">‹ 返回聊天</button></div>' + html;
    $('pageview').classList.add('on');
    $('msgs').style.display = 'none';
    $('typingBar').style.display = 'none';
    var cp = document.querySelector('.composer');
    if (cp) cp.style.display = 'none';
    var b = $('pvBack');
    if (b) b.onclick = closePage;
  }
  function closePage() {
    $('pageview').classList.remove('on');
    $('msgs').style.display = '';
    $('typingBar').style.display = '';
    var cp = document.querySelector('.composer');
    if (cp) cp.style.display = '';
  }

  function openSheet2(title, html){
    $('sheet2Title').textContent = title;
    $('sheet2Body').innerHTML = html;
    $('mask2').classList.add('on');
    $('sheet2').classList.add('on');
  }
  function closeSheet2(){ $('mask2').classList.remove('on'); $('sheet2').classList.remove('on'); }
  $('mask2').onclick = closeSheet2;
  $('sheet2Close').onclick = closeSheet2;

  var pendingFile = null;
  filePick.onchange = function(){
    var f = filePick.files && filePick.files[0];
    if (!f) return;
    var pts = parseInt(($('myPoints') || {}).textContent, 10) || 0;
    if (pts < 5) {
      alert('积分不足：传一个文件要 5 积分，你现在只有 ' + pts + ' 分。每天登录送 50 分。');
      filePick.value = '';
      return;
    }
    if (f.size > 6 * 1024 * 1024) {
      alert('文件太大：最大 6 MB');
      filePick.value = '';
      return;
    }
    pendingFile = f;
    filePick.value = '';
    openSheet2('文件保留多久？',
      '<div class="shop-item"><b>10 分钟</b><span>5 积分</span><p>普通上传</p><button class="btn green" data-keep="0" style="padding:6px 14px">选这个</button></div>' +
      '<div class="shop-item"><b>1 小时</b><span>15 积分</span><p>5 分上传 + 10 分续命</p><button class="btn green" data-keep="60" style="padding:6px 14px">选这个</button></div>' +
      '<div class="shop-item"><b>1 天</b><span>35 积分</span><p>5 分上传 + 30 分续命</p><button class="btn green" data-keep="1440" style="padding:6px 14px">选这个</button></div>');
    setTimeout(function(){
      $('sheet2Body').querySelectorAll('[data-keep]').forEach(function(b){
        b.onclick = function(){
          var keep = parseInt(b.getAttribute('data-keep'), 10) || 0;
          closeSheet2();
          if (pendingFile) { upload(pendingFile, keep); pendingFile = null; }
        };
      });
    }, 30);
  };

  function openPrivate(uid) {
    fetch('api.php?act=private_open', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ uid: uid })
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) { alert(d.msg || '打不开私聊'); return; }
      curGid = d.id;
      loadGroups(function () { openChat(); });
    }).catch(function () { alert('打不开私聊'); });
  }

  $('railRank').onclick = function(){
    setRail('railRank');
    fetch('api.php?act=rank').then(function(r){ return r.json(); }).then(function(d){
      if (!d.ok) { alert(d.msg || '加载失败'); return; }
      var html = '<div class="rank-list">';
      var maxPts = 0;
      d.items.forEach(function(u){ if ((+u.points || 0) > maxPts) maxPts = +u.points; });
      if (!maxPts) maxPts = 1;
      d.items.forEach(function(u, i){
        var cls = i === 0 ? ' top1' : (i === 1 ? ' top2' : (i === 2 ? ' top3' : ''));
        var medal = i === 0 ? '🥇' : (i === 1 ? '🥈' : (i === 2 ? '🥉' : (i + 1)));
        var av = u.avatar ? '<img src="' + u.avatar + '">' : esc(u.username).charAt(0);
        var pct = Math.max(2, Math.round((+u.points || 0) / maxPts * 100));
        html += '<div class="rank-row' + cls + '"><span class="rank-no">' + medal + '</span>' +
                '<div class="rank-av">' + av + '</div>' +
                '<span class="rank-name">' + esc(u.username) + (u.me ? '<i class="rank-me">我</i>' : '') + '</span>' +
                '<span class="rank-pts">' + u.points + ' 分</span>' +
                '<span class="rank-bar" style="width:' + pct + '%"></span></div>';
      });
      html += '</div>';
      openPage('积分排行榜', '看看谁最活跃', html);
    }).catch(function(){ alert('加载失败'); });
  };

  function setRail(id) {
    Array.prototype.forEach.call(document.querySelectorAll('.rail-btn'), function (b) { b.classList.remove('on'); });
    var el = $(id); if (el) el.classList.add('on');
  }

  $('htmlPick').onchange = function () {
    var f = this.files && this.files[0];
    this.value = '';
    if (!f) return;
    if (f.size > 10 * 1024 * 1024) { alert('HTML 不能超过 10 MB'); return; }
    var pts = parseInt(($('myPoints') || {}).textContent, 10) || 0;
    if (pts < 500) { alert('上传要 500 积分，你现在只有 ' + pts + ' 分'); return; }
    if (!confirm('上传会扣 500 积分，保留 7 天，确定吗？')) return;
    var fd = new FormData();
    fd.append('file', f);
    closeSheet2();
    alert('正在压缩上传，稍等…');
    fetch('api.php?act=html_upload', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { alert(d.msg || '上传失败'); return; }
        $('myPoints').textContent = d.points;
        alert('上传成功！\n原始 ' + Math.round(d.raw / 1024) + ' KB，压缩后 ' + Math.round(d.gz / 1024) + ' KB\n保留到：' + d.expire);
      }).catch(function () { alert('上传失败'); });
  };

  $('railMini').onclick = function () {
    setRail('railMini');
    var u = encodeURIComponent(ME.name);
    var html = '<div class="pv-grid">' +
      '<div class="pv-card"><h3>我的小程序</h3><span class="price">500 积分</span>' +
      '<p>上传一个单文件 HTML（≤10 MB），服务器会 gzip 压缩存放，默认保留 7 天。别人可以通过链接打开。</p>' +
      '<button class="btn green" id="miniUpload" style="padding:6px 14px">上传 / 替换</button></div>' +
      '<div class="pv-card"><h3>续期</h3><span class="price">100 / 200 积分</span>' +
      '<p>30 天 100 分，90 天 200 分</p>' +
      '<button class="btn" id="mini30" style="padding:6px 12px;margin-right:8px">续 30 天</button>' +
      '<button class="btn" id="mini90" style="padding:6px 12px">续 90 天</button></div>' +
      '<div class="pv-card"><h3>分享链接</h3><p style="word-break:break-all">' +
      location.origin + location.pathname + '?p=html&u=' + u + '</p>' +
      '<button class="btn" id="miniCopy" style="padding:6px 12px">复制链接</button>' +
      '<button class="btn" id="miniOpen" style="padding:6px 12px;margin-left:8px">打开看看</button></div>' +
      '</div>';
    openPage('小程序', '你的单文件作品', html);
    setTimeout(function () {
      var link = location.origin + location.pathname + '?p=html&u=' + u;
      $('miniUpload').onclick = function () { $('htmlPick').click(); };
      $('mini30').onclick = function () { renewHtml(30); };
      $('mini90').onclick = function () { renewHtml(90); };
      $('miniCopy').onclick = function () {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(link).then(function(){ alert('链接已复制'); });
        } else {
          prompt('复制这个链接：', link);
        }
      };
      $('miniOpen').onclick = function () { window.open(link, '_blank'); };
    }, 30);
  };

  function renewHtml(days) {
    fetch('api.php?act=html_renew', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ days: days })
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) { alert(d.msg || '续期失败'); return; }
      $('myPoints').textContent = d.points;
      alert('续期成功，到期时间：' + d.expire);
    }).catch(function () { alert('续期失败'); });
  }

  $('railShop').onclick = function(){
    setRail('railShop');
    openPage('积分商店', '花积分的地方',
      '<div class="pv-grid">' +
      '<div class="pv-card"><h3>改名卡</h3><span class="price">30 积分</span><p>改一次昵称</p><button class="btn green" id="buyRename" style="padding:6px 14px">购买</button></div>' +
      '<div class="pv-card"><h3>置顶卡</h3><span class="price">20 积分</span><p>在任意消息上点「置顶」按钮</p></div>' +
      '<div class="pv-card"><h3>文件续命</h3><span class="price">10 / 30 积分</span><p>上传时选「1 小时」或「1 天」</p></div>' +
      '<div class="pv-card"><h3>建群</h3><span class="price">20 / 50 / 100 积分</span><p>一级群 20、二级群 50、三级群 100</p></div>' +
      '</div>');
    setTimeout(function(){
      var b = $('buyRename');
      if (!b) return;
      b.onclick = function(){
        var n = prompt('新昵称（最多 16 个字）：');
        if (!n) return;
        fetch('api.php?act=rename', {
          method: 'POST', headers: {'Content-Type':'application/json'},
          body: JSON.stringify({ name: n })
        }).then(function(r){ return r.json(); }).then(function(d){
          if (!d.ok) { alert(d.msg || '改名失败'); return; }
          $('myPoints').textContent = d.points;
          alert('改名成功，刷新页面生效');
          location.reload();
        }).catch(function(){ alert('改名失败'); });
      };
    }, 30);
  };
  $('btnBack').onclick = function(){ closePage(); document.body.classList.remove('chat-open'); };
  /* 安卓返回键：在聊天里先退回列表，再按才退出 */
  window.__androidBack = function(){
    if (document.getElementById('pageview') && document.getElementById('pageview').classList.contains('on')) { closePage(); return true; }
    if (document.body.classList.contains('chat-open')) { closePage(); document.body.classList.remove('chat-open'); return true; }
    return false;
  };
  $('chatTitle').onclick = function () { if (curGid) openGroupInfo(curGid); };
  $('btnGroupSettings').onclick = function () { if (curGid) openGroupInfo(curGid); };
  $('railCode').onclick = function () { setRail('railCode'); openCodeMaker(); };
  $('railScan').onclick = function () { setRail('railScan'); openScanner(); };
  $('groupAvatarPick').onchange = function () {
    var f = this.files && this.files[0];
    this.value = '';
    if (!f || !curGid) return;
    var fd = new FormData();
    fd.append('file', f);
    fd.append('group', curGid);
    fetch('api.php?act=group_avatar', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { alert(d.msg || '上传失败'); return; }
        $('myPoints').textContent = d.points;
        toast('群头像换好了，扣了 20 分');
        loadGroups();
        openGroupInfo(curGid);
      }).catch(function () { alert('上传失败'); });
  };

  $('btnNewGroup').onclick = function(){
    $('gName').value = '';
    $('gLevel').value = '1';
    $('mask').classList.add('on');
    $('sheet').classList.add('on');
    setTimeout(function(){ $('gName').focus(); }, 60);
  };
  function closeSheet(){ $('mask').classList.remove('on'); $('sheet').classList.remove('on'); }
  $('mask').onclick = closeSheet;
  $('sheetCancel').onclick = closeSheet;
  $('sheetOk').onclick = function(){
    var name = $('gName').value.trim();
    if (!name) { $('gName').focus(); return; }
    var lv = $('gLevel').value;
    fetch('api.php?act=create_group', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ name: name, level: lv, secret: ($('gSecret') && $('gSecret').checked) ? 1 : 0 })
    }).then(function(r){ return r.json(); }).then(function(d){
      if (!d.ok) { alert(d.msg || '创建失败'); return; }
      closeSheet();
      curGid = d.id;
      loadGroups(function(){ openChat(); });
    }).catch(function(){ alert('创建失败'); });
  };


  $('railChat').onclick = function () {
    closePage();
    document.body.classList.remove('chat-open');
    setRail('railChat');
  };

  /* ===== 更多功能面板 ===== */
  $('btnMore').onclick = function () {
    $('morePanel').classList.toggle('on');
  };
  $('morePanel').addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.more-item') : null;
    if (!b) return;
    $('morePanel').classList.remove('on');
    doMore(b.getAttribute('data-act'));
  });

  function doMore(act) {
    if (act === 'file') { filePick.click(); return; }
    if (act === 'emoji') { insertEmoji(); return; }
    if (act === 'files') { showFiles(); return; }
    if (act === 'search') { $('btnMsgSearch').click(); return; }
    if (act === 'poll') { makePoll(); return; }
    if (act === 'todo') { makeTodo(); return; }
    if (act === 'notice') { makeNotice(); return; }
    if (act === 'packet') { showToast('积分红包正在做，下个版本上'); return; }
    if (act === 'mini') { $('railMini').click(); return; }
    if (act === 'movie') { pickMovie(); return; }
    if (act === 'music') { pickMusic(); return; }
    if (act === 'theme') { $('railTheme').click(); return; }
  }

  /* ===== 发电影：搜片 → 发影视卡片到当前频道 ===== */
  function pickMovie() {
    if (!curGid) { toast('先选一个频道'); return; }
    var html = '<div class="shop-item"><b>搜一部片发出去</b><p>搜到后点片名，会把「和我一起来看」卡片发到当前频道</p>'
      + '<div style="display:flex;margin-top:8px">'
      + '<input id="movKw" placeholder="片名" style="flex:1;border-radius:10px;border:1px solid #3a3d44;background:#1e1f22;color:#fff;padding:9px 12px;font-size:14px;font-family:inherit">'
      + '<button class="btn" id="movGo" style="margin-left:8px">搜索</button></div>'
      + '<div id="movList" style="margin-top:8px;max-height:44vh;overflow:auto"></div></div>';
    openSheet2('发电影', html);
    var kwEl = $('sheet2Body').querySelector('#movKw');
    var goEl = $('sheet2Body').querySelector('#movGo');
    var listEl = $('sheet2Body').querySelector('#movList');
    var movItems = [];

    function showList() {
      if (!movItems.length) { listEl.innerHTML = '<div style="color:#949ba4;font-size:13px;padding:12px 0">没有找到相关影片</div>'; return; }
      var h = '';
      for (var i = 0; i < movItems.length; i++) {
        var it = movItems[i];
        h += '<div class="shop-item" style="display:flex;align-items:center;cursor:pointer" data-vi="' + i + '">'
          + '<img src="' + esc(it.pic || '') + '" style="width:44px;height:60px;border-radius:7px;object-fit:cover;margin-right:10px;flex:none" onerror="this.style.visibility=\'hidden\'">'
          + '<div style="flex:1;min-width:0"><div style="font-size:13.5px;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(it.name) + '</div>'
          + '<div style="font-size:11.5px;color:#949ba4;margin-top:2px">点一下发到频道</div></div>'
          + '<span style="color:#3b82f6;font-size:12.5px;flex:none;margin-left:8px">发送</span></div>';
      }
      listEl.innerHTML = h;
      listEl.querySelectorAll('[data-vi]').forEach(function (row) {
        row.onclick = function () { sendMovie(movItems[+row.getAttribute('data-vi')]); };
      });
    }

    function doSearch() {
      var kw = (kwEl.value || '').trim();
      if (!kw) { toast('输入片名'); return; }
      goEl.disabled = true; goEl.textContent = '搜索中';
      listEl.innerHTML = '<div style="color:#949ba4;font-size:13px;padding:12px 0">正在搜索…</div>';
      fetch('sou_api.php?wd=' + encodeURIComponent(kw))
        .then(function (r) { return r.json(); })
        .then(function (d) {
          goEl.disabled = false; goEl.textContent = '搜索';
          movItems = (d && d.list) ? d.list : [];
          showList();
        }).catch(function () {
          goEl.disabled = false; goEl.textContent = '搜索';
          listEl.innerHTML = '<div style="color:#f87171;font-size:13px;padding:12px 0">搜索失败，检查网络</div>';
        });
    }

    function sendMovie(it) {
      var body = '[movie]' + encodeURIComponent(it.id) + '|'
        + encodeURIComponent(it.name || '') + '|' + encodeURIComponent(it.pic || '') + '[/movie]';
      fetch('api.php?act=send', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ group: curGid, body: body })
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) { alert(d.msg || '发送失败'); return; }
        closeSheet2();
        toast('卡片已发到频道');
        loadMsgs(false);
        loadGroups();
      }).catch(function () { alert('发送失败，检查网络'); });
    }

    goEl.onclick = doSearch;
    kwEl.onkeydown = function (e) { if (e.key === 'Enter' || e.keyCode === 13) { e.preventDefault(); doSearch(); } };
  }

  /* ===== 发音乐：搜歌 → 把可播放链接发到当前群 ===== */
  function pickMusic() {
    if (!curGid) { toast('先选一个频道'); return; }
    var html = '<div class="shop-item"><b>搜一首歌发出去</b><p>搜到后点歌名，会把能直接听的卡片发到当前频道</p>'
      + '<div style="display:flex;margin-top:8px;align-items:center">'
      + '<button class="btn msc on" data-msc="163" style="margin-right:6px;padding:6px 12px;font-size:12.5px">网易云</button>'
      + '<button class="btn msc" data-msc="kuwo" style="padding:6px 12px;font-size:12.5px">酷我</button></div>'
      + '<div style="display:flex;margin-top:8px">'
      + '<input id="musKw" placeholder="歌名或歌手" style="flex:1;border-radius:10px;border:1px solid #3a3d44;background:#1e1f22;color:#fff;padding:9px 12px;font-size:14px;font-family:inherit">'
      + '<button class="btn" id="musGo" style="margin-left:8px">搜索</button></div>'
      + '<div id="musList" style="margin-top:8px;max-height:44vh;overflow:auto"></div></div>';
    openSheet2('发音乐', html);
    var kwEl = $('sheet2Body').querySelector('#musKw');
    var goEl = $('sheet2Body').querySelector('#musGo');
    var listEl = $('sheet2Body').querySelector('#musList');
    var musItems = [];
    var MSRC = '163';
    try { var sv = localStorage.getItem('mus_src'); if (sv === 'kuwo' || sv === '163') MSRC = sv; } catch (e) {}
    var mscBtns = $('sheet2Body').querySelectorAll('[data-msc]');
    function syncMsc() {
      for (var i = 0; i < mscBtns.length; i++) {
        mscBtns[i].className = (mscBtns[i].getAttribute('data-msc') === MSRC) ? 'btn msc on' : 'btn msc';
      }
    }
    syncMsc();
    for (var mi = 0; mi < mscBtns.length; mi++) {
      mscBtns[mi].onclick = function () {
        var v = this.getAttribute('data-msc');
        if (v === MSRC) return;
        MSRC = v;
        try { localStorage.setItem('mus_src', MSRC); } catch (e) {}
        syncMsc();
        musItems = [];
        listEl.innerHTML = '<div style="color:#949ba4;font-size:13px;padding:12px 0">已切到' + (MSRC === 'kuwo' ? '酷我' : '网易云') + '，重新搜索</div>';
      };
    }

    function showList() {
      if (!musItems.length) { listEl.innerHTML = '<div style="color:#949ba4;font-size:13px;padding:12px 0">没有找到相关歌曲</div>'; return; }
      var h = '';
      for (var i = 0; i < musItems.length; i++) {
        var it = musItems[i];
        h += '<div class="shop-item" style="display:flex;align-items:center;cursor:pointer" data-mi="' + i + '">'
          + '<img src="' + esc(it.pic || '') + '" style="width:38px;height:38px;border-radius:8px;object-fit:cover;margin-right:10px;flex:none" onerror="this.style.visibility=\'hidden\'">'
          + '<div style="flex:1;min-width:0"><div style="font-size:13.5px;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(it.name) + '</div>'
          + '<div style="font-size:11.5px;color:#949ba4;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(it.singer || '未知歌手') + '</div></div>'
          + '<span style="color:#8b5cf6;font-size:12.5px;flex:none;margin-left:8px">发送</span></div>';
      }
      listEl.innerHTML = h;
      listEl.querySelectorAll('[data-mi]').forEach(function (row) {
        row.onclick = function () {
          sendMusic(musItems[+row.getAttribute('data-mi')]);
        };
      });
    }

    function doSearch() {
      var kw = (kwEl.value || '').trim();
      if (!kw) { toast('输入歌名'); return; }
      goEl.disabled = true; goEl.textContent = '搜索中';
      listEl.innerHTML = '<div style="color:#949ba4;font-size:13px;padding:12px 0">正在搜索…</div>';
      fetch('music.php?act=search&src=' + MSRC + '&kw=' + encodeURIComponent(kw))
        .then(function (r) { return r.json(); })
        .then(function (d) {
          goEl.disabled = false; goEl.textContent = '搜索';
          musItems = (d && d.code === 0 && d.items) ? d.items : [];
          showList();
        }).catch(function () {
          goEl.disabled = false; goEl.textContent = '搜索';
          listEl.innerHTML = '<div style="color:#f87171;font-size:13px;padding:12px 0">搜索失败，检查网络</div>';
        });
    }

    function sendMusic(it) {
      /* 只发一条卡片标记，不写长网址：占几十字节，不占云空间，点开就地播放 */
      var body;
      if (MSRC === 'kuwo') {
        body = '[music]kuwo|' + encodeURIComponent(it.kw || kwEl.value.trim()) + '|' + (it.n || 1) + '|'
          + encodeURIComponent(it.name) + '|' + encodeURIComponent(it.singer || '')
          + '|' + encodeURIComponent(it.pic || '') + '[/music]';
      } else {
        body = '[music]163|' + encodeURIComponent(it.id) + '||'
          + encodeURIComponent(it.name) + '|' + encodeURIComponent(it.singer || '')
          + '|' + encodeURIComponent(it.pic || '') + '[/music]';
      }
      fetch('api.php?act=send', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ group: curGid, body: body })
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) { alert(d.msg || '发送失败'); return; }
        closeSheet2();
        toast('音乐已发到频道');
        loadMsgs(false);
        loadGroups();
      }).catch(function () { alert('发送失败，检查网络'); });
    }

    goEl.onclick = doSearch;
    kwEl.onkeydown = function (e) { if (e.key === 'Enter' || e.keyCode === 13) { e.preventDefault(); doSearch(); } };
  }

  function insertEmoji() {
    var list = ['😀','😂','😊','😍','🤔','😅','👍','👏','🎉','❤️','🔥','✅','📚','✏️','💡','😴'];
    var html = '<div class="shop-item"><b>选个表情</b><p>点一下插到输入框</p><div style="display:flex;flex-wrap:wrap">';
    list.forEach(function (em) {
      html += '<button class="btn" data-emo="' + em + '" style="font-size:22px;padding:4px 8px;margin:3px">' + em + '</button>';
    });
    html += '</div></div>';
    openSheet2('表情', html);
    setTimeout(function () {
      $('sheet2Body').querySelectorAll('[data-emo]').forEach(function (b) {
        b.onclick = function () {
          closeSheet2();
          text.value += b.getAttribute('data-emo');
          grow();
          text.focus();
        };
      });
    }, 30);
  }

  function showFiles() {
    var links = $('msgs').querySelectorAll('.bubble .f');
    var html = '<div class="shop-item"><b>文件库</b><span>' + links.length + ' 个</span><p>当前会话里的图片和文件</p></div>';
    if (!links.length) {
      html += '<div class="empty">这个会话还没有文件</div>';
    } else {
      Array.prototype.forEach.call(links, function (a) {
        html += '<div class="shop-item"><a href="' + a.getAttribute('href') + '" target="_blank" ' +
          'style="color:#5865F2;font-size:13px;word-break:break-all">' + a.textContent.trim() + '</a></div>';
      });
    }
    openSheet2('文件库', html);
  }

  function makePoll() {
    if (!curGid) { alert('先选一个群'); return; }
    var html = '<div class="pv-card poll-form" style="max-width:560px">' +
      '<label>投票主题</label>' +
      '<input id="pollQ" class="pv-input" placeholder="比如：明天春游去哪">' +
      '<label>选项数量</label>' +
      '<select id="pollN" class="pv-input">' +
      '<option>2</option><option>3</option><option>4</option><option>5</option><option>6</option>' +
      '</select>' +
      '<div id="pollOpts"></div>' +
      '<button class="btn green" id="pollSend" style="width:100%;margin-top:14px;padding:11px">发起投票</button>' +
      '</div>';
    openPage('发起投票', '填完直接发到群里', html);

    function renderOpts() {
      var n = parseInt($('pollN').value, 10) || 2;
      var box = $('pollOpts');
      box.innerHTML = '';
      for (var i = 1; i <= n; i++) {
        var inp = document.createElement('input');
        inp.className = 'pv-input';
        inp.placeholder = '第 ' + i + ' 个选项';
        box.appendChild(inp);
      }
    }
    $('pollN').onchange = renderOpts;
    renderOpts();

    $('pollSend').onclick = function () {
      var q = ($('pollQ').value || '').trim();
      if (!q) { alert('先填投票主题'); return; }
      var opts = [];
      Array.prototype.forEach.call($('pollOpts').querySelectorAll('input'), function (inp) {
        var v = (inp.value || '').trim();
        if (v) opts.push(v);
      });
      if (opts.length < 2) { alert('至少填两个选项'); return; }
      var body = '📊 投票：' + q + '\n' +
        opts.map(function (o, i) { return (i + 1) + '. ' + o; }).join('\n') +
        '\n（点选项投票）';
      fetch('api.php?act=send', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ group: curGid, body: body })
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) { alert(d.msg || '发送失败'); return; }
        closePage();
        loadMsgs(false);
        loadGroups();
      }).catch(function () { alert('发送失败'); });
    };
  }

  function makeTodo() {
    var t = prompt('待办事项：');
    if (!t) return;
    var who = prompt('谁负责？（可以不填）') || '';
    text.value = '✅ 待办：' + t + (who ? '　负责人：' + who : '');
    grow();
    text.focus();
  }

  function makeNotice() {
    var t = prompt('群公告内容：');
    if (!t) return;
    text.value = '📢 群公告：' + t;
    grow();
    text.focus();
  }

  /* ===== 会话搜索 ===== */
  $('convSearch').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    Array.prototype.forEach.call($('convList').children, function (el) {
      var t = (el.textContent || '').toLowerCase();
      el.style.display = (!q || t.indexOf(q) >= 0) ? '' : 'none';
    });
  });

  /* ===== 成员列表 ===== */
  $('btnMembers').onclick = function () {
    if (!curGid) { alert('先选一个群'); return; }
    fetch('api.php?act=members&group=' + curGid).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) { alert(d.msg || '加载失败'); return; }
      var html = '<div class="shop-item"><b>群成员</b><span>' + d.items.length + ' 人</span><p>点「私聊」单独聊，点「呼叫」直接通话</p></div>';
      d.items.forEach(function (u) {
        html += '<div class="shop-item"><b>' + esc(u.username) + '</b>' +
          '<button class="btn" data-pm="' + u.id + '" style="padding:5px 10px;font-size:12px">私聊</button>' +
          '<button class="btn green" data-call="' + u.id + '" style="padding:5px 10px;font-size:12px;margin-left:6px">呼叫</button></div>';
      });
      if (!d.items.length) html += '<div class="empty">群里只有你一个人</div>';
      openSheet2('群成员', html);
      setTimeout(function () {
        $('sheet2Body').querySelectorAll('[data-pm]').forEach(function (b) {
          b.onclick = function () { closeSheet2(); openPrivate(parseInt(b.getAttribute('data-pm'), 10)); };
        });
      }, 30);
    }).catch(function () { alert('加载失败'); });
  };

  /* ===== 消息搜索（前端过滤当前会话） ===== */
  $('btnMsgSearch').onclick = function () {
    var q = prompt('搜索当前会话里的消息：');
    if (q === null) return;
    q = q.trim().toLowerCase();
    var hit = 0;
    Array.prototype.forEach.call($('msgs').querySelectorAll('.msg'), function (el) {
      var t = (el.textContent || '').toLowerCase();
      var m = !q || t.indexOf(q) >= 0;
      el.style.display = m ? '' : 'none';
      if (m && q) hit++;
    });
    if (q) showToast('找到 ' + hit + ' 条');
  };

  /* ===== 主题切换 ===== */
  var THEME_KEY = 'itcstalk_theme';
  function applyTheme(light) {
    document.body.classList.toggle('light', !!light);
    $('railTheme').innerHTML = light ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4" />\n  <path d="M12 2v2" />\n  <path d="M12 20v2" />\n  <path d="m4.93 4.93 1.41 1.41" />\n  <path d="m17.66 17.66 1.41 1.41" />\n  <path d="M2 12h2" />\n  <path d="M20 12h2" />\n  <path d="m6.34 17.66-1.41 1.41" />\n  <path d="m19.07 4.93-1.41 1.41" /></svg>' : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401" /></svg>';
    try { localStorage.setItem(THEME_KEY, light ? 'light' : 'dark'); } catch (e) {}
  }
  $('railTheme').onclick = function () {
    applyTheme(!document.body.classList.contains('light'));
  };
  try {
    if (localStorage.getItem(THEME_KEY) === 'light') applyTheme(true);
  } catch (e) {}

  /* 手机上先停在会话列表（底部导航在那儿），点会话才进聊天；桌面端保持原来直接进会话 */
  loadGroups(function(){ if (curGid && window.innerWidth > 760) openChat(); });
  /* 消息定时拉取：只在「打开了对话」时查，1 分钟一次，只拉增量；页面切后台立刻停 */
  var msgTimer = null;
  function inChatView() {
    if (window.innerWidth <= 760) return document.body.classList.contains('chat-open');
    return !!curGid;
  }
  function startMsgPoll() {
    if (msgTimer) return;
    msgTimer = setInterval(function () {
      if (document.hidden) return;
      if (!inChatView() || !curGid) return;   /* 停在列表页就不查 */
      loadMsgs(false);
    }, 60000);
  }
  function stopMsgPoll() {
    if (msgTimer) { clearInterval(msgTimer); msgTimer = null; }
  }
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { stopMsgPoll(); return; }
    if (curGid) loadMsgs(false); else loadGroups();   /* 列表页只刷新群列表 */
    startMsgPoll();
  });
  window.addEventListener('focus', function () {
    if (curGid) loadMsgs(false);
    startMsgPoll();
  });
  startMsgPoll();

})();
</script>
<?php endif; ?>


<script src="sou.js?v=7"></script>
</body>
</html>
