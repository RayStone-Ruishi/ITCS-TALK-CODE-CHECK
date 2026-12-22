<?php
/**
 * 观影记录同步（按用户分文件）
 *   watchdata/<uid>.json  只存「上次看到第几集」+ 时间戳，最多 60 条
 *   GET  watch.php?act=get   取自己的全部记录（进搜索页时请求一次）
 *   POST watch.php?act=set   {"id":"影片id","ep":17,"name":"剧名"}  切集/离开播放页时发
 */
require __DIR__ . '/db.php';
guard_origin();
ensure_schema();
start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$me = me();
if (!$me) { echo json_encode(array('ok' => false)); exit; }

$uid  = (int)$me['id'];
$dir  = __DIR__ . '/watchdata';
if (!is_dir($dir)) @mkdir($dir, 0755, true);
$file = $dir . '/' . $uid . '.json';

$act = isset($_GET['act']) ? $_GET['act'] : 'get';

if ($act === 'set') {
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { echo json_encode(array('ok' => false, 'msg' => 'bad body')); exit; }

    $id   = isset($in['id']) ? trim((string)$in['id']) : '';
    $ep   = isset($in['ep']) ? (int)$in['ep'] : 0;
    $name = isset($in['name']) ? (string)$in['name'] : '';
    if ($id === '' || $ep <= 0) { echo json_encode(array('ok' => false, 'msg' => 'bad args')); exit; }

    $data = array('v' => 1, 'items' => array());
    if (is_file($file)) {
        $j = json_decode(@file_get_contents($file), true);
        if (is_array($j) && isset($j['items']) && is_array($j['items'])) $data = $j;
    }
    $data['items'][$id] = array('ep' => $ep, 'name' => $name, 'ts' => time());

    if (count($data['items']) > 30) {
        uasort($data['items'], function ($a, $b) {
            return (isset($b['ts']) ? $b['ts'] : 0) - (isset($a['ts']) ? $a['ts'] : 0);
        });
        $data['items'] = array_slice($data['items'], 0, 30, true);
    }
    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    echo json_encode(array('ok' => true));
    exit;
}

if ($act === 'del') {
    $in = json_decode(file_get_contents('php://input'), true);
    $id = is_array($in) && isset($in['id']) ? trim((string)$in['id']) : '';
    if ($id === '') { echo json_encode(array('ok' => false)); exit; }
    if (is_file($file)) {
        $j = json_decode(@file_get_contents($file), true);
        if (is_array($j) && isset($j['items']) && isset($j['items'][$id])) {
            unset($j['items'][$id]);
            @file_put_contents($file, json_encode($j, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }
    echo json_encode(array('ok' => true));
    exit;
}

$items = array();
if (is_file($file)) {
    $j = json_decode(@file_get_contents($file), true);
    if (is_array($j) && isset($j['items'])) $items = $j['items'];
}
echo json_encode(array('ok' => true, 'items' => $items), JSON_UNESCAPED_UNICODE);
