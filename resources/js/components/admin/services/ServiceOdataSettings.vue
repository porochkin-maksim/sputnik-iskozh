<template>
    <div class="p-3 border rounded bg-light">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="form-label mb-0 fw-bold">Выгрузка в 1С</label>
            <button
                class="btn btn-sm btn-outline-info"
                type="button"
                :disabled="odataSyncing"
                @click="syncReferences"
            >
                <i class="fa" :class="odataSyncing ? 'fa-spinner fa-spin' : 'fa-refresh'"></i>
                Синхронизировать с 1С
            </button>
        </div>

        <div class="mt-2">
            <custom-select
                v-model="odataOperation"
                label="Операция (вид операции)"
                :options="operationOptions"
            />
        </div>

        <div class="mt-2">
            <custom-select
                v-model="odataBasisKey"
                label="Основание финансирования"
                :options="basisOptions"
            />
        </div>

        <div class="mt-2">
            <custom-select
                v-model="odataContractKey"
                label="Договор контрагента"
                :options="contractOptions"
            />
        </div>

        <div class="mt-2">
            <custom-select
                v-model="odataArticleKey"
                label="Статья движения ДС"
                :options="articleOptions"
            />
        </div>
    </div>
</template>

<script setup>
import {
    ref,
    computed,
    watch,
    onMounted,
}                            from 'vue';
import { useResponseError }  from '@composables/useResponseError';
import CustomSelect          from '@common/form/CustomSelect.vue';
import { ApiAdminServiceOdataReferences, ApiAdminServiceOdataReferencesSync } from '@api';

const props = defineProps({
    odata: {
        type   : Object,
        default: null,
    },
});

const emit = defineEmits(['update:odata']);

const { parseResponseErrors, showInfo } = useResponseError();

const odataReferences  = ref({ основания: [], договоры: [], статьи: [], операции: [] });
const odataOperation   = ref('');
const odataBasisKey    = ref('');
const odataContractKey = ref('');
const odataArticleKey  = ref('');
const odataSyncing     = ref(false);
const syncingFromProps = ref(false);

const operationOptions = computed(() => [{ value: '', label: '— по умолчанию —' }, ...(odataReferences.value.операции || [])]);
const basisOptions     = computed(() => [{ value: '', label: '— по умолчанию —' }, ...(odataReferences.value.основания || [])]);
const contractOptions  = computed(() => [{ value: '', label: '— по умолчанию —' }, ...(odataReferences.value.договоры || [])]);
const articleOptions   = computed(() => [{ value: '', label: '— по умолчанию —' }, ...(odataReferences.value.статьи || [])]);

const emitAll = () => {
    emit('update:odata', {
        operation  : odataOperation.value || null,
        basisKey   : odataBasisKey.value || null,
        contractKey: odataContractKey.value || null,
        articleKey : odataArticleKey.value || null,
    });
};

watch(() => props.odata, (value) => {
    syncingFromProps.value = true;
    odataOperation.value   = value?.operation || '';
    odataBasisKey.value    = value?.basisKey || '';
    odataContractKey.value = value?.contractKey || '';
    odataArticleKey.value  = value?.articleKey || '';
    syncingFromProps.value = false;
}, { immediate: true });

watch([odataOperation, odataBasisKey, odataContractKey, odataArticleKey], () => {
    if ( ! syncingFromProps.value) {
        emitAll();
    }
});

const loadReferences = async () => {
    try {
        const response        = await ApiAdminServiceOdataReferences();
        odataReferences.value = response.data;
    }
    catch {
        odataReferences.value = { основания: [], договоры: [], статьи: [], операции: [] };
    }
};

const syncReferences = async () => {
    odataSyncing.value = true;
    try {
        const response        = await ApiAdminServiceOdataReferencesSync();
        odataReferences.value = response.data;
        showInfo('Справочники 1С обновлены');
    }
    catch (error) {
        parseResponseErrors(error);
    }
    finally {
        odataSyncing.value = false;
    }
};

onMounted(loadReferences);
</script>
