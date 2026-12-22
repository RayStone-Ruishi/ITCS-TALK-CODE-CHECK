<?php
/**
 * App 版本检测接口。
 *   手机版：new.php
 *   学习机版：new.php?pad=1
 * 服务器本地维护 update.json / update_pad.json，改版本号即可推送更新。
 */
/* 只允许本站来源（同源请求不带 Origin，照常放行） */
$__o = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
if ($__o !== '' && !in_array($__o, array('https://mctalk.great-site.net','http://mctalk.great-site.net'), true)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'msg' => 'cross-origin denied'));
    exit;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');

$pad = isset($_GET['pad']) && $_GET['pad'] == '1';
$file = __DIR__ . ($pad ? '/update_pad.json' : '/update.json');

$out = array(
    'versionCode' => 0,
    'versionName' => '',
    'url'         => 'https://mctalk.great-site.net/' . ($pad ? 'ITCSTalk-pad.apk' : 'ITCSTalk.apk'),
    'notes'       => ''
);

if (is_file($file)) {
    $j = json_decode(@file_get_contents($file), true);
    if (is_array($j)) {
        if (isset($j['versionCode'])) $out['versionCode'] = (int)$j['versionCode'];
        if (!empty($j['versionName'])) $out['versionName'] = (string)$j['versionName'];
        if (!empty($j['url'])) $out['url'] = (string)$j['url'];
        if (!empty($j['notes'])) $out['notes'] = (string)$j['notes'];
    }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
