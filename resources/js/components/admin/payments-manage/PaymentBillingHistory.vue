<template>
    <section aria-label="Движение денег по платежу" class="my-3">
        <h5>Движение денег</h5>
        <p>
            Участок {{ payment.accountNumber || 'не указан' }} ·
            {{ channels[billing.source] ?? 'Источник не указан' }}
        </p>
        <p v-if="billing.originalPaymentId">Исходное поступление №{{ billing.originalPaymentId }}</p>
        <p v-if="billing.replacementId">Исправленное поступление №{{ billing.replacementId }}</p>
        <button v-if="billing.canReissue" type="button" class="btn btn-sm btn-outline-primary mb-2"
                :disabled="busy" @click="choose('reissue')">
            Зарегистрировать на верном участке
        </button>
        <dl class="row mb-2">
            <dt class="col-7">Исходная сумма</dt><dd class="col-5 text-end">{{ money(billing.cost) }}</dd>
            <dt class="col-7">Действующие списания</dt><dd class="col-5 text-end">{{ money(billing.allocated) }}</dd>
            <dt class="col-7">Возвращено и отменено</dt><dd class="col-5 text-end">{{ money(billing.debited) }}</dd>
            <dt class="col-7">Свободно на платеже</dt><dd class="col-5 text-end">{{ money(billing.free) }}</dd>
        </dl>
        <div v-if="billing.canDebit" class="d-flex flex-wrap gap-2 mb-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="busy" @click="choose('refund')">
                Зарегистрировать возврат
            </button>
            <button v-if="billing.debited === 0" type="button" class="btn btn-sm btn-outline-danger"
                    :disabled="busy" @click="choose('cancellation')">
                Отменить поступление
            </button>
        </div>
        <payment-correction-form v-if="selection" :key="selection" :billing="billing" :payment-id="payment.id"
                                 :kind="kind" :event="selectedEvent" @close="selection = null"
                                 @busy="busy = $event" @refresh="refresh" />
        <ol v-if="billing.events.length" class="list-group">
            <li v-for="event in billing.events" :key="event.id" class="list-group-item">
                <div class="d-flex justify-content-between gap-2">
                    <strong>{{ kinds[event.kind] ?? event.kind }} №{{ event.id }}</strong>
                    <span class="text-nowrap">{{ money(event.amount) }}</span>
                </div>
                <div class="small text-secondary">
                    {{ event.date ?? 'Дата неизвестна' }}
                    <template v-if="event.invoiceId"> · Счёт №{{ event.invoiceId }}</template>
                    <template v-if="event.serviceId"> · {{ event.service ?? ('Услуга №' + event.serviceId) }}</template>
                    <template v-if="event.claimId"> · Начисление №{{ event.claimId }} {{ event.claim }}</template>
                    <template v-if="event.originalId"> · Исходная операция №{{ event.originalId }}</template>
                    <template v-if="event.actorId"> · {{ event.actor ?? ('Пользователь №' + event.actorId) }}</template>
                    <template v-if="event.reference"> · Документ {{ event.reference }}</template>
                    <template v-if="event.group"> · Группа {{ event.group }}</template>
                </div>
                <div v-if="event.reason">{{ event.reason }}</div>
                <div v-if="event.canCorrect" class="d-flex flex-wrap gap-2 mt-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="busy"
                            @click="choose('reallocate', event)">Перераспределить</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" :disabled="busy"
                            @click="choose('reversal', event)">Сторнировать</button>
                </div>
            </li>
        </ol>
        <p v-else class="text-secondary">Операций в журнале пока нет.</p>
    </section>
</template>

<script setup>
import { nextTick, ref } from 'vue';
import { useFormat } from '@composables/useFormat';
import PaymentCorrectionForm from './PaymentCorrectionForm.vue';

defineProps({
    payment: { type: Object, required: true },
    billing: { type: Object, required: true },
});
const emit = defineEmits(['refresh']);
const { formatMoney } = useFormat();
const money = (amount) => formatMoney(amount / 100);
const channels = {
    reissue: 'Исправление участка',
    admin: 'Ручной ввод',
    bank: 'Банковская выписка',
    cash: 'Касса',
    acquiring: 'Эквайринг',
    import_review: 'Импорт с ручной проверкой',
};
const kinds = {
    opening_receipt: 'Историческое поступление',
    opening_allocation: 'Историческое списание',
    receipt: 'Поступление',
    allocation: 'Списание',
    reversal: 'Сторно списания',
    refund: 'Возврат',
    cancellation: 'Отмена поступления',
    cash_rounding: 'Кассовое округление',
    rounding_reversal: 'Сторно округления',
    bank_match: 'Связь с банковской выпиской',
};
const selection = ref(null);
const kind = ref(null);
const selectedEvent = ref(null);
const busy = ref(false);

const choose = async (operation, event = null) => {
    kind.value = operation;
    selectedEvent.value = event;
    selection.value = operation + (event?.id ?? '');
    await nextTick();
    document.getElementById('payment-correction-title')?.focus();
};

const refresh = () => {
    selection.value = null;
    emit('refresh');
};
</script>
