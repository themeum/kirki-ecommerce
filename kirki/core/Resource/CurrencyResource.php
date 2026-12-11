<?php

/** The store's active currencies from the kirki-ecommerce plugin (Settings > Currency). */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Resources\Currency\AvailableCurrencyListResource;
use Kirki\Ecommerce\App\Resources\Currency\CurrencyResource as EcommerceCurrencyResource;
use Kirki\Ecommerce\App\Services\CurrencyService;

use function Kirki\Ecommerce\Framework\app;

defined('ABSPATH') || exit;

/**
 * The currencies the [kecom_currency_switcher] shortcode lists, for the Currency dropdown
 * (CurrencyDropdownWrapper, render option kirki_ecommerce_currencies).
 *
 * @phpstan-type Currency array{
 *     code: string,                   // e.g. 'BDT'; also the kecom_currency cookie value
 *     symbol: string,                 // e.g. '৳'
 *     name: string,                   // e.g. 'Bangladeshi Taka'; the code when it has no name
 *     flag: string,                   // e.g. '🇧🇩'; '' when the catalog has no flag for it
 * }
 */
class CurrencyResource
{
    /**
     * Active currencies, in the order the plugin stores them.
     *
     * @return list<Currency>|null null without the plugin.
     */
    public static function all(): ?array
    {
        if (!class_exists(CurrencyService::class)) {
            return null;
        }

        $service = app(CurrencyService::class);
        $rows    = (array) json_decode(wp_json_encode(EcommerceCurrencyResource::collection($service->get_active_currencies())), true);
        $flags   = static::flags($service, array_column($rows, 'code'));

        $currencies = [];
        foreach ($rows as $row) {
            $code         = (string) $row['code'];
            $currencies[] = [
                'code'   => $code,
                'symbol' => (string) ($row['symbol'] ?? ''),
                'name'   => !empty($row['name']) ? (string) $row['name'] : $code,
                'flag'   => $flags[$code] ?? '',
            ];
        }

        return $currencies;
    }

    /** The visitor's currency code (the kecom_currency cookie when active), else the base currency. */
    public static function current_code(): string
    {
        return (string) Money::resolve_display_currency();
    }

    /** The store's currency symbol position. */
    public static function symbol_position(): string
    {
        if (!class_exists(CurrencyService::class)) {
            return 'before';
        }

        $preferences = app(CurrencyService::class)->get_currency_preferences();
        return 'after' === ($preferences['currency_position'] ?? '') ? 'after' : 'before';
    }

    /**
     * Flags of these currencies, as the plugin's Settings > Currency shows them: its currency
     * catalog (CurrencyService::list()) through AvailableCurrencyListResource.
     *
     * @param CurrencyService $service
     * @param string[]        $codes e.g. ['BDT', 'USD'].
     * @return array<string, string> e.g. ['BDT' => '🇧🇩', 'USD' => '🇺🇸'].
     */
    protected static function flags(CurrencyService $service, array $codes): array
    {
        $catalog = [];
        foreach ($service->list() as $currency) {
            if (in_array($currency['code'] ?? '', $codes, true)) {
                $catalog[] = $currency;
            }
        }

        $rows = (array) json_decode(wp_json_encode(AvailableCurrencyListResource::collection($catalog)), true);

        return array_column($rows, 'flag', 'code');
    }
}
