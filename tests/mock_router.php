<?php

/*
 * Offline echo server for the zid-devkit/sdk tests (unofficial; not affiliated with Zid).
 * Run: php -S 127.0.0.1:8099 -d enable_post_data_reading=0 tests/mock_router.php
 *
 * Every request is echoed back as JSON: method, path, query (raw + parsed), headers, body (raw + parsed as
 * json / form / multipart). Control headers:
 *   X-Mock-Status: <code>          respond with that status; body from X-Mock-Body (base64 JSON) or X-Mock-Envelope
 *   X-Mock-Envelope: manager|generic|drf|drf-fields|fastapi|oauth|list
 *   X-Mock-Retry-After: <value>    Retry-After header for 429 responses
 *   X-Mock-Fail-Once: <id>         the first request with this id gets a 429, later ones the echo
 *   X-Mock-Paginate: <style>:<total>  drf | drfcursor | orders | coupons | abandoned | cursor | wallets
 * /auth/<x>/verify and /auth/register* set session cookies; /auth/logout expires them.
 */

declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'];
$uri = $_SERVER['REQUEST_URI'];
$path = (string) parse_url($uri, PHP_URL_PATH);
$queryString = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
parse_str($queryString, $query);
$headers = [];
foreach (getallheaders() as $k => $v) {
    $headers[strtolower($k)] = $v;
}
$raw = (string) file_get_contents('php://input');
$contentType = $headers['content-type'] ?? '';

header('X-Request-Id: mock-' . substr(md5($method . $uri . microtime()), 0, 10));

