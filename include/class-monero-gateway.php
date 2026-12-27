<?php
/*
 * Main Gateway of Monero using either wallet RPC or local view-key scanning
 * Authors: SerHack, cryptochangements, mosu-forge
 */

defined( 'ABSPATH' ) || exit;

require_once('class-monero-cryptonote.php');

class Monero_Gateway extends WC_Payment_Gateway
{
    private static $_id = 'monero_gateway';
    private static $_title = 'Monero Gateway';
    private static $_method_title = 'Monero Gateway';
    private static $_method_description = 'Monero Gateway Plug-in for WooCommerce.';
    private static $_errors = [];

    private static $discount = false;
    private static $valid_time = null;
    private static $confirms = null;
    private static $confirm_type = null;
    private static $address = null;
    private static $viewkey = null;
    private static $host = null;
    private static $port = null;
    private static $testnet = false;
    private static $onion_service = false;
    private static $show_qr = false;
    private static $use_monero_price = false;
    private static $use_monero_price_decimals = MONERO_GATEWAY_ATOMIC_UNITS;

    private static $cryptonote;
    private static $monero_wallet_rpc;
    private static $view_scanner;
    private static $log;

    private static $currencies = array('AED', 'AFN', 'ALL', 'AMD', 'ANG', 'AOA', 'ARS', 'AUD', 'AWG', 'AZN', 'BAM', 'BBD', 'BDT', 'BGN', 'BHD', 'BIF', 'BMD', 'BND', 'BOB', 'BRL', 'BSD', 'BTC', 'BTN', 'BWP', 'BYN', 'BYR', 'BZD', 'CAD', 'CDF', 'CHF', 'CLF', 'CLP', 'CNY', 'COP', 'CRC', 'CUC', 'CUP', 'CVE', 'CZK', 'DJF', 'DKK', 'DOP', 'DZD', 'EGP', 'ERN', 'ETB', 'EUR', 'FJD', 'FKP', 'GBP', 'GEL', 'GGP', 'GHS', 'GIP', 'GMD', 'GNF', 'GTQ', 'GYD', 'HKD', 'HNL', 'HRK', 'HTG', 'HUF', 'IDR', 'ILS', 'IMP', 'INR', 'IQD', 'IRR', 'ISK', 'JEP', 'JMD', 'JOD', 'JPY', 'KES', 'KGS', 'KHR', 'KMF', 'KPW', 'KRW', 'KWD', 'KYD', 'KZT', 'LAK', 'LBP', 'LKR', 'LRD', 'LSL', 'LTL', 'LVL', 'LYD', 'MAD', 'MDL', 'MGA', 'MKD', 'MMK', 'MNT', 'MOP', 'MRO', 'MUR', 'MVR', 'MWK', 'MXN', 'MYR', 'MZN', 'NAD', 'NGN', 'NIO', 'NOK', 'NPR', 'NZD', 'OMR', 'PAB', 'PEN', 'PGK', 'PHP', 'PKR', 'PLN', 'PYG', 'QAR', 'RON', 'RSD', 'RUB', 'RWF', 'SAR', 'SBD', 'SCR', 'SDG', 'SEK', 'SGD', 'SHP', 'SLL', 'SOS', 'SRD', 'STD', 'SVC', 'SYP', 'SZL', 'THB', 'TJS', 'TMT', 'TND', 'TOP', 'TRY', 'TTD', 'TWD', 'TZS', 'UAH', 'UGX', 'USD', 'UYU', 'UZS', 'VEF', 'VND', 'VUV', 'WST', 'XAF', 'XAG', 'XAU', 'XCD', 'XDR', 'XOF', 'XPF', 'YER', 'ZAR', 'ZMK', 'ZMW', 'ZWL');
    private static $rates = array();

    private static $payment_details = array();

    public function get_icon()
    {
        return apply_filters('woocommerce_gateway_icon', '<img src="'.MONERO_GATEWAY_PLUGIN_URL.'assets/images/monero-icon.png"/>', $this->id);
    }

    function __construct($add_action=true)
    {
        $this->id = self::$_id;
        $this->method_title = __(self::$_method_title, 'monero_gateway');
        $this->method_description = __(self::$_method_description, 'monero_gateway');
        $this->has_fields = false;
        $this->supports = array(
            'products',
            'subscriptions',
            'subscription_cancellation',
            'subscription_suspension',
            'subscription_reactivation',
            'subscription_amount_changes',
            'subscription_date_changes',
            'subscription_payment_method_change'
        );

        $this->enabled = $this->get_option('enabled') == 'yes';

        $this->init_form_fields();
        $this->init_settings();

        self::$_title = $this->settings['title'];
        $this->title = $this->settings['title'];
        $this->description = $this->settings['description'];
        self::$discount = $this->settings['discount'];
        self::$valid_time = $this->settings['valid_time'];
        $confirmations = $this->settings['confirms'] ?? '';
        self::$confirms = self::valid_confirmations($confirmations) ? (int) $confirmations : 5;
        self::$confirm_type = $this->settings['confirm_type'];
        self::$address = $this->settings['monero_address'];
        self::$viewkey = $this->settings['viewkey'];
        self::$host = $this->settings['daemon_host'];
        self::$port = $this->settings['daemon_port'];
        self::$testnet = $this->settings['testnet'] == 'yes';
        self::$onion_service = $this->settings['onion_service'] == 'yes';
        self::$show_qr = $this->settings['show_qr'] == 'yes';
        self::$use_monero_price = $this->settings['use_monero_price'] == 'yes';
        self::$use_monero_price_decimals = $this->settings['use_monero_price_decimals'];

        // Add the currency of the shop to $currencies array. Needed for do_update_event() function
        $currency_shop = get_woocommerce_currency();
		array_push(self::$currencies, $currency_shop);
        
        if($add_action)
            add_action('woocommerce_update_options_payment_gateways_'.$this->id, array($this, 'process_admin_options'));

        // Initialize helper classes
        self::$cryptonote = new Monero_Cryptonote();
        if(self::$confirm_type == 'monero-wallet-rpc') {
            require_once('class-monero-wallet-rpc.php');
            self::$monero_wallet_rpc = new Monero_Wallet_Rpc(self::$host, self::$port);
        } else {
            require_once __DIR__.'/class-monero-view-key.php';
            self::$view_scanner = new Monero_View_Key($this->get_option('node_url'), self::$address, self::$viewkey);
        }

        self::$log = new WC_Logger();
    }

