<?php foreach($errors as $error): ?>
<div class="error"><p><strong>Monero Gateway Error</strong>: <?php echo $error; ?></p></div>
<?php endforeach; ?>

<h1>Monero Gateway Settings</h1>

<?php if($confirm_type === 'monero-wallet-rpc'): ?>
<div style="border:1px solid #ddd;padding:5px 10px;">
    <?php
         echo 'Wallet height: ' . $balance['height'] . '</br>';
         echo 'Your balance is: ' . $balance['balance'] . '</br>';
         echo 'Unlocked balance: ' . $balance['unlocked_balance'] . '</br>';
         ?>
</div>
<?php endif; ?>

<table class="form-table">
    <?php echo $settings_html ?>
</table>

<h4><a href="https://github.com/monero-integrations/monerowp">Learn more about using the Monero payment gateway</a></h4>

<script>
function moneroUpdateFields() {
    const field = name => document.getElementById('woocommerce_monero_gateway_' + name);
    const useViewKey = field('confirm_type').value === 'viewkey';
    for (const name of ['monero_address', 'viewkey', 'node_url']) {
        field(name).closest('tr').hidden = !useViewKey;
    }
    for (const name of ['daemon_host', 'daemon_port']) {
        field(name).closest('tr').hidden = useViewKey;
    }
    field('use_monero_price_decimals').closest('tr').hidden = !field('use_monero_price').checked;
}
moneroUpdateFields();
document.getElementById('woocommerce_monero_gateway_confirm_type').addEventListener('change', moneroUpdateFields);
document.getElementById('woocommerce_monero_gateway_use_monero_price').addEventListener('change', moneroUpdateFields);
</script>

<style>
#woocommerce_monero_gateway_monero_address,
#woocommerce_monero_gateway_viewkey {
    width: 100%;
}
</style>