<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RowActions from '@/components/RowActions.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useI18n } from '@/composables/useI18n';
import {
    destroy as destroyProduct,
    index as indexProducts,
    restore as restoreProduct,
    store as storeProduct,
    update as updateProduct,
} from '@/routes/catalog/products';
import { index as labelsIndex } from '@/routes/catalog/labels';
import { generate as generateBarcode } from '@/routes/catalog/products/barcode';
import {
    destroy as destroyImage,
    show as showImage,
    store as storeImage,
} from '@/routes/catalog/products/image';
import { index as variantsIndex } from '@/routes/catalog/products/variants';

type ProductTypeOption = {
    value: string;
    label: string;
};

type ProductItem = {
    id: number;
    sku: string;
    name: string;
    type: string;
    type_label: string;
    category_id: number | null;
    category_name: string | null;
    brand_id: number | null;
    brand_name: string | null;
    description: string | null;
    active: boolean;
    archived: boolean;
    image_version: string | null;
    category_archived: boolean;
    brand_archived: boolean;
    variants_count: number;
    unit: string | null;
    barcode: string | null;
    secondary_barcodes: string[];
    sale_price_net: string | null;
    sale_price_gross: string | null;
    purchase_price_net: string | null;
    price_currency: string | null;
    vat_rate_code: string | null;
    updated_at: string | null;
};

type SelectOption = {
    value: string;
    label: string;
};

type ProductCategoryOption = {
    id: number;
    name: string;
};

type ProductBrandOption = {
    id: number;
    name: string;
};

type ProductPagination = {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
};

type ProductFilters = {
    q: string;
    category_id: number | null;
    brand_id: number | null;
    type: string | null;
    active: boolean | null;
    archived: boolean;
};

const props = defineProps<{
    products: ProductItem[];
    pagination: ProductPagination;
    filters: ProductFilters;
    types: ProductTypeOption[];
    categories: ProductCategoryOption[];
    brands: ProductBrandOption[];
    units: SelectOption[];
    vatRates: SelectOption[];
    currency: string;
    canManage: boolean;
}>();

const { t, unitLabel } = useI18n();

const editingId = ref<number | null>(null);

const searchTerm = ref(props.filters.q);
const categoryFilter = ref<number | null>(props.filters.category_id);
const brandFilter = ref<number | null>(props.filters.brand_id);
const typeFilter = ref<string>(props.filters.type ?? '');
const activeFilter = ref<string>(
    props.filters.active === null ? '' : props.filters.active ? '1' : '0',
);
const archivedFilter = ref<boolean>(props.filters.archived);

const applyFilters = (page = 1): void => {
    router.get(
        indexProducts.url(),
        {
            q: searchTerm.value || undefined,
            category_id: categoryFilter.value ?? undefined,
            brand_id: brandFilter.value ?? undefined,
            type: typeFilter.value || undefined,
            active: archivedFilter.value
                ? undefined
                : activeFilter.value || undefined,
            archived: archivedFilter.value ? 1 : undefined,
            page: page > 1 ? page : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
};

const createForm = useForm({
    sku: '',
    name: '',
    type: props.types[0]?.value ?? 'finished_good',
    category_id: null as number | null,
    brand_id: null as number | null,
    description: '',
    active: true,
    unit: '',
    barcode: '',
    secondary_barcodes: '',
    sale_price_net: '',
    sale_price_gross: '',
    purchase_price_net: '',
    vat_rate_code: '',
});

const editForm = useForm({
    sku: '',
    name: '',
    type: props.types[0]?.value ?? 'finished_good',
    category_id: null as number | null,
    brand_id: null as number | null,
    description: '',
    active: true,
    unit: '',
    barcode: '',
    secondary_barcodes: '',
    sale_price_net: '',
    sale_price_gross: '',
    purchase_price_net: '',
    vat_rate_code: '',
});

const submitCreate = (): void => {
    createForm.post(storeProduct.url(), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                'sku',
                'name',
                'description',
                'unit',
                'barcode',
                'secondary_barcodes',
                'sale_price_net',
                'sale_price_gross',
                'purchase_price_net',
                'vat_rate_code',
            );
            createForm.category_id = null;
            createForm.brand_id = null;
        },
    });
};

