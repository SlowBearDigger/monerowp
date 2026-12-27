<?php
defined('ABSPATH') || exit;

// WooCommerce writes the payment note before saving and runs status hooks even
// when the save fails. Only delay those effects for scanner settlements.
trait Monero_Settlement
{
    private $payment_note;

    public function add_order_note($note, $is_customer_note = 0, $added_by_user = false, $meta_data = array())
    {
        if (!$is_customer_note && !$added_by_user && ($meta_data['note_group'] ?? '') === 'payment'
            && isset($this->get_changes()['status']) && !$this->payment_note) {
            $this->payment_note = array($note, $meta_data);
            return 0;
        }
        return parent::add_order_note($note, $is_customer_note, $added_by_user, $meta_data);
    }

    protected function status_transition()
    {
        $saved = wc_get_order($this->get_id());
        if (!$saved || isset($this->get_changes()['status'])
            || $saved->get_status('edit') !== $this->get_status('edit')) {
            $this->payment_note = null;
            throw new RuntimeException(__('Could not save the Monero order status.', 'monero_gateway'));
        }
        if ($this->payment_note) {
            list($note, $metadata) = $this->payment_note;
            $this->payment_note = null;
            try {
                parent::add_order_note($note, false, false, $metadata);
            } catch (Exception $error) {
                // A note extension must not interrupt an already saved payment.
                wc_get_logger()->error('Could not finish the Monero payment note for order '.$this->get_id());
            }
        }
        parent::status_transition();
    }
}

final class Monero_Settlement_Order extends WC_Order
{
    use Monero_Settlement;
}

if (class_exists(\Automattic\WooCommerce\Admin\Overrides\Order::class)) {
    final class Monero_Admin_Settlement_Order extends \Automattic\WooCommerce\Admin\Overrides\Order
    {
        use Monero_Settlement;
    }
}
