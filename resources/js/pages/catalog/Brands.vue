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
import {
    destroy as destroyRoute,
    index as indexRoute,
    restore as restoreRoute,
    store as storeRoute,
    update as updateRoute,
} from '@/routes/catalog/brands';
import { index as indexProducts } from '@/routes/catalog/products';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type BrandItem = {
    id: number;
    name: string;
    products_count: number;
    archived: boolean;
};

const props = defineProps<{
    brands: BrandItem[];
    canManage: boolean;
    archived: boolean;
}>();

const { t } = useI18n();
const editingId = ref<number | null>(null);
const createForm = useForm({ name: '' });
const editForm = useForm({ name: '' });

const submitCreate = (): void => {
    createForm.post(storeRoute.url(), {
        preserveScroll: true,
        onSuccess: () => createForm.reset(),
    });
};

const startEdit = (brand: BrandItem): void => {
    editingId.value = brand.id;
    editForm.clearErrors();
    editForm.name = brand.name;
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.put(updateRoute.url(editingId.value), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const removeBrand = (brand: BrandItem): void => {
    if (
        !window.confirm(
            t('catalog::products.brands.archive_confirm', {
                name: brand.name,
            }),
        )
    ) {
        return;
    }

    router.delete(destroyRoute.url(brand.id), {
        preserveScroll: true,
    });
};

const restoreBrand = (item: BrandItem): void => {
    router.post(restoreRoute.url(item.id), {}, { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('catalog::products.brands.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('catalog::products.brands.title')"
            :description="t('catalog::products.brands.description')"
        />

        <PageSection
            as="form"
            v-if="canManage && editingId === null"
            class="flex flex-col gap-4 sm:flex-row sm:items-end"
            @submit.prevent="submitCreate"
        >
            <div class="grid flex-1 gap-2">
                <Label for="brand-name">{{
                    t('catalog::products.brands.form.name')
                }}</Label>
                <Input
                    id="brand-name"
                    v-model="createForm.name"
                    required
                    :placeholder="
                        t('catalog::products.brands.form.name_placeholder')
                    "
                />
                <InputError :message="createForm.errors.name" />
            </div>
            <Button type="submit" :disabled="createForm.processing">
                <Spinner v-if="createForm.processing" />
                {{ t('catalog::products.brands.form.create') }}
            </Button>
        </PageSection>

        <PageSection
            as="form"
            tone="editing"
            v-if="canManage && editingId !== null"
            class="flex flex-col gap-4 sm:flex-row sm:items-end"
            @submit.prevent="submitEdit"
        >
            <div class="grid flex-1 gap-2">
                <Label for="edit-brand-name">{{
                    t('catalog::products.brands.form.name')
                }}</Label>
                <Input id="edit-brand-name" v-model="editForm.name" required />
                <InputError :message="editForm.errors.name" />
            </div>
            <div class="flex gap-2">
                <Button type="button" variant="outline" @click="cancelEdit">
                    {{ t('catalog::products.brands.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('catalog::products.brands.form.update') }}
                </Button>
            </div>
        </PageSection>

        <div class="flex justify-end">
            <Link
                :href="
                    archived
                        ? indexRoute.url()
                        : indexRoute.url({ query: { archived: 1 } })
                "
                class="text-sm text-primary underline"
            >
                {{
                    archived
                        ? t('catalog::products.brands.show_active')
                        : t('catalog::products.brands.show_archived')
                }}
            </Link>
        </div>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="font-medium">
                            {{ t('catalog::products.brands.form.name') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{
                                t(
                                    'catalog::products.brands.product_count_heading',
                                )
                            }}
                        </TableHead>
                        <TableHead
                            v-if="canManage"
                            class="text-right font-medium"
                        ></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="brand in brands" :key="brand.id">
                        <TableCell class="font-medium">{{
                            brand.name
                        }}</TableCell>
                        <TableCell class="text-muted-foreground">
                            {{
                                t('catalog::products.brands.product_count', {
                                    count: brand.products_count,
                                })
                            }}
                        </TableCell>
                        <TableCell v-if="canManage" class="text-right">
                            <div class="flex justify-end gap-2">
                                <Button
                                    v-if="brand.archived"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="restoreBrand(brand)"
                                >
                                    {{
                                        t(
                                            'catalog::products.brands.form.restore',
                                        )
                                    }}
                                </Button>
                                <template v-else>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEdit(brand)"
                                    >
                                        {{
                                            t(
                                                'catalog::products.brands.form.edit',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="removeBrand(brand)"
                                    >
                                        {{
                                            t(
                                                'catalog::products.brands.form.archive',
                                            )
                                        }}
                                    </Button>
                                </template>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="brands.length === 0">
                        <TableCell
                            :colspan="canManage ? 3 : 2"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('catalog::products.brands.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <Link
            :href="indexProducts.url()"
            class="text-sm text-primary underline"
        >
            {{ t('catalog::products.nav') }}
        </Link>
    </PageContainer>
</template>
