<?php
declare(strict_types=1);

require dirname(__DIR__) . '/api/db.php';

$dataFile = dirname(__DIR__) . '/data/places.json';
if (!file_exists($dataFile)) {
    fwrite(STDERR, "ไม่พบไฟล์ data/places.json\n");
    exit(1);
}

$data = json_decode(file_get_contents($dataFile) ?: '', true);
if (!is_array($data) || !isset($data['places']) || !is_array($data['places'])) {
    fwrite(STDERR, "ไฟล์ data/places.json ไม่ถูกต้อง\n");
    exit(1);
}

$places = array_map(static function (array $place): array {
    return [
        'id' => (string) ($place['id'] ?? ('sena-' . bin2hex(random_bytes(4)))),
        'title' => (string) ($place['title'] ?? ''),
        'category' => (string) ($place['category'] ?? 'ประวัติศาสตร์ท้องถิ่น'),
        'lat' => (float) ($place['lat'] ?? 0),
        'lng' => (float) ($place['lng'] ?? 0),
        'summary' => (string) ($place['summary'] ?? ''),
        'content' => (string) ($place['content'] ?? ''),
        'area' => (string) ($place['area'] ?? ''),
        'era' => (string) ($place['era'] ?? ''),
        'keywords' => (string) ($place['keywords'] ?? ''),
        'source' => (string) ($place['source'] ?? 'JSON import'),
        'status' => (string) ($place['status'] ?? 'published'),
        'images' => array_values(array_filter($place['images'] ?? [], 'is_string')),
    ];
}, $data['places']);

dbReplacePlaces($places);
echo 'นำเข้า MySQL สำเร็จ: ' . count($places) . " แหล่งเรียนรู้\n";
