<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Supports\Url;

defined('ABSPATH') || exit;

/**
 * The popup on the checkout page that shows a QR code and waits for the payment.
 *
 * The popup only asks the store for the status and follows the answer. It never decides the
 * order state.
 */
class OmiseQrPopup
{
    /**
     * Get the settings that the popup needs for an order.
     *
     * @param Order  $order
     * @param string $attempt The private attempt token of this payment.
     * @return array<string, mixed>
     */
    public static function settings(Order $order, string $attempt): array
    {
        return [
            'fields' => [
                OmiseConstant::ORDER_ARGUMENT => (string) $order->uuid,
                OmiseConstant::ATTEMPT_ARGUMENT => $attempt,
            ],
            'failedUrl' => Url::get_checkout_failed_url($order->uuid),
            'pollMilliseconds' => OmiseConstant::QR_POLL_MILLISECONDS,
            'text' => [
                'title' => __('Scan to pay', 'kirki-ecommerce-omise'),
                'instruction' => __('Scan the QR code with your banking app. Keep this window open until the payment is confirmed.', 'kirki-ecommerce-omise'),
                'expires' => __('The code expires on', 'kirki-ecommerce-omise'),
                'close' => __('Cancel', 'kirki-ecommerce-omise'),
            ],
        ];
    }

    /**
     * Get what the popup shows for a charge that has a QR code.
     *
     * @param Order                $order
     * @param array<string, mixed> $charge     The pending Omise charge.
     * @param string               $status_url The URL that the popup asks for the status.
     * @return array<string, string>|null Null when the charge is not of a QR method, or has no QR code.
     */
    public static function payment(Order $order, array $charge, string $status_url): ?array
    {
        $image = $charge['source']['scannable_code']['image']['download_uri'] ?? null;

        if (!in_array($charge['source']['type'] ?? '', OmiseConstant::QR_METHODS, true) || !is_string($image) || strpos($image, 'https://') !== 0) {
            return null;
        }

        return [
            'qr' => $image,
            'amount' => (string) Money::format_from_minor((int) $order->invoiced_total, strtoupper((string) $order->currency_code)),
            'expiresAt' => (string) ($charge['expires_at'] ?? ''),
            'statusUrl' => $status_url,
        ];
    }

    /**
     * Get the script that defines kirkiEcommerceOmiseQr(settings, payment).
     *
     * @return string
     */
    public static function script(): string
    {
        return 'function kirkiEcommerceOmiseQr(settings, payment) {'
            . 'var overlay = document.createElement("div");'
            . 'overlay.style.cssText = "position:fixed;top:0;left:0;right:0;bottom:0;z-index:2147483647;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(0,0,0,.6)";'
            . 'var box = document.createElement("div");'
            . 'box.setAttribute("role", "dialog"); box.setAttribute("aria-modal", "true"); box.setAttribute("aria-label", settings.text.title);'
            . 'box.style.cssText = "box-sizing:border-box;width:360px;max-width:100%;max-height:100%;overflow:auto;padding:24px;border-radius:12px;background:#fff;color:#111;text-align:center;font-family:sans-serif";'
            . 'function add(tag, text, css) { var element = document.createElement(tag); element.textContent = text; element.style.cssText = css; box.appendChild(element); return element; }'
            . 'add("h2", settings.text.title, "margin:0 0 8px;font-size:18px;color:#111");'
            . 'add("p", payment.amount, "margin:0 0 16px;font-size:24px;font-weight:700");'
            . 'var image = add("img", "", "display:block;width:100%;height:auto;margin:0 0 16px"); image.alt = settings.text.title; image.src = payment.qr;'
            . 'add("p", settings.text.instruction, "margin:0 0 8px;font-size:14px");'
            . 'if (payment.expiresAt) { add("p", settings.text.expires + " " + new Date(payment.expiresAt).toLocaleString(), "margin:0 0 16px;font-size:12px;color:#555"); }'
            . 'var close = add("button", settings.text.close, "padding:8px 24px;border:1px solid #ccc;border-radius:6px;background:#fff;color:#111;cursor:pointer");'
            . 'close.type = "button"; close.onclick = function () { window.location.href = settings.failedUrl; };'
            . 'overlay.appendChild(box); document.body.appendChild(overlay); close.focus();'
            . 'function wait() { setTimeout(check, settings.pollMilliseconds); }'
            . 'function check() {'
            . 'fetch(payment.statusUrl, { method: "POST", body: new URLSearchParams(settings.fields) })'
            . '.then(function (response) { return response.json(); })'
            . '.then(function (result) { if (result.status === "paid" || result.status === "failed") { window.location.href = result.url; } else { wait(); } })'
            . '.catch(wait);'
            . '}'
            . 'wait();'
            . '}';
    }

    /**
     * Encode a value for a script tag, so no value can end the tag.
     *
     * @param array<string, mixed> $value
     * @return string
     */
    public static function encode(array $value): string
    {
        return (string) wp_json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
