# Changelog

All notable changes to Fluxor Core will be documented in this file.

## [2.1.1] - 2026-12-29

### Fixed
- `View`: rendering the same page twice returned an empty layout body, and sections and stacks leaked into the next page rendered. An error inside a section no longer makes later renders, such as an error page, fail.
- `Fetch`: `HEAD` requests do not wait for a body; after a redirect, the headers are those of the final response; quotes and line breaks in multipart names are encoded; a missing upload file no longer emits a warning first.
- `Request`: `wantsJson()` and `expectsHtml()` accept types with parameters (`application/json;q=0.9`); `Accept`, `Content-Type` and `Authorization` are read ignoring case, as is the `Bearer` scheme.
- `Str::upper()` and `Str::lower()` handle accented characters.

## [2.1.0] - 2026-12-29

### Added
- `HEAD` requests are answered by the `GET` handler.
- `POST` forms can act as `PUT`, `PATCH` or `DELETE` through the `_method` field that `View::method()` renders.
- `Flow::route()` and `Flow::hasRoute()` resolve names declared in any route file.
- `Request::fromGlobals()`.
- `APP_URL` sets the base URL for generated links. Without it, the URL is still derived from the request's `Host` header, which clients control.
- `TRUSTED_PROXIES` (comma-separated IPs, CIDR ranges, or `*`) enables `X-Forwarded-For` and `X-Forwarded-Proto` for `getClientIp()`, `isSecure()` and the base URL.
- Form bodies sent with a real `PUT`, `PATCH` or `DELETE` request are available through `input()` and `all()`. Multipart bodies need PHP 8.4+.
- The support helpers (`str()`, `blank()`, `filled()`, `tap()`, `value()`, `class_basename()`, `http_status()`) are now autoloaded.

