<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import { index as posIndex } from '@/routes/pos';
import {
    accept as acceptConflict,
    index as conflictsIndex,
    reject as rejectConflict,
} from '@/routes/pos/conflicts';
import { index as devicesIndex } from '@/routes/pos/devices';
import { show as saleShow } from '@/routes/pos/sales';
import PageContainer from '@/components/PageContainer.vue';

type PayloadLine = {
    product_sku?: string | null;
    description?: string | null;
    quantity?: string;
    unit_price?: string;
    vat_rate_code?: string;
    price_basis?: string;
};

type ConflictPayload = {
    receipt_number?: string;
    device_completed_at?: string;
    payment_method?: string;
    cash_received?: string | null;
    type?: string;
    refund_method?: string | null;
    reason?: string | null;
    note?: string | null;
    lines?: PayloadLine[];
};

type ConflictRow = {
    id: number;
    kind: 'sale' | 'return';
    reason: string;
    detail: string | null;
    status: 'pending' | 'accepted' | 'rejected';
    acceptable: boolean;
    device_name: string;
    client_uuid: string;
    payload: ConflictPayload;
    sale_id: number | null;
    resolved_at: string | null;
    resolution_note: string | null;
    created_at: string;
};

const props = defineProps<{
    conflicts: ConflictRow[];
    status: 'pending' | 'accepted' | 'rejected';
    statuses: string[];
    pending_count: number;
    window_hours: number;
}>();

const { t, formatDateTime, formatQuantity } = useI18n();

const notes = reactive<Record<number, string>>({});

const accept = (conflict: ConflictRow): void => {
    router.post(
        acceptConflict.url({ conflict: conflict.id }),
        {},
        { preserveScroll: true },
    );
};

const reject = (conflict: ConflictRow): void => {
    const note = (notes[conflict.id] ?? '').trim();

    router.post(
        rejectConflict.url({ conflict: conflict.id }),
        { note: note === '' ? null : note },
        { preserveScroll: true },
    );
};

const reasonLabel = (reason: string): string => {
    switch (reason) {
        case 'offline_window_exceeded':
            return t('pos::pos.conflicts.reasons.offline_window_exceeded', {
                hours: props.window_hours,
            });
        case 'clock_in_future':
            return t('pos::pos.conflicts.reasons.clock_in_future');
        case 'clock_in_past':
            return t('pos::pos.conflicts.reasons.clock_in_past');
        case 'closed_day':
            return t('pos::pos.conflicts.reasons.closed_day');
        case 'invalid_location':
            return t('pos::pos.conflicts.reasons.invalid_location');
        case 'unknown_vat_rate':
            return t('pos::pos.conflicts.reasons.unknown_vat_rate');
        case 'receipt_number_conflict':
            return t('pos::pos.conflicts.reasons.receipt_number_conflict');
        case 'token_collision':
            return t('pos::pos.conflicts.reasons.token_collision');
        case 'invalid_sale':
            return t('pos::pos.conflicts.reasons.invalid_sale');
        case 'unknown_sale':
            return t('pos::pos.conflicts.reasons.unknown_sale');
        default:
            return t('pos::pos.conflicts.reasons.invalid_return');
    }
};

const statusLabel = (status: string): string => {
    if (status === 'accepted') {
        return t('pos::pos.conflicts.status.accepted');
    }

    return status === 'rejected'
        ? t('pos::pos.conflicts.status.rejected')
        : t('pos::pos.conflicts.status.pending');
};

const lineLabel = (line: PayloadLine): string =>
    line.description?.trim() || line.product_sku || '-';
</script>

