<?php
/**
 * Vendored Monero cryptography.
 *
 * MoneroPHP source revisions and local adaptations are recorded in
 * LICENSES.md. Keccak.php is based on
 * kornrunner/php-keccak commit a166c2eb859a21089a6e004949d35b5f9dd0687b.
 * See LICENSES.md for attribution and license terms.
 *
 * Requires the GMP, BCMath, and Mbstring PHP extensions.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

$xmrpay_vendor = __DIR__;
require_once $xmrpay_vendor . '/Keccak.php';     // MoneroWP\Vendor\kornrunner\Keccak
require_once dirname(__DIR__, 2) . '/class-monero-base58.php';     // MoneroWP\Vendor\MoneroPhp\base58
require_once $xmrpay_vendor . '/Varint.php';     // ...\Varint
require_once dirname(__DIR__, 2) . '/crypto/ed25519.php';    // ...\ed25519
require_once $xmrpay_vendor . '/Cryptonote.php'; // ...\Cryptonote (uses MoneroWP\Vendor\kornrunner\Keccak + the above)
