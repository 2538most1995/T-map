<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/auth.php';
requireAdminJson();

$uploadDir = dirname(__DIR__) . '/uploads/places/';

function respond(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function compressImage(string $source, string $dest, string $mime, int $maxW = 1200, int $q = 80): bool {
    $info = @getimagesize($source);
    if (!$info) return copy($source, $dest);
    [$w, $h] = $info;
    $src = match($mime) {
        'image/jpeg' => @imagecreatefromjpeg($source),
        'image/png'  => @imagecreatefrompng($source),
        'image/webp' => @imagecreatefromwebp($source),
        'image/gif'  => @imagecreatefromgif($source),
        default      => false,
    };
    if (!$src) return copy($source, $dest);
    $nw = $w > $maxW ? $maxW : $w;
    $nh = $w > $maxW ? (int)round($h * ($maxW / $w)) : $h;
    $dst = imagecreatetruecolor($nw, $nh);
    if (in_array($mime, ['image/png','image/webp'])) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = match($mime) {
        'image/png'  => imagepng($dst, $dest, 8),
        'image/webp' => imagewebp($dst, $dest, $q),
        default      => imagejpeg($dst, $dest, $q),
    };
    imagedestroy($src);
    imagedestroy($dst);
    return $ok;
}

function mimeToExt(string $mime): string {
    return match($mime) {
        'image/jpeg' => 'jpg', 'image/png' => 'png',
        'image/webp' => 'webp', 'image/gif' => 'gif',
        default => 'jpg',
    };
}

function generateFilename(string $ext): string {
    return 'place_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
}

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

$allowedMimes = ['image/jpeg','image/png','image/webp','image/gif'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// --- File Upload ---
if ($action === 'upload') {
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        respond(['ok' => false, 'message' => 'ไม่พบไฟล์รูปภาพ'], 400);
    }
    $file = $_FILES['image'];
    if ($file['size'] > 5 * 1024 * 1024) {
        respond(['ok' => false, 'message' => 'ไฟล์ต้องไม่เกิน 5MB'], 422);
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, $allowedMimes)) {
        respond(['ok' => false, 'message' => 'รองรับเฉพาะ JPG, PNG, WebP, GIF'], 422);
    }
    $filename = generateFilename(mimeToExt($mime));
    $filepath = $uploadDir . $filename;
    if (!compressImage($file['tmp_name'], $filepath, $mime)) {
        respond(['ok' => false, 'message' => 'บันทึกรูปภาพไม่สำเร็จ'], 500);
    }
    respond(['ok' => true, 'message' => 'อัปโหลดสำเร็จ', 'url' => 'uploads/places/' . $filename]);
}

// --- JSON body actions ---
$payload = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($payload)) $payload = [];
$action = $payload['action'] ?? $action;

// --- Fetch from URL ---
if ($action === 'fetch_url') {
    $url = trim((string)($payload['url'] ?? ''));
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        respond(['ok' => false, 'message' => 'URL ไม่ถูกต้อง'], 422);
    }
    $data = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $data = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode >= 400) {
            $data = false;
        }
    } else {
        $ctx = stream_context_create([
            'http' => ['timeout' => 15, 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36', 'follow_location' => 1],
            'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $data = @file_get_contents($url, false, $ctx);
    }

    if ($data === false || strlen($data) < 100) {
        respond(['ok' => false, 'message' => 'ดาวน์โหลดรูปภาพไม่สำเร็จ'], 422);
    }
    $tmp = tempnam(sys_get_temp_dir(), 'tmap_');
    file_put_contents($tmp, $data);
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmp);
    finfo_close($finfo);
    if (!in_array($mime, $allowedMimes)) {
        unlink($tmp);
        respond(['ok' => false, 'message' => 'ไฟล์ที่ดาวน์โหลดไม่ใช่รูปภาพที่รองรับ'], 422);
    }
    $filename = generateFilename(mimeToExt($mime));
    $filepath = $uploadDir . $filename;
    $ok = compressImage($tmp, $filepath, $mime);
    unlink($tmp);
    if (!$ok) respond(['ok' => false, 'message' => 'บันทึกรูปภาพไม่สำเร็จ'], 500);
    respond(['ok' => true, 'message' => 'ดาวน์โหลดสำเร็จ', 'url' => 'uploads/places/' . $filename]);
}

// --- Search Wikimedia Commons ---
if ($action === 'search') {
    $query = trim((string)($payload['query'] ?? ''));
    if ($query === '') respond(['ok' => false, 'message' => 'กรุณาระบุคำค้นหา'], 422);

    $apiUrl = 'https://commons.wikimedia.org/w/api.php?' . http_build_query([
        'action' => 'query', 'generator' => 'search',
        'gsrsearch' => $query, 'gsrlimit' => '12', 'gsrnamespace' => '6',
        'prop' => 'imageinfo', 'iiprop' => 'url', 'iiurlwidth' => '320',
        'format' => 'json',
    ]);
    $ctx = stream_context_create(['http' => ['timeout' => 10, 'user_agent' => 'T-Map Sena (educational)']]);
    $resp = @file_get_contents($apiUrl, false, $ctx);
    if ($resp === false) respond(['ok' => false, 'message' => 'ค้นหาไม่สำเร็จ'], 500);

    $json = json_decode($resp, true);
    $pages = $json['query']['pages'] ?? [];
    $images = [];
    foreach ($pages as $page) {
        $ii = $page['imageinfo'][0] ?? null;
        if (!$ii) continue;
        $images[] = [
            'title' => str_replace('File:', '', $page['title'] ?? ''),
            'thumb' => $ii['thumburl'] ?? $ii['url'] ?? '',
            'url'   => $ii['url'] ?? '',
        ];
    }
    respond(['ok' => true, 'images' => $images]);
}

respond(['ok' => false, 'message' => 'Action ไม่ถูกต้อง'], 400);
