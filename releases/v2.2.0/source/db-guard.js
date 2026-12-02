/* ============================================================
 * 课堂活动系统 v2.0 · 数据库连接守卫
 * ------------------------------------------------------------
 * 每个页面都引入本脚本：
 *   1) 顶部显示一条数据库连接状态（检测中 / 正常 / 失败）
 *   2) 数据库未连接时盖住页面、禁止一切操作
 *   3) 连接成功后派发 dbready 事件，页面脚本据此开始读写数据
 *
 * 入口可见性：
 *   「系统初始化」链接与按钮默认【不显示】，学生端（index / lesson1）看不到。
 *   只有教师看板在引入本脚本前设置 window.DB_GUARD_SHOW_INIT = true 才展示。
 *   初始化页 init.html 设置 window.DB_GUARD_NO_BLOCK = true，只显示状态条、不遮挡。
 * ============================================================ */
(function () {
  'use strict';

  var NO_BLOCK   = (window.DB_GUARD_NO_BLOCK === true);
  var SHOW_INIT  = (window.DB_GUARD_SHOW_INIT === true);   // 仅教师看板开启
  var STATUS_URL = 'api/status.php';
  var INIT_URL   = 'init.html';
  var LOCAL_FILE = (window.location.protocol === 'file:');

  window.DB_READY = false;   // 页面脚本可用它判断是否允许读写数据

  /* ---------- 样式 ---------- */
  var css = ''
    + '.dbbar{position:sticky;top:0;z-index:9999;display:flex;align-items:center;gap:9px;flex-wrap:wrap;'
    + 'padding:7px 16px;font:600 13px/1.6 "Microsoft YaHei","PingFang SC",system-ui,sans-serif;'
    + 'background:#eef4ff;color:#244a80;border-bottom:1px solid #d6e2f5;}'
    + '.dbbar .dot{width:9px;height:9px;border-radius:50%;background:#7b93b8;flex:none;}'
    + '.dbbar .txt{flex:1;min-width:180px;}'
    + '.dbbar .acts{display:flex;gap:8px;align-items:center;}'
    + '.dbbar a,.dbbar button{font:600 12px/1 "Microsoft YaHei",system-ui,sans-serif;'
    + 'color:inherit;background:rgba(255,255,255,.75);border:1px solid currentColor;'
    + 'border-radius:7px;padding:6px 11px;cursor:pointer;text-decoration:none;}'
    + '.dbbar a:hover,.dbbar button:hover{background:#fff;}'
    + '.dbbar-ok{background:#e9f8f1;color:#176b47;border-color:#bde8d5;}'
    + '.dbbar-ok .dot{background:#1f9d6b;}'
    + '.dbbar-bad{background:#fdecea;color:#a12c22;border-color:#f5c6c1;}'
    + '.dbbar-bad .dot{background:#e0483d;}'
    + '.dbmask{position:fixed;top:0;right:0;bottom:0;left:0;z-index:9998;'
    + 'background:rgba(244,247,251,.97);display:flex;align-items:center;justify-content:center;padding:20px;'
    + 'font-family:"Microsoft YaHei","PingFang SC",system-ui,sans-serif;}'
    + '.dbmask-card{background:#fff;border:1px solid #e6edf5;border-radius:16px;'
    + 'box-shadow:0 16px 40px rgba(20,70,140,.14);padding:32px 30px;max-width:500px;width:100%;text-align:center;}'
    + '.dbmask-card .ico{width:54px;height:54px;border-radius:16px;background:#fdecea;color:#e0483d;'
    + 'display:grid;place-items:center;margin:0 auto 16px;font-size:28px;font-weight:800;}'
    + '.dbmask-card h2{margin:0 0 10px;font-size:20px;color:#1f2d3d;}'
    + '.dbmask-card p{margin:0 0 8px;font-size:14px;line-height:1.8;color:#5b6b85;}'
    + '.dbmask-card .reason{margin:12px 0 20px;padding:10px 14px;border-radius:9px;'
    + 'background:#f8fbff;border:1px solid #e6edf5;font-size:13px;color:#a12c22;word-break:break-all;text-align:left;}'
    + '.dbmask-card .row{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:6px;}'
    + '.dbmask-card .btn{display:inline-block;padding:11px 20px;border-radius:10px;font-size:14px;'
    + 'font-weight:700;text-decoration:none;cursor:pointer;border:1px solid #c8daf0;}'
    + '.dbmask-card .btn-primary{background:#1b6ec2;color:#fff;border-color:#1b6ec2;}'
    + '.dbmask-card .btn-ghost{background:#fff;color:#0d4a9e;}';
  var style = document.createElement('style');
  style.type = 'text/css';
  if (style.styleSheet) { style.styleSheet.cssText = css; } else { style.appendChild(document.createTextNode(css)); }
  document.getElementsByTagName('head')[0].appendChild(style);

  /* ---------- 状态条 ---------- */
  var bar = document.createElement('div');
  bar.className = 'dbbar';
  bar.id = 'dbStatusBar';
  bar.innerHTML = '<span class="dot"></span><span class="txt"></span>'
                + '<span class="acts">'
                + (SHOW_INIT ? '<a href="' + INIT_URL + '">系统初始化</a>' : '')
                + '<button type="button">重新检测</button></span>';
  document.body.insertBefore(bar, document.body.firstChild);
  var barTxt = bar.querySelector('.txt');
  var barBtn = bar.querySelector('button');
  barBtn.onclick = function () { check(); };

  /* ---------- 遮罩 ---------- */
  var mask = null;
  function ensureMask() {
    if (NO_BLOCK || mask) { return; }
    mask = document.createElement('div');
    mask.className = 'dbmask';
    // 学生端只给「重新检测」，不出现任何指向 init.html 的入口
    var row = SHOW_INIT
      ? '<a class="btn btn-primary" href="' + INIT_URL + '">前往系统初始化</a>'
        + '<button class="btn btn-ghost db-retry" type="button">重新检测</button>'
      : '<button class="btn btn-primary db-retry" type="button">重新检测</button>';
    mask.innerHTML = '<div class="dbmask-card">'
      + '<div class="ico">!</div><h2></h2><p class="lead"></p>'
      + '<div class="reason"></div>'
      + '<div class="row">' + row + '</div>'
      + '<p style="margin-top:16px;font-size:12px;color:#8fa0b5">数据库连接成功后本提示会自动消失，页面即可正常使用。</p>'
      + '</div>';
    document.body.appendChild(mask);
    mask.querySelector('.db-retry').onclick = function () { check(); };
  }
  function removeMask() {
    if (mask && mask.parentNode) { mask.parentNode.removeChild(mask); }
    mask = null;
  }

  function waiting(silent) {
    if (silent && (mask || NO_BLOCK)) { return; }   // 静默重试保留现有提示，避免闪烁
    bar.className = 'dbbar';
    barTxt.textContent = '正在检测数据库连接…';
    ensureMask();
    if (mask) {
      mask.querySelector('h2').textContent = '正在检测数据库连接…';
      mask.querySelector('.lead').textContent = '请稍候，连接成功后页面会自动放行。';
      mask.querySelector('.reason').textContent = '';
    }
  }
  function good(j) {
    window.DB_READY = true;
    bar.className = 'dbbar dbbar-ok';
    var db = j.db || {};
    var where = db.name ? (db.name + ' @ ' + db.host + ':' + db.port) : 'MySQL';
    var ver = j.version ? (' · ' + j.version) : '';
    barTxt.textContent = '● 数据库连接正常 · ' + where + ver;
    removeMask();
    try { document.dispatchEvent(new Event('dbready')); } catch (e) { /* 老浏览器忽略 */ }
  }
  function bad(j, msg) {
    window.DB_READY = false;
    var fresh = !(j && j.initialized);
    if (NO_BLOCK) {
      // 初始化页：未连接是正常起点，只提示、不判红、不遮挡
      bar.className = 'dbbar';
      barTxt.textContent = fresh
        ? '○ 系统尚未初始化 · 请在下方填写数据库连接信息'
        : '○ 数据库当前未连接 · ' + (msg || (j && j.msg) || '');
      return;
    }
    bar.className = 'dbbar dbbar-bad';
    barTxt.textContent = '● 数据库连接失败 · ' + (msg || j.msg || '未知原因');
    ensureMask();
    if (!mask) { return; }
    mask.querySelector('h2').textContent = SHOW_INIT
      ? (fresh ? '系统还没有初始化' : '数据库连接失败')
      : (fresh ? '系统正在准备中' : '暂时无法上课');
    mask.querySelector('.lead').textContent = SHOW_INIT
      ? (fresh ? '首次部署请先填写 MySQL 连接信息，由系统自动创建数据库和数据表。'
               : '数据库暂时连不上，为避免成绩丢失，页面操作已暂停。请检查数据库服务与配置。')
      : '请告诉老师处理一下，连接恢复后页面会自动继续。';
    mask.querySelector('.reason').textContent = msg || (j && j.msg) || '未能读取数据库状态';
  }

  function check(silent) {
    if (LOCAL_FILE) {
      // 双击本地文件预览：PHP 根本不会执行，不能误报成「数据库故障」
      window.DB_READY = false;
      bar.className = 'dbbar';
      barTxt.textContent = '○ 本地预览模式 · 数据库状态需部署到 PHP 服务器后检测';
      if (!NO_BLOCK) {
        ensureMask();
        if (mask) {
          mask.querySelector('h2').textContent = '这是本地预览';
          mask.querySelector('.lead').textContent =
            '当前是用 file:// 直接打开的本地文件，PHP 不会被执行，数据库功能无法使用。';
          mask.querySelector('.reason').textContent = SHOW_INIT
            ? '请把「部署」文件夹整个上传到 PHP 服务器，通过 http:// 访问 init.html 完成初始化。'
            : '请老师把「部署」文件夹整个上传到 PHP 服务器后，通过 http:// 打开本页面。';
        }
      }
      return;
    }
    waiting(silent);
    if (typeof fetch !== 'function') {
      bad(null, '当前浏览器版本过旧，不支持页面所需功能，请改用较新的 Chrome / Edge');
      return;
    }
    fetch(STATUS_URL + '?_=' + Date.now(), { cache: 'no-store' })
      .then(function (r) {
        if (!r.ok) { throw new Error('状态接口返回 HTTP ' + r.status); }
        return r.json();
      })
      .then(function (j) {
        if (j && j.connected === true) { good(j); }
        else { bad(j, (j && j.msg) || '数据库未连接'); }
      })
      .catch(function (e) {
        bad(null, '状态接口不可用：' + e.message + '（请确认服务器已启用 PHP，且 api/ 目录已上传）');
      });
  }

  check();
  // 数据库恢复后自动放行，不必手动刷新整个页面
  setInterval(function () { if (!window.DB_READY) { check(true); } }, 10000);
  window.DB_GUARD_REFRESH = check;
})();
