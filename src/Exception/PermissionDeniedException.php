<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Exception;

/** HTTP 403 — e.g. APP_PERMISSIONS_PENDING_APPROVAL, APP_PERMISSION_REMOVED, ERROR_POPUP_OK. */
class PermissionDeniedException extends ZidException
{
}
