<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { index as productsIndex } from '@/routes/catalog/products';
import PageContainer from '@/components/PageContainer.vue';

type LabelItem = {
    product_id: number;
    sku: string;
    name: string;
    barcode: string | null;
    barcode_svg: string | null;
    price: string | null;
    currency: string;
};

const props = defineProps<{
    labels: LabelItem[];
    copies: number;
}>();

const { t, formatNumber } = useI18n();

const sheet = computed(() =>
    props.labels.flatMap((label) =>
        Array.from({ length: props.copies }, (_, copy) => ({
            ...label,
            key: `${label.product_id}-${copy}`,
        })),
    ),
);

const print = (): void => {
    window.print();
};
</script>

<template>
    <Head :title="t('catalog::products.labels.title')" />

    <PageContainer width="5xl">
        <div class="flex flex-col gap-4 print:hidden">
            <Heading
                :title="t('catalog::products.labels.title')"
                :description="t('catalog::products.labels.description')"
            />
            <div class="flex gap-2">
                <Button
                    type="button"
                    :disabled="sheet.length === 0"
                    @click="print"
                >
                    {{ t('catalog::products.labels.print') }}
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="productsIndex.url()">
                        {{ t('catalog::products.labels.back') }}
                    </Link>
                </Button>
            </div>
            <p v-if="sheet.length === 0" class="text-sm text-muted-foreground">
                {{ t('catalog::products.labels.empty') }}
            </p>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 print:grid-cols-3">
            <div
                v-for="label in sheet"
                :key="label.key"
                class="flex break-inside-avoid flex-col items-center gap-1 rounded border border-border p-3 text-center text-sm"
            >
                <div class="font-medium">{{ label.name }}</div>
                <div class="text-xs text-muted-foreground">{{ label.sku }}</div>
                <!-- eslint-disable-next-line vue/no-v-html -->
                <div v-if="label.barcode_svg" v-html="label.barcode_svg" />
                <div v-else-if="label.barcode" class="font-mono text-xs">
                    {{ label.barcode }}
                </div>
                <div v-else class="text-xs text-muted-foreground">
                    {{ t('catalog::products.labels.no_barcode') }}
                </div>
                <div
                    v-if="label.price !== null"
                    class="text-base font-semibold"
                >
                    {{
                        formatNumber(label.price, { maximumFractionDigits: 2 })
                    }}
                    {{ label.currency }}
                </div>
            </div>
        </div>
    </PageContainer>
</template>
