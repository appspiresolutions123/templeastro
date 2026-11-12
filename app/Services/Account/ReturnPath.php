<?php

namespace App\Services\Account;

/**
 * Validates sign-in return paths so they can only point back into this site (REQ 06: no open redirects).
 */
class ReturnPath
{
    /**
     * Return the path when it is a safe same-site relative path, otherwise null.
     */
    public static function sanitize(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $path = trim($path);

        if ($path === '' || mb_strlen($path) > 500 || ! str_starts_with($path, '/')) {
            return null;
        }

        if (str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return null;
        }

        $parts = parse_url($path);

        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
            return null;
        }

        $firstSegment = explode('/', ltrim($parts['path'] ?? '', '/'))[0] ?? '';

        if (in_array($firstSegment, ['admin', 'sandbox-gateway', 'webhooks', 'files'], true)) {
            return null;
        }

        return $path;
    }
}
