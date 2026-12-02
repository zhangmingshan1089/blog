<?php
/**
 * glossary/api.php —— JSON 接口
 *   action=list          全部词条（按 category, sort, id）
 *   action=search&q=xx   服务端模糊匹配 term/full_form/zh/example_en（前端即时过滤的兜底）
 *   action=add           新增或按 term 更新词条；必须复用博客现有登录态，未登录 401
 *
 * 复用现有 PDO 连接（见 config.php），PDO 预处理，禁止拼接 SQL。
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

/** 统一 JSON 输出 */
function gj(array $data, int $code = 200): void
{
    http_response_code($code);
    // Init::alloc() 注册的响应回调会在 exit 时按 Typecho 自己的 status 重发头，
    // 这里把状态码同步进去，避免 401/422 被覆盖成 200。
    if (class_exists('\Typecho\Response')) {
        try { \Typecho\Response::getInstance()->setStatus($code); } catch (\Throwable $e) {}
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 允许的字段白名单（渲染/写库都按这个来，杜绝任意列写入） */
function allowed_category(string $c): bool
{
    return in_array($c, ['output', 'action', 'ai', 'team', 'pitch', 'mood'], true);
}

$action = strtolower(trim((string)($_REQUEST['action'] ?? 'list')));

try {
    $pdo = pdo();

    if ($action === 'list' || $action === 'search') {
        // 用 CASE 兼容 SQLite / MySQL / PgSQL（不用 MySQL 专有的 FIELD()）
        $orderSql = 'CASE category '
            . "WHEN 'output' THEN 1 WHEN 'action' THEN 2 WHEN 'ai' THEN 3 "
            . "WHEN 'team' THEN 4 WHEN 'pitch' THEN 5 WHEN 'mood' THEN 6 ELSE 9 END";
        $sql = 'SELECT id, term, full_form, category, zh, example_en, example_zh, sort '
             . 'FROM hackathon_glossary';
        $params = [];
        if ($action === 'search') {
            $q = trim((string)($_GET['q'] ?? ''));
            if ($q !== '') {
                $like = '%' . $q . '%';
                $sql .= ' WHERE term LIKE :q1 OR full_form LIKE :q2 OR zh LIKE :q3 OR example_en LIKE :q4';
                $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like];
            }
        }
        $sql .= ' ORDER BY ' . $orderSql . ', sort ASC, id ASC';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        gj(['ok' => true, 'action' => $action, 'count' => count($rows), 'items' => $rows]);
    }

    if ($action === 'add') {
        // ---- 鉴权：复用 Typecho 现有登录态 ----
        $logged = false;
        try {
            if (class_exists('\Typecho\Widget')) {
                if (!defined('__TYPECHO_ROOT_DIR__')) {
                    // config.php 已加载 config.inc.php，此处必然有定义
                }
                // 初始化组件（Options / Cookie），让 Widget_User 能读到登录 cookie
                if (!defined('__GLOS_INIT__')) {
                    define('__GLOS_INIT__', 1);
                    \Widget\Init::alloc();
                }
                $user = \Typecho\Widget::widget('Widget_User');
                $logged = (bool)$user->hasLogin();
            }
        } catch (\Throwable $e) {
            $logged = false;
        }
        if (!$logged) {
            gj(['ok' => false, 'error' => 'unauthorized', 'message' => '请先登录博客后再添加词条'], 401);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            gj(['ok' => false, 'error' => 'method', 'message' => '请使用 POST'], 405);
        }

        // ---- 取字段 + 校验 ----
        $term      = trim((string)($_POST['term'] ?? ''));
        $fullForm  = trim((string)($_POST['full_form'] ?? ''));
        $category  = trim((string)($_POST['category'] ?? 'output'));
        $zh        = trim((string)($_POST['zh'] ?? ''));
        $exampleEn = trim((string)($_POST['example_en'] ?? ''));
        $exampleZh = trim((string)($_POST['example_zh'] ?? ''));

        if ($term === '' || mb_strlen($term, 'UTF-8') > 64) {
            gj(['ok' => false, 'error' => 'term', 'message' => '词条不能为空且不超过 64 字'], 422);
        }
        if (!allowed_category($category)) {
            $category = 'output'; // 未知分类归到产出，避免越界
        }
        if ($zh === '' || $exampleEn === '') {
            gj(['ok' => false, 'error' => 'fields', 'message' => '中文释义与英文例句必填'], 422);
        }
        // 截断到列宽，避免超长报错
        $fullForm  = mb_substr($fullForm, 0, 128, 'UTF-8');
        $category  = mb_substr($category, 0, 32, 'UTF-8');

        // ---- 预处理写入：存在则按 term 更新（不使用 ON CONFLICT，兼容旧 SQLite）----
        $exists = $pdo->prepare('SELECT id FROM hackathon_glossary WHERE term = ? LIMIT 1');
        $exists->execute([$term]);
        $oldId = $exists->fetchColumn();

        if ($oldId) {
            $up = $pdo->prepare(
                'UPDATE hackathon_glossary SET full_form=?, category=?, zh=?, example_en=?, example_zh=? WHERE term=?'
            );
            $up->execute([$fullForm, $category, $zh, $exampleEn, $exampleZh, $term]);
            $id = (int)$oldId;
            $actionDone = 'updated';
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO hackathon_glossary (term, full_form, category, zh, example_en, example_zh, sort) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$term, $fullForm, $category, $zh, $exampleEn, $exampleZh, 999]);
            $id = (int)$pdo->lastInsertId();
            $actionDone = 'added';
        }

        // 回读整行给前端插卡片
        $rowSt = $pdo->prepare(
            'SELECT id, term, full_form, category, zh, example_en, example_zh, sort FROM hackathon_glossary WHERE id=?'
        );
        $rowSt->execute([$id]);
        $item = $rowSt->fetch(PDO::FETCH_ASSOC);

        gj(['ok' => true, 'action' => $actionDone, 'item' => $item]);
    }

    gj(['ok' => false, 'error' => 'unknown_action', 'message' => '未知操作'], 400);

} catch (\Throwable $e) {
    gj(['ok' => false, 'error' => 'server', 'message' => '服务异常：' . $e->getMessage()], 500);
}