    public function init_form_fields()
    {
        $this->form_fields = include 'admin/monero-gateway-admin-settings.php';
    }

    public function is_available()
    {
        return parent::is_available() && self::get_live_rate(get_woocommerce_currency()) > 0;
    }

    private function rate_unavailable_message()
    {
        $message = trim($this->get_option('rate_stale_message', ''));
        return $message !== '' ? $message : __('The Monero price is unavailable. Please try again later.', 'monero_gateway');
    }

    public function rate_notice()
    {
        if ($this->enabled !== 'yes' || self::get_live_rate(get_woocommerce_currency()) > 0) {
            return '';
        }
        return wc_print_notice(esc_html($this->rate_unavailable_message()), 'notice', array(), true);
    }

    public function needs_setup()
    {
        return self::$confirm_type === 'viewkey' && !self::$view_scanner->height();
    }

    private static function valid_confirmations($value)
    {
        return is_scalar($value) && ctype_digit((string) $value) && $value <= 60;
    }

    private static function reject_settings($previous, $message)
    {
        if (class_exists('WC_Admin_Settings')) {
            WC_Admin_Settings::add_error($message);
        } else {
            self::$_errors[] = $message;
        }
        return $previous;
    }

    public static function validate_settings($settings, $previous)
    {
        global $wpdb;
        if ($settings === $previous) {
            return $previous;
        }
        $method = $settings['confirm_type'] ?? '';
        if (!in_array($method, array('viewkey', 'monero-wallet-rpc'), true)) {
            return self::reject_settings($previous, __('Choose a payment confirmation method.', 'monero_gateway'));
        }
        if (($settings['viewkey'] ?? '') === '') {
            $settings['viewkey'] = $previous['viewkey'] ?? '';
        }
        $confirmations = $settings['confirms'] ?? '';
        $lifetime = $settings['valid_time'] ?? '';
        if (!self::valid_confirmations($confirmations)
            || !is_scalar($lifetime) || !ctype_digit((string) $lifetime) || $lifetime < 600 || $lifetime >= 604800) {
            return self::reject_settings($previous, __('Use 0 to 60 confirmations and an order lifetime between 600 and 604799 seconds.', 'monero_gateway'));
        }

        $minutes = $settings['rate_stale_minutes'] ?? '30';
        if (!is_scalar($minutes) || !ctype_digit((string) $minutes) || $minutes < 1 || $minutes > 10080) {
            return self::reject_settings($previous, __('Enter a whole number from 1 to 10080 minutes for the exchange rate timeout.', 'monero_gateway'));
        }
        $switching = $method !== ($previous['confirm_type'] ?? $method);
        $changing_wallet = $method === 'viewkey' && !empty($previous['monero_address'])
            && $previous['monero_address'] !== ($settings['monero_address'] ?? '');
        if (($switching || $changing_wallet)
            && $wpdb->get_var("SELECT 1 FROM {$wpdb->prefix}monero_gateway_quotes WHERE pending=1 AND LENGTH(payment_id)=95 LIMIT 1")) {
            return self::reject_settings($previous, __('Finish or cancel pending Monero invoices before changing wallets or confirmation methods.', 'monero_gateway'));
        }
        $new_key = $settings['viewkey'] !== ($previous['viewkey'] ?? '');
        if ($method === 'viewkey' && ($new_key || ($settings['enabled'] ?? 'no') === 'yes')) {
            require_once __DIR__.'/class-monero-view-key.php';
            $scanner = new Monero_View_Key(
                $settings['node_url'] ?? 'http://127.0.0.1:18081',
                $settings['monero_address'] ?? '',
                $settings['viewkey']
            );
            if (!$scanner->height()) {
                return self::reject_settings($previous, __('Settings unchanged. Check your primary address, private view key and node connection.', 'monero_gateway'));
            }
        }
        return $settings;
    }

