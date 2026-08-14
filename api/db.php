<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = require dirname(__DIR__) . '/config/database.php';
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['database']
    );

    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function dbAvailable(): bool
{
    try {
        db()->query('SELECT 1');
        return true;
    } catch (Throwable) {
        return false;
    }
}

function dbReadData(): array
{
    $rows = db()->query(
        'SELECT id, title, category, lat, lng, summary, content, area, era, keywords, source, status, updated_at
         FROM places
         ORDER BY created_at ASC, title ASC'
    )->fetchAll();

    $imageStmt = db()->query(
        'SELECT place_id, image_url
         FROM place_images
         ORDER BY place_id ASC, sort_order ASC, id ASC'
    );
    $imagesByPlace = [];
    foreach ($imageStmt->fetchAll() as $image) {
        $imagesByPlace[$image['place_id']][] = $image['image_url'];
    }

    $places = array_map(static function (array $row) use ($imagesByPlace): array {
        $row['lat'] = (float) $row['lat'];
        $row['lng'] = (float) $row['lng'];
        $row['images'] = $imagesByPlace[$row['id']] ?? [];
        return $row;
    }, $rows);

    return [
        'mapTitle' => 'เส้นทางสายประวัติศาสตร์ และวัฒนธรรม อำเภอเสนา',
        'center' => ['lat' => 14.3119708, 'lng' => 100.3658437, 'zoom' => 12],
        'places' => $places,
    ];
}

function dbSavePlace(array $place): void
{
    $sql = 'INSERT INTO places
        (id, title, category, lat, lng, summary, content, area, era, keywords, source, status, updated_at)
        VALUES
        (:id, :title, :category, :lat, :lng, :summary, :content, :area, :era, :keywords, :source, :status, NOW())
        ON DUPLICATE KEY UPDATE
        title = VALUES(title),
        category = VALUES(category),
        lat = VALUES(lat),
        lng = VALUES(lng),
        summary = VALUES(summary),
        content = VALUES(content),
        area = VALUES(area),
        era = VALUES(era),
        keywords = VALUES(keywords),
        source = VALUES(source),
        status = VALUES(status),
        updated_at = NOW()';

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id' => $place['id'],
            ':title' => $place['title'],
            ':category' => $place['category'],
            ':lat' => $place['lat'],
            ':lng' => $place['lng'],
            ':summary' => $place['summary'],
            ':content' => $place['content'],
            ':area' => $place['area'],
            ':era' => $place['era'],
            ':keywords' => $place['keywords'],
            ':source' => $place['source'],
            ':status' => $place['status'],
        ]);

        $pdo->prepare('DELETE FROM place_images WHERE place_id = ?')->execute([$place['id']]);
        $imageStmt = $pdo->prepare(
            'INSERT INTO place_images (place_id, image_url, sort_order) VALUES (?, ?, ?)'
        );
        foreach (($place['images'] ?? []) as $index => $imageUrl) {
            $imageStmt->execute([$place['id'], $imageUrl, $index]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function dbDeletePlace(string $id): void
{
    $stmt = db()->prepare('DELETE FROM places WHERE id = ?');
    $stmt->execute([$id]);
}

function dbReplacePlaces(array $places): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM place_images');
        $pdo->exec('DELETE FROM places');
        foreach ($places as $place) {
            dbSavePlaceWithoutTransaction($pdo, $place);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function dbSavePlaceWithoutTransaction(PDO $pdo, array $place): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO places
        (id, title, category, lat, lng, summary, content, area, era, keywords, source, status, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([
        $place['id'],
        $place['title'],
        $place['category'],
        $place['lat'],
        $place['lng'],
        $place['summary'] ?? '',
        $place['content'] ?? '',
        $place['area'] ?? '',
        $place['era'] ?? '',
        $place['keywords'] ?? '',
        $place['source'] ?? 'Back office',
        $place['status'] ?? 'published',
    ]);

    $imageStmt = $pdo->prepare('INSERT INTO place_images (place_id, image_url, sort_order) VALUES (?, ?, ?)');
    foreach (($place['images'] ?? []) as $index => $imageUrl) {
        $imageStmt->execute([$place['id'], $imageUrl, $index]);
    }
}
