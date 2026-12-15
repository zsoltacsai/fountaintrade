<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';
import { usePermissions } from '@/composables/usePermissions';
import { store as storePrivacyRequest } from '@/routes/core/privacy-requests';
import {
    destroy as destroyCustomer,
    index as customersIndex,
    store as storeCustomer,
    update as updateCustomer,
} from '@/routes/customers';

type CustomerTypeOption = {
    value: string;
    label: string;
};

type CountryOption = {
    value: string;
    label: string;
};

type CustomerItem = {
    id: number;
    name: string;
    type: string;
    type_label: string;
    email: string | null;
    phone: string | null;
    tax_number: string | null;
    country_code: string | null;
    country_name: string | null;
    postal_code: string | null;
    city: string | null;
    address_line: string | null;
    notes: string | null;
    active: boolean;
    anonymized: boolean;
    updated_at: string | null;
};

type Pagination = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

const props = defineProps<{
    customers: CustomerItem[];
    pagination: Pagination;
    types: CustomerTypeOption[];
    countries: CountryOption[];
    search: string;
    canManage: boolean;
}>();

const { t } = useI18n();
const { can } = usePermissions();
const { isActive } = useFeatures();

const canHandlePrivacy = computed(
    () => isActive('core.privacy-requests') && can('core.privacy.manage'),
);

const privacyRequestTypes = [
    'access',
    'rectification',
    'erasure',
    'portability',
    'objection',
] as const;

const privacyRequestChannels = [
    'email',
    'phone',
    'in_person',
    'post',
    'web',
] as const;

const privacyRequestType = reactive<Record<number, string>>({});
const privacyRequestChannel = reactive<Record<number, string>>({});

const openPrivacyRequest = (customer: CustomerItem): void => {
    router.post(
        storePrivacyRequest.url(),
        {
            type: privacyRequestType[customer.id] ?? 'access',
            subject_type: 'customer',
            subject_id: customer.id,
            channel: privacyRequestChannel[customer.id] ?? 'email',
        },
        { preserveScroll: true },
    );
};

const searchTerm = ref(props.search);
const editingId = ref<number | null>(null);

watch(
    () => props.search,
    (value) => {
        searchTerm.value = value;
    },
);

const createForm = useForm({
    name: '',
    type: props.types[0]?.value ?? 'private_person',
    email: '',
    phone: '',
    tax_number: '',
    country_code: null as string | null,
    postal_code: '',
    city: '',
    address_line: '',
    notes: '',
    active: true,
});

const editForm = useForm({
    name: '',
    type: props.types[0]?.value ?? 'private_person',
    email: '',
    phone: '',
    tax_number: '',
    country_code: null as string | null,
    postal_code: '',
    city: '',
    address_line: '',
    notes: '',
    active: true,
    updated_at: null as string | null,
});

const submitSearch = (): void => {
    router.get(
        customersIndex.url({
            query: searchTerm.value === '' ? {} : { q: searchTerm.value },
        }),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const clearSearch = (): void => {
    searchTerm.value = '';
    submitSearch();
};

const listQuery = (page: number): Record<string, string | number> => ({
    ...(props.search === '' ? {} : { q: props.search }),
    ...(page > 1 ? { page } : {}),
});

const filterQuery = (): { query?: Record<string, string | number> } => {
    const query = listQuery(props.pagination.current_page);

    return Object.keys(query).length === 0 ? {} : { query };
};

const goToPage = (page: number): void => {
    router.get(
        customersIndex.url({ query: listQuery(page) }),
        {},
        { preserveState: true, preserveScroll: true },
    );
};

const submitCreate = (): void => {
    createForm.post(storeCustomer.url(filterQuery()), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                'name',
                'email',
                'phone',
                'tax_number',
                'postal_code',
                'city',
                'address_line',
                'notes',
            );
            createForm.country_code = null;
        },
    });
};

