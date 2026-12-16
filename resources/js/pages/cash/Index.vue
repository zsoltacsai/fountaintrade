<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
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
    canManageRegisters: boolean;
}>();

const { t } = useI18n();

const registerForm = useForm({
    location_id: props.locations[0]?.id ?? null,
    name: '',
});

const openAmounts = reactive<Record<number, string>>({});
const closeAmounts = reactive<Record<number, string>>({});
const closeNotes = reactive<Record<number, string>>({});
const closeErrors = reactive<Record<number, string>>({});

const movementForm = useForm({
    session_id: props.open_sessions[0]?.id ?? null,
    type: props.movement_types[0]?.value ?? 'in',
    amount: '',
    reference: '',
    note: '',
    operation_key: crypto.randomUUID(),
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
            note: closeNotes[session.id] ?? '',
        },
        {
            preserveScroll: true,
            onStart: () => delete closeErrors[session.id],
            onError: (errors) => {
                closeErrors[session.id] =
                    errors.note ?? errors.counted_cash ?? '';
            },
        },
    );
};

const recordMovement = (): void => {
    movementForm.post('/app/cash/movements', {
        preserveScroll: true,
        onSuccess: () => {
            movementForm.reset('amount', 'reference', 'note');
            movementForm.operation_key = crypto.randomUUID();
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
            v-if="canManageRegisters && locations.length === 0"
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
        >
            {{ t('cash-management::cash.no_locations') }}
        </p>

        <form
            v-if="canManageRegisters && locations.length > 0"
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
            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{
                                    t('cash-management::cash.columns.register')
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('cash-management::cash.columns.status') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'cash-management::cash.form.opening_float',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t('cash-management::cash.form.counted_cash')
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="register in registers"
                            :key="register.id"
                            class="align-top"
                        >
                            <TableCell>
                                <div class="font-medium">
                                    {{ register.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ register.currency }}
                                </div>
                            </TableCell>
                            <TableCell>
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
                            </TableCell>
                            <TableCell>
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
                            </TableCell>
                            <TableCell>
                                <div
                                    v-if="
                                        canManage &&
                                        register.current_session !== null
                                    "
                                    class="flex flex-col gap-2"
                                >
                                    <div class="flex gap-2">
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
                                    <Input
                                        v-model="
                                            closeNotes[
                                                register.current_session.id
                                            ]
                                        "
                                        maxlength="500"
                                        :placeholder="
                                            t(
                                                'cash-management::cash.form.close_note_placeholder',
                                            )
                                        "
                                    />
                                    <InputError
                                        :message="
                                            closeErrors[
                                                register.current_session.id
                                            ]
                                        "
                                    />
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="registers.length === 0">
                            <TableCell
                                colspan="4"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('cash-management::cash.empty_registers') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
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
                <InputError :message="movementForm.errors.operation_key" />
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
            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{
                                    t('cash-management::cash.columns.register')
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('cash-management::cash.columns.status') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.opening_float',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.expected_cash',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.counted_cash',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.difference',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="session in sessions" :key="session.id">
                            <TableCell>{{ session.register_name }}</TableCell>
                            <TableCell>{{ session.status_label }}</TableCell>
                            <TableCell>
                                {{ session.opening_float_formatted }}
                            </TableCell>
                            <TableCell>
                                {{ session.expected_cash_formatted }}
                            </TableCell>
                            <TableCell>
                                {{ session.counted_cash_formatted ?? '–' }}
                            </TableCell>
                            <TableCell>
                                {{ session.difference_formatted ?? '–' }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="sessions.length === 0">
                            <TableCell
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('cash-management::cash.empty_sessions') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-lg font-semibold">
                {{ t('cash-management::cash.movements') }}
            </h2>
            <div class="overflow-hidden rounded-xl border bg-card shadow-card">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="font-medium">
                                {{ t('cash-management::cash.columns.session') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('cash-management::cash.columns.type') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('cash-management::cash.columns.amount') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{ t('cash-management::cash.columns.note') }}
                            </TableHead>
                            <TableHead class="font-medium">
                                {{
                                    t(
                                        'cash-management::cash.columns.occurred_at',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="movement in movements"
                            :key="movement.id"
                        >
                            <TableCell>#{{ movement.session_id }}</TableCell>
                            <TableCell>{{ movement.type_label }}</TableCell>
                            <TableCell>
                                {{ movement.amount_formatted }}
                            </TableCell>
                            <TableCell class="text-xs text-muted-foreground">
                                {{ movement.note ?? movement.reference ?? '' }}
                            </TableCell>
                            <TableCell class="text-xs text-muted-foreground">
                                {{ movement.occurred_at }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="movements.length === 0">
                            <TableCell
                                colspan="5"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('cash-management::cash.empty_movements') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>
    </div>
</template>
