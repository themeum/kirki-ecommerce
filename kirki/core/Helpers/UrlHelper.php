<?php

/** URLs of the REST routes the module calls, by API version. */

namespace Kirki\EcommerceElements\Helpers;

defined('ABSPATH') || exit;

/**
 * The one place that knows the REST paths of this plugin (routes/api.php) and of the module
 * (kirki/routes/api.php). Renderers and Asset.php ask for a route by name; the JS gets the same
 * table as window.wp_kirki_ecommerce.routes (kirki/src/utils/apiRoute.js).
 *
 * Versions: ROUTES has one list per API version, oldest first. A later version lists only the
 * routes it adds or changes; a name it does not list comes from the version before it, with that
 * version's namespace. So when v2 changes one route, callers of v1 keep the v1 URL and callers of
 * v2 get the new one, and every route v2 does not touch still works for both.
 *
 * To add a version: add its namespace to NAMESPACES and its changed routes to ROUTES, then move
 * DEFAULT_VERSION when the module JS should use it.
 */
class UrlHelper
{
    /** Version the module uses when a caller names none. */
    public const DEFAULT_VERSION = 'v1';

    /** REST namespace of each API version, oldest first. */
    protected const NAMESPACES = [
        'v1' => 'kirki/ecommerce/v1',
    ];

    /** Routes by version: name => [HTTP method, path after the namespace]. {name} is a path param. */
    protected const ROUTES = [
        'v1' => [
            'builder-assets'        => ['GET', 'builder-assets'],
            'builder-currencies'    => ['GET', 'builder-currencies'],
            'filters.count'         => ['GET', 'filters/count'],
            'filters.render-batch'  => ['POST', 'filters/render-batch'],
            'global-assets.show'    => ['GET', 'global-assets/{asset}'],
            'cart.show'             => ['GET', 'cart'],
            'cart.items.add'        => ['POST', 'cart/items'],
            'cart.items.update'     => ['PUT', 'cart/items/{id}'],
            'cart.items.remove'     => ['DELETE', 'cart/items/{id}'],
            'wishlist.add'          => ['POST', 'account/wishlist'],
            'wishlist.remove'       => ['DELETE', 'account/wishlist/{id}'],
            'reviews.store'         => ['POST', 'account/reviews'],
            'reviews.update'        => ['PUT', 'account/reviews/{id}'],
            'reviews.delete'        => ['DELETE', 'account/reviews/{id}'],
        ],
    ];

    /**
     * Full URL of a route, with its path params filled.
     *
     * @param string $name    Route name, e.g. 'reviews.store'.
     * @param array  $params  Path params, e.g. ['id' => 2]. A missing one stays as {id}.
     * @param string $version API version.
     * @return string '' for an unknown route.
     */
    public static function api(string $name, array $params = [], string $version = self::DEFAULT_VERSION): string
    {
        $route = static::route($name, $version);
        if (!$route) {
            return '';
        }

        $url = $route['url'];
        foreach ($params as $key => $value) {
            $url = str_replace('{' . $key . '}', rawurlencode((string) $value), $url);
        }

        return $url;
    }

    /**
     * HTTP method of a route.
     *
     * @return string '' for an unknown route.
     */
    public static function method(string $name, string $version = self::DEFAULT_VERSION): string
    {
        return static::route($name, $version)['method'] ?? '';
    }

    /**
     * Every route of a version, for window.wp_kirki_ecommerce.routes.
     *
     * @return array<string, array{method: string, url: string}> URLs keep their {params}.
     */
    public static function routes(string $version = self::DEFAULT_VERSION): array
    {
        $routes = [];
        foreach (static::versions_up_to($version) as $each) {
            foreach (array_keys(static::ROUTES[$each] ?? []) as $name) {
                $routes[$name] = static::route($name, $version);
            }
        }

        return $routes;
    }

    /**
     * A route of a version, or of the newest version before it that lists the name.
     *
     * @return array{method: string, url: string}|null
     */
    protected static function route(string $name, string $version)
    {
        foreach (array_reverse(static::versions_up_to($version)) as $each) {
            if (isset(static::ROUTES[$each][$name])) {
                [$method, $path] = static::ROUTES[$each][$name];

                return [
                    'method' => $method,
                    'url'    => rest_url(static::NAMESPACES[$each] . '/' . $path),
                ];
            }
        }

        return null;
    }

    /** @return string[] The known versions from the oldest up to $version, [] for an unknown one. */
    protected static function versions_up_to(string $version): array
    {
        $versions = array_keys(static::NAMESPACES);
        $index    = array_search($version, $versions, true);

        return false === $index ? [] : array_slice($versions, 0, $index + 1);
    }
}
