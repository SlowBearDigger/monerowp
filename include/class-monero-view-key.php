<?php
defined('ABSPATH') || exit;

require_once __DIR__.'/class-monero-util.php';
require_once __DIR__.'/class-monero-scanner.php';

final class Monero_View_Key
{
    private $scanner;
    private $address;
    private $key;
    private $network;

    public function __construct($node, $address, $key)
    {
        $this->address = trim((string) $address);
        $this->key = trim((string) $key);
        $prefix = substr($this->address, 0, 1);
        $this->network = array('4' => 'mainnet', '5' => 'stagenet', '9' => 'testnet', 'A' => 'testnet')[$prefix] ?? null;
        $nodes = Monero_Node_Config::normalize_list($node);
        if (count($nodes) === 1 && $this->network && Monero_Util::crypto_ready() && PHP_INT_SIZE === 8) {
            $this->scanner = new Monero_Scanner($nodes, $this->network);
        }
    }

    public function height()
    {
        if (!$this->scanner || strlen($this->address) !== 95 || !preg_match('/^[0-9a-f]{64}$/iD', $this->key)
            || !$this->scanner->address_valid($this->address)
            || !$this->scanner->verify_keys($this->address, $this->key)['key_match']) {
            return null;
        }
        $info = $this->scanner->node_info();
        if ($info['nettype'] !== $this->network || $info['height'] < 2) {
            return null;
        }
        return $info['height'];
    }

    public function destination($order)
    {
        $id = $order->get_id();
        if (!$this->scanner || $id < 1 || $id > 4294967295) {
            return null;
        }
        return $this->scanner->subaddress(0, $id, $this->key, $this->address)['address'] ?? null;
    }

    public function scan($order, $quote, $tip, $confirmations, $lifetime)
    {
        global $wpdb;
        $id = $order->get_id();
        $lock = 'monero_'.md5($wpdb->prefix.$id);
        if (!$wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 0)", $lock))) {
            return;
        }
        try {
            $order = wc_get_order($id);
            if (!$order || $order->get_payment_method() !== 'monero_gateway') {
                return;
            }
            $start = (int) $order->get_meta('_monero_start');
            if (!$start || $start >= $tip || $quote->payment_id !== $this->destination($order)) {
                return;
            }
            $quotes = $wpdb->prefix.'monero_gateway_quotes';
            if ($order->has_status('on-hold')) {
                $this->update($order, $quote, $start, $tip, $confirmations, $lifetime);
            }
            // A retry can finish the quote after an interrupted WooCommerce update.
            if ($order->is_paid() || $order->has_status('cancelled')) {
                $paid = (int) $order->is_paid();
                $wpdb->update($quotes, array('pending'=>0, 'confirmed'=>$paid, 'paid'=>$paid), array('order_id'=>$id));
            }
        } finally {
            $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lock));
        }
    }

    private function update($order, $quote, $start, $tip, $confirmations, $lifetime)
    {
        global $wpdb;
        $address = $quote->payment_id;
        $state = $order->get_meta('_monero_scan');
        $cursor = $state['cursor'] ?? null;
        $from = $cursor['height'] ?? max($start, ($state['height'] ?? $start) - 3);
        $this->scanner->set_time_budget(20);
        $rows = $this->scanner->verify_payments($state['txids'] ?? array(), $address, $this->key, array('tip'=>$tip));
        if ($rows === null) {
            return;
        }
        $scan = $this->scanner->scan_all($address, $this->key, $from, $tip - 1, array(
            'tip'=>$tip, 'cursor'=>$cursor, 'restore_height'=>$start, 'retain_anchor'=>true
        ));
        if ($scan['reset']) {
            $order->update_meta_data('_monero_scan', array('txids'=>$state['txids'] ?? array()));
            $order->save_meta_data();
            return;
        }
        $rows = array_merge($rows, $scan['matches']);
        $expired = strtotime($quote->now) - strtotime($quote->created) > $lifetime;
        // A pending transfer must not be lost just because the invoice timer ran out.
        if ($confirmations === 0 || ($expired && !$rows && $scan['scanned_to'] === $tip - 1)) {
            $pool = $this->scanner->scan_pool($address, $this->key);
            if ($pool !== null) {
                $rows = array_merge($rows, $pool);
            }
        }
        $rows = Monero_Util::dedup_outputs($rows);
        $result = Monero_Util::summarize_payments($rows, $quote->amount_total, 0, $confirmations);
        // Store receipts and their cursor together so a failed write can only repeat work.
        $next = array('cursor'=>$scan['cursor'], 'height'=>$scan['scanned_to'],
            'txids'=>array_values(array_unique($result['txids'])));
        $order->update_meta_data('_monero_scan', $next);
        $order->save_meta_data();
        $order->read_meta_data(true);
        if ($order->get_meta('_monero_scan') !== $next) {
            return;
        }

        $transactions = array();
        foreach ($rows as $row) {
            if (empty($row['commitment_ok']) || !empty($row['double_spend_seen'])) {
                continue;
            }
            $hash = $row['txid'];
            $transactions[$hash]['amount'] = bcadd($transactions[$hash]['amount'] ?? '0', $row['amount_atomic'], 0);
            $transactions[$hash]['height'] = $row['in_pool'] ? 0 : $tip - $row['confirmations'];
        }
        $table = $wpdb->prefix.'monero_gateway_quotes_txids';
        if ($wpdb->query('START TRANSACTION') === false) {
            return;
        }
        $committed = false;
        try {
            if ($wpdb->delete($table, array('payment_id'=>$address)) === false) {
                return;
            }
            foreach ($transactions as $hash=>$data) {
                if (!$wpdb->insert($table, array('payment_id'=>$address, 'txid'=>$hash) + $data)) {
                    return;
                }
            }
            $paid = (int) ($result['shortfall_pico'] === '0');
            if ($wpdb->update($wpdb->prefix.'monero_gateway_quotes', array('paid'=>$paid), array('order_id'=>$order->get_id())) === false
                || $wpdb->query('COMMIT') === false) {
                return;
            }
            $committed = true;
        } finally {
            if (!$committed) {
                $wpdb->query('ROLLBACK');
            }
        }
        if ($result['paid']) {
            $order->payment_complete(reset($result['txids']));
        } elseif ($expired && !$rows && $scan['scanned_to'] === $tip - 1 && $pool === array()) {
            $order->update_status('cancelled', __('Payment has expired.', 'monero_gateway'));
        }
    }
}
