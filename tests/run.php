<?php

/*
 * zid-devkit/sdk offline tests — run: php tests/run.php
 * Unofficial; not affiliated with or endorsed by Zid. No PHPUnit needed: a tiny assert harness + `php -S` echo server.
 */

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ZidDevkit\Sdk\Exception\AuthenticationException;
use ZidDevkit\Sdk\Exception\InvalidArgumentException;
use ZidDevkit\Sdk\Exception\NotFoundException;
use ZidDevkit\Sdk\Exception\RateLimitException;
use ZidDevkit\Sdk\Exception\ValidationException;
use ZidDevkit\Sdk\Exception\ZidException;
use ZidDevkit\Sdk\Http\CallableTransport;
use ZidDevkit\Sdk\Http\Request;
use ZidDevkit\Sdk\Http\Response;
use ZidDevkit\Sdk\RateLimit\SlidingWindowRateLimiter;
use ZidDevkit\Sdk\Upload;
use ZidDevkit\Sdk\Zid;
use ZidDevkit\Sdk\ZidStorefront;

// ------------------------------------------------------------------ harness
$GLOBALS['results'] = ['pass' => 0, 'fail' => 0, 'failures' => []];

function test(string $name, callable $fn): void
{
    try {
        $fn();
        $GLOBALS['results']['pass']++;
        echo "  ok   {$name}\n";
    } catch (\Throwable $e) {
        $GLOBALS['results']['fail']++;
        $GLOBALS['results']['failures'][] = $name;
        echo "  FAIL {$name}\n       " . get_class($e) . ': ' . $e->getMessage() . "\n       at " . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

final class AssertionFailed extends \RuntimeException
{
}

function eq(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(($what !== '' ? "{$what}: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function ok(bool $condition, string $what): void
{
    if (!$condition) {
        throw new AssertionFailed($what);
    }
}

/** @template T of \Throwable @param class-string<T> $class @return T */
function throws(string $class, callable $fn): \Throwable
{
    try {
        $fn();
    } catch (\Throwable $e) {
        if ($e instanceof $class) {
            return $e;
        }
        throw new AssertionFailed("expected {$class}, got " . get_class($e) . ': ' . $e->getMessage());
    }
    throw new AssertionFailed("expected {$class}, nothing thrown");
}

// ------------------------------------------------------------------ mock server
$sock = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr((string) stream_socket_get_name($sock, false), strrpos((string) stream_socket_get_name($sock, false), ':') + 1);
fclose($sock);
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-d', 'enable_post_data_reading=0', __DIR__ . '/mock_router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
    $pipes
);
register_shutdown_function(static function () use ($server): void {
    proc_terminate($server);
});
for ($i = 0; $i < 100; $i++) {
    $c = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
    if ($c) {
        fclose($c);
        break;
    }
    usleep(50_000);
}
$BASE = "http://127.0.0.1:{$port}";
$RUN = bin2hex(random_bytes(4));
const AUTH = 'eyJAUTH.TOKEN.secret-111';
const MGR = 'MGR-TOKEN-secret-222';

$sleeps = [];
function zid(array $extra = []): Zid
{
    global $BASE, $sleeps;
    return new Zid($extra + [
        'authorization' => AUTH,
        'manager_token' => MGR,
        'store_id' => 777,
        'base_url' => $BASE,
        'sleeper' => static function (float $s) use (&$sleeps): void {
            $GLOBALS['sleeps'][] = $s;
        },
    ]);
}

echo "zid-devkit/sdk PHP tests (mock server 127.0.0.1:{$port})\n";

// ------------------------------------------------------------------ merchant endpoints
test('orders.list: GET path, query and merchant headers', function () {
    $r = zid()->orders->list(['page' => 1, 'per_page' => 50, 'order_status' => 'new', 'is_gift_order' => false]);
    eq('GET', $r['method']);
    eq('/v1/managers/store/orders', $r['path']);
    eq(['page' => '1', 'per_page' => '50', 'order_status' => 'new', 'is_gift_order' => 'false'], $r['query']);
    eq('Bearer ' . AUTH, $r['headers']['authorization'], 'Authorization');
    eq(MGR, $r['headers']['x-manager-token'], 'X-Manager-Token');
    eq('777', $r['headers']['store-id'], 'Store-Id always sent');
    eq('application/json', $r['headers']['accept']);
    eq('ar', $r['headers']['accept-language']);
    ok(!isset($r['headers']['role']) && !isset($r['headers']['access-token']), 'no Role/Access-Token outside product family');
    ok(!isset($r['headers']['content-type']), 'GET has no Content-Type');
});

test('orders.view + per-call language/headers options', function () {
    $r = zid()->orders->view(1234, [], ['language' => 'en', 'headers' => ['X-Trace' => 't1']]);
    eq('/v1/managers/store/orders/1234/view', $r['path']);
    eq('en', $r['headers']['accept-language']);
    eq('t1', $r['headers']['x-trace']);
});

test('orders.changeStatus: POST JSON body with path param', function () {
    $r = zid()->orders->changeStatus('99', ['order_status' => 'ready', 'inventory_address_id' => 'uuid-1', 'params' => ['packages_count' => 2]]);
    eq('POST', $r['method']);
    eq('/v1/managers/store/orders/99/change-order-status', $r['path']);
    eq('application/json', $r['content_type']);
    eq(['order_status' => 'ready', 'inventory_address_id' => 'uuid-1', 'params' => ['packages_count' => 2]], $r['json']);
});

test('products.create: Store-Id + Role: Manager + Access-Token, nested JSON', function () {
    $r = zid()->products->create(['name' => ['ar' => 'قميص', 'en' => 'Shirt'], 'price' => 99.5, 'sku' => 'SH-1', 'is_infinite' => true]);
    eq('/v1/products/', $r['path']);
    eq('777', $r['headers']['store-id']);
    eq('Manager', $r['headers']['role']);
    eq(MGR, $r['headers']['access-token']);
    eq(MGR, $r['headers']['x-manager-token']);
    eq(['name' => ['ar' => 'قميص', 'en' => 'Shirt'], 'price' => 99.5, 'sku' => 'SH-1', 'is_infinite' => true], $r['json']);
});

test('products.bulkUpdate sends a JSON list body', function () {
    $r = zid()->products->bulkUpdate([['id' => 'p1', 'price' => 10], ['sku' => 'S2', 'price' => 12]]);
    eq('PATCH', $r['method']);
    eq([['id' => 'p1', 'price' => 10], ['sku' => 'S2', 'price' => 12]], $r['json']);
});

test('categories.create: multipart name[ar]/name[en]', function () {
    $r = zid()->categories->create(['name' => ['ar' => 'أحذية', 'en' => 'Shoes'], 'description' => ['en' => 'All shoes']]);
    eq('/v1/managers/store/categories/add', $r['path']);
    ok(str_starts_with($r['content_type'], 'multipart/form-data; boundary='), 'multipart content type');
    eq(['أحذية'], $r['multipart']['fields']['name[ar]']);
    eq(['Shoes'], $r['multipart']['fields']['name[en]']);
    eq(['All shoes'], $r['multipart']['fields']['description[en]']);
    ok(!isset($r['headers']['role']), 'manager-API category endpoint has no Role');
});

test('images.upload: file part via Upload::fromString, JSON-documented endpoint switches to multipart', function () {
    $r = zid()->images->upload(5, ['image' => Upload::fromString("\x89PNGfake", 'front.png'), 'alt_text' => 'Front']);
    eq('/v1/products/5/images/', $r['path']);
    eq('front.png', $r['multipart']['files']['image'][0]['filename']);
    eq('image/png', $r['multipart']['files']['image'][0]['type']);
    eq("\x89PNGfake", base64_decode($r['multipart']['files']['image'][0]['content_b64']), 'binary bytes intact');
    eq(['Front'], $r['multipart']['fields']['alt_text']);
});

test('coupons.create: form-urlencoded, booleans 1/0, list brackets', function () {
    $r = zid()->coupons->create(['name' => 'EID', 'discount_type' => 'p', 'discount' => 15, 'free_shipping' => true,
        'status' => false, 'apply_to' => 'products', 'apply_to_array' => [11, 12], 'conditions' => [['field' => 'sale_channel', 'operator' => 'in']]]);
    eq('/v1/managers/store/coupons/add', $r['path']);
    eq('application/x-www-form-urlencoded', $r['content_type']);
    eq('1', $r['form']['free_shipping']);
    eq('0', $r['form']['status']);
    eq(['11', '12'], $r['form']['apply_to_array']);
    eq('sale_channel', $r['form']['conditions'][0]['field']);
    ok(str_contains($r['raw'], 'apply_to_array%5B%5D=11'), 'list encoded as apply_to_array[]');
});

test('webhooks.create: JSON body; username/password required (no request without them)', function () {
    $params = ['event' => 'order.create', 'target_url' => 'https://example.com/hook', 'original_id' => 'app-1',
        'username' => 'zid', 'password' => 's3cret', 'conditions' => ['status' => 'new']];
    $r = zid()->webhooks->create($params);
    eq('/v1/managers/webhooks', $r['path']);
    eq($params, $r['json']);
    $calls = 0;
    $counting = zid(['transport' => new CallableTransport(function () use (&$calls) {
        $calls++;
        return [200, [], '{}'];
    })]);
    $e = throws(InvalidArgumentException::class, fn () => $counting->webhooks->create(['event' => 'order.create', 'target_url' => 'https://x', 'original_id' => '1']));
    ok(str_contains($e->getMessage(), 'username') && str_contains($e->getMessage(), 'Basic Auth'), 'explains why');
    eq(0, $calls, 'no HTTP call made');
});

test('webhooks.delete sends original_id as query', function () {
    $r = zid()->webhooks->delete(['original_id' => 'app-1']);
    eq('DELETE', $r['method']);
    eq(['original_id' => 'app-1'], $r['query']);
});

test('customers.list + listAll with cursor (after -> next_cursor)', function () {
    $r = zid()->customers->list(['per_page' => 2, 'search_term' => 'ali']);
    eq('/v1/managers/store/customers', $r['path']);
    $seen = [];
    $client = zid();
    $ids = [];
    foreach ($client->customers->listAll(['per_page' => 2], ['headers' => ['X-Mock-Paginate' => 'cursor:5']]) as $c) {
        $ids[] = $c['id'];
        $seen[] = $client->lastResponse()?->body;
    }
    eq([1, 2, 3, 4, 5], $ids);
    $last = json_decode((string) end($seen), true);
    eq('4', $last['seen_query']['after'], 'cursor sent as after');
    ok(!isset($last['seen_query']['page']), 'page dropped once a cursor is used');
});

test('wallets: balance path fix + credit body', function () {
    $r = zid()->wallets->balance(55);
    eq('/v1/customer-wallets/customers/55/balance/', $r['path']);
    eq('777', $r['headers']['store-id']);
    $r = zid()->wallets->credit(55, ['amount' => 25.5, 'reason' => 'Goodwill']);
    eq('/v1/customer-wallets/customers/55/credit/', $r['path']);
    eq(['amount' => 25.5, 'reason' => 'Goodwill'], $r['json']);
});

test('wallets.listCashbackRulesAll follows DRF cursor links', function () {
    $ids = [];
    foreach (zid()->wallets->listCashbackRulesAll([], ['headers' => ['X-Mock-Paginate' => 'drfcursor:5']]) as $rule) {
        $ids[] = $rule['id'];
    }
    eq([1, 2, 3, 4, 5], $ids);
});

test('wallets.transactionsAll stops via total/page_size', function () {
    $ids = [];
    foreach (zid()->wallets->transactionsAll(9, ['page_size' => 2], ['headers' => ['X-Mock-Paginate' => 'wallets:4']]) as $t) {
        $ids[] = $t['id'];
    }
    eq([1, 2, 3, 4], $ids);
});

test('loyalty: adjustPoints multipart + customerSummary query', function () {
    $r = zid()->loyalty->adjustPoints(['customerId' => 7, 'direction' => '+', 'points' => 50, 'reason' => 'Promo']);
    eq('/v1/managers/loyalty-program/customers/adjust-customer-points', $r['path']);
    eq(['+'], $r['multipart']['fields']['direction']);
    eq(['50'], $r['multipart']['fields']['points']);
    $r = zid()->loyalty->customerSummary(['customerId' => 7]);
    eq(['customerId' => '7'], $r['query']);
});

test('blogs v2: createPost + bulkDeleteCategories (/baseUrl duplicate removed)', function () {
    $r = zid()->blogs->createPost(['title' => ['ar' => 'مرحبا', 'en' => 'Hello'], 'status' => 'draft', 'tag_ids' => []]);
    eq('/v2/blogs/posts/', $r['path']);
    eq(['title' => ['ar' => 'مرحبا', 'en' => 'Hello'], 'status' => 'draft', 'tag_ids' => []], $r['json']);
    $r = zid()->blogs->bulkDeleteCategories(['ids' => [1, 2]]);
    eq('/v2/blogs/categories/bulk-delete/', $r['path']);
    $r = zid()->blogs->updatePost(10, ['scheduled_at' => null]);
    eq(['scheduled_at' => null], $r['json'], 'JSON keeps null to clear fields');
});

test('abandonedCarts.list + listAll (pagination{next_page,last_page}, hyphenated items key)', function () {
    $r = zid()->abandonedCarts->list(['page' => 1, 'page_size' => 20, 'phase' => 'shipping_method']);
    eq('/v1/managers/store/abandoned-carts', $r['path']);
    $ids = [];
    foreach (zid()->abandonedCarts->listAll([], ['headers' => ['X-Mock-Paginate' => 'abandoned:120']]) as $cart) {
        $ids[] = $cart['id'];
    }
    eq(range(1, 120), $ids, 'default page_size 50 → 3 pages');
});

test('orders.listAll stops on a short page (no paging metadata)', function () {
    $client = zid();
    $ids = [];
    foreach ($client->orders->listAll(['per_page' => 2], ['headers' => ['X-Mock-Paginate' => 'orders:5']]) as $o) {
        $ids[] = $o['id'];
    }
    eq([1, 2, 3, 4, 5], $ids);
    eq('3', json_decode($client->lastResponse()->body, true)['seen_query']['page'], 'third page was the last request');
});

test('coupons.listAll uses pagination.next_page', function () {
    $ids = [];
    foreach (zid()->coupons->listAll(['per_page' => 3], ['headers' => ['X-Mock-Paginate' => 'coupons:7']]) as $c) {
        $ids[] = $c['id'];
    }
    eq(range(1, 7), $ids);
});

test('products.listAll walks DRF next links; generic paginate() too', function () {
    $ids = [];
    foreach (zid()->products->listAll(['page_size' => 2], ['headers' => ['X-Mock-Paginate' => 'drf:5']]) as $p) {
        $ids[] = $p['id'];
    }
    eq([1, 2, 3, 4, 5], $ids);
    $n = 0;
    foreach (zid()->paginate('/v1/attributes/', ['page_size' => 3], ['items' => 'results'], ['headers' => ['X-Mock-Paginate' => 'drf:7']]) as $_) {
        $n++;
    }
    eq(7, $n);
});

test('doc path fixes: questions, answers, downloadables', function () {
    eq('/v1/products/10/questions/20', zid()->questions->delete(10, 20)['path']);
    eq('/v1/products/10/questions/20/answers/30', zid()->questions->deleteAnswer(10, 20, 30)['path']);
    eq('/v1/products/10/downloadables/', zid()->downloadables->create(10, ['file' => 'k', 'display_name' => 'Guide'])['path']);
    eq('/v1/products/10/downloadables/d-9', zid()->downloadables->delete(10, 'd-9')['path']);
    eq('/v1/products/10/images/', zid()->images->list(10, ['page' => 2])['path']);
});

test('path params are URL-encoded and required', function () {
    eq('/v1/managers/store/customers/by-phone/%2B966500000000', zid()->customers->findByPhone('+966500000000')['path']);
    throws(InvalidArgumentException::class, fn () => zid()->orders->view(''));
});

test('GET/DELETE documented bodies go to the query string', function () {
    $r = zid()->notifications->list(['email' => 'a@b.c', 'page' => 2]);
    eq(['email' => 'a@b.c', 'page' => '2'], $r['query']);
    eq('', $r['raw']);
    $r = zid()->bundleOffers->bulkDelete(['discount_rule_ids' => ['r1', 'r2']]);
    eq('DELETE', $r['method']);
    eq(['discount_rule_ids' => ['r1', 'r2']], $r['query']);
    $r = zid()->coupons->bulkDelete(['coupons_ids[]' => [5, 6]]);
    eq(['coupons_ids' => ['5', '6']], $r['query'], 'key already ending in [] is not doubled');
    $r = zid()->coupons->bulkDelete([], ['body' => ['coupons_ids' => [5]], 'content_type' => 'form']);
    eq(['coupons_ids' => ['5']], $r['form'], 'explicit body option still possible');
});

test('Currency header: required for bundle offers GET, optional elsewhere', function () {
    throws(InvalidArgumentException::class, fn () => zid()->bundleOffers->list());
    eq('SAR', zid()->bundleOffers->list([], ['currency' => 'sar'])['headers']['currency']);
    eq('AED', zid(['currency' => 'AED'])->bundleOffers->view('b1')['headers']['currency']);
    ok(!isset(zid(['currency' => 'AED'])->orders->list()['headers']['currency']), 'not sent where undocumented');
});

test('Store-Id: required endpoints throw without store_id, others work', function () {
    $noStore = zid(['store_id' => null]);
    throws(InvalidArgumentException::class, fn () => $noStore->products->list());
    $r = $noStore->orders->list();
    ok(!isset($r['headers']['store-id']), 'no Store-Id header when not configured');
});

test('account.me/store and deprecated account.profile', function () {
    eq('/v1/managers/account/me', zid()->account->me()['path']);
    eq('/v1/managers/account/store', zid()->account->store()['path']);
    $doc = (string) (new \ReflectionMethod(\ZidDevkit\Sdk\Resources\Merchant\Account::class, 'profile'))->getDocComment();
    ok(str_contains($doc, '@deprecated') && str_contains($doc, 'account.me()'), 'profile() is @deprecated');
});

test('generic request() escape hatch, absolute URLs refused, unknown options rejected', function () {
    $r = zid()->request('GET', 'v1/products/settings', ['query' => ['x' => 1]]);
    eq('/v1/products/settings', $r['path']);
    eq('Manager', $r['headers']['role'], 'product family detected by prefix');
    $r = zid()->request('POST', '/v1/managers/store/coupons/add', ['body' => ['name' => 'A', 'free_cod' => true], 'content_type' => 'form']);
    eq('1', $r['form']['free_cod']);
    throws(InvalidArgumentException::class, fn () => zid()->request('GET', 'https://evil.example/steal'));
    throws(InvalidArgumentException::class, fn () => zid()->orders->list([], ['per_page' => 5]));
});

// ------------------------------------------------------------------ errors
test('error: manager envelope 401 → AuthenticationException with code + request id', function () {
    $e = throws(AuthenticationException::class, fn () => zid()->orders->list([], ['headers' => ['X-Mock-Status' => '401', 'X-Mock-Envelope' => 'manager']]));
    eq(401, $e->getStatus());
    eq('ERROR_SESSION_INVALID', $e->getZidCode());
    ok(str_contains($e->getMessage(), 'Invalid manager token'), 'description in message');
    ok(str_starts_with((string) $e->getRequestId(), 'mock-'), 'X-Request-Id captured');
    eq('/v1/managers/store/orders', $e->getPath());
    ok(!str_contains($e->getMessage(), MGR) && !str_contains($e->getMessage(), AUTH), 'no tokens in message');
});

test('error: manager validation_error 422 → ValidationException with validations', function () {
    $e = throws(ValidationException::class, fn () => zid()->orders->changeStatus(1, ['order_status' => 'x'], ['headers' => ['X-Mock-Status' => '422', 'X-Mock-Envelope' => 'manager-validation']]));
    eq('VALIDATION_ERROR', $e->getZidCode());
    eq('order_status', $e->getValidations()[0]['field']);
});

test('error: generic {success:false,error:{code,message,fields}}', function () {
    $e = throws(ZidException::class, fn () => zid()->customers->create(['name' => 'x'], ['headers' => ['X-Mock-Status' => '400', 'X-Mock-Envelope' => 'generic']]));
    eq(400, $e->getStatus());
    eq('INVALID_INPUT', $e->getZidCode());
    eq(['email' => ['must be a valid email']], $e->getValidations());
    ok(str_contains($e->getMessage(), 'Invalid input'), 'message');
});

test('error: DRF detail / field errors / non_field_errors / FastAPI / OAuth / list', function () {
    $e = throws(NotFoundException::class, fn () => zid()->products->view('p', [], ['headers' => ['X-Mock-Status' => '404', 'X-Mock-Envelope' => 'drf']]));
    ok(str_contains($e->getMessage(), 'Not found.'), 'detail');
    $e = throws(ZidException::class, fn () => zid()->products->create([], ['headers' => ['X-Mock-Status' => '400', 'X-Mock-Envelope' => 'drf-fields']]));
    ok(str_contains($e->getMessage(), 'sku: product with this sku already exists.'), 'DRF field errors');
    eq(['product with this sku already exists.'], $e->getValidations()['sku']);
    $e = throws(ZidException::class, fn () => zid()->products->create([], ['headers' => ['X-Mock-Status' => '400', 'X-Mock-Envelope' => 'non-field']]));
    ok(str_contains($e->getMessage(), 'Sale price must be lower'), 'non_field_errors');
    $sf = new ZidStorefront(['base_url' => $GLOBALS['BASE']]);
    $e = throws(ValidationException::class, fn () => $sf->cart->addItem(['product_id' => 'x'], ['headers' => ['X-Mock-Status' => '422', 'X-Mock-Envelope' => 'fastapi']]));
    eq('field required', $e->getValidations()[0]['msg']);
    $e = throws(ZidException::class, fn () => zid()->orders->list([], ['headers' => ['X-Mock-Status' => '400', 'X-Mock-Envelope' => 'oauth']]));
    eq('invalid_grant', $e->getZidCode());
    $e = throws(ZidException::class, fn () => zid()->vouchers->list(1, [], ['headers' => ['X-Mock-Status' => '400', 'X-Mock-Envelope' => 'list']]));
    ok(str_contains($e->getMessage(), 'Product is not a voucher'), 'list body');
});

test('429: honours Retry-After once, then succeeds', function () {
    global $RUN;
    $GLOBALS['sleeps'] = [];
    $r = zid()->orders->list([], ['headers' => ['X-Mock-Fail-Once' => "a{$RUN}", 'X-Mock-Retry-After' => '3']]);
    eq('/v1/managers/store/orders', $r['path']);
    eq([3.0], $GLOBALS['sleeps']);
});

test('429: persistent → RateLimitException after one retry; long Retry-After → no wait', function () {
    $GLOBALS['sleeps'] = [];
    $e = throws(RateLimitException::class, fn () => zid()->orders->list([], ['headers' => ['X-Mock-Status' => '429', 'X-Mock-Envelope' => 'ratelimit', 'X-Mock-Retry-After' => '1']]));
    eq([1.0], $GLOBALS['sleeps'], 'exactly one retry');
    eq(1, $e->getRetryAfter());
    $GLOBALS['sleeps'] = [];
    $e = throws(RateLimitException::class, fn () => zid()->orders->list([], ['headers' => ['X-Mock-Status' => '429', 'X-Mock-Envelope' => 'ratelimit', 'X-Mock-Retry-After' => '120']]));
    eq([], $GLOBALS['sleeps'], 'Retry-After > 30s is not waited for');
    eq(120, $e->getRetryAfter());
    eq('MSG_HIDDEN', $e->getZidCode());
});

test('client-side SlidingWindowRateLimiter blocks the third call in a window', function () {
    $now = 1000.0;
    $slept = [];
    $limiter = new SlidingWindowRateLimiter(2, 60.0, function () use (&$now) {
        return $now;
    }, function (float $s) use (&$now, &$slept) {
        $slept[] = $s;
        $now += $s;
    });
    $client = zid(['rate_limiter' => $limiter]);
    $client->orders->list();
    $client->orders->list();
    eq([], $slept);
    $client->orders->list();
    eq(1, count($slept));
    ok($slept[0] > 59 && $slept[0] < 61, 'waited for the window');
});

test('injectable transport receives a Request and never sees redirects followed', function () {
    $seen = null;
    $client = zid(['transport' => new CallableTransport(function (Request $r) use (&$seen) {
        $seen = $r;
        return new Response(204, ['X-Request-Id' => 'rid-1'], '');
    })]);
    eq(null, $client->store->deleteLogo());
    eq('DELETE', $seen->method);
    eq(MGR, $seen->header('x-manager-token'));
    eq('rid-1', $client->lastResponse()->requestId());
    ok(!str_contains(print_r($seen, true), MGR), 'Request debug output redacts tokens');
});

test('tokens never appear in var_dump/print_r of clients', function () {
    $dump = print_r(zid(), true);
    ok(!str_contains($dump, MGR) && !str_contains($dump, AUTH), 'redacted');
    ok(str_contains($dump, '<redacted>'), 'marker present');
});

test('Zid::fromTokenResponse maps authorization/access_token', function () {
    global $BASE;
    $z = Zid::fromTokenResponse(['authorization' => 'Bearer ' . AUTH, 'access_token' => MGR], 42, ['base_url' => $BASE]);
    $r = $z->account->me();
    eq('Bearer ' . AUTH, $r['headers']['authorization'], 'no double Bearer');
    eq('42', $r['headers']['store-id']);
    throws(InvalidArgumentException::class, fn () => new Zid(['authorization' => 'x']));
    throws(InvalidArgumentException::class, fn () => new Zid(['authorization' => 'x', 'manager_token' => 'y', 'storeid' => 1]));
});

// ------------------------------------------------------------------ storefront
test('storefront: auth verify sets session cookie, cart calls reuse it, logout clears it', function () {
    global $BASE;
    $sf = new ZidStorefront(['base_url' => $BASE, 'platform' => 'mobile-app', 'language' => 'en']);
    $r = $sf->auth->smsLogin(['mobile_number' => '500000000', 'country_code' => '966', 'resend' => false]);
    eq('/auth/sms', $r['path']);
    eq('application/x-www-form-urlencoded', $r['content_type']);
    eq('0', $r['form']['resend']);
    ok(!isset($r['headers']['cookie']), 'no cookie before login');
    $sf->auth->verifySmsLogin(['mobile_number' => '500000000', 'country_code' => '966', 'code' => '1234']);
    $cookies = $sf->cookies();
    ok(str_starts_with($cookies['zid_session'] ?? '', 'sess-'), 'session cookie stored');
    eq('xsrf-1', $cookies['XSRF-TOKEN'] ?? null, 'multiple Set-Cookie headers kept');
    $r = $sf->cart->addItem(['product_id' => 'p-1', 'quantity' => 2]);
    eq('/cart/items', $r['path']);
    eq(['product_id' => 'p-1', 'quantity' => 2], $r['json']);
    ok(str_contains($r['headers']['cookie'], 'zid_session=' . $cookies['zid_session']), 'cookie replayed');
    eq('mobile-app', $r['headers']['zid-client-platform']);
    eq('en', $r['headers']['accept-language']);
    ok(!isset($r['headers']['authorization']) && !isset($r['headers']['x-manager-token']) && !isset($r['headers']['store-id']), 'no merchant credentials');
    $r = $sf->cart->get();
    ok(str_contains($r['headers']['cookie'], 'zid_session='), 'cookie on GET /cart');
    $r = $sf->cart->applyCoupon(['coupon_code' => 'EID']);
    eq(['coupon_code' => 'EID'], $r['query'], 'POST with query-only param');
    $sf->auth->logout();
    ok(!isset($sf->cookies()['zid_session']), 'expired cookie removed');
    $resumed = new ZidStorefront(['base_url' => $BASE, 'cookies' => ['zid_session' => 'saved']]);
    eq('zid_session=saved', $resumed->cart->get()['headers']['cookie'], 'session restored from saved cookies');
});

test('storefront: GET bodies → query, partner auth only on review endpoints, manager tokens refused', function () {
    global $BASE;
    $sf = new ZidStorefront(['base_url' => $BASE, 'authorization' => 'PARTNER-1', 'store_id' => 5, 'customer_token' => 'CT-1']);
    $r = $sf->products->list(['page' => 1, 'page_size' => 24, 'q' => 'shirt', 'on_sale' => true]);
    eq(['page' => '1', 'page_size' => '24', 'q' => 'shirt', 'on_sale' => 'true'], $r['query']);
    ok(!isset($r['headers']['authorization']), 'no partner auth on catalog');
    eq('5', $r['headers']['store-id']);
    eq('CT-1', $r['headers']['x-customer-token']);
    eq('Bearer PARTNER-1', $sf->reviews->delete('p1', 'r1')['headers']['authorization']);
    eq('/v2/blogs/storefront/posts/', $sf->blogs->listPosts(['page' => 1])['path']);
    eq('/api/v1/scripts', $sf->store->mobileScripts()['path']);
    $r = $sf->auth->register(['name' => 'A', 'email' => 'a@b.c', 'register_type' => 'Email']);
    eq(['register_type' => 'Email'], $r['query'], 'documented query param routed to query');
    eq(['name' => 'A', 'email' => 'a@b.c'], $r['json'], 'rest in JSON body');
    throws(InvalidArgumentException::class, fn () => new ZidStorefront(['manager_token' => MGR]));
});

test('storefront: review create with several images (multipart images[])', function () {
    global $BASE;
    $sf = new ZidStorefront(['base_url' => $BASE]);
    $r = $sf->reviews->create('p1', ['rating' => 5, 'comment' => 'ممتاز', 'images' => [Upload::fromString('a', 'a.jpg'), Upload::fromString('b', 'b.jpg')]]);
    eq(2, count($r['multipart']['files']['images[]']));
    eq(['5'], $r['multipart']['fields']['rating']);
});

// ------------------------------------------------------------------ summary
$res = $GLOBALS['results'];
echo "\n{$res['pass']} passed, {$res['fail']} failed\n";
if ($res['fail'] > 0) {
    echo 'Failed: ' . implode('; ', $res['failures']) . "\n";
}
exit($res['fail'] > 0 ? 1 : 0);
