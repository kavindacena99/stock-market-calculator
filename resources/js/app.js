const entry = document.querySelector('#entry');
if (entry) {
    const fields = entry.elements;
    const cents = value => {
        if (!/^\d+(\.\d{1,6})?$/.test(value)) return 0n;
        const [whole, fraction = ''] = value.split('.');
        return BigInt(whole + fraction.padEnd(6, '0'));
    };
    const round = units => (units + 5000n) / 10000n;
    const money = value => (value < 0n ? '-' : '') +
        (value < 0n ? -value : value).toString().padStart(3,'0').replace(/(..)$/,'.$1');
    function preview() {
        const breakdown = fields.mode.value === 'breakdown';
        document.querySelector('#parts').hidden = !breakdown;
        document.querySelector('#combined').hidden = breakdown;
        const gross = round(cents(fields.price.value) * BigInt(/^\d+$/.test(fields.quantity.value) ? fields.quantity.value : 0));
        const charges = breakdown ? entry.querySelectorAll('#parts input:not([name=label])') : [fields.fees];
        const fees = Array.from(charges).reduce((sum, input) => sum + round(cents(input.value)), 0n);
        const net = fields.side.value === 'BUY' ? gross + fees : gross - fees;
        entry.querySelector('output').textContent = 'Gross ' + money(gross) + '  /  Fees ' + money(fees) + '  /  Net ' + money(net);
    }
    entry.addEventListener('input', preview);
    preview();
}
