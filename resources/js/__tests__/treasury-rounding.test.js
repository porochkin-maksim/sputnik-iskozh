import { describe, it, expect, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import TreasuryPaymentModal from '../components/treasury/TreasuryPaymentModal.vue';
import { ApiTreasuryPay } from '@api';

vi.mock('@api', () => ({ ApiTreasuryPay: vi.fn().mockResolvedValue({}) }));

async function open (debt, accountBalance = 0) {
    const wrapper = mount(TreasuryPaymentModal, {
        props: {
            visible: false,
            invoice: { id: 91, cost: debt, paid: 0, claims: [{ id: 3, delta: debt }] },
            debt, accountBalance, accountId: 7,
        },
    });
    await wrapper.setProps({ visible: true });
    return wrapper;
}

describe('Округление наличных', () => {
    it('показывает предварительный расчёт и позволяет вернуться к точной сумме', async () => {
        const wrapper = await open(1234.57, 100.20);
        const checkbox = wrapper.get('.treasury-modal__balance input');
        expect(checkbox.element.checked).toBe(false);
        await checkbox.setValue(true);
        expect(wrapper.text()).toContain('-0,37');
        expect(wrapper.find('.treasury-keypad').exists()).toBe(false);
        await checkbox.setValue(false);
        expect(wrapper.get('.treasury-modal__amount-value').text().replace(/\s/g, '')).toBe('1134,37');
        expect(ApiTreasuryPay).not.toHaveBeenCalled();
        await checkbox.setValue(true);
        await wrapper.get('.treasury-modal__btn--pay').trigger('click');
        await flushPromises();
        expect(ApiTreasuryPay).toHaveBeenCalledWith({}, {
            account_id: 7, amount: 1134, round_invoice_id: 91, cash_cents: 113437, allocations: [],
            idempotencyKey: expect.any(String), expectedBalance: 10020,
        });
        wrapper.unmount();
    });

    it.each([0.49, 100])('не предлагает округление для %s', async (amount) => {
        const wrapper = await open(amount);
        expect(wrapper.find('.treasury-modal__balance input').exists()).toBe(false);
        wrapper.unmount();
    });

    it('округляет половину вверх и скрывает опцию при частичной оплате', async () => {
        const wrapper = await open(1.50);
        const checkbox = wrapper.get('.treasury-modal__balance input');
        await checkbox.setValue(true);
        expect(wrapper.get('.treasury-modal__balance-row--total').text()).toContain('2,00');
        await checkbox.setValue(false);
        await wrapper.get('.treasury-keypad__key--backspace').trigger('click');
        expect(wrapper.find('.treasury-modal__balance input').exists()).toBe(false);
        wrapper.unmount();
    });
});
