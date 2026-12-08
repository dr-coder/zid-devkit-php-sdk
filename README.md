# zid-devkit/sdk — unofficial PHP SDK for the Zid API

> **Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.**
> Zid's docs list official Laravel and TypeScript SDKs as "coming soon" — switch to the official SDK when it ships.
>
> Generated file — do not edit. Regenerate with `python3 skills/zid-dev/scripts/gen_sdk.py`.

PHP 8.1+, `ext-curl` + `ext-json`, **zero Composer dependencies**, PSR-4 (`ZidDevkit\Sdk\`), injectable transport.
Version 0.1.0 · 258 merchant methods + 72 storefront methods ·
40 lazy `*All()` pagination iterators · source: `skills/zid-dev/references/endpoints/endpoints.json` (344 documented endpoints, extracted ['blogs.json', 'customers_wallets_loyalty.json', 'marketing_store.json', 'orders_fulfillment.json', 'products_core.json', 'products_extra.json', 'storefront_auth_catalog.json', 'storefront_checkout_account.json', 'webhooks_apps_payments.json']).

## Install

```bash
composer require zid-devkit/sdk        # once published; until then use a "path" repository:
# "repositories": [{"type": "path", "url": "../zid-devkit/sdk/php"}]
```
Without Composer: `require 'path/to/sdk/php/autoload.php';`

## Merchant API — quick start

```php
use ZidDevkit\Sdk\Zid;

// $token = the OAuth token response: {"authorization": "...", "access_token": "...", "refresh_token": "..."}
$zid = Zid::fromTokenResponse($token, storeId: 123456, config: ['language' => 'ar']);
// or: new Zid(['authorization' => ..., 'manager_token' => ..., 'store_id' => 123456]);

$me    = $zid->account->me();      // the manager behind the token
$store = $zid->account->store();   // store{id, uuid, title, …} — save store.id with the tokens

$page  = $zid->orders->list(['page' => 1, 'per_page' => 50, 'order_status' => 'new']);
$order = $zid->orders->view($orderId);
$zid->orders->changeStatus($orderId, ['order_status' => 'preparing']);

foreach ($zid->orders->listAll(['per_page' => 100]) as $order) {   // lazy, all pages
    // ...
}

$zid->products->create(['name' => ['ar' => 'قميص', 'en' => 'Shirt'], 'price' => 99, 'sku' => 'SH-1', 'quantity' => 5]);

$zid->webhooks->create([
    'event' => 'order.create',
    'target_url' => 'https://app.example.com/zid/webhooks',
    'original_id' => 'order-create',
    'username' => 'zid',            // required: Basic Auth is mandatory since 30 Sep 2026
    'password' => $webhookSecret,
]);
```

`account->profile()` is kept but **deprecated**: it may be the profile endpoint Zid retired on 30 Sep 2026 — use
`account->me()` / `account->store()`.

### Headers sent for you

| Header | Value | When |
|---|---|---|
| `Authorization` | `Bearer <authorization>` | every merchant call |
| `X-Manager-Token` | `<manager_token>` (token response `access_token`) | every merchant call |
| `Store-Id` | `store_id` config | every call when configured; methods whose docs require it throw `InvalidArgumentException` if it is missing |
| `Role` + `Access-Token` | `Manager` + manager token | `/v1/products*`, `/v1/attributes*`, `/v1/locations*`, `/v1/downloadables*` and endpoints whose docs list `Role` |
| `Accept` / `Accept-Language` | `application/json` / `language` config (default `ar`) | always |
| `Currency` | `currency` config or `$options['currency']` | only where documented (bundle offers GET **requires** it) |

Tokens are never logged; `var_dump($zid)` shows `<redacted>`.

### Per-call `$options`

Every method is `method(...pathArgs, array $params = [], array $options = [])`. `$params` are the documented
request fields; `$options` accepts `headers`, `query`, `body` (explicit body, bypasses routing), `language`,
`currency`, `timeout`, `content_type` (`json`|`form`|`multipart`). Unknown option keys throw, to catch params passed
in the wrong slot.

Bodies are encoded as the docs say (JSON, `application/x-www-form-urlencoded` or multipart). Nested arrays are
flattened Laravel-style for form/multipart (`['name' => ['ar' => 'x']]` → `name[ar]=x`); booleans become `1`/`0`
there and `true`/`false` in query strings. Any `Upload` in the params switches the request to multipart:

```php
use ZidDevkit\Sdk\Upload;
$zid->images->upload($productId, ['image' => Upload::fromPath('/tmp/shirt.jpg'), 'alt_text' => 'Front']);
$zid->categories->create(['name' => ['ar' => 'أحذية', 'en' => 'Shoes']]); // multipart name[ar], name[en]
```

### Escape hatch and pagination

```php
$data = $zid->request('GET', '/v1/managers/store/orders', ['query' => ['page' => 1, 'per_page' => 10]]);
foreach ($zid->paginate('/v1/products/', ['page_size' => 50], ['items' => 'results']) as $product) { /* ... */ }
$raw = $zid->lastResponse(); // status, headers (incl. X-Request-Id), body
```
`request()` refuses absolute URLs so credentials never leave the configured `base_url`.

Iterators (`*All()`) understand every style used by Zid: DRF `count/next/results` (the `next` link's query is
reused, never its host), manager `page`+`per_page` with `pagination{next_page,last_page}` or short-page detection
(orders), and cursors (`after`→`next_cursor` for customers, `cursor` links for wallet endpoints). `per_page`/`page_size`
default to 50 where the docs make them required.

## Errors

All exceptions implement `ZidDevkit\Sdk\Exception\ExceptionInterface`.

| Exception | When |
|---|---|
| `AuthenticationException` | 401 (`ERROR_SESSION_MISSING`, `ERROR_SESSION_INVALID`, missing scope) |
| `PermissionDeniedException` | 403 (`APP_PERMISSIONS_PENDING_APPROVAL`, `APP_PERMISSION_REMOVED`, `ERROR_POPUP_OK`…) |
| `NotFoundException` | 404 |
| `ValidationException` | 422 |
| `RateLimitException` | 429 after the automatic retry (`getRetryAfter()`) |
| `ServerException` | 5xx |
| `ZidException` | any other ≥ 400 (base class of all of the above) |
| `TransportException` | network failure (no HTTP response) |
| `InvalidArgumentException` | bad config / missing required argument (before any HTTP call) |

`ZidException` exposes `getStatus()`, `getZidCode()`, `getMessage()`, `getBody()`, `getValidations()`,
`getRequestId()` (X-Request-Id), `getMethod()`, `getPath()`. Both documented envelopes are parsed —
`{"status":"error","message":{"code","description","validations"}}` and
`{"success":false,"error":{"code","message","fields"}}` — plus DRF (`detail`, `non_field_errors`, field lists),
FastAPI `detail[]` and OAuth `{error, error_description}`. Branch on `getZidCode()`, never on the localized text.

```php
try {
    $zid->orders->view(42);
} catch (\ZidDevkit\Sdk\Exception\AuthenticationException $e) {
    if ($e->getZidCode() === 'ERROR_SESSION_INVALID') { /* refresh tokens once, then retry */ }
} catch (\ZidDevkit\Sdk\Exception\ZidException $e) {
    logger()->warning('Zid error', ['status' => $e->getStatus(), 'code' => $e->getZidCode(), 'request_id' => $e->getRequestId()]);
}
```

## Rate limits

Zid allows **60 requests/minute per app per store**. On `429` the SDK waits `Retry-After` (default 2 s when absent)
and retries **once**, only if the wait is ≤ `max_retry_after` (default 30 s); otherwise `RateLimitException`.
Optional client-side limiter:

```php
use ZidDevkit\Sdk\RateLimit\SlidingWindowRateLimiter;
$zid = new Zid([... , 'rate_limiter' => new SlidingWindowRateLimiter(55)]); // per store_id, in-process
```
For queues/Horizon implement `ZidDevkit\Sdk\RateLimit\RateLimiter::acquire(string $key)` on Redis /
Laravel's `RateLimiter` so all workers share the budget.

## Laravel: use the Http client as transport

```php
use Illuminate\Support\Facades\Http;
use ZidDevkit\Sdk\Http\{CallableTransport, Request, Response};

$transport = new CallableTransport(function (Request $r): Response {
    $pending = Http::withHeaders($r->headers)->timeout($r->timeout)->withOptions(['allow_redirects' => false]);
    if ($r->body !== null) {
        $pending = $pending->withBody($r->body, $r->header('Content-Type') ?? 'application/json');
    }
    $res = $pending->send($r->method, $r->url);
    return new Response($res->status(), $res->headers(), $res->body());
});
$zid = new Zid([... , 'transport' => $transport]);
```
Never log `$r->headers` — they carry the tokens.

## Storefront (customer) API

```php
use ZidDevkit\Sdk\ZidStorefront;

$sf = new ZidStorefront(['platform' => 'mobile-app', 'language' => 'ar']); // one instance per shopper session
$sf->auth->smsLogin(['mobile_number' => '5XXXXXXXX', 'country_code' => '966', 'resend' => false]);
$sf->auth->verifySmsLogin(['mobile_number' => '5XXXXXXXX', 'country_code' => '966', 'code' => '1234']);
$sf->cart->addItem(['product_id' => $productId, 'quantity' => 1]);   // session cookie replayed automatically
$cart = $sf->cart->get();
$saved = $sf->cookies();                                              // persist; restore with ['cookies' => $saved]
```
Base `https://api.zid.sa`, session-cookie auth, optional `Zid-Client-Platform`, `store_id` / `customer_token`
(sent as `Store-Id` / `X-Customer-Token`, documented on the v2 storefront blog API) and a partner `authorization`
that is sent **only** to the review endpoints that document it. Passing a manager token to `ZidStorefront` throws.
Most storefront pages are marked "developing" in Zid's docs — test on a dev store.

## Doc path fixes

Zid's docs contain path typos; the generator applies this curated table (original path kept in each docblock
and in `methods.json` as `doc_path`):

