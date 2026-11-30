<?php
include(__DIR__ . '/init.inc.php');

// Anubis 的 OG 抓取（UA Anubis-OGTag-Fetcher/）：在路由前只回精簡的 og meta，不渲染整頁、最多打一次 lyapi
OgHelper::handle();

MiniEngine::dispatch(function($uri){
    if ($uri == '/robots.txt') {
        return ['index', 'robots'];
    }
    // default
    return null;
});