### Changed
- `Flow::any()` and lowercase verbs such as `Flow::post()` are routed for the methods they declare.
- Route parameters are percent-decoded (`jo%C3%A3o` arrives as `joão`). An encoded slash stays `%2F`, except in catch-all parameters. **Remove any manual `urldecode()` of route parameters.**
- The `storage_path` and `base_url` settings now affect `getStoragePath()` and generated URLs.
- The route cache is not used when `APP_ENV=development`.
- Error handler files (`not-found.php`, `404.php`...) are no longer reachable as routes, unless they declare Flow handlers.
- Variables set in the server environment take precedence over dotenv files, and `APP_ENV` read from a dotenv file now selects the environment-specific one.
- Errors raised in route handlers and in the router now go through one handler: JSON clients get JSON for 5xx too, the development error page is HTML in browsers, and error handler files may return a string or array (sent with the error's status).
- Dotenv values are cast to numbers only when that is lossless: `007` and `1.50` stay strings.

**Upgrading:** run `composer clear-router-cache` once, since cached route tables predate these rules.

## [2.0.1] - 2026-12-29

### Security
- `Request::validateCsrf()` accepts the `_token` field rendered by `View::csrfField()`; previously the two never matched. Non-string tokens are rejected instead of raising a `TypeError`.
- `Flow::cors()` policies are now enforced, on both requests and preflights. They were registered after the global policy had already been applied, so route restrictions had no effect.
- Stack traces from route handlers are shown only when the environment is `development` **and** `debug` is on.
- The bundled error page escapes its message.

### Fixed
- CORS with several allowed origins returns the matching origin (plus `Vary: Origin`) instead of an invalid comma-separated list. Same-origin requests are no longer rejected by an allowlist.
- Unhandled exceptions (5xx) are always written to the PHP error log, including in production.
- `Fetch` sends `Content-Type: application/json` when given an array body.
- A scalar JSON request body no longer causes a 500.
- `Response::download()` responds 404 for a missing file and escapes the file name, including non-ASCII names.
- JSON responses containing invalid UTF-8 replace the bad bytes instead of sending an empty body; data that cannot be encoded produces a logged 500.
- `abort()` renders the bundled error page instead of plain text.

### Added
- `Request::header()` reads a header by name, ignoring case.

## [2.0.0] - 2026-06-18

### Changed
- Documentation site moved to https://lizzyman04.com/fluxor-php (the previous `fluxor.tudocomlizzyman.com` custom domain was retired).

### Removed (BREAKING)
- Removed the `Fluxor\*` short-name class aliases (`src/Fluxor.php`). Classes are now referenced only by their real, PSR-4-autoloaded namespaces. Migration: replace `Fluxor\App` → `Fluxor\Core\App`, `Fluxor\Flow` → `Fluxor\Core\Routing\Flow`, `Fluxor\Request` → `Fluxor\Core\Http\Request`, `Fluxor\Response` → `Fluxor\Core\Http\Response`, `Fluxor\View` → `Fluxor\Core\View`, `Fluxor\Controller` → `Fluxor\Core\Controller`, `Fluxor\Router` → `Fluxor\Core\Http\Router`, `Fluxor\Fetch` → `Fluxor\Core\Http\Fetch`, exceptions → `Fluxor\Exceptions\*`, `Fluxor\ControllerInterface` → `Fluxor\Contracts\ControllerInterface`, `Fluxor\HttpStatusCode`/`Fluxor\Str` → `Fluxor\Helpers\*`, `Fluxor\App\*` → `Fluxor\Core\App\*`, `Fluxor\Foundation\*` → `Fluxor\Core\Foundation\*`.

## [1.1.1] - 2026-06-18

### Fixed
- Restored the `DISABLE_FLUXOR_CACHE` env toggle, which was inadvertently dropped in 1.1.0 during the file-router migration. When set, the router is built with a null cache dir so no compiled-route cache is written.

## [1.1.0] - 2026-06-18

### Changed
- Route matching now delegates to the standalone [`lizzyman04/file-router`](https://github.com/lizzyman04/file-router) package (dogfooding the extracted router). The `Flow::METHOD()` route-file syntax and behavior are unchanged — `FlowMethodExtractor` keeps existing route files working as-is.
- `Router::setPaths()` accepts an optional `$cacheDir` for the compiled-route cache.

### Added
- `Router::resolve(Request): ?array` — resolve a request to route info (match / 404 / 405) without dispatching.

### Removed
- Internal `Core\Http\Router\Matcher` (replaced by `file-router`). Route-cache files are now named `file_router_*.php`; `Router::clearRouterCache()` replaces `Matcher::clearRouterCache()`.

## [1.0.5] - 2026-05-23

### Fixed
- Route cache stored in project `storage/cache/` instead of `/tmp/`, preventing conflicts between multiple simultaneous Fluxor projects
- `composer clear-router-cache` now works from any subdirectory via `bin/fluxor` CLI that traverses up to locate `vendor/autoload.php`

## [1.0.4] - 2026-05-16

### Fixed
- `View::render()` layout stack isolated per call, preventing state leakage across nested renders
- `View::include()` output capture and rendering logic corrected
- Data inheritance across layout chain fixed
- `View::isDebugMode()` now uses `App::isDebug()` instead of `App::isDevelopment()`
- `handleNotFound()` passes request URL path to `findErrorHandler()`, enabling scoped `404.php` handlers (e.g. `app/router/api/404.php`)
- `handleMethodNotAllowed()` passes request URL path to `findErrorHandler()`, enabling scoped `405.php` / `not-allowed.php` handlers

## [1.0.3] - 2026-05-07

### Added
- Router cache management with `DISABLE_FLUXOR_CACHE` env var
- `composer clear-router-cache` command to manually clear route cache
- `App::isDebug()` method independent from `isDevelopment()`
- HTML dev error page with full stack trace when `APP_ENV=development` AND `APP_DEBUG=true`

### Fixed
- Flow state accumulation between requests (handlers now cleared per dispatch)
- `.env` variables not loaded before Config creation (APP_ENV/APP_DEBUG now read correctly)
- `$executed` flag not set on exception paths
- Missing stack trace output in CLI development server

## [1.0.2] - 2026-04-19

### Added
- Route compilation with persistent file-based cache
- Catch-all parameters via `[...slug]` syntax
- `405 Method Not Allowed` response with `Allow` header
- Request attributes for middleware data passing
- Route specificity ordering (static → dynamic → catch-all)

### Changed
- Router passes HTTP method to Matcher for method-aware dispatching
- Dispatcher returns `Response` instead of sending directly
- Apply segmentMapper to filename in buildPatternFromFile()
- ErrorHandler methods return `Response` instead of calling `exit`
- Route file `include` isolated in static closure
- `getJsonBody()` guards against empty input

### Fixed
- `Flow::matchesPattern()` failing to match `{param}` patterns registered by new Matcher
- `preg_quote` called before placeholder substitution breaking dynamic parameters
- Groups `(name)` now correctly transparent in URL patterns
- `scandir()` non-determinism resolved by compile-time sort

## [1.0.1] - 2026-04-07

### Added
- CORS support with global and per-route configuration
- Fetch HTTP client (cURL-based, zero dependencies)
- Config locking mechanism for critical settings
- Global `fetch()` helper function

### Changed
- PHP 8.4 compatibility with explicit nullable types
- Array spread operator replacing `array_merge()`
- String interpolation replacing concatenation
- Global namespace prefix for internal PHP functions

### Fixed
- Headers already sent warning in ExceptionHandler
- Nullable parameter type in Response::download()

## [1.0.0] - 2026-03-20

### Added
- File-based routing inspired by Next.js
- Flow syntax for route definitions
- MVC architecture with controllers and views
- View system with layouts, sections, and stacks
- CSRF protection and secure sessions
- Environment configuration with `.env` support
- Zero external dependencies
- Global helper functions (`base_path()`, `env()`, `abort()`, etc.)

[1.0.5]: https://github.com/lizzyman04/fluxor/releases/tag/1.0.5
[1.0.4]: https://github.com/lizzyman04/fluxor/releases/tag/1.0.4
[1.0.3]: https://github.com/lizzyman04/fluxor/releases/tag/1.0.3
[1.0.2]: https://github.com/lizzyman04/fluxor/releases/tag/1.0.2
[1.0.1]: https://github.com/lizzyman04/fluxor/releases/tag/1.0.1
[1.0.0]: https://github.com/lizzyman04/fluxor/releases/tag/1.0.0