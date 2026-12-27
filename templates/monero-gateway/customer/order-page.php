<section class="woocommerce-order-details monero-receipt">
    <h2 class="woocommerce-order-details__title"><?php echo esc_html($method_title); ?></h2>
    <p id="monero_fallback">
        <?php
        $messages = array(
            'unpaid' => __('Waiting for your payment.', 'monero_gateway'),
            'partial' => __('Partial payment received. Please pay only the remaining balance.', 'monero_gateway'),
            'paid' => __('Payment detected. Waiting for confirmation.', 'monero_gateway'),
            'confirmed' => __('Payment confirmed. Thank you!', 'monero_gateway'),
            'verifying' => __('We are checking the payment status. Do not pay again. Contact the store if you need help.', 'monero_gateway'),
            'expired' => __('This invoice has expired. Please place a new order.', 'monero_gateway'),
            'expired_partial' => __('This invoice expired after a partial payment. Please contact the store.', 'monero_gateway'),
        );
        echo esc_html($messages[$details['status']]);
        ?>
        <a href=""><?php esc_html_e('Refresh payment status', 'monero_gateway'); ?></a>
    </p>

    <strong id="monero_payment_messages" role="status">

        <span class="monero_payment_unpaid">Send the amount due to the address below. Your order will expire in <span class="monero_payment_expire_time"></span> if payment is not received.</span>

        <span class="monero_payment_partial">Partial payment received. Please pay only the remaining balance. Your order will expire in <span class="monero_payment_expire_time"></span> if payment is not received.</span>

        <span class="monero_payment_paid">Payment detected. Waiting for confirmation. Estimated time remaining: <span class="monero_confirm_time"></span>. <?php if(is_wc_endpoint_url('order-received')): ?><br/>You can <a href="<?php echo esc_url($details['my_order_url']); ?>">check your payment status</a> anytime in your account dashboard.<?php endif; ?></span>

        <span class="monero_payment_confirmed">Your order has been confirmed. Thank you for paying with Monero!</span>

        <span class="monero_payment_verifying"><?php esc_html_e('We are checking the payment status. Do not pay again. Contact the store if you need help.', 'monero_gateway'); ?></span>

        <span class="monero_payment_expired">Your order has expired. Please place another order to complete your purchase.</span>

        <span class="monero_payment_expired_partial">Your order has expired. Please contact the store about your partial payment.</span>

    </strong>

    <ul class="order_details" style="margin-top:30px">
        <li>
            Payment address:
            <strong class="monero_details_row">
                <span class="monero_details_main" id="monero_integrated_address"><?php echo esc_html($details['integrated_address']); ?></span>
                <span class="monero_details_right button-row">
                    <?php if($show_qr): ?>
                    <button type="button" class="button" aria-haspopup="dialog" title="Show QR Code" onclick="monero_showQR()">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 512 512" version="1"><path d="M0 512h233V279H0zm47-186h139v139H47z"/><path d="M93 372h47v47H93zm279 93h47v47h-47zm93 0h47v47h-47z"/><path d="M465 326h-46v-47H279v233h47V372h46v47h140V279h-47zM0 233h233V0H0zM47 47h139v139H47z"/><path d="M93 93h47v47H93zM279 0v233h233V0zm186 186H326V47h139z"/><path d="M372 93h47v47h-47z"/></svg>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="button clipboard" title="Copy Address"
                            data-clipboard-target="#monero_integrated_address">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 512 512" version="1"><path d="M504 118c-6-6-12-8-20-8H365c-11 0-23 3-36 11V27c0-7-3-14-8-19s-12-8-20-8H183c-8 0-16 2-25 6-10 4-17 8-22 13L19 136c-5 5-9 12-13 22-4 9-6 17-6 25v192c0 7 3 14 8 19s12 8 19 8h156v82c0 8 2 14 8 20 5 5 12 8 19 8h274c8 0 14-3 20-8 5-6 8-12 8-20V137c0-8-3-14-8-19zm-175 52v86h-85l85-86zM146 61v85H61l85-85zm56 185c-5 5-10 12-14 21-3 9-5 18-5 25v73H37V183h118c8 0 14-3 20-8 5-6 8-12 8-20V37h109v118l-90 91zm273 229H219V292h119c8 0 14-2 19-8 6-5 8-11 8-19V146h110v329z"/></svg>
                    </button>
                </span>
            </strong>
        </li>
        <li>
            Total due:
            <strong class="monero_details_row">
                <span class="monero_details_main">
                    <span id="monero_total_due"><?php echo esc_html($details['amount_due_formatted']); ?></span> XMR
                </span>
                <span class="monero_details_right button-row">
                    <button type="button" class="button clipboard" title="Copy Amount"
                            data-clipboard-target="#monero_total_due">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 512 512" version="1"><path d="M504 118c-6-6-12-8-20-8H365c-11 0-23 3-36 11V27c0-7-3-14-8-19s-12-8-20-8H183c-8 0-16 2-25 6-10 4-17 8-22 13L19 136c-5 5-9 12-13 22-4 9-6 17-6 25v192c0 7 3 14 8 19s12 8 19 8h156v82c0 8 2 14 8 20 5 5 12 8 19 8h274c8 0 14-3 20-8 5-6 8-12 8-20V137c0-8-3-14-8-19zm-175 52v86h-85l85-86zM146 61v85H61l85-85zm56 185c-5 5-10 12-14 21-3 9-5 18-5 25v73H37V183h118c8 0 14-3 20-8 5-6 8-12 8-20V37h109v118l-90 91zm273 229H219V292h119c8 0 14-2 19-8 6-5 8-11 8-19V146h110v329z"/></svg>
                    </button>
                </span>
            </strong>
        </li>
        <li style="display:none">
            Total order amount:
            <strong>
                <span id="monero_total_amount"><?php echo esc_html($details['amount_total_formatted']); ?></span> XMR
            </strong>
        </li>
        <li>
            Total paid:
            <strong>
                <span id="monero_total_paid"><?php echo esc_html($details['amount_paid_formatted']); ?></span> XMR
            </strong>
        </li>
        <li <?php if (in_array(strtoupper($details['currency']), array('MONERO', 'XMR'), true)) echo 'hidden'; ?>>
            Exchange rate: <strong id="monero_exchange_rate">1 XMR = <?php echo esc_html($details['rate_formatted'].' '.$details['currency']); ?></strong>
        </li>
    </ul>



    <table id="monero_tx_table" style="display:none;">
        <thead>
            <tr>
                <th>Transaction id</th>
                <th>Height</th>
                <th>Amount</th>
            </tr>
        </thead>
        <tbody>
        </tbody>
    </table>
    <dialog id="monero_qr_code_container" aria-label="<?php esc_attr_e('Monero payment QR code', 'monero_gateway'); ?>" onclick="monero_showQR(false)">
        <div id="monero_qr_code"></div>
        <button type="button" autofocus><?php esc_html_e('Close', 'monero_gateway'); ?></button>
    </dialog>

</section>

<div id="monero_toast" role="status"></div>

<script type="text/javascript">
    var monero_show_qr = <?php echo $show_qr ? 'true' : 'false'; ?>;
    var monero_ajax_url = <?php echo wp_json_encode($ajax_url); ?>;
    var monero_details = <?php echo $details_json; ?>;
</script>
