<?php
/**
 * ITCS-Talk · 公共配置与数据层（SQLite · 群聊版）
 */

define('SITE_NAME', 'ITCS-Talk');
define('KEEP_DAYS', 14);
define('FILE_KEEP_MIN', 10);
define('DAILY_POINTS', 50);
define('UPLOAD_COST', 5);
define('DATA_DIR', __DIR__ . '/data/');
define('DB_FILE', DATA_DIR . 'itcstalk.sqlite');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', 'uploads/');
define('MAX_UPLOAD', 6 * 1024 * 1024);

/* ===== 换域名只需要改这一行，然后各接口的跨域校验会全跟着变 ===== */
define('SITE_ORIGIN', 'https://mctalk.great-site.net');

/**
 * 接口跨域保护：只认自己站点的来源。
 * - 同源请求（浏览器不带 Origin）照常放行
 * - 带了 Origin 但不是自己的域名 → 403，不允许别的网站来调接口
 */
function guard_origin() {
    $o = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
    if ($o === '') return;
    $ok = array(SITE_ORIGIN, 'http://mctalk.great-site.net');
    if (!in_array($o, $ok, true)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => false, 'msg' => 'cross-origin denied'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Access-Control-Allow-Origin: ' . SITE_ORIGIN);
    header('Vary: Origin');
}

date_default_timezone_set('Asia/Shanghai');

function db() {
    static $pdo = null;
    if ($pdo === null) {
        if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0755, true);
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    return $pdo;
}

function table_has_col($table, $col) {
    $rows = db()->query('PRAGMA table_info(' . $table . ')')->fetchAll();
    foreach ($rows as $r) {
        if ($r['name'] === $col) return true;
    }
    return false;
}

function ensure_schema() {
    static $done = false;
    if ($done) return;
    $done = true;
    $pdo = db();

    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        pass_hash TEXT NOT NULL,
        level INTEGER NOT NULL DEFAULT 1,
        status TEXT NOT NULL DEFAULT 'pending',
        is_admin INTEGER NOT NULL DEFAULT 0,
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        last_seen TEXT
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS groups (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        level INTEGER NOT NULL DEFAULT 1,
        owner_id INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS group_members (
        group_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        PRIMARY KEY (group_id, user_id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        group_id INTEGER NOT NULL DEFAULT 1,
        user_id INTEGER NOT NULL,
        level INTEGER NOT NULL DEFAULT 1,
        kind TEXT NOT NULL DEFAULT 'text',
        body TEXT,
        file_name TEXT NOT NULL DEFAULT '',
        file_path TEXT NOT NULL DEFAULT '',
        file_size INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL
    )");

    if (!table_has_col('groups', 'secret')) {
        $pdo->exec("ALTER TABLE groups ADD COLUMN secret INTEGER NOT NULL DEFAULT 0");
    }
    if (!table_has_col('messages', 'group_id')) {
        $pdo->exec("ALTER TABLE messages ADD COLUMN group_id INTEGER NOT NULL DEFAULT 1");
    }

    if (!table_has_col('users', 'points')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN points INTEGER NOT NULL DEFAULT 50");
    }
    if (!table_has_col('users', 'bonus_date')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN bonus_date TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('users', 'streak')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN streak INTEGER NOT NULL DEFAULT 0");
    }
    if (!table_has_col('users', 'avatar')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN avatar TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('users', 'nickname')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN nickname TEXT NOT NULL DEFAULT ''");
        $pdo->exec("UPDATE users SET nickname = username WHERE nickname = ''");
    }
    if (!table_has_col('users', 'html_file')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN html_file TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('users', 'html_expire')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN html_expire TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('groups', 'kind')) {
        $pdo->exec("ALTER TABLE groups ADD COLUMN kind TEXT NOT NULL DEFAULT 'group'");
    }
    if (!table_has_col('messages', 'expire_at')) {
        $pdo->exec("ALTER TABLE messages ADD COLUMN expire_at TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('messages', 'pinned')) {
        $pdo->exec("ALTER TABLE messages ADD COLUMN pinned INTEGER NOT NULL DEFAULT 0");
    }
    if (!table_has_col('groups', 'avatar')) {
        $pdo->exec("ALTER TABLE groups ADD COLUMN avatar TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('groups', 'intro')) {
        $pdo->exec("ALTER TABLE groups ADD COLUMN intro TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('users', 'bio')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN bio TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('users', 'mute_until')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN mute_until TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('users', 'ban_until')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN ban_until TEXT NOT NULL DEFAULT ''");
    }
    if (!table_has_col('users', 'can_movie')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN can_movie INTEGER NOT NULL DEFAULT 1");
    }
    if (!table_has_col('users', 'can_music')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN can_music INTEGER NOT NULL DEFAULT 1");
    }
    if (!table_has_col('users', 'is_ai')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN is_ai INTEGER NOT NULL DEFAULT 0");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS votes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        msg_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        opt INTEGER NOT NULL,
        created_at TEXT NOT NULL,
        UNIQUE(msg_id, user_id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS signals (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        from_id INTEGER NOT NULL,
        to_id INTEGER NOT NULL,
        kind TEXT NOT NULL,
        payload TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sig_to ON signals(to_id)");

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_msg_group ON messages(group_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_msg_created ON messages(created_at)");

    $cnt = (int)$pdo->query("SELECT COUNT(*) AS c FROM groups")->fetch()['c'];
    if ($cnt === 0) {
        $pdo->prepare("INSERT INTO groups (name, level, owner_id, created_at)
                       VALUES (?, 1, 0, datetime('now','+8 hours'))")->execute(array('大厅'));
    }

    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0755, true);

    if (!is_file(DATA_DIR . '.htaccess')) {
        @file_put_contents(DATA_DIR . '.htaccess',
            "Options -Indexes\n<FilesMatch \"\\.(sqlite|sqlite3|db)$\">\n  Deny from all\n</FilesMatch>\n");
    }
    if (!is_file(UPLOAD_DIR . '.htaccess')) {
        @file_put_contents(UPLOAD_DIR . '.htaccess',
            "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5)$\">\n  Deny from all\n</FilesMatch>\n");
    }
}

function start_session() {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(array(
            'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        ));
        session_name('itcstalk');
        session_start();
    }
}

function me() {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    $st = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $st->execute(array($_SESSION['uid']));
    $u = $st->fetch();
    if (!$u || $u['status'] !== 'active') { $_SESSION = array(); return null; }
    return daily_bonus($u);
}

function nick($u) {
    if (!is_array($u)) return '';
    return (!empty($u['nickname'])) ? $u['nickname'] : (isset($u['username']) ? $u['username'] : '');
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function cleanup_old() {
    /* 每小时最多跑一次，保证到期消息一定会被真删（不是前端隐藏） */
    $stamp = __DIR__ . '/data/.cleanup_stamp';
    $now = time();
    $last = is_file($stamp) ? (int)@file_get_contents($stamp) : 0;
    if ($now - $last < 3600) return;
    @file_put_contents($stamp, (string)$now);
    try {
        $limit = date('Y-m-d H:i:s', time() - KEEP_DAYS * 86400);
        $st = db()->prepare("SELECT file_path FROM messages WHERE created_at < ? AND file_path <> ''");
        $st->execute(array($limit));
        foreach ($st->fetchAll() as $row) {
            $f = UPLOAD_DIR . basename($row['file_path']);
            if (is_file($f)) @unlink($f);
        }
        db()->prepare('DELETE FROM messages WHERE created_at < ? AND pinned = 0')->execute(array($limit));
    } catch (Exception $e) {}
}

/** 云空间文件到期就真删：有 expire_at 按它，没有就按上传后 10 分钟 */
function cleanup_files() {
    try {
        $st = db()->prepare("SELECT id, file_path FROM messages
            WHERE file_path <> ''
              AND (
                (expire_at <> '' AND expire_at < datetime('now','+8 hours'))
                OR
                (expire_at = '' AND created_at < datetime('now','+8 hours','-" . FILE_KEEP_MIN . " minutes'))
              )");
        $st->execute();
        $rows = $st->fetchAll();
        foreach ($rows as $row) {
            $f = UPLOAD_DIR . basename($row['file_path']);
            if (is_file($f)) @unlink($f);
            db()->prepare('UPDATE messages SET file_path = "" WHERE id = ?')->execute(array((int)$row['id']));
        }
    } catch (Exception $e) {}
}

/** 每天首次访问送 50 积分；连续签到每满 7 天额外 +100 */
function daily_bonus($u) {
    $today = date('Y-m-d');
    if (isset($u['bonus_date']) && $u['bonus_date'] === $today) return $u;
    try {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $streak = (isset($u['bonus_date']) && $u['bonus_date'] === $yesterday)
            ? ((int)$u['streak'] + 1) : 1;
        $bonus = DAILY_POINTS;
        if ($streak % 7 === 0) $bonus += 100;
        db()->prepare('UPDATE users SET points = points + ?, bonus_date = ?, streak = ? WHERE id = ?')
            ->execute(array($bonus, $today, $streak, (int)$u['id']));
        $st = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $st->execute(array((int)$u['id']));
        $fresh = $st->fetch();
        return $fresh ? $fresh : $u;
    } catch (Exception $e) {
        return $u;
    }
}

function cleanup_html() {
    try {
        $rows = db()->query("SELECT id, html_file FROM users
            WHERE html_file <> '' AND html_expire <> ''
              AND html_expire < datetime('now','+8 hours')")->fetchAll();
        foreach ($rows as $r) {
            $f = __DIR__ . '/html/' . basename($r['html_file']);
            if (is_file($f)) @unlink($f);
            db()->prepare("UPDATE users SET html_file = '', html_expire = '' WHERE id = ?")->execute(array((int)$r['id']));
        }
    } catch (Exception $e) {}
}

function level_name($lv) {
    $map = array(1 => '一级', 2 => '二级', 3 => '三级', 4 => '四级');
    return isset($map[$lv]) ? $map[$lv] : ('Lv.' . $lv);
}

function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** 当前用户能看到的群：普通群按等级；私聊只给自己参与的那几个 */
function my_groups($u) {
    $lv = (int)$u['level'];
    $st = db()->prepare("SELECT g.*,
            (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id) AS members,
            (SELECT body FROM messages m WHERE m.group_id = g.id ORDER BY m.id DESC LIMIT 1) AS last_body,
            (SELECT kind FROM messages m WHERE m.group_id = g.id ORDER BY m.id DESC LIMIT 1) AS last_kind,
            (SELECT created_at FROM messages m WHERE m.group_id = g.id ORDER BY m.id DESC LIMIT 1) AS last_at
        FROM groups g
        WHERE (
                (g.kind = 'group' AND g.secret = 0 AND g.level <= ?)
             OR EXISTS (
                    SELECT 1 FROM group_members gm2 WHERE gm2.group_id = g.id AND gm2.user_id = ?
                )
              )
        ORDER BY COALESCE(last_at, g.created_at) DESC");
    $st->execute(array($lv, (int)$u['id']));
    return $st->fetchAll();
}

/** 该用户能否进入某群 */
function can_enter($u, $gid) {
    $st = db()->prepare('SELECT * FROM groups WHERE id = ? LIMIT 1');
    $st->execute(array($gid));
    $g = $st->fetch();
    if (!$g) return null;
    if ((int)$g['level'] > (int)$u['level']) return null;
    /* 私密群：只有被拉进群的人才能进 */
    if (!empty($g['secret'])) {
        $m = db()->prepare('SELECT 1 FROM group_members WHERE group_id = ? AND user_id = ? LIMIT 1');
        $m->execute(array($gid, (int)$u['id']));
        if (!$m->fetchColumn()) return null;
    }
    return $g;
}