const startEdit = (customer: CustomerItem): void => {
    editingId.value = customer.id;
    editForm.clearErrors();
    editForm.name = customer.name;
    editForm.type = customer.type;
    editForm.email = customer.email ?? '';
    editForm.phone = customer.phone ?? '';
    editForm.tax_number = customer.tax_number ?? '';
    editForm.country_code = customer.country_code;
    editForm.postal_code = customer.postal_code ?? '';
    editForm.city = customer.city ?? '';
    editForm.address_line = customer.address_line ?? '';
    editForm.notes = customer.notes ?? '';
    editForm.active = customer.active;
    editForm.updated_at = customer.updated_at;
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.put(updateCustomer.url(editingId.value, filterQuery()), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const removeCustomer = (customer: CustomerItem): void => {
    if (
        !window.confirm(
            t('customers::customers.delete_confirm', { name: customer.name }),
        )
    ) {
        return;
    }

    router.delete(destroyCustomer.url(customer.id, filterQuery()), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head :title="t('customers::customers.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6">
        <Heading
            :title="t('customers::customers.title')"
            :description="t('customers::customers.description')"
        />

        <form
            id="customer-search-form"
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="submitSearch"
        >
            <div class="grid min-w-64 flex-1 gap-2">
                <Label for="customer-search">{{
                    t('customers::customers.search.label')
                }}</Label>
                <Input
                    id="customer-search"
                    v-model="searchTerm"
                    type="search"
                    :placeholder="t('customers::customers.search.placeholder')"
                />
            </div>
            <Button type="submit" variant="outline">
                {{ t('customers::customers.search.submit') }}
            </Button>
            <Button
                v-if="search !== ''"
                type="button"
                variant="ghost"
                @click="clearSearch"
            >
                {{ t('customers::customers.search.clear') }}
            </Button>
        </form>

        <form
            v-if="canManage && editingId === null"
            id="customer-create-form"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2"
            @submit.prevent="submitCreate"
        >
            <div class="grid gap-2">
                <Label for="customer-name">{{
                    t('customers::customers.form.name')
                }}</Label>
                <Input
                    id="customer-name"
                    v-model="createForm.name"
                    required
                    :placeholder="
                        t('customers::customers.form.name_placeholder')
                    "
                />
                <InputError :message="createForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-type">{{
                    t('customers::customers.form.type')
                }}</Label>
                <select
                    id="customer-type"
                    v-model="createForm.type"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="type in types"
                        :key="type.value"
                        :value="type.value"
                    >
                        {{ type.label }}
                    </option>
                </select>
                <p class="text-xs text-muted-foreground">
                    {{ t('customers::customers.form.type_help') }}
                </p>
                <InputError :message="createForm.errors.type" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-email">{{
                    t('customers::customers.form.email')
                }}</Label>
                <Input
                    id="customer-email"
                    v-model="createForm.email"
                    type="email"
                    :placeholder="
                        t('customers::customers.form.email_placeholder')
                    "
                />
                <InputError :message="createForm.errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-phone">{{
                    t('customers::customers.form.phone')
                }}</Label>
                <Input
                    id="customer-phone"
                    v-model="createForm.phone"
                    :placeholder="
                        t('customers::customers.form.phone_placeholder')
                    "
                />
                <InputError :message="createForm.errors.phone" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-tax-number">{{
                    t('customers::customers.form.tax_number')
                }}</Label>
                <Input
                    id="customer-tax-number"
                    v-model="createForm.tax_number"
                    :placeholder="
                        t('customers::customers.form.tax_number_placeholder')
                    "
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('customers::customers.form.tax_number_help') }}
                </p>
                <InputError :message="createForm.errors.tax_number" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-country">{{
                    t('customers::customers.form.country')
                }}</Label>
                <select
                    id="customer-country"
                    v-model="createForm.country_code"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option :value="null">
                        {{ t('customers::customers.form.country_none') }}
                    </option>
                    <option
                        v-for="country in countries"
                        :key="country.value"
                        :value="country.value"
                    >
                        {{ country.label }}
                    </option>
                </select>
                <InputError :message="createForm.errors.country_code" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-postal-code">{{
                    t('customers::customers.form.postal_code')
                }}</Label>
                <Input
                    id="customer-postal-code"
                    v-model="createForm.postal_code"
                    :placeholder="
                        t('customers::customers.form.postal_code_placeholder')
                    "
                />
                <InputError :message="createForm.errors.postal_code" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-city">{{
                    t('customers::customers.form.city')
                }}</Label>
                <Input
                    id="customer-city"
                    v-model="createForm.city"
                    :placeholder="
                        t('customers::customers.form.city_placeholder')
                    "
                />
                <InputError :message="createForm.errors.city" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-address-line">{{
                    t('customers::customers.form.address_line')
                }}</Label>
                <Input
                    id="customer-address-line"
                    v-model="createForm.address_line"
                    :placeholder="
                        t('customers::customers.form.address_line_placeholder')
                    "
                />
                <InputError :message="createForm.errors.address_line" />
            </div>

            <div class="grid gap-2">
                <Label for="customer-notes">{{
                    t('customers::customers.form.notes')
                }}</Label>
                <Input
                    id="customer-notes"
                    v-model="createForm.notes"
                    :placeholder="
                        t('customers::customers.form.notes_placeholder')
                    "
                />
                <InputError :message="createForm.errors.notes" />
            </div>

            <div class="grid gap-1">
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="createForm.active"
                        type="checkbox"
                        class="size-4 rounded border-input"
                    />
                    {{ t('customers::customers.form.active') }}
                </label>
                <p class="text-xs text-muted-foreground">
                    {{ t('customers::customers.form.active_help') }}
                </p>
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="createForm.processing">
                    <Spinner v-if="createForm.processing" />
                    {{ t('customers::customers.form.create') }}
                </Button>
            </div>
        </form>

        <form
            v-if="canManage && editingId !== null"
            id="customer-edit-form"
            class="grid gap-4 rounded-lg border border-primary/40 bg-muted/30 p-4 sm:grid-cols-2"
            @submit.prevent="submitEdit"
        >
            <div class="grid gap-2">
                <Label for="edit-customer-name">{{
                    t('customers::customers.form.name')
                }}</Label>
                <Input
                    id="edit-customer-name"
                    v-model="editForm.name"
                    required
                />
                <InputError :message="editForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-type">{{
                    t('customers::customers.form.type')
                }}</Label>
                <select
                    id="edit-customer-type"
                    v-model="editForm.type"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="type in types"
                        :key="type.value"
                        :value="type.value"
                    >
                        {{ type.label }}
                    </option>
                </select>
                <InputError :message="editForm.errors.type" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-email">{{
                    t('customers::customers.form.email')
                }}</Label>
                <Input
                    id="edit-customer-email"
                    v-model="editForm.email"
                    type="email"
                />
                <InputError :message="editForm.errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-phone">{{
                    t('customers::customers.form.phone')
                }}</Label>
                <Input id="edit-customer-phone" v-model="editForm.phone" />
                <InputError :message="editForm.errors.phone" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-tax-number">{{
                    t('customers::customers.form.tax_number')
                }}</Label>
                <Input
                    id="edit-customer-tax-number"
                    v-model="editForm.tax_number"
                />
                <InputError :message="editForm.errors.tax_number" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-country">{{
                    t('customers::customers.form.country')
                }}</Label>
                <select
                    id="edit-customer-country"
                    v-model="editForm.country_code"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option :value="null">
                        {{ t('customers::customers.form.country_none') }}
                    </option>
                    <option
                        v-for="country in countries"
                        :key="country.value"
                        :value="country.value"
                    >
                        {{ country.label }}
                    </option>
                </select>
                <InputError :message="editForm.errors.country_code" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-postal-code">{{
                    t('customers::customers.form.postal_code')
                }}</Label>
                <Input
                    id="edit-customer-postal-code"
                    v-model="editForm.postal_code"
                />
                <InputError :message="editForm.errors.postal_code" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-city">{{
                    t('customers::customers.form.city')
                }}</Label>
                <Input id="edit-customer-city" v-model="editForm.city" />
                <InputError :message="editForm.errors.city" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-address-line">{{
                    t('customers::customers.form.address_line')
                }}</Label>
                <Input
                    id="edit-customer-address-line"
                    v-model="editForm.address_line"
                />
                <InputError :message="editForm.errors.address_line" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-customer-notes">{{
                    t('customers::customers.form.notes')
                }}</Label>
                <Input id="edit-customer-notes" v-model="editForm.notes" />
                <InputError :message="editForm.errors.notes" />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="editForm.active"
                    type="checkbox"
                    class="size-4 rounded border-input"
                />
                {{ t('customers::customers.form.active') }}
            </label>

            <div class="flex items-end justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="editForm.processing"
                    @click="cancelEdit"
                >
                    {{ t('customers::customers.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('customers::customers.form.update') }}
                </Button>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border bg-card shadow-card">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="font-medium">
                            {{ t('customers::customers.form.name') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('customers::customers.form.type') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('customers::customers.form.email') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('customers::customers.form.address_line') }}
                        </TableHead>
                        <TableHead class="text-right font-medium"></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="customer in customers" :key="customer.id">
                        <TableCell>
                            <div class="font-medium">{{ customer.name }}</div>
                            <div
                                v-if="customer.tax_number"
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ customer.tax_number }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs"
                            >
                                {{ customer.type_label }}
                            </span>
                            <span
                                v-if="customer.anonymized"
                                class="ml-2 rounded-full bg-muted px-2 py-0.5 text-xs"
                            >
                                {{ t('customers::customers.anonymized') }}
                            </span>
                            <span
                                v-else-if="!customer.active"
                                class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900"
                            >
                                {{ t('customers::customers.inactive') }}
                            </span>
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            <div v-if="customer.email">
                                {{ customer.email }}
                            </div>
                            <div v-if="customer.phone" class="text-xs">
                                {{ customer.phone }}
                            </div>
                            <div
                                v-if="!customer.email && !customer.phone"
                                class="text-xs"
                            >
                                –
                            </div>
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            <div>
                                {{
                                    [customer.postal_code, customer.city]
                                        .filter(Boolean)
                                        .join(' ')
                                }}
                            </div>
                            <div class="text-xs">
                                {{ customer.address_line ?? '' }}
                            </div>
                            <div class="text-xs">
                                {{ customer.country_name ?? '' }}
                            </div>
                        </TableCell>
                        <TableCell class="text-right">
                            <div
                                v-if="canManage"
                                class="flex justify-end gap-2"
                            >
                                <Button
                                    v-if="!customer.anonymized"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="startEdit(customer)"
                                >
                                    {{ t('customers::customers.form.edit') }}
                                </Button>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    @click="removeCustomer(customer)"
                                >
                                    {{ t('customers::customers.form.delete') }}
                                </Button>
                            </div>
                            <div
                                v-if="canHandlePrivacy"
                                class="mt-2 flex flex-wrap justify-end gap-2"
                                :data-test="`privacy-request-${customer.id}`"
                            >
                                <select
                                    v-model="privacyRequestType[customer.id]"
                                    class="h-8 rounded-md border border-input bg-background px-2 text-sm"
                                    :aria-label="
                                        t('core::privacy.requests.open.label')
                                    "
                                >
                                    <option
                                        v-for="type in privacyRequestTypes"
                                        :key="type"
                                        :value="type"
                                    >
                                        {{
                                            t(
                                                `core::privacy.requests.types.${type}`,
                                            )
                                        }}
                                    </option>
                                </select>
                                <select
                                    v-model="privacyRequestChannel[customer.id]"
                                    class="h-8 rounded-md border border-input bg-background px-2 text-sm"
                                    :aria-label="
                                        t('core::privacy.requests.open.channel')
                                    "
                                >
                                    <option
                                        v-for="channel in privacyRequestChannels"
                                        :key="channel"
                                        :value="channel"
                                    >
                                        {{
                                            t(
                                                `core::privacy.requests.channels.${channel}`,
                                            )
                                        }}
                                    </option>
                                </select>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    data-test="open-privacy-request"
                                    @click="openPrivacyRequest(customer)"
                                >
                                    {{
                                        t('core::privacy.requests.open.submit')
                                    }}
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="customers.length === 0">
                        <TableCell
                            colspan="5"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('customers::customers.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <div
                v-if="pagination.total > 0"
                class="flex flex-wrap items-center justify-between gap-3 p-3 text-sm text-muted-foreground"
                data-test="customers-pagination"
            >
                <span>
                    {{
                        t('customers::customers.pagination.summary', {
                            from: pagination.from ?? 0,
                            to: pagination.to ?? 0,
                            total: pagination.total,
                        })
                    }}
                </span>
                <div class="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="pagination.current_page <= 1"
                        @click="goToPage(pagination.current_page - 1)"
                    >
                        {{ t('customers::customers.pagination.previous') }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="
                            pagination.current_page >= pagination.last_page
                        "
                        @click="goToPage(pagination.current_page + 1)"
                    >
                        {{ t('customers::customers.pagination.next') }}
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