| Endpoint | Documented path | Path used | Why |
|---|---|---|---|
| Delete Product Question | `DELETE /v1/products/{question_id}/questions/{question_id}` | `/v1/products/{product_id}/questions/{question_id}` | {question_id} appears twice; the first segment is the product (operationId says product_id) |
| Delete Product Answer | `DELETE /v1/products/{product_id}/questions{question_id}/answers/{answer_id}` | `/v1/products/{product_id}/questions/{question_id}/answers/{answer_id}` | missing '/' before {question_id} |
| Create Product Downloadable | `POST /v1/products/product-id/downloadables/` | `/v1/products/{product-id}/downloadables/` | literal 'product-id' segment is a path parameter |
| Delete Product Downloadable | `DELETE /v1/products/{product-id}/downloadables/downloadable-id` | `/v1/products/{product-id}/downloadables/{downloadable-id}` | literal 'downloadable-id' segment is a path parameter |
| Get Customer Wallet Balance | `GET /v1/customer-wallets/customers/{customer_id}balance/` | `/v1/customer-wallets/customers/{customer_id}/balance/` | missing '/' between {customer_id} and balance |
| Bulk delete blog categories (Bulk Delete) | `POST /baseUrl/v2/blogs/categories/bulk-delete/` | `/v2/blogs/categories/bulk-delete/` | documented with a literal '/baseUrl' prefix — the fixed endpoint duplicates another one, so it is not generated twice |
| query param | `GET /v1/products/{product_id}/images/` `?Page=` | `?page=` | DRF page parameter is lower-case |

Path parameter names with dashes/odd casing become camelCase arguments (`{order-id}` → `$orderId`,
`{Attribute-Id}` → `$attributeId`, `{pk}` → `$ticketId`, `{discountRule}` → `$bundleOfferId`).

## GET/DELETE endpoints whose docs define a request body

A body on GET/DELETE is a doc bug (or a Laravel-style form), so these fields are sent as **query parameters**
(Laravel and DRF both read them there). To force a body anyway, pass `$options['body']`.

- `GET /v1/products/{product_id}/questions/{question_id}/answers` (Retrieve Product Answer): question, answer, user
- `GET /v1/products/{product_id}/questions` (List Product Questions): name, email, question, store, product, is_anonymous, is_published
- `GET /v1/products/questions/{question_id}/answers` (List Answers for Question): name, email, question, store, product
- `DELETE /v1/products/{product_id}/questions/{question_id}` (Delete Product Question): name, email, question, store, product
- `DELETE /v1/products/{product_id}/questions/{question_id}/answers/{answer_id}` (Delete Product Answer): question, answer, user
- `GET /v2/products/brands` (List Brands): search, is_active, ordering, page, page_size
- `GET /v1/products/notifications/stats/` (Notification Stats): email, language
- `GET /v1/products/notifications/settings/` (Notification Settings): email, language
- `GET /v1/products/notifications/` (List Notifications): email, language
- `GET /v1/managers/store/customer-tags` (List Customer Tags): name
- `DELETE /v1/managers/store/coupons` (Delete Bulk Coupons): coupons_ids[]
- `DELETE /v1/managers/store/discounts/bundle-offers/` (Bulk Delete Bundle Offers): discount_rule_ids
- `GET /products` (List Products): page, page_size, q, sort_by, order, categories, price_min, price_max …
- `GET /products/search` (Search Products): page, page_size, q, sort_by, order, categories, price_min, price_max …
- `GET /products/bundle-offers` (Fetch Bundle Offers): product_ids
- `GET /products/reviews/me` (List My Product Reviews): product_ids
- `GET /products/{product_id}/reviews` (List Product Reviews): page, page_size
- `GET /products/{slug}` (Get Product by Slug): includes

## Excluded endpoints

**Payment-provider endpoints (api = payments) — excluded.** These are endpoints a *payment provider* hosts and Zid calls (or webhooks Zid sends to the provider); an app never calls them through Zid's API, so they do not belong in a client SDK:

- `POST /{ProviderUrl}/tokens` — Direct Payment (create card token)
- `POST /{ProviderUrl}/payments` — Execute Payment Request
- `GET /{ProviderUrl}/payments/{Provider paymentId}` — Get payment status
- `POST /{ProviderUrl}/applepay/register` — Register ApplePay Domain
- `POST /{providerBaseURL}/applepay/initiate` — Providing Merchant Validation
- `POST /{ProviderUrl}/refund` — Request Refund
- `POST /api/webhook/v1/thirdpartywebhook` — Link Merchant Event
- `POST /api/webhook/v1/thirdpartywebhook` — Payment Paid Event
- `POST /api/webhook/v1/thirdpartywebhook` — Refund Event

**Other endpoints not generated:**

- `GET /v1/products/{product_id}/questions` (Retrieve Product Question) — Same method+path as 'List Product Questions' (questions.list).
- `GET /private.zid.store` (Upload File to S3) — Not a Zid API call: it is the S3 form POST to the presigned URL returned by downloadables.generateUploadUrl() — POST the returned fields + file to that URL yourself.
- `GET /scripts` (Store Scripts) — Storefront endpoint mislabelled as merchant; generated once on the storefront client (store.scripts).
- `POST /baseUrl/v2/blogs/categories/bulk-delete/` (Bulk delete blog categories (Bulk Delete)) — After stripping '/baseUrl' it duplicates 'Bulk delete blog categories' (blogs.bulkDeleteCategories).
- `GET /blogs/{slug}` (Blogs) — Duplicate of 'Get blog by slug (Vitrin storefront)' (blogs.viewBySlug).

**Moved to the other client:**

- `GET /api/v1/scripts` — Labelled merchant in the docs, but it is the Mobile Apps storefront scripts endpoint (no manager auth documented) — generated as ZidStorefront store.mobileScripts().

## Resources

- **Zid (merchant):** `account` (8), `orders` (13), `reverseOrders` (9), `abandonedCarts` (4), `products` (14), `variants` (1), `customFields` (6), `images` (4), `stock` (5), `attributes` (9), `categories` (14), `vouchers` (7), `downloadables` (8), `brands` (2), `badges` (1), `reviews` (2), `questions` (10), `notifications` (7), `inventories` (5), `shipping` (1), `countries` (3), `customers` (10), `customerTags` (4), `customerTickets` (2), `wallets` (16), `loyalty` (15), `coupons` (13), `bundleOffers` (6), `store` (6), `settings` (5), `webhooks` (7), `app` (5), `blogs` (36)
- **ZidStorefront:** `auth` (10), `products` (8), `reviews` (5), `questions` (2), `categories` (1), `countries` (2), `cart` (20), `account` (15), `blogs` (6), `store` (3)

## All methods

### Zid (258 endpoints)

