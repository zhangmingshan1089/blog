<?php
/**
 * glossary/config.php
 * 只做两件事：
 *   1) include 博客根目录现有的 config.inc.php，复用现有数据库连接（PDO/MySQLi）与表前缀；
 *   2) 暴露 pdo() 函数：从 Typecho 现有适配器里取出那条已建立的 PDO 连接。
 *
 * 绝不新建数据库账号、绝不写死密码。SQLite / MySQL / PostgreSQL 由现有配置自适应：
 * 只要 config.inc.php 用的是 Pdo_* 适配器，pdo() 就返回同一条连接；
 * 若站点用的是非 PDO 的 Mysqli 适配器，会给出明确提示（不伪造第二条连接）。
 */
declare(strict_types=1);

/* ---- 1. 复用现有配置（幂等：已加载则不重复） ---- */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    $__glossary_cfg = dirname(__DIR__) . '/config.inc.php';   // 博客根目录
    if (!is_file($__glossary_cfg)) {
        http_response_code(500);
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "glossary: 找不到博客根目录的 config.inc.php\n");
        } else {
            echo 'glossary: 找不到博客根目录的 config.inc.php';
        }
        exit;
    }
    require_once $__glossary_cfg;
    unset($__glossary_cfg);
}

/*
 * 站点根 URL 必须固定为配置里存的 siteUrl，而不是 Typecho 按 SCRIPT_NAME 推断的值。
 * 否则从 /glossary/ 子目录访问时，Typecho 会把 rootUrl 算成 ".../glossary"，
 * 导致登录 cookie 前缀错位（已登录也被判未登录）。这里从 options 表读出真实 siteUrl 固定住。
 */
if (!defined('__TYPECHO_ROOT_URL__')) {
    try {
        $__db = \Typecho\Db::get();
        $__row = $__db->fetchRow($__db->select('value')->from('table.options')
            ->where('name = ?', 'siteUrl')->limit(1));
        if ($__row && !empty($__row['value'])) {
            define('__TYPECHO_ROOT_URL__', rtrim((string)$__row['value'], '/'));
        }
    } catch (\Throwable $e) {
        // 读不到就交给 Typecho 自行推断（首页入口不受影响）
    }
    unset($__db, $__row);
}

/**
 * 复用 Typecho 已建立的那条 PDO 连接。
 * SQLite / MySQL / PostgreSQL 通用（前提是现有配置为 Pdo_* 适配器）。
 *
 * @return \PDO
 */
function pdo(): \PDO
{
    static $handle = null;
    if ($handle instanceof \PDO) {
        return $handle;
    }

    if (!class_exists('\Typecho\Db')) {
        throw new \RuntimeException('glossary: Typecho\\Db 不可用，请检查 config.inc.php');
    }

    $db = \Typecho\Db::get();
    if (!$db) {
        throw new \RuntimeException('glossary: 无法取得现有数据库连接');
    }

    // 触发一次极轻量查询，确保适配器已真正建立 PDO 连接（连接是惰性的）
    try {
        $db->fetchRow($db->select('name')->from('table.options')->limit(1));
    } catch (\Throwable $e) {
        // 表结构差异不影响拿连接，忽略
    }

    $adapter = $db->getAdapter();
    $ref = new \ReflectionObject($adapter);
    foreach (['object', '_link', 'link'] as $prop) {
        if ($ref->hasProperty($prop)) {
            $p = $ref->getProperty($prop);
            $p->setAccessible(true);
            if (method_exists($p, 'isInitialized') && !$p->isInitialized($adapter)) {
                continue;
            }
            $value = $p->getValue($adapter);
            if ($value instanceof \PDO) {
                $handle = $value;
                return $handle;
            }
        }
    }

    throw new \RuntimeException(
        'glossary: 现有数据库适配器（' . $db->getAdapterName() . '）未暴露 PDO 连接。' .
        '本模块需要 Pdo_SQLite / Pdo_Mysql / Pdo_Pgsql 适配器；请在博客 config.inc.php 中改用 Pdo_* 适配器。'
    );
}
