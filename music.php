<?php
require __DIR__ . '/db.php';
if (isset($__me['can_music']) && (int)$__me['can_music'] === 0) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<body style="margin:0;height:100vh;display:flex;align-items:center;justify-content:center;background:#0d1117;color:#e6edf3;font-family:-apple-system,sans-serif;text-align:center">'
       . '<div><h2 style="margin:0 0 10px">没有权限</h2><p style="color:#8b949e;font-size:13px">管理员已关闭你的音乐权限</p>'
       . '<p><a href="/index.php" style="color:#4c9aff">返回聊天</a></p></div></body>';
    exit;
}

guard_origin();
$__me = me();
$__name = $__me && isset($__me['username']) ? $__me['username'] : '';
$SHARE_ID = isset($_GET['s']) ? trim($_GET['s']) : '';
/* 分享链接（带 s 参数）允许未登录直接听；普通搜索页需要登录 */
if (!$__me && $SHARE_ID === '') { header('Location: /index.php'); exit; }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$ACT = isset($_GET['act']) ? $_GET['act'] : '';
$SRC = isset($_GET['src']) ? $_GET['src'] : '163';
if ($SRC !== 'kuwo' && $SRC !== '163') $SRC = '163';

function oiapi_post($path, $payload) {
    $ch = curl_init('https://oiapi.net' . $path);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36');
    $r = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($r === false || $r === '') return array('code' => -1, 'message' => '请求失败 ' . $err);
    $d = json_decode($r, true);
    if (!is_array($d)) return array('code' => -1, 'message' => '返回格式异常');
    return $d;
}

function url_ok($u) {
    if ($u === '') return false;
    $ch = curl_init($u);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36');
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code >= 200 && $code < 400;
}
function kuwo_url_ok($u) {
    if ($u === '') return false;
    $ch = curl_init($u);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36');
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code >= 200 && $code < 400;
}

