<?php
/**
 * YYMC 联机信令 + 房间列表
 *
 * 请求策略（按老师要求压到最低）：
 *   - 房间列表 act=list：只在「多人游戏」界面里调，进入时 1 次，之后每分钟 1 次
 *   - 房主开房 act=host：1 次；之后每分钟心跳 1 次
 *   - 握手 act=poll：只在正在连接的那几十秒里轮询，连上就停
 *   - 其他页面：不发任何请求
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

const SIG_TTL         = 40;
const SIG_MAX_PAYLOAD = 9000;
const SIG_MAX_ROOM    = 400;
const SIG_MAX_BODY    = 20000;
const ROOM_TTL        = 90;

function out(array $a, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

$dir = __DIR__ . '/data';
if (!is_dir($dir)) {
    @mkdir($dir, 0775, true);
}
$dbFile = $dir . '/game-signal.sqlite';

try {
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 4000');
    $pdo->exec("CREATE TABLE IF NOT EXISTS game_signals (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        room       TEXT NOT NULL,
        from_id    TEXT NOT NULL,
        to_id      TEXT NOT NULL,
        kind       TEXT NOT NULL,
        payload    TEXT NOT NULL DEFAULT '',
        created_at INTEGER NOT NULL
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gs_room_to ON game_signals(room, to_id)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS game_rooms (
        code    TEXT PRIMARY KEY,
        name    TEXT NOT NULL DEFAULT '',
        players INTEGER NOT NULL DEFAULT 1,
        max     INTEGER NOT NULL DEFAULT 4,
        beat_at INTEGER NOT NULL
    )");
} catch (Throwable $e) {
    out(['ok' => false, 'msg' => 'database_unavailable'], 500);
}

$raw  = file_get_contents('php://input');
$body = [];
if ($raw !== false && $raw !== '') {
    if (strlen($raw) > SIG_MAX_BODY) {
        out(['ok' => false, 'msg' => 'body_too_large'], 413);
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $body = $decoded;
    }
}

$act   = isset($_GET['act']) ? (string)$_GET['act'] : (isset($body['act']) ? (string)$body['act'] : '');
$room  = isset($body['room']) ? (string)$body['room'] : (isset($_GET['room']) ? (string)$_GET['room'] : '');
$from  = isset($body['from']) ? (string)$body['from'] : '';
$to    = isset($body['to']) ? (string)$body['to'] : '';
$kind  = isset($body['kind']) ? (string)$body['kind'] : '';
$after = isset($body['after']) ? (int)$body['after'] : 0;

$room = strtoupper(trim($room));
$now  = time();

/* ---------------- 房间列表（进入 1 次，之后每分钟 1 次） ---------------- */
if ($act === 'list') {
    try {
        $pdo->prepare('DELETE FROM game_rooms WHERE beat_at < ?')->execute([$now - ROOM_TTL]);
        $rows = $pdo->query('SELECT code, name, players, max FROM game_rooms ORDER BY beat_at DESC LIMIT 20')
            ->fetchAll();
    } catch (Throwable $e) {
        out(['ok' => false, 'msg' => 'read_failed'], 500);
    }
    if (isset($_GET['html'])) {
        header('Content-Type: text/html; charset=utf-8');
        $n = count($rows);
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>YYMC 在线房间</title><style>body{font:15px/1.7 system-ui;margin:0;padding:20px;background:#0b0f14;color:#dfe7ef}';
        echo 'h1{font-size:18px;margin:0 0 4px}.m{opacity:.6;font-size:12px;margin-bottom:16px}';
        echo 'table{width:100%;border-collapse:collapse;font-size:14px}th,td{padding:8px 6px;text-align:left;border-bottom:1px solid #1d2731}';
        echo 'th{color:#8fa6bb;font-weight:400;font-size:12px}.c{color:#3fa9f5;font-weight:700}.e{opacity:.5;text-align:center;padding:24px}</style>';
        echo '<h1>YYMC 在线房间</h1><div class="m">共 <b class="c">' . $n . '</b> 个房间 · ' . date('H:i:s') . ' 更新</div>';
        if ($n) {
            echo '<table><tr><th>邀请码</th><th>房主</th><th>人数</th></tr>';
            foreach ($rows as $r) {
                echo '<tr><td class="c">' . htmlspecialchars($r['code']) . '</td><td>'
                    . htmlspecialchars($r['name'] ?: '房主') . '</td><td>'
                    . (int)$r['players'] . ' / ' . (int)$r['max'] . '</td></tr>';
            }
            echo '</table>';
        } else {
            echo '<div class="e">现在没有房间<br><small>有人在游戏里开房后，这里就会出现</small></div>';
        }
        echo '<div class="m" style="margin-top:16px">刷新页面看最新状态</div>';
        exit;
    }
    out(['ok' => true, 'rooms' => $rows, 'now' => $now]);
}

/* ---------------- 房主注册 / 每分钟心跳 ---------------- */
if ($act === 'host') {
    if (!preg_match('/^[A-Z0-9]{4,12}$/', $room)) {
        out(['ok' => false, 'msg' => 'bad_room']);
    }
    $name    = isset($body['name']) ? mb_substr((string)$body['name'], 0, 24) : '';
    $players = isset($body['players']) ? max(1, min(4, (int)$body['players'])) : 1;
    try {
        $pdo->prepare('INSERT INTO game_rooms (code, name, players, max, beat_at) VALUES (?, ?, ?, 4, ?)
                       ON CONFLICT(code) DO UPDATE SET name = excluded.name,
                         players = excluded.players, beat_at = excluded.beat_at')
            ->execute([$room, $name, $players, $now]);
    } catch (Throwable $e) {
        out(['ok' => false, 'msg' => 'write_failed'], 500);
    }
    out(['ok' => true, 'now' => $now]);
}

/* ---------------- 房主下线 ---------------- */
if ($act === 'bye') {
    if ($room) {
        $pdo->prepare('DELETE FROM game_rooms WHERE code = ?')->execute([$room]);
    }
    out(['ok' => true]);
}

/* ---------------- 发送一条信令 ---------------- */
if ($act === 'send') {
    $payload = isset($body['payload']) ? (string)$body['payload'] : '';
    if (!preg_match('/^[A-Z0-9]{4,12}$/', $room)) {
        out(['ok' => false, 'msg' => 'bad_room']);
    }
    if (!preg_match('/^[a-z0-9]{1,24}$/i', $from) || !preg_match('/^[a-z0-9]{1,24}$/i', $to)) {
        out(['ok' => false, 'msg' => 'bad_peer']);
    }
    if (!in_array($kind, ['join', 'offer', 'answer', 'ice', 'leave', 'bye', 'reject'], true)) {
        out(['ok' => false, 'msg' => 'bad_kind']);
    }
    if (strlen($payload) > SIG_MAX_PAYLOAD) {
        out(['ok' => false, 'msg' => 'payload_too_large']);
    }
    try {
        $pdo->prepare('INSERT INTO game_signals (room, from_id, to_id, kind, payload, created_at)
                       VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$room, $from, $to, $kind, $payload, $now]);
        $st = $pdo->prepare('SELECT COUNT(*) AS c FROM game_signals WHERE room = ?');
        $st->execute([$room]);
        if ((int)$st->fetch()['c'] > SIG_MAX_ROOM) {
            $pdo->prepare('DELETE FROM game_signals WHERE room = ? AND id NOT IN
                           (SELECT id FROM game_signals WHERE room = ? ORDER BY id DESC LIMIT ?)')
                ->execute([$room, $room, SIG_MAX_ROOM]);
        }
    } catch (Throwable $e) {
        out(['ok' => false, 'msg' => 'write_failed'], 500);
    }
    out(['ok' => true]);
}

/* ---------------- 拉取信令（只在握手期用） ---------------- */
if ($act === 'poll') {
    if (!preg_match('/^[A-Z0-9]{4,12}$/', $room)) {
        out(['ok' => false, 'msg' => 'bad_room']);
    }
    if (!preg_match('/^[a-z0-9]{1,24}$/i', $to)) {
        out(['ok' => false, 'msg' => 'bad_peer']);
    }
    try {
        $st = $pdo->prepare('SELECT id, from_id, kind, payload FROM game_signals
                             WHERE room = ? AND to_id = ? AND id > ?
                             ORDER BY id ASC LIMIT 40');
        $st->execute([$room, $to, $after]);
        $items = [];
        $last  = $after;
        foreach ($st->fetchAll() as $r) {
            $last    = max($last, (int)$r['id']);
            $items[] = ['id' => (int)$r['id'], 'from' => $r['from_id'], 'kind' => $r['kind'], 'payload' => $r['payload']];
        }
        $pdo->prepare('DELETE FROM game_signals WHERE created_at < ?')->execute([$now - SIG_TTL]);
    } catch (Throwable $e) {
        out(['ok' => false, 'msg' => 'read_failed'], 500);
    }
    out(['ok' => true, 'items' => $items, 'last' => $last]);
}

out(['ok' => false, 'msg' => 'unknown_act'], 400);
