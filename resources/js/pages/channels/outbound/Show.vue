<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';

const props = defineProps<{
    connection: { id: number; name: string; mode: string; status: string };
    settings: {
        location_ids: number[];
        reserve_mode: string;
        reserve: string;
        delay: number;
        rate_limit: number;
        price_sync: boolean;
        price_source: string;
    };
    locations: { id: number; name: string }[];
    deviations: {
        item_id: number;
        kind: string;
        product_id: number;
        sku: string | null;
        external_id: string | null;
        quantity: string;
    }[];
    deviation_total: number;
    pending: number;
    failed: number;
    live_reasons: string[];
    can_settings: boolean;
    can_manage: boolean;
}>();

const { t } = useI18n();

const base = computed(() => `/app/channels/connections/${props.connection.id}`);
const form = useForm({
    location_ids: [...props.settings.location_ids],
    reserve_mode: props.settings.reserve_mode,
    reserve: props.settings.reserve,
    delay: props.settings.delay,
    rate_limit: props.settings.rate_limit,
    price_sync: props.settings.price_sync,
    price_source: props.settings.price_source,
});
const live = useForm({ reason: props.live_reasons[0] ?? 'other' });

const save = () => form.put(`${base.value}/outbound`);
const goLive = () => live.post(`${base.value}/outbound/live`);
const reload = () => router.reload();
</script>

<template>
    <Head :title="t('channels::channels.outbound.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-6">
        <Heading
            :title="t('channels::channels.outbound.title')"
            :description="t('channels::channels.outbound.description')"
        />

        <div class="flex flex-wrap items-center gap-3">
            <Button as-child variant="outline">
                <Link :href="base">{{
                    t('channels::channels.outbound.back')
                }}</Link>
            </Button>
            <Button variant="outline" @click="reload">↻</Button>
            <span class="text-sm" data-test="outbound-mode">{{
                t(`channels::channels.outbound.mode.${connection.mode}`)
            }}</span>
            <span class="text-sm" data-test="outbound-pending">
                {{ t('channels::channels.outbound.counts.pending') }}:
                {{ pending }}
            </span>
            <span class="text-sm" data-test="outbound-failed">
                {{ t('channels::channels.outbound.counts.failed') }}:
                {{ failed }}
            </span>
        </div>

        <form
            v-if="can_settings"
            class="flex flex-col gap-3"
            @submit.prevent="save"
        >
            <h2 class="text-lg font-medium">
                {{ t('channels::channels.outbound.settings.title') }}
            </h2>
            <fieldset class="flex flex-col gap-1">
                <legend class="text-sm">
                    {{ t('channels::channels.outbound.settings.locations') }}
                </legend>
                <label
                    v-for="location in locations"
                    :key="location.id"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.location_ids"
                        type="checkbox"
                        :value="location.id"
                        data-test="outbound-location"
                    />
                    {{ location.name }}
                </label>
            </fieldset>
            <label class="flex flex-col gap-1 text-sm">
                {{ t('channels::channels.outbound.settings.reserve_mode') }}
                <select
                    v-model="form.reserve_mode"
                    class="rounded-md border px-2 py-1"
                    data-test="outbound-reserve-mode"
                >
                    <option value="fixed">
                        {{ t('channels::channels.outbound.settings.fixed') }}
                    </option>
                    <option value="percent">
                        {{ t('channels::channels.outbound.settings.percent') }}
                    </option>
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm">
                {{ t('channels::channels.outbound.settings.reserve') }}
                <Input
                    v-model="form.reserve"
                    maxlength="12"
                    data-test="outbound-reserve"
                />
            </label>
            <label class="flex flex-col gap-1 text-sm">
                {{ t('channels::channels.outbound.settings.delay') }}
                <Input
                    v-model.number="form.delay"
                    type="number"
                    min="0"
                    max="600"
                    data-test="outbound-delay"
                />
            </label>
            <label class="flex flex-col gap-1 text-sm">
                {{ t('channels::channels.outbound.settings.rate_limit') }}
                <Input
                    v-model.number="form.rate_limit"
                    type="number"
                    min="10"
                    max="300"
                    data-test="outbound-rate"
                />
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="form.price_sync"
                    type="checkbox"
                    data-test="outbound-price-sync"
                />
                {{ t('channels::channels.outbound.settings.price_sync') }}
            </label>
            <label class="flex flex-col gap-1 text-sm">
                {{ t('channels::channels.outbound.settings.price_source') }}
                <select
                    v-model="form.price_source"
                    class="rounded-md border px-2 py-1"
                    data-test="outbound-price-source"
                >
                    <option value="vendolum">
                        {{
                            t(
                                'channels::channels.outbound.settings.source_vendolum',
                            )
                        }}
                    </option>
                    <option value="store">
                        {{
                            t(
                                'channels::channels.outbound.settings.source_store',
                            )
                        }}
                    </option>
                </select>
            </label>
            <div>
                <Button
                    type="submit"
                    :disabled="form.processing"
                    data-test="outbound-save"
                >
                    {{ t('channels::channels.outbound.settings.save') }}
                </Button>
            </div>
        </form>

        <form
            v-if="can_manage && connection.mode === 'shadow'"
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="goLive"
        >
            <h2 class="w-full text-lg font-medium">
                {{ t('channels::channels.outbound.live.title') }}
            </h2>
            <label class="flex flex-col gap-1 text-sm">
                {{ t('channels::channels.outbound.live.reason') }}
                <select
                    v-model="live.reason"
                    class="rounded-md border px-2 py-1"
                    data-test="outbound-live-reason"
                >
                    <option
                        v-for="reason in live_reasons"
                        :key="reason"
                        :value="reason"
                    >
                        {{
                            t(
                                `channels::channels.outbound.live.reasons.${reason}`,
                            )
                        }}
                    </option>
                </select>
            </label>
            <Button
                type="submit"
                :disabled="live.processing"
                data-test="outbound-live"
            >
                {{ t('channels::channels.outbound.live.submit') }}
            </Button>
        </form>

        <section class="flex flex-col gap-2">
            <h2 class="text-lg font-medium">
                {{ t('channels::channels.outbound.deviations.title') }}
                ({{ deviation_total }})
            </h2>
            <p
                v-if="deviations.length === 0"
                class="text-sm"
                data-test="outbound-empty"
            >
                {{ t('channels::channels.outbound.deviations.empty') }}
            </p>
            <table v-else class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b">
                        <th class="py-2" />
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.outbound.deviations.columns.product',
                                )
                            }}
                        </th>
                        <th class="py-2">
                            {{
                                t(
                                    'channels::channels.outbound.deviations.columns.quantity',
                                )
                            }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in deviations"
                        :key="row.item_id"
                        class="border-b"
                    >
                        <td class="py-2">
                            {{
                                row.kind === 'price'
                                    ? t(
                                          'channels::channels.outbound.deviations.kinds.price',
                                      )
                                    : t(
                                          'channels::channels.outbound.deviations.kinds.stock',
                                      )
                            }}
                        </td>
                        <td class="py-2">{{ row.sku ?? row.external_id }}</td>
                        <td class="py-2">{{ row.quantity }}</td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
