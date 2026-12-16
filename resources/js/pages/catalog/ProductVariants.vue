<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { index as productsIndex } from '@/routes/catalog/products';
import {
    destroy as destroyVariant,
    store as storeVariant,
    update as updateVariant,
} from '@/routes/catalog/products/variants';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type ProductSummary = {
    id: number;
    sku: string;
    name: string;
    variants_count: number;
};

type VariantItem = {
    id: number;
    sku: string;
    name: string;
    product_id: number;
    size: string | null;
    color: string | null;
    active: boolean;
    updated_at: string | null;
};

const props = defineProps<{
    product: ProductSummary;
    variants: VariantItem[];
    canManage: boolean;
}>();

const { t } = useI18n();

const editingId = ref<number | null>(null);

const createForm = useForm({
    sku: '',
    name: '',
    size: '',
    color: '',
    active: true,
});

const editForm = useForm({
    sku: '',
    name: '',
    size: '',
    color: '',
    active: true,
});

const submitCreate = (): void => {
    createForm.post(storeVariant.url(props.product.id), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset('sku', 'name', 'size', 'color');
        },
    });
};

const startEdit = (variant: VariantItem): void => {
    editingId.value = variant.id;
    editForm.clearErrors();
    editForm.sku = variant.sku;
    editForm.name = variant.name;
    editForm.size = variant.size ?? '';
    editForm.color = variant.color ?? '';
    editForm.active = variant.active;
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.put(
        updateVariant.url({
            product: props.product.id,
            variant: editingId.value,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                editingId.value = null;
            },
        },
    );
};

const removeVariant = (variant: VariantItem): void => {
    if (
        !window.confirm(
            t('catalog::products.variants.delete_confirm', {
                name: variant.name,
            }),
        )
    ) {
        return;
    }

    router.delete(
        destroyVariant.url({
            product: props.product.id,
            variant: variant.id,
        }),
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head :title="t('catalog::products.variants.title')" />

    <PageContainer width="5xl">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <Heading
                :title="t('catalog::products.variants.title')"
                :description="
                    t('catalog::products.variants.description', {
                        product: product.name,
                    })
                "
            />
            <Link
                :href="productsIndex()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('catalog::products.variants.back') }}
            </Link>
        </div>

        <PageSection as="div" tone="muted" class="text-sm">
            <span class="font-mono text-xs text-muted-foreground">
                {{ product.sku }}
            </span>
            <span class="ml-2 font-medium">{{ product.name }}</span>
            <span class="ml-2 text-muted-foreground">
                {{
                    t('catalog::products.variants.count', {
                        count: variants.length,
                    })
                }}
            </span>
        </PageSection>

        <PageSection
            as="form"
            v-if="canManage && editingId === null"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="submitCreate"
        >
            <div class="grid gap-2">
                <Label for="variant-sku">{{
                    t('catalog::products.variants.form.sku')
                }}</Label>
                <Input
                    id="variant-sku"
                    v-model="createForm.sku"
                    required
                    :placeholder="
                        t('catalog::products.variants.form.sku_placeholder')
                    "
                />
                <InputError :message="createForm.errors.sku" />
            </div>

            <div class="grid gap-2">
                <Label for="variant-name">{{
                    t('catalog::products.variants.form.name')
                }}</Label>
                <Input
                    id="variant-name"
                    v-model="createForm.name"
                    required
                    :placeholder="
                        t('catalog::products.variants.form.name_placeholder')
                    "
                />
                <InputError :message="createForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="variant-size">{{
                    t('catalog::products.variants.form.size')
                }}</Label>
                <Input
                    id="variant-size"
                    v-model="createForm.size"
                    :placeholder="
                        t('catalog::products.variants.form.size_placeholder')
                    "
                />
                <InputError :message="createForm.errors.size" />
            </div>

            <div class="grid gap-2">
                <Label for="variant-color">{{
                    t('catalog::products.variants.form.color')
                }}</Label>
                <Input
                    id="variant-color"
                    v-model="createForm.color"
                    :placeholder="
                        t('catalog::products.variants.form.color_placeholder')
                    "
                />
                <InputError :message="createForm.errors.color" />
            </div>

            <div class="grid gap-1">
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="createForm.active"
                        type="checkbox"
                        class="size-4 rounded border-input"
                    />
                    {{ t('catalog::products.variants.form.active') }}
                </label>
                <p class="text-xs text-muted-foreground">
                    {{ t('catalog::products.variants.form.active_help') }}
                </p>
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="createForm.processing">
                    <Spinner v-if="createForm.processing" />
                    {{ t('catalog::products.variants.form.create') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            tone="editing"
            v-if="canManage && editingId !== null"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="submitEdit"
        >
            <div class="grid gap-2">
                <Label for="edit-variant-sku">{{
                    t('catalog::products.variants.form.sku')
                }}</Label>
                <Input id="edit-variant-sku" v-model="editForm.sku" required />
                <InputError :message="editForm.errors.sku" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-variant-name">{{
                    t('catalog::products.variants.form.name')
                }}</Label>
                <Input
                    id="edit-variant-name"
                    v-model="editForm.name"
                    required
                />
                <InputError :message="editForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-variant-size">{{
                    t('catalog::products.variants.form.size')
                }}</Label>
                <Input id="edit-variant-size" v-model="editForm.size" />
                <InputError :message="editForm.errors.size" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-variant-color">{{
                    t('catalog::products.variants.form.color')
                }}</Label>
                <Input id="edit-variant-color" v-model="editForm.color" />
                <InputError :message="editForm.errors.color" />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="editForm.active"
                    type="checkbox"
                    class="size-4 rounded border-input"
                />
                {{ t('catalog::products.variants.form.active') }}
            </label>

            <div class="flex items-end justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="editForm.processing"
                    @click="cancelEdit"
                >
                    {{ t('catalog::products.variants.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('catalog::products.variants.form.update') }}
                </Button>
            </div>
        </PageSection>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="font-medium">
                            {{ t('catalog::products.variants.form.sku') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('catalog::products.variants.form.name') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('catalog::products.variants.form.size') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('catalog::products.variants.form.color') }}
                        </TableHead>
                        <TableHead
                            v-if="canManage"
                            class="text-right font-medium"
                        ></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="variant in variants" :key="variant.id">
                        <TableCell class="font-mono text-xs">{{
                            variant.sku
                        }}</TableCell>
                        <TableCell>
                            <div class="font-medium">{{ variant.name }}</div>
                            <span
                                v-if="!variant.active"
                                class="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900"
                            >
                                {{ t('catalog::products.inactive') }}
                            </span>
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ variant.size ?? '–' }}
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ variant.color ?? '–' }}
                        </TableCell>
                        <TableCell v-if="canManage" class="text-right">
                            <div class="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="startEdit(variant)"
                                >
                                    {{
                                        t(
                                            'catalog::products.variants.form.edit',
                                        )
                                    }}
                                </Button>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    @click="removeVariant(variant)"
                                >
                                    {{
                                        t(
                                            'catalog::products.variants.form.delete',
                                        )
                                    }}
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="variants.length === 0">
                        <TableCell
                            :colspan="canManage ? 5 : 4"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('catalog::products.variants.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
    </PageContainer>
</template>