<template>
    <Head :title="t('pos::pos.conflicts.title')" />

    <PageContainer width="5xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                :title="t('pos::pos.conflicts.title')"
                :description="t('pos::pos.conflicts.description')"
            />
            <div class="flex flex-wrap gap-4 text-sm">
                <Link
                    :href="devicesIndex.url()"
                    class="text-primary underline-offset-4 hover:underline"
                    data-test="pos-conflicts-devices-link"
                >
                    {{ t('pos::pos.devices.nav') }}
                </Link>
                <Link
                    :href="posIndex.url()"
                    class="text-primary underline-offset-4 hover:underline"
                >
                    {{ t('pos::pos.nav') }}
                </Link>
            </div>
        </div>

        <nav class="flex flex-wrap gap-2" data-test="pos-conflicts-filter">
            <Link
                v-for="value in statuses"
                :key="value"
                :href="conflictsIndex.url({ query: { status: value } })"
                class="rounded-md border px-3 py-1 text-sm"
                :class="
                    value === status
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'hover:bg-muted'
                "
                preserve-scroll
            >
                {{ statusLabel(value) }}
                <span v-if="value === 'pending'"> ({{ pending_count }})</span>
            </Link>
        </nav>

        <p
            v-if="conflicts.length === 0"
            class="text-sm text-muted-foreground"
            data-test="pos-conflicts-empty"
        >
            {{ t('pos::pos.conflicts.empty') }}
        </p>

        <ul v-else class="flex flex-col gap-4">
            <li
                v-for="conflict in conflicts"
                :key="conflict.id"
                class="flex flex-col gap-3 rounded-lg border p-4"
                :data-test="`pos-conflict-${conflict.id}`"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <Badge variant="secondary">
                            {{
                                conflict.kind === 'sale'
                                    ? t('pos::pos.conflicts.kind.sale')
                                    : t('pos::pos.conflicts.kind.return')
                            }}
                        </Badge>
                        <span class="font-medium">
                            {{ reasonLabel(conflict.reason) }}
                        </span>
                        <Badge
                            :variant="
                                conflict.status === 'rejected'
                                    ? 'destructive'
                                    : 'outline'
                            "
                        >
                            {{ statusLabel(conflict.status) }}
                        </Badge>
                    </div>
                    <span class="text-xs text-muted-foreground">
                        {{ formatDateTime(conflict.created_at) }}
                    </span>
                </div>

                <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    <div class="flex gap-2">
                        <dt class="text-muted-foreground">
                            {{ t('pos::pos.conflicts.fields.device') }}
                        </dt>
                        <dd>{{ conflict.device_name }}</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-muted-foreground">
                            {{ t('pos::pos.conflicts.fields.receipt') }}
                        </dt>
                        <dd class="font-mono">
                            {{ conflict.payload.receipt_number ?? '-' }}
                        </dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-muted-foreground">
                            {{ t('pos::pos.conflicts.fields.completed_at') }}
                        </dt>
                        <dd>
                            {{
                                conflict.payload.device_completed_at
                                    ? formatDateTime(
                                          conflict.payload.device_completed_at,
                                      )
                                    : '-'
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="conflict.payload.payment_method"
                        class="flex gap-2"
                    >
                        <dt class="text-muted-foreground">
                            {{ t('pos::pos.conflicts.fields.payment') }}
                        </dt>
                        <dd>
                            {{
                                conflict.payload.payment_method === 'cash'
                                    ? t('pos::pos.payment_methods.cash')
                                    : t('pos::pos.payment_methods.card')
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="conflict.detail"
                        class="flex gap-2 sm:col-span-2"
                    >
                        <dt class="text-muted-foreground">
                            {{ t('pos::pos.conflicts.fields.detail') }}
                        </dt>
                        <dd>{{ conflict.detail }}</dd>
                    </div>
                </dl>

                <ul
                    v-if="conflict.payload.lines?.length"
                    class="divide-y rounded-md border text-sm"
                >
                    <li
                        v-for="(line, index) in conflict.payload.lines"
                        :key="index"
                        class="flex flex-wrap justify-between gap-2 px-3 py-1.5"
                    >
                        <span>{{ lineLabel(line) }}</span>
                        <span class="text-muted-foreground">
                            {{ formatQuantity(line.quantity) }} ×
                            {{ line.unit_price }}
                            ({{
                                line.price_basis === 'gross'
                                    ? t('pos::pos.form.price_basis_gross')
                                    : t('pos::pos.form.price_basis_net')
                            }})
                        </span>
                    </li>
                </ul>

                <p
                    v-if="conflict.resolution_note"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('pos::pos.conflicts.fields.note') }}:
                    {{ conflict.resolution_note }}
                </p>

                <div v-if="conflict.status === 'pending'" class="grid gap-3">
                    <div class="grid gap-2">
                        <Label :for="`conflict-note-${conflict.id}`">
                            {{ t('pos::pos.conflicts.reject_note') }}
                        </Label>
                        <Input
                            :id="`conflict-note-${conflict.id}`"
                            v-model="notes[conflict.id]"
                            maxlength="255"
                            :data-test="`pos-conflict-note-${conflict.id}`"
                        />
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-if="conflict.acceptable"
                            type="button"
                            :data-test="`pos-conflict-accept-${conflict.id}`"
                            @click="accept(conflict)"
                        >
                            {{ t('pos::pos.conflicts.accept') }}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            :data-test="`pos-conflict-reject-${conflict.id}`"
                            @click="reject(conflict)"
                        >
                            {{ t('pos::pos.conflicts.reject') }}
                        </Button>
                        <span
                            v-if="!conflict.acceptable"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('pos::pos.conflicts.not_acceptable_hint') }}
                        </span>
                    </div>
                </div>

                <Link
                    v-else-if="conflict.sale_id"
                    :href="saleShow.url({ sale: conflict.sale_id })"
                    class="text-sm text-primary underline-offset-4 hover:underline"
                >
                    {{ t('pos::pos.conflicts.open_sale') }}
                </Link>
            </li>
        </ul>
    </PageContainer>
</template>
