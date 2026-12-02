<?php
/**
 * glossary/index.php —— 黑客松高频英文黑话词典
 * 服务端：引导 Typecho 复用现有登录态与主题 header/footer，查库直接渲染卡片；
 * 前端：内联 CSS/JS 负责搜索、口音、语速、朗读、复制、现场念、加词。
 * 无 CDN、无第三方 TTS、无付费 Key —— 发音只用浏览器内置 speechSynthesis。
 */
declare(strict_types=1);

/* ============================================================
   1. 引导 Typecho（复用现有配置 / 登录态 / 主题函数）
   ============================================================ */
define('__TYPECHO_DEBUG__', true);
require_once __DIR__ . '/config.php';            // 复用 config.inc.php + pdo()

// 让 Widget_User 能读到登录 cookie（Init 内部设置 Cookie 前缀等）
if (!defined('__GLOS_INIT__')) {
    define('__GLOS_INIT__', 1);
    \Widget\Init::alloc();
}

$__opts = \Widget\Options::alloc();
$__user = \Widget\User::alloc();

// 构造一个 page 型 Archive 作为 $this：让主题 header 拿到 options/user、显示独立标题
$GLOBALS['__glos_this'] = \Typecho\Widget::widget('Widget_Archive', 'type=page&slug=glossary');
$GLOBALS['__glos_this']->options = $__opts;
$GLOBALS['__glos_this']->user    = $__user;
// 注入标题/slug：让主题 header 的 page 分支给出独立标题，而不是落回「全部文章」
$GLOBALS['__glos_this']->title = '黑客松高频英文黑话词典';
$GLOBALS['__glos_this']->slug  = 'glossary';

// 告诉 header 当前在词典页（用于导航高亮）；用请求路径判定最稳
$__glosPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';

// 主题函数（header 用到 wbclean_avatar / wbclean_bg_data / wb_is_owner 等）
$__themeDir = dirname(__DIR__) . '/usr/themes/wbclean';

// 词典页内容会随「存入词库」变化，不能被主题的整页静态缓存固化。
// wb_cache_key() 遇到非 page 的 query 会返回空 key → boot 不命中、footer 不落盘。
// 只改 QUERY_STRING，不动 REQUEST_URI 的 PATH，导航高亮判定不受影响。
if (!isset($_GET['page'])) {
    $_SERVER['QUERY_STRING'] = trim((string)($_SERVER['QUERY_STRING'] ?? '') . '&gls=1', '&');
}

if (is_readable($__themeDir . '/functions.php')) {
    require_once $__themeDir . '/functions.php';
}
// 注意：不能直接给 $this 赋值。下面 header/footer 都通过 Closure::bind 注入 $this。

/* ============================================================
   2. 查库：服务端直接渲染卡片
   ============================================================ */
$items = [];
try {
    $pdo = pdo();
    $st = $pdo->query(
        'SELECT id, term, full_form, category, zh, example_en, example_zh, sort '
        . 'FROM hackathon_glossary ORDER BY '
        . "CASE category WHEN 'output' THEN 1 WHEN 'action' THEN 2 WHEN 'ai' THEN 3 "
        . "WHEN 'team' THEN 4 WHEN 'pitch' THEN 5 WHEN 'mood' THEN 6 ELSE 9 END, sort ASC, id ASC"
    );
    $items = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    $items = [];
}

$CATS = [
    'output' => ['产出', '📦'],
    'action' => ['动作', '🛠️'],
    'ai'     => ['AI赛道', '🤖'],
    'team'   => ['协作', '🤝'],
    'pitch'  => ['路演', '🎤'],
    'mood'   => ['吐槽', '😵'],
];

