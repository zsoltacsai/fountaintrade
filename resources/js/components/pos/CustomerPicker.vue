<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import {
    customerLabel,
    isSearchable,
    normalizeTerm,
    searchCustomers,
} from '@/lib/posCustomers';
import type { CustomerOption } from '@/lib/posCustomers';
import { search as customerSearchRoute } from '@/routes/pos/customers';

const DEBOUNCE_MS = 250;

const props = withDefaults(
    defineProps<{
        modelValue: number | null;
        inputClass?: string;
    }>(),
    { inputClass: '' },
);

const emit = defineEmits<{
    'update:modelValue': [value: number | null];
}>();

const { t } = useI18n();
const uid = useId();
const listboxId = `${uid}-customers`;
const statusId = `${uid}-status`;

const query = ref('');
const results = ref<CustomerOption[]>([]);
const selected = ref<CustomerOption | null>(null);
const open = ref(false);
const active = ref(-1);
const busy = ref(false);
const status = ref<
    'idle' | 'hint' | 'empty' | 'offline' | 'failed' | 'rate_limited'
>('idle');

let timer: ReturnType<typeof setTimeout> | null = null;
let controller: AbortController | null = null;

const hasSelection = computed(
    (): boolean => props.modelValue !== null && selected.value !== null,
);

const statusText = computed((): string => {
    switch (status.value) {
        case 'hint':
            return t('pos::pos.form.customer_hint');
        case 'empty':
            return t('pos::pos.form.customer_empty');
        case 'offline':
            return t('pos::pos.form.customer_offline');
        case 'failed':
            return t('pos::pos.form.customer_error');
        case 'rate_limited':
            return t('pos::pos.form.customer_rate_limited');
        default:
            return busy.value ? t('pos::pos.form.customer_searching') : '';
    }
});

const cancelPending = (): void => {
    if (timer !== null) {
        clearTimeout(timer);
        timer = null;
    }

    controller?.abort();
    controller = null;
};

const runSearch = async (): Promise<void> => {
    controller?.abort();
    controller = new AbortController();
    const current = controller;
    busy.value = true;

    const result = await searchCustomers(
        (input, init) => fetch(input, init),
        customerSearchRoute.url(),
        query.value,
        { signal: current.signal, online: navigator.onLine },
    );

    if (current !== controller) {
        return;
    }

    busy.value = false;
    controller = null;

    if (result.kind === 'aborted') {
        return;
    }

    if (result.kind === 'found') {
        results.value = result.customers;
        active.value = result.customers.length > 0 ? 0 : -1;
        status.value = result.customers.length === 0 ? 'empty' : 'idle';

        return;
    }

    results.value = [];
    active.value = -1;
    status.value = result.kind === 'forbidden' ? 'failed' : result.kind;
};

const onInput = (value: string | number): void => {
    query.value = String(value);
    cancelPending();
    busy.value = false;
    open.value = true;
    active.value = -1;

    if (!isSearchable(query.value)) {
        results.value = [];
        status.value = normalizeTerm(query.value) === '' ? 'idle' : 'hint';

        return;
    }

    status.value = 'idle';
    timer = setTimeout(() => {
        timer = null;
        void runSearch();
    }, DEBOUNCE_MS);
};

const select = (customer: CustomerOption): void => {
    cancelPending();
    selected.value = customer;
    query.value = '';
    results.value = [];
    open.value = false;
    active.value = -1;
    status.value = 'idle';
    emit('update:modelValue', customer.id);
};

const clear = (): void => {
    selected.value = null;
    emit('update:modelValue', null);
};

const move = (delta: number): void => {
    if (results.value.length === 0) {
        return;
    }

    open.value = true;
    active.value =
        (active.value + delta + results.value.length) % results.value.length;
};

const onKeydown = (event: KeyboardEvent): void => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        move(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        move(-1);
    } else if (event.key === 'Enter') {
        event.preventDefault();

        const candidate = results.value[active.value];

        if (open.value && candidate !== undefined) {
            select(candidate);
        }
    } else if (event.key === 'Escape' && open.value) {
        event.preventDefault();
        open.value = false;
    }
};

const onBlur = (): void => {
    setTimeout(() => {
        open.value = false;
    }, 120);
};

const showList = computed(
    (): boolean => open.value && results.value.length > 0,
);

onBeforeUnmount(cancelPending);
</script>

<template>
    <div class="grid gap-2" data-test="customer-picker">
        <div
            v-if="hasSelection && selected !== null"
            class="flex items-center justify-between gap-2 rounded-md border border-input bg-muted/40 px-3 py-2 text-sm"
            data-test="customer-selected"
        >
            <span class="truncate">{{ customerLabel(selected) }}</span>
            <button
                type="button"
                class="shrink-0 text-xs text-muted-foreground underline"
                @click="clear"
            >
                {{ t('pos::pos.form.customer_clear') }}
            </button>
        </div>

        <div v-else class="relative">
            <Input
                :model-value="query"
                :class="inputClass"
                role="combobox"
                autocomplete="off"
                aria-autocomplete="list"
                :aria-expanded="showList"
                :aria-controls="listboxId"
                :aria-activedescendant="
                    active >= 0 ? `${uid}-option-${active}` : undefined
                "
                :aria-describedby="statusId"
                :aria-label="t('pos::pos.form.customer')"
                :placeholder="t('pos::pos.form.customer_search')"
                data-test="customer-search-input"
                @update:model-value="onInput"
                @keydown="onKeydown"
                @focus="open = true"
                @blur="onBlur"
            />
            <ul
                v-show="showList"
                :id="listboxId"
                role="listbox"
                class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-md border border-border bg-popover text-sm shadow-md"
                data-test="customer-results"
            >
                <li
                    v-for="(customer, index) in results"
                    :id="`${uid}-option-${index}`"
                    :key="customer.id"
                    role="option"
                    :aria-selected="index === active"
                    class="cursor-pointer px-3 py-2"
                    :class="index === active ? 'bg-accent' : ''"
                    @mousedown.prevent="select(customer)"
                    @mousemove="active = index"
                >
                    <span class="font-medium">{{ customer.name }}</span>
                    <span
                        v-if="customer.tax_number"
                        class="ml-2 text-xs text-muted-foreground"
                        >{{ customer.tax_number }}</span
                    >
                    <span
                        v-if="customer.email"
                        class="block text-xs text-muted-foreground"
                        >{{ customer.email }}</span
                    >
                </li>
            </ul>
        </div>

        <p
            :id="statusId"
            class="text-xs text-muted-foreground"
            :class="status === 'offline' ? 'text-amber-600' : ''"
            role="status"
            aria-live="polite"
        >
            {{ hasSelection ? '' : statusText }}
        </p>
    </div>
</template>
