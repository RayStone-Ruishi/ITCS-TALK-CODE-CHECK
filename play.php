<?php
require __DIR__ . '/db.php';
if (isset($__me['can_movie']) && (int)$__me['can_movie'] === 0) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<body style="margin:0;height:100vh;display:flex;align-items:center;justify-content:center;background:#0d1117;color:#e6edf3;font-family:-apple-system,sans-serif;text-align:center">'
       . '<div><h2 style="margin:0 0 10px">没有权限</h2><p style="color:#8b949e;font-size:13px">管理员已关闭你的影视权限</p>'
       . '<p><a href="/index.php" style="color:#4c9aff">返回聊天</a></p></div></body>';
    exit;
}

$__me = me();
if (!$__me) { header('Location: /index.php'); exit; }
$__name = isset($__me['username']) ? $__me['username'] : '';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html lang="zh-CN"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<title>播放</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent}
:root{--pri:#2563eb;--bg:#f6f7f9;--card:#fff;--line:#e8eaed;--txt:#1f2328;--sub:#8a9199;--hover:#f0f4ff}
html[data-theme="dark"]{--pri:#4c9aff;--bg:#0d1117;--card:#161b22;--line:#30363d;--txt:#e6edf3;--sub:#8b949e;--hover:#1c2431}
body{background:var(--bg);color:var(--txt);font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;font-size:14px}

/* 顶栏 */
.top{position:sticky;top:0;z-index:30;background:var(--card);border-bottom:1px solid var(--line);display:flex;align-items:center;padding:10px 12px}
.top a{color:var(--pri);text-decoration:none;display:flex;align-items:center;font-size:14px;margin-right:10px}
.top a svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.top .nm{flex:1;font-size:14.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.top .dm{flex:none;font-size:12.5px;border:1px solid var(--line);background:var(--card);color:var(--txt);border-radius:14px;padding:4px 11px;cursor:pointer;font-family:inherit}
.top .dm.on{background:var(--pri);color:#fff;border-color:var(--pri)}

/* 播放器 */
.stage{position:relative;background:#000;width:100%;overflow:hidden}
.stage video{width:100%;display:block;max-height:52vh;background:#000}
#dmlayer{position:absolute;left:0;right:0;top:0;bottom:44px;overflow:hidden;pointer-events:none}
.dm-item{position:absolute;white-space:nowrap;font-size:15px;font-weight:600;text-shadow:0 1px 3px rgba(0,0,0,.9);will-change:transform;animation:dmfly linear forwards}
@keyframes dmfly{from{transform:translateX(100vw)}to{transform:translateX(-110%)}}
/* 跳过按钮：播放器右下角 */
#skipbtn{position:absolute;right:10px;bottom:52px;z-index:12;background:rgba(0,0,0,.6);color:#fff;border:1px solid rgba(255,255,255,.4);border-radius:16px;padding:5px 13px;font-size:12px;font-family:inherit;cursor:pointer}

/* 跳过面板 */
#skippanel{display:none;background:var(--card);border-bottom:1px solid var(--line);padding:12px 14px;font-size:12.5px;max-height:230px;overflow-y:auto}
.skrow{display:flex;align-items:center;margin-bottom:8px;flex-wrap:wrap}
.skrow label{width:62px;display:flex;align-items:center}
.skrow input[type=text]{width:104px;border:1px solid var(--line);background:var(--bg);color:var(--txt);border-radius:5px;padding:4px 8px;font-family:Consolas,monospace;font-size:12px;margin:0 6px}
.skrow span{color:var(--sub);font-size:11.5px}
.skbtns{display:flex;margin-top:6px}
.skbtns button{border:none;border-radius:6px;padding:6px 14px;font-size:12px;font-family:inherit;cursor:pointer;margin-right:8px}
#sksave{background:var(--pri);color:#fff}
#skhide{background:var(--hover);color:var(--txt);border:1px solid var(--line)!important}
#skadd{background:transparent;color:var(--pri);border:1px dashed var(--line)!important}

/* 集数 */
.epsbar{background:var(--card);border-bottom:1px solid var(--line);padding:10px 12px;display:flex;flex-wrap:wrap;align-items:center}
.epsbar .lb{font-size:12px;color:var(--sub);margin-right:8px}
.ep{border:1px solid var(--line);background:var(--bg);color:var(--txt);border-radius:6px;padding:4px 11px;font-size:12.5px;cursor:pointer;font-family:inherit;margin:0 6px 6px 0}
.ep.on{background:var(--pri);color:#fff;border-color:var(--pri)}

/* 弹幕输入 */
.dmbar{position:sticky;bottom:0;background:var(--card);border-top:1px solid var(--line);padding:10px 12px;display:flex;align-items:center;z-index:25}
.dmbar input{flex:1;border:1px solid var(--line);background:var(--bg);color:var(--txt);border-radius:18px;padding:9px 15px;font-size:13.5px;outline:none;font-family:inherit}
.dmbar button{border:none;background:var(--pri);color:#fff;border-radius:18px;padding:9px 18px;font-size:13.5px;font-family:inherit;cursor:pointer;margin-left:8px}
.tipbar{padding:8px 14px;font-size:12px;color:var(--sub)}
.tipbar .ok{color:#16a34a}.tipbar .err{color:#dc2626}.tipbar .wait{color:#d97706}
</style></head><body>

<div class="top">
  <a href="/sou.php"><svg viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg></a>
  <span class="nm" id="title">播放</span>
  <button class="dm on" id="dmtoggle">弹幕 开</button>
</div>

<div class="stage">
  <video id="v" controls playsinline></video>
  <div id="dmlayer"></div>
  <button id="skipbtn">跳过 ⏭</button>
</div>

<div id="skippanel">
  <div class="skrow"><label><input type="checkbox" id="adAutoOn"> 自动跳广告</label><span style="color:var(--sub);font-size:11.5px">识别片头广告，命中即跳（默认关）</span></div>
  <div class="skrow"><label><input type="checkbox" id="skHeadOn"> 片头</label><span>0.000 →</span><input type="text" id="skHeadV" value="0"><span>秒</span></div>
  <div class="skrow"><label><input type="checkbox" id="skTailOn"> 片尾</label><input type="text" id="skTailV" value="0"><span>→ 结束</span></div>
  <div id="skAds"></div>
  <div class="skbtns">
    <button id="sksave">保存</button>
    <button id="skadd">+ 广告段</button>
    <button id="skhide">收起</button>
  </div>
</div>

<div class="epsbar" id="epsbar" style="display:none"><span class="lb" id="epslb">选集</span><span id="epBtns"></span></div>

<div class="tipbar" id="tip"></div>

<div class="dmbar">
  <input type="text" id="dminput" placeholder="发条弹幕…" maxlength="60" autocomplete="off">
  <button id="dmsend">发送</button>
</div>

<script>window.__ME=<?php echo json_encode($__name, JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="hls.min.js"></script>
<script>
const Q=new URLSearchParams(location.search);
const VID=Q.get('id')||'', EP=Q.get('ep')||'1', NAME=Q.get('name')||'', M3U8=Q.get('m3u8')||'', EPS=Q.get('eps')||'';
const $=function(id){ return document.getElementById(id); };
let hls=null, curEp=parseInt(EP)||1, danmus=[], dmOn=true, playingKey=null, lastSave=0;

function tip(html){ $('tip').innerHTML=html; }
function fmt(s){ s=Math.max(0,Math.floor(s||0)); var m=Math.floor(s/60), ss=s%60; return m+':'+(ss<10?'0':'')+ss; }

/* ===== 播放 ===== */
function play(url){
  var v=$('v');
  if(hls){ try{hls.destroy();}catch(e){} hls=null; }
  v.pause();
  playingKey='sou_pos_'+VID+'_'+curEp;
  lastSave=0;
  saveLastEp();
  /* 点开哪一集就立刻把这集传到服务器，换设备马上能看到 */
  syncWatch(curEp, true);
  var o=null;
  try{ var raw=localStorage.getItem(playingKey); if(raw) o=JSON.parse(raw); }catch(e){}
  if(window.Hls && Hls.isSupported()){
    hls=new Hls(); hls.loadSource(url); hls.attachMedia(v);
    hls.on(Hls.Events.MANIFEST_PARSED,function(){
      if(o && o.t>5){ try{ v.currentTime=o.t; }catch(e){} }
      v.play().catch(function(){});
      startAdWatch();
    });
  }else{
    /* iOS Safari 走原生 HLS：必须声明匿名跨域，否则 drawImage 后的 getImageData 会因画布被污染而抛错，
       导致广告识别永远命中不了（表现就是“卡一下但不跳”）。源站已返回 access-control-allow-origin: * */
    try{ v.crossOrigin='anonymous'; }catch(e){}
    v.src=url;
    v.addEventListener('loadedmetadata',function once(){
      v.removeEventListener('loadedmetadata',once);
      if(o && o.t>5){ try{ v.currentTime=o.t; }catch(e){} }
      startAdWatch();
    });
    v.play().catch(function(){});
  }
}

/* 记住最后看到第几集：本地先写，同时同步一份到服务器（按账号存，换设备也能续播） */
var __wSyncEp = 0, __wSyncAt = 0;
function syncWatch(ep, force){
  if(!VID || !ep) return;
  var now = Date.now();
  if(!force && ep === __wSyncEp && now - __wSyncAt < 60000) return;   /* 同一集 1 分钟内不重复发 */
  __wSyncEp = ep; __wSyncAt = now;
  var body = JSON.stringify({ id: String(VID), ep: ep, name: NAME || '' });
  try{
    if(navigator.sendBeacon){
      navigator.sendBeacon('watch.php?act=set', new Blob([body], {type:'application/json'}));
      return;
    }
  }catch(e){}
  try{
    fetch('watch.php?act=set', {method:'POST', headers:{'Content-Type':'application/json'},
      body: body, keepalive:true, credentials:'same-origin'}).catch(function(){});
  }catch(e){}
}

function delWatch(){
  if(!VID) return;
  var body = JSON.stringify({ id: String(VID) });
  try{
    if(navigator.sendBeacon){
      navigator.sendBeacon('watch.php?act=del', new Blob([body], {type:'application/json'}));
      return;
    }
  }catch(e){}
  try{
    fetch('watch.php?act=del', {method:'POST', headers:{'Content-Type':'application/json'},
      body: body, keepalive:true, credentials:'same-origin'}).catch(function(){});
  }catch(e){}
}

function saveLastEp(){
  if(!VID) return;
  try{
    localStorage.setItem('sou_last_'+VID, JSON.stringify({
      ep: curEp,
      name: NAME || '',
      ts: Date.now()
    }));
  }catch(e){}
  syncWatch(curEp, false);
}

/* 离开页面时补一次，保证最后看的那集一定存下来 */
window.addEventListener('pagehide', function(){ syncWatch(curEp, true); });

/* 进度保存 */
$('v').addEventListener('timeupdate',function(){
  var v=$('v');
  if(!playingKey || !v.duration || !isFinite(v.duration)) return;
  var now=Date.now();
  if(now-lastSave<5000) return;
  lastSave=now;
  try{ localStorage.setItem(playingKey, JSON.stringify({t:Math.floor(v.currentTime), d:Math.floor(v.duration), ts:now})); }catch(e){}
  /* 播放中每 30 秒把当前集再同步一次 */
  if(!window.__wSyncTick || now - window.__wSyncTick > 30000){
    window.__wSyncTick = now;
    syncWatch(curEp, false);
  }
  applySkip(); tickDanmu();
});
$('v').addEventListener('pause',function(){
  var v=$('v');
  if(playingKey && v.duration) { try{ localStorage.setItem(playingKey, JSON.stringify({t:Math.floor(v.currentTime),d:Math.floor(v.duration),ts:Date.now()})); }catch(e){} }
});
$('v').addEventListener('ended',function(){
  try{ if(playingKey) localStorage.removeItem(playingKey); }catch(e){}
  var total = window.__total || parseInt(EPS) || 0;
  if(total && curEp < total){
    /* 自动播下一集：第 5 集看完直接跳第 6 集 */
    var n = curEp + 1;
    try{ localStorage.setItem('sou_last_'+VID, JSON.stringify({ep:n, name:NAME||'', ts:Date.now()})); }catch(e){}
    syncWatch(n, true);
    tip('<span class="ok">第 '+curEp+' 集看完，接着播第 '+n+' 集</span>');
    setTimeout(function(){
      location.href = 'play.php?id='+encodeURIComponent(VID)+'&ep='+n+'&name='+encodeURIComponent(NAME)+'&eps='+(total||'');
    }, 1200);
  }else{
    /* 全部看完：这条记录直接删掉，不再出现在「继续观看」里 */
    delWatch();
    try{ localStorage.removeItem('sou_last_'+VID); }catch(e){}
    tip('<span class="ok">已全部看完，这条记录已清除</span>');
  }
});

/* ===== 弹幕 ===== */
function loadDanmu(){
  if(!VID) return;
  fetch('danmu.php?act=list&vid='+encodeURIComponent(VID)+'&ep='+curEp,{cache:'no-store'})
    .then(function(r){ return r.json(); })
    .then(function(d){
      if(d && d.code===1 && d.data && d.data.list){
        danmus=d.data.list.map(function(x){ return {text:x.text,time:x.time,color:x.color||'#fff',user:x.user||'',shown:false}; });
        tip('<span class="ok">弹幕 '+danmus.length+' 条</span>');
      }
    }).catch(function(){});
}
function sendDanmu(){
  var inp=$('dminput'), txt=inp.value.trim();
  if(!txt){ return; }
  var t=$('v').currentTime||0;
  inp.value='';
  fetch('danmu.php?act=send&vid='+encodeURIComponent(VID)+'&ep='+curEp+'&text='+encodeURIComponent(txt)+'&time='+t.toFixed(2)+'&color='+encodeURIComponent('#ffffff'))
    .then(function(r){ return r.json(); })
    .then(function(d){
      if(d && d.code===1){
        danmus.push({text:txt,time:t,color:'#fff',shown:true,user:window.__ME||''});
        flyDanmu(txt,'#fff',window.__ME||'');
        tip('<span class="ok">弹幕已发送</span>');
      }else{ tip('<span class="err">发送失败</span>'); }
    }).catch(function(){ tip('<span class="err">发送失败</span>'); });
}
function tickDanmu(){
  if(!dmOn) return;
  var t=$('v').currentTime||0;
  for(var i=0;i<danmus.length;i++){
    var d=danmus[i];
    if(!d.shown && t>=d.time && t<d.time+1.2){
      d.shown=true;
      flyDanmu(d.text,d.color,d.user);
    }
  }
}
function flyDanmu(text,color,user){
  if(!dmOn) return;
  var layer=$('dmlayer');
  var el=document.createElement('div');
  el.className='dm-item';
  var who = user ? (user+'：') : '';
  if(who){
    var sp=document.createElement('span');
    sp.style.opacity='.75';
    sp.style.fontSize='12px';
    sp.textContent=who;
    el.appendChild(sp);
  }
  el.appendChild(document.createTextNode(text));
  el.style.color=color||'#fff';
  el.style.top=(Math.random()*70+4)+'%';
  el.style.animationDuration=(7+Math.random()*3)+'s';
  layer.appendChild(el);
  setTimeout(function(){ if(el.parentNode) el.parentNode.removeChild(el); },12000);
}
$('dmsend').onclick=sendDanmu;
$('dminput').addEventListener('keydown',function(e){ if(e.key==='Enter') sendDanmu(); });
$('dmtoggle').onclick=function(){
  dmOn=!dmOn;
  this.textContent='弹幕 '+(dmOn?'开':'关');
  this.className='dm'+(dmOn?' on':'');
  if(!dmOn){ $('dmlayer').innerHTML=''; }
};

/* ===== 跳过片段 ===== */
var skipRanges=[], skipCfg={head:null,tail:null,ads:[]};
function parseT(v){
  if(v===null||v===undefined) return NaN;
  var s=String(v).trim(); if(!s) return NaN;
  if(s.indexOf(':')>-1){
    var p=s.split(':'), nums=[];
    for(var i=0;i<p.length;i++){ var x=Number(p[i]); if(isNaN(x)) return NaN; nums.push(x); }
    var sec=0; for(var j=0;j<nums.length;j++) sec=sec*60+nums[j];
    return sec;
  }
  var n=parseFloat(s); return isNaN(n)?NaN:n;
}
function skipKey(){ return 'sou_skip_'+VID; }
function loadSkip(){
  try{ var raw=localStorage.getItem(skipKey()); skipCfg = raw?JSON.parse(raw):{head:null,tail:null,ads:[]}; }
  catch(e){ skipCfg={head:null,tail:null,ads:[]}; }
  if(!skipCfg.ads) skipCfg.ads=[];
  buildRanges(); fillUI();
}
function saveSkip(){ try{ localStorage.setItem(skipKey(),JSON.stringify(skipCfg)); }catch(e){} buildRanges(); }
function buildRanges(){
  skipRanges=[];
  var v=$('v'), dur=(v&&isFinite(v.duration))?v.duration:0;
  if(skipCfg.head!==null && skipCfg.head>0) skipRanges.push({a:0,b:skipCfg.head});
  if(skipCfg.tail!==null && dur>0 && skipCfg.tail<dur) skipRanges.push({a:skipCfg.tail,b:dur});
  (skipCfg.ads||[]).forEach(function(x){ if(x&&isFinite(x.a)&&isFinite(x.b)&&x.b>x.a) skipRanges.push({a:x.a,b:x.b}); });
}
function applySkip(){
  var v=$('v');
  if(!v||!isFinite(v.duration)||v.duration<=0||v.seeking) return;
  var t=v.currentTime;
  for(var i=0;i<skipRanges.length;i++){
    var r=skipRanges[i];
    if(t>=r.a && t<r.b-0.03){ v.currentTime=r.b; return; }
  }
}
/* ===== 片头广告识别（本地像素指纹，0 请求） ===== */
var AD_TPL_B64 = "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AwMDAwMDAwICAwMDAwMDAwMDAwMCAwIFBAIDAgICAwMCAgICAgARWFAQAAICAQICAwMCAwIAFmtxFAACAwICAgICAgMCAA5RSw4AAgIBAgICAwIDAgIYLCQXAgICAgMCAgEBAgIDGxoWGwUAAQABAgMDAwMDAwAAAQAFCwkOCwMDAwMDAgMDAwMCBg8MEg4CAwMDAwMDAwMDAwMDAwMDAwICAgICAgICAgICAgICAgIBAQEBAQEBAQEBAQEBAQEBAgICAgQFBAMCAgMEAgICAgEBAQAmKCUfCxgjJgIBAQECAgICBQUGBgQGBgYCAgICAQEBAgEBAQEBAQEBAQEBAQMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDdruoREQ3OUdhRz1HP0hvXY+4tEZMRW99fXJVQkF2oGBrg3hxRI+ap5megUpMd3lqVHNkWUBrrKOiqnRGXWZ5ZoF8iZ+Ts7ytoKWrosOMp7rErL94bW5xm5eVgI1boamxvIGTroOom9m738XArjxPZHR5lYuOlZqvrKyot7BrbFRWVI+YppWmlZ2Snpudg25td7upREI5R1hdRT1CQEdwXZC4tEQ1SXeTf3RYQ0J1oF9sg3h1ZYagqpqaimFLdHhqVHNkWUCHqaSjo5REXWV4aX99iJCysLqzo6mqnYSWp7nFrL+Ga2ttl5ORfIpVpK22uoGTr4Opm9m84MXAsD1PZXR5iWdui5Wko6KdmJtTbFRWVGdqZI6hmY6RnF5eSm5tfbuvQ0M4OkZIQD9IQEduXZG4t0U2R3J/fXJQP0J1oF9/hH5kaIijqZqaiWNSc3hqVXNkYkGKqqSkpZVEYGh5Y3B9iJyQtLysoKStqMyNp7rArb+EcnBympaVgI1dpKu3u4GTroOpm9m84MXAoUJOaHR5iGltc4GlopWDmZtSbFRWVGdtY1WBm5OAcl9iSm5td7uqSEM4N0hkQz1DQFV+XZC4tENHQnKCfHlWQ0N/nnJrg3dua4agqZqaimRLeop1VHNkVkKIqqSkpJZIWGd5Y4p9iZaQtLytoKStqMyMp8bErcCEb3BzmpWUgo5jna2yvYGRoYOpm9m84MbArztPY3R5iGduc46lo5yDm5hSbFRWVGdqZFaQm5OPcWFcSm5td7qpRkM4OE9NQT5DP0hwXpC4tEM0RHSCfHRUQUF1oF9xg3huaIagqZqai2JLeXhrVHNjWkKJraSjpJZGXGZ5YoJ9iaCQs7ysoKSsqMyNp7nDrL96cXBympaUgY9foKy1vYGSp4Opm9m84MbArDxPZXR5iGdyjZalo6KdoJlSbFRWVGdqc5eVlouQnHBaSm5tdrupQkM2OlFPQD5EQUdvXY+4tEU3R3GkhHZPP0F1oF9rg3pjaIimqp2aiWJRc3hqVnNkYUOJq6SjpJVDYGN5Y258iJyQs7ysoKStqMyNp77ArL+CcnBxmpaTgIx1pau4uoGSrIOomtm84MXAoEJOZXN5iHeGjY+ko6KerqBTbFRWVGiRmpSWl5OSnpWISm5t";
var adAuto = false, adCanvas = null, adCtx = null, adTimer = null, adHits = 0, adDone = false;

try { adAuto = localStorage.getItem('sou_ad_auto') === '1'; } catch (e) {}

function adTplList() {
  if (!AD_TPL_B64 || AD_TPL_B64.length < 100) return [];
  try {
    var raw = atob(AD_TPL_B64);
    var out = [], N = 144;
    for (var i = 0; i + N <= raw.length; i += N) {
      var arr = new Array(N), m = 0;
      for (var j = 0; j < N; j++) { arr[j] = raw.charCodeAt(i + j); m += arr[j]; }
      m /= N;
      /* 预存去均值形态：抵消不同清晰度/色彩空间带来的整体亮度偏移 */
      for (var j = 0; j < N; j++) arr[j] = arr[j] - m;
      out.push(arr);
    }
    return out;
  } catch (e) { return []; }
}
var AD_TPLS = adTplList();

function grabFp() {
  var v = $('v');
  if (!v || !v.videoWidth || v.readyState < 2) return null;
  if (!adCanvas) { adCanvas = document.createElement('canvas'); adCanvas.width = 16; adCanvas.height = 9; adCtx = adCanvas.getContext('2d', { willReadFrequently: true }); }
  try {
    adCtx.drawImage(v, 0, 0, 16, 9);
    var d = adCtx.getImageData(0, 0, 16, 9).data;
    var fp = new Array(144);
    for (var i = 0, k = 0; i < 144; i++, k += 4) {
      fp[i] = Math.round(d[k] * 0.299 + d[k + 1] * 0.587 + d[k + 2] * 0.114);
    }
    return fp;
  } catch (e) {
    if (!window.__adGrabWarned) {
      window.__adGrabWarned = true;
      tip('<span class="err">这个浏览器抓不到画面，广告跳过用不了</span>');
    }
    return null;
  }
}

function matchAd(fp) {
  if (!fp || !AD_TPLS.length) return false;
  var mf = 0, i;
  for (i = 0; i < 144; i++) mf += fp[i];
  mf /= 144;
  var nf = new Array(144);
  for (i = 0; i < 144; i++) nf[i] = fp[i] - mf;
  for (var t = 0; t < AD_TPLS.length; t++) {
    var tp = AD_TPLS[t], sum = 0;
    for (i = 0; i < 144; i++) sum += Math.abs(nf[i] - tp[i]);
    if (sum / 144 <= 4) return true;  /* 去均值后平均差≤4 判定为广告画面 */
  }
  return false;
}

function stopAdWatch() {
  if (adTimer) { clearInterval(adTimer); adTimer = null; }
}

var adLastJumpWall = 0, adJumped = 0;
function startAdWatch() {
  stopAdWatch();
  adHits = 0; adDone = false;
  if (!adAuto || !AD_TPLS.length) return;
  adTimer = setInterval(function () {
    var v = $('v');
    if (!v) { stopAdWatch(); return; }
    /* 后台标签页不检测；暂停/跳转中也不检测 —— 省电、不发热 */
    if (document.hidden || v.paused || v.seeking || !v.videoWidth) return;
    /* 刚跳过广告、还落在广告区间内：间隔 8 秒再说，避免一次广告连跳十几下 */
    if (Date.now() - adLastJumpWall < 2500) return;
    var fp = grabFp();
    if (!fp) return;
    if (matchAd(fp)) {
      adHits++;
      if (adHits >= 1) {
        adHits = 0; adJumped++;
        adLastJumpWall = Date.now();
        /* 广告实测 302~326 秒(25秒)：跳 30 秒一次跨过；若从广告中段进入，落点仍在广告内时会在 2.5 秒后再跳一次 */
        var t = v.currentTime + 30;
        var max = (isFinite(v.duration) && v.duration > 1) ? v.duration - 1 : t;
        if (t > max) t = max;
        try { v.currentTime = t; } catch (e) {}
        tip('<span class="ok">已跳过广告</span>');
      }
    } else {
      adHits = 0;
    }
  }, 600);
}

function fillUI(){
  if($('adAutoOn')) $('adAutoOn').checked = adAuto;
  $('skHeadOn').checked = (skipCfg.head!==null && skipCfg.head>0);
  $('skHeadV').value = (skipCfg.head!==null && skipCfg.head>0) ? (+skipCfg.head).toFixed(3) : '0';
  $('skTailOn').checked = (skipCfg.tail!==null);
  $('skTailV').value = (skipCfg.tail!==null) ? (+skipCfg.tail).toFixed(3) : '0';
  renderAds();
}
function renderAds(){
  var box=$('skAds');
  box.innerHTML=(skipCfg.ads||[]).map(function(x,i){
    return '<div class="skrow"><label>广告 '+(i+1)+'</label>'+
      '<input type="text" data-i="'+i+'" data-k="a" value="'+(+x.a).toFixed(3)+'">'+
      '<span>→</span><input type="text" data-i="'+i+'" data-k="b" value="'+(+x.b).toFixed(3)+'">'+
      '<span>秒</span><button style="border:none;background:transparent;color:#dc2626;cursor:pointer;font-size:12px;margin-left:6px" data-del="'+i+'">删</button></div>';
  }).join('');
  var ins=box.querySelectorAll('input');
  for(var i=0;i<ins.length;i++){
    (function(inp){
      inp.onchange=function(){
        var idx=+inp.getAttribute('data-i'), k=inp.getAttribute('data-k'), val=parseT(inp.value);
        if(isFinite(val)) skipCfg.ads[idx][k]=val;
      };
    })(ins[i]);
  }
  var dels=box.querySelectorAll('[data-del]');
  for(var j=0;j<dels.length;j++){
    (function(b){ b.onclick=function(){ skipCfg.ads.splice(+b.getAttribute('data-del'),1); renderAds(); }; })(dels[j]);
  }
}
$('skipbtn').onclick=function(){
  var p=$('skippanel');
  p.style.display = (p.style.display==='block') ? 'none' : 'block';
};
$('skhide').onclick=function(){ $('skippanel').style.display='none'; };
$('skadd').onclick=function(){
  var t=$('v').currentTime||0;
  skipCfg.ads.push({a:+t.toFixed(3), b:+(t+30).toFixed(3)});
  renderAds();
};
var adAutoEl = $('adAutoOn');
if(adAutoEl){
  adAutoEl.onchange = function(){
    adAuto = !!adAutoEl.checked;
    try{ localStorage.setItem('sou_ad_auto', adAuto?'1':'0'); }catch(e){}
    if(adAuto){ startAdWatch(); tip('<span class="ok">已开启自动跳广告</span>'); }
    else { stopAdWatch(); tip('<span class="ok">已关闭自动跳广告</span>'); }
  };
}

$('sksave').onclick=function(){
  var h=parseT($('skHeadV').value);
  skipCfg.head = $('skHeadOn').checked && isFinite(h) && h>0 ? h : null;
  var tl=parseT($('skTailV').value);
  skipCfg.tail = $('skTailOn').checked && isFinite(tl) && tl>0 ? tl : null;
  skipCfg.ads=(skipCfg.ads||[]).filter(function(x){ return isFinite(x.a)&&isFinite(x.b)&&x.b>x.a; });
  saveSkip();
  tip('<span class="ok">跳过设置已保存（仅本机）</span>');
  applySkip();
};

/* ===== 集数 ===== */
function renderEps(total){
  if(total > 0) window.__total = total;
  if(!total || total<2){ $('epsbar').style.display='none'; return; }
  $('epsbar').style.display='flex';
  $('epslb').textContent='共 '+total+' 集';
  var html='';
  for(var i=1;i<=total;i++){
    html+='<button class="ep'+(i===curEp?' on':'')+'" data-n="'+i+'">'+i+'</button>';
  }
  $('epBtns').innerHTML=html;
  var bs=$('epBtns').querySelectorAll('.ep');
  for(var j=0;j<bs.length;j++){
    (function(b){
      b.onclick=function(){
        var n=parseInt(b.getAttribute('data-n'));
        if(n===curEp) return;
        var v=$('v');
        if(playingKey && v.duration){ try{ localStorage.setItem(playingKey,JSON.stringify({t:Math.floor(v.currentTime),d:Math.floor(v.duration),ts:Date.now()})); }catch(e){} }
        try{ localStorage.setItem('sou_last_'+VID, JSON.stringify({ep:n, name:NAME||'', ts:Date.now()})); }catch(e){}
        syncWatch(n, true);
        location.href='play.php?id='+encodeURIComponent(VID)+'&ep='+n+'&name='+encodeURIComponent(NAME)+'&eps='+(total||'');
      };
    })(bs[j]);
  }
}

/* ===== 初始化 ===== */
(function init(){
  // 主题
  var th=null; try{ th=localStorage.getItem('sou_theme'); }catch(e){}
  if(th){ document.documentElement.setAttribute('data-theme',th); }

  $('title').textContent = NAME ? (NAME + (curEp>1?(' 第'+curEp+'集'):'')) : '播放';
  document.title = NAME || '播放';

  loadSkip();
  loadDanmu();

  if(M3U8){
    play(M3U8);
    renderEps(parseInt(EPS)||0);
  }else if(VID){
    tip('<span class="wait">正在取流…</span>');
    fetch('sou_api.php?id='+encodeURIComponent(VID)+'&n='+curEp,{cache:'no-store'})
      .then(function(r){ return r.json(); })
      .then(function(d){
        if(d && d.m3u8){ play(d.m3u8); renderEps(d.total||0); tip('<span class="ok">共 '+(d.total||1)+' 集</span>'); }
        else { tip('<span class="err">取流失败</span>'); }
      }).catch(function(){ tip('<span class="err">请求失败</span>'); });
  }else{
    tip('<span class="err">缺少影片参数</span>');
  }
})();
</script>
</body></html>
