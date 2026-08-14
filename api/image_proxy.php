<?php
/**
 * Image Proxy — Serves external images through local server to bypass CORS/SameSite restrictions.
 * Usage: api/image_proxy.php?url=https://...
 */
declare(strict_types=1);

$url = trim($_GET['url'] ?? '');

if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    exit('Bad URL');
}

// Cache directory
$cacheDir = dirname(__DIR__) . '/cache/images/';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0775, true);
}

// Cache key based on URL hash
$cacheKey = md5($url);
$cacheMeta = $cacheDir . $cacheKey . '.meta';
$cacheFile = $cacheDir . $cacheKey . '.bin';

// Serve from cache if fresh (24 hours)
if (file_exists($cacheFile) && file_exists($cacheMeta) && (time() - filemtime($cacheFile)) < 86400) {
    $meta = json_decode(file_get_contents($cacheMeta), true);
    header('Content-Type: ' . ($meta['mime'] ?? 'image/jpeg'));
    header('Cache-Control: public, max-age=86400');
    header('X-Cache: HIT');
    readfile($cacheFile);
    exit;
}

// Download via cURL
if (!function_exists('curl_init')) {
    http_response_code(500);
    exit('cURL not available');
}

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$data = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
curl_close($ch);

if ($httpCode >= 400 || $data === false || strlen($data) < 100) {
    http_response_code(502);
    exit('Failed to fetch image');
}

// Validate it's actually an image
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$tmpFile = tempnam(sys_get_temp_dir(), 'proxy_');
file_put_contents($tmpFile, $data);
$mime = finfo_file($finfo, $tmpFile);
finfo_close($finfo);
unlink($tmpFile);

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml'];
if (!in_array($mime, $allowedMimes)) {
    http_response_code(415);
    exit('Not a supported image type');
}

// Save to cache
file_put_contents($cacheFile, $data, LOCK_EX);
file_put_contents($cacheMeta, json_encode(['mime' => $mime, 'url' => $url]), LOCK_EX);

// Serve
header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=86400');
header('X-Cache: MISS');
echo $data;
