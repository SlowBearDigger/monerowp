/*
 * Copyright (c) 2018, Ryo Currency Project
*/
let monero_order_state;

function monero_showNotification(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = type;
    toast.textContent = message;
    document.getElementById('monero_toast').appendChild(toast);
    setTimeout(() => toast.remove(), 2500);
}

function monero_showQR(show = true) {
    const dialog = document.getElementById('monero_qr_code_container');
    if (show) {
        dialog.showModal();
    } else {
        dialog.close();
    }
}

function monero_scheduleRefresh() {
    if (!['confirmed', 'expired', 'expired_partial'].includes(monero_details.status)) {
        setTimeout(monero_fetchDetails, 30000);
    }
}

async function monero_fetchDetails() {
    const url = new URL(monero_ajax_url, location.href);
    url.searchParams.set('order_id', monero_details.order_id);
    try {
        const response = await fetch(url, {cache: 'no-store'});
        if (!response.ok) throw new Error('Payment status unavailable');
        const details = await response.json();
        if (details.error || details.order_id !== monero_details.order_id || !Array.isArray(details.txs)) {
            throw new Error('Invalid payment status');
        }
        if (details.status === 'confirmed') {
            // WooCommerce renders download links on the server after confirmation.
            location.reload();
            return;
        }
        monero_details = details;
    } catch (error) {
        // Do not offer a second payment until the store confirms the balance.
        monero_updateDetails('verifying');
        monero_scheduleRefresh();
        return;
    }
    monero_updateDetails();
    monero_scheduleRefresh();
}

function monero_updateDetails(status = monero_details.status) {
    const details = monero_details;
    const canPay = status === 'unpaid' || status === 'partial';
    const messages = document.getElementById('monero_payment_messages');
    for (const message of messages.children) {
        message.style.display = message.classList.contains('monero_payment_' + status) ? 'inline' : 'none';
    }
    for (const time of messages.querySelectorAll('.monero_payment_expire_time')) {
        time.textContent = details.order_expires;
    }
    messages.querySelector('.monero_confirm_time').textContent = details.time_to_confirm;
    for (const button of messages.closest('section').querySelectorAll('.button-row button')) {
        button.disabled = !canPay;
    }

    document.getElementById('monero_exchange_rate').textContent = '1 XMR = ' + details.rate_formatted + ' ' + details.currency;
    document.getElementById('monero_total_amount').textContent = details.amount_total_formatted;
    document.getElementById('monero_total_paid').textContent = details.amount_paid_formatted;
    document.getElementById('monero_total_due').textContent = details.amount_due_formatted;
    document.getElementById('monero_integrated_address').textContent = details.integrated_address;

    if (monero_show_qr) {
        const qr = document.getElementById('monero_qr_code');
        qr.replaceChildren();
        if (canPay) {
            new QRCode(qr, details.qrcode_uri);
        } else {
            monero_showQR(false);
        }
    }

    const table = document.getElementById('monero_tx_table');
    table.style.display = details.txs.length ? 'table' : 'none';
    const body = table.tBodies[0];
    body.replaceChildren();
    for (const tx of details.txs) {
        const row = body.insertRow();
        row.insertCell().textContent = tx.txid;
        row.insertCell().textContent = Number(tx.height) ? tx.height : 'N/A';
        row.insertCell().textContent = tx.amount_formatted + ' XMR';
        for (const cell of row.cells) {
            cell.dataset.title = table.tHead.rows[0].cells[cell.cellIndex].textContent;
        }
        if (!monero_order_state.txs.some(old => old.txid === tx.txid && old.amount === tx.amount)) {
            monero_showNotification('Transaction received for ' + tx.amount_formatted + ' XMR');
        }
    }

    if (details.status !== monero_order_state.status) {
        switch (details.status) {
            case 'paid':
                monero_showNotification('Your order has been paid in full');
                break;
            case 'confirmed':
                monero_showNotification('Your order has been confirmed');
                break;
            case 'expired':
            case 'expired_partial':
                monero_showNotification('Your order has expired', 'error');
                break;
        }
    }
    monero_order_state = details;
}

document.addEventListener('DOMContentLoaded', () => {
    if (typeof monero_details === 'undefined') return;
    monero_order_state = monero_details;
    monero_updateDetails();
    document.getElementById('monero_fallback').hidden = true;
    monero_scheduleRefresh();
    new ClipboardJS('.monero_details_row .clipboard').on('success', event => {
        event.clearSelection();
        if (event.trigger.disabled) return;
        const address = event.trigger.dataset.clipboardTarget === '#monero_integrated_address';
        monero_showNotification(address ? 'Copied destination address!' : 'Copied total amount due!');
    }).on('error', () => monero_showNotification('Select the text and copy it manually.', 'error'));
});