    public function admin_options()
    {
        $confirm_type = self::$confirm_type;
        if ($confirm_type === 'monero-wallet-rpc') {
            $balance = self::admin_balance_info();
        } else {
            global $wpdb;
            if ($wpdb->get_var("SELECT 1 FROM {$wpdb->prefix}monero_gateway_quotes WHERE pending=1 AND LENGTH(payment_id)=16 LIMIT 1")) {
                self::$_errors[] = __('Check older invoices with short payment IDs in your wallet. Local scanning only covers new subaddress invoices.', 'monero_gateway');
            }
            if ($this->enabled === 'yes' && !self::$view_scanner->height()) {
                self::$_errors[] = __('Check your primary address, private view key and node URL. The node must be on the same network as your wallet.', 'monero_gateway');
            }
        }

        // Do not send the saved key back to the browser.
        $this->settings['viewkey'] = '';
        $settings_html = $this->generate_settings_html(array(), false);
        $this->settings['viewkey'] = self::$viewkey;
        $errors = array_merge(self::$_errors, $this->admin_php_module_check(), $this->admin_ssl_check());
        include MONERO_GATEWAY_PLUGIN_DIR . '/templates/monero-gateway/admin/settings-page.php';
    }

    public static function admin_balance_info()
    {
        if(!is_admin()) {
            return array(
                'height' => 'Not Available',
                'balance' => 'Not Available',
                'unlocked_balance' => 'Not Available',
            );
        }
        $wallet_amount = self::$monero_wallet_rpc->getbalance();
        $height = self::$monero_wallet_rpc->getheight();
        if (!isset($wallet_amount)) {
            self::$_errors[] = 'Cannot connect to monero-wallet-rpc';
            self::$log->add('Monero_Payments', '[ERROR] Cannot connect to monero-wallet-rpc');
            return array(
                'height' => 'Not Available',
                'balance' => 'Not Available',
                'unlocked_balance' => 'Not Available',
            );
        } else {
            return array(
                'height' => $height,
                'balance' => self::format_monero($wallet_amount['balance']).' Monero',
                'unlocked_balance' => self::format_monero($wallet_amount['unlocked_balance']).' Monero'
            );
        }
    }

    protected function admin_ssl_check()
    {
        $errors = array();
        if ($this->enabled && !self::$onion_service)
            if (get_option('woocommerce_force_ssl_checkout') == 'no')
                $errors[] = sprintf('%s is enabled and WooCommerce is not forcing the SSL certificate on your checkout page. Please ensure that you have a valid SSL certificate and that you are <a href="%s">forcing the checkout pages to be secured.</a>', self::$_method_title, admin_url('admin.php?page=wc-settings&tab=checkout'));
        return $errors;
    }

    protected function admin_php_module_check()
    {
        $errors = array();
        if(!extension_loaded('bcmath'))
            $errors[] = 'PHP extension bcmath must be installed';
        if (self::$confirm_type === 'viewkey' && (!Monero_Util::crypto_ready() || PHP_INT_SIZE !== 8))
            $errors[] = __('Local verification requires 64-bit PHP with GMP, BCMath and Mbstring.', 'monero_gateway');
        return $errors;
    }

