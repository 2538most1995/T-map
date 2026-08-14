<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$dataFile = dirname(__DIR__) . '/data/places.json';

function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readData(string $file): array
{
    if (dbAvailable()) {
        try {
            return dbReadData();
        } catch (Throwable) {
        }
    }

    if (!file_exists($file)) {
        return [
            'mapTitle' => 'เส้นทางสายประวัติศาสตร์ และวัฒนธรรม อำเภอเสนา',
            'center' => ['lat' => 14.3119708, 'lng' => 100.3658437, 'zoom' => 12],
            'places' => [],
        ];
    }

    $json = file_get_contents($file);
    $data = json_decode($json ?: '', true);
    if (!is_array($data) || !isset($data['places']) || !is_array($data['places'])) {
        respond(['ok' => false, 'message' => 'ไฟล์ข้อมูลไม่ถูกต้อง'], 500);
    }

    return $data;
}

function writeData(string $file, array $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false || file_put_contents($file, $encoded, LOCK_EX) === false) {
        respond(['ok' => false, 'message' => 'ไม่สามารถบันทึก data/places.json ได้'], 500);
    }
}

function sanitizeText(?string $value, int $limit = 12000): string
{
    $value = trim((string) $value);
    return mb_substr($value, 0, $limit, 'UTF-8');
}

function normalizePlace(array $input, ?string $existingId = null): array
{
    $title = sanitizeText($input['title'] ?? '', 180);
    $lat = filter_var($input['lat'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($input['lng'] ?? null, FILTER_VALIDATE_FLOAT);

    if ($title === '' || $lat === false || $lng === false) {
        respond(['ok' => false, 'message' => 'กรุณากรอกชื่อและพิกัดให้ครบ'], 422);
    }

    $images = $input['images'] ?? [];
    if (isset($input['image']) && trim((string) $input['image']) !== '') {
        $images[] = trim((string) $input['image']);
    }

    $images = array_values(array_filter(array_unique(array_map('trim', $images)), static function ($url) {
        return filter_var($url, FILTER_VALIDATE_URL)
            || preg_match('/^data:image\/[a-zA-Z0-9.+-]+;base64,/u', $url)
            || preg_match('/^uploads\/places\/[A-Za-z0-9._-]+\.(jpe?g|png|webp|gif)$/iu', $url);
    }));

    $summary = sanitizeText($input['summary'] ?? '', 800);
    $content = sanitizeText($input['content'] ?? $summary, 30000);

    return [
        'id' => $existingId ?: 'sena-' . bin2hex(random_bytes(4)),
        'title' => $title,
        'category' => sanitizeText($input['category'] ?? 'ประวัติศาสตร์ท้องถิ่น', 80),
        'lat' => (float) $lat,
        'lng' => (float) $lng,
        'summary' => $summary !== '' ? $summary : mb_substr($content, 0, 260, 'UTF-8') . '...',
        'content' => $content,
        'images' => $images,
        'area' => sanitizeText($input['area'] ?? '', 140),
        'era' => sanitizeText($input['era'] ?? '', 140),
        'keywords' => sanitizeText($input['keywords'] ?? '', 240),
        'source' => sanitizeText($input['source'] ?? 'Back office', 120),
        'status' => sanitizeText($input['status'] ?? 'published', 40),
        'updated_at' => date(DATE_ATOM),
    ];
}

function inferCategory(string $text, string $name, int $index): string
{
    if (preg_match('/ประเพณี|แห่|สงกรานต์|งานประจำปี/u', $text)) {
        return 'ประเพณี';
    }
    if (preg_match('/ภูมิปัญญา|จักสาน|พลอย|หมอ|หาปลา/u', $text)) {
        return 'ภูมิปัญญา';
    }
    if (preg_match('/วัด|ศาล|หลวงพ่อ|พระ|โบสถ์/u', $text)) {
        return 'วัดและศรัทธา';
    }
    if (preg_match('/คลอง|แม่น้ำ|เรือ|สายน้ำ/u', $text)) {
        return 'สายน้ำและวิถีชีวิต';
    }

    $fallback = ['ประวัติศาสตร์ท้องถิ่น', 'สายน้ำและวิถีชีวิต', 'วัดและศรัทธา', 'ภูมิปัญญา', 'ประเพณี'];
    return $fallback[$index % count($fallback)];
}

function placesFromKml(string $kml): array
{
    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($kml);
    if (!$xml) {
        respond(['ok' => false, 'message' => 'อ่านไฟล์ KML ไม่สำเร็จ'], 422);
    }

    $xml->registerXPathNamespace('k', 'http://www.opengis.net/kml/2.2');
    $places = [];
    $index = 1;

    foreach ($xml->xpath('//k:Placemark') as $placemark) {
        $name = trim((string) $placemark->name);
        $coords = trim((string) $placemark->Point->coordinates);
        if ($name === '' || $coords === '') {
            continue;
        }

        $parts = array_map('floatval', explode(',', $coords));
        if (count($parts) < 2) {
            continue;
        }

        $descriptionHtml = (string) $placemark->description;
        preg_match_all('/<img[^>]+src="([^"]+)"/u', $descriptionHtml, $matches);
        $text = html_entity_decode(
            strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $descriptionHtml)),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $text = preg_replace("/\n{2,}/u", "\n\n", trim($text));
        $plain = trim(preg_replace('/\s+/u', ' ', $text));
        $summary = mb_substr($plain, 0, 260, 'UTF-8') . (mb_strlen($plain, 'UTF-8') > 260 ? '...' : '');

        $places[] = [
            'id' => 'sena-' . str_pad((string) $index, 2, '0', STR_PAD_LEFT),
            'title' => $name,
            'category' => inferCategory($text, $name, $index),
            'lat' => $parts[1],
            'lng' => $parts[0],
            'summary' => $summary,
            'content' => $text,
            'images' => array_values(array_unique($matches[1] ?? [])),
            'source' => 'KML import',
            'status' => 'published',
            'updated_at' => date(DATE_ATOM),
        ];
        $index++;
    }

    return $places;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    respond(['ok' => true, 'data' => readData($dataFile)]);
}

if ($method !== 'POST') {
    respond(['ok' => false, 'message' => 'Method not allowed'], 405);
}

requireAdminJson();

$payload = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($payload)) {
    respond(['ok' => false, 'message' => 'รูปแบบข้อมูลไม่ถูกต้อง'], 400);
}

