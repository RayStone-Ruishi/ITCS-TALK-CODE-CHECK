/* 影视检索 + 音乐：在左侧图标栏（nav.rail）里加电影和音乐两个按钮
   兼容会重建 DOM 的页面，被清掉后自动补回 */
(function () {
  if (window.__souRailInit) return;
  window.__souRailInit = true;

  var BTNS = [
    { id: 'railSou',   icon: '🎬', title: '影视检索', href: '/sou.php' },
    { id: 'railMusic', icon: '🎵', title: '音乐搜听', href: '/music.php' },
    { id: 'railApp',   icon: '📲', title: '下载 App', href: '/downloadapp.html' }
  ];

  function makeBtn(cfg) {
    var b = document.createElement('button');
    b.className = 'rail-btn';
    b.id = cfg.id;
    b.type = 'button';
    b.title = cfg.title;
    b.textContent = cfg.icon;
    b.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      location.href = cfg.href;
    });
    return b;
  }

  function add() {
    var rail = document.querySelector('nav.rail');
    if (!rail) return false;

    var anchor = document.getElementById('railScan');
    var sp = rail.querySelector('.rail-sp');

    for (var i = 0; i < BTNS.length; i++) {
      var cfg = BTNS[i];
      if (document.getElementById(cfg.id)) {
        anchor = document.getElementById(cfg.id);
        continue;
      }
      var btn = makeBtn(cfg);
      if (anchor && anchor.parentNode === rail) {
        anchor.insertAdjacentElement('afterend', btn);
      } else if (sp) {
        rail.insertBefore(btn, sp);
      } else {
        rail.appendChild(btn);
      }
      anchor = btn;
    }
    return !!document.getElementById('railSou');
  }

  add();
  try {
    new MutationObserver(function () { add(); })
      .observe(document.documentElement, { childList: true, subtree: true });
  } catch (e) {}
  var t = 0;
  var timer = setInterval(function () {
    if (add()) { t = 0; } else if (++t > 120) { clearInterval(timer); }
  }, 1200);
})();
