<?php
// Run with timeout 180s php tests/payment-id.php, with and without GMP.
if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', dirname(__DIR__) . '/');
define('MONERO_GATEWAY_ADDRESS_PREFIX', 0x12);
define('MONERO_GATEWAY_ADDRESS_PREFIX_INTEGRATED', 0x13);
require ABSPATH . 'include/class-monero-cryptonote.php';

// Public test wallet from monero-project/monero, tests/functional_tests/wallet.py at 8308dee.
// Monero 0.18.4.0 regtest encrypted the short ID in the final eight bytes of this transaction extra.
$view = '49774391fa5e8d249fc2c5b45dadef13534bf2483dede880dac88f061e809100';
$extra = '01459eade6b025c16269034554aa055af06550f8e3fc6308410f658d7c8472eb65020901d0bacb1d014c1569';
$encrypted = substr($extra, -16);
$original = bcscale();
try {
    foreach ([0, 2, 8, 12] as $scale) {
        bcscale($scale);
        $crypto = new Monero_Cryptonote();
        $public = $crypto->txpub_from_extra($extra);
        $id = $crypto->stealth_payment_id($encrypted, $public, $view);
        if ($id !== '0123456789abcdef' || bcscale() !== $scale) {
            throw new RuntimeException("Legacy payment ID failed at BCMath scale $scale");
        }
    }
} finally {
    bcscale($original);
}
echo "Legacy payment ID passed\n";
