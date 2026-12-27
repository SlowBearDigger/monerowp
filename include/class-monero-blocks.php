<?php
use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

defined( 'ABSPATH' ) || exit;

final class Monero_Blocks_Support extends AbstractPaymentMethodType
{
    protected $name = 'monero_gateway';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_monero_gateway_settings', array());
    }

    public function is_active()
    {
        return 'yes' === $this->get_setting('enabled') && Monero_Gateway::get_live_rate(get_woocommerce_currency()) > 0;
    }

    public function get_payment_method_script_handles()
    {
        wp_register_script(
            'monero-gateway-blocks',
            MONERO_GATEWAY_PLUGIN_URL.'assets/js/monero-blocks.js',
            array('wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'),
            '3.0.5',
            true
        );
        return array('monero-gateway-blocks');
    }

    public function get_payment_method_data()
    {
        return array(
            'title' => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'supports' => array('products'),
        );
    }
}
