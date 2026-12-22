<?php

// Router for PHP's built-in web server: replies with what really arrived over HTTP.
declare(strict_types=1);

if ($_SERVER['REQUEST_URI'] === '/redirect') {
    header('Location: /elsewhere', true, 302);
    exit;
}

if ($_SERVER['REQUEST_URI'] === '/slow') {
    sleep(3);
}

header('Content-Type: application/json');
header('Retry-After: 2');
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'contentType' => $_SERVER['CONTENT_TYPE'] ?? null,
    'token' => $_SERVER['HTTP_X_SHOPIFY_ACCESS_TOKEN'] ?? null,
    'body' => file_get_contents('php://input'),
]);
