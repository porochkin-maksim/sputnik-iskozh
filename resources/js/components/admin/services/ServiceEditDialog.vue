<template>
    <view-dialog
        v-model:show="showDialog"
        v-model:hide="hideDialog"
        @hidden="closeDialog"
    >
        <template #title>
            {{ props.modelValue?.id ? 'Редактирование услуги' : 'Создание услуги' }}
        </template>
        <template #body>
            <div class="container-fluid">
                <!-- Название -->
                <div>
                    <custom-input
                        v-model="name"
                        :errors="errors?.name"
                        type="text"
                        label="Название"
                        :required="true"
                        @update:modelValue="clearError('name')"
                    />
                </div>

                <!-- Стоимость -->
                <div class="mt-2">
                    <custom-input
                        v-model="cost"
                        :errors="errors?.cost"
                        type="number"
                        step="0.01"
                        label="Стоимость"
                        :required="true"
                        @update:modelValue="clearError('cost')"
                    />
                </div>

                <!-- Период -->
                <div class="mt-2">
                    <custom-select
                        v-model="periodId"
                        :errors="errors?.period_id"
                        label="Период"
                        :options="props.periods"
                        :required="true"
                        :disabled="!actions?.period"
                        @update:modelValue="onPeriodChange"
                    />
                </div>

                <!-- Тип -->
                <div class="mt-2">
                    <custom-select
                        v-model="type"
                        :errors="errors?.type"
                        label="Тип"
                        :options="props.types"
                        :required="true"
                        @update:modelValue="clearError('type')"
                    />
                </div>

                <!-- Период действия с -->
                <div class="mt-2">
                    <custom-calendar
                        v-model="periodFrom"
                        :errors="errors?.period_from"
                        label="Период действия с"
                        :disabled="!actions?.period"
                    />
                </div>

                <!-- Период действия по -->
                <div class="mt-2">
                    <custom-calendar
                        v-model="periodTo"
                        :errors="errors?.period_to"
                        label="Период действия по"
                        :disabled="!actions?.period"
                    />
                </div>

                <!-- Выгрузка в 1С -->
                <div class="mt-3">
                    <service-odata-settings v-model:odata="odataSettings" />
                </div>

            </div>
        </template>
        <template #footer>
            <button
                class="btn btn-success"
                :disabled="!canSave || loading"
                @click="saveAction"
            >
                <i class="fa" :class="loading ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                {{ props.modelValue?.id ? 'Сохранить' : 'Создать' }}
            </button>
        </template>
    </view-dialog>
</template>

<script setup>
import {
    ref,
    computed,
    watch,
    defineProps,
    defineEmits,
}                              from 'vue';
import { useResponseError }    from '@composables/useResponseError';
import ViewDialog              from '@common/ViewDialog.vue';
import CustomInput             from '@common/form/CustomInput.vue';
import CustomCalendar          from '@common/form/CustomCalendar.vue';
import CustomCheckbox          from '@common/form/CustomCheckbox.vue';
import { ApiAdminServiceSave } from '@api';
import CustomSelect            from '@common/form/CustomSelect.vue';
import ServiceOdataSettings    from './ServiceOdataSettings.vue';

const props = defineProps({
    modelValue: {
        type   : Object,
        default: null,
    },
    show      : {
        type   : Boolean,
        default: false,
    },
    types     : {
        type    : Array,
        required: true,
    },
    periods   : {
        type    : Array,
        required: true,
    },
});

const emit = defineEmits(['update:modelValue', 'update:show']);

const { errors, clearError, parseResponseErrors, showInfo, showDanger } = useResponseError();

const id         = ref(null);
const name       = ref(null);
const type       = ref(null);
const periodId   = ref(null);
const periodFrom = ref(null);
const periodTo   = ref(null);
const cost       = ref(null);
const actions    = ref(null);
const loading    = ref(false);
const hideDialog = ref(false);

const odataSettings = ref({
    operation  : null,
    basisKey   : null,
    contractKey: null,
    articleKey : null,
});

// Двусторонняя привязка show
const showDialog = computed({
    get: () => props.show,
    set: (value) => emit('update:show', value),
});

// Валидация формы
const canSave = computed(() =>
    name.value &&
    type.value &&
    periodId.value &&
    parseFloat(cost.value) >= 0,
);

// Сброс формы
const resetForm = () => {
    id.value         = null;
    name.value       = null;
    type.value       = null;
    periodId.value   = null;
    periodFrom.value = null;
    periodTo.value   = null;
    cost.value       = null;
    actions.value    = null;
    odataSettings.value = {
        operation  : null,
        basisKey   : null,
        contractKey: null,
        articleKey : null,
    };
};

// Закрытие диалога
const closeDialog = () => {
    showDialog.value = false;
    resetForm();
};

// Обработчик изменения периода
const onPeriodChange = () => {
    clearError('period_id');
    // Сбрасываем выбранный тип при смене периода, если это необходимо
    type.value = null;
};

// Следим за изменением modelValue
watch(
    () => props.modelValue,
    (newValue) => {
        if (newValue) {
            id.value         = newValue.id;
            name.value       = newValue.name;
            type.value       = newValue.type;
            periodId.value   = newValue.periodId;
            periodFrom.value = newValue.periodFrom || null;
            periodTo.value   = newValue.periodTo || null;
            cost.value       = newValue.cost;
            actions.value    = newValue.actions;
            odataSettings.value = {
                operation  : newValue.odataOperation || null,
                basisKey   : newValue.odataBasisKey || null,
                contractKey: newValue.odataContractKey || null,
                articleKey : newValue.odataArticleKey || null,
            };
        }
        else {
            resetForm();
        }
    },
    { immediate: true },
);

// Сохранение
const saveAction = async () => {
    loading.value = true;
    const data    = {
        id         : props.modelValue?.id,
        name       : name.value,
        type       : type.value,
        period_id  : periodId.value,
        period_from: periodFrom.value,
        period_to  : periodTo.value,
        cost       : parseFloat(cost.value).toFixed(2),
        odata_operation   : odataSettings.value.operation || null,
        odata_basis_key   : odataSettings.value.basisKey || null,
        odata_contract_key: odataSettings.value.contractKey || null,
        odata_article_key : odataSettings.value.articleKey || null,
    };

    try {
        const response = await ApiAdminServiceSave({}, data);
        emit('update:modelValue', response.data.service);
        showInfo(props.modelValue?.id ? 'Услуга обновлена' : 'Услуга создана');
        closeDialog();
    }
    catch (error) {
        const message = error?.response?.data?.message ||
            `Не удалось ${props.modelValue?.id ? 'обновить' : 'создать'} услугу`;
        showDanger(message);
        parseResponseErrors(error);
    }
    finally {
        loading.value = false;
    }
};
</script>
