<?php

use Kirki\Ecommerce\App\Constants\EmailDefaultTemplate;

use function Kirki\Ecommerce\Framework\view_data;

defined('ABSPATH') || exit;

$data = view_data();
$body_color = $data['default_template']['colors']['typography']['body'] ?? EmailDefaultTemplate::TYPOGRAPHY_COLOR_BODY;
?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 16px 0;">
    <?php foreach ($data['products'] ?? [] as $product) : ?>
        <tr>
            <td style="padding-bottom: 16px; vertical-align: middle; width: 56px;">
                <img src="<?php echo esc_url($product['image']); ?>" width="48" height="48" alt="" style="display: block; width: 48px; height: 48px; border-radius: 8px; object-fit: cover;" />
            </td>
            <td data-email-part="colors.typography.body" style="padding-left: 14px; padding-bottom: 16px; vertical-align: middle; font-size: 13px; font-weight: 500; color: <?php echo esc_attr($body_color); ?>;">
                <?php echo esc_html($product['title']); ?>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
