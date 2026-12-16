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
} from '@/routes/catalog/categories';
import { index as indexProducts } from '@/routes/catalog/products';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type CategoryItem = {
    id: number;
    name: string;
    products_count: number;
    archived: boolean;
};

const props = defineProps<{
    categories: CategoryItem[];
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

const startEdit = (category: CategoryItem): void => {
    editingId.value = category.id;
    editForm.clearErrors();
    editForm.name = category.name;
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

const removeCategory = (category: CategoryItem): void => {
    if (
        !window.confirm(
            t('catalog::products.categories.archive_confirm', {
                name: category.name,
            }),
        )
    ) {
        return;
    }

    router.delete(destroyRoute.url(category.id), {
        preserveScroll: true,
    });
};

const restoreCategory = (item: CategoryItem): void => {
    router.post(restoreRoute.url(item.id), {}, { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('catalog::products.categories.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('catalog::products.categories.title')"
            :description="t('catalog::products.categories.description')"
        />

        <PageSection
            as="form"
            v-if="canManage && editingId === null"
            class="flex flex-col gap-4 sm:flex-row sm:items-end"
            @submit.prevent="submitCreate"
        >
            <div class="grid flex-1 gap-2">
                <Label for="category-name">{{
                    t('catalog::products.categories.form.name')
                }}</Label>
                <Input
                    id="category-name"
                    v-model="createForm.name"
                    required
                    :placeholder="
                        t('catalog::products.categories.form.name_placeholder')
                    "
                />
                <InputError :message="createForm.errors.name" />
            </div>
            <Button type="submit" :disabled="createForm.processing">
                <Spinner v-if="createForm.processing" />
                {{ t('catalog::products.categories.form.create') }}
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
                <Label for="edit-category-name">{{
                    t('catalog::products.categories.form.name')
                }}</Label>
                <Input
                    id="edit-category-name"
                    v-model="editForm.name"
                    required
                />
                <InputError :message="editForm.errors.name" />
            </div>
            <div class="flex gap-2">
                <Button type="button" variant="outline" @click="cancelEdit">
                    {{ t('catalog::products.categories.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('catalog::products.categories.form.update') }}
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
                        ? t('catalog::products.categories.show_active')
                        : t('catalog::products.categories.show_archived')
                }}
            </Link>
        </div>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="font-medium">
                            {{ t('catalog::products.categories.form.name') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{
                                t(
                                    'catalog::products.categories.product_count_heading',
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
                    <TableRow v-for="category in categories" :key="category.id">
                        <TableCell class="font-medium">{{
                            category.name
                        }}</TableCell>
                        <TableCell class="text-muted-foreground">
                            {{
                                t(
                                    'catalog::products.categories.product_count',
                                    {
                                        count: category.products_count,
                                    },
                                )
                            }}
                        </TableCell>
                        <TableCell v-if="canManage" class="text-right">
                            <div class="flex justify-end gap-2">
                                <Button
                                    v-if="category.archived"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="restoreCategory(category)"
                                >
                                    {{
                                        t(
                                            'catalog::products.categories.form.restore',
                                        )
                                    }}
                                </Button>
                                <template v-else>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEdit(category)"
                                    >
                                        {{
                                            t(
                                                'catalog::products.categories.form.edit',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="removeCategory(category)"
                                    >
                                        {{
                                            t(
                                                'catalog::products.categories.form.archive',
                                            )
                                        }}
                                    </Button>
                                </template>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="categories.length === 0">
                        <TableCell
                            :colspan="canManage ? 3 : 2"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('catalog::products.categories.empty') }}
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
