<?php
/**
 * 学习机版 APK 上传（限账号 xiaoyi）。
 * 上传成功后自动读出包里的版本号，写进 update_pad.json，
 * 学习机版下次检查更新就会提示升级。
 */
require __DIR__ . '/db.php';
guard_origin();
require __DIR__ . '/axml.php';
ensure_schema();
start_session();
header('Content-Type: application/json; charset=utf-8');

function fail($msg) { echo json_encode(array('ok' => false, 'msg' => $msg), JSON_UNESCAPED_UNICODE); exit; }

$me = me();
if (!$me) fail('请先登录');
if ($me['username'] !== 'xiaoyi' && empty($me['is_admin'])) fail('只有 xiaoyi 可以上传');

if (!isset($_FILES['apk']) || $_FILES['apk']['error'] !== UPLOAD_ERR_OK) {
    $err = isset($_FILES['apk']['error']) ? $_FILES['apk']['error'] : -1;
    fail('没有收到文件（错误码 ' . $err . '），可能是文件超过服务器上传上限');
}

$f    = $_FILES['apk'];
$name = $f['name'];
$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
if ($ext !== 'apk') fail('只能上传 .apk 文件');
if ($f['size'] < 1024) fail('文件太小，不像安装包');
if ($f['size'] > 40 * 1024 * 1024) fail('文件太大（上限 40 MB）');

$tmp = $f['tmp_name'];
$fp  = @fopen($tmp, 'rb');
if (!$fp) fail('读不到上传的文件');
$magic = fread($fp, 2);
fclose($fp);
if ($magic !== 'PK') fail('这不是有效的 APK（不是 ZIP 结构）');

$info = apk_manifest_info($tmp);
/* 不限包名，方便以后放别的自制软件；
   包名和当前学习机版不一致时只提示一句（老用户覆盖安装会失败），不拦上传 */
$warn = '';
if (!empty($info['package']) && $info['package'] !== 'com.itcstalk.pad') {
    $warn = '这个包的包名是 ' . $info['package'] . '，和当前学习机版不一致，已装旧版的需要先卸载再装';
}
if (empty($info['versionCode']) && $info['versionCode'] !== '0') {
    // 解析失败也允许保存，但版本号记为时间戳，保证能触发更新
    $info['versionCode'] = (string)time();
}
if ($info['versionName'] === '') $info['versionName'] = (string)$info['versionCode'];

$target = __DIR__ . '/ITCSTalk-pad.apk';
$tmpTarget = __DIR__ . '/ITCSTalk-pad.uploading.apk';
if (!move_uploaded_file($tmp, $tmpTarget)) fail('保存失败，目录不可写');
@unlink($target);
if (!@rename($tmpTarget, $target)) fail('替换旧安装包失败');

$meta = array(
    'versionCode' => (int)$info['versionCode'],
    'versionName' => (string)$info['versionName'],
    'package'     => (string)$info['package'],
    'size'        => filesize($target),
    'time'        => time(),
    'url'         => 'https://mctalk.great-site.net/ITCSTalk-pad.apk'
);
@file_put_contents(__DIR__ . '/update_pad.json', json_encode($meta, JSON_UNESCAPED_UNICODE));

echo json_encode(array('ok' => true, 'info' => $meta, 'warn' => $warn), JSON_UNESCAPED_UNICODE);
