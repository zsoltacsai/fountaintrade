<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { Input } from '@/components/ui/input';
import { useCustomerSearch } from '@/composables/useCustomerSearch';
import { useI18n } from '@/composables/useI18n';
import { customerLabel, searchCustomers } from '@/lib/posCustomers';
import type { CustomerOption } from '@/lib/posCustomers';
import { search as customerSearchRoute } from '@/routes/pos/customers';

const props = withDefaults(
    defineProps<{
        modelValue: number | null;
        inputClass?: string;
        inputId?: string;
    }>(),
    { inputClass: '', inputId: undefined },
);

const emit = defineEmits<{
    'update:modelValue': [value: number | null];
}>();

const { t } = useI18n();
const uid = useId();
const listboxId = `${uid}-customers`;
const statusId = `${uid}-status`;

const search = useCustomerSearch({
    search: (term, signal) =>
        searchCustomers(
            (input, init) => fetch(input, init),
            customerSearchRoute.url(),
            term,
            { signal, online: navigator.onLine },
        ),
});

const selected = ref<CustomerOption | null>(null);
const open = ref(false);

const hasSelection = computed(
    (): boolean => props.modelValue !== null && selected.value !== null,
);

const showList = computed(
    (): boolean => open.value && search.results.value.length > 0,
);

const statusText = computed((): string => {
    switch (search.status.value) {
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
            return search.busy.value
                ? t('pos::pos.form.customer_searching')
                : '';
    }
});

const onInput = (value: string | number): void => {
    open.value = true;
    search.setQuery(String(value));
};

const select = (index: number): void => {
    const customer = search.selectable(index);

    if (customer === null) {
        return;
    }

    selected.value = customer;
    search.reset();
    open.value = false;
    emit('update:modelValue', customer.id);
};

const clear = (): void => {
    selected.value = null;
    emit('update:modelValue', null);
};

const onKeydown = (event: KeyboardEvent): void => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        open.value = true;
        search.move(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        open.value = true;
        search.move(-1);
    } else if (event.key === 'Enter') {
        event.preventDefault();

        if (open.value) {
            select(search.active.value);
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

onBeforeUnmount(search.dispose);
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
                :id="inputId"
                :model-value="search.query.value"
                :class="inputClass"
                role="combobox"
                autocomplete="off"
                aria-autocomplete="list"
                :aria-expanded="showList"
                :aria-controls="listboxId"
                :aria-activedescendant="
                    search.active.value >= 0
                        ? `${uid}-option-${search.active.value}`
                        : undefined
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
                    v-for="(customer, index) in search.results.value"
                    :id="`${uid}-option-${index}`"
                    :key="customer.id"
                    role="option"
                    :aria-selected="index === search.active.value"
                    class="cursor-pointer px-3 py-2"
                    :class="index === search.active.value ? 'bg-accent' : ''"
                    @mousedown.prevent="select(index)"
                    @mousemove="search.active.value = index"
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
            class="text-xs"
            :class="
                search.status.value === 'offline'
                    ? 'text-amber-600'
                    : 'text-muted-foreground'
            "
            role="status"
            aria-live="polite"
        >
            {{ hasSelection ? '' : statusText }}
        </p>
    </div>
</template>
