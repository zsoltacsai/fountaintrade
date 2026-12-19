<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';

type Promotion = {
    price: string;
    currency: string;
    starts_at: string | null;
    ends_at: string | null;
    active: boolean;
};

const props = defineProps<{
    productId: number;
    promotion: Promotion | null;
    canManage: boolean;
}>();

const { t } = useI18n();

const open = ref(false);
const price = ref(props.promotion?.price ?? '');
const startsAt = ref(props.promotion?.starts_at?.slice(0, 16) ?? '');
const endsAt = ref(props.promotion?.ends_at?.slice(0, 16) ?? '');

const url = `/app/channels/feeds/promotions/${props.productId}`;

const save = () =>
    router.post(
        url,
        {
            price: price.value,
            starts_at: startsAt.value === '' ? null : startsAt.value,
            ends_at: endsAt.value === '' ? null : endsAt.value,
        },
        { preserveScroll: true, onSuccess: () => (open.value = false) },
    );

const clear = () =>
    router.delete(url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
</script>

<template>
    <div class="flex flex-col gap-1 text-sm" data-test="promotion-cell">
        <p v-if="promotion" data-test="promotion-summary">
            {{ promotion.price }} {{ promotion.currency }}
            <span class="text-xs text-muted-foreground">{{
                promotion.active
                    ? t('channels-feeds::feeds.products.promotion.active')
                    : t('channels-feeds::feeds.products.promotion.inactive')
            }}</span>
        </p>
        <button
            v-if="canManage && !open"
            type="button"
            class="w-fit text-xs underline"
            data-test="promotion-edit"
            @click="open = true"
        >
            {{ t('channels-feeds::feeds.products.promotion.edit') }}
        </button>
        <form
            v-if="open"
            class="flex flex-col gap-2"
            data-test="promotion-form"
            @submit.prevent="save"
        >
            <div class="grid gap-1">
                <Label :for="`promo-price-${productId}`">{{
                    t('channels-feeds::feeds.products.promotion.price')
                }}</Label>
                <Input :id="`promo-price-${productId}`" v-model="price" />
            </div>
            <div class="grid gap-1">
                <Label :for="`promo-from-${productId}`">{{
                    t('channels-feeds::feeds.products.promotion.starts_at')
                }}</Label>
                <Input
                    :id="`promo-from-${productId}`"
                    v-model="startsAt"
                    type="datetime-local"
                />
            </div>
            <div class="grid gap-1">
                <Label :for="`promo-to-${productId}`">{{
                    t('channels-feeds::feeds.products.promotion.ends_at')
                }}</Label>
                <Input
                    :id="`promo-to-${productId}`"
                    v-model="endsAt"
                    type="datetime-local"
                />
            </div>
            <div class="flex flex-wrap gap-2">
                <Button type="submit" size="sm">{{
                    t('channels-feeds::feeds.products.promotion.save')
                }}</Button>
                <Button
                    v-if="promotion"
                    type="button"
                    size="sm"
                    variant="outline"
                    data-test="promotion-clear"
                    @click="clear"
                    >{{
                        t('channels-feeds::feeds.products.promotion.clear')
                    }}</Button
                >
            </div>
        </form>
    </div>
</template>
