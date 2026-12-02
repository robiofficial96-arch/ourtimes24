<?php
/**
 * OURTIMES24 - REAL-TIME ARTICLE SYNC API
 * Automatically persists new articles from admin panel into news_data.json and news_data.js
 */

header('Content-Type: application/json; charset=UTF-8');
function fail($code, $message) {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'POST only');
}

// The password lives one level above the web root, outside git and not downloadable
$keyFile = dirname(__DIR__) . '/ourtimes_publish_key.txt';
$secret = is_readable($keyFile) ? trim(file_get_contents($keyFile)) : '';
if (strlen($secret) < 12) {
    fail(503, 'সার্ভারে প্রকাশের পাসওয়ার্ড সেট করা নেই (কমপক্ষে ১২ অক্ষর)।');
}
$given = isset($_SERVER['HTTP_X_PUBLISH_KEY']) ? rawurldecode($_SERVER['HTTP_X_PUBLISH_KEY']) : '';
if (!hash_equals($secret, $given)) {
    sleep(2);
    fail(401, 'ভুল পাসওয়ার্ড।');
}

$input = file_get_contents('php://input');
if (!$input) {
    echo json_encode(['status' => 'error', 'message' => 'No payload']);
    exit;
}

$newsItem = json_decode($input, true);
if (!$newsItem || empty($newsItem['id']) || empty($newsItem['title'])) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid article data']);
    exit;
}

$jsonFile = __DIR__ . '/news_data.json';
$allNews = [];
if (file_exists($jsonFile)) {
    $existing = json_decode(file_get_contents($jsonFile), true);
    if (!is_array($existing)) {
        fail(500, 'news_data.json পড়া যায়নি।');
    }
    $allNews = $existing;
}

$foundIdx = -1;
foreach ($allNews as $i => $n) {
    if (isset($n['id']) && (string)$n['id'] === (string)$newsItem['id']) {
        $foundIdx = $i;
        break;
    }
}

if ($foundIdx >= 0) {
    $allNews[$foundIdx] = array_merge($allNews[$foundIdx], $newsItem);
} else {
    array_unshift($allNews, $newsItem);
}

if (file_put_contents($jsonFile, json_encode($allNews, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
    fail(500, 'news_data.json লেখা যায়নি।');
}

$jsFile = __DIR__ . '/news_data.js';
$jsContent = "window.RAW_NEWS_DATA = " . json_encode($allNews, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . ";\n";
if (file_put_contents($jsFile, $jsContent, LOCK_EX) === false) {
    fail(500, 'news_data.js লেখা যায়নি।');
}

echo json_encode(['status' => 'success', 'id' => $newsItem['id'], 'total' => count($allNews)]);
exit;