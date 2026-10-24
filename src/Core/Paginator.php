<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Core;

/**
 * Lazily walks every page of a list endpoint and yields the items one by one.
 *
 * Handles the pagination styles found in Zid's APIs:
 *  - DRF:      page + page_size  -> {count, next, previous, results[]}  (next URL's query is reused,
 *              so page-number, limit/offset and cursor links all work; the host is never followed)
 *  - Manager:  page + per_page   -> {orders[] | coupons[] | ...} with pagination{next_page,last_page},
 *              top-level next_page/last_page, or nothing (stops on a short/empty page)
 *  - Cursor:   after -> next_cursor (customers), cursor -> next URL (wallet endpoints)
 *
 * Spec keys: items (string, key of the item list; falls back to results/data/items),
 * page_param ('page'), size_param (e.g. 'per_page'), default_size (int, sent when the caller
 * gave no size), cursor_param, cursor_key, max_pages (default 1000).
 * @internal
 */
final class Paginator
{
    /**
     * @param callable(array): mixed $fetchPage receives the query params for one page
     * @param array<string, mixed> $spec
     * @return \Generator<int, mixed>
     */
    public static function iterate(callable $fetchPage, array $params, array $spec): \Generator
    {
        $pageParam = $spec['page_param'] ?? 'page';
        $sizeParam = $spec['size_param'] ?? null;
        $cursorParam = $spec['cursor_param'] ?? null;
        $cursorKey = $spec['cursor_key'] ?? null;
        $maxPages = (int) ($spec['max_pages'] ?? 1000);

        if ($sizeParam !== null && !isset($params[$sizeParam]) && isset($spec['default_size'])) {
            $params[$sizeParam] = $spec['default_size'];
        }
        $usingCursor = $cursorParam !== null && isset($params[$cursorParam]) && $params[$cursorParam] !== '';
        if (!$usingCursor && !isset($params[$pageParam])) {
            $params[$pageParam] = 1;
        }

        $previousFirst = null;
        for ($pages = 0; $pages < $maxPages; $pages++) {
            $response = $fetchPage($params);
            $items = self::items($response, $spec['items'] ?? null);
            if ($items === []) {
                return;
            }
            $first = json_encode($items[0]);
            if ($previousFirst !== null && $first === $previousFirst) {
                return; // server ignored our paging parameter — stop instead of looping forever
            }
            $previousFirst = $first;
            foreach ($items as $item) {
                yield $item;
            }
            if (!is_array($response) || array_is_list($response)) {
                $size = (int) ($params[$sizeParam ?? ''] ?? 0);
                if ($size === 0 || count($items) < $size) {
                    return;
                }
                $params[$pageParam] = (int) ($params[$pageParam] ?? 1) + 1;
                continue;
            }

            // 1) explicit cursor (customers: after -> next_cursor)
            if ($cursorParam !== null && $cursorKey !== null && $cursorKey !== 'next' && array_key_exists($cursorKey, $response)) {
                $cursor = $response[$cursorKey];
                if ($cursor === null || $cursor === '' || $cursor === false) {
                    return;
                }
                $params[$cursorParam] = $cursor;
                unset($params[$pageParam]);
                continue;
            }

            // 2) DRF-style "next"
            if (array_key_exists('next', $response)) {
                $next = $response['next'];
                if ($next === null || $next === '' || $next === false) {
                    return;
                }
                if (is_string($next) && str_contains($next, '?')) {
                    parse_str((string) parse_url($next, PHP_URL_QUERY), $nextQuery);
                    if ($nextQuery !== []) {
                        $params = array_merge($params, $nextQuery);
                        if (!isset($nextQuery[$pageParam]) && (isset($nextQuery['cursor']) || isset($nextQuery['offset']))) {
                            unset($params[$pageParam]);
                        }
                        continue;
                    }
                }
                if (is_int($next) || (is_string($next) && ctype_digit($next))) {
                    $params[$pageParam] = (int) $next;
                    continue;
                }
                $params[$pageParam] = (int) ($params[$pageParam] ?? 1) + 1;
                continue;
            }

            // 3) pagination{next_page,last_page} or top-level next_page/last_page
            $meta = isset($response['pagination']) && is_array($response['pagination']) ? $response['pagination'] : $response;
            $current = (int) ($params[$pageParam] ?? 1);
            if (array_key_exists('next_page', $meta)) {
                $nextPage = $meta['next_page'];
                if ($nextPage === null || $nextPage === false || $nextPage === '' || $nextPage === 0) {
                    return;
                }
                if (is_int($nextPage) || (is_string($nextPage) && ctype_digit($nextPage))) {
                    if ((int) $nextPage <= $current) {
                        return;
                    }
                    $params[$pageParam] = (int) $nextPage;
                    continue;
                }
                if (is_string($nextPage) && str_contains($nextPage, '?')) {
                    parse_str((string) parse_url($nextPage, PHP_URL_QUERY), $nextQuery);
                    if (isset($nextQuery[$pageParam])) {
                        $params[$pageParam] = (int) $nextQuery[$pageParam];
                        continue;
                    }
                }
            }
            if (isset($meta['last_page']) && is_numeric($meta['last_page'])) {
                if ($current >= (int) $meta['last_page']) {
                    return;
                }
                $params[$pageParam] = $current + 1;
                continue;
            }

            // 4) no paging metadata: stop on a short page
            $size = $params[$sizeParam ?? ''] ?? $meta['page_size'] ?? $meta['per_page'] ?? null;
            if (is_numeric($size) && count($items) < (int) $size) {
                return;
            }
            $total = $meta['total'] ?? null;
            if (is_numeric($total) && is_numeric($size) && $current * (int) $size >= (int) $total) {
                return;
            }
            $params[$pageParam] = $current + 1;
        }
    }

    /** @return list<mixed> */
    private static function items(mixed $response, ?string $key): array
    {
        if (!is_array($response)) {
            return [];
        }
        if (array_is_list($response)) {
            return $response;
        }
        foreach (array_filter([$key, 'results', 'data', 'items']) as $candidate) {
            if (isset($response[$candidate]) && is_array($response[$candidate])) {
                $list = $response[$candidate];
                if (array_is_list($list)) {
                    return $list;
                }
                foreach (['results', 'data', 'items'] as $inner) { // {data: {results: [...]}}
                    if (isset($list[$inner]) && is_array($list[$inner]) && array_is_list($list[$inner])) {
                        return $list[$inner];
                    }
                }
            }
        }
        return [];
    }
}
