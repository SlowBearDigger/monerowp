(function () {
    var data = window.wc.wcSettings.getSetting('monero_gateway_data', {});
    var decode = window.wp.htmlEntities.decodeEntities;
    var label = decode(data.title || 'Monero Gateway');
    var description = window.wp.element.createElement('div', null, decode(data.description || ''));

    window.wc.wcBlocksRegistry.registerPaymentMethod({
        name: 'monero_gateway',
        label: label,
        ariaLabel: label,
        content: description,
        edit: description,
        canMakePayment: function () { return true; },
        supports: { features: data.supports || ['products'] }
    });
})();
