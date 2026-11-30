<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    destroy as destroyProduct,
    store as storeProduct,
    update as updateProduct,
} from '@/routes/catalog/products';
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
    description: string | null;
    active: boolean;
    variants_count: number;
    updated_at: string | null;
};

type ProductCategoryOption = {
    id: number;
    name: string;
};

const props = defineProps<{
    products: ProductItem[];
    types: ProductTypeOption[];
    categories: ProductCategoryOption[];
    canManage: boolean;
}>();

const { t } = useI18n();

const editingId = ref<number | null>(null);

const createForm = useForm({
    sku: '',
    name: '',
    type: props.types[0]?.value ?? 'finished_good',
    category_id: null as number | null,
    description: '',
    active: true,
});

const editForm = useForm({
    sku: '',
    name: '',
    type: props.types[0]?.value ?? 'finished_good',
    category_id: null as number | null,
    description: '',
    active: true,
});

const submitCreate = (): void => {
    createForm.post(storeProduct.url(), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset('sku', 'name', 'description');
            createForm.category_id = null;
        },
    });
};

const startEdit = (product: ProductItem): void => {
    editingId.value = product.id;
    editForm.clearErrors();
    editForm.sku = product.sku;
    editForm.name = product.name;
    editForm.type = product.type;
    editForm.category_id = product.category_id;
    editForm.description = product.description ?? '';
    editForm.active = product.active;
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

const removeProduct = (product: ProductItem): void => {
    if (
        !window.confirm(
            t('catalog::products.delete_confirm', { name: product.name }),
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

            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="editForm.active"
                    type="checkbox"
                    class="size-4 rounded border-input"
                />
                {{ t('catalog::products.form.active') }}
            </label>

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

        <div class="overflow-x-auto rounded-lg border border-border">
            <table class="w-full border-collapse text-sm">
                <thead class="bg-muted/40 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">
                            {{ t('catalog::products.form.sku') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{ t('catalog::products.form.name') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{ t('catalog::products.form.type') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{ t('catalog::products.categories.title') }}
                        </th>
                        <th class="p-3 text-right font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="product in products"
                        :key="product.id"
                        class="border-t border-border"
                    >
                        <td class="p-3 font-mono text-xs">{{ product.sku }}</td>
                        <td class="p-3">
                            <div class="font-medium">{{ product.name }}</div>
                            <div
                                v-if="product.description"
                                class="text-xs text-muted-foreground"
                            >
                                {{ product.description }}
                            </div>
                        </td>
                        <td class="p-3">
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs"
                            >
                                {{ product.type_label }}
                            </span>
                            <span
                                v-if="!product.active"
                                class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900"
                            >
                                {{ t('catalog::products.inactive') }}
                            </span>
                        </td>
                        <td class="p-3 text-muted-foreground">
                            {{
                                product.category_name ??
                                t('catalog::products.categories.uncategorized')
                            }}
                        </td>
                        <td class="p-3 text-right">
                            <div class="flex justify-end gap-2">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="variantsIndex.url(product.id)">
                                        {{
                                            t('catalog::products.variants.open')
                                        }}
                                        ({{ product.variants_count }})
                                    </Link>
                                </Button>
                                <template v-if="canManage">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEdit(product)"
                                    >
                                        {{ t('catalog::products.form.edit') }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="removeProduct(product)"
                                    >
                                        {{ t('catalog::products.form.delete') }}
                                    </Button>
                                </template>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="products.length === 0">
                        <td
                            colspan="5"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('catalog::products.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
