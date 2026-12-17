<?php
include(__DIR__ . '/init.inc.php');

// 給 AI agent 與程式讀的說明：讀檔原樣輸出，不經 controller、不快取（Apache 上檔案存在時直接送出，charset 由 .htaccess 指定）
$machine_docs = ['/skill.md' => 'skill.md', '/knowledge.md' => 'knowledge.md', '/llms.txt' => 'llms.txt'];
$machine_path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (isset($machine_docs[$machine_path])) {
    header('Content-Type: text/markdown; charset=utf-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/' . $machine_docs[$machine_path]);
    exit;
}

// Anubis 的 OG 抓取（UA Anubis-OGTag-Fetcher/）：在路由前只回精簡的 og meta，不渲染整頁、最多打一次 lyapi
OgHelper::handle();

MiniEngine::dispatch(function($uri){
    if ($uri == '/robots.txt') {
        return ['index', 'robots'];
    }
    // default
    return null;
});
