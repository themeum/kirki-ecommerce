<?php

/** Serves currency data to the editor canvas. */

namespace Kirki\EcommerceElements\Http\Controllers;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\EcommerceElements\Resource\CurrencyResource;

defined('ABSPATH') || exit;

class CurrencyController
{
    /** GET /builder-currencies: active currencies, current code and symbol position. */
    public function get(Request $request)
    {
        $currencies = CurrencyResource::all() ?? [];

        return [
            'currencies'       => $currencies,
            'currencyCode'     => $currencies ? CurrencyResource::current_code() : '',
            'currencyPosition' => CurrencyResource::symbol_position(),
        ];
    }
}