const imageError = ref<string>('');

const editingProduct = computed<ProductItem | null>(
    () => props.products.find((item) => item.id === editingId.value) ?? null,
);

const imageSrc = (product: ProductItem, size: string): string =>
    showImage.url(
        { product: product.id, size },
        { query: { v: product.image_version ?? '' } },
    );

const uploadImage = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file || editingId.value === null) {
        return;
    }

    router.post(
        storeImage.url(editingId.value),
        { image: file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                imageError.value = '';
            },
            onError: (errors) => {
                imageError.value = errors.image ?? '';
            },
            onFinish: () => {
                input.value = '';
            },
        },
    );
};

const removeImage = (product: ProductItem): void => {
    if (
        !window.confirm(
            t('catalog::products.image.remove_confirm', { name: product.name }),
        )
    ) {
        return;
    }

    router.delete(destroyImage.url(product.id), {
        preserveScroll: true,
        preserveState: true,
    });
};

const startEdit = (product: ProductItem): void => {
    imageError.value = '';
    editingId.value = product.id;
    editForm.clearErrors();
    editForm.sku = product.sku;
    editForm.name = product.name;
    editForm.type = product.type;
    editForm.category_id = product.category_id;
    editForm.brand_id = product.brand_id;
    editForm.description = product.description ?? '';
    editForm.active = product.active;
    editForm.unit = product.unit ?? '';
    editForm.barcode = product.barcode ?? '';
    editForm.secondary_barcodes = product.secondary_barcodes.join(', ');
    editForm.sale_price_net = product.sale_price_net ?? '';
    editForm.sale_price_gross = product.sale_price_gross ?? '';
    editForm.purchase_price_net = product.purchase_price_net ?? '';
    editForm.vat_rate_code = product.vat_rate_code ?? '';
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.put(updateProduct.url(editingId.value), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const generateProductBarcode = (product: ProductItem): void => {
    router.post(generateBarcode.url(product.id), {}, { preserveScroll: true });
};

const restoreArchivedProduct = (product: ProductItem): void => {
    router.post(restoreProduct.url(product.id), {}, { preserveScroll: true });
};

const removeProduct = (product: ProductItem): void => {
    if (
        !window.confirm(
            t('catalog::products.archive_confirm', { name: product.name }),
        )
    ) {
        return;
    }

    router.delete(destroyProduct.url(product.id), { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('catalog::products.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-6">
        <Heading
            :title="t('catalog::products.title')"
            :description="t('catalog::products.description')"
        />

        <form
            v-if="canManage && editingId === null"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-2"
            @submit.prevent="submitCreate"
        >
            <div class="grid gap-2">
                <Label for="product-sku">{{
                    t('catalog::products.form.sku')
                }}</Label>
                <Input
                    id="product-sku"
                    v-model="createForm.sku"
                    required
                    :placeholder="t('catalog::products.form.sku_placeholder')"
                />
                <InputError :message="createForm.errors.sku" />
            </div>

            <div class="grid gap-2">
                <Label for="product-name">{{
                    t('catalog::products.form.name')
                }}</Label>
                <Input
                    id="product-name"
                    v-model="createForm.name"
                    required
                    :placeholder="t('catalog::products.form.name_placeholder')"
                />
                <InputError :message="createForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="product-type">{{
                    t('catalog::products.form.type')
                }}</Label>
                <select
                    id="product-type"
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
                    {{ t('catalog::products.form.type_help') }}
                </p>
                <InputError :message="createForm.errors.type" />
            </div>

            <div class="grid gap-2">
                <Label for="product-description">{{
                    t('catalog::products.form.description')
                }}</Label>
                <Input
                    id="product-description"
                    v-model="createForm.description"
                    :placeholder="
                        t('catalog::products.form.description_placeholder')
                    "
                />
                <InputError :message="createForm.errors.description" />
            </div>

            <div class="grid gap-2">
                <Label for="product-category">{{
                    t('catalog::products.categories.title')
                }}</Label>
                <select
                    id="product-category"
                    v-model="createForm.category_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option :value="null">
                        {{ t('catalog::products.categories.uncategorized') }}
                    </option>
                    <option
                        v-for="category in categories"
                        :key="category.id"
                        :value="category.id"
                    >
                        {{ category.name }}
                    </option>
                </select>
                <InputError :message="createForm.errors.category_id" />
            </div>
            <div class="grid gap-2">
                <Label for="product-brand">{{
                    t('catalog::products.brands.field')
                }}</Label>
                <select
                    id="product-brand"
                    v-model="createForm.brand_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option :value="null">
                        {{ t('catalog::products.brands.no_brand') }}
                    </option>
                    <option
                        v-for="brand in brands"
                        :key="brand.id"
                        :value="brand.id"
                    >
                        {{ brand.name }}
                    </option>
                </select>
                <InputError :message="createForm.errors.brand_id" />
            </div>

            <div class="grid gap-2">
                <Label for="product-barcode">{{
                    t('catalog::products.form.barcode')
                }}</Label>
                <Input
                    id="product-barcode"
                    v-model="createForm.barcode"
                    inputmode="numeric"
                    :placeholder="
                        t('catalog::products.form.barcode_placeholder')
                    "
                />
                <InputError :message="createForm.errors.barcode" />
            </div>

            <div class="grid gap-2">
                <Label for="product-secondary-barcodes">{{
                    t('catalog::products.form.secondary_barcodes')
                }}</Label>
                <Input
                    id="product-secondary-barcodes"
                    v-model="createForm.secondary_barcodes"
                    :placeholder="
                        t(
                            'catalog::products.form.secondary_barcodes_placeholder',
                        )
                    "
                />
                <InputError :message="createForm.errors.secondary_barcodes" />
            </div>

            <div class="grid gap-2">
                <Label for="product-unit">{{
                    t('catalog::products.form.unit')
                }}</Label>
                <Input
                    id="product-unit"
                    v-model="createForm.unit"
                    list="product-unit-options"
                    :placeholder="t('catalog::products.form.unit_placeholder')"
                />
                <datalist id="product-unit-options">
                    <option
                        v-for="unit in units"
                        :key="unit.value"
                        :value="unit.value"
                    >
                        {{ unit.label }}
                    </option>
                </datalist>
                <InputError :message="createForm.errors.unit" />
            </div>

            <div class="grid gap-2">
                <Label for="product-vat-rate">{{
                    t('catalog::products.form.vat_rate')
                }}</Label>
                <select
                    id="product-vat-rate"
                    v-model="createForm.vat_rate_code"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">
                        {{ t('catalog::products.form.vat_rate_none') }}
                    </option>
                    <option
                        v-for="rate in vatRates"
                        :key="rate.value"
                        :value="rate.value"
                    >
                        {{ rate.label }}
                    </option>
                </select>
                <InputError :message="createForm.errors.vat_rate_code" />
            </div>

            <div class="grid gap-2">
                <Label for="product-sale-net">{{
                    t('catalog::products.form.sale_price_net')
                }}</Label>
                <Input
                    id="product-sale-net"
                    v-model="createForm.sale_price_net"
                    inputmode="decimal"
                />
                <InputError :message="createForm.errors.sale_price_net" />
            </div>

            <div class="grid gap-2">
                <Label for="product-sale-gross">{{
                    t('catalog::products.form.sale_price_gross')
                }}</Label>
                <Input
                    id="product-sale-gross"
                    v-model="createForm.sale_price_gross"
                    inputmode="decimal"
                />
                <InputError :message="createForm.errors.sale_price_gross" />
            </div>

            <div class="grid gap-2">
                <Label for="product-purchase-net">{{
                    t('catalog::products.form.purchase_price_net')
                }}</Label>
                <Input
                    id="product-purchase-net"
                    v-model="createForm.purchase_price_net"
                    inputmode="decimal"
                />
                <InputError :message="createForm.errors.purchase_price_net" />
                <p class="text-xs text-muted-foreground">
                    {{ t('catalog::products.form.price_help', { currency }) }}
                </p>
            </div>

            <div class="grid gap-1">
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="createForm.active"
                        type="checkbox"
                        class="size-4 rounded border-input"
                    />
                    {{ t('catalog::products.form.active') }}
                </label>
                <p class="text-xs text-muted-foreground">
                    {{ t('catalog::products.form.active_help') }}
                </p>
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="createForm.processing">
                    <Spinner v-if="createForm.processing" />
                    {{ t('catalog::products.form.create') }}
                </Button>
            </div>
        </form>

        <form
            v-if="canManage && editingId !== null"
            class="grid gap-4 rounded-lg border border-primary/40 bg-muted/30 p-4 sm:grid-cols-2"
            @submit.prevent="submitEdit"
        >
            <div class="grid gap-2">
                <Label for="edit-product-sku">{{
                    t('catalog::products.form.sku')
                }}</Label>
                <Input id="edit-product-sku" v-model="editForm.sku" required />
                <InputError :message="editForm.errors.sku" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-name">{{
                    t('catalog::products.form.name')
                }}</Label>
                <Input
                    id="edit-product-name"
                    v-model="editForm.name"
                    required
                />
                <InputError :message="editForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-type">{{
                    t('catalog::products.form.type')
                }}</Label>
                <select
                    id="edit-product-type"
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
                <Label for="edit-product-description">{{
                    t('catalog::products.form.description')
                }}</Label>
                <Input
                    id="edit-product-description"
                    v-model="editForm.description"
                />
                <InputError :message="editForm.errors.description" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-category">{{
                    t('catalog::products.categories.title')
                }}</Label>
                <select
                    id="edit-product-category"
                    v-model="editForm.category_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option :value="null">
                        {{ t('catalog::products.categories.uncategorized') }}
                    </option>
                    <option
                        v-for="category in categories"
                        :key="category.id"
                        :value="category.id"
                    >
                        {{ category.name }}
                    </option>
                </select>
                <InputError :message="editForm.errors.category_id" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-product-brand">{{
                    t('catalog::products.brands.field')
                }}</Label>
                <select
                    id="edit-product-brand"
                    v-model="editForm.brand_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option :value="null">
                        {{ t('catalog::products.brands.no_brand') }}
                    </option>
                    <option
                        v-for="brand in brands"
                        :key="brand.id"
                        :value="brand.id"
                    >
                        {{ brand.name }}
                    </option>
                </select>
                <InputError :message="editForm.errors.brand_id" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-barcode">{{
                    t('catalog::products.form.barcode')
                }}</Label>
                <Input
                    id="edit-product-barcode"
                    v-model="editForm.barcode"
                    inputmode="numeric"
                    :placeholder="
                        t('catalog::products.form.barcode_placeholder')
                    "
                />
                <InputError :message="editForm.errors.barcode" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-secondary-barcodes">{{
                    t('catalog::products.form.secondary_barcodes')
                }}</Label>
                <Input
                    id="edit-product-secondary-barcodes"
                    v-model="editForm.secondary_barcodes"
                    :placeholder="
                        t(
                            'catalog::products.form.secondary_barcodes_placeholder',
                        )
                    "
                />
                <InputError :message="editForm.errors.secondary_barcodes" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-unit">{{
                    t('catalog::products.form.unit')
                }}</Label>
                <Input
                    id="edit-product-unit"
                    v-model="editForm.unit"
                    list="edit-product-unit-options"
                    :placeholder="t('catalog::products.form.unit_placeholder')"
                />
                <datalist id="edit-product-unit-options">
                    <option
                        v-for="unit in units"
                        :key="unit.value"
                        :value="unit.value"
                    >
                        {{ unit.label }}
                    </option>
                </datalist>
                <InputError :message="editForm.errors.unit" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-vat-rate">{{
                    t('catalog::products.form.vat_rate')
                }}</Label>
                <select
                    id="edit-product-vat-rate"
                    v-model="editForm.vat_rate_code"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">
                        {{ t('catalog::products.form.vat_rate_none') }}
                    </option>
                    <option
                        v-for="rate in vatRates"
                        :key="rate.value"
                        :value="rate.value"
                    >
                        {{ rate.label }}
                    </option>
                </select>
                <InputError :message="editForm.errors.vat_rate_code" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-sale-net">{{
                    t('catalog::products.form.sale_price_net')
                }}</Label>
                <Input
                    id="edit-product-sale-net"
                    v-model="editForm.sale_price_net"
                    inputmode="decimal"
                />
                <InputError :message="editForm.errors.sale_price_net" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-sale-gross">{{
                    t('catalog::products.form.sale_price_gross')
                }}</Label>
                <Input
                    id="edit-product-sale-gross"
                    v-model="editForm.sale_price_gross"
                    inputmode="decimal"
                />
                <InputError :message="editForm.errors.sale_price_gross" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-product-purchase-net">{{
                    t('catalog::products.form.purchase_price_net')
                }}</Label>
                <Input
                    id="edit-product-purchase-net"
                    v-model="editForm.purchase_price_net"
                    inputmode="decimal"
                />
                <InputError :message="editForm.errors.purchase_price_net" />
                <p class="text-xs text-muted-foreground">
                    {{ t('catalog::products.form.price_help', { currency }) }}
                </p>
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="editForm.active"
                    type="checkbox"
                    class="size-4 rounded border-input"
                />
                {{ t('catalog::products.form.active') }}
            </label>

            <div v-if="editingProduct" class="grid gap-2 sm:col-span-2">
                <Label for="edit-product-image">{{
                    t('catalog::products.image.label')
                }}</Label>
                <div class="flex flex-wrap items-center gap-4">
                    <img
                        v-if="editingProduct.image_version"
                        :src="imageSrc(editingProduct, 'medium')"
                        :alt="
                            t('catalog::products.image.alt', {
                                name: editingProduct.name,
                            })
                        "
                        class="size-24 rounded-md border border-border object-cover"
                    />
                    <div
                        v-else
                        class="flex size-24 items-center justify-center rounded-md border border-dashed border-border text-xs text-muted-foreground"
                    >
                        {{ t('catalog::products.image.none') }}
                    </div>
                    <div class="grid gap-2">
                        <input
                            id="edit-product-image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="text-sm"
                            data-test="product-image-input"
                            @change="uploadImage"
                        />
                        <p class="text-xs text-muted-foreground">
                            {{ t('catalog::products.image.help') }}
                        </p>
                        <Button
                            v-if="editingProduct.image_version"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="w-fit"
                            @click="removeImage(editingProduct)"
                        >
                            {{ t('catalog::products.image.remove') }}
                        </Button>
                    </div>
                </div>
                <InputError :message="imageError" />
            </div>

            <div class="flex items-end justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="editForm.processing"
                    @click="cancelEdit"
                >
                    {{ t('catalog::products.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('catalog::products.form.update') }}
                </Button>
            </div>
        </form>

        <form
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="applyFilters()"
        >
            <div class="grid gap-1">
                <Label for="product-search">{{
                    t('catalog::products.filters.search')
                }}</Label>
                <Input
                    id="product-search"
                    v-model="searchTerm"
                    type="search"
                    :placeholder="
                        t('catalog::products.filters.search_placeholder')
                    "
                />
            </div>
            <div class="grid gap-1">
                <Label for="product-filter-category">{{
                    t('catalog::products.categories.title')
                }}</Label>
                <select
                    id="product-filter-category"
                    v-model="categoryFilter"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    @change="applyFilters()"
                >
                    <option :value="null">
                        {{ t('catalog::products.filters.all') }}
                    </option>
                    <option
                        v-for="category in categories"
                        :key="category.id"
                        :value="category.id"
                    >
                        {{ category.name }}
                    </option>
                </select>
            </div>
            <div class="grid gap-1">
                <Label for="product-filter-brand">{{
                    t('catalog::products.brands.field')
                }}</Label>
                <select
                    id="product-filter-brand"
                    v-model="brandFilter"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    @change="applyFilters()"
                >
                    <option :value="null">
                        {{ t('catalog::products.filters.all') }}
                    </option>
                    <option
                        v-for="brand in brands"
                        :key="brand.id"
                        :value="brand.id"
                    >
                        {{ brand.name }}
                    </option>
                </select>
            </div>
            <div class="grid gap-1">
                <Label for="product-filter-type">{{
                    t('catalog::products.form.type')
                }}</Label>
                <select
                    id="product-filter-type"
                    v-model="typeFilter"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    @change="applyFilters()"
                >
                    <option value="">
                        {{ t('catalog::products.filters.all') }}
                    </option>
                    <option
                        v-for="type in types"
                        :key="type.value"
                        :value="type.value"
                    >
                        {{ type.label }}
                    </option>
                </select>
            </div>
            <div class="grid gap-1">
                <Label for="product-filter-active">{{
                    t('catalog::products.form.active')
                }}</Label>
                <select
                    id="product-filter-active"
                    v-model="activeFilter"
                    :disabled="archivedFilter"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    @change="applyFilters()"
                >
                    <option value="">
                        {{ t('catalog::products.filters.all') }}
                    </option>
                    <option value="1">
                        {{ t('catalog::products.filters.active_only') }}
                    </option>
                    <option value="0">
                        {{ t('catalog::products.inactive') }}
                    </option>
                </select>
            </div>
            <label class="flex items-center gap-2 pb-2 text-sm">
                <input
                    v-model="archivedFilter"
                    type="checkbox"
                    @change="applyFilters()"
                />
                {{ t('catalog::products.show_archived') }}
            </label>
            <Button type="submit" variant="outline">{{
                t('catalog::products.filters.apply')
            }}</Button>
        </form>

        <div class="overflow-hidden rounded-xl border bg-card shadow-card">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="max-sm:hidden">{{
                            t('catalog::products.form.sku')
                        }}</TableHead>
                        <TableHead>{{
                            t('catalog::products.form.name')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            t('catalog::products.form.type')
                        }}</TableHead>
                        <TableHead class="max-lg:hidden">{{
                            t('catalog::products.categories.title')
                        }}</TableHead>
                        <TableHead
                            class="text-right max-sm:whitespace-normal"
                            >{{
                                t('catalog::products.form.sale_price_gross')
                            }}</TableHead
                        >
                        <TableHead class="w-px">
                            <span class="sr-only">{{
                                t('ui.table.row_actions')
                            }}</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="product in products"
                        :key="product.id"
                        class="group/row"
                    >
                        <TableCell class="font-mono text-xs max-sm:hidden">
                            <div>{{ product.sku }}</div>
                            <div
                                v-if="product.barcode"
                                class="text-muted-foreground"
                            >
                                {{ product.barcode }}
                            </div>
                        </TableCell>
                        <TableCell class="sm:min-w-48">
                            <div class="flex items-center gap-3">
                                <img
                                    v-if="product.image_version"
                                    :src="imageSrc(product, 'thumb')"
                                    :alt="
                                        t('catalog::products.image.alt', {
                                            name: product.name,
                                        })
                                    "
                                    loading="lazy"
                                    class="size-10 shrink-0 rounded-lg object-cover"
                                />
                                <div class="min-w-0">
                                    <div class="font-medium">
                                        {{ product.name }}
                                    </div>
                                    <div
                                        class="font-mono text-xs text-muted-foreground sm:hidden"
                                    >
                                        {{ product.sku }}
                                    </div>
                                    <div
                                        v-if="product.description"
                                        class="line-clamp-2 text-xs text-muted-foreground"
                                    >
                                        {{ product.description }}
                                    </div>
                                    <div
                                        v-if="
                                            product.archived || !product.active
                                        "
                                        class="mt-1"
                                    >
                                        <StatusBadge
                                            :tone="
                                                product.archived
                                                    ? 'neutral'
                                                    : 'warning'
                                            "
                                        >
                                            {{
                                                product.archived
                                                    ? t(
                                                          'catalog::products.archived_badge',
                                                      )
                                                    : t(
                                                          'catalog::products.inactive',
                                                      )
                                            }}
                                        </StatusBadge>
                                    </div>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="max-md:hidden">
                            <StatusBadge tone="neutral" :dot="false">
                                {{ product.type_label }}
                            </StatusBadge>
                        </TableCell>
                        <TableCell class="text-muted-foreground max-lg:hidden">
                            {{
                                product.category_name ??
                                t('catalog::products.categories.uncategorized')
                            }}
                            <span
                                v-if="product.category_archived"
                                class="text-xs"
                            >
                                ({{ t('catalog::products.archived_badge') }})
                            </span>
                        </TableCell>
                        <TableCell class="text-right whitespace-nowrap tabular">
                            <template v-if="product.sale_price_gross !== null">
                                {{ product.sale_price_gross }}
                                {{ product.price_currency }}
                                <span
                                    v-if="product.unit"
                                    class="text-xs text-muted-foreground"
                                >
                                    / {{ unitLabel(product.unit) }}
                                </span>
                            </template>
                        </TableCell>
                        <TableCell class="text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-1">
                                <Button
                                    v-if="canManage && !product.archived"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="max-sm:hidden"
                                    @click="startEdit(product)"
                                >
                                    {{ t('catalog::products.form.edit') }}
                                </Button>
                                <RowActions
                                    v-if="!product.archived || canManage"
                                    :label="
                                        t('ui.table.row_actions') +
                                        ': ' +
                                        product.name
                                    "
                                >
                                    <DropdownMenuItem
                                        v-if="canManage && !product.archived"
                                        class="sm:hidden"
                                        @select="startEdit(product)"
                                    >
                                        {{ t('catalog::products.form.edit') }}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="!product.archived"
                                        as-child
                                    >
                                        <Link
                                            :href="
                                                variantsIndex.url(product.id)
                                            "
                                        >
                                            {{
                                                t(
                                                    'catalog::products.variants.open',
                                                )
                                            }}
                                            ({{ product.variants_count }})
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="!product.archived"
                                        as-child
                                    >
                                        <Link
                                            :href="
                                                labelsIndex.url({
                                                    query: {
                                                        'ids[]': product.id,
                                                    },
                                                })
                                            "
                                        >
                                            {{
                                                t(
                                                    'catalog::products.labels.open',
                                                )
                                            }}
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="
                                            canManage &&
                                            !product.archived &&
                                            !product.barcode
                                        "
                                        @select="
                                            generateProductBarcode(product)
                                        "
                                    >
                                        {{
                                            t(
                                                'catalog::products.barcode_generation.generate',
                                            )
                                        }}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="canManage && product.archived"
                                        @select="
                                            restoreArchivedProduct(product)
                                        "
                                    >
                                        {{ t('catalog::products.restore') }}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="canManage && !product.archived"
                                        variant="destructive"
                                        @select="removeProduct(product)"
                                    >
                                        {{ t('catalog::products.archive') }}
                                    </DropdownMenuItem>
                                </RowActions>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="products.length === 0">
                        <TableCell
                            colspan="6"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('catalog::products.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <div
            v-if="pagination.last_page > 1"
            class="flex items-center justify-between text-sm text-muted-foreground"
        >
            <span>{{
                t('catalog::products.pagination.summary', {
                    page: pagination.page,
                    pages: pagination.last_page,
                    total: pagination.total,
                })
            }}</span>
            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="pagination.page <= 1"
                    @click="applyFilters(pagination.page - 1)"
                >
                    {{ t('catalog::products.pagination.previous') }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="pagination.page >= pagination.last_page"
                    @click="applyFilters(pagination.page + 1)"
                >
                    {{ t('catalog::products.pagination.next') }}
                </Button>
            </div>
        </div>
    </div>
</template>
