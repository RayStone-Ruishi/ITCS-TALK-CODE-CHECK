<?php
/**
 * 蜂鸟影院取证代理（服务端中转，绕开浏览器跨域限制）
 *   api.php?wd=关键词            搜索，返回片名 / 影片ID / 海报
 *   api.php?id=影片ID            返回集数列表 + 第 1 集 m3u8
 *   api.php?id=影片ID&n=集号      返回指定集的 m3u8
 *   api.php?id=影片ID&all=1      并行取回全部集的 m3u8
 */
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
/* 只允许本站来源（原来是 * 全开放） */
$__o = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
$__allow = array('https://mctalk.great-site.net', 'http://mctalk.great-site.net');
if ($__o !== '' && !in_array($__o, $__allow, true)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'msg' => 'cross-origin denied'));
    exit;
}
header('Access-Control-Allow-Origin: ' . ($__o !== '' ? $__o : 'https://mctalk.great-site.net'));
header('Vary: Origin');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

$BASE = 'https://www.gdzyxh.com';
$UA   = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

/**
 * 抓目标站页面。目标站播放页会间歇性返回 502 / 超时，
 * 这里做 3 次重试，任何一次拿到正常内容就用它。
 */
function http_get($url, $referer, $ua) {
    $body = '';
    for ($try = 0; $try < 3; $try++) {
        $body = http_get_once($url, $referer, $ua);
        $len = strlen($body);
        /* 正常页面都是几十 KB；太短说明是 502 页、验证页或空响应 */
        if ($len > 3000 && strpos($body, 'player_aaaa') !== false) return $body;
        if ($len > 3000 && strpos($body, 'voddetail') !== false) return $body;
        if ($len > 3000 && strpos($body, 'stui-vodlist') !== false) return $body;
        if ($try < 2) usleep(300000);
    }
    return $body;
}

function http_get_once($url, $referer, $ua) {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_REFERER        => $referer,
            CURLOPT_ENCODING       => '',
            CURLOPT_COOKIE         => '_antispider=verified',
        ));
        $r = curl_exec($ch);
        curl_close($ch);
        return $r === false ? '' : $r;
    }
    $ctx = stream_context_create(array(
        'http' => array(
            'method' => 'GET',
            'timeout' => 12,
            'header' => "User-Agent: " . $ua . "\r\nReferer: " . $referer . "\r\nCookie: _antispider=verified\r\n",
            'ignore_errors' => true,
        ),
        'ssl' => array('verify_peer' => false, 'verify_peer_name' => false),
    ));
    $r = @file_get_contents($url, false, $ctx);
    return $r === false ? '' : $r;
}

/** 从播放页 HTML 中提取 m3u8 */
function parse_m3u8($html) {
    if ($html !== '' && preg_match('/player_aaaa\s*=\s*(\{.*?\})\s*<\/script>/s', $html, $m)) {
        $cfg = json_decode($m[1], true);
        if (is_array($cfg) && !empty($cfg['url'])) {
            return array(
                'm3u8'    => $cfg['url'],
                'from'    => isset($cfg['from']) ? $cfg['from'] : '',
                'encrypt' => isset($cfg['encrypt']) ? $cfg['encrypt'] : null,
            );
        }
    }
    return array('m3u8' => '', 'from' => '', 'encrypt' => null);
}

/** 从播放页 HTML 中提取集数（默认线路 sid=1） */
function parse_eps($html, $id) {
    $eps = array();
    if ($html !== '' && preg_match_all('#/vodplay/' . preg_quote($id, '#') . '-1-(\d+)\.html#', $html, $m)) {
        foreach ($m[1] as $v) { $eps[] = intval($v); }
        $eps = array_values(array_unique($eps));
        sort($eps);
    }
    return $eps;
}

$wd  = isset($_GET['wd'])  ? trim($_GET['wd'])  : '';
$id  = isset($_GET['id'])  ? trim($_GET['id'])  : '';
$n   = isset($_GET['n'])   ? intval($_GET['n']) : 1;
$all = isset($_GET['all']) ? intval($_GET['all']) : 0;