| Call | HTTP | Path | Endpoint (docs) |
|---|---|---|---|
| `$zid->account->me()` | GET | `/v1/managers/account/me` | [Me](https://docs.zid.sa/me-33664055e0.md) |
| `$zid->account->store()` | GET | `/v1/managers/account/store` | [Store](https://docs.zid.sa/store-33664558e0.md) |
| `$zid->account->branding()` | GET | `/v1/managers/account/store/branding` | [Branding](https://docs.zid.sa/branding-33664604e0.md) |
| `$zid->account->localization()` | GET | `/v1/managers/account/store/localization` | [Localization](https://docs.zid.sa/localization-33664641e0.md) |
| `$zid->account->social()` | GET | `/v1/managers/account/store/social` | [Social](https://docs.zid.sa/social-33664667e0.md) |
| `$zid->account->operations()` | GET | `/v1/managers/account/store/operations` | [Operations](https://docs.zid.sa/operations-33664677e0.md) |
| `$zid->account->business()` | GET | `/v1/managers/account/store/business` | [Business](https://docs.zid.sa/business-33664762e0.md) |
| `$zid->account->profile()` (deprecated) | GET | `/v1/managers/account/profile` | [Retrieve Store Manager Profile](https://docs.zid.sa/get-manager-profile.md) |
| `$zid->orders->listTags()` | GET | `/v1/managers/order/tags` | [List Order Tags](https://docs.zid.sa/list-order-tags-42257648e0.md) |
| `$zid->orders->addTag($orderId)` | POST | `/v1/managers/order/{order}/tags` | [Create Order Tag](https://docs.zid.sa/create-order-tag-42258503e0.md) |
| `$zid->orders->validateDraft()` | POST | `/v1/managers/store/drafts/validate` | [Validate Order Request](https://docs.zid.sa/validate-order-request-36477334e0.md) |
| `$zid->orders->create()` | POST | `/v1/managers/store/drafts` | [Create Order](https://docs.zid.sa/create-order-20612055e0.md) |
| `$zid->orders->changeStatus($orderId)` | POST | `/v1/managers/store/orders/{order-id}/change-order-status` | [Change Order Status](https://docs.zid.sa/update-order-by-id.md) |
| `$zid->orders->addComment($orderId)` | POST | `/v1/managers/store/orders/{order_Id}/add-order-comment` | [Add Order Comment](https://docs.zid.sa/add-order-comment-17440706e0.md) |
| `$zid->orders->view($orderId)` | GET | `/v1/managers/store/orders/{order-id}/view` | [View Order](https://docs.zid.sa/view-order-12479054e0.md) |
| `$zid->orders->list()` · `listAll()` | GET | `/v1/managers/store/orders` | [List Orders](https://docs.zid.sa/list-of-orders.md) |
| `$zid->orders->listCustomStatuses()` | GET | `/v1/managers/store/orders/custom-statuses` | [List Custom Order Statuses](https://docs.zid.sa/list-custom-order-statuses-21565825e0.md) |
| `$zid->orders->saveCustomStatuses()` | POST | `/v1/managers/store/orders/custom-statuses` | [Bulk Create/Update Custom Order Statuses](https://docs.zid.sa/bulk-createupdate-custom-order-statuses-43383656e0.md) |
| `$zid->orders->listCreditNotes($orderId)` | GET | `/v1/managers/store/orders/{order-id}/credit-notes` | [List Order Credit Notes](https://docs.zid.sa/get-order-credit-notes.md) |
| `$zid->orders->highlights()` | GET | `/v1/managers/store/orders/highlights` | [Get Orders Highlights](https://docs.zid.sa/get-orders-highlights-43303435e0.md) |
| `$zid->orders->fulfillmentInventories($orderId)` | GET | `/v1/managers/store/orders/{order}/fulfillment-inventories` | [Order Fulfillment Inventories](https://docs.zid.sa/order-fulfillment-inventories-43306889e0.md) |
| `$zid->reverseOrders->create()` | POST | `/v1/managers/store/reverse-orders` | [Create Reverse Orders](https://docs.zid.sa/create-reverse-orders.md) |
| `$zid->reverseOrders->createWaybill()` | POST | `/v1/managers/store/reverse-orders/waybill` | [Create Reverse Orders Waybill](https://docs.zid.sa/create-reverse-orders-waybill.md) |
| `$zid->reverseOrders->addReason()` | POST | `/v1/managers/store/reverse-orders/reasons` | [Add Reverse Order Reasons](https://docs.zid.sa/add-reverse-order-reasons.md) |
| `$zid->reverseOrders->listReasons()` | GET | `/v1/managers/store/reverse-orders/reasons` | [List Reverse Reasons](https://docs.zid.sa/reverse-order-reasons.md) |
| `$zid->reverseOrders->calculateTotals()` | POST | `/v1/managers/reverse-credit-note/totals` | [Calculate Reverse Totals](https://docs.zid.sa/calculate-reverse-totals-27460874e0.md) |
| `$zid->reverseOrders->createRefund()` | POST | `/v1/managers/store/reverse-orders/refund` | [Create refund for reverse order](https://docs.zid.sa/create-refund-for-reverse-order-27460938e0.md) |
| `$zid->reverseOrders->uploadBankReceipt()` | POST | `/v1/managers/store/reverse-orders/refund/upload-bank-receipt` | [Upload bank transfer receipt](https://docs.zid.sa/upload-bank-transfer-receipt-27461116e0.md) |
| `$zid->reverseOrders->updateProducts()` | PUT | `/v1/managers/store/reverse-orders/products` | [Update return products](https://docs.zid.sa/update-return-products-27461316e0.md) |
| `$zid->reverseOrders->viewOrder($orderId)` | GET | `/v1/managers/store/orders/{orderId}/view-for-return` | [Order Details - View for Return](https://docs.zid.sa/order-details-view-for-return-27774520e0.md) |
| `$zid->abandonedCarts->list()` · `listAll()` | GET | `/v1/managers/store/abandoned-carts` | [List Carts](https://docs.zid.sa/list-abandoned-carts.md) |
| `$zid->abandonedCarts->view($cartId)` | GET | `/v1/managers/store/abandoned-carts/{cart-id}` | [View Cart](https://docs.zid.sa/get-abandoned-cart-details.md) |
| `$zid->abandonedCarts->validateMessages()` | POST | `/v1/managers/store/abandoned-carts/notifications/merchant-validate-messages` | [Validate Abandoned Cart Messages](https://docs.zid.sa/validate-abandoned-cart-messages-42263035e0.md) |
| `$zid->abandonedCarts->sendNotification()` | POST | `/v1/managers/store/abandoned-carts/notifications/send-manually` | [Send Abandoned Cart Notification Manually](https://docs.zid.sa/send-abandoned-cart-notification-manually-42342609e0.md) |
| `$zid->products->create()` | POST | `/v1/products/` | [Create Product](https://docs.zid.sa/create-a-new-product.md) |
| `$zid->products->list()` · `listAll()` | GET | `/v1/products/` | [List Products](https://docs.zid.sa/retrieve-a-list-of-products.md) |
| `$zid->products->view($productId)` | GET | `/v1/products/{product_id}/` | [View Product](https://docs.zid.sa/get-a-product-by-id.md) |
| `$zid->products->settings()` | GET | `/v1/products/settings` | [List Product Settings](https://docs.zid.sa/product-setting.md) |
| `$zid->products->update($productId)` | PATCH | `/v1/products/{product_id}/` | [Update Product](https://docs.zid.sa/update-an-existing-product.md) |
| `$zid->products->bulkUpdate()` | PATCH | `/v1/products/` | [Bulk Update Products](https://docs.zid.sa/bulk-update-product.md) |
| `$zid->products->delete($productId)` | DELETE | `/v1/products/{product_id}/` | [Delete Product](https://docs.zid.sa/delete-a-product.md) |
| `$zid->products->setManualOrder()` | POST | `/v1/products/ordering/` | [Set Manual Product Order](https://docs.zid.sa/set-custom-product-order.md) |
| `$zid->products->resetManualOrder()` | DELETE | `/v1/products/ordering/` | [Reset Manual Product Order](https://docs.zid.sa/reset-manual-sorting-of-all-products.md) |
| `$zid->products->export()` | POST | `/v1/products/export/` | [Email All Products to Store Owner](https://docs.zid.sa/email-all-products-to-store-owner.md) |
| `$zid->products->import()` | POST | `/v1/products/import/` | [Import Products via CSV or xlsx File](https://docs.zid.sa/import-products-via-csv/xlsx-file.md) |
| `$zid->products->addToCategory($productId)` | POST | `/v1/products/{product_id}/categories/` | [Assign Product to Category](https://docs.zid.sa/add-a-product-to-a-certain-category.md) |
| `$zid->products->addToCategories($productId)` | PATCH | `/v1/products/{product_id}/categories/bulk-add/` | [Bulk Assign Products to Category](https://docs.zid.sa/bulk-assign-products-to-category-24155519e0.md) |
| `$zid->products->removeFromCategory($productId, $categoryId)` | DELETE | `/v1/products/{product_id}/categories/{category_id}/` | [Remove Product from Category](https://docs.zid.sa/remove-category-from-product.md) |
| `$zid->variants->create($productId)` | POST | `/v1/products/{product_id}/variants/` | [Create Variants](https://docs.zid.sa/add-product-variants.md) |
| `$zid->customFields->createOption($productId)` | POST | `/v1/products/{product_id}/custom_options_fields/` | [Create Custom Option](https://docs.zid.sa/insert-custom-options-to-a-product.md) |
| `$zid->customFields->updateOption($productId, $customOptionFieldId)` | PUT | `/v1/products/{product_id}/custom_options_fields/{custom_option_field_id}/` | [Update Custom Option](https://docs.zid.sa/update-custom-option-28843617e0.md) |
| `$zid->customFields->deleteOption($productId, $customOptionFieldId)` | DELETE | `/v1/products/{product_id}/custom_options_fields/{custom_option_field_id}/` | [Delete Custom Option Field](https://docs.zid.sa/delete-custom-option-field-28840140e0.md) |
| `$zid->customFields->createInput($productId)` | POST | `/v1/products/{product_id}/custom_user_input_fields/` | [Create Custom Input Field](https://docs.zid.sa/insert-custom-user-input-fields-to-a-product.md) |
| `$zid->customFields->updateInput($productId, $customUserInputFieldId)` | PUT | `/v1/products/{product_id}/custom_user_input_fields/{custom_user_input_field_id}/` | [Update Custom Input Field](https://docs.zid.sa/update-custom-input-field-31168163e0.md) |
| `$zid->customFields->deleteInput($productId, $customUserInputFieldId)` | DELETE | `/v1/products/{product_id}/custom_user_input_fields/{custom_user_input_field_id}/` | [Delete Custom Input Field](https://docs.zid.sa/delete-custom-input-field-31170264e0.md) |
| `$zid->images->list($productId)` · `listAll()` | GET | `/v1/products/{product_id}/images/` | [List Images](https://docs.zid.sa/get-list-of-images-of-a-product.md) |
| `$zid->images->upload($productId)` | POST | `/v1/products/{product_id}/images/` | [Upload Image](https://docs.zid.sa/add-image-to-a-product.md) |
| `$zid->images->updateOrder($productId, $imageId)` | PATCH | `/v1/products/{product_id}/images/{Image-Id}/` | [Update Image Order](https://docs.zid.sa/update-a-product-image-order.md) |
| `$zid->images->delete($productId, $imageId)` | DELETE | `/v1/products/{product_id}/images/{Image-Id}/` | [Delete Image](https://docs.zid.sa/delete-a-product-image.md) |
| `$zid->stock->list($productId)` · `listAll()` | GET | `/v1/products/{product_id}/stocks/` | [List Product Stock Records](https://docs.zid.sa/list-product-stocks.md) |
| `$zid->stock->view($productId, $stockId)` | GET | `/v1/products/{product_id}/stocks/{stock_id}/` | [Retrieve Product Stock](https://docs.zid.sa/get-product-stock-by-id.md) |
| `$zid->stock->create($productId)` | POST | `/v1/products/{product_id}/stocks/` | [Create Product Stock](https://docs.zid.sa/add-product-stock.md) |
| `$zid->stock->update($productId, $stockId)` | PATCH | `/v1/products/{product_id}/stocks/{stock_id}/` | [Update Product Stock](https://docs.zid.sa/update-single-product-stock.md) |
| `$zid->stock->bulkUpdate($productId)` | PATCH | `/v1/products/{product_id}/stocks/` | [Bulk Update Product Stock Records](https://docs.zid.sa/bulk-update-product-stocks.md) |
| `$zid->attributes->list()` · `listAll()` | GET | `/v1/attributes/` | [List Attributes](https://docs.zid.sa/get-product-attributes.md) |
| `$zid->attributes->view($attributeId)` | GET | `/v1/attributes/{Attribute-Id}/` | [View Attribute](https://docs.zid.sa/retrieve-a-product-attribute.md) |
| `$zid->attributes->create()` | POST | `/v1/attributes/` | [Create Attribute](https://docs.zid.sa/add-a-new-product-attribute.md) |
| `$zid->attributes->update($attributeId)` | PATCH | `/v1/attributes/{Attribute-Id}/` | [Update Attribute](https://docs.zid.sa/update-a-product-attribute.md) |
| `$zid->attributes->delete($attributeId)` | DELETE | `/v1/attributes/{Attribute-Id}/` | [Delete Attribute](https://docs.zid.sa/delete-a-product-attribute.md) |
| `$zid->attributes->listPresets($attributeId)` · `listPresetsAll()` | GET | `/v1/attributes/{Attribute-Id}/presets/` | [List Presets](https://docs.zid.sa/get-attribute-presets.md) |
| `$zid->attributes->createPreset($attributeId)` | POST | `/v1/attributes/{Attribute-Id}/presets/` | [Create Preset](https://docs.zid.sa/create-attribute-preset.md) |
| `$zid->attributes->updatePreset($attributeId, $presetId)` | PATCH | `/v1/attributes/{Attribute-Id}/presets/{Preset-Id}/` | [Update Preset](https://docs.zid.sa/update-attribute-preset.md) |
| `$zid->attributes->deletePreset($attributeId, $presetId)` | DELETE | `/v1/attributes/{Attribute-Id}/presets/{Preset-Id}/` | [Delete Preset](https://docs.zid.sa/delete-an-attribute-preset.md) |
| `$zid->categories->list()` | GET | `/v1/managers/store/categories` | [List Categories](https://docs.zid.sa/get-all-categories.md) |
| `$zid->categories->view($categoryId)` | GET | `/v1/managers/store/categories/{category_id}/view` | [View Category](https://docs.zid.sa/get-single-category-details.md) |
| `$zid->categories->create()` | POST | `/v1/managers/store/categories/add` | [Create Category](https://docs.zid.sa/create-store-category.md) |
| `$zid->categories->createSubcategory()` | POST | `/v1/managers/store/categories/add` | [Create Subcategory](https://docs.zid.sa/create-subcategory-20319945e0.md) |
| `$zid->categories->updateLegacy($categoryId)` | POST | `/v1/managers/store/categories/{category_id}/update` | [Update Category (legacy)](https://docs.zid.sa/update-a-store-category.md) |
| `$zid->categories->update($categoryId)` | PUT | `/v1/managers/store/categories/{category}/update` | [Update Category](https://docs.zid.sa/update-category-43301187e0.md) |
| `$zid->categories->publish($categoryId)` | PUT | `/v1/managers/store/categories/{category_id}/publishing` | [Publish Category](https://docs.zid.sa/publish/unpublish-a-category.md) |
| `$zid->categories->detachAllProducts($categoryId)` | DELETE | `/v1/managers/store/categories/{category_id}/products/delete` | [Detach Category from All Products](https://docs.zid.sa/detach-category-from-all-products.md) |
| `$zid->categories->setNesting()` | POST | `/v1/managers/store/categories/nesting` | [Set Categories Nesting](https://docs.zid.sa/set-categories-nesting-42347136e0.md) |
| `$zid->categories->delete($categoryId)` | DELETE | `/v1/managers/store/categories/{category}/delete` | [Delete Category](https://docs.zid.sa/delete-category-42349108e0.md) |
| `$zid->categories->uploadImage($categoryId)` | POST | `/v1/managers/store/categories/{category}/image/upload` | [Upload Category Image](https://docs.zid.sa/upload-category-image-43300538e0.md) |
| `$zid->categories->deleteImage($categoryId)` | DELETE | `/v1/managers/store/categories/{category}/image/delete` | [Delete Category Image](https://docs.zid.sa/delete-category-image-43300238e0.md) |
| `$zid->categories->uploadCoverImage($categoryId)` | POST | `/v1/managers/store/categories/{category}/cover-image/upload` | [Upload Category Cover Image](https://docs.zid.sa/upload-category-cover-image-42348493e0.md) |
| `$zid->categories->deleteCoverImage($categoryId)` | DELETE | `/v1/managers/store/categories/{category}/cover-image/delete` | [Delete Category Cover Image](https://docs.zid.sa/delete-category-cover-image-42347793e0.md) |
| `$zid->vouchers->list($productId)` · `listAll()` | GET | `/v1/products/{product_id}/vouchers/` | [List Vouchers](https://docs.zid.sa/product-vouchers.md) |
| `$zid->vouchers->listForOrder($orderId)` · `listForOrderAll()` | GET | `/v1/order-vouchers/{order_id}/` | [Order Vouchers](https://docs.zid.sa/order-voucher.md) |
| `$zid->vouchers->create($productId)` | POST | `/v1/products/{product_id}/vouchers/` | [Create Voucher](https://docs.zid.sa/add-product-voucher.md) |
| `$zid->vouchers->import($productId)` | POST | `/v1/products/{product_id}/vouchers/import/` | [Import Vouchers](https://docs.zid.sa/import-vouchers.md) |
| `$zid->vouchers->export($productId)` | POST | `/v1/products/{product_id}/vouchers/export/` | [Export Vouchers](https://docs.zid.sa/export-vouchers.md) |
| `$zid->vouchers->update($productId, $voucherId)` | PATCH | `/v1/products/{product_id}/vouchers/{voucher_id}` | [Update Voucher](https://docs.zid.sa/update-product-voucher.md) |
| `$zid->vouchers->delete($productId, $voucherId)` | DELETE | `/v1/products/{product_id}/vouchers/{voucher_id}/` | [Remove Voucher](https://docs.zid.sa/remove-product-voucher.md) |
| `$zid->downloadables->createProduct()` | POST | `/v1/products/` | [Create Downloadable Product](https://docs.zid.sa/create-downloadable-product-11395331e0.md) |
| `$zid->downloadables->generateUploadUrl($productId)` | POST | `/v1/products/{product-id}/downloadables/generate-s3-presigned-url/` | [Generate Upload URL](https://docs.zid.sa/generate-upload-url-11396021e0.md) |
| `$zid->downloadables->create($productId)` | POST | `/v1/products/{product-id}/downloadables/ ✱` | [Create Product Downloadable](https://docs.zid.sa/create-product-downloadable-11447610e0.md) |
| `$zid->downloadables->list($productId)` · `listAll()` | GET | `/v1/products/{product-id}/downloadables/` | [Get Product Downloadables](https://docs.zid.sa/get-product-downloadables-11448025e0.md) |
| `$zid->downloadables->delete($productId, $downloadableId)` | DELETE | `/v1/products/{product-id}/downloadables/{downloadable-id} ✱` | [Delete Product Downloadable](https://docs.zid.sa/delete-product-downloadable-11448608e0.md) |
| `$zid->downloadables->listLibrary()` · `listLibraryAll()` | GET | `/v1/downloadables-library/` | [List Store Downloadables](https://docs.zid.sa/list-store-downloadables-11768448e0.md) |
| `$zid->downloadables->addToLibrary()` | POST | `/v1/downloadables-library/` | [Create Store Downloadable](https://docs.zid.sa/create-store-downloadable-11830245e0.md) |
| `$zid->downloadables->deleteFromLibrary($downloadableId)` | DELETE | `/v1/downloadables-library/{id}/` | [Delete Store Downloadable](https://docs.zid.sa/delete-store-downloadable-11830637e0.md) |
| `$zid->brands->list()` · `listAll()` | GET | `/v2/products/brands` | [List Brands](https://docs.zid.sa/list-brands-43653974e0.md) |
| `$zid->brands->view($brandId)` | GET | `/v2/products/brands/{id}` | [Single Brand](https://docs.zid.sa/single-brand-43655990e0.md) |
| `$zid->badges->list()` | GET | `/v1/badges/` | [List Badges](https://docs.zid.sa/product-badge.md) |
| `$zid->reviews->list($type)` · `listAll()` | GET | `/v1/managers/store/reviews/{type}` | [List Reviews](https://docs.zid.sa/list-reviews-10488550e0.md) |
| `$zid->reviews->count($status)` | GET | `/v1/managers/store/reviews/count/{status}` | [Count Reviews](https://docs.zid.sa/new-reviews-total.md) |
| `$zid->questions->list($productId)` | GET | `/v1/products/{product_id}/questions` | [List Product Questions](https://docs.zid.sa/get-all-questions.md) |
| `$zid->questions->create($productId)` | POST | `/v1/products/{product_id}/questions` | [Create Product Question](https://docs.zid.sa/create-question.md) |
| `$zid->questions->update($productId, $questionId)` | PATCH | `/v1/products/{product_id}/questions/{question_id}` | [Update Product Question](https://docs.zid.sa/update-question.md) |
| `$zid->questions->delete($productId, $questionId)` | DELETE | `/v1/products/{product_id}/questions/{question_id} ✱` | [Delete Product Question](https://docs.zid.sa/delete-question.md) |
| `$zid->questions->listAnswers($productId, $questionId)` · `listAnswersAll()` | GET | `/v1/products/{product_id}/questions/{question_id}/answers` | [Retrieve Product Answer](https://docs.zid.sa/get-answer.md) |
| `$zid->questions->listAnswersByQuestion($questionId)` | GET | `/v1/products/questions/{question_id}/answers` | [List Answers for Question](https://docs.zid.sa/list-question-answers.md) |
| `$zid->questions->createAnswer($productId, $questionId)` | POST | `/v1/products/{product_id}/questions/{question_id}/answers` | [Create Product Answer](https://docs.zid.sa/create-answer.md) |
| `$zid->questions->updateAnswer($productId, $questionId, $answerId)` | PATCH | `/v1/products/{product_id}/questions/{question_id}/answers/{answer_id}` | [Update Product Answer](https://docs.zid.sa/update-answer.md) |
| `$zid->questions->deleteAnswer($productId, $questionId, $answerId)` | DELETE | `/v1/products/{product_id}/questions/{question_id}/answers/{answer_id} ✱` | [Delete Product Answer](https://docs.zid.sa/delete-answer.md) |
| `$zid->questions->listForStore()` · `listForStoreAll()` | GET | `/v1/questions/` | [List Store Product Questions](https://docs.zid.sa/list-store-product-questions-43309818e0.md) |
| `$zid->notifications->list()` · `listAll()` | GET | `/v1/products/notifications/` | [List Notifications](https://docs.zid.sa/list-availability-notifications.md) |
| `$zid->notifications->create($productId)` | POST | `/v1/products/{product_id}/notifications/` | [Create Notification](https://docs.zid.sa/add-availability-notification.md) |
| `$zid->notifications->send()` | POST | `/v1/products/notifications/send/` | [Send Notification Email](https://docs.zid.sa/manually-send-availability-notification-email.md) |
| `$zid->notifications->export()` | POST | `/v1/products/notifications/export/` | [Export Notifications](https://docs.zid.sa/export-availability-notifications.md) |
| `$zid->notifications->stats()` | GET | `/v1/products/notifications/stats/` | [Notification Stats](https://docs.zid.sa/availability-notification-stats.md) |
| `$zid->notifications->settings()` | GET | `/v1/products/notifications/settings/` | [Notification Settings](https://docs.zid.sa/availability-notifications-settings.md) |
| `$zid->notifications->updateSettings()` | POST | `/v1/products/notifications/settings/` | [Update Settings](https://docs.zid.sa/save-availability-notifications-settings.md) |
| `$zid->inventories->list()` · `listAll()` | GET | `/v1/locations/` | [List Locations](https://docs.zid.sa/list-store-locations.md) |
| `$zid->inventories->create()` | POST | `/v1/locations/` | [Create Location](https://docs.zid.sa/add-a-new-location.md) |
| `$zid->inventories->view($locationId)` | GET | `/v1/locations/{location_id}/` | [View Location](https://docs.zid.sa/get-store-location-by-id.md) |
| `$zid->inventories->update($locationId)` | PATCH | `/v1/locations/{location_id}/` | [Update Location](https://docs.zid.sa/update-a-location-by-id.md) |
| `$zid->inventories->updateStock($locationId)` | POST | `/v1/locations/{location_id}/stock-update/` | [Update Product Stock for Location](https://docs.zid.sa/update-product-stock-for-location-14477202e0.md) |
| `$zid->shipping->listMethods()` | GET | `/v1/managers/store/delivery-options` | [List Store Shipping Methods](https://docs.zid.sa/list-store-delivery-options.md) |
| `$zid->countries->list()` | GET | `/v1/settings/countries` | [List Countries](https://docs.zid.sa/countries-list.md) |
| `$zid->countries->listCities($countryId)` | GET | `/v1/managers/cities/by-country-id/{country_id}` | [List Cities for Country](https://docs.zid.sa/retrieve-cities-by-country-id.md) |
| `$zid->countries->listOperating()` | GET | `/v1/managers/countries` | [List Store Operating Countries](https://docs.zid.sa/retrieve-store-operating-countries.md) |
| `$zid->customers->list()` · `listAll()` | GET | `/v1/managers/store/customers` | [List Customers](https://docs.zid.sa/list-of-customers.md) |
| `$zid->customers->view($customerId)` | GET | `/v1/managers/store/customers/{customer_id}` | [View Customer](https://docs.zid.sa/get-customer-by-id.md) |
| `$zid->customers->listPrimary()` · `listPrimaryAll()` | GET | `/v1/managers/store/customers/primary-data-list` | [Primary Customer List](https://docs.zid.sa/primary-customer-list-35928051e0.md) |
| `$zid->customers->findByPhone($phone)` | GET | `/v1/managers/store/customers/by-phone/{customerPhone}` | [Find Customer By Phone Number](https://docs.zid.sa/find-customer-by-phone-number-35930862e0.md) |
| `$zid->customers->profile($customerId)` | GET | `/v1/managers/store/customers/{customerId}/profile` | [Customer Profile](https://docs.zid.sa/customer-profile-35966733e0.md) |
| `$zid->customers->create()` | POST | `/v1/managers/store/customers` | [Add Customer](https://docs.zid.sa/add-customer-35822570e0.md) |
| `$zid->customers->update($customerId)` | PUT | `/v1/managers/store/customers/{customerId}` | [Update Customer](https://docs.zid.sa/update-customer-35883566e0.md) |
| `$zid->customers->delete($customerId)` | DELETE | `/v1/managers/store/customers/{customer_id}` | [Delete Customer](https://docs.zid.sa/delete-customer-35888658e0.md) |
| `$zid->customers->createBulk()` | POST | `/v1/managers/store/customers/bulk` | [Add Bulk Customers](https://docs.zid.sa/add-bulk-customers-35887214e0.md) |
| `$zid->customers->import()` | POST | `/v1/managers/store/customers/import` | [Import Customers](https://docs.zid.sa/import-customers-35889638e0.md) |
| `$zid->customerTags->list()` | GET | `/v1/managers/store/customer-tags` | [List Customer Tags](https://docs.zid.sa/list-customer-tags-35929844e0.md) |
| `$zid->customerTags->add($customerId)` | POST | `/v1/managers/store/customers/{customerId}/tags` | [Add Customer Tag](https://docs.zid.sa/add-customer-tag-35929922e0.md) |
| `$zid->customerTags->replace($customerId)` | PUT | `/v1/managers/store/customers/{customerId}/tags` | [Update Customer Tag](https://docs.zid.sa/%D9%92update-customer-tag-35930812e0.md) |
| `$zid->customerTags->delete($customerId, $tagId)` | DELETE | `/v1/managers/store/customers/{customerId}/tags/{tagId}` | [Delete Customer Tag](https://docs.zid.sa/delete-customer-tag-35930549e0.md) |
| `$zid->customerTickets->list()` · `listAll()` | GET | `/v1/customer-portal-tickets/` | [List Customer Portal Tickets](https://docs.zid.sa/list-customer-portal-tickets-43307861e0.md) |
| `$zid->customerTickets->view($ticketId)` | GET | `/v1/customer-portal-tickets/{pk}/` | [Customer Portal Ticket Detail](https://docs.zid.sa/customer-portal-ticket-detail-43308350e0.md) |
| `$zid->wallets->list()` · `listAll()` | GET | `/v1/customer-wallets/customers/` | [List Customer Wallets](https://docs.zid.sa/list-customer-wallets-42874798e0.md) |
| `$zid->wallets->balance($customerId)` | GET | `/v1/customer-wallets/customers/{customer_id}/balance/ ✱` | [Get Customer Wallet Balance](https://docs.zid.sa/get-customer-wallet-balance-42917483e0.md) |
| `$zid->wallets->transactions($customerId)` · `transactionsAll()` | GET | `/v1/customer-wallets/customers/{customer_id}/transactions/` | [Customer Wallet Transactions](https://docs.zid.sa/customer-wallet-transactions-42920535e0.md) |
| `$zid->wallets->pendingCashbacks($customerId)` · `pendingCashbacksAll()` | GET | `/v1/customer-wallets/customers/{customer_id}/pending-cashbacks/` | [Customer Pending Cashbacks](https://docs.zid.sa/customer-pending-cashbacks-42920385e0.md) |
| `$zid->wallets->credit($customerId)` | POST | `/v1/customer-wallets/customers/{customer_id}/credit/` | [Credit Customer Wallet](https://docs.zid.sa/credit-customer-wallet-42917653e0.md) |
| `$zid->wallets->debit($customerId)` | POST | `/v1/customer-wallets/customers/{customer_id}/debit/` | [Debit Customer Wallet](https://docs.zid.sa/debit-customer-wallet-42920261e0.md) |
| `$zid->wallets->bulkCredit()` | POST | `/v1/customer-wallets/customers/bulk-credit/` | [Bulk Credit Customer Wallets](https://docs.zid.sa/bulk-credit-customer-wallets-42894611e0.md) |
| `$zid->wallets->bulkDebit()` | POST | `/v1/customer-wallets/customers/bulk-debit/` | [Bulk Debit Customer Wallets](https://docs.zid.sa/bulk-debit-customer-wallets-42900852e0.md) |
| `$zid->wallets->export()` | POST | `/v1/customer-wallets/customers/export/` | [Export Customer Wallets](https://docs.zid.sa/export-customer-wallets-42917435e0.md) |
| `$zid->wallets->analytics()` | GET | `/v1/customer-wallets/analytics/` | [Get Wallet Analytics](https://docs.zid.sa/get-wallet-analytics-42867592e0.md) |
| `$zid->wallets->analyticsByRule()` | GET | `/v1/customer-wallets/analytics/by-rule/` | [Get Wallet Analytics by Rule](https://docs.zid.sa/get-wallet-analytics-by-rule-42868309e0.md) |
| `$zid->wallets->listCashbackRules()` · `listCashbackRulesAll()` | GET | `/v1/customer-wallets/cashback-rules/` | [List Cashback Rules](https://docs.zid.sa/list-cashback-rules-42655942e0.md) |
| `$zid->wallets->createCashbackRule()` | POST | `/v1/customer-wallets/cashback-rules/` | [Create Cashback Rule](https://docs.zid.sa/create-cashback-rule-42661790e0.md) |
| `$zid->wallets->viewCashbackRule($ruleId)` | GET | `/v1/customer-wallets/cashback-rules/{id}/` | [Retrieve Cashback Rule](https://docs.zid.sa/retrieve-cashback-rule-42662364e0.md) |
| `$zid->wallets->updateCashbackRule($ruleId)` | PUT | `/v1/customer-wallets/cashback-rules/{id}/` | [Update Cashback Rule](https://docs.zid.sa/update-cashback-rule-42662465e0.md) |
| `$zid->wallets->deleteCashbackRule($ruleId)` | DELETE | `/v1/customer-wallets/cashback-rules/{id}/` | [Delete Cashback Rule](https://docs.zid.sa/delete-cashback-rule-42662863e0.md) |
| `$zid->loyalty->status()` | GET | `/v1/managers/loyalty-program/loyalty-status` | [Loyalty Program Status](https://docs.zid.sa/loyalty-status.md) |
| `$zid->loyalty->details()` | GET | `/v1/managers/loyalty-program/list-data` | [Loyalty Program Details](https://docs.zid.sa/list-data.md) |
| `$zid->loyalty->info()` | GET | `/v1/managers/store/loyalty-program-info` | [Loyalty Program Info](https://docs.zid.sa/info-page-managers.md) |
| `$zid->loyalty->settings()` | GET | `/v1/managers/loyalty-program/settings` | [Loyalty Program Settings](https://docs.zid.sa/loyalty-program-settings-42255860e0.md) |
| `$zid->loyalty->analytics()` | GET | `/v1/managers/loyalty-program/analytics` | [Loyalty Program Analytics](https://docs.zid.sa/loyalty-program-analytics-42255351e0.md) |
| `$zid->loyalty->activate()` | POST | `/v1/managers/loyalty-program/activation` | [Activate Loyalty Program](https://docs.zid.sa/loyalty-program-activation.md) |
| `$zid->loyalty->customerSummary()` | GET | `/v1/managers/loyalty-program/customers/details` | [Customer Loyalty Summary](https://docs.zid.sa/show-loyalty-points-infor-for-specific-customer.md) |
| `$zid->loyalty->pointsHistory($customerId)` | GET | `/v1/managers/loyalty-program/points-history/{customer-id}` | [Customer Points History](https://docs.zid.sa/customer-points-history.md) |
| `$zid->loyalty->adjustPoints()` | POST | `/v1/managers/loyalty-program/customers/adjust-customer-points` | [Adjust Customer Points](https://docs.zid.sa/adjust-customer-points.md) |
| `$zid->loyalty->setPointsExpiration()` | POST | `/v1/managers/loyalty-program/points-expiration` | [Set Points Expiration Rules](https://docs.zid.sa/set-points-expiration.md) |
| `$zid->loyalty->updateCollectionRule()` | POST | `/v1/managers/loyalty-program/points-collection/update` | [Update Cashback Rule (Loyalty points collection)](https://docs.zid.sa/cashback-rule-method-update.md) |
| `$zid->loyalty->createRedemptionMethod()` | POST | `/v1/managers/loyalty-program/points-redemption` | [Create Points Redemption Method](https://docs.zid.sa/add-points-redemption-method.md) |
| `$zid->loyalty->updateRedemptionMethod()` | POST | `/v1/managers/loyalty-program/points-redemption/update` | [Update Points Redemption Method](https://docs.zid.sa/update-points-redemption-method.md) |
| `$zid->loyalty->deleteRedemptionMethod()` | POST | `/v1/managers/loyalty-program/points-redemption/delete` | [Delete Points Redemption Method](https://docs.zid.sa/delete-points-redemption-method.md) |
| `$zid->loyalty->updateRedemptionMethodStatus()` | PUT | `/v1/managers/loyalty-program/points-redemption/update-status` | [Update Redemption Method Status](https://docs.zid.sa/toggle-redemption-method-status.md) |
| `$zid->coupons->list()` · `listAll()` | GET | `/v1/managers/store/coupons` | [List Coupons](https://docs.zid.sa/list-coupons-13955120e0.md) |
| `$zid->coupons->view($couponId)` | GET | `/v1/managers/store/coupons/{coupon-id}/view` | [View Coupon](https://docs.zid.sa/view-coupon-13955212e0.md) |
| `$zid->coupons->create()` | POST | `/v1/managers/store/coupons/add` | [Create Coupon](https://docs.zid.sa/create-coupon-37900159e0.md) |
| `$zid->coupons->update($couponId)` | POST | `/v1/managers/store/coupons/{coupon-id}/update` | [Update Coupon](https://docs.zid.sa/update-coupon-13940921e0.md) |
| `$zid->coupons->delete($couponId)` | DELETE | `/v1/managers/store/coupons/{coupon-id}` | [Delete Coupon](https://docs.zid.sa/delete-coupon-13941160e0.md) |
| `$zid->coupons->duplicate($couponId)` | POST | `/v1/managers/store/coupons/{coupon-id}/duplicate` | [Duplicate Coupon](https://docs.zid.sa/duplicate-coupon-37832868e0.md) |
| `$zid->coupons->updateNote($couponId)` | PUT | `/v1/managers/store/coupon/{coupon-id}/note` | [Update Coupon Note](https://docs.zid.sa/update-coupon-note-37832909e0.md) |
| `$zid->coupons->updateStatus($couponId)` | PUT | `/v1/managers/store/coupon/{coupon-id}/status` | [Update Coupon Status](https://docs.zid.sa/update-coupon-status-37832874e0.md) |
| `$zid->coupons->generateBulk()` | POST | `/v1/managers/store/coupons/bulk-add` | [Generate Bulk Coupons](https://docs.zid.sa/generate-bulk-coupons-37832864e0.md) |
| `$zid->coupons->bulkDuplicate()` | POST | `/v1/managers/store/coupons/duplicate` | [Duplicate Bulk Coupons](https://docs.zid.sa/duplicate-bulk-coupons-37832865e0.md) |
| `$zid->coupons->bulkUpdate()` | PUT | `/v1/managers/store/coupons/bulk-update` | [Update Bulk Coupons](https://docs.zid.sa/update-bulk-coupons-37832870e0.md) |
| `$zid->coupons->bulkUpdateStatus()` | PUT | `/v1/managers/store/coupons/status` | [Update Bulk Coupons Status](https://docs.zid.sa/update-bulk-coupons-status-37832904e0.md) |
| `$zid->coupons->bulkDelete()` | DELETE | `/v1/managers/store/coupons` | [Delete Bulk Coupons](https://docs.zid.sa/delete-bulk-coupons-37832964e0.md) |
| `$zid->bundleOffers->list()` · `listAll()` | GET | `/v1/managers/store/discounts/bundle-offers` | [List Bundle Offers](https://docs.zid.sa/retrieve-all-bundle-offers.md) |
| `$zid->bundleOffers->view($bundleOfferId)` | GET | `/v1/managers/store/discounts/bundle-offers/{bundleOfferId}` | [View Bundle Offer](https://docs.zid.sa/view-bundle-offer-38990145e0.md) |
| `$zid->bundleOffers->create()` | POST | `/v1/managers/store/discounts/bundle-offers` | [Create Bundle Offer](https://docs.zid.sa/create-bundle-offer-42028578e0.md) |
| `$zid->bundleOffers->update($bundleOfferId)` | PUT | `/v1/managers/store/discounts/bundle-offers/{discountRule}` | [Update Bundle Offer](https://docs.zid.sa/update-bundle-offer-42028606e0.md) |
| `$zid->bundleOffers->delete($bundleOfferId)` | DELETE | `/v1/managers/store/discounts/bundle-offers/{discountRule}` | [Delete Bundle Offer](https://docs.zid.sa/delete-bundle-offer-42028616e0.md) |
| `$zid->bundleOffers->bulkDelete()` | DELETE | `/v1/managers/store/discounts/bundle-offers/` | [Bulk Delete Bundle Offers](https://docs.zid.sa/bulk-delete-bundle-offers-42028623e0.md) |
| `$zid->store->uploadLogo($lang)` | POST | `/v1/managers/store/logo/{lang}` | [Upload Logo Image](https://docs.zid.sa/upload-logo-image-35820591e0.md) |
| `$zid->store->deleteLogo()` | DELETE | `/v1/managers/store/logo` | [Delete Logo Image](https://docs.zid.sa/delete-logo-image-35821323e0.md) |
| `$zid->store->uploadIcon()` | POST | `/v1/managers/store/icon` | [Upload Icon Image](https://docs.zid.sa/upload-icon-image-35821465e0.md) |
| `$zid->store->deleteIcon()` | DELETE | `/v1/managers/store/icon` | [Delete Icon Image](https://docs.zid.sa/delete-icon-image-35821474e0.md) |
| `$zid->store->uploadCover()` | POST | `/v1/managers/store/cover` | [Upload Cover Image](https://docs.zid.sa/upload-cover-image-35821481e0.md) |
| `$zid->store->deleteCover()` | DELETE | `/v1/managers/store/cover` | [Delete Cover Image](https://docs.zid.sa/delete-cover-image-35821483e0.md) |
| `$zid->settings->vat()` | GET | `/v1/managers/store/third-party/vat` | [Retrieve VAT Settings](https://docs.zid.sa/get-vat-settings.md) |
| `$zid->settings->paymentMethods()` | GET | `/v1/managers/store/payment-methods` | [List Payment Methods](https://docs.zid.sa/list-of-payment-method.md) |
| `$zid->settings->paymentOptions()` | GET | `/v1/managers/store/payment-options` | [Get Payment Options](https://docs.zid.sa/get-payment-options-43307434e0.md) |
| `$zid->settings->oneSignal()` | GET | `/v1/managers/store/settings/one-signal` | [OneSignal Store Settings](https://docs.zid.sa/onesignal-store-settings-39420053e0.md) |
| `$zid->settings->saveOneSignal()` | POST | `/v1/managers/store/settings/one-signal` | [Create or Update OneSignal Store Settings](https://docs.zid.sa/create-or-update-onesignal-store-settings-39429264e0.md) |
| `$zid->webhooks->create()` | POST | `/v1/managers/webhooks` | [Create Webhook](https://docs.zid.sa/create-a-webhook.md) |
| `$zid->webhooks->list()` | GET | `/v1/managers/webhooks` | [List Webhooks](https://docs.zid.sa/list-of-webhooks.md) |
| `$zid->webhooks->delete()` | DELETE | `/v1/managers/webhooks` | [Delete Webhook (by original_id)](https://docs.zid.sa/delete-a-webhook-by-original-id.md) |
| `$zid->webhooks->deleteBySubscriber($subscriber)` (deprecated) | DELETE | `/v1/managers/webhooks/subscribers/{subscriber}` | [Delete Webhook By subscriber](https://docs.zid.sa/delete-a-webhook-by-subscriber.md) |
| `$zid->webhooks->healthSummary()` | GET | `/v1/managers/webhooks/health-summary` | [Health Summary](https://docs.zid.sa/health-summary-37247358e0.md) |
| `$zid->webhooks->listBroken()` | GET | `/v1/managers/webhooks/broken` | [Broken Webhooks](https://docs.zid.sa/broken-webhooks-37378513e0.md) |
| `$zid->webhooks->recoverBroken()` | POST | `/v1/managers/webhooks/broken/recover` | [Recover Broken Webhooks](https://docs.zid.sa/recover-broken-webhooks-37378520e0.md) |
| `$zid->app->subscription()` | GET | `/v1/market/app/subscription` | [Subscription Details](https://docs.zid.sa/app-subscription-details.md) |
| `$zid->app->addonPurchases()` · `addonPurchasesAll()` | GET | `/v1/managers/market/addons/purchases` | [List Add-on Purchases](https://docs.zid.sa/add-on-purchases-46829438e0.md) |
| `$zid->app->updateUsageCharges()` | POST | `/v1/managers/market/apps/plans/subscription-charge` | [Update Usage-Based Charges](https://docs.zid.sa/update-usage-based-charges-13896680e0.md) |
| `$zid->app->registerEmbeddedToken()` | POST | `/v1/managers/embedded-apps-token` | [Register Embedded Apps Token](https://docs.zid.sa/embedded-apps-2168216m0.md) |
| `$zid->app->deleteEmbeddedToken()` | DELETE | `/v1/managers/embedded-apps-token` | [Delete Embedded Apps Token](https://docs.zid.sa/embedded-apps-2168216m0.md) |
| `$zid->blogs->settings()` | GET | `/v2/blogs/settings/` | [List blog settings](https://docs.zid.sa/list-38273348e0.md) |
| `$zid->blogs->saveSettings()` | POST | `/v2/blogs/settings/` | [Create blog settings](https://docs.zid.sa/create-38273347e0.md) |
| `$zid->blogs->listPosts()` · `listPostsAll()` | GET | `/v2/blogs/posts/` | [List blog posts](https://docs.zid.sa/list-38273360e0.md) |
| `$zid->blogs->createPost()` | POST | `/v2/blogs/posts/` | [Create blog post](https://docs.zid.sa/create-38273359e0.md) |
| `$zid->blogs->viewPost($postId)` | GET | `/v2/blogs/posts/{postId}/` | [Retrieve blog post](https://docs.zid.sa/retrieve-38273363e0.md) |
| `$zid->blogs->updatePost($postId)` | PATCH | `/v2/blogs/posts/{postId}/` | [Update blog post (partial)](https://docs.zid.sa/partial-update-38273362e0.md) |
| `$zid->blogs->deletePost($postId)` | DELETE | `/v2/blogs/posts/{postId}/` | [Delete blog post](https://docs.zid.sa/destroy-38273361e0.md) |
| `$zid->blogs->archivePost($postId)` | POST | `/v2/blogs/posts/{postId}/archive/` | [Archive blog post](https://docs.zid.sa/archive-38273364e0.md) |
| `$zid->blogs->publishPost($postId)` | POST | `/v2/blogs/posts/{postId}/publish/` | [Publish blog post](https://docs.zid.sa/publish-38273365e0.md) |
| `$zid->blogs->bulkArchivePosts()` | POST | `/v2/blogs/posts/bulk-archive/` | [Bulk archive blog posts](https://docs.zid.sa/bulk-archive-38273366e0.md) |
| `$zid->blogs->bulkPublishPosts()` | POST | `/v2/blogs/posts/bulk-publish/` | [Bulk publish blog posts](https://docs.zid.sa/bulk-publish-38273368e0.md) |
| `$zid->blogs->bulkDeletePosts()` | POST | `/v2/blogs/posts/bulk-delete/` | [Bulk delete blog posts](https://docs.zid.sa/bulk-delete-38273367e0.md) |
| `$zid->blogs->exportPosts()` | GET | `/v2/blogs/posts/export/` | [Export blog posts](https://docs.zid.sa/export-posts-38273369e0.md) |
| `$zid->blogs->postsImportTemplate()` | GET | `/v2/blogs/posts/import-template/` | [Get blog posts import template](https://docs.zid.sa/import-template-38273371e0.md) |
| `$zid->blogs->importPosts()` | POST | `/v2/blogs/posts/import/` | [Import blog posts](https://docs.zid.sa/import-posts-38273370e0.md) |
| `$zid->blogs->listPostMedia($postId)` | GET | `/v2/blogs/posts/{postId}/media/` | [List post media](https://docs.zid.sa/list-38273373e0.md) |
| `$zid->blogs->createPostMedia($postId)` | POST | `/v2/blogs/posts/{postId}/media/` | [Create post media](https://docs.zid.sa/create-38273372e0.md) |
| `$zid->blogs->deletePostMedia($postId, $mediaId)` | DELETE | `/v2/blogs/posts/{postId}/media/{mediaId}/` | [Delete post media](https://docs.zid.sa/destroy-38273374e0.md) |
| `$zid->blogs->listCategories()` · `listCategoriesAll()` | GET | `/v2/blogs/categories/` | [List blog categories](https://docs.zid.sa/list-38273350e0.md) |
| `$zid->blogs->createCategory()` | POST | `/v2/blogs/categories/` | [Create blog category](https://docs.zid.sa/create-38273349e0.md) |
| `$zid->blogs->viewCategory($categoryId)` | GET | `/v2/blogs/categories/{categoryId}/` | [Retrieve blog category](https://docs.zid.sa/retrieve-38273354e0.md) |
| `$zid->blogs->updateCategory($categoryId)` | PATCH | `/v2/blogs/categories/{categoryId}/` | [Update blog category (partial)](https://docs.zid.sa/partial-update-38273353e0.md) |
| `$zid->blogs->deleteCategory($categoryId)` | DELETE | `/v2/blogs/categories/{categoryId}/` | [Delete blog category](https://docs.zid.sa/destroy-38273352e0.md) |
| `$zid->blogs->bulkActivateCategories()` | POST | `/v2/blogs/categories/bulk-activate/` | [Bulk activate blog categories](https://docs.zid.sa/bulk-activate-38273351e0.md) |
| `$zid->blogs->bulkDeactivateCategories()` | POST | `/v2/blogs/categories/bulk-deactivate/` | [Bulk deactivate blog categories](https://docs.zid.sa/bulk-deactivate-38273357e0.md) |
| `$zid->blogs->bulkDeleteCategories()` | POST | `/v2/blogs/categories/bulk-delete/` | [Bulk delete blog categories](https://docs.zid.sa/bulk-delete-blog-categories-43309841e0.md) |
| `$zid->blogs->addPostsToCategory($categoryId)` | POST | `/v2/blogs/categories/{categoryId}/posts/bulk-add/` | [Bulk add posts to category](https://docs.zid.sa/bulk-add-to-posts-38273355e0.md) |
| `$zid->blogs->removePostsFromCategory($categoryId)` | POST | `/v2/blogs/categories/{categoryId}/posts/bulk-delete/` | [Bulk remove posts from category](https://docs.zid.sa/bulk-remove-from-posts-38273356e0.md) |
| `$zid->blogs->listTags()` · `listTagsAll()` | GET | `/v2/blogs/tags/` | [List blog tags](https://docs.zid.sa/list-38273376e0.md) |
| `$zid->blogs->createTag()` | POST | `/v2/blogs/tags/` | [Create blog tag](https://docs.zid.sa/create-38273375e0.md) |
| `$zid->blogs->viewTag($tagId)` | GET | `/v2/blogs/tags/{tagId}/` | [Retrieve blog tag](https://docs.zid.sa/retrieve-38273379e0.md) |
| `$zid->blogs->updateTag($tagId)` | PATCH | `/v2/blogs/tags/{tagId}/` | [Update blog tag (partial)](https://docs.zid.sa/partial-update-38273378e0.md) |
| `$zid->blogs->deleteTag($tagId)` | DELETE | `/v2/blogs/tags/{tagId}/` | [Delete blog tag](https://docs.zid.sa/destroy-38273377e0.md) |
| `$zid->blogs->bulkDeleteTags()` | POST | `/v2/blogs/tags/bulk-delete/` | [Bulk delete blog tags](https://docs.zid.sa/bulk-delete-tags-38273382e0.md) |
| `$zid->blogs->addPostsToTag($tagId)` | POST | `/v2/blogs/tags/{tagId}/posts/bulk-add/` | [Bulk add posts to tag](https://docs.zid.sa/bulk-add-to-posts-38273380e0.md) |
| `$zid->blogs->removePostsFromTag($tagId)` | POST | `/v2/blogs/tags/{tagId}/posts/bulk-delete/` | [Bulk remove posts from tag](https://docs.zid.sa/bulk-remove-from-posts-38273381e0.md) |

### ZidStorefront (72 endpoints)

| Call | HTTP | Path | Endpoint (docs) |
|---|---|---|---|
| `$storefront->auth->smsLogin()` | POST | `/auth/sms` | [SMS Login](https://docs.zid.sa/sms-login-38265943e0.md) |
| `$storefront->auth->verifySmsLogin()` | POST | `/auth/sms/verify` | [Verify SMS Login](https://docs.zid.sa/verify-sms-login-38267137e0.md) |
| `$storefront->auth->whatsappLogin()` | POST | `/auth/whatsapp` | [WhatsApp Login](https://docs.zid.sa/whatsapp-login-38267317e0.md) |
| `$storefront->auth->verifyWhatsappLogin()` | POST | `/auth/whatsapp/verify` | [Verify WhatsApp Login](https://docs.zid.sa/verify-whatsapp-login-38267356e0.md) |
| `$storefront->auth->emailLogin()` | POST | `/auth/email` | [Email Login](https://docs.zid.sa/email-login-38267924e0.md) |
| `$storefront->auth->verifyEmailLogin()` | POST | `/auth/email/verify` | [Verify Email Login](https://docs.zid.sa/verify-email-login-38268228e0.md) |
| `$storefront->auth->register()` | POST | `/auth/register` | [Register](https://docs.zid.sa/register-38268416e0.md) |
| `$storefront->auth->registerGuest()` | POST | `/auth/register/guest` | [Register Guest](https://docs.zid.sa/register-guest-38268430e0.md) |
| `$storefront->auth->logout()` | POST | `/auth/logout` | [Logout](https://docs.zid.sa/logout-25508912e0.md) |
| `$storefront->auth->loginStatus()` | GET | `/auth/login-status` | [Login Status](https://docs.zid.sa/login-status-38265898e0.md) |
| `$storefront->products->list()` · `listAll()` | GET | `/products` | [List Products](https://docs.zid.sa/list-products-25510175e0.md) |
| `$storefront->products->search()` · `searchAll()` | GET | `/products/search` | [Search Products](https://docs.zid.sa/search-products-25720449e0.md) |
| `$storefront->products->view($slug)` | GET | `/products/{slug}` | [Get Product by Slug](https://docs.zid.sa/get-product-by-slug-25772175e0.md) |
| `$storefront->products->calculateOptionsPrice($productId)` | POST | `/products/{product_id}/options` | [Calculate Product Options Price](https://docs.zid.sa/calculate-product-options-price-25720485e0.md) |
| `$storefront->products->createStockAlert($productId)` | POST | `/products/{product_id}/stock-alerts` | [Notify Product Stock Availability](https://docs.zid.sa/notify-product-stock-availability-25721229e0.md) |
| `$storefront->products->listBundleOffers()` | GET | `/products/bundle-offers` | [Fetch Bundle Offers](https://docs.zid.sa/fetch-bundle-offers-25721848e0.md) |
| `$storefront->products->bundleOffers($productId)` | GET | `/products/{product_id}/bundle-offers` | [Fetch Bundle Offers for a Product](https://docs.zid.sa/fetch-bundle-offers-for-a-product-25721877e0.md) |
| `$storefront->products->selectionGroups($productId)` | GET | `/products/{product_id}/selection-groups` | [Get Selection Groups](https://docs.zid.sa/get-selection-groups-25773150e0.md) |
| `$storefront->reviews->listMine()` | GET | `/products/reviews/me` | [List My Product Reviews](https://docs.zid.sa/list-my-product-reviews-25721999e0.md) |
| `$storefront->reviews->list($productId)` · `listAll()` | GET | `/products/{product_id}/reviews` | [List Product Reviews](https://docs.zid.sa/list-product-reviews-25768213e0.md) |
| `$storefront->reviews->create($productId)` | POST | `/products/{product_id}/reviews` | [Create Product Review](https://docs.zid.sa/create-product-review-25768452e0.md) |
| `$storefront->reviews->update($productId, $reviewId)` | PATCH | `/products/{product_id}/reviews/{review_id}` | [Update Product Review](https://docs.zid.sa/update-product-review-25768971e0.md) |
| `$storefront->reviews->delete($productId, $reviewId)` | DELETE | `/products/{product_id}/reviews/{review_id}` | [Delete Product Review](https://docs.zid.sa/delete-product-review-25770739e0.md) |
| `$storefront->questions->list($productId)` · `listAll()` | GET | `/products/{product_id}/questions` | [List Product Questions](https://docs.zid.sa/list-product-questions-25771715e0.md) |
| `$storefront->questions->create($productId)` | POST | `/products/{product_id}/questions` | [Create Product Question](https://docs.zid.sa/create-product-question-25772112e0.md) |
| `$storefront->categories->list()` | GET | `/categories` | [List Categories](https://docs.zid.sa/list-categories-26082032e0.md) |
| `$storefront->countries->list()` | GET | `/countries` | [Get Countries](https://docs.zid.sa/get-countries-26361856e0.md) |
| `$storefront->countries->listCities($countryId)` | GET | `/countries/{country_id}/cities` | [Get Cities By Country](https://docs.zid.sa/get-cities-by-country-26362508e0.md) |
| `$storefront->cart->get()` | GET | `/cart` | [Get Cart](https://docs.zid.sa/get-cart-26082659e0.md) |
| `$storefront->cart->delete()` | DELETE | `/cart` | [Remove Cart](https://docs.zid.sa/remove-cart-26082674e0.md) |
| `$storefront->cart->duplicate()` | POST | `/cart/clone` | [Duplicate Cart](https://docs.zid.sa/duplicate-cart-26083625e0.md) |
| `$storefront->cart->addItem()` | POST | `/cart/items` | [Add Cart Item](https://docs.zid.sa/add-cart-item-26083895e0.md) |
| `$storefront->cart->clear()` | DELETE | `/cart/items` | [Empty Cart](https://docs.zid.sa/empty-cart-26084007e0.md) |
| `$storefront->cart->updateItem($itemId)` | PATCH | `/cart/items/{item_id}` | [Update Cart Item](https://docs.zid.sa/update-cart-item-26084102e0.md) |
| `$storefront->cart->removeItem($itemId)` | DELETE | `/cart/items/{item_id}` | [Remove Cart Item](https://docs.zid.sa/remove-cart-item-26084145e0.md) |
| `$storefront->cart->uploadFile()` | POST | `/cart/uploads` | [Upload Cart Input Field](https://docs.zid.sa/upload-cart-input-field-26084442e0.md) |
| `$storefront->cart->addGiftCard()` | POST | `/cart/gift-cards` | [Add Gift Card](https://docs.zid.sa/add-gift-card-26257599e0.md) |
| `$storefront->cart->removeGiftCard()` | DELETE | `/cart/gift-cards` | [Remove Gift Card](https://docs.zid.sa/remove-gift-card-26257693e0.md) |
| `$storefront->cart->applyCoupon()` | POST | `/cart/coupons` | [Apply Coupon](https://docs.zid.sa/apply-coupon-26257791e0.md) |
| `$storefront->cart->removeCoupon()` | DELETE | `/cart/coupons` | [Remove Coupon From Cart](https://docs.zid.sa/remove-coupon-from-cart-26257892e0.md) |
| `$storefront->cart->validateCoupon()` | GET | `/cart/coupons/validations` | [Check Coupon Validity](https://docs.zid.sa/check-coupon-validity-26323357e0.md) |
| `$storefront->cart->applyLoyaltyPoints()` | POST | `/cart/loyalty/redemptions` | [Apply Loyalty Points](https://docs.zid.sa/apply-loyalty-points-26323433e0.md) |
| `$storefront->cart->removeLoyaltyPoints()` | DELETE | `/cart/loyalty/redemptions` | [Remove Loyalty Points](https://docs.zid.sa/remove-loyalty-points-26323569e0.md) |
| `$storefront->cart->previewRewardPoints()` | GET | `/cart/loyalty/calculate` | [Preview Rewarded Points](https://docs.zid.sa/preview-rewarded-points-26324000e0.md) |
| `$storefront->cart->loyaltyRedemptionOptions()` | GET | `/cart/loyalty/redemption-options` | [List Redemption Methods for Cart](https://docs.zid.sa/list-redemption-methods-for-cart-26324082e0.md) |
| `$storefront->cart->loyaltyWallet()` · `loyaltyWalletAll()` | GET | `/cart/loyalty/wallet` | [Customer's Loyalty Wallet](https://docs.zid.sa/customers-loyalty-wallet-26324157e0.md) |
| `$storefront->cart->loyaltyBalance()` | GET | `/cart/loyalty/balance` | [Customer's Current Points Balance](https://docs.zid.sa/customers-current-points-balance-26324317e0.md) |
| `$storefront->cart->bankDiscounts()` | GET | `/cart/checkout/bank-discounts` | [List Bank Discounts](https://docs.zid.sa/list-bank-discounts-42100288e0.md) |
| `$storefront->account->get()` | GET | `/account` | [Get Profile](https://docs.zid.sa/get-profile-26363082e0.md) |
| `$storefront->account->update()` | PATCH | `/account` | [Update Customer Profile](https://docs.zid.sa/update-customer-profile-26364098e0.md) |
| `$storefront->account->delete()` | DELETE | `/account` | [Delete Account](https://docs.zid.sa/delete-account-26363588e0.md) |
| `$storefront->account->listAddresses()` | GET | `/account/addresses` | [Get Addresses](https://docs.zid.sa/get-addresses-26572297e0.md) |
| `$storefront->account->createAddress()` | POST | `/account/addresses` | [Create an Address](https://docs.zid.sa/create-an-address-26572341e0.md) |
| `$storefront->account->addressSchema()` | GET | `/account/addresses/schema` | [Get Address Form Schema](https://docs.zid.sa/get-address-form-schema-26761547e0.md) |
| `$storefront->account->viewAddress($addressId)` | GET | `/account/addresses/{address_id}` | [Get an Address by ID](https://docs.zid.sa/get-an-address-by-id-26572450e0.md) |
| `$storefront->account->updateAddress($addressId)` | PATCH | `/account/addresses/{address_id}` | [Update an Existing Address](https://docs.zid.sa/update-an-existing-address-26572838e0.md) |
| `$storefront->account->deleteAddress($addressId)` | DELETE | `/account/addresses/{address_id}` | [Delete Address](https://docs.zid.sa/delete-address-26572970e0.md) |
| `$storefront->account->listOrders()` · `listOrdersAll()` | GET | `/account/orders` | [Get Orders](https://docs.zid.sa/get-orders-26722142e0.md) |
| `$storefront->account->listWishlist()` · `listWishlistAll()` | GET | `/account/wishlists` | [Get Wishlist](https://docs.zid.sa/get-wishlist-26722764e0.md) |
| `$storefront->account->addToWishlist()` | POST | `/account/wishlists` | [Add Products to Wishlist](https://docs.zid.sa/add-products-to-wishlist-26722924e0.md) |
| `$storefront->account->removeFromWishlist($productId)` | DELETE | `/account/wishlists/{product_id}` | [Remove Product from Wishlist](https://docs.zid.sa/remove-product-from-wishlist-26761295e0.md) |
| `$storefront->account->wishlistShareLink()` | GET | `/account/wishlists/share-link` | [Get Shareable Wishlist Link](https://docs.zid.sa/get-shareable-wishlist-link-26722749e0.md) |
| `$storefront->account->purchaseCheck($productId)` | GET | `/account/products/{product_id}/purchase-check` | [Check Product Purchase Status](https://docs.zid.sa/check-product-purchase-status-26761806e0.md) |
| `$storefront->blogs->viewBySlug($slug)` | GET | `/blogs/{slug}` | [Get blog by slug (Vitrin storefront)](https://docs.zid.sa/blogs-26361790e0.md) |
| `$storefront->blogs->listPosts()` · `listPostsAll()` | GET | `/v2/blogs/storefront/posts/` | [List storefront blog posts](https://docs.zid.sa/list-38273383e0.md) |
| `$storefront->blogs->viewPost($postId)` | GET | `/v2/blogs/storefront/posts/{postId}/` | [Retrieve storefront blog post](https://docs.zid.sa/retrieve-38273384e0.md) |
| `$storefront->blogs->listCategories()` · `listCategoriesAll()` | GET | `/v2/blogs/storefront/categories/` | [List storefront blog categories](https://docs.zid.sa/list-38273385e0.md) |
| `$storefront->blogs->viewCategory($categoryId)` | GET | `/v2/blogs/storefront/categories/{categoryId}/` | [Retrieve storefront blog category](https://docs.zid.sa/retrieve-38273386e0.md) |
| `$storefront->blogs->listTags()` · `listTagsAll()` | GET | `/v2/blogs/storefront/tags/` | [List storefront blog tags](https://docs.zid.sa/list-38273387e0.md) |
| `$storefront->store->scripts()` | GET | `/scripts` | [Store Scripts](https://docs.zid.sa/store-scripts-26360853e0.md) |
| `$storefront->store->mobileScripts()` | GET | `/api/v1/scripts` | [Scripts (Mobile Apps)](https://docs.zid.sa/scripts-1758413m0.md) |
| `$storefront->store->page($slug)` | GET | `/pages/{slug}` | [Pages](https://docs.zid.sa/pages-26361426e0.md) |

✱ path fixed by the generator (see *Doc path fixes*).

## Tests

```bash
php tests/run.php        # offline: starts `php -S` with tests/mock_router.php (echo server) on 127.0.0.1
```

## Known limitations

- Generated from extracted docs, not an OpenAPI spec: request fields are documented in docblocks but `$params`
  is a plain array; responses are returned as decoded arrays (no response models).
- Doc bugs beyond the curated fixes may remain (e.g. trailing-slash mismatches such as
  `PATCH /v1/products/{product_id}/vouchers/{voucher_id}` without a slash). Check the live page when a call 404s.
- No automatic token refresh (refresh rotates the refresh token — do it in your app with a per-store lock) and no
  retries on 5xx (POSTs are not idempotent).
- Storefront session cookies are kept per client instance; there is no domain/path scoping.

Zid's docs list official Laravel and TypeScript SDKs as "coming soon" — switch to the official SDK when it ships.