/* ---------- 搜索 ---------- */
if ($ACT === 'search') {
    header('Content-Type: application/json; charset=utf-8');
    $kw = isset($_GET['kw']) ? trim($_GET['kw']) : '';
    if ($kw === '') { echo json_encode(array('code' => -1, 'message' => '请输入歌名')); exit; }
    set_time_limit(28);
    $items = array();

    if ($SRC === 'kuwo') {
        /* 酷我：搜索只给歌曲信息，播放地址点播时再取 */
        $d = oiapi_post('/api/Kuwo', array('msg' => $kw));
        if (isset($d['data']['items']) && is_array($d['data']['items'])) {
            $idx = 0;
            foreach ($d['data']['items'] as $it) {
                $idx++;
                $items[] = array(
                    'id'     => isset($it['rid']) ? (string)$it['rid'] : '',
                    'name'   => isset($it['song']) ? (string)$it['song'] : '',
                    'singer' => isset($it['singer']) ? (string)$it['singer'] : '',
                    'pic'    => isset($it['picture']) ? (string)$it['picture'] : '',
                    'url'    => '',
                    'kw'     => $kw,
                    'n'      => $idx
                );
            }
        }
    } else {
        /* 网易云：搜索结果直接带播放地址 */
        $d = oiapi_post('/api/Music_163', array('name' => $kw));
        if (isset($d['data']['items']) && is_array($d['data']['items'])) {
            foreach ($d['data']['items'] as $it) {
                $sg = '';
                if (isset($it['singers'][0]['name'])) $sg = $it['singers'][0]['name'];
                elseif (isset($it['singer'])) $sg = $it['singer'];
                $items[] = array(
                    'id'     => isset($it['id']) ? (string)$it['id'] : '',
                    'name'   => isset($it['name']) ? (string)$it['name'] : '',
                    'singer' => (string)$sg,
                    'pic'    => isset($it['picurl']) ? (string)$it['picurl'] : '',
                    'url'    => isset($it['url']) ? preg_replace('#^http://#', 'https://', (string)$it['url']) : ''
                );
            }
        }
    }

    echo json_encode(array('code' => 0, 'src' => $SRC, 'total' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- 取播放地址 ---------- */
if ($ACT === 'stream') {
    header('Content-Type: application/json; charset=utf-8');
    set_time_limit(28);

    if ($SRC === 'kuwo') {
        $kw = isset($_GET['kw']) ? trim($_GET['kw']) : '';
        $n  = isset($_GET['n']) ? max(1, (int)$_GET['n']) : 1;
        if ($kw === '') { echo json_encode(array('code' => -1, 'message' => '缺少歌名')); exit; }
        $d = oiapi_post('/api/Kuwo', array('msg' => $kw, 'n' => $n));
        $dt = isset($d['data']) && is_array($d['data']) ? $d['data'] : array();
        $url = isset($dt['url']) ? (string)$dt['url'] : '';
        /* 酷我高音质直链常被拒(410)，探测一下，不行就换低音质再取一次 */
        if ($url !== '' && !kuwo_url_ok($url)) {
            $d2 = oiapi_post('/api/Kuwo', array('msg' => $kw, 'n' => $n, 'br' => 48));
            $dt2 = isset($d2['data']) && is_array($d2['data']) ? $d2['data'] : array();
            $u2 = isset($dt2['url']) ? (string)$dt2['url'] : '';
            if ($u2 !== '' && kuwo_url_ok($u2)) { $url = $u2; $dt = $dt2; }
        }
        if ($url === '') { echo json_encode(array('code' => -1, 'message' => '取播放地址失败')); exit; }
        if (strpos($url, 'http://') === 0) $url = 'https://' . substr($url, 7);
    echo json_encode(array(
            'code' => 0,
            'url'  => $url,
            'pic'  => isset($dt['picture']) ? (string)$dt['picture'] : '',
            'name' => isset($dt['song']) ? (string)$dt['song'] : '',
            'singer' => isset($dt['singer']) ? (string)$dt['singer'] : '',
            'format' => isset($dt['format']) ? (string)$dt['format'] : ''
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $id = isset($_GET['id']) ? trim($_GET['id']) : '';
    if ($id === '') { echo json_encode(array('code' => -1, 'message' => '缺少歌曲 id')); exit; }
    $nmQ = isset($_GET['nm']) ? trim($_GET['nm']) : '';

    $url = ''; $pic = ''; $nm = ''; $sg = '';

    /* 优先按歌名重搜：oiapi 按 id 取流常返回缓存旧地址(403)，搜索结果里的才新鲜 */
    if ($nmQ !== '') {
        $d2 = oiapi_post('/api/Music_163', array('name' => $nmQ));
        $arr = isset($d2['data']['items']) && is_array($d2['data']['items']) ? $d2['data']['items'] : array();
        $ordered = array();
        foreach ($arr as $x) { if (isset($x['id']) && (string)$x['id'] === $id) $ordered[] = $x; }
        foreach ($arr as $x) { if (!isset($x['id']) || (string)$x['id'] !== $id) $ordered[] = $x; }
        $tryN = 0;
        foreach ($ordered as $x) {
            if (empty($x['url'])) continue;
            if ($tryN >= 4) break;
            $tryN++;
            if (url_ok($x['url'])) {
                $url = (string)$x['url'];
                $pic = isset($x['picurl']) ? (string)$x['picurl'] : '';
                $nm  = isset($x['name']) ? (string)$x['name'] : '';
                $sg  = isset($x['singers'][0]['name']) ? (string)$x['singers'][0]['name'] : '';
                break;
            }
        }
    }

    if ($url === '') {
        $d = oiapi_post('/api/Music_163', array('id' => $id));
        $it = isset($d['data']['items'][0]) ? $d['data']['items'][0] : null;
        if (!$it) { echo json_encode(array('code' => -1, 'message' => '取播放地址失败')); exit; }
        $url = isset($it['url']) ? (string)$it['url'] : '';
        $pic = isset($it['picurl']) ? (string)$it['picurl'] : '';
        $nm  = isset($it['name']) ? (string)$it['name'] : '';
        $sg  = isset($it['singers'][0]['name']) ? (string)$it['singers'][0]['name'] : '';
    }

    if (strpos($url, 'http://') === 0) $url = 'https://' . substr($url, 7);
    echo json_encode(array('code' => 0, 'url' => $url, 'pic' => $pic, 'name' => $nm, 'singer' => $sg), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- 歌词（点播放才取一次，前端缓存） ---------- */
if ($ACT === 'lyric') {
    header('Content-Type: application/json; charset=utf-8');
    $kw = isset($_GET['kw']) ? trim($_GET['kw']) : '';
    if ($kw === '') { echo json_encode(array('code' => -1, 'message' => '缺少歌名')); exit; }
    set_time_limit(28);
    $d = oiapi_post('/api/QQMusicLyric', array('keyword' => $kw, 'n' => 1));
    $lrc = isset($d['message']) ? (string)$d['message'] : '';
    echo json_encode(array('code' => 0, 'lrc' => $lrc), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$shareName = isset($_GET['nm']) ? $_GET['nm'] : (isset($_GET['n']) ? $_GET['n'] : '');
$shareSinger = isset($_GET['sg']) ? $_GET['sg'] : (isset($_GET['g']) ? $_GET['g'] : '');
$sharePic = isset($_GET['pc']) ? $_GET['pc'] : (isset($_GET['p']) ? $_GET['p'] : '');
$SHARE_SRC = isset($_GET['src']) ? $_GET['src'] : '163';
$SHARE_KW = isset($_GET['kw']) ? $_GET['kw'] : '';
$SHARE_N  = isset($_GET['ix']) ? (int)$_GET['ix'] : 0;
?><!DOCTYPE html>
<html lang="zh-CN"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<title>羊羊听歌</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent}
:root{--pri:#8b5cf6;--pri2:#ec4899;--bg:#f7f5fb;--card:#fff;--line:#ece8f3;--txt:#1f2328;--sub:#8a9199;--hover:#f3eeff;--shadow:0 1px 4px rgba(0,0,0,.06)}
html[data-theme="dark"]{--pri:#a78bfa;--pri2:#f472b6;--bg:#0d1117;--card:#161b22;--line:#30363d;--txt:#e6edf3;--sub:#8b949e;--hover:#1c2431;--shadow:0 1px 6px rgba(0,0,0,.45)}
body{background:var(--bg);color:var(--txt);font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;line-height:1.6;font-size:14px;padding-bottom:96px}
.top{position:sticky;top:0;z-index:20;background:var(--card);border-bottom:1px solid var(--line);display:flex;align-items:center;padding:12px 14px;box-shadow:var(--shadow)}
.top>*{margin-right:12px}
.back{display:flex;align-items:center;color:var(--pri);text-decoration:none;flex:none}
.back svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.top h1{font-size:17px;font-weight:700;flex:1;text-align:center;letter-spacing:.5px;margin-right:0}
.theme{border:1px solid var(--line);background:var(--card);color:var(--txt);border-radius:18px;padding:5px 13px;font-size:13px;cursor:pointer;font-family:inherit;flex:none;margin-right:0}
.hero{position:relative;overflow:hidden;background:linear-gradient(135deg,#8b5cf6,#ec4899);padding:20px 16px 18px;text-align:center;color:#fff}
.hero .t{font-size:19px;font-weight:800;letter-spacing:1px}
.hero .s{font-size:12px;opacity:.9;margin-top:3px}
.search{background:var(--card);padding:10px 12px 12px;display:flex;border-bottom:1px solid var(--line)}
.search>*{margin-right:8px}
.search>*:last-child{margin-right:0}
.search input{flex:1;border:1px solid var(--line);background:var(--bg);border-radius:22px;padding:11px 18px;font-size:15px;outline:none;font-family:inherit;color:var(--txt);transition:.18s}
.search input:focus{border-color:var(--pri);background:var(--card);box-shadow:0 0 0 3px rgba(139,92,246,.14)}
.search button{border:none;background:linear-gradient(135deg,#8b5cf6,#ec4899);color:#fff;border-radius:22px;padding:0 22px;font-size:14.5px;font-weight:600;font-family:inherit;cursor:pointer;flex:none}
.search button:active{transform:scale(.97)}
.search button:disabled{opacity:.7}
.srcbar{background:var(--card);padding:0 12px 10px;display:flex;align-items:center;border-bottom:1px solid var(--line)}
.srcbar>*{margin-right:8px}
.srcbar>*:last-child{margin-right:0}
.srcbar .lb{font-size:12px;color:var(--sub);flex:none}
.src{border:1px solid var(--line);background:var(--bg);color:var(--sub);border-radius:14px;padding:5px 14px;font-size:12.5px;font-family:inherit;cursor:pointer;flex:none;transition:.16s}
.src.on{background:linear-gradient(135deg,#8b5cf6,#ec4899);color:#fff;border-color:transparent;font-weight:600}
.tip{padding:9px 14px;font-size:12.5px;color:var(--sub)}
.tip .ok{color:#16a34a}.tip .err{color:#dc2626}.tip .wait{color:#d97706}
.list{padding:6px 10px 10px}
.row{display:flex;align-items:center;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:9px 10px;margin-bottom:8px;box-shadow:var(--shadow)}
.row>*{margin-right:9px}
.row>*:last-child{margin-right:0}
.row.on{border-color:var(--pri);background:var(--hover)}
.cov{width:46px;height:46px;border-radius:8px;object-fit:cover;background:var(--hover);flex:none}
.meta{flex:1;min-width:0}
.nm{font-size:13.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sg{font-size:11.5px;color:var(--sub);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ib{border:none;border-radius:16px;font-family:inherit;cursor:pointer;flex:none;font-size:12.5px;padding:7px 12px}
.pb{background:linear-gradient(135deg,#8b5cf6,#ec4899);color:#fff}
.sb{background:var(--bg);color:var(--pri);border:1px solid var(--line)}
.spin{display:inline-block;width:13px;height:13px;border:2px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:50%;animation:sp .7s linear infinite;vertical-align:-2px;margin-right:6px}
@keyframes sp{to{transform:rotate(360deg)}}
.empty{text-align:center;padding:38px 20px;color:var(--sub);font-size:13px}
/* 布局：未播放单栏，播放后左右分栏 */
.main{display:block}
.left{min-width:0}
.right{display:none}
body.playing .main{display:block}
body.playing .right{display:flex;flex-direction:column;min-height:calc(100vh - 54px)}
body.playing .left{display:none}
body.playing .hero{display:none}

/* 右栏 */
.rhead{display:flex;align-items:center;padding:8px 12px;border-bottom:1px solid var(--line);background:var(--card)}
.rhead>*{margin-right:8px}
.rhead>*:last-child{margin-right:0}
.rback{border:none;background:var(--bg);color:var(--pri);font-size:20px;line-height:1;border-radius:10px;width:30px;height:30px;cursor:pointer;flex:none;font-family:inherit;padding:0}
.rtitle{flex:1;font-size:13px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--txt)}
.coverbox{padding:12px 12px 4px;text-align:center}
.coverimg{width:110px;height:110px;border-radius:14px;object-fit:cover;background:var(--hover);box-shadow:0 6px 18px rgba(0,0,0,.16)}
.lyrics{position:relative;height:170px;overflow-y:auto;padding:6px 14px;text-align:center;-webkit-overflow-scrolling:touch}
.lrc-line{font-size:12px;line-height:2;color:var(--sub);opacity:.55;transition:font-size .22s ease,color .22s ease,opacity .22s ease;transform-origin:center center}
.lrc-line.n1{font-size:13.5px;opacity:.85;color:var(--txt)}
.lrc-line.n2{font-size:12.5px;opacity:.62}
.lrc-line.on{font-size:16.5px;line-height:1.7;color:var(--pri);font-weight:700;opacity:1;letter-spacing:.3px}
.lrcwrap{position:relative}
.lrcbtn{position:absolute;right:6px;bottom:4px;z-index:3;border:1px solid var(--line);background:var(--card);color:var(--sub);font-size:11px;border-radius:12px;padding:3px 9px;cursor:pointer;font-family:inherit;line-height:1.5;opacity:.85}
.lrcbtn.on{color:var(--pri);border-color:var(--pri)}
.lyrics.hide{display:none}
.lrc-empty{font-size:12.5px;color:var(--sub);padding:26px 0}
.ctrl{padding:6px 12px 12px;background:var(--card);border-top:1px solid var(--line)}
.pinfo{min-width:0}
.pnm{font-size:13.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.psg{font-size:11.5px;color:var(--sub);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.px{border:none;background:none;color:var(--sub);font-size:19px;cursor:pointer;flex:none;padding:0 4px;line-height:1}
audio{width:100%;height:38px;display:block;outline:none;margin-top:4px}
.sharewrap{display:none;padding:6px 0 0}
.sharewrap.show{display:block}
.sharewrap input{width:100%;border:1px solid var(--line);background:var(--bg);border-radius:10px;padding:8px 10px;font-size:12px;color:var(--txt);font-family:inherit}
.sharewrap .hint{font-size:11.5px;color:var(--sub);margin-top:4px}

/* 宽屏：左右并排，右侧固定宽度 */
@media (min-width:860px){
  body.playing .main{display:flex;align-items:flex-start}
  body.playing .left{display:block;flex:1;min-width:0;border-right:1px solid var(--line)}
  body.playing .right{display:flex;flex-direction:column;width:340px;flex:none;position:sticky;top:54px;max-height:calc(100vh - 54px)}
  body.playing .lyrics{flex:1;height:auto;min-height:180px;max-height:42vh}
  body.playing .rback{display:none}
  body.playing .coverimg{width:150px;height:150px}
}
.bigplay{margin:14px 12px;background:linear-gradient(135deg,#8b5cf6,#ec4899);border-radius:16px;padding:22px 16px;text-align:center;color:#fff;cursor:pointer;box-shadow:0 6px 20px rgba(139,92,246,.28)}
.bigplay:active{transform:scale(.98)}
.bp-icon{font-size:30px;line-height:1}
.bp-t{font-size:16px;font-weight:700;margin-top:8px;letter-spacing:1px}
.bp-n{font-size:12px;opacity:.9;margin-top:4px}
</style>
<script>window.__ME="<?php echo htmlspecialchars($__name, ENT_QUOTES, 'UTF-8'); ?>";</script>
</head><body>

<div class="top">
  <a class="back" href="/index.php"><svg viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg></a>
  <h1><span style="color:var(--pri)">羊羊</span>听歌</h1>
  <button class="theme" id="themeBtn">🌙</button>
</div>

<div class="main" id="main">
  <div class="left" id="left">
    <div class="hero" id="hero">
      <div class="t">🎵 羊羊听歌</div>
      <div class="s">搜歌 · 播放 · 分享给朋友一起听</div>
    </div>
    <div class="search">
      <input type="text" id="kw" placeholder="输入歌名或歌手搜索" autocomplete="off">
      <button id="go">搜索</button>
    </div>
    <div class="srcbar">
      <span class="lb">音源</span>
      <button class="src on" data-src="163">网易云</button>
      <button class="src" data-src="kuwo">酷我</button>
    </div>
    <div class="tip" id="tip"></div>
    <div class="list" id="list"><div class="empty">输入歌名开始搜索</div></div>
  </div>

  <div class="right" id="right">
    <div class="rhead">
      <button class="rback" id="rback" title="返回列表">‹</button>
      <div class="rtitle" id="rtitle">正在播放</div>
      <button class="px" id="pshare" title="分享">🔗</button>
    </div>
    <div class="coverbox"><img class="coverimg" id="pcov" alt=""></div>
    <div class="lrcwrap">
      <div class="lyrics" id="lyrics"><div class="lrc-empty">点播放后显示歌词</div></div>
      <button class="lrcbtn" id="lrcbtn" title="显示/隐藏歌词">歌词</button>
    </div>
    <div class="ctrl">
      <div class="pinfo"><div class="pnm" id="pnm">-</div><div class="psg" id="psg">-</div></div>
      <audio id="au" controls preload="none"></audio>
      <div class="sharewrap" id="sharewrap">
        <input type="text" id="shareurl" readonly>
        <div class="hint" id="sharehint">复制链接发给别人，对方打开就能听</div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  var API='music.php';
  var items=[], curKw='', curIdx=-1;
  var SRC='163';
  try{ var sv=localStorage.getItem('mus_src'); if(sv==='kuwo'||sv==='163') SRC=sv; }catch(e){}
  /* 分享页未登录访问时，接口请求也要带上 s 参数，否则会被登录门重定向 */
  function apiUrl(qs){
    var s = (typeof SHARE_ID!=='undefined' && SHARE_ID) ? '&s='+encodeURIComponent(SHARE_ID) : '';
    return API+'?'+qs+'&src='+encodeURIComponent(SRC)+s;
  }
  function $(id){ return document.getElementById(id); }
  function esc(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
  function tip(h){ $('tip').innerHTML=h; }

  /* 主题 */
  try{
    var th=localStorage.getItem('sou_theme');
    if(th){ document.documentElement.setAttribute('data-theme',th); }
  }catch(e){}
  function syncThemeBtn(){
    var dark=document.documentElement.getAttribute('data-theme')==='dark';
    $('themeBtn').textContent=dark?'☀️':'🌙';
  }
  syncThemeBtn();
  $('themeBtn').onclick=function(){
    var dark=document.documentElement.getAttribute('data-theme')==='dark';
    if(dark){ document.documentElement.removeAttribute('data-theme'); }
    else{ document.documentElement.setAttribute('data-theme','dark'); }
    try{ localStorage.setItem('sou_theme', dark?'light':'dark'); }catch(e){}
    syncThemeBtn();
  };

  function srcName(){ return SRC==='kuwo' ? '酷我' : '网易云'; }
  function syncSrcBtns(){
    var bs=document.querySelectorAll('.src');
    for(var i=0;i<bs.length;i++){
      bs[i].className = (bs[i].getAttribute('data-src')===SRC) ? 'src on' : 'src';
    }
  }
  syncSrcBtns();
  (function bindSrc(){
    var bs=document.querySelectorAll('.src');
    for(var i=0;i<bs.length;i++){
      bs[i].onclick=function(){
        var v=this.getAttribute('data-src');
        if(v===SRC) return;
        SRC=v;
        try{ localStorage.setItem('mus_src',SRC); }catch(e){}
        syncSrcBtns();
        items=[]; curIdx=-1;
        $('list').innerHTML='<div class="empty">已切换到 '+srcName()+'，重新搜索看看</div>';
        tip('<span class="ok">当前音源：'+srcName()+'</span>');
        document.body.className='';
        var au=$('au'); au.pause(); au.removeAttribute('src');
      };
    }
  })();

  function render(list){
    if(!list.length){ $('list').innerHTML='<div class="empty">没有找到相关歌曲</div>'; return; }
    var h='';
    for(var i=0;i<list.length;i++){
      var it=list[i];
      h+='<div class="row" data-i="'+i+'">'
        +'<img class="cov" src="'+esc(it.pic)+'" alt="" onerror="this.style.visibility=\'hidden\'">'
        +'<div class="meta"><div class="nm">'+esc(it.name)+'</div><div class="sg">'+esc(it.singer||'未知歌手')+'</div></div>'
        +'<button class="ib pb" data-p="'+i+'">▶ 播放</button>'
        +'<button class="ib sb" data-s="'+i+'">分享</button>'
        +'</div>';
    }
    $('list').innerHTML=h;
  }

  function doSearch(){
    var kw=$('kw').value.trim();
    if(!kw){ tip('<span class="wait">请输入歌名</span>'); return; }
    var btn=$('go');
    if(btn.disabled) return;
    btn.disabled=true;
    btn.innerHTML='<span class="spin"></span>搜索中';
    tip('<span class="wait">正在搜索「'+esc(kw)+'」…</span>');
    $('list').innerHTML='<div class="empty">正在搜索…</div>';

    var ckey='mus_s_'+SRC+'_'+kw.toLowerCase();
    try{
      var raw=localStorage.getItem(ckey);
      if(raw){
        var c=JSON.parse(raw);
        if(c&&c.ts&&(Date.now()-c.ts)<600000&&c.items){
          items=c.items; curKw=kw; render(items);
          tip('<span class="ok">找到 '+items.length+' 首</span>（本地缓存）');
          btn.disabled=false; btn.textContent='搜索';
          return;
        }
      }
    }catch(e){}

    var xhr=new XMLHttpRequest();
    xhr.open('GET',apiUrl('act=search&kw='+encodeURIComponent(kw)+'&_='+Date.now()),true);
    xhr.timeout=25000;
    xhr.onload=function(){
      btn.disabled=false; btn.textContent='搜索';
      var d=null;
      try{ d=JSON.parse(xhr.responseText); }catch(e){}
      if(!d||d.code!==0){ $('list').innerHTML='<div class="empty">搜索失败，请重试</div>'; tip('<span class="err">搜索失败</span>'); return; }
      items=d.items||[]; curKw=kw;
      render(items);
      if(items.length){
        tip('<span class="ok">找到 '+items.length+' 首</span>（'+srcName()+'）');
        try{ localStorage.setItem(ckey,JSON.stringify({ts:Date.now(),items:items})); }catch(e){}
      }else{
        tip('<span class="err">没有结果</span>');
      }
    };
    xhr.onerror=xhr.ontimeout=function(){
      btn.disabled=false; btn.textContent='搜索';
      $('list').innerHTML='<div class="empty">网络超时，请重试</div>';
      tip('<span class="err">请求超时</span>');
    };
    xhr.send();
  }

  function markRow(i){
    var rows=document.querySelectorAll('.row');
    for(var k=0;k<rows.length;k++){
      rows[k].className = (parseInt(rows[k].getAttribute('data-i'),10)===i) ? 'row on' : 'row';
    }
  }

  /* ---------- 歌词 ---------- */
  var lrcLines=[], lrcAt=-1;
  function parseLrc(txt){
    var out=[], ls=String(txt||'').split('\n');
    for(var i=0;i<ls.length;i++){
      var m=ls[i].match(/^\[(\d+):(\d+(?:\.\d+)?)\](.*)$/);
      if(m){
        var t=parseInt(m[1],10)*60+parseFloat(m[2]);
        var tx=m[3].replace(/^\s+|\s+$/g,'');
        if(tx) out.push({t:t, s:tx});
      }
    }
    return out;
  }
  function renderLrc(lines){
    lrcLines=lines; lrcAt=-1;
    if(!lines.length){ $('lyrics').innerHTML='<div class="lrc-empty">这首歌暂无歌词</div>'; return; }
    var h='';
    for(var i=0;i<lines.length;i++){ h+='<div class="lrc-line" data-l="'+i+'">'+esc(lines[i].s)+'</div>'; }
    $('lyrics').innerHTML=h;
    paintLrc(-1);
  }
  function loadLyric(it){
    $('lyrics').innerHTML='<div class="lrc-empty">歌词加载中…</div>';
    var kw=it.name||'';
    if(!kw){ renderLrc([]); return; }
    var ck='lrc_'+SRC+'_'+kw+'|'+(it.singer||'');
    try{
      var raw=localStorage.getItem(ck);
      if(raw){
        var c=JSON.parse(raw);
        if(c&&c.ts&&(Date.now()-c.ts)<604800000&&c.lrc!==undefined){ renderLrc(parseLrc(c.lrc)); return; }
      }
    }catch(e){}
    var xhr=new XMLHttpRequest();
    xhr.open('GET',apiUrl('act=lyric&kw='+encodeURIComponent(kw)+'&_='+Date.now()),true);
    xhr.timeout=20000;
    xhr.onload=function(){
      var d=null;
      try{ d=JSON.parse(xhr.responseText); }catch(e){}
      var lrc=d&&d.code===0?(d.lrc||''):'';
      renderLrc(parseLrc(lrc));
      try{ localStorage.setItem(ck, JSON.stringify({ts:Date.now(), lrc:lrc})); }catch(e){}
    };
    xhr.onerror=xhr.ontimeout=function(){ renderLrc([]); };
    xhr.send();
  }
  var lrcLock=0;
  function paintLrc(k){
    var box=$('lyrics'), ns=box.querySelectorAll('.lrc-line');
    for(var j=0;j<ns.length;j++){
      var d=Math.abs(j-k), cls='lrc-line';
      if(j===k) cls+=' on';
      else if(d===1) cls+=' n1';
      else if(d===2) cls+=' n2';
      ns[j].className=cls;
    }
    if(k>=0&&ns[k]){
      var top=ns[k].offsetTop-box.clientHeight/2+ns[k].offsetHeight/2;
      if(top<0) top=0;
      var maxTop=box.scrollHeight-box.clientHeight;
      if(top>maxTop) top=maxTop;
      progScrollAt=Date.now();
      box.scrollTop=top;
    }
  }
  var progScrollAt=0, userScrollTimer=0;
  /* 滑动歌词调进度：用户手动滚，停下后跳到中间那句 */
  function bindLrcScroll(){
    var box=$('lyrics');
    box.addEventListener('scroll', function(){
      if(Date.now()-progScrollAt<400) return;
      lrcLock=Date.now();
      if(userScrollTimer) clearTimeout(userScrollTimer);
      userScrollTimer=setTimeout(function(){
        if(!lrcLines.length) return;
        var mid=box.scrollTop+box.clientHeight/2, best=-1, bestD=1e9;
        var ns=box.querySelectorAll('.lrc-line');
        for(var i=0;i<ns.length;i++){
          var c=ns[i].offsetTop+ns[i].offsetHeight/2;
          var d=Math.abs(c-mid);
          if(d<bestD){ bestD=d; best=i; }
        }
        if(best>=0){
          var au=$('au');
          au.currentTime=lrcLines[best].t;
          lrcAt=-1;
          paintLrc(best);
          tip('<span class="ok">已跳到 '+fmtT(lrcLines[best].t)+'</span>');
        }
        lrcLock=0;
      }, 420);
    });
  }
  function fmtT(t){
    t=Math.max(0,Math.floor(t||0));
    var m=Math.floor(t/60), sec=t%60;
    return m+':'+(sec<10?'0':'')+sec;
  }
  function tickLrc(){
    if(!lrcLines.length) return;
    if(Date.now()-lrcLock<1200) return;
    var ct=$('au').currentTime||0, k=-1;
    for(var i=0;i<lrcLines.length;i++){ if(lrcLines[i].t<=ct) k=i; else break; }
    if(k===lrcAt) return;
    lrcAt=k;
    paintLrc(k);
  }
  function showPlayer(it){
    document.body.className='playing';
    $('rtitle').textContent = it.name ? (it.name + (it.singer?' · '+it.singer:'')) : '正在播放';
    $('pcov').src=it.pic||'';
    $('pnm').textContent=it.name||'-';
    $('psg').textContent=it.singer||'';
    $('sharewrap').className='sharewrap';
    loadLyric(it);
  }

  function playIndex(i){
    if(i<0||i>=items.length) return;
    curIdx=i;
    var it=items[i];
    markRow(i);
    showPlayer(it);
    var au=$('au');
    if(it.url){
      au.src=it.url;
      au.play();
      tip('<span class="ok">正在播放</span>');
      return;
    }
    tip('<span class="wait">正在获取播放地址…</span>');
    fetchStream(it,function(u){
      if(!u){ tip('<span class="err">这首歌暂时没有播放源</span>'); return; }
      it.url=u; au.src=u; au.play();
      tip('<span class="ok">正在播放</span>');
    });
  }

  function fetchStream(it,cb){
    var qs;
    if(SRC==='kuwo'){
      qs='act=stream&kw='+encodeURIComponent(it.kw||curKw)+'&n='+(it.n||1);
    }else{
      qs='act=stream&id='+encodeURIComponent(it.id);
    }
    var xhr=new XMLHttpRequest();
    xhr.open('GET',apiUrl(qs+'&_='+Date.now()),true);
    xhr.timeout=25000;
    xhr.onload=function(){
      var d=null;
      try{ d=JSON.parse(xhr.responseText); }catch(e){}
      cb(d&&d.code===0?d.url:'');
    };
    xhr.onerror=xhr.ontimeout=function(){ cb(''); };
    xhr.send();
  }

  function shareIndex(i){
    if(i<0||i>=items.length) return;
    var it=items[i];
    var base=location.origin+'/music.php';
    var u=base+'?src='+encodeURIComponent(SRC)
      +'&nm='+encodeURIComponent(it.name)
      +'&sg='+encodeURIComponent(it.singer||'')
      +'&pc='+encodeURIComponent(it.pic||'');
    if(SRC==='kuwo'){
      u+='&kw='+encodeURIComponent(it.kw||curKw)+'&ix='+(it.n||1);
    }else{
      u+='&s='+encodeURIComponent(it.id);
    }
    showPlayer(it);
    markRow(i);
    curIdx=i;
    $('shareurl').value=u;
    $('sharewrap').className='sharewrap show';
    copyText(u);
    tip('<span class="ok">分享链接已生成</span>');
  }

  function copyText(t){
    var ok=false;
    try{
      var ta=document.createElement('textarea');
      ta.value=t;
      ta.style.position='fixed';
      ta.style.left='-9999px';
      document.body.appendChild(ta);
      ta.select();
      ok=document.execCommand('copy');
      document.body.removeChild(ta);
    }catch(e){}
    if(!ok&&navigator.clipboard){ try{ navigator.clipboard.writeText(t); ok=true; }catch(e){} }
    $('sharehint').textContent = ok ? '链接已复制，发给别人就能听' : '请手动复制上面的链接发给别人';
    var inp=$('shareurl');
    inp.focus(); inp.select();
  }

  /* 事件 */
  $('go').onclick=doSearch;
  $('kw').addEventListener('keydown',function(e){ if(e.key==='Enter'||e.keyCode===13){ doSearch(); } });
  $('list').addEventListener('click',function(e){
    var t=e.target;
    if(!t) return;
    if(t.getAttribute('data-p')!==null && t.getAttribute('data-p')!==undefined){
      playIndex(parseInt(t.getAttribute('data-p'),10)); return;
    }
    if(t.getAttribute('data-s')!==null && t.getAttribute('data-s')!==undefined){
      shareIndex(parseInt(t.getAttribute('data-s'),10)); return;
    }
    var row=t;
    while(row&&row!==this&&!row.getAttribute('data-i')){ row=row.parentNode; }
    if(row&&row!==this){ playIndex(parseInt(row.getAttribute('data-i'),10)); }
  });
  $('pshare').onclick=function(){ if(curIdx>=0) shareIndex(curIdx); };
  $('rback').onclick=function(){
    document.body.className='';
    var au=$('au'); au.pause();
    markRow(-1);
  };
  $('au').addEventListener('timeupdate',tickLrc);
  bindLrcScroll();
  (function initLrcToggle(){
    var off=false;
    try{ off=localStorage.getItem('mus_lrc_off')==='1'; }catch(e){}
    function apply(){
      $('lyrics').className = off ? 'lyrics hide' : 'lyrics';
      $('lrcbtn').className = off ? 'lrcbtn' : 'lrcbtn on';
      $('lrcbtn').textContent = off ? '显示歌词' : '歌词';
    }
    apply();
    $('lrcbtn').onclick=function(){
      off=!off;
      try{ localStorage.setItem('mus_lrc_off', off?'1':'0'); }catch(e){}
      apply();
    };
  })();
  $('shareurl').onclick=function(){ this.select(); };

  /* ---------- 分享页自动播放 ---------- */
  var SHARE_ID=<?php echo json_encode($SHARE_ID, JSON_UNESCAPED_UNICODE); ?>;
  var SHARE_NAME=<?php echo json_encode($shareName, JSON_UNESCAPED_UNICODE); ?>;
  var SHARE_SINGER=<?php echo json_encode($shareSinger, JSON_UNESCAPED_UNICODE); ?>;
  var SHARE_PIC=<?php echo json_encode($sharePic, JSON_UNESCAPED_UNICODE); ?>;
  var SHARE_SRC=<?php echo json_encode($SHARE_SRC, JSON_UNESCAPED_UNICODE); ?>;
  var SHARE_KW=<?php echo json_encode($SHARE_KW, JSON_UNESCAPED_UNICODE); ?>;
  var SHARE_N=<?php echo json_encode((int)$SHARE_N); ?>;
  if(SHARE_ID || (SHARE_SRC==='kuwo' && SHARE_KW)){
    if(SHARE_SRC==='kuwo' || SHARE_SRC==='163'){ SRC=SHARE_SRC; syncSrcBtns(); }
    var shareIt={id:SHARE_ID,name:SHARE_NAME||'分享的歌曲',singer:SHARE_SINGER||'',pic:SHARE_PIC||'',url:'',kw:SHARE_KW,n:SHARE_N||1};
    items=[shareIt]; curIdx=0;
    $('list').innerHTML='<div class="empty">正在打开分享的歌曲…</div>';
    showPlayer(shareIt);
    tip('<span class="wait">正在获取播放地址…</span>');
    fetchStream(shareIt,function(u){
      if(!u){ $('list').innerHTML='<div class="empty">这首分享的歌曲暂时打不开</div>'; tip('<span class="err">获取播放地址失败</span>'); return; }
      shareIt.url=u;
      var au=$('au'); au.src=u;
      try{ au.play(); }catch(e){}
      tip('<span class="ok">点下面的播放器就能听</span>');
      $('list').innerHTML='<div class="bigplay" id="bigplay">'
        +'<div class="bp-icon">▶</div>'
        +'<div class="bp-t">点这里播放</div>'
        +'<div class="bp-n">朋友分享的《'+esc(shareIt.name)+'》</div>'
        +'</div><div class="empty" style="padding:14px 20px 24px">想听别的？在上面搜一首</div>';
      var bp=$('bigplay');
      if(bp){
        bp.onclick=function(){
          try{ au.play(); }catch(e){}
          bp.style.display='none';
        };
      }
    });
  }
})();
</script>
</body></html>
