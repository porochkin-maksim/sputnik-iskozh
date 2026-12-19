<template>
    <form class="border rounded p-3 mb-3" @submit.prevent="submit">
        <h6 id="payment-correction-title" tabindex="-1">{{ titles[kind] }}</h6>
        <template v-if="event">
            <p>Списание №{{ event.allocationId }} на {{ money(event.amount) }}.</p>
            <div v-if="kind === 'reallocate'" class="mb-2">
                <label for="payment-correction-target" class="form-label">Новое начисление</label>
                <select id="payment-correction-target" v-model="targetId" class="form-select" :disabled="busy" required>
                    <option :value="null" disabled>Выберите начисление</option>
                    <option v-for="claim in targets" :key="claim.id" :value="claim.id">
                        Счёт №{{ claim.invoiceId }} · №{{ claim.id }} {{ claim.name }} · {{ money(claim.remaining) }}
                    </option>
                </select>
                <p v-if="!targets.length" class="text-secondary">Нет открытых начислений с достаточным остатком.</p>
                <p v-if="target">Остаток выбранного начисления после переноса — {{ money(target.remaining - amount) }}.</p>
            </div>
        </template>
        <template v-else-if="kind === 'reissue'">
            <p>Сегодня будет зарегистрировано {{ money(billing.cost) }} с автоматическим погашением долга.</p>
            <label for="correct-number">Номер участка</label>
            <input id="correct-number" v-model.trim="number" class="form-control mb-2" :disabled="busy" required>
            <label for="correct-invoice">Номер счёта на этом участке</label>
            <input id="correct-invoice" v-model.number="invoiceId" class="form-control mb-2" type="number"
                   min="1" :disabled="busy" required>
        </template>
        <template v-else>
            <div v-if="kind === 'refund'" class="mb-2">
                <label for="payment-debit-amount" class="form-label">Сумма фактического возврата, ₽</label>
                <input id="payment-debit-amount" v-model="refund" class="form-control" inputmode="decimal"
                       :disabled="busy" required>
            </div>
            <template v-else>
                <p>Будет отменено поступление на {{ money(amount) }}.</p>
                <p v-if="billing.roundingCancellation">
                    По счёту №{{ billing.roundingCancellation.invoiceId }} будет отменено кассовое округление
                    {{ money(billing.roundingCancellation.rounding) }}.
                    <template v-if="shortfall === 0">
                        Остаток к оплате после отмены — {{ money(billing.roundingCancellation.remaining) }}.
                    </template>
                </p>
            </template>
            <p v-if="shortfall > 0" class="text-danger">
                Освободите {{ money(shortfall) }} из действующих списаний.
            </p>
            <ul v-if="shortfall > 0 && reversibleAllocations.length">
                <li v-for="allocation in reversibleAllocations" :key="allocation.id">
                    Списание №{{ allocation.id }} · Счёт №{{ allocation.invoiceId }} ·
                    {{ allocation.claim || allocation.service }} · {{ money(allocation.amount) }}
                </li>
            </ul>
            <div class="mb-2">
                <label for="payment-debit-reference" class="form-label">Номер документа</label>
                <input id="payment-debit-reference" v-model.trim="reference" class="form-control" maxlength="255"
                       :disabled="busy" required>
            </div>
        </template>
        <p v-if="after >= 0">Свободно на платеже после операции — {{ money(after) }}.</p>
        <label for="payment-correction-reason" class="form-label">Причина</label>
        <textarea id="payment-correction-reason" v-model.trim="reason" class="form-control" maxlength="255"
                  :disabled="busy" required></textarea>
        <p v-if="error" class="text-danger mt-2" role="alert">{{ error }}</p>
        <div class="d-flex gap-2 mt-2">
            <button type="submit" class="btn btn-primary" :disabled="!valid || busy">Подтвердить</button>
            <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$emit('close')">Закрыть</button>
            <button v-if="error" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$emit('refresh')">
                Обновить данные
            </button>
        </div>
    </form>
</template>

<script setup>
import { computed, ref } from 'vue';
import { ApiAdminPaymentManageCorrection } from '@api';
import { useFormat } from '@composables/useFormat';

const props = defineProps({
    billing: { type: Object, required: true },
    paymentId: { type: Number, required: true },
    kind: { type: String, required: true },
    event: { type: Object, default: null },
});
const emit = defineEmits(['close', 'refresh', 'busy']);
const { formatMoney } = useFormat();
const money = (cents) => formatMoney(cents / 100);
const titles = {
    reissue: 'Регистрация поступления на верном участке',
    reallocate: 'Перераспределение списания',
    reversal: 'Сторно списания',
    refund: 'Регистрация фактического возврата',
    cancellation: 'Отмена ошибочного поступления',
};
const number = ref('');
const invoiceId = ref(null);
const targetId = ref(null);
const reference = ref('');
const reason = ref('');
const refund = ref('');
const error = ref('');
const busy = ref(false);

const amount = computed(() => {
    if (props.event) return props.event.amount;
    if (props.kind === 'cancellation') return props.billing.cost;
    const match = refund.value.trim().match(/^(\d+)(?:[.,](\d{1,2}))?$/);
    if (!match) return 0;
    return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
});
const targets = computed(() => props.billing.targets.filter((claim) =>
    claim.id !== props.event?.claimId && claim.remaining >= amount.value));
const target = computed(() => targets.value.find((claim) => claim.id === targetId.value));
const after = computed(() => {
    if (props.kind === 'reallocate') return props.billing.free;
    if (props.kind === 'reversal') return props.billing.free + amount.value;
    return props.billing.free - amount.value;
});
const shortfall = computed(() => Math.max(0, -after.value));
const reversibleAllocations = computed(() => props.billing.events.filter((entry) => entry.canCorrect));
const valid = computed(() => props.kind === 'reissue'
    ? reason.value && number.value && Number.isSafeInteger(invoiceId.value) && invoiceId.value > 0
    : reason.value && amount.value > 0 && Number.isSafeInteger(amount.value)
    && (props.event || (reference.value && after.value >= 0))
    && (props.kind !== 'reallocate' || target.value));

const submit = async () => {
    if (!valid.value || busy.value) return;
    busy.value = true;
    emit('busy', true);
    error.value = '';
    const data = { kind: props.kind, reason: reason.value };
    if (props.event) {
        data.allocationId = props.event.allocationId;
        data.expectedAmount = props.event.amount;
        data.expectedFree = props.billing.free;
        if (target.value) {
            data.targetId = targetId.value;
            data.expectedTargetRemaining = target.value.remaining;
        }
    }
    else if (props.kind === 'reissue') {
        data.invoiceId = invoiceId.value;
        data.number = number.value;
        data.expectedFree = props.billing.free;
        data.expectedCost = props.billing.cost;
    }
    else {
        data.reference = reference.value;
        data.amount = amount.value;
        data.expectedFree = props.billing.free;
    }
    try {
        await ApiAdminPaymentManageCorrection(props.paymentId, {}, data);
        emit('refresh');
    }
    catch (failure) {
        error.value = failure.response?.data?.message ?? 'Не удалось подтвердить операцию. Проверьте историю платежа.';
    }
    finally {
        busy.value = false;
        emit('busy', false);
    }
};
</script>