function respond(int $status, mixed $body, array $extraHeaders = []): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    foreach ($extraHeaders as $h) {
        header($h, false);
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// ---- forced statuses / envelopes
if (isset($headers['x-mock-fail-once'])) {
    $flag = sys_get_temp_dir() . '/zid-mock-fail-' . preg_replace('/\W/', '', $headers['x-mock-fail-once']);
    if (!file_exists($flag)) {
        touch($flag);
        $extra = isset($headers['x-mock-retry-after']) ? ['Retry-After: ' . $headers['x-mock-retry-after']] : [];
        respond(429, ['status' => 'error', 'message' => ['type' => 'error', 'code' => 'MSG_HIDDEN', 'name' => 'Too Many Requests', 'description' => 'Too many requests']], $extra);
    }
}
if (isset($headers['x-mock-status'])) {
    $status = (int) $headers['x-mock-status'];
    $extra = isset($headers['x-mock-retry-after']) ? ['Retry-After: ' . $headers['x-mock-retry-after']] : [];
    if (isset($headers['x-mock-body'])) {
        respond($status, json_decode((string) base64_decode($headers['x-mock-body']), true), $extra);
    }
    $envelopes = [
        'manager' => ['status' => 'error', 'message' => ['type' => 'error', 'code' => 'ERROR_SESSION_INVALID', 'name' => 'Unauthorized', 'description' => 'Invalid manager token', 'validations' => []]],
        'manager-validation' => ['status' => 'validation_error', 'message' => ['type' => 'error', 'code' => 'VALIDATION_ERROR', 'name' => 'Unprocessable', 'description' => 'The given data was invalid.', 'validations' => [['field' => 'order_status', 'errors' => ['The selected order status is invalid.']]]]],
        'generic' => ['success' => false, 'error' => ['code' => 'INVALID_INPUT', 'message' => 'Invalid input', 'fields' => ['email' => ['must be a valid email']]]],
        'drf' => ['detail' => 'Not found.'],
        'drf-fields' => ['sku' => ['product with this sku already exists.'], 'price' => ['A valid number is required.']],
        'non-field' => ['non_field_errors' => ['Sale price must be lower than price.']],
        'fastapi' => ['detail' => [['loc' => ['body', 'quantity'], 'msg' => 'field required', 'type' => 'value_error.missing']]],
        'oauth' => ['error' => 'invalid_grant', 'error_description' => 'The refresh token is invalid.'],
        'list' => ['Product is not a voucher'],
        'ratelimit' => ['status' => 'error', 'message' => ['type' => 'error', 'code' => 'MSG_HIDDEN', 'name' => 'Too Many Requests', 'description' => 'Too many requests']],
    ];
    respond($status, $envelopes[$headers['x-mock-envelope'] ?? 'manager'] ?? ['status' => 'error'], $extra);
}

// ---- pagination scenarios
if (isset($headers['x-mock-paginate'])) {
    [$style, $total] = explode(':', $headers['x-mock-paginate']) + [1 => '5'];
    $total = (int) $total;
    $all = array_map(static fn (int $i): array => ['id' => $i], range(1, max(1, $total)));
    if ($total === 0) {
        $all = [];
    }
    $base = 'https://api.zid.sa' . $path;
    switch ($style) {
        case 'drf':
            $page = (int) ($query['page'] ?? 1);
            $size = (int) ($query['page_size'] ?? 2);
            $items = array_slice($all, ($page - 1) * $size, $size);
            $more = $page * $size < $total;
            respond(200, ['count' => $total, 'next' => $more ? "{$base}?page=" . ($page + 1) . "&page_size={$size}" : null,
                'previous' => $page > 1 ? "{$base}?page=" . ($page - 1) : null, 'results' => $items, 'seen_query' => $query]);
        case 'drfcursor':
            $offset = isset($query['cursor']) ? (int) base64_decode((string) $query['cursor']) : 0;
            $items = array_slice($all, $offset, 2);
            $more = $offset + 2 < $total;
            respond(200, ['next' => $more ? "{$base}?cursor=" . rawurlencode(base64_encode((string) ($offset + 2))) : null,
                'previous' => null, 'results' => $items, 'seen_query' => $query]);
        case 'orders':
            $page = (int) ($query['page'] ?? 1);
            $size = (int) ($query['per_page'] ?? 10);
            respond(200, ['status' => 'object', 'orders' => array_slice($all, ($page - 1) * $size, $size),
                'total_order_count' => $total, 'seen_query' => $query]);
        case 'coupons':
        case 'abandoned':
            $page = (int) ($query['page'] ?? 1);
            $size = (int) ($query['per_page'] ?? $query['page_size'] ?? 10);
            $last = (int) max(1, ceil($total / $size));
            $key = $style === 'coupons' ? 'coupons' : 'abandoned-carts';
            respond(200, ['status' => 'object', $key => array_slice($all, ($page - 1) * $size, $size),
                'pagination' => ['page' => $page, 'page_size' => $size, 'next_page' => $page < $last ? $page + 1 : null,
                    'last_page' => $last, 'result_count' => $total], 'seen_query' => $query]);
        case 'cursor':
            $after = isset($query['after']) ? (int) $query['after'] : 0;
            $size = (int) ($query['per_page'] ?? 2);
            $items = array_values(array_filter($all, static fn (array $c): bool => $c['id'] > $after));
            $items = array_slice($items, 0, $size);
            $lastId = $items === [] ? null : end($items)['id'];
            respond(200, ['status' => 'object', 'customers' => $items,
                'next_cursor' => $lastId !== null && $lastId < $total ? (string) $lastId : null, 'seen_query' => $query]);
        case 'wallets':
            $page = (int) ($query['page'] ?? 1);
            $size = (int) ($query['page_size'] ?? 2);
            respond(200, ['results' => array_slice($all, ($page - 1) * $size, $size), 'total' => $total,
                'page' => $page, 'page_size' => $size, 'seen_query' => $query]);
    }
}

// ---- body parsing
$json = null;
$form = null;
$multipart = null;
if (str_contains($contentType, 'application/json')) {
    $json = json_decode($raw, true);
} elseif (str_contains($contentType, 'application/x-www-form-urlencoded')) {
    parse_str($raw, $form);
} elseif (str_contains($contentType, 'multipart/form-data') && preg_match('/boundary=(.+)$/', $contentType, $m)) {
    $multipart = ['fields' => [], 'files' => [], 'order' => []];
    foreach (explode('--' . $m[1], $raw) as $part) {
        $part = ltrim($part, "\r\n");
        if ($part === '' || str_starts_with($part, '--')) {
            continue;
        }
        [$head, $content] = explode("\r\n\r\n", $part, 2) + [1 => ''];
        $content = substr($content, 0, -2); // trailing CRLF
        preg_match('/name="([^"]*)"/', $head, $n);
        $name = $n[1] ?? '';
        $multipart['order'][] = $name;
        if (preg_match('/filename="([^"]*)"/', $head, $fn)) {
            preg_match('/Content-Type:\s*(\S+)/i', $head, $ct);
            $multipart['files'][$name][] = ['filename' => $fn[1], 'type' => $ct[1] ?? null, 'size' => strlen($content), 'content_b64' => base64_encode($content)];
        } else {
            $multipart['fields'][$name][] = $content;
        }
    }
}

// ---- storefront session cookies
$cookies = [];
if (preg_match('#^/auth/(sms|whatsapp|email)/verify$|^/auth/register#', $path)) {
    $cookies[] = 'Set-Cookie: zid_session=sess-' . substr(md5((string) microtime(true)), 0, 8) . '; Path=/; HttpOnly; SameSite=Lax';
    $cookies[] = 'Set-Cookie: XSRF-TOKEN=xsrf-1; Path=/';
}
if ($path === '/auth/logout') {
    $cookies[] = 'Set-Cookie: zid_session=deleted; expires=Thu, 01 Jan 1970 00:00:00 GMT; Max-Age=0; Path=/';
}

if ($method === 'DELETE' && str_contains($path, '/no-content')) {
    http_response_code(204);
    exit;
}

respond(200, [
    'method' => $method,
    'path' => $path,
    'query_string' => $queryString,
    'query' => $query,
    'headers' => $headers,
    'content_type' => $contentType,
    'raw' => $multipart === null ? $raw : null,
    'json' => $json,
    'form' => $form,
    'multipart' => $multipart,
], $cookies);
