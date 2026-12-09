<?php

declare(strict_types=1);

namespace AlfaSix\Alfakit\Support;

use Illuminate\Http\Request;
use Stringable;

/**
 * Scheme allowlist for URLs that the renderers put into `href` / `window.open()`.
 *
 * Allowed: `http:`, `https:`, `mailto:`, `tel:`, relative paths (`/admin`, `posts/1`,
 * `?page=2`) and fragments (`#section`). Everything else (`javascript:`, `data:`,
 * `vbscript:`, `file:`, ...) returns null, so the component renders without a link.
 * Browsers ignore whitespace and control characters inside a scheme and decode HTML
 * entities in attributes, so both are stripped before the scheme is checked.
 */
final class Url
{
    /** @var list<string> */
    public const array ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * @param  list<string>|null  $schemes  Defaults to {@see self::ALLOWED_SCHEMES}.
     */
    public static function sanitize(mixed $url, ?array $schemes = null): ?string
    {
        if ($url instanceof Stringable) {
            $url = (string) $url;
        }

        if (! is_string($url) || ($url = trim($url)) === '') {
            return null;
        }

        if (self::isSafe($url, $schemes ?? self::ALLOWED_SCHEMES)) {
            return $url;
        }

        return null;
    }

    /**
     * @param  list<string>  $schemes
     */
    public static function isSafe(string $url, array $schemes = self::ALLOWED_SCHEMES): bool
    {
        $probe = $url;

        // Entities are decoded by the browser before the URL is parsed (`javascript&colon;`).
        // Decode repeatedly so double-encoded payloads cannot slip through either.
        for ($i = 0; $i < 3; $i++) {
            $decoded = html_entity_decode($probe, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if ($decoded === $probe) {
                break;
            }

            $probe = $decoded;
        }

        // Whitespace, control characters and invisible format characters inside the
        // scheme are ignored by browsers (`java\tscript:`, `\u{200B}javascript:`).
        $probe = (string) preg_replace('/[\x00-\x20\x7F]|\xC2[\x80-\xA0]|\xE2\x80[\x80-\x8F\xA8-\xAF]|\xE2\x81[\x9F-\xAF]|\xEF\xBB\xBF/', '', $probe);

        // Protocol-relative (`//evil.test`) and backslash variants (`/\evil.test`) leave
        // the panel's origin: allowed only when absolute http(s) is.
        if (preg_match('#^[/\\\\]{2}#', $probe) === 1) {
            return in_array('https', $schemes, true) || in_array('http', $schemes, true);
        }

        // A colon before the first `/`, `?` or `#` makes the browser read a scheme.
        if (preg_match('/^([^\/?#]*):/', $probe, $match) !== 1) {
            return true;
        }

        $scheme = strtolower($match[1]);

        return preg_match('/^[a-z][a-z0-9+.-]*$/', $scheme) === 1 && in_array($scheme, $schemes, true);
    }

    /**
     * A redirect target the panel may follow (`successRedirectUrl()`, `Page::redirect()`,
     * `ImpersonateAction::redirectTo()`), or null when it must fall back to the default.
     *
     * Allowed: a path with a single leading slash (`/admin`, not `//host` or `/\host`) and an
     * absolute http(s) URL on the request's host (port and scheme not compared). Other hosts
     * only with `$external`. Never: other schemes, userinfo, backslashes, control characters,
     * protocol-relative URLs or paths without a leading slash.
     */
    public static function safeRedirect(mixed $url, bool $external = false, ?Request $request = null): ?string
    {
        if ($url instanceof Stringable) {
            $url = (string) $url;
        }

        if (! is_string($url) || ($url = trim($url)) === '') {
            return null;
        }

        // Browsers drop tabs and line breaks inside a URL and read `\` as `/`.
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1) {
            return null;
        }

        if ($url[0] === '/') {
            return ($url[1] ?? '') === '/' ? null : $url;
        }

        $parts = parse_url($url);

        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        if (($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if ($external) {
            return $url;
        }

        $request ??= request();

        return strcasecmp((string) $parts['host'], $request->getHost()) === 0 ? $url : null;
    }

    /**
     * Whether an absolute URL points to another origin (scheme, host or port) than the
     * request: such a URL needs a full page load (`Inertia::location()`), not an XHR visit.
     */
    public static function leavesOrigin(string $url, ?Request $request = null): bool
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'])) {
            return false;
        }

        $request ??= request();
        $scheme = strtolower($parts['scheme'] ?? $request->getScheme());
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return $scheme !== $request->getScheme()
            || strcasecmp($parts['host'], $request->getHost()) !== 0
            || (int) $port !== (int) $request->getPort();
    }
}
