function millionths (value) {
    const text = typeof value === 'number' && Number(value.toFixed(6)) === value
        ? value.toFixed(6)
        : String(value).replace(',', '.');
    if (!/^\d{1,13}(\.\d{1,6})?$/.test(text)) return null;
    const [whole, fraction = ''] = text.split('.');
    return BigInt(whole + fraction.padEnd(6, '0'));
}

export function claimCost (tariff, quantity) {
    const price = millionths(tariff);
    const units = millionths(quantity);
    if (price === null || !units) return null;

    // Произведение имеет 12 дробных знаков, оставляем два с округлением вверх от половины копейки.
    const cents = (price * units + 5000000000n) / 10000000000n;
    if (cents >= 1000000000000000n) return null;
    return (cents / 100n) + '.' + String(cents % 100n).padStart(2, '0');
}
