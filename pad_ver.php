<?php
/**
 * 学习机版的版本信息 + 当前登录用户能不能上传。
 */
require __DIR__ . '/db.php';
guard_origin();
ensure_schema();
start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$me  = me();
$can = $me && ($me['username'] === 'xiaoyi' || !empty($me['is_admin']));

$info = array('versionCode' => 0, 'versionName' => '', 'size' => 0, 'time' => 0, 'package' => '');
$f = __DIR__ . '/update_pad.json';
if (is_file($f)) {
    $j = json_decode(@file_get_contents($f), true);
    if (is_array($j)) $info = array_merge($info, $j);
}
$apk = __DIR__ . '/ITCSTalk-pad.apk';
if (is_file($apk)) {
    $info['size'] = filesize($apk);
    if (empty($info['time'])) $info['time'] = filemtime($apk);
}

echo json_encode(array(
    'ok'        => true,
    'canUpload' => (bool)$can,
    'who'       => $me ? $me['username'] : '',
    'info'      => $info
), JSON_UNESCAPED_UNICODE);
