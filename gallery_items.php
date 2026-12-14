<?php

declare(strict_types=1);

require_once __DIR__ . '/config/gallery.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $slug = $_GET['album'] ?? null;
    if ($slug !== null && (!is_string($slug) || strlen($slug) > 190 || !preg_match('/^[a-z0-9-]+$/D', $slug))) {
        http_response_code(400);
        echo json_encode(['error' => 'Álbum no válido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(burnout_gallery_public_events($slug), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode(['error' => burnout_error_message($exception, 'cargar las galerías')], JSON_UNESCAPED_UNICODE);
}
