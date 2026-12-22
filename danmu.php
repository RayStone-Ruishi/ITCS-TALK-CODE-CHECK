<?php
/**
 * 弹幕接口（需登录，按 影片ID + 集号 分组，文件存储）
 *   danmu.php?act=list&vid=127729&ep=1&since=时间戳
 *   danmu.php?act=send&vid=127729&ep=1&text=xx&time=12.5&color=%23fff
 */
error_reporting(0);
require __DIR__ . '/db.php';
guard_origin();

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://mctalk.great-site.net');
header('Vary: Origin');
header('Cache-Control: no-store');

function out($code,$data,$msg){
    echo json_encode(array('code'=>$code,'msg'=>$msg,'data'=>$data), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

/* 必须登录，和聊天站共用同一个 session */
$me = me();
if (!$me) { out(0, null, '请先登录'); }
$uname = isset($me['username']) ? $me['username'] : '';
$ulevel = isset($me['level']) ? (int)$me['level'] : 1;

$DIR = __DIR__ . '/data/danmu';
if (!is_dir($DIR)) { @mkdir($DIR, 0755, true); }

$act = isset($_GET['act']) ? $_GET['act'] : 'list';
$vid = isset($_GET['vid']) ? preg_replace('/[^0-9]/','',$_GET['vid']) : '';
$ep  = isset($_GET['ep'])  ? preg_replace('/[^0-9]/','',$_GET['ep'])  : '1';
if ($vid === '') out(0,null,'缺少 vid');
if ($ep === '')  $ep = '1';

$file = $DIR . '/' . $vid . '_' . $ep . '.json';

function load_list($file){
    if (!is_file($file)) return array();
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') return array();
    $d = json_decode($raw, true);
    return is_array($d) ? $d : array();
}

if ($act === 'list') {
    $list = load_list($file);
    $since = isset($_GET['since']) ? intval($_GET['since']) : 0;
    if ($since > 0) {
        $o = array();
        foreach ($list as $x) { if (isset($x['ts']) && $x['ts'] > $since) $o[] = $x; }
        out(1, array('list'=>$o,'total'=>count($list)), 'ok');
    }
    out(1, array('list'=>$list,'total'=>count($list)), 'ok');
}

if ($act === 'send') {
    $text = isset($_GET['text']) ? trim($_GET['text']) : '';
    $time = isset($_GET['time']) ? floatval($_GET['time']) : 0;
    $color = isset($_GET['color']) ? preg_replace('/[^#0-9a-fA-F]/','',$_GET['color']) : '#ffffff';
    if ($text === '') out(0,null,'弹幕内容为空');
    if (function_exists('mb_substr')) { $text = mb_substr($text, 0, 60, 'UTF-8'); }
    else { $text = substr($text, 0, 180); }
    if ($color === '') $color = '#ffffff';

    $list = load_list($file);
    if (count($list) > 3000) { $list = array_slice($list, -3000); }
    $item = array(
        'text' => $text,
        'time' => round($time, 2),
        'color'=> $color,
        'user' => $uname,
        'lv'   => $ulevel,
        'ts'   => time(),
    );
    $list[] = $item;
    @file_put_contents($file, json_encode($list, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), LOCK_EX);
    out(1, $item, 'ok');
}

out(0,null,'未知操作');
