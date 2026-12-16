<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { index as posIndex } from '@/routes/pos';
import { index as conflictsIndex } from '@/routes/pos/conflicts';
import {
    pairingCode as issuePairingCode,
    revoke as revokeDevice,
    store as storeDevice,
} from '@/routes/pos/devices';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type DeviceRow = {
    id: number;
    number: number;
    name: string;
    location_id: number;
    location_name: string | null;
    status: 'paired' | 'unpaired' | 'revoked';
    receipt_prefix: string;
    last_contact_at: string | null;
    last_receipt_serial: number;
    paired_at: string | null;
    revoked_at: string | null;
};

type LocationOption = {
    id: number;
    name: string;
    code: string;
};

type Pairing = {
    device_id: number;
    device_name: string;
    code: string;
    expires_in_minutes: number;
};

const props = defineProps<{
    devices: DeviceRow[];
    locations: LocationOption[];
    pairing: Pairing | null;
}>();

const { t, formatDateTime } = useI18n();

const form = useForm({
    name: '',
    location_id: props.locations[0]?.id ?? null,
});

const submit = (): void => {
    form.post(storeDevice.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset('name'),
    });
};

const newCode = (device: DeviceRow): void => {
    router.post(
        issuePairingCode.url({ device: device.id }),
        {},
        { preserveScroll: true },
    );
};

const revoke = (device: DeviceRow): void => {
    if (!window.confirm(t('pos::pos.devices.revoke_confirm'))) {
        return;
    }

    router.delete(revokeDevice.url({ device: device.id }), {
        preserveScroll: true,
    });
};

const statusLabel = (status: DeviceRow['status']): string => {
    if (status === 'paired') {
        return t('pos::pos.devices.status.paired');
    }

    if (status === 'revoked') {
        return t('pos::pos.devices.status.revoked');
    }

    return t('pos::pos.devices.status.unpaired');
};

const statusVariant = (
    status: DeviceRow['status'],
): 'default' | 'secondary' | 'destructive' => {
    if (status === 'paired') {
        return 'default';
    }

    return status === 'revoked' ? 'destructive' : 'secondary';
};
</script>

<template>
    <Head :title="t('pos::pos.devices.title')" />

    <PageContainer width="5xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                :title="t('pos::pos.devices.title')"
                :description="t('pos::pos.devices.description')"
            />
            <div class="flex flex-wrap gap-4 text-sm">
                <Link
                    :href="conflictsIndex.url()"
                    class="text-primary underline-offset-4 hover:underline"
                    data-test="pos-devices-conflicts-link"
                >
                    {{ t('pos::pos.conflicts.nav') }}
                </Link>
                <Link
                    :href="posIndex.url()"
                    class="text-primary underline-offset-4 hover:underline"
                >
                    {{ t('pos::pos.nav') }}
                </Link>
            </div>
        </div>

        <section
            v-if="pairing"
            class="flex flex-col gap-2 rounded-lg border border-primary/40 bg-primary/5 p-4"
            data-test="pos-devices-pairing"
        >
            <p class="text-sm font-medium">
                {{
                    t('pos::pos.devices.pairing_for', {
                        name: pairing.device_name,
                    })
                }}
            </p>
            <p
                class="font-mono text-3xl font-semibold tracking-widest"
                data-test="pos-devices-pairing-code"
            >
                {{ pairing.code }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{
                    t('pos::pos.devices.pairing_help', {
                        minutes: pairing.expires_in_minutes,
                    })
                }}
            </p>
        </section>

        <form
            class="grid gap-4 rounded-lg border p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            @submit.prevent="submit"
        >
            <div class="grid gap-2">
                <Label for="device-name">{{
                    t('pos::pos.devices.form.name')
                }}</Label>
                <Input
                    id="device-name"
                    v-model="form.name"
                    maxlength="120"
                    required
                    :placeholder="t('pos::pos.devices.form.name_placeholder')"
                    data-test="pos-devices-name"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="device-location">{{
                    t('pos::pos.devices.form.location')
                }}</Label>
                <NativeSelect
                    id="device-location"
                    v-model="form.location_id"
                    required
                    data-test="pos-devices-location"
                >
                    <option
                        v-for="location in locations"
                        :key="location.id"
                        :value="location.id"
                    >
                        {{ location.name }} ({{ location.code }})
                    </option>
                </NativeSelect>
                <InputError :message="form.errors.location_id" />
            </div>
            <Button
                type="submit"
                :disabled="form.processing || locations.length === 0"
                data-test="pos-devices-submit"
            >
                <Spinner v-if="form.processing" />
                {{ t('pos::pos.devices.form.submit') }}
            </Button>
        </form>

        <p v-if="locations.length === 0" class="text-sm text-muted-foreground">
            {{ t('pos::pos.no_locations') }}
        </p>

        <p
            v-if="devices.length === 0"
            class="text-sm text-muted-foreground"
            data-test="pos-devices-empty"
        >
            {{ t('pos::pos.devices.empty') }}
        </p>

        <PageSection as="div" flush v-else class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-3 py-2 font-medium">
                            {{ t('pos::pos.devices.table.device') }}
                        </th>
                        <th class="px-3 py-2 font-medium">
                            {{ t('pos::pos.devices.table.location') }}
                        </th>
                        <th class="px-3 py-2 font-medium">
                            {{ t('pos::pos.devices.table.status') }}
                        </th>
                        <th class="px-3 py-2 font-medium">
                            {{ t('pos::pos.devices.table.last_contact') }}
                        </th>
                        <th class="px-3 py-2 font-medium">
                            {{ t('pos::pos.devices.table.receipts') }}
                        </th>
                        <th class="px-3 py-2" />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="device in devices"
                        :key="device.id"
                        class="border-t"
                        :data-test="`pos-device-${device.id}`"
                    >
                        <td class="px-3 py-2">
                            <div class="font-medium">{{ device.name }}</div>
                            <div
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ device.receipt_prefix }}
                            </div>
                        </td>
                        <td class="px-3 py-2">
                            {{ device.location_name ?? '-' }}
                        </td>
                        <td class="px-3 py-2">
                            <Badge :variant="statusVariant(device.status)">
                                {{ statusLabel(device.status) }}
                            </Badge>
                        </td>
                        <td class="px-3 py-2">
                            {{
                                device.last_contact_at
                                    ? formatDateTime(device.last_contact_at)
                                    : t('pos::pos.devices.never')
                            }}
                        </td>
                        <td class="px-3 py-2">
                            {{ device.last_receipt_serial }}
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex flex-wrap justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    :data-test="`pos-device-code-${device.id}`"
                                    @click="newCode(device)"
                                >
                                    {{ t('pos::pos.devices.new_code') }}
                                </Button>
                                <Button
                                    v-if="device.status !== 'revoked'"
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    :data-test="`pos-device-revoke-${device.id}`"
                                    @click="revoke(device)"
                                >
                                    {{ t('pos::pos.devices.revoke') }}
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </PageSection>
    </PageContainer>
</template>