/* ================= 取单片（含集数 / 指定集 / 全部集） ================= */
if ($id !== '' && preg_match('/^\d+$/', $id)) {
    $firstPlay = $BASE . '/vodplay/' . $id . '-1-1.html';
    $detail    = $BASE . '/voddetail/' . $id . '.html';
    $firstHtml = http_get($firstPlay, $detail, $UA);
    $eps       = parse_eps($firstHtml, $id);
    if (!$eps) { $eps = array(1); }

    /* --- 一次取回多集（顺序抓，避免并发超时） --- */
    if ($all === 1) {
        @set_time_limit(25);
        $from = isset($_GET['from']) ? max(1, intval($_GET['from'])) : 1;
        $to   = isset($_GET['to'])   ? max($from, intval($_GET['to'])) : $from + 7; // 默认一次 8 集
        $items = array();
        $useEps = array();
        foreach ($eps as $e) { if ($e >= $from && $e <= $to) $useEps[] = $e; }
        if (!$useEps) $useEps = array_slice($eps, 0, 8);
        foreach ($useEps as $e) {
            $html = ($e === 1) ? $firstHtml : http_get($BASE . '/vodplay/' . $id . '-1-' . $e . '.html', $detail, $UA);
            $info = parse_m3u8($html);
            $items[] = array(
                'n'    => $e,
                'm3u8' => $info['m3u8'],
                'from' => $info['from'],
                'play' => $BASE . '/vodplay/' . $id . '-1-' . $e . '.html',
            );
            if (function_exists('flush')) { @flush(); }
        }
        echo json_encode(array(
            'code'   => 1,
            'id'     => $id,
            'eps'    => $eps,
            'total'  => count($eps),
            'from'   => $from,
            'to'     => $to,
            'detail' => $detail,
            'items'  => $items,
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /* --- 指定集 / 第 1 集 --- */
    $want = ($n >= 1) ? $n : 1;
    $play = $BASE . '/vodplay/' . $id . '-1-' . $want . '.html';
    $html = ($want === 1) ? $firstHtml : http_get($play, $detail, $UA);
    $info = parse_m3u8($html);

    echo json_encode(array(
        'code'   => $info['m3u8'] ? 1 : 0,
        'id'     => $id,
        'n'      => $want,
        'eps'    => $eps,
        'total'  => count($eps),
        'detail' => $detail,
        'play'   => $play,
        'm3u8'   => $info['m3u8'],
        'from'   => $info['from'],
        'encrypt'=> $info['encrypt'],
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ================= 搜索 ================= */
if ($wd === '') {
    echo json_encode(array('code' => 0, 'msg' => '缺少参数：wd 搜索关键词，或 id 影片ID', 'list' => array()), JSON_UNESCAPED_UNICODE);
    exit;
}

$url = $BASE . '/index.php/ajax/suggest?mid=1&wd=' . urlencode($wd) . '&limit=30';
$raw = http_get($url, $BASE . '/', $UA);
$data = json_decode($raw, true);

if (is_array($data) && isset($data['list']) && is_array($data['list'])) {
    $list = array();
    foreach ($data['list'] as $x) {
        $list[] = array(
            'id'   => isset($x['id']) ? $x['id'] : '',
            'name' => isset($x['name']) ? $x['name'] : '',
            'pic'  => isset($x['pic']) ? $x['pic'] : '',
        );
    }
    echo json_encode(array(
        'code'  => 1,
        'total' => isset($data['total']) ? $data['total'] : count($list),
        'src'   => $url,
        'list'  => $list,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* 接口不可用时回退解析搜索页 */
$html = http_get($BASE . '/vodsearch/-------------?wd=' . urlencode($wd) . '&page=1', $BASE . '/', $UA);
$list = array();
if ($html !== '' && preg_match_all('/<a class="stui-vodlist__thumb[^"]*"\s+href="\/voddetail\/(\d+)\.html"\s+title="([^"]*)"\s+data-original="([^"]*)"/s', $html, $mm, PREG_SET_ORDER)) {
    foreach ($mm as $x) { $list[] = array('id' => $x[1], 'name' => $x[2], 'pic' => $x[3]); }
}
echo json_encode(array(
    'code'  => $list ? 1 : 0,
    'total' => count($list),
    'src'   => $BASE . '/vodsearch/-------------?wd=' . urlencode($wd),
    'list'  => $list,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
