import { expect, it } from 'vitest';
import { claimCost } from '../components/admin/invoices/claims/claim-block/claimCost.js';

it('округляет только произведение тарифа и количества', () => {
    expect(claimCost('1,005', 1)).toBe('1.01');
    expect(claimCost('1.005', 2)).toBe('2.01');
    expect(claimCost(1.005001, '1.750001')).toBe('1.76');
    expect(claimCost('0.01', '0.499999')).toBe('0.00');
    expect(claimCost('0.01', '0.5')).toBe('0.01');
    expect(claimCost('0.0000001', 1)).toBeNull();
    expect(claimCost(1, 0)).toBeNull();
});