/** 输出一段 JSON 内嵌用的安全文本（转义 HTML + JS 字符串） */
function glos_json(array $arr): string
{
    return json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/** HTML 转义（所有渲染字段都过这里，防 XSS） */
function glos_h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** 单张卡片的 HTML（PHP 服务端出力，字段全部转义） */
function glos_card_html(array $it): string
{
    $full = !empty($it['full_form']) ? '<div class="gls-full">' . glos_h($it['full_form']) . '</div>' : '<div class="gls-full"></div>';
    return '<article class="gls-card" data-id="' . glos_h($it['id']) . '" data-cat="' . glos_h($it['category']) . '">'
        . '<div class="gls-term">' . glos_h($it['term']) . '</div>'
        . $full
        . '<div class="gls-zh">' . glos_h($it['zh']) . '</div>'
        . '<div class="gls-eg"><div class="gls-eg-en">“' . glos_h($it['example_en']) . '”</div>'
        . '<div class="gls-eg-zh">' . glos_h($it['example_zh']) . '</div></div>'
        . '<div class="gls-acts">'
        . '<button type="button" class="gls-mini" data-act="word" data-t="' . glos_h($it['term']) . '">🔊 读单词</button>'
        . '<button type="button" class="gls-mini" data-act="sent" data-t="' . glos_h($it['example_en']) . '">🔊 读例句</button>'
        . '<button type="button" class="gls-mini" data-act="copy">📋 复制</button>'
        . '</div></article>';
}

/** 锚点导航 + 全部分区（PHP 服务端出力） */
function glos_sections_html(array $items, array $cats): string
{
    $order = ['output', 'action', 'ai', 'team', 'pitch', 'mood'];
    $anchors = '';
    $secs = '';
    foreach ($order as $cat) {
        $list = array_values(array_filter($items, function ($x) use ($cat) { return $x['category'] === $cat; }));
        if (!$list) continue;
        $meta = $cats[$cat] ?? [$cat, '🏷️'];
        $anchors .= '<a href="#sec-' . glos_h($cat) . '">' . $meta[1] . ' ' . glos_h($meta[0]) . '</a>';
        $cards = implode('', array_map('glos_card_html', $list));
        $secs .= '<section class="gls-sec" id="sec-' . glos_h($cat) . '">'
            . '<h2 class="gls-sec-h">' . $meta[1] . ' ' . glos_h($meta[0])
            . '<span class="badge">' . count($list) . ' 条</span></h2>'
            . '<div class="gls-grid">' . $cards . '</div></section>';
    }
    return '<nav class="gls-anchors" id="glsAnchors" aria-label="分区导航">' . $anchors . '</nav>'
         . '<div id="glsSections">' . $secs . '</div>';
}

/* ============================================================
   3. 头部：复用主题 header（它能正确渲染标题/导航/样式）
   ============================================================ */
$fnHeader = \Closure::bind(function ($path) {
    include $path;
}, $GLOBALS['__glos_this'], $GLOBALS['__glos_this']);
ob_start();
$fnHeader($__themeDir . '/header.php');
$__headerHtml = (string)ob_get_clean();

// 修正 header 输出的 description / canonical 为词典页专用（导航高亮已由 header 里的 $navOn['glossary'] 处理）
$__glosDesc = '黑客松高频英文黑话词典：一句话讲明白 48 小时里大家嘴里蹦的英文，含发音、例句与现场收录。';
$__headerHtml = preg_replace(
    '#<meta name="description" content="[^"]*">#',
    '<meta name="description" content="' . glos_h($__glosDesc) . '">',
    $__headerHtml,
    1
);
$__glosCanonical = rtrim((string)($__opts->siteUrl ?: ($_SERVER['HTTP_HOST'] ?? '')), '/') . '/glossary/';
$__headerHtml = preg_replace(
    '#<link rel="canonical" href="[^"]*">#',
    '<link rel="canonical" href="' . glos_h($__glosCanonical) . '">',
    $__headerHtml,
    1
);
echo $__headerHtml;
?>
<style>
/* ============ 黑客松黑话词典 · 独立样式（不依赖任何外部资源） ============ */
.gls{--g-bg:#f5f7fa;--g-card:#fff;--g-ink:#16233b;--g-ink2:#5b6b85;--g-ink3:#8794a9;
  --g-primary:#123a63;--g-primary2:#1c5287;--g-accent:#0f766e;--g-line:#e3e9f1;
  --g-shadow:0 2px 10px rgba(18,58,99,.06);--g-shadow-h:0 10px 26px rgba(18,58,99,.13);
  color:var(--g-ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"PingFang SC","Microsoft YaHei",sans-serif;}
html[data-theme="dark"] .gls{--g-bg:#101722;--g-card:#18212f;--g-ink:#e8eef7;--g-ink2:#a9b6c9;--g-ink3:#7c8aa0;
  --g-primary:#8fb8e8;--g-primary2:#6fa0d8;--g-accent:#4fd1c5;--g-line:#2a3547;
  --g-shadow:0 2px 10px rgba(0,0,0,.25);--g-shadow-h:0 10px 26px rgba(0,0,0,.4);}
.gls *{box-sizing:border-box}
.gls a{color:var(--g-accent)}
.gls-wrap{max-width:1180px;margin:0 auto;padding:26px 18px 70px}
.gls-head{text-align:center;margin-bottom:22px}
.gls-title{font-size:clamp(1.5rem,4vw,2.3rem);font-weight:800;letter-spacing:.5px;margin:0 0 8px;color:var(--g-primary)}
html[data-theme="dark"] .gls-title{color:var(--g-primary)}
.gls-sub{margin:0 auto 18px;max-width:720px;color:var(--g-ink2);font-size:.95rem;line-height:1.6}
.gls-toolbar{display:flex;flex-wrap:wrap;gap:12px 18px;align-items:center;justify-content:center;
  background:var(--g-card);border:1px solid var(--g-line);border-radius:16px;padding:16px 18px;box-shadow:var(--g-shadow);margin-bottom:18px}
.gls-field{display:flex;flex-direction:column;gap:6px;align-items:flex-start}
.gls-field>label{font-size:.78rem;color:var(--g-ink3);font-weight:600;letter-spacing:.3px}
.gls-seg{display:inline-flex;border:1px solid var(--g-line);border-radius:10px;overflow:hidden}
.gls-seg button{border:0;background:transparent;color:var(--g-ink2);padding:8px 14px;font-size:.85rem;cursor:pointer;font-weight:600;min-height:40px}
.gls-seg button.on{background:var(--g-primary);color:#fff}
html[data-theme="dark"] .gls-seg button.on{color:#0d1420}
.gls-rate{display:flex;align-items:center;gap:8px}
.gls-rate input[type=range]{width:130px;accent-color:var(--g-accent)}
.gls-rate output{font-variant-numeric:tabular-nums;color:var(--g-ink2);font-size:.85rem;min-width:34px}
.gls-search{flex:1 1 280px;min-width:220px}
.gls-search input{width:100%;min-height:42px;border:1px solid var(--g-line);border-radius:10px;padding:0 14px;font-size:.95rem;background:var(--g-bg);color:var(--g-ink)}
.gls-search input:focus{outline:2px solid var(--g-accent);outline-offset:1px}
/* 现场念 */
.gls-live{background:linear-gradient(135deg,rgba(18,58,99,.05),rgba(15,118,110,.06));border:1px solid var(--g-line);
  border-radius:16px;padding:16px 18px;margin-bottom:20px;box-shadow:var(--g-shadow)}
.gls-live h2{margin:0 0 4px;font-size:1.05rem;color:var(--g-primary)}
html[data-theme="dark"] .gls-live h2{color:var(--g-primary)}
.gls-live-tip{margin:0 0 12px;font-size:.82rem;color:var(--g-ink2)}
.gls-live textarea{width:100%;min-height:88px;resize:vertical;border:1px solid var(--g-line);border-radius:10px;
  padding:12px 14px;font-size:.95rem;line-height:1.6;background:var(--g-card);color:var(--g-ink);font-family:inherit}
.gls-live textarea:focus{outline:2px solid var(--g-accent);outline-offset:1px}
.gls-live-row{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:12px}
.gls-btn{display:inline-flex;align-items:center;gap:6px;min-height:42px;padding:0 16px;border:0;border-radius:10px;
  font-size:.9rem;font-weight:600;cursor:pointer;background:var(--g-primary);color:#fff;transition:transform .12s,box-shadow .12s}
html[data-theme="dark"] .gls-btn{color:#0d1420}
.gls-btn:hover{transform:translateY(-1px);box-shadow:var(--g-shadow-h)}
.gls-btn.ghost{background:transparent;color:var(--g-primary);border:1px solid var(--g-primary)}
html[data-theme="dark"] .gls-btn.ghost{color:var(--g-primary2);border-color:var(--g-primary2)}
.gls-chk{display:inline-flex;align-items:center;gap:7px;font-size:.86rem;color:var(--g-ink2);cursor:pointer;user-select:none}
.gls-chk input{width:18px;height:18px;accent-color:var(--g-accent);cursor:pointer}
.gls-msg{font-size:.82rem;color:var(--g-accent);min-height:1.1em}
.gls-msg.err{color:#c0392b}
/* 分区锚点 */
.gls-anchors{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin:0 0 22px}
.gls-anchors a{display:inline-flex;align-items:center;gap:5px;text-decoration:none;font-size:.85rem;font-weight:600;
  padding:8px 13px;min-height:40px;border-radius:999px;background:var(--g-card);border:1px solid var(--g-line);color:var(--g-ink2)}
.gls-anchors a:hover{border-color:var(--g-accent);color:var(--g-accent)}
html{scroll-behavior:smooth}
/* 分区 + 卡片网格 */
.gls-sec{margin-bottom:30px;scroll-margin-top:80px}
.gls-sec-h{display:flex;align-items:center;gap:10px;font-size:1.2rem;font-weight:800;margin:0 0 14px;color:var(--g-primary)}
html[data-theme="dark"] .gls-sec-h{color:var(--g-primary)}
.gls-sec-h .badge{font-size:.72rem;font-weight:600;color:var(--g-ink3);background:var(--g-card);border:1px solid var(--g-line);border-radius:999px;padding:3px 10px}
.gls-grid{display:grid;grid-template-columns:1fr;gap:14px}
@media(min-width:680px){.gls-grid{grid-template-columns:repeat(2,1fr)}}
@media(min-width:1024px){.gls-grid{grid-template-columns:repeat(3,1fr)}}
.gls-card{background:var(--g-card);border:1px solid var(--g-line);border-radius:14px;padding:16px 16px 14px;
  box-shadow:var(--g-shadow);transition:transform .15s,box-shadow .15s;display:flex;flex-direction:column}
.gls-card:hover{transform:translateY(-3px);box-shadow:var(--g-shadow-h)}
.gls-card.hl{animation:glsFlash 1.6s ease}
@keyframes glsFlash{0%{box-shadow:0 0 0 3px var(--g-accent)}100%{box-shadow:var(--g-shadow)}}
.gls-term{font-size:1.35rem;font-weight:800;color:var(--g-primary);line-height:1.25;word-break:break-word}
html[data-theme="dark"] .gls-term{color:var(--g-primary)}
.gls-full{font-size:.78rem;color:var(--g-ink3);margin-top:2px;word-break:break-word;min-height:1.1em}
.gls-zh{font-size:.95rem;color:var(--g-ink);line-height:1.6;margin:12px 0 10px}
.gls-eg{border-left:3px solid var(--g-accent);padding:2px 0 2px 11px;margin-top:auto}
.gls-eg-en{font-size:.88rem;color:var(--g-ink);line-height:1.55;font-style:italic}
.gls-eg-zh{font-size:.84rem;color:var(--g-ink2);line-height:1.55;margin-top:3px}
.gls-acts{display:flex;flex-wrap:wrap;gap:8px;margin-top:13px;padding-top:12px;border-top:1px dashed var(--g-line)}
.gls-mini{display:inline-flex;align-items:center;justify-content:center;gap:5px;min-height:40px;padding:0 12px;
  border:1px solid var(--g-line);border-radius:9px;background:var(--g-bg);color:var(--g-ink2);
  font-size:.82rem;cursor:pointer;transition:border-color .12s,color .12s}
.gls-mini:hover{border-color:var(--g-accent);color:var(--g-accent)}
.gls-empty{text-align:center;padding:46px 18px;color:var(--g-ink2)}
.gls-empty h3{margin:0 0 8px;color:var(--g-ink)}
.gls-empty a{display:inline-block;margin-top:12px;font-weight:600}
.gls-hidden{display:none!important}
.gls-novoice{display:none;background:#fff4f4;border:1px solid #f0c9c9;color:#9b2c2c;border-radius:10px;
  padding:10px 14px;font-size:.85rem;margin-bottom:14px}
html[data-theme="dark"] .gls-novoice{background:#3a2020;color:#ffb4b4;border-color:#6b3535}
@media(max-width:767px){
  .gls-wrap{padding:20px 12px 60px}
  .gls-toolbar{padding:14px 12px;gap:12px}
  .gls-field{width:100%}
  .gls-seg{width:100%}
  .gls-seg button{flex:1}
  .gls-rate{width:100%}
  .gls-rate input[type=range]{flex:1;width:auto}
  .gls-search{min-width:0}
  .gls-live textarea{min-height:110px}
  .gls-mini{flex:1 1 auto}
  .gls-sec-h{font-size:1.1rem}
}
</style>

<div class="gls">
<div class="gls-wrap">
  <header class="gls-head">
    <h1 class="gls-title">黑客松高频英文黑话词典</h1>
    <p class="gls-sub">48 小时里大家嘴里蹦的那些英文，一句话讲明白。点喇叭听发音（浏览器内置，不联网），现场听到新的就丢进「现场念」。词库会跟着一起长。</p>
  </header>

  <div id="glsNovoice" class="gls-novoice">系统没装英文语音包，换 Chrome/Edge 或手机自带浏览器试试。</div>

  <!-- 工具条：口音 / 语速 / 搜索 -->
  <div class="gls-toolbar">
    <div class="gls-field">
      <label>口音</label>
      <div class="gls-seg" id="glsAccent" role="group" aria-label="选择口音">
        <button type="button" data-accent="en-US" class="on">EN-US</button>
        <button type="button" data-accent="en-GB">EN-GB</button>
      </div>
    </div>
    <div class="gls-field">
      <label for="glsRate">语速 <span id="glsRateVal" style="font-weight:400">1.0</span></label>
      <div class="gls-rate">
        <input type="range" id="glsRate" min="0.8" max="1" step="0.05" value="1">
        <output for="glsRate">1.0×</output>
      </div>
    </div>
    <div class="gls-field gls-search">
      <label for="glsSearch">搜索（词 / 全拼 / 释义 / 例句，输入即筛）</label>
      <input type="search" id="glsSearch" placeholder="试试 RAG、blocker、demo…" autocomplete="off">
    </div>
  </div>

  <!-- 现场念 -->
  <section class="gls-live">
    <h2>🎙️ 现场念</h2>
    <p class="gls-live-tip">粘一整段英文、路演稿，或只敲一个刚听到的词——点朗读立刻发音，不必先入库。想留下它，勾选后登录状态下一键进词库。</p>
    <textarea id="glsLiveText" placeholder="例：We need to ship a working demo before the judging starts."></textarea>
    <div class="gls-live-row">
      <button type="button" class="gls-btn" id="glsLiveSpeak">🔊 念给我听</button>
      <label class="gls-chk"><input type="checkbox" id="glsLiveSave"> 顺便存进词库</label>
      <button type="button" class="gls-btn ghost gls-hidden" id="glsLiveAdd">💾 存入词库</button>
      <span class="gls-msg" id="glsLiveMsg"></span>
    </div>
  </section>

  <!-- 分区锚点 + 卡片区（PHP 服务端查库直接渲染） -->
  <?php echo glos_sections_html($items, $CATS); ?>

  <!-- 无结果 -->
  <div id="glsEmpty" class="gls-empty gls-hidden">
    <h3>词库里还没这条</h3>
    <p>用上面「现场念」先听，或勾「存进词库」补进去。</p>
    <a id="glsYoudao" href="#" target="_blank" rel="noopener">🔍 去有道词典查这个词 ↗</a>
  </div>
</div>
</div>

<script>
(function(){
'use strict';
/* 服务端渲染的词条数据（JSON_HEX_* 已转义，安全内嵌） */
var DATA = <?php echo glos_json($items); ?>;
var CATS = <?php echo glos_json($CATS); ?>;
var CAT_ORDER = ['output','action','ai','team','pitch','mood'];
var API = 'api.php';
var LOGIN = <?php echo $__user->hasLogin() ? 'true' : 'false'; ?>;

/* ---------- 偏好：口音 / 语速 ---------- */
function ls(k,v){try{if(v===undefined)return localStorage.getItem(k);localStorage.setItem(k,v);}catch(e){}return null;}
var accent = ls('gls_accent') || 'en-US';
if(accent!=='en-US'&&accent!=='en-GB') accent='en-US';
var rate = parseFloat(ls('gls_rate')||'1');
if(isNaN(rate)||rate<0.8||rate>1) rate=1;

/* ---------- TTS：只用浏览器内置 speechSynthesis ---------- */
var synth = window.speechSynthesis;
var voices = [];
function pickVoice(){
  if(!synth) return null;
  var vs = synth.getVoices()||[];
  if(!vs.length) return null;
  var exact = vs.filter(function(v){return v.lang===accent;});
  if(exact.length) return exact[0];
  var pref = vs.filter(function(v){return (v.lang||'').indexOf(accent)===0;});
  if(pref.length) return pref[0];
  var en = vs.filter(function(v){return (v.lang||'').toLowerCase().indexOf('en')===0;});
  return en.length?en[0]:null;
}
function checkVoice(){
  var box=document.getElementById('glsNovoice');
  if(!synth){box.style.display='block';return;}
  // 不在这里隐藏：voices 可能异步才到；只有在明确拿到 voice 时才隐藏
  if(pickVoice()) box.style.display='none';
}
function speak(text, r){
  text=(text||'').trim();
  if(!text) return;
  if(!synth){document.getElementById('glsNovoice').style.display='block';return;}
  var v=pickVoice();
  if(!v){document.getElementById('glsNovoice').style.display='block';return;}
  try{synth.cancel();}catch(e){}
  var u=new SpeechSynthesisUtterance(text);
  u.voice=v; u.lang=v.lang||accent; u.rate=r||rate; u.pitch=1;
  synth.speak(u);
}
if(synth){
  try{synth.getVoices();}catch(e){}
  if(typeof synth.onvoiceschanged!=='undefined'){
    synth.onvoiceschanged=function(){voices=synth.getVoices()||[];checkVoice();};
  }
  setTimeout(checkVoice,300);
  setTimeout(checkVoice,1200);
}

/* ---------- 卡片构建 ---------- */
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){
  return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
function cardHTML(it){
  var catMeta=CATS[it.category]||['其它','🏷️'];
  var full=it.full_form?esc(it.full_form):'';
  return '<article class="gls-card" data-id="'+esc(it.id)+'" data-cat="'+esc(it.category)+'">'
    +'<div class="gls-term">'+esc(it.term)+'</div>'
    +'<div class="gls-full">'+full+'</div>'
    +'<div class="gls-zh">'+esc(it.zh)+'</div>'
    +'<div class="gls-eg"><div class="gls-eg-en">“'+esc(it.example_en)+'”</div>'
    +'<div class="gls-eg-zh">'+esc(it.example_zh)+'</div></div>'
    +'<div class="gls-acts">'
    +'<button type="button" class="gls-mini" data-act="word" data-t="'+esc(it.term)+'">🔊 读单词</button>'
    +'<button type="button" class="gls-mini" data-act="sent" data-t="'+esc(it.example_en)+'">🔊 读例句</button>'
    +'<button type="button" class="gls-mini" data-act="copy">📋 复制</button>'
    +'</div></article>';
}
function render(all){
  var wrap=document.getElementById('glsSections');
  var anchors=document.getElementById('glsAnchors');
  anchors.innerHTML=''; wrap.innerHTML='';
  CAT_ORDER.forEach(function(cat){
    var list=all.filter(function(x){return x.category===cat;});
    if(!list.length) return;
    var meta=CATS[cat]||[cat,'🏷️'];
    // 锚点
    var a=document.createElement('a'); a.href='#sec-'+cat;
    a.textContent=meta[1]+' '+meta[0]; anchors.appendChild(a);
    // 分区
    var sec=document.createElement('section');
    sec.className='gls-sec'; sec.id='sec-'+cat;
    sec.innerHTML='<h2 class="gls-sec-h">'+meta[1]+' '+meta[0]
      +'<span class="badge">'+list.length+' 条</span></h2>'
      +'<div class="gls-grid">'+list.map(cardHTML).join('')+'</div>';
    wrap.appendChild(sec);
  });
}

/* ---------- 即时搜索（前端过滤）---------- */
var searchEl=document.getElementById('glsSearch');
function filter(){
  var q=searchEl.value.trim().toLowerCase();
  var visible=0;
  DATA.forEach(function(it){
    var nodes=document.querySelectorAll('.gls-card[data-id="'+it.id+'"]');
    var hit=!q||[it.term,it.full_form,it.zh,it.example_en,it.example_zh].some(function(f){
      return String(f||'').toLowerCase().indexOf(q)>=0;});
    nodes.forEach(function(n){ n.classList.toggle('gls-hidden',!hit); });
    if(hit) visible++;
  });
  // 隐藏没有可见卡片的分分区
  document.querySelectorAll('.gls-sec').forEach(function(sec){
    var any=sec.querySelector('.gls-card:not(.gls-hidden)');
    sec.classList.toggle('gls-hidden',!any);
  });
  document.querySelectorAll('.gls-anchors a').forEach(function(a){
    a.classList.toggle('gls-hidden',!document.querySelector(a.getAttribute('href')+':not(.gls-hidden)'));
  });
  var empty=document.getElementById('glsEmpty');
  empty.classList.toggle('gls-hidden',visible>0||!q);
  if(visible===0&&q){
    document.getElementById('glsYoudao').href='https://dict.youdao.com/result?word='+encodeURIComponent(searchEl.value.trim())+'&lang=en';
  }
}
searchEl.addEventListener('input',filter);

/* ---------- 卡片按钮事件（委托）---------- */
document.getElementById('glsSections').addEventListener('click',function(e){
  var btn=e.target.closest('.gls-mini'); if(!btn) return;
  var act=btn.getAttribute('data-act');
  var card=btn.closest('.gls-card');
  var item=DATA.filter(function(x){return String(x.id)===card.getAttribute('data-id');})[0];
  if(!item) return;
  if(act==='word') speak(item.term,0.85);
  else if(act==='sent') speak(item.example_en,rate);
  else if(act==='copy'){
    var text=item.term+' — '+item.zh;
    var done=function(){var o=btn.textContent;btn.textContent='✓ 已复制';setTimeout(function(){btn.textContent=o;},1400);};
    if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(text).then(done,function(){fallbackCopy(text,done);});}
    else fallbackCopy(text,done);
  }
});
function fallbackCopy(text,done){
  var ta=document.createElement('textarea');ta.value=text;ta.style.position='fixed';ta.style.opacity='0';
  document.body.appendChild(ta);ta.select();
  try{document.execCommand('copy');done();}catch(e){}finally{document.body.removeChild(ta);}
}

/* ---------- 口音 / 语速控件 ---------- */
document.querySelectorAll('#glsAccent button').forEach(function(b){
  if(b.getAttribute('data-accent')===accent){
    document.querySelectorAll('#glsAccent button').forEach(function(x){x.classList.remove('on');});
    b.classList.add('on');
  }
  b.addEventListener('click',function(){
    accent=b.getAttribute('data-accent'); ls('gls_accent',accent);
    document.querySelectorAll('#glsAccent button').forEach(function(x){x.classList.toggle('on',x===b);});
    // 口音切换后重新取声音（voices 列表可能按语言分组）
    checkVoice();
  });
});
var rateEl=document.getElementById('glsRate');
rateEl.value=String(rate);
document.getElementById('glsRateVal').textContent=rate.toFixed(2).replace(/0$/,'');
rateEl.addEventListener('input',function(){
  rate=parseFloat(rateEl.value); ls('gls_rate',String(rate));
  document.getElementById('glsRateVal').textContent=rate.toFixed(2).replace(/0$/,'');
  document.querySelector('.gls-rate output').textContent=rate.toFixed(2).replace(/0$/,'')+'×';
});

/* ---------- 现场念 ---------- */
var liveText=document.getElementById('glsLiveText');
var liveMsg=document.getElementById('glsLiveMsg');
var saveChk=document.getElementById('glsLiveSave');
var addBtn=document.getElementById('glsLiveAdd');
function setMsg(t,err){liveMsg.textContent=t;liveMsg.className='gls-msg'+(err?' err':'');}
function toggleAdd(){addBtn.classList.toggle('gls-hidden',!saveChk.checked);if(!saveChk.checked)setMsg('');}
saveChk.addEventListener('change',toggleAdd);
document.getElementById('glsLiveSpeak').addEventListener('click',function(){
  var t=liveText.value.trim();
  if(!t){setMsg('先写点要念的内容',true);return;}
  speak(t,rate);
});

/* ---------- 存入词库：POST api.php?action=add（复用登录态）---------- */
addBtn.addEventListener('click',function(){
  var raw=liveText.value.trim();
  if(!raw){setMsg('先写点内容再存',true);return;}
  if(!LOGIN){setMsg('请先登录博客，再存进词库',true);return;}
  // 现场念的整段文本：取第一句当 term，其余作例句；给一份能自洽的默认释义
  var term=raw.split(/[\n。.!?]/)[0].trim().slice(0,64)||raw.slice(0,64);
  var payload={
    term:term,
    full_form:'',
    category:'action',
    zh:'现场收录：'+raw.slice(0,60),
    example_en:raw,
    example_zh:'（现场念收录，待补充中文翻译）'
  };
  addBtn.disabled=true; setMsg('存入中…');
  fetch(API+'?action=add',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'term='+encodeURIComponent(payload.term)+'&full_form='+encodeURIComponent(payload.full_form)
      +'&category='+encodeURIComponent(payload.category)+'&zh='+encodeURIComponent(payload.zh)
      +'&example_en='+encodeURIComponent(payload.example_en)+'&example_zh='+encodeURIComponent(payload.example_zh)
  }).then(function(r){return r.json().then(function(j){return {status:r.status,j:j};});})
    .then(function(res){
      if(!res.j.ok){setMsg(res.j.message||'保存失败',true);return;}
      var it=res.j.item;
      // 去重后插入对应分区（更新场景：先移除旧卡）
      DATA=DATA.filter(function(x){return String(x.id)!==String(it.id);});
      DATA.push(it);
      render(DATA); filter();
      // 高亮新卡片
      var node=document.querySelector('.gls-card[data-id="'+it.id+'"]');
      if(node){node.classList.add('hl');node.scrollIntoView({behavior:'smooth',block:'center'});}
      setMsg(res.j.action==='updated'?'已更新词条':'已存入词库');
      // 收起存入按钮，但保留成功提示（不调用 toggleAdd，它会清空消息）
      saveChk.checked=false;
      addBtn.classList.add('gls-hidden');
    })
    .catch(function(){setMsg('网络异常，稍后再试',true);})
    .then(function(){addBtn.disabled=false;});
});

/* ---------- 初始化 ----------
   首屏卡片由 PHP 服务端直接渲染在 #glsSections 里，这里只做搜索态初始化，
   不重复 render —— 保证「服务端出力」，无 JS 时也能看到全部词条。 */
filter();
})();
</script>
<?php

/* ============================================================
   4. 底部：复用主题 footer（关闭 main/wrap/body/html）
   ============================================================ */
$fnFooter = \Closure::bind(function ($path) {
    include $path;
}, $GLOBALS['__glos_this'], $GLOBALS['__glos_this']);
$fnFooter($__themeDir . '/footer.php');
