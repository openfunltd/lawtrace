<?php
/**
 * Anubis 的 OG passthrough：沒通過驗證的訪客（多半是爬蟲）來時，Anubis 會用 UA「Anubis-OGTag-Fetcher/1.0」
 * 先抓一次頁面只為了取 <meta og:*>。完整渲染一頁要打 lyapi 兩三次，一天四萬多次裡九成是這種請求。
 * 這裡在路由之前攔下來，只回一頁精簡 HTML（title、description、og:*，body 留空），
 * 內容頁只打一次 lyapi 取標題所需的最少資料，搜尋、AJAX 這類不給 OG 的直接 404。做法同 data.openfun.tw。
 */
class OgHelper
{
    const UA_PREFIX = 'Anubis-OGTag-Fetcher/';

    public static function isOgFetcher()
    {
        return strpos($_SERVER['HTTP_USER_AGENT'] ?? '', self::UA_PREFIX) === 0;
    }

    /** 攔到就直接輸出並結束；不是 OG 抓取就什麼都不做 */
    public static function handle()
    {
        if (!self::isOgFetcher()) {
            return;
        }
        $path = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $path = rtrim($path, '/') ?: '/';
        $site = getenv('APP_NAME') ?: 'Lawtrace 立法足跡';
        $home_desc = '幫助你了解立法院在審查哪些法案，通過了哪些法案，讓立法過程更透明。';

        try {
            if ($path === '/') {
                self::output($site, $home_desc, $site);
            }
            if ($path === '/about') {
                self::output('關於我們', $home_desc, $site);
            }
            // 法律頁：只打一次 /law/{id} 取名稱；讀不到就用編號當標題
            if (preg_match('#^/law/(show|history|diff|sub_laws)/(\d+)$#', $path, $m)) {
                $suffix = ['show' => '瀏覽法律', 'history' => '經歷過程', 'diff' => '異動條文', 'sub_laws' => '子法列表'][$m[1]];
                [$name, $desc] = self::lawName($m[2]);
                self::output("{$name} - {$suffix}", $desc, $site);
            }
            if (preg_match('#^/law/single/(\d+):#', $path, $m)) {
                [$name, $desc] = self::lawName($m[1]);
                self::output("{$name} - 法律內容", $desc, $site);
            }
            if ($path === '/law/compare') {
                $source = (string)($_GET['source'] ?? '');
                $parts = explode(':', $source);
                $law_id = null;
                if (in_array($parts[0] ?? '', ['meet', 'join-policy']) and ctype_digit($parts[2] ?? '')) {
                    $law_id = $parts[2];
                } elseif (in_array($parts[0] ?? '', ['version', 'custom']) and ctype_digit($parts[1] ?? '')) {
                    $law_id = $parts[1];
                } elseif (($parts[0] ?? '') === 'bill' and ctype_digit($parts[1] ?? '')) {
                    // 議案：一次 /bill/{no} 就有案由與法律名稱
                    $res = LYAPI::apiQuery("/bill/{$parts[1]}", "OG：議案 {$parts[1]}", 86400);
                    $bill = $res->data ?? null;
                    if (!empty($bill->議案編號)) {
                        $law = ((array)($bill->{'法律編號:str'} ?? []))[0] ?? '';
                        $title = ($law !== '' ? "{$law} | " : '') . ($bill->{'提案單位/提案委員'} ?? '議案');
                        self::output($title, mb_substr((string)($bill->案由 ?? ''), 0, 200), $site);
                    }
                    self::notFound();
                }
                if (!$law_id) {
                    self::notFound();
                }
                [$name, $desc] = self::lawName($law_id);
                self::output("{$name} - 對照表", $desc, $site);
            }
        } catch (Exception $e) {
            // lyapi 讀不到就不重試、不 fallback，直接當找不到
        }
        // 搜尋結果、院會議程、AJAX、其他：不提供 OG
        self::notFound();
    }

    /** @return [名稱, 說明] */
    protected static function lawName($law_id)
    {
        $res = LYAPI::apiQuery("/law/{$law_id}", "OG：法律 {$law_id}", 86400);
        $law = $res->data ?? null;
        if (empty($law->名稱)) {
            return ["法律 {$law_id}", ''];
        }
        $desc = $law->名稱 . '的歷史版本、條文差異與相關議案。';
        return [$law->名稱, $desc];
    }

    protected static function output($title, $description, $site)
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $url = (($_SERVER['HTTPS'] ?? '') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/');
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=86400');
        header('X-OG-Mode: 1');
        echo '<!DOCTYPE html><html lang="zh-Hant-TW"><head><meta charset="UTF-8">'
            . '<title>' . $e($title) . '</title>'
            . '<meta name="description" content="' . $e($description) . '">'
            . '<meta name="og:type" content="website">'
            . '<meta name="og:title" content="' . $e($title) . '">'
            . '<meta name="og:description" content="' . $e($description) . '">'
            . '<meta name="og:url" content="' . $e($url) . '">'
            . '<meta name="og:site_name" content="' . $e($site) . '">'
            . '<meta name="og:image" content="/static/images/og_lawtrace.png">'
            . '</head><body></body></html>';
        exit;
    }

    protected static function notFound()
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=86400');
        header('X-OG-Mode: 1');
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>404</title></head><body></body></html>';
        exit;
    }
}