    public function process_payment($order_id)
    {
        global $wpdb;
        $table_name = $wpdb->prefix.'monero_gateway_quotes';

        $order = wc_get_order($order_id);
        $existing = null;
        if(self::$confirm_type != 'monero-wallet-rpc') {
            if (!$order || $order->get_payment_method() !== self::$_id) {
                return array('result'=>'failure');
            }
            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE order_id=%d", $order_id));
            if ($existing) {
                if (!$existing->pending || (int) $order->get_meta('_monero_start') < 1) {
                    wc_add_notice(__('This order already has an invoice. Please check its payment status.', 'monero_gateway'), 'error');
                    return array('result'=>'failure');
                }
                if ($order->has_status('on-hold')) {
                    return array('result'=>'success', 'redirect'=>$this->get_return_url($order));
                }
            } else {
                $height = self::$view_scanner->height();
                if (!$height || !($payment_id = self::$view_scanner->destination($order))) {
                    wc_add_notice(__('Monero payments are temporarily unavailable. Please try again later.', 'monero_gateway'), 'error');
                    return array('result'=>'failure');
                }
            }
        }
        else {
          // Generate subaddress
          $payment_id = self::$monero_wallet_rpc->create_address(0, 'Order: ' . $order_id);
          if(isset($payment_id['address'])) {
            $payment_id = $payment_id['address'];
          }
          else {
            self::$log->add('Monero_Gateway', 'Couldn\'t create subaddress for order ' . $order_id);
          }
        }

        $currency = $order->get_currency();
        $rate = $existing->rate ?? self::get_live_rate($currency);
        $fiat_amount = $order->get_total('');
        
        if (!$rate || $rate < 0) {
            wc_add_notice(esc_html($this->rate_unavailable_message()), 'error');
            return array('result'=>'failure');
        }
        if (self::$confirm_type === 'viewkey') {
            $discount = self::$discount ?: '0';
            if (!preg_match('/^[0-9]{1,2}(?:[.][0-9]+)?$/D', $discount)) {
                wc_add_notice(__('Invalid Monero discount. Please contact the store.', 'monero_gateway'), 'error');
                return array('result'=>'failure');
            }
            // Convert the 8-decimal rate to 12-decimal atoms, including the percentage divisor.
            $total = bcmul($fiat_amount, '1000000000000000000', 0);
            $amount = bcdiv(bcmul($total, bcsub('100', $discount, 12), 12), $rate, 0);
            if (bccomp($amount, '0', 0) <= 0 || bccomp($amount, (string) PHP_INT_MAX, 0) > 0) {
                wc_add_notice(__('This order amount cannot be paid in Monero.', 'monero_gateway'), 'error');
                return array('result'=>'failure');
            }
            if ($existing && ($existing->currency !== $currency || (string) $existing->amount !== $amount
                || $existing->payment_id !== self::$view_scanner->destination($order))) {
                wc_add_notice(__('This invoice no longer matches your order. Please contact the store.', 'monero_gateway'), 'error');
                return array('result'=>'failure');
            }
            if (!$order->get_meta('_monero_start')) {
                $order->update_meta_data('_monero_start', $height - 1);
                $order->save_meta_data();
                $order->read_meta_data(true);
            }
            if (!(int) $order->get_meta('_monero_start')) {
                return array('result'=>'failure');
            }
            $monero_amount = (int) $amount;
        } else {
            $monero_amount = 1e8 * $fiat_amount / $rate;
            if(self::$discount)
                $monero_amount = $monero_amount - $monero_amount * self::$discount / 100;

            $monero_amount = intval($monero_amount * MONERO_GATEWAY_ATOMIC_UNITS_POW);
        }

        if (!$existing) {
            $query = $wpdb->prepare("INSERT INTO $table_name (order_id, payment_id, currency, rate, amount) VALUES (%d, %s, %s, %d, %d)", array($order_id, $payment_id, $currency, $rate, $monero_amount));
            $saved = $wpdb->query($query);
            if (!$saved && self::$confirm_type === 'viewkey') {
                wc_add_notice(__('Unable to save your Monero invoice. Please try again.', 'monero_gateway'), 'error');
                return array('result'=>'failure');
            }
        }

        if (self::$confirm_type === 'viewkey') {
            // Share the scanner lock so only one request can put this invoice on hold.
            $lock = 'monero_'.md5($wpdb->prefix.$order_id);
            if (!$wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 0)", $lock))) {
                wc_add_notice(__('Your order is being updated. Please try again.', 'monero_gateway'), 'error');
                return array('result'=>'failure');
            }
            // WooCommerce can fire on-hold hooks even when the order save failed.
            $only_if_saved = static function ($enabled, $target) use ($order_id) {
                $id = $target instanceof WC_Order ? $target->get_id() : $target;
                if (!$enabled || !is_numeric($id) || (int) $id !== (int) $order_id) {
                    return $enabled;
                }
                $saved = wc_get_order($id);
                return $saved && $saved->has_status('on-hold');
            };
            $filters = array(
                'woocommerce_payment_complete_reduce_order_stock',
                'woocommerce_email_enabled_new_order',
                'woocommerce_email_enabled_customer_on_hold_order',
            );
            try {
                $order = wc_get_order($order_id);
                if (!$order || $order->get_payment_method() !== self::$_id
                    || $order->get_currency() !== $currency || $order->get_total('') !== $fiat_amount) {
                    return array('result'=>'failure');
                }
                if ($order->has_status('on-hold')) {
                    return array('result'=>'success', 'redirect'=>$this->get_return_url($order));
                }
                if (!$order->has_status(array('pending', 'failed'))) {
                    return array('result'=>'failure');
                }
                foreach ($filters as $filter) {
                    add_filter($filter, $only_if_saved, 10, 2);
                }
                if (!$order->update_status('on-hold', __('Awaiting offline payment', 'monero_gateway'))
                    || !$only_if_saved(true, $order_id)) {
                    wc_add_notice(__('Unable to save your Monero order. Please try again.', 'monero_gateway'), 'error');
                    return array('result'=>'failure');
                }
            } finally {
                foreach ($filters as $filter) {
                    remove_filter($filter, $only_if_saved);
                }
                $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lock));
            }
        } else {
            $order->update_status('on-hold', __('Awaiting offline payment', 'monero_gateway'));
            wc_reduce_stock_levels(  $order_id );
        }
        WC()->cart->empty_cart(); // Remove cart

        return array(
            'result' => 'success',
            'redirect' => $this->get_return_url($order)
        );
    }

    private static function refresh_rates()
    {
        global $wpdb;
        // Get Live Price
        $currencies = implode(',', self::$currencies);
        $api_link = 'https://api.coingecko.com/api/v3/simple/price?ids=monero&vs_currencies='.$currencies;
        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_RETURNTRANSFER => 1,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_URL => $api_link,
            CURLOPT_USERAGENT => 'MoneroWP WooCommerce Gateway (+https://github.com/monero-integrations/monerowp)',
        ));
        $resp = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $price = $status === 200 && is_string($resp) ? json_decode($resp, true) : null;

        if(isset($price['monero']) && is_array($price['monero'])) {
            $table_name = $wpdb->prefix.'monero_gateway_live_rates';
            foreach($price['monero'] as $currency=>$rate) {
                if (!is_numeric($rate) || $rate < 0.00000001 || $rate > PHP_INT_MAX / 1e8) {
                    continue;
                }
                // shift decimal eight places for precise int storage
                $rate = intval($rate * 1e8);
                $query = $wpdb->prepare("INSERT INTO $table_name (currency, rate, updated) VALUES (%s, %d, NOW()) ON DUPLICATE KEY UPDATE rate=%d, updated=NOW()", array($currency, $rate, $rate));
                $result = $wpdb->query($query);
                unset(self::$rates[strtoupper($currency)]);
                if($result === false){
                    self::$log->add('Monero_Payments', "[ERROR] Impossible to write DB. Please check your DB connection or enable Debugging.");
                }
            }
        }
        else{
             self::$log->add('Monero_Payments', "[ERROR] Unable to fetch prices from coingecko.com.");
        }
    }

    /*
     * function for verifying payments
     * This cron runs every 30 seconds
     */
    public static function do_update_event()
    {
        global $wpdb;

        if (self::$confirm_type === 'monero-wallet-rpc' || !in_array(get_woocommerce_currency(), array('Monero', 'XMR'), true)) {
            self::refresh_rates();
        }
        // Get current network/wallet height
        if(self::$confirm_type == 'monero-wallet-rpc')
            $height = self::$monero_wallet_rpc->getheight();
        else
            $height = self::$view_scanner->height();
        if (self::$confirm_type === 'viewkey' && !$height) {
            return;
        }
        set_transient('monero_gateway_network_height', $height);

        // Get pending payments
        $table_name_1 = $wpdb->prefix.'monero_gateway_quotes';
        $table_name_2 = $wpdb->prefix.'monero_gateway_quotes_txids';

        $query = "SELECT *, $table_name_1.payment_id AS payment_id, $table_name_1.amount AS amount_total, $table_name_2.amount AS amount_paid, NOW() as now FROM $table_name_1 LEFT JOIN $table_name_2 ON $table_name_1.payment_id = $table_name_2.payment_id WHERE pending=1";
        $rows = $wpdb->get_results($query);

        $pending_payments = array();

        // Group the query into distinct orders by payment_id
        foreach($rows as $row) {
            if(!isset($pending_payments[$row->payment_id]))
                $pending_payments[$row->payment_id] = array(
                    'quote' => null,
                    'txs' => array()
                );
            $pending_payments[$row->payment_id]['quote'] = $row;
            if($row->txid)
                $pending_payments[$row->payment_id]['txs'][] = $row;
        }

        // Loop through each pending payment and check status
        foreach($pending_payments as $pending) {
            $quote = $pending['quote'];
            $old_txs = $pending['txs'];
            $order_id = $quote->order_id;
            $order = wc_get_order($order_id);
            $payment_id = self::sanatize_id($quote->payment_id);
            $amount_monero = $quote->amount_total;

            if (self::$confirm_type === 'viewkey') {
                if ($order && strlen($payment_id) === 95) {
                    self::$view_scanner->scan($order, $quote, $height, (int) self::$confirms, (int) self::$valid_time);
                    unset(self::$payment_details[$order_id]);
                }
                continue;
            }
            $new_txs = self::check_payment_rpc($payment_id);

            foreach($new_txs as $new_tx) {
                $is_new_tx = true;
                foreach($old_txs as $old_tx) {
                    if($new_tx['txid'] == $old_tx->txid && $new_tx['amount'] == $old_tx->amount_paid) {
                        $is_new_tx = false;
                        break;
                    }
                }
                if($is_new_tx) {
                    $old_txs[] = (object) $new_tx;
                }

                $query = $wpdb->prepare("INSERT INTO $table_name_2 (payment_id, txid, amount, height) VALUES (%s, %s, %d, %d) ON DUPLICATE KEY UPDATE height=%d", array($payment_id, $new_tx['txid'], $new_tx['amount'], $new_tx['height'], $new_tx['height']));
                $wpdb->query($query);
            }

            $txs = $old_txs;
            $heights = array();
            $amount_paid = 0;
            foreach($txs as $tx) {
                $amount_paid += $tx->amount;
                $heights[] = $tx->height;
            }

            $paid = $amount_paid > $amount_monero - MONERO_GATEWAY_ATOMIC_UNIT_THRESHOLD;

            if($paid) {
                if(self::$confirms == 0) {
                    $confirmed = true;
                } else {
                    $highest_block = max($heights);
                    if($height - $highest_block >= self::$confirms && !in_array(0, $heights)) {
                        $confirmed = true;
                    } else {
                        $confirmed = false;
                    }
                }
            } else {
                $confirmed = false;
            }

            if($paid && $confirmed) {
                self::$log->add('Monero_Payments', "[SUCCESS] Payment has been confirmed for order id $order_id and payment id $payment_id");
                $query = $wpdb->prepare("UPDATE $table_name_1 SET confirmed=1,paid=1,pending=0 WHERE payment_id=%s", array($payment_id));
                $wpdb->query($query);

                unset(self::$payment_details[$order_id]);

                if(self::is_virtual_in_cart($order_id) == true){
                    $order->update_status('completed', __('Payment has been received.', 'monero_gateway'));
                } else {
                    $order->update_status('processing', __('Payment has been received.', 'monero_gateway'));
                }

            } else if($paid) {
                self::$log->add('Monero_Payments', "[SUCCESS] Payment has been received for order id $order_id and payment id $payment_id");
                $query = $wpdb->prepare("UPDATE $table_name_1 SET paid=1 WHERE payment_id=%s", array($payment_id));
                $wpdb->query($query);

                unset(self::$payment_details[$order_id]);

            } else {
                $timestamp_created = new DateTime($quote->created);
                $timestamp_now = new DateTime($quote->now);
                $order_age_seconds = $timestamp_now->getTimestamp() - $timestamp_created->getTimestamp();
                if($order_age_seconds > self::$valid_time) {
                    self::$log->add('Monero_Payments', "[FAILED] Payment has expired for order id $order_id and payment id $payment_id");
                    $query = $wpdb->prepare("UPDATE $table_name_1 SET pending=0 WHERE payment_id=%s", array($payment_id));
                    $wpdb->query($query);

                    unset(self::$payment_details[$order_id]);

                    $order->update_status('cancelled', __('Payment has expired.', 'monero_gateway'));
                }
            }
        }
    }

    protected static function check_payment_rpc($subaddress)
    {
        $txs = array();
        $address_index = self::$monero_wallet_rpc->get_address_index($subaddress);
        if(isset($address_index['index']['minor'])){
          $address_index = $address_index['index']['minor'];
        }
        else {
          self::$log->add('Monero_Gateway', '[ERROR] Couldn\'t get address index of subaddress: ' . $subaddress);
          return $txs;
        }
        $payments = self::$monero_wallet_rpc->get_transfers(array( 'in' => true, 'pool' => true, 'subaddr_indices' => array($address_index)));
        if(isset($payments['in'])) {
          foreach($payments['in'] as $payment) {
              $txs[] = array(
                  'amount' => $payment['amount'],
                  'txid' => $payment['txid'],
                  'height' => $payment['height']
              );
          }
        }
        if(isset($payments['pool'])) {
          foreach($payments['pool'] as $payment) {
              $txs[] = array(
                  'amount' => $payment['amount'],
                  'txid' => $payment['txid'],
                  'height' => $payment['height']
              );
          }
        }
        return $txs;
    }

    protected static function get_payment_details($order_id)
    {
        if(!is_integer($order_id))
            $order_id = $order_id->get_id();

        if(isset(self::$payment_details[$order_id]))
            return self::$payment_details[$order_id];

        global $wpdb;
        $table_name_1 = $wpdb->prefix.'monero_gateway_quotes';
        $table_name_2 = $wpdb->prefix.'monero_gateway_quotes_txids';
        $query = $wpdb->prepare("SELECT *, $table_name_1.payment_id AS payment_id, $table_name_1.amount AS amount_total, $table_name_2.amount AS amount_paid, NOW() as now FROM $table_name_1 LEFT JOIN $table_name_2 ON $table_name_1.payment_id = $table_name_2.payment_id WHERE order_id=%d", array($order_id));
        $details = $wpdb->get_results($query);
        if (count($details)) {
            $txs = array();
            $heights = array();
            $amount_paid = 0;
            foreach($details as $tx) {
                if(!isset($tx->txid))
                    continue;
                $txs[] = array(
                    'txid' => $tx->txid,
                    'height' => $tx->height,
                    'amount' => $tx->amount_paid,
                    'amount_formatted' => self::format_monero($tx->amount_paid)
                );
                $amount_paid += $tx->amount_paid;
                $heights[] = $tx->height;
            }

            usort($txs, function($a, $b) {
                if($a['height'] == 0) return -1;
                return $b['height'] - $a['height'];
            });

            if(count($heights) && !in_array(0, $heights)) {
                $height = get_transient('monero_gateway_network_height');
                $highest_block = max($heights);
                $confirms = $height - $highest_block;
                $blocks_to_confirm = self::$confirms - $confirms;
            } else {
                $blocks_to_confirm = self::$confirms;
            }
            $time_to_confirm = self::format_seconds_to_time($blocks_to_confirm * MONERO_GATEWAY_DIFFICULTY_TARGET);

            $amount_total = $details[0]->amount_total;
            $amount_due = max(0, $amount_total - $amount_paid);

            $timestamp_created = new DateTime($details[0]->created);
            $timestamp_now = new DateTime($details[0]->now);

            $order_age_seconds = $timestamp_now->getTimestamp() - $timestamp_created->getTimestamp();
            $order_expires_seconds = self::$valid_time - $order_age_seconds;

            $address = self::$address;
            $payment_id = self::sanatize_id($details[0]->payment_id);

            if ($details[0]->pending && strlen($payment_id) === 16 && self::$confirm_type === 'viewkey') {
                return __('Please contact the store to check this older invoice before sending payment.', 'monero_gateway');
            }
            if(strlen($payment_id) === 95) {
                $integrated_addr = $payment_id;
            } else {
                if ($address) {
                    $decoded_address = self::$cryptonote->decode_address($address);
                    $pub_spendkey = $decoded_address['spendkey'];
                    $pub_viewkey = $decoded_address['viewkey'];
                    $integrated_addr = self::$cryptonote->integrated_addr_from_keys($pub_spendkey, $pub_viewkey, $payment_id);
                } else {
                    self::$log->add('Monero_Gateway', '[ERROR] Merchant has not set Monero address');
                    return __('Payment details are unavailable. Please contact the store before sending payment.', 'monero_gateway');
                }
            }

            $status = '';
            $paid = $details[0]->paid == 1;
            $confirmed = $details[0]->confirmed == 1;
            $pending = $details[0]->pending == 1;

            $verifying = false;
            if ($pending && self::$confirm_type === 'viewkey') {
                $order = wc_get_order($order_id);
                // A store manager can close an order before the next scanner run.
                $pending = $order && $order->has_status('on-hold') && $order->get_payment_method() === self::$_id;
                $scan = $order ? $order->get_meta('_monero_scan') : null;
                $verifying = $pending && (!empty($scan['verifying']) || (!$paid && $order_expires_seconds <= 0));
            }

            if($confirmed) {
                $status = 'confirmed';
            } elseif ($verifying) {
                $status = 'verifying';
            } else if($paid) {
                $status = 'paid';
            } else if($pending && $order_expires_seconds > 0) {
                if(count($txs)) {
                    $status = 'partial';
                } else {
                    $status = 'unpaid';
                }
            } else {
                if(count($txs)) {
                    $status = 'expired_partial';
                } else {
                    $status = 'expired';
                }
            }

            $amount_formatted = self::format_monero($amount_due);
            $qrcode_uri = 'monero:'.$integrated_addr.'?tx_amount='.$amount_formatted;
            $my_order_url = wc_get_endpoint_url('view-order', $order_id, wc_get_page_permalink('myaccount'));

            $payment_details = array(
                'order_id' => $order_id,
                'payment_id' => $payment_id,
                'integrated_address' => $integrated_addr,
                'qrcode_uri' => $qrcode_uri,
                'my_order_url' => $my_order_url,
                'rate' => $details[0]->rate,
                'rate_formatted' => sprintf('%.8f', $details[0]->rate / 1e8),
                'currency' => $details[0]->currency,
                'amount_total' => $amount_total,
                'amount_paid' => $amount_paid,
                'amount_due' => $amount_due,
                'amount_total_formatted' => self::format_monero($amount_total),
                'amount_paid_formatted' => self::format_monero($amount_paid),
                'amount_due_formatted' => self::format_monero($amount_due),
                'status' => $status,
                'created' => $details[0]->created,
                'order_age' => $order_age_seconds,
                'order_expires' => self::format_seconds_to_time($order_expires_seconds),
                'blocks_to_confirm' => $blocks_to_confirm,
                'time_to_confirm' => $time_to_confirm,
                'txs' => $txs
            );
            self::$payment_details[$order_id] = $payment_details;
            return $payment_details;
        } else {
            return __('Payment details are unavailable. Please contact the store before sending payment.', 'monero_gateway');
        }

    }

    public static function get_payment_details_ajax() {

        if (isset($_GET['order_id'])) {
            $order_id = absint($_GET['order_id']);
            $order = wc_get_order($order_id);
            $key = isset($_GET['key']) ? wc_clean(wp_unslash($_GET['key'])) : '';
            if (!$order || !is_string($key) || !$key || !hash_equals($order->get_order_key(), $key)) {
                wp_send_json_error(null, 404);
            }

            if($order->get_payment_method() != self::$_id)
                self::ajax_output(array('error' => '[ERROR] Order not paid for with Monero'));
    
            $details = self::get_payment_details($order);
            if(!is_array($details))
                self::ajax_output(array('error' => $details));
    
            self::ajax_output($details);
        }
    }
    public static function ajax_output($response) {
        header('Content-type: application/json');
        if (ob_get_length() > 0){
            ob_clean();
        }
        echo json_encode($response);
        wp_die();
    }

    public static function admin_order_page($post)
    {
        $order = $post instanceof WC_Order ? $post : wc_get_order($post->ID);
        if (!$order || $order->get_payment_method() !== self::$_id)
            return;

        $method_title = self::$_title;
        $details = self::get_payment_details($order);
        if(!is_array($details)) {
            $error = $details;
            include MONERO_GATEWAY_PLUGIN_DIR . '/templates/monero-gateway/admin/order-history-error-page.php';
            return;
        }
        include MONERO_GATEWAY_PLUGIN_DIR . '/templates/monero-gateway/admin/order-history-page.php';
    }

    public static function customer_order_page($order)
    {
        if(is_integer($order)) {
            $order_id = $order;
            $order = wc_get_order($order_id);
        } else {
            $order_id = $order->get_id();
        }

        if($order->get_payment_method() != self::$_id)
            return;

        $method_title = self::$_title;
        $details = self::get_payment_details($order_id);
        if(!is_array($details)) {
            $error = $details;
            include MONERO_GATEWAY_PLUGIN_DIR . '/templates/monero-gateway/customer/order-error-page.php';
            return;
        }
        $show_qr = self::$show_qr;
        $details_json = wp_json_encode($details, JSON_HEX_TAG);
        $ajax_url = add_query_arg('key', $order->get_order_key(), WC_AJAX::get_endpoint('monero_gateway_payment_details'));
        include MONERO_GATEWAY_PLUGIN_DIR . '/templates/monero-gateway/customer/order-page.php';
    }

    public static function customer_order_email($order)
    {
        if(is_integer($order)) {
            $order_id = $order;
            $order = wc_get_order($order_id);
        } else {
            $order_id = $order->get_id();
        }

        if($order->get_payment_method() != self::$_id)
            return;

        $method_title = self::$_title;
        $details = self::get_payment_details($order_id);
        if(!is_array($details)) {
            $error = $details;
            include MONERO_GATEWAY_PLUGIN_DIR . '/templates/monero-gateway/customer/order-email-error-block.php';
            return;
        }
        // WooCommerce sends the email inside payment_complete(), before the quote update.
        if ($order->is_paid() && $order->get_meta('_monero_start')) {
            $details['status'] = 'confirmed';
        }
        include MONERO_GATEWAY_PLUGIN_DIR . '/templates/monero-gateway/customer/order-email-block.php';
    }

    public static function get_id()
    {
        return self::$_id;
    }

    public static function get_confirm_type()
    {
        return self::$confirm_type;
    }

    public static function use_qr_code()
    {
        return self::$show_qr;
    }

    public static function use_monero_price()
    {
        return self::$use_monero_price;
    }


    public static function convert_wc_price($price, $currency, $price_html = '')
    {
        $rate = self::get_live_rate($currency);
        if ($rate <= 0)
            return $price_html;
        $monero_amount = intval(MONERO_GATEWAY_ATOMIC_UNITS_POW * 1e8 * $price / $rate) / MONERO_GATEWAY_ATOMIC_UNITS_POW;
        $monero_amount_formatted = sprintf('%.'.self::$use_monero_price_decimals.'f', $monero_amount);

        return <<<HTML
            <span class="woocommerce-Price-amount amount" data-price="$price" data-currency="$currency"
        data-rate="$rate" data-rate-type="live">
            $monero_amount_formatted
            <span class="woocommerce-Price-currencySymbol">XMR</span>
        </span>

HTML;
    }

    public static function convert_wc_price_order($price_html, $order)
    {
        if($order->get_payment_method() != self::$_id)
            return $price_html;

        $order_id = $order->get_id();
        $payment_details = self::get_payment_details($order_id);
        if(!is_array($payment_details))
            return $price_html;

        // Experimental regex, may fail with other custom price formatters
        $match_ok = preg_match('/data-price="([^"]*)"/', $price_html, $matches);
        if($match_ok !== 1) // regex failed
            return $price_html;

        $price = array_pop($matches);
        $currency = $payment_details['currency'];
        $rate = $payment_details['rate'];
        if ($rate <= 0)
            return $price_html;
        $monero_amount = intval(MONERO_GATEWAY_ATOMIC_UNITS_POW * 1e8 * $price / $rate) / MONERO_GATEWAY_ATOMIC_UNITS_POW;
        $monero_amount_formatted = sprintf('%.'.MONERO_GATEWAY_ATOMIC_UNITS.'f', $monero_amount);

        return <<<HTML
            <span class="woocommerce-Price-amount amount" data-price="$price" data-currency="$currency"
        data-rate="$rate" data-rate-type="fixed">
            $monero_amount_formatted
            <span class="woocommerce-Price-currencySymbol">XMR</span>
        </span>

HTML;
    }

    public static function get_live_rate($currency)
    {
        $currency = strtoupper($currency);
        if (in_array($currency, array('MONERO', 'XMR'), true))
            return 100000000;

        if (array_key_exists($currency, self::$rates))
            return self::$rates[$currency];

        global $wpdb;
        $table_name = $wpdb->prefix.'monero_gateway_live_rates';
        $settings = get_option('woocommerce_monero_gateway_settings', array());
        $minutes = (int) ($settings['rate_stale_minutes'] ?? 30);
        // Existing invoices keep their quoted rate during a feed outage.
        $query = $wpdb->prepare(
            "SELECT rate FROM $table_name WHERE currency = %s AND rate > 0 AND updated > NOW() - INTERVAL %d MINUTE AND updated <= NOW()",
            $currency, max(1, min(10080, $minutes))
        );

        $rate = $wpdb->get_var($query);
        self::$rates[$currency] = $rate;

        return $rate;
    }

    protected static function sanatize_id($payment_id)
    {
        // Limit payment id to alphanumeric characters
        $sanatized_id = preg_replace("/[^a-zA-Z0-9]+/", "", $payment_id);
        return $sanatized_id;
    }

    protected static function is_virtual_in_cart($order_id)
    {
        $order = wc_get_order($order_id);
        $items = $order->get_items();
        $cart_size = count($items);
        $virtual_items = 0;

        foreach ( $items as $item ) {
            $product = new WC_Product( $item['product_id'] );
            if ($product->is_virtual()) {
                $virtual_items += 1;
            }
        }
        return $virtual_items == $cart_size;
    }

    public static function format_monero($atomic_units) {
        if (self::$confirm_type === 'viewkey')
            return bcdiv((string) $atomic_units, '1000000000000', 12);
        return sprintf(MONERO_GATEWAY_ATOMIC_UNITS_SPRINTF, $atomic_units / MONERO_GATEWAY_ATOMIC_UNITS_POW);
    }

    public static function format_seconds_to_time($seconds)
    {
        $units = array();

        $dtF = new \DateTime('@0');
        $dtT = new \DateTime("@$seconds");
        $diff = $dtF->diff($dtT);

        $d = $diff->format('%a');
        $h = $diff->format('%h');
        $m = $diff->format('%i');

        if($d == 1)
            $units[] = "$d day";
        else if($d > 1)
            $units[] = "$d days";

        if($h == 0 && $d != 0)
            $units[] = "$h hours";
        else if($h == 1)
            $units[] = "$h hour";
        else if($h > 0)
            $units[] = "$h hours";

        if($m == 1)
            $units[] = "$m minute";
        else
            $units[] = "$m minutes";

        return implode(', ', $units) . ($seconds < 0 ? ' ago' : '');
    }

}