$action = $payload['action'] ?? 'save';
$data = readData($dataFile);

if ($action === 'import_kml_url') {
    $url = trim((string) ($payload['url'] ?? ''));
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        respond(['ok' => false, 'message' => 'URL ไม่ถูกต้อง'], 422);
    }

    $context = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'T-Map Sena Importer']]);
    $kml = @file_get_contents($url, false, $context);
    if ($kml === false) {
        respond(['ok' => false, 'message' => 'ดาวน์โหลด KML ไม่สำเร็จ'], 422);
    }

    $data['places'] = placesFromKml($kml);
    $data['mapTitle'] = $data['mapTitle'] ?? 'เส้นทางสายประวัติศาสตร์ และวัฒนธรรม อำเภอเสนา';
    $data['center'] = $data['center'] ?? ['lat' => 14.3119708, 'lng' => 100.3658437, 'zoom' => 12];

    if (dbAvailable()) {
        try {
            dbReplacePlaces($data['places']);
            respond(['ok' => true, 'message' => 'นำเข้า KML สำเร็จ', 'data' => dbReadData()]);
        } catch (Throwable $e) {
            respond(['ok' => false, 'message' => 'บันทึกลงฐานข้อมูลไม่สำเร็จ: ' . $e->getMessage()], 500);
        }
    }

    writeData($dataFile, $data);
    respond(['ok' => true, 'message' => 'นำเข้า KML สำเร็จ', 'data' => $data]);
}

// --- Delete ---
if ($action === 'delete') {
    $deleteId = sanitizeText($payload['id'] ?? '', 80);
    if ($deleteId === '') {
        respond(['ok' => false, 'message' => 'ไม่มี ID ที่จะลบ'], 422);
    }
    if (dbAvailable()) {
        try {
            dbDeletePlace($deleteId);
            respond(['ok' => true, 'message' => 'ลบแหล่งเรียนรู้สำเร็จ', 'data' => dbReadData()]);
        } catch (Throwable $e) {
            respond(['ok' => false, 'message' => 'ลบข้อมูลจากฐานข้อมูลไม่สำเร็จ: ' . $e->getMessage()], 500);
        }
    } else {
        $data['places'] = array_values(array_filter($data['places'], function ($p) use ($deleteId) {
            return ($p['id'] ?? '') !== $deleteId;
        }));
        writeData($dataFile, $data);
        respond(['ok' => true, 'message' => 'ลบแหล่งเรียนรู้สำเร็จ', 'data' => $data]);
    }
}

$placeInput = $payload['place'] ?? [];
if (!is_array($placeInput)) {
    respond(['ok' => false, 'message' => 'ไม่มีข้อมูลแหล่งเรียนรู้'], 422);
}

$id = sanitizeText($placeInput['id'] ?? '', 80);
$normalized = normalizePlace($placeInput, $id !== '' ? $id : null);

if (dbAvailable()) {
    try {
        dbSavePlace($normalized);
        respond(['ok' => true, 'message' => 'บันทึกแหล่งเรียนรู้สำเร็จ', 'data' => dbReadData()]);
    } catch (Throwable $e) {
        respond(['ok' => false, 'message' => 'บันทึกลงฐานข้อมูลไม่สำเร็จ: ' . $e->getMessage()], 500);
    }
}

$updated = false;
foreach ($data['places'] as $index => $place) {
    if ($id !== '' && ($place['id'] ?? '') === $id) {
        $data['places'][$index] = $normalized;
        $updated = true;
        break;
    }
}

if (!$updated) {
    $data['places'][] = $normalized;
}

writeData($dataFile, $data);
respond(['ok' => true, 'message' => 'บันทึกแหล่งเรียนรู้สำเร็จ', 'data' => $data]);
