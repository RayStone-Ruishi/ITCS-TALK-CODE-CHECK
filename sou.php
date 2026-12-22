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
$__uid  = isset($__me['id']) ? (int)$__me['id'] : 0;
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html lang="zh-CN"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<title>羊羊搜片</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent}
:root{--pri:#2563eb;--bg:#f6f7f9;--card:#fff;--line:#e8eaed;--txt:#1f2328;--sub:#8a9199;--hover:#f0f4ff;--shadow:0 1px 4px rgba(0,0,0,.06)}
html[data-theme="dark"]{--pri:#4c9aff;--bg:#0d1117;--card:#161b22;--line:#30363d;--txt:#e6edf3;--sub:#8b949e;--hover:#1c2431;--shadow:0 1px 6px rgba(0,0,0,.45)}
body{background:var(--bg);color:var(--txt);font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;line-height:1.6;font-size:14px}

/* 顶栏 */
.top{position:sticky;top:0;z-index:20;background:var(--card);border-bottom:1px solid var(--line);display:flex;align-items:center;padding:12px 14px;box-shadow:var(--shadow)}
.top>*{margin-right:12px}
.back{display:flex;align-items:center;gap:5px;color:var(--pri);text-decoration:none;font-size:14px;flex:none}
.back svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.top h1{font-size:17px;font-weight:700;flex:1;text-align:center;margin-right:8px;letter-spacing:.5px}

/* 搜索 */
.search{background:var(--card);padding:10px 12px 12px;display:flex;border-bottom:1px solid var(--line)}
.search>*{margin-right:8px}
.search>*:last-child{margin-right:0}
.search input{flex:1;border:1px solid var(--line);background:var(--bg);border-radius:22px;padding:11px 18px;font-size:15px;outline:none;font-family:inherit;color:var(--txt);transition:.18s}
.search input:focus{border-color:var(--pri);background:var(--card);box-shadow:0 0 0 3px rgba(37,99,235,.12)}
.search button{border:none;background:var(--pri);color:#fff;border-radius:22px;padding:0 22px;font-size:14.5px;font-weight:600;font-family:inherit;cursor:pointer;flex:none;transition:.18s}
.search button:hover{filter:brightness(1.08)}
.search button:active{transform:scale(.97)}

.tip{padding:10px 14px;font-size:12.5px;color:var(--sub)}
.tip .ok{color:#16a34a}.tip .err{color:#dc2626}.tip .wait{color:#d97706}

/* 结果 */
.grid{padding:4px 10px 20px;display:grid;grid-template-columns:repeat(auto-fill,minmax(104px,1fr))}
.grid .card{margin:5px}
.card{background:var(--card);border-radius:10px;overflow:hidden;cursor:pointer;border:1px solid var(--line);transition:.18s;box-shadow:var(--shadow)}
.card:hover{transform:translateY(-3px);box-shadow:0 6px 20px rgba(0,0,0,.13);border-color:var(--pri)}
.card:active{transform:scale(.97)}
.card .imgw{position:relative;width:100%;padding-top:150%;overflow:hidden;background:var(--hover)}
.card .imgw img{position:absolute;top:0;left:0;width:100%;height:100%;object-fit:cover;display:block}
.card .n{padding:6px 7px;font-size:12px;line-height:1.35;height:2.7em;overflow:hidden}
.card .ph{position:absolute;top:0;left:0;width:100%;height:100%;background:var(--hover);display:flex;align-items:center;justify-content:center;color:var(--sub);font-size:11px}

/* 播放 */
.player{display:none;background:var(--card);border-bottom:1px solid var(--line);margin-bottom:8px}
.player.show{display:block}
.phead{display:flex;align-items:center;padding:10px 14px;border-bottom:1px solid var(--line);background:var(--card)}
.phead>*{margin-right:10px}
.phead>*:last-child{margin-right:0}
.phead .t{font-size:14px;font-weight:600;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.phead .x{color:var(--sub);font-size:13px;cursor:pointer;flex:none;padding:2px 6px}
video{width:100%;max-height:46vh;background:#000;display:block}
.eps{padding:9px 10px 4px 14px;display:flex;flex-wrap:wrap;max-height:96px;overflow-y:auto;border-top:1px solid var(--line)}
.eps .ep{margin:0 6px 6px 0}
.eps .lb{width:100%;font-size:11.5px;color:var(--sub);margin-bottom:2px}
.ep{border:1px solid var(--line);background:#f6f7f9;color:var(--txt);border-radius:6px;padding:3px 10px;font-size:12px;cursor:pointer;font-family:inherit}
.ep.on{background:var(--pri);color:#fff;border-color:var(--pri)}
.m3u{display:flex;align-items:center;padding:8px 14px;border-top:1px solid var(--line);background:#fafbfc}
.m3u>*{margin-right:8px}
.m3u>*:last-child{margin-right:0}
.m3u .lb{font-size:11px;color:var(--sub);flex:none}
.m3u code{flex:1;font-family:Consolas,monospace;font-size:10.5px;color:var(--pri);word-break:break-all;line-height:1.4;max-height:2.8em;overflow:hidden}
.m3u button{border:1px solid var(--line);background:#fff;color:var(--pri);border-radius:6px;padding:4px 10px;font-size:11.5px;cursor:pointer;font-family:inherit;flex:none}

.empty{padding:50px 20px;text-align:center;color:#b9bfc6;font-size:13px}

/* ===== 视觉装饰 ===== */
.hero{position:relative;overflow:hidden;padding:16px 16px 14px;text-align:center;
  background:linear-gradient(135deg,#1e3a8a 0%,#2563eb 45%,#7c3aed 100%)}
html[data-theme="dark"] .hero{background:linear-gradient(135deg,#0b1220 0%,#1e3a8a 55%,#4c1d95 100%)}
.hero .glow{position:absolute;border-radius:50%;filter:blur(38px);opacity:.55;pointer-events:none}
.hero .g1{width:180px;height:180px;background:#60a5fa;left:-50px;top:-70px}
.hero .g2{width:150px;height:150px;background:#a78bfa;right:-40px;bottom:-60px}
.hero-inner{position:relative;z-index:1}
.hero-icon{width:38px;height:38px;margin:0 auto 6px;display:block;opacity:.95}
.hero-title{font-size:19px;font-weight:800;color:#fff;letter-spacing:.5px;text-shadow:0 2px 10px rgba(0,0,0,.3)}
.hero-title span{color:#fbbf24}
.hero-sub{font-size:11px;color:rgba(255,255,255,.75);margin-top:3px;letter-spacing:1px}
.hero-tags{display:flex;justify-content:center;flex-wrap:wrap;margin-top:8px}
.hero-tags span{font-size:10.5px;color:rgba(255,255,255,.9);border:1px solid rgba(255,255,255,.3);
  border-radius:12px;padding:2px 9px;margin:0 3px 4px}

/* 空状态插画 */
.empty-art{grid-column:1/-1;text-align:center;padding:54px 20px 60px}
.empty-art svg{width:96px;height:96px;opacity:.5;margin-bottom:14px}
.empty-art .t{font-size:14px;color:var(--sub)}
.empty-art .s{font-size:12px;color:var(--sub);opacity:.7;margin-top:6px}

.spinner{width:30px;height:30px;border:3px solid var(--line);border-top-color:var(--pri);border-radius:50%;animation:spin .8s linear infinite;margin:0 auto 12px}
@keyframes spin{to{transform:rotate(360deg)}}
.search button:disabled{opacity:.6;cursor:default}
</style><script>window.__ME='NAME_PLACEHOLDER';window.__UID=0;</script>
</head><body>

<div class="top">
  <span id="whoami" style="font-size:11.5px;color:var(--sub);margin-right:6px"></span>
  <a class="back" href="/index.php">
    <svg viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg>
  </a>
  <h1><span style="color:var(--pri)">羊羊</span>搜片</h1>
  <button id="themeBtn" title="切换白天/黑夜" style="border:1px solid var(--line);background:var(--card);color:var(--txt);border-radius:18px;padding:5px 13px;font-size:13px;cursor:pointer;font-family:inherit;margin-left:8px">🌙</button>
</div>

<div class="hero">
  <div class="glow g1"></div>
  <div class="glow g2"></div>
  <div class="hero-inner">
    <svg class="hero-icon" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
      <rect x="2.5" y="4" width="19" height="16" rx="2.5"/>
      <path d="M7.5 4v16M16.5 4v16M2.5 9h5M2.5 15h5M16.5 9h5M16.5 15h5"/>
      <path d="M10.6 9.4v5.2l4.2-2.6z" fill="#fbbf24" stroke="none"/>
    </svg>
    <div class="hero-title"><span>羊羊</span>搜片</div>
    <div class="hero-sub">找片 · 追剧 · 一键播放</div>
    <div class="hero-tags"><span>电影</span><span>电视剧</span><span>动漫</span><span>综艺</span><span>短剧</span></div>
  </div>
</div>
<div class="search">
  <input type="text" id="kw" placeholder="输入片名搜索" autocomplete="off">
  <button id="go">搜索</button>
</div>

<div id="recentBox" style="display:none;padding:10px 12px 4px">
  <div style="font-size:13px;font-weight:600;color:var(--txt);margin-bottom:10px">继续观看 <span style="color:var(--sub);font-weight:400;font-size:11.5px">点开直接播，不消耗请求</span></div>
  <div id="recentList" style="display:flex;overflow-x:auto;padding-bottom:4px"></div>
</div>
<div class="tip" id="tip" style="display:none"></div>

<div class="player" id="player" style="position:relative">
  <div id="skippanel" style="display:none;background:#fafbfc;border-bottom:1px solid var(--line);padding:12px 14px;font-size:12.5px;max-height:220px;overflow-y:auto">
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:9px">
      <b style="font-size:12.5px">跳过片段</b>
      <span style="color:var(--sub);font-size:11px">支持 5.5 或 00:00:05.500（精确到毫秒）</span>
      <span style="flex:1"></span>
      <button id="sksave" style="border:none;background:var(--pri);color:#fff;border-radius:6px;padding:4px 12px;font-size:12px;cursor:pointer;font-family:inherit;margin-right:6px">保存</button><button id="skhide" style="border:1px solid var(--line);background:#fff;color:var(--sub);border-radius:6px;padding:4px 10px;font-size:12px;cursor:pointer;font-family:inherit">收起</button>
    </div>
    <div style="display:flex;align-items:center;gap:7px;margin-bottom:7px;flex-wrap:wrap">
      <label style="display:flex;align-items:center;gap:4px;width:64px"><input type="checkbox" id="skHeadOn"> 片头</label>
      <span>0.000 →</span><input id="skHeadV" value="0" style="width:100px;border:1px solid var(--line);border-radius:5px;padding:4px 7px;font-family:Consolas,monospace;font-size:12px">
      <span>秒</span>
    </div>
    <div style="display:flex;align-items:center;gap:7px;margin-bottom:7px;flex-wrap:wrap">
      <label style="display:flex;align-items:center;gap:4px;width:64px"><input type="checkbox" id="skTailOn"> 片尾</label>
      <input id="skTailV" value="0" style="width:100px;border:1px solid var(--line);border-radius:5px;padding:4px 7px;font-family:Consolas,monospace;font-size:12px">
      <span>→ 结束</span>
    </div>
    <div id="skAds"></div>
    <button id="skAddAd" style="border:1px dashed var(--line);background:#fff;color:var(--pri);border-radius:6px;padding:3px 10px;font-size:11.5px;cursor:pointer;font-family:inherit;margin-top:2px">+ 添加广告片段</button>
    <div id="skTip" style="margin-top:7px;font-size:11.5px;color:var(--sub)"></div>
  </div>
  <div class="phead">
    <span class="t" id="pt">—</span>
    <span class="x" id="px">收起</span>
  </div>
  <video id="v" controls playsinline></video>
  <div class="eps" id="eps" style="display:flex">
    <div class="lb" id="epslb">选集</div>
    <span id="epBtns" style="display:contents"></span>
    <button id="skipbtn" class="ep" style="border-color:#2563eb;color:#2563eb;font-weight:600">跳过 ⏭</button>
  </div>
  <div class="m3u" id="progline" style="display:none;background:#f0f7ff">
    <span class="lb" style="color:#2563eb">上次</span>
    <span id="proginfo" style="flex:1;font-size:11.5px;color:#2563eb"></span>
    <button id="prclear" style="border:1px solid #dbeafe;background:#fff;color:#2563eb;border-radius:6px;padding:4px 10px;font-size:11.5px;cursor:pointer;font-family:inherit">清除记录</button>
  </div>
  <div class="m3u">
    <span class="lb">m3u8</span>
    <code id="mu">—</code>
    <button id="mc">复制</button>
  </div>
</div>

<div class="grid" id="grid"><div class="empty-art">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round">
    <rect x="2" y="5" width="20" height="14" rx="2"/>
    <path d="M6.5 5v14M17.5 5v14M2 9.5h4.5M2 14.5h4.5M17.5 9.5H22M17.5 14.5H22"/>
    <circle cx="12" cy="12" r="2.6"/>
  </svg>
  <div class="t">输入片名，开始找片</div>
  <div class="s">搜索一次只发一次请求</div>
</div></div>

<script src="hls.min.js"></script>
<script>
const API='sou_api.php', BASE='https://www.gdzyxh.com';
const $=id=>document.getElementById(id);
let hls=null, cur={id:0,name:'',eps:[],n:1,cache:{}};

function tip(html){ $('tip').innerHTML=html; }
function esc(s){ return String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }

function render(list){
  if(!list.length){ $('grid').innerHTML='<div class="empty">没有找到</div>'; return; }
  $('grid').innerHTML=list.map(x=>{
    const inner = x.pic
      ? '<img src="'+esc(x.pic)+'" loading="lazy" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"><div class="ph" style="display:none">无图</div>'
      : '<div class="ph" style="display:flex;background:linear-gradient(135deg,#e0e7ff,#c7d2fe)"><svg viewBox=\'0 0 24 24\' style=\'width:26px;height:26px;stroke:#94a3b8;fill:none;stroke-width:1.4\'><rect x=\'3\' y=\'5\' width=\'18\' height=\'14\' rx=\'2\'/><path d=\'M10 9.5v5l4-2.5z\'/></svg></div>';
    return '<div class="card" data-id="'+esc(x.id)+'" data-n="'+esc(x.name)+'" data-p="'+esc(x.pic||'')+'"><div class="imgw">'+inner+'</div><div class="n">'+esc(x.name)+'</div></div>';
  }).join('');
  [...$('grid').querySelectorAll('.card')].forEach(c=>{
    c.onclick=function(){ open(c.getAttribute('data-id'), c.getAttribute('data-n'), c.getAttribute('data-p')); };
  });
}

async function search(){
  var kw=$('kw').value.trim();
  if(!kw){ tip('<span class="wait">请输入片名</span>'); return; }
  var btn=$('go');
  if(btn.disabled) return;
  btn.disabled=true;
  btn.textContent='搜索中…';
  tip('<span class="wait">正在搜索「'+esc(kw)+'」…</span>');
  $('grid').innerHTML='<div class="empty-art" style="grid-column:1/-1"><div class="spinner"></div><div class="t">正在搜索「'+esc(kw)+'」…</div><div class="s">请稍候</div></div>';

  /* 同关键词 10 分钟内走本地缓存，0 请求 */
  var ckey='sou_s_'+kw.toLowerCase();
  try{
    var raw=localStorage.getItem(ckey);
    if(raw){
      var c=JSON.parse(raw);
      if(c && c.ts && (Date.now()-c.ts) < 600000 && c.list){
        render(c.list);
        tip('<span class="ok">找到 '+c.list.length+' 部</span>（本地缓存）');
        btn.disabled=false; btn.textContent='搜索';
        return;
      }
    }
  }catch(e){}

  try{
    var ctrl = (typeof AbortController!=='undefined') ? new AbortController() : null;
    var tid = ctrl ? setTimeout(function(){ ctrl.abort(); }, 20000) : null;
    var r=await fetch(API+'?wd='+encodeURIComponent(kw), ctrl ? {cache:'no-store', signal:ctrl.signal} : {cache:'no-store'});
    if(tid) clearTimeout(tid);
    var d=await r.json();
    if(d && d.list && d.list.length){
      render(d.list);
      tip('<span class="ok">找到 '+d.list.length+' 部</span>');
      try{ localStorage.setItem(ckey, JSON.stringify({ts:Date.now(), list:d.list})); }catch(e){}
    }
    else { $('grid').innerHTML='<div class="empty">没有找到「'+esc(kw)+'」</div>'; tip('<span class="err">没有结果</span>'); }
  }catch(e){
    var isTimeout = (e && e.name==='AbortError');
    $('grid').innerHTML='<div class="empty">'+(isTimeout?'搜索超时，请重试':'搜索失败，请重试')+'</div>';
    tip('<span class="err">'+(isTimeout?'搜索超时':'请求失败')+'</span>');
  }finally{
    btn.disabled=false;
    btn.textContent='搜索';
  }
}

function renderEps(){
  var eb=document.getElementById('eps'); if(eb) eb.style.display='flex';
  var el=document.getElementById('epslb'); if(el) el.textContent='共 '+cur.eps.length+' 集';
  var box=$('epBtns');
  box.innerHTML=cur.eps.map(function(n){
    return '<button class="ep'+(n===cur.n?' on':'')+'" data-n="'+n+'">'+n+'</button>';
  }).join('');
  var nodes=box.querySelectorAll('.ep');
  for(var i=0;i<nodes.length;i++){
    (function(b){ b.onclick=function(){ switchEp(parseInt(b.getAttribute('data-n'))); }; })(nodes[i]);
  }
}

/* ===== 本地播放进度记忆（每集独立） ===== */
var POS_PREFIX='sou_pos_';
var lastSave=0, playingKey=null;

function posKey(){ return POS_PREFIX+cur.id+'_'+cur.n; }
function fmt(sec){
  sec=Math.max(0,Math.floor(sec||0));
  var h=Math.floor(sec/3600), m=Math.floor((sec%3600)/60), ss=sec%60;
  function pad(n){ return (n<10?'0':'')+n; }
  return h>0 ? h+':'+pad(m)+':'+pad(ss) : m+':'+pad(ss);
}
function readPos(){
  if(!playingKey) return null;
  try{
    var raw=localStorage.getItem(playingKey);
    if(!raw) return null;
    var o=JSON.parse(raw);
    if(!o || typeof o.t!=='number') return null;
    return o;
  }catch(e){ return null; }
}
function savePos(force){
  if(!playingKey) return;
  var v=document.getElementById('v');
  if(!v || !v.duration || !isFinite(v.duration) || v.duration<=0) return;
  var now=Date.now();
  if(!force && now-lastSave<5000) return;
  lastSave=now;
  try{
    localStorage.setItem(playingKey, JSON.stringify({
      t: Math.floor(v.currentTime),
      d: Math.floor(v.duration),
      ts: now
    }));
  }catch(e){}
}
function clearPos(){
  try{ if(playingKey) localStorage.removeItem(playingKey); }catch(e){}
  var pl=document.getElementById('progline');
  if(pl) pl.style.display='none';
}
function showPos(){
  var o=readPos();
  var pl=document.getElementById('progline');
  if(!pl) return;
  if(!o || o.t<5){ pl.style.display='none'; return; }
  pl.style.display='flex';
  var pi=document.getElementById('proginfo');
  if(pi) pi.textContent='上次看到 '+fmt(o.t)+(o.d?' / 共 '+fmt(o.d):'')+'，将自动续播';
}

/* ===== 本地缓存：一次拿全集，以后零请求 ===== */
function ck(id){ return 'sou_cache_'+id; }
function readCache(id){
  try{ var v=localStorage.getItem(ck(id)); return v?JSON.parse(v):null; }catch(e){ return null; }
}
function writeCache(id,obj){
  try{ localStorage.setItem(ck(id), JSON.stringify(obj)); }catch(e){}
}
function getLastEp(id){
  try{
    var raw=localStorage.getItem('sou_last_'+id);
    if(!raw) return 0;
    var o=JSON.parse(raw);
    return (o && o.ep>0) ? o.ep : 0;
  }catch(e){ return 0; }
}
function listCache(){
  var map={};
  try{
    /* 搜索过并缓存了海报的 */
    for(var i=0;i<localStorage.length;i++){
      var k=localStorage.key(i);
      if(k && k.indexOf('sou_cache_')===0){
        try{
          var o=JSON.parse(localStorage.getItem(k));
          if(o && o.name){
            var cid=k.slice(11);
            o.id=cid;
            o.lastEp=getLastEp(cid);
            map[cid]=o;
          }
        }catch(e){}
      }
    }
    /* 在播放页看过的（哪怕没搜索缓存过，也要出现在继续观看里） */
    for(var i2=0;i2<localStorage.length;i2++){
      var k2=localStorage.key(i2);
      if(k2 && k2.indexOf('sou_last_')===0){
        try{
          var lo=JSON.parse(localStorage.getItem(k2));
          if(!lo || !lo.ep) continue;
          var lid=k2.slice(9);
          if(map[lid]){
            map[lid].lastEp=lo.ep;
            if(lo.ts && (!map[lid].ts || lo.ts>map[lid].ts)) map[lid].ts=lo.ts;
          }else{
            map[lid]={ id:lid, name:lo.name||('影片 '+lid), lastEp:lo.ep, ts:lo.ts||0 };
          }
        }catch(e){}
      }
    }
  }catch(e){}
  var out=[];
  for(var kk in map){ if(map.hasOwnProperty(kk)) out.push(map[kk]); }
  out.sort(function(a,b){ return (b.ts||0)-(a.ts||0); });
  return out;
}
function showRecent(){
  var list=listCache().slice(0,14);
  var box=$('recentBox'), wrap=$('recentList');
  if(!list.length){ box.style.display='none'; return; }
  box.style.display='block';
  wrap.innerHTML=list.map(function(x){
    var pic = x.pic ? '<img src="'+esc(x.pic)+'" style="width:100%;height:100%;object-fit:cover;display:block" onerror="this.style.display=\'none\'">' : '';
    var epBadge = (x.lastEp && x.lastEp>1)
      ? '<div style="position:absolute;right:0;bottom:0;left:0;background:rgba(0,0,0,.72);color:#fff;font-size:10px;padding:2px 3px;text-align:center;border-radius:0 0 8px 8px">看到第'+x.lastEp+'集</div>'
      : '';
    return '<div class="rcard" data-id="'+esc(x.id)+'" data-name="'+esc(x.name)+'" style="flex:0 0 auto;width:74px;margin-right:8px;cursor:pointer">'+
      '<div style="position:relative;width:100%;padding-top:150%;overflow:hidden;border-radius:8px;background:var(--hover);box-shadow:var(--shadow)">'+pic+epBadge+'</div>'+
      '<div style="font-size:11px;line-height:1.3;margin-top:3px;height:2.6em;overflow:hidden">'+esc(x.name)+'</div></div>';
  }).join('');
  var nodes=wrap.querySelectorAll('.rcard');
  for(var j=0;j<nodes.length;j++){
    (function(n){
      n.onclick=function(){ open(n.getAttribute('data-id'), n.getAttribute('data-name')); };
    })(nodes[j]);
  }
}

async function open(id,name,pic){
  /* 点击直接跳到独立播放页；有缓存就把 m3u8 一起带过去，0 请求 */
  var c=readCache(id);
  /* 上次看到第几集：有记录就直接续播那一集 */
  var startEp=1;
  try{
    var lraw=localStorage.getItem('sou_last_'+id);
    if(lraw){ var lo=JSON.parse(lraw); if(lo && lo.ep>0) startEp=lo.ep; }
  }catch(e){}
  var url='play.php?id='+encodeURIComponent(id)+'&ep='+startEp+'&name='+encodeURIComponent(name||'');
  /* 只有从第 1 集开始时才能带缓存里的 m3u8（那是第1集的） */
  if(startEp===1 && c && c.eps && c.eps.length){
    var first=null;
    for(var i=0;i<c.eps.length;i++){ if(c.eps[i] && c.eps[i].m3u8){ first=c.eps[i]; break; } }
    if(first){
      url+='&m3u8='+encodeURIComponent(first.m3u8)+'&eps='+c.eps.length;
    }
  }
  location.href=url;
}

async function switchEp(n){
  if(n===cur.n && cur.cache[n]) return;
  savePos(true);          // 先用旧集的键存下进度
  cur.n=n; renderEps();
  if(cur.cache[n]){ play(cur.cache[n]); return; }
  $('mu').textContent='获取第 '+n+' 集…';
  tip('<span class="wait">取第 '+n+'~'+(n+3)+' 集…</span>');
  try{
    /* 一次取 4 集（当前集起），下次再往后推 */
    var got=0;
    var r=await fetch(API+'?id='+encodeURIComponent(cur.id)+'&all=1&from='+n+'&to='+(n+3),{cache:'no-store'});
    if(r.status===200){
      var d=await r.json();
      (d.items||[]).forEach(function(x){ if(x.m3u8){ cur.cache[x.n]=x.m3u8; got++; } });
    }
    /* 批量没拿到，退回单集 */
    if(!cur.cache[n]){
      var r2=await fetch(API+'?id='+encodeURIComponent(cur.id)+'&n='+n,{cache:'no-store'});
      var d2=await r2.json();
      if(d2.m3u8){ cur.cache[n]=d2.m3u8; got++; }
    }
    if(cur.cache[n]){
      play(cur.cache[n]);
      tip('<span class="ok">第 '+n+' 集</span>'+(got>1?'（顺带取了 '+got+' 集）':''));
      logIt('播放'+n, cur.name, cur.cache[n]);
    }else{
      m3u8url.textContent='第 '+n+' 集未取到';
      tip('<span class="err">第 '+n+' 集未取到（该集源可能失效）</span>');
    }
  }catch(e){
    tip('<span class="err">取流失败</span>');
  }
}

/* ===== 跳过片段（本地配置，精确到毫秒） ===== */
var skipRanges = [];
var skipCfg = {head:null, tail:null, ads:[]};

function parseT(v){
  if(v===null||v===undefined) return NaN;
  var str=String(v).trim();
  if(!str) return NaN;
  if(str.indexOf(':')>-1){
    var p=str.split(':');
    var nums=[]; for(var i=0;i<p.length;i++){ var x=Number(p[i]); if(isNaN(x)) return NaN; nums.push(x); }
    var sec=0; for(var j=0;j<nums.length;j++) sec=sec*60+nums[j];
    return sec;
  }
  var n=parseFloat(str);
  return isNaN(n)?NaN:n;
}
function fmtT(sec){
  if(!isFinite(sec)) return '0.000';
  var h=Math.floor(sec/3600), m=Math.floor((sec%3600)/60), ss=sec%60;
  function pad(n,w){ w=w||2; var t=String(n); while(t.length<w) t='0'+t; return t; }
  var ms=pad(Math.round((ss-Math.floor(ss))*1000),3);
  return (h>0 ? h+':'+pad(m)+':'+pad(Math.floor(ss))+'.'+ms : m+':'+pad(Math.floor(ss))+'.'+ms);
}
function skipKey(){ return 'sou_skip_'+cur.id; }
function loadSkip(){
  try{
    var raw=localStorage.getItem(skipKey());
    skipCfg = raw ? JSON.parse(raw) : {head:null,tail:null,ads:[]};
  }catch(e){ skipCfg={head:null,tail:null,ads:[]}; }
  if(!skipCfg.ads) skipCfg.ads=[];
  buildRanges();
  try{ fillSkipUI(); }catch(e){}
}
function saveSkip(){
  try{ localStorage.setItem(skipKey(), JSON.stringify(skipCfg)); }catch(e){}
  buildRanges();
}
function buildRanges(){
  skipRanges=[];
  var v=document.getElementById('v');
  var dur=(v && isFinite(v.duration)) ? v.duration : 0;
  if(skipCfg.head!==null && skipCfg.head>0) skipRanges.push({a:0,b:skipCfg.head,label:'片头'});
  if(skipCfg.tail!==null && dur>0 && skipCfg.tail<dur) skipRanges.push({a:skipCfg.tail,b:dur,label:'片尾'});
  (skipCfg.ads||[]).forEach(function(x){
    if(x && isFinite(x.a) && isFinite(x.b) && x.b>x.a) skipRanges.push({a:x.a,b:x.b,label:'广告'});
  });
}
function applySkip(){
  var v=document.getElementById('v');
  if(!v || !isFinite(v.duration) || v.duration<=0) return;
  if(v.seeking) return;
  var t=v.currentTime;
  for(var i=0;i<skipRanges.length;i++){
    var r=skipRanges[i];
    if(t>=r.a && t<r.b-0.03){ v.currentTime=r.b; return; }
  }
}

/* ===== 取证日志 ===== */
var logs=[], seq=0;
function logIt(action,name,url){
  seq++;
  logs.push({seq:seq, time:new Date().toLocaleString(), action:action, name:name, url:url});
  var el=document.getElementById('logcnt');
  if(el) el.textContent=logs.length;
}

function fillSkipUI(){
  $('skHeadOn').checked = (skipCfg.head!==null && skipCfg.head>0);
  $('skHeadV').value = (skipCfg.head!==null && skipCfg.head>0) ? (+skipCfg.head).toFixed(3) : '0';
  $('skTailOn').checked = (skipCfg.tail!==null);
  $('skTailV').value = (skipCfg.tail!==null) ? (+skipCfg.tail).toFixed(3) : '0';
  renderAds();
}
function renderAds(){
  const box=$('skAds');
  box.innerHTML=(skipCfg.ads||[]).map((x,i)=>
    '<div style="display:flex;align-items:center;gap:7px;margin-bottom:6px;flex-wrap:wrap">'+
      '<label style="display:flex;align-items:center;gap:4px;width:64px">广告 '+(i+1)+'</label>'+
      '<input data-i="'+i+'" data-k="a" value="'+(+x.a).toFixed(3)+'" style="width:100px;border:1px solid var(--line);border-radius:5px;padding:4px 7px;font-family:Consolas,monospace;font-size:12px">'+
      '<span>→</span>'+
      '<input data-i="'+i+'" data-k="b" value="'+(+x.b).toFixed(3)+'" style="width:100px;border:1px solid var(--line);border-radius:5px;padding:4px 7px;font-family:Consolas,monospace;font-size:12px">'+
      '<span>秒</span>'+
      '<button data-del="'+i+'" style="border:none;background:transparent;color:#dc2626;cursor:pointer;font-size:12px">删除</button>'+
    '</div>').join('');
  box.querySelectorAll('input').forEach(inp=>{
    inp.onchange=()=>{
      const i=+inp.dataset.i, k=inp.dataset.k, val=parseT(inp.value);
      if(isFinite(val)) skipCfg.ads[i][k]=val;
    };
  });
  box.querySelectorAll('[data-del]').forEach(btn=>{
    btn.onclick=()=>{ skipCfg.ads.splice(+btn.dataset.del,1); renderAds(); };
  });
}

$('skipbtn').onclick=()=>{
  const p=$('skippanel');
  const show = (p.style.display==='none' || !p.style.display);
  p.style.display = show ? 'block' : 'none';
  $('skipbtn').style.background = show ? 'rgba(37,99,235,.85)' : 'rgba(0,0,0,.55)';
};
$('skhide').onclick=()=>{ $('skippanel').style.display='none'; $('skipbtn').style.background='rgba(0,0,0,.55)'; };
$('skAddAd').onclick=()=>{
  const v=$('v');
  const t=(v && isFinite(v.currentTime)) ? +v.currentTime : 0;
  skipCfg.ads.push({a:+t.toFixed(3), b:+(t+30).toFixed(3)});
  renderAds();
  $('skTip').textContent='已按当前播放位置添加，改完记得点保存';
};
$('sksave').onclick=()=>{
  const h=parseT($('skHeadV').value);
  skipCfg.head = $('skHeadOn').checked && isFinite(h) && h>0 ? h : null;
  const tl=parseT($('skTailV').value);
  skipCfg.tail = $('skTailOn').checked && isFinite(tl) && tl>0 ? tl : null;
  skipCfg.ads=(skipCfg.ads||[]).filter(x=>isFinite(x.a)&&isFinite(x.b)&&x.b>x.a);
  saveSkip();
  const v=$('v');
  const parts=[];
  if(skipCfg.head) parts.push('片头 0→'+skipCfg.head.toFixed(3)+'s');
  if(skipCfg.tail) parts.push('片尾 '+skipCfg.tail.toFixed(3)+'s→结束');
  if(skipCfg.ads.length) parts.push('广告 '+skipCfg.ads.length+' 段');
  $('skTip').textContent = parts.length ? '已保存：'+parts.join('，') : '已清空跳过设置';
  tip('<span class="ok">跳过设置已保存（仅存本机）</span>');
  if(v && skipRanges.length) applySkip();
};

/* 绑定一次即可 */
(function bindVideo(){
  const v=$('v');
  v.addEventListener('timeupdate',()=>{ savePos(false); applySkip(); });
  v.addEventListener('loadedmetadata',()=>{ buildRanges(); });
  v.addEventListener('pause',()=>{ savePos(true); });
  v.addEventListener('loadedmetadata',()=>{
    const o=readPos();
    if(o && o.t>5){
      const dur=v.duration;
      // 距离结尾 10 秒内不续播，从头开始
      if(!dur || o.t < dur-10){ v.currentTime=o.t; }
      else { clearPos(); }
    }
  });
  v.addEventListener('ended',()=>{ clearPos(); });
})();

function play(url){
  $('mu').textContent=url;
  if(hls){ try{hls.destroy();}catch(e){} hls=null; }
  const v=$('v'); v.pause();
  playingKey = posKey();     // 关键：切集后这里才切换到新集的键
  lastSave=0;
  showPos();
  if(window.Hls && Hls.isSupported()){
    hls=new Hls(); hls.loadSource(url); hls.attachMedia(v);
    hls.on(Hls.Events.MANIFEST_PARSED,()=>v.play().catch(()=>{}));
  } else { v.src=url; v.play().catch(()=>{}); }
}

showRecent();

/* 拉一次服务器上的观影记录（每进一次搜索页只请求 1 次），把别的设备看过的合并过来 */
(function(){
  if (!window.fetch) return;
  fetch('watch.php?act=get', {cache:'no-store', credentials:'same-origin'})
    .then(function(r){ return r.json(); })
    .then(function(d){
      if (!d || !d.ok || !d.items) return;
      var changed = false;
      for (var k in d.items) {
        if (!d.items.hasOwnProperty(k)) continue;
        var so = d.items[k];
        if (!so || !so.ep) continue;
        try {
          var cur = localStorage.getItem('sou_last_' + k);
          var co = cur ? JSON.parse(cur) : null;
          if (!co || (so.ts * 1000) > (co.ts || 0)) {
            localStorage.setItem('sou_last_' + k, JSON.stringify({ep: so.ep, name: so.name || '', ts: so.ts * 1000}));
            changed = true;
          }
        } catch (e) {}
      }
      if (changed) showRecent();
    }).catch(function(){});
})();
/* 主题切换 */
(function(){
  var saved=null;
  try{ saved=localStorage.getItem('sou_theme'); }catch(e){}
  if(saved){ document.documentElement.setAttribute('data-theme',saved); }
  var tb=document.getElementById('themeBtn');
  function sync(){ tb.textContent = document.documentElement.getAttribute('data-theme')==='dark' ? '☀️' : '🌙'; }
  sync();
  tb.onclick=function(){
    var cur=document.documentElement.getAttribute('data-theme');
    var next = cur==='dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme',next);
    try{ localStorage.setItem('sou_theme',next); }catch(e){}
    sync();
  };
})();

$('go').onclick=search;
$('kw').onkeydown=e=>{ if(e.key==='Enter') search(); };
$('px').onclick=()=>{ $('player').classList.remove('show'); if(hls){try{hls.destroy()}catch(e){} hls=null;} $('v').pause(); };
$('prclear').onclick=()=>{ clearPos(); tip('<span class="ok">已清除这一集的播放记录</span>'); };
$('mc').onclick=async()=>{
  const t=$('mu').textContent;
  if(!t||t==='—'||t.indexOf('获取')===0) return;
  try{ await navigator.clipboard.writeText(t); tip('<span class="ok">已复制</span>'); }catch(e){}
};

// 不做任何自动请求：只有你点搜索或点片时才发请求
</script>
</body></html>
