<?php

namespace Config;

use App\Filters\ApiAuthFilter;
use App\Filters\AuthFilter;
use App\Filters\CsrfFilter;
use App\Filters\InstallFilter;
use App\Filters\PermissionFilter;
use App\Filters\RateLimitFilter;
use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\Cors;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\ForceHTTPS;
use CodeIgniter\Filters\Honeypot;
use CodeIgniter\Filters\InvalidChars;
use CodeIgniter\Filters\PageCache;
use CodeIgniter\Filters\PerformanceMetrics;
use CodeIgniter\Filters\SecureHeaders;

class Filters extends BaseFilters
{
    /**
     * Configures aliases for Filter classes to
     * make reading things nicer and simpler.
     *
     * @var array<string, class-string|list<class-string>>
     *
     * [filter_name => classname]
     * or [filter_name => [classname1, classname2, ...]]
     */
    public array $aliases = [
        'csrf'          => CsrfFilter::class,
        'toolbar'       => DebugToolbar::class,
        'honeypot'      => Honeypot::class,
        'invalidchars'  => InvalidChars::class,
        'secureheaders' => SecureHeaders::class,
        'cors'          => Cors::class,
        'forcehttps'    => ForceHTTPS::class,
        'pagecache'     => PageCache::class,
        'performance'   => PerformanceMetrics::class,
        'auth'          => AuthFilter::class,
        'platformAuth'  => \App\Filters\PlatformAuthFilter::class,
        'permission'    => PermissionFilter::class,
        'apiAuth'       => ApiAuthFilter::class,
        'rateLimit'     => RateLimitFilter::class,
        'install'       => InstallFilter::class,
    ];

    /**
     * List of special required filters.
     *
     * The filters listed here are special. They are applied before and after
     * other kinds of filters, and always applied even if a route does not exist.
     *
     * Filters set by default provide framework functionality. If removed,
     * those functions will no longer work.
     *
     * @see https://codeigniter.com/user_guide/incoming/filters.html#provided-filters
     *
     * @var array{before: list<string>, after: list<string>}
     */
    public array $required = [
        'before' => [
            'forcehttps', // Force Global Secure Requests (no-op when App::$forceGlobalSecureRequests is false)
            'pagecache',  // Web Page Caching
        ],
        'after' => [
            'pagecache',   // Web Page Caching
            'performance', // Performance Metrics
            // Debug toolbar is in $globals with webhook/API exceptions — webhook verify needs pure challenge body.
        ],
    ];

    /**
     * List of filter aliases that are always
     * applied before and after every request.
     *
     * CSRF is enabled globally except for Cheerio/WhatsApp webhooks, REST API, and the installer.
     * Install filter redirects to /install when the app is not yet installed.
     *
     * @var array{
     *     before: array<string, array{except: list<string>|string}>|list<string>,
     *     after: array<string, array{except: list<string>|string}>|list<string>
     * }
     */
    public array $globals = [
        'before' => [
            'install' => [
                'except' => [
                    'install',
                    'install/*',
                ],
            ],
            'csrf' => [
                'except' => [
                    'webhook',
                    'webhook/*',
                    'webhooks',
                    'webhooks/*',
                    'emails/unsubscribe',
                    'data-deletion',
                    'api',
                    'api/*',
                    'hooks',
                    'hooks/*',
                    'oauth/register',
                    'oauth/token',
                    'platform-oauth/register',
                    'platform-oauth/token',
                    'elintom/sso',
                    'install',
                    'install/*',
                    // Public smart forms are embedded on other websites, where the browser sends no session
                    // cookie. They act for no logged-in user and need reCAPTCHA plus a rate limit.
                    'f/*',
                ],
            ],
            // 'honeypot',
            'invalidchars',
        ],
        'after' => [
            // Debug toolbar disabled (was showing CI flame icon in footer).
            // 'honeypot',
            // Not on public smart forms: X-Frame-Options would block embedding them in an iframe.
            'secureheaders' => ['except' => ['f/*']],
        ],
    ];

    /**
     * List of filter aliases that works on a
     * particular HTTP method (GET, POST, etc.).
     *
     * Example:
     * 'POST' => ['foo', 'bar']
     *
     * If you use this, you should disable auto-routing because auto-routing
     * permits any HTTP method to access a controller. Accessing the controller
     * with a method you don't expect could bypass the filter.
     *
     * @var array<string, list<string>>
     */
    public array $methods = [];

    /**
     * List of filter aliases that should run on any
     * before or after URI patterns.
     *
     * Example:
     * 'isLoggedIn' => ['before' => ['account/*', 'profiles/*']]
     *
     * @var array<string, array<string, list<string>>>
     */
    public array $filters = [
        // CSRF is applied per-route for web forms; exclude webhooks & API from any future global CSRF
    ];
}
