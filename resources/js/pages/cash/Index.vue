<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { reactive } from 'vue';

type LocationOption = {
    id: number;
    name: string;
    code: string;
};

type CurrentSession = {
    id: number;
    opened_at: string;
    opening_float_formatted: string;
    expected_cash_formatted: string;
};

type Register = {
    id: number;
    name: string;
    location_id: number;
    currency: string;
    active: boolean;
    current_session: CurrentSession | null;
};

type Session = {
    id: number;
    register_id: number;
    register_name: string;
    status: string;
    status_label: string;
    opening_float_formatted: string;
    expected_cash_formatted: string;
    counted_cash_formatted: string | null;
    difference_formatted: string | null;
    opened_at: string;
    closed_at: string | null;
};

type Movement = {
    id: number;
    session_id: number;
    type: string;
    type_label: string;
    amount_formatted: string;
    reference: string | null;
    note: string | null;
    occurred_at: string;
};

type MovementType = {
    value: string;
    label: string;
};

const props = defineProps<{
    currency: string;
    registers: Register[];
    sessions: Session[];
    movements: Movement[];
    locations: LocationOption[];
    open_sessions: { id: number; register_name: string }[];
    movement_types: MovementType[];
    canManage: boolean;
}>();

const { t } = useI18n();

const registerForm = useForm({
    location_id: props.locations[0]?.id ?? null,
    name: '',
});

const openAmounts = reactive<Record<number, string>>({});
const closeAmounts = reactive<Record<number, string>>({});

const movementForm = useForm({
    session_id: props.open_sessions[0]?.id ?? null,
    type: props.movement_types[0]?.value ?? 'in',
    amount: '',
    reference: '',
    note: '',
});

const createRegister = (): void => {
    registerForm.post('/app/cash/registers', {
        preserveScroll: true,
        onSuccess: () => registerForm.reset('name'),
    });
};

const openSession = (register: Register): void => {
    router.post(
        '/app/cash/open',
        {
            register_id: register.id,
            opening_float: openAmounts[register.id] ?? '0',
        },
        { preserveScroll: true },
    );
};

const closeSession = (session: CurrentSession): void => {
    router.post(
        '/app/cash/close',
        {
            session_id: session.id,
            counted_cash: closeAmounts[session.id] ?? '0',
        },
        { preserveScroll: true },
    );
};

const recordMovement = (): void => {
    movementForm.post('/app/cash/movements', {
        preserveScroll: true,
        onSuccess: () => {
            movementForm.reset('amount', 'reference', 'note');
        },
    });
};
</script>

<template>
    <Head :title="t('cash-management::cash.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6">
        <div class="flex flex-col gap-2">
            <Heading
                :title="t('cash-management::cash.title')"
                :description="t('cash-management::cash.description')"
            />
            <a
                href="/app/cash/help"
                class="w-fit text-sm text-primary underline-offset-4 hover:underline"
            >
                {{ t('cash-management::cash.help.nav') }}
            </a>
        </div>

        <p
            v-if="canManage && locations.length === 0"
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
        >
            {{ t('cash-management::cash.no_locations') }}
        </p>

        <form
            v-if="canManage && locations.length > 0"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-3"
            @submit.prevent="createRegister"
        >
            <div class="grid gap-2">
                <Label for="register-name">{{
                    t('cash-management::cash.form.register_name')
                }}</Label>
                <Input
                    id="register-name"
                    v-model="registerForm.name"
                    required
                    :placeholder="
                        t(
                            'cash-management::cash.form.register_name_placeholder',
                        )
                    "
                />
                <InputError :message="registerForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="register-location">{{
                    t('cash-management::cash.form.location')
                }}</Label>
                <select
                    id="register-location"
                    v-model="registerForm.location_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="location in locations"
                        :key="location.id"
                        :value="location.id"
                    >
                        {{ location.name }} ({{ location.code }})
                    </option>
                </select>
                <InputError :message="registerForm.errors.location_id" />
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="registerForm.processing">
                    <Spinner v-if="registerForm.processing" />
                    {{ t('cash-management::cash.form.create_register') }}
                </Button>
            </div>
        </form>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('cash-management::cash.registers') }}
            </h2>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">
                                {{
                                    t('cash-management::cash.columns.register')
                                }}
                            </th>
                            <th class="p-3 font-medium">
                                {{ t('cash-management::cash.columns.status') }}
                            </th>
                            <th class="p-3 font-medium">
                                {{
                                    t(
                                        'cash-management::cash.form.opening_float',
                                    )
                                }}
                            </th>
                            <th class="p-3 font-medium">
                                {{
                                    t('cash-management::cash.form.counted_cash')
                                }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="register in registers"
                            :key="register.id"
                            class="border-t border-border align-top"
                        >
                            <td class="p-3">
                                <div class="font-medium">
                                    {{ register.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ register.currency }}
                                </div>
                            </td>
                            <td class="p-3">
                                <div v-if="register.current_session">
                                    <span
                                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-900"
                                    >
                                        {{
                                            t(
                                                'cash-management::cash.status.open',
                                            )
                                        }}
                                    </span>
                                    <div class="mt-1 text-xs">
                                        {{
                                            register.current_session
                                                .expected_cash_formatted
                                        }}
                                    </div>
                                </div>
                                <span
                                    v-else
                                    class="rounded-full bg-muted px-2 py-0.5 text-xs"
                                >
                                    {{
                                        t('cash-management::cash.status.closed')
                                    }}
                                </span>
                            </td>
                            <td class="p-3">
                                <div
                                    v-if="
                                        canManage && !register.current_session
                                    "
                                    class="flex gap-2"
                                >
                                    <Input
                                        v-model="openAmounts[register.id]"
                                        class="w-28"
                                        inputmode="decimal"
                                        :placeholder="'0.00'"
                                    />
                                    <Button
                                        type="button"
                                        size="sm"
                                        @click="openSession(register)"
                                    >
                                        {{
                                            t('cash-management::cash.form.open')
                                        }}
                                    </Button>
                                </div>
                                <span
                                    v-else-if="register.current_session"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{
                                        register.current_session
                                            .opening_float_formatted
                                    }}
                                </span>
                            </td>
                            <td class="p-3">
                                <div
                                    v-if="
                                        canManage &&
                                        register.current_session !== null
                                    "
                                    class="flex gap-2"
                                >
                                    <Input
                                        v-model="
                                            closeAmounts[
                                                register.current_session.id
                                            ]
                                        "
                                        class="w-28"
                                        inputmode="decimal"
                                        placeholder="0.00"
                                    />
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        @click="
                                            closeSession(
                                                register.current_session,
                                            )
                                        "
                                    >
                                        {{
                                            t(
                                                'cash-management::cash.form.close',
                                            )
                                        }}
                                    </Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="registers.length === 0">
                            <td
                                colspan="4"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('cash-management::cash.empty_registers') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <form
            v-if="canManage && open_sessions.length > 0"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-5"
            @submit.prevent="recordMovement"
        >
            <div class="grid gap-2">
                <Label for="movement-session">{{
                    t('cash-management::cash.form.session')
                }}</Label>
                <select
                    id="movement-session"
                    v-model="movementForm.session_id"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="session in open_sessions"
                        :key="session.id"
                        :value="session.id"
                    >
                        {{ session.register_name }}
                    </option>
                </select>
                <InputError :message="movementForm.errors.session_id" />
            </div>

            <div class="grid gap-2">
                <Label for="movement-type">{{
                    t('cash-management::cash.form.type')
                }}</Label>
                <select
                    id="movement-type"
                    v-model="movementForm.type"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="type in movement_types"
                        :key="type.value"
                        :value="type.value"
                    >
                        {{ type.label }}
                    </option>
                </select>
                <InputError :message="movementForm.errors.type" />
            </div>

            <div class="grid gap-2">
                <Label for="movement-amount">{{
                    t('cash-management::cash.form.amount')
                }}</Label>
                <Input
                    id="movement-amount"
                    v-model="movementForm.amount"
                    inputmode="decimal"
                />
                <InputError :message="movementForm.errors.amount" />
            </div>

            <div v-if="movementForm.type === 'sale'" class="grid gap-2">
                <Label for="movement-reference">{{
                    t('cash-management::cash.form.reference')
                }}</Label>
                <Input
                    id="movement-reference"
                    v-model="movementForm.reference"
                    :placeholder="
                        t('cash-management::cash.form.reference_placeholder')
                    "
                />
                <InputError :message="movementForm.errors.reference" />
            </div>

            <div class="grid gap-2">
                <Label for="movement-note">{{
                    t('cash-management::cash.form.note')
                }}</Label>
                <Input
                    id="movement-note"
                    v-model="movementForm.note"
                    :placeholder="
                        t('cash-management::cash.form.note_placeholder')
                    "
                />
                <InputError :message="movementForm.errors.note" />
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="movementForm.processing">
                    <Spinner v-if="movementForm.processing" />
                    {{ t('cash-management::cash.form.add_movement') }}
                </Button>
            </div>
        </form>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('cash-management::cash.sessions') }}
            </h2>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">
                                {{
                                    t('cash-management::cash.columns.register')
                                }}
                            </th>
                            <th class="p-3 font-medium">
                                {{ t('cash-management::cash.columns.status') }}
                            </th>
                            <th class="p-3 font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.opening_float',
                                    )
                                }}
                            </th>
                            <th class="p-3 font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.expected_cash',
                                    )
                                }}
                            </th>
                            <th class="p-3 font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.counted_cash',
                                    )
                                }}
                            </th>
                            <th class="p-3 font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.difference',
                                    )
                                }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="session in sessions"
                            :key="session.id"
                            class="border-t border-border"
                        >
                            <td class="p-3">{{ session.register_name }}</td>
                            <td class="p-3">{{ session.status_label }}</td>
                            <td class="p-3">
                                {{ session.opening_float_formatted }}
                            </td>
                            <td class="p-3">
                                {{ session.expected_cash_formatted }}
                            </td>
                            <td class="p-3">
                                {{ session.counted_cash_formatted ?? '–' }}
                            </td>
                            <td class="p-3">
                                {{ session.difference_formatted ?? '–' }}
                            </td>
                        </tr>
                        <tr v-if="sessions.length === 0">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('cash-management::cash.empty_sessions') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('cash-management::cash.movements') }}
            </h2>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">
                                {{ t('cash-management::cash.columns.session') }}
                            </th>
                            <th class="p-3 font-medium">
                                {{ t('cash-management::cash.columns.type') }}
                            </th>
                            <th class="p-3 font-medium">
                                {{ t('cash-management::cash.columns.amount') }}
                            </th>
                            <th class="p-3 font-medium">
                                {{ t('cash-management::cash.columns.note') }}
                            </th>
                            <th class="p-3 font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.occurred_at',
                                    )
                                }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="movement in movements"
                            :key="movement.id"
                            class="border-t border-border"
                        >
                            <td class="p-3">#{{ movement.session_id }}</td>
                            <td class="p-3">{{ movement.type_label }}</td>
                            <td class="p-3">
                                {{ movement.amount_formatted }}
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">
                                {{ movement.note ?? movement.reference ?? '' }}
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">
                                {{ movement.occurred_at }}
                            </td>
                        </tr>
                        <tr v-if="movements.length === 0">
                            <td
                                colspan="5"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('cash-management::cash.empty_movements') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
