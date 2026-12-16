<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { IDLE_STATE, openDisplayChannel } from './display';
import type { DisplayState } from './display';
import { createDisplayApi } from './displayApi';
import { detectLocale, formatQuantity, setLocale, t } from './i18n';
import { normalizePairingCode } from './pairing';
import { encodeQr, qrPath } from './qr';

const TOKEN_KEY = 'pos-display-token';
const POLL_MS = 1000;

const api = createDisplayApi();
const channel = openDisplayChannel();
const shown = ref<DisplayState>({ ...IDLE_STATE });
const fed = ref(false);
const token = ref<string | null>(readToken());
const version = ref(0);
const code = ref('');
const busy = ref(false);
const pairError = ref<'invalid' | 'throttled' | 'disabled' | 'failed' | null>(
    null,
);
const reconnecting = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;
let stopListening: (() => void) | null = null;

function readToken(): string | null {
    try {
        return window.localStorage.getItem(TOKEN_KEY);
    } catch {
        return null;
    }
}

function writeToken(value: string | null): void {
    try {
        if (value === null) {
            window.localStorage.removeItem(TOKEN_KEY);
        } else {
            window.localStorage.setItem(TOKEN_KEY, value);
        }
    } catch {
        return;
    }
}

function apply(next: DisplayState): void {
    shown.value = next;
    fed.value = true;
}

async function poll(): Promise<void> {
    const current = token.value;

    if (current === null) {
        return;
    }

    const result = await api.poll(current, version.value);

    if (result.kind === 'state') {
        version.value = result.version;
        apply(result.state);
        reconnecting.value = false;
    } else if (result.kind === 'unchanged') {
        reconnecting.value = false;
    } else if (result.kind === 'unauthorized' || result.kind === 'disabled') {
        token.value = null;
        writeToken(null);
        fed.value = false;
        version.value = 0;

        return;
    } else {
        reconnecting.value = true;
    }

    timer = setTimeout(() => void poll(), POLL_MS);
}

function startPolling(): void {
    if (timer !== null) {
        clearTimeout(timer);
    }

    void poll();
}

async function submit(): Promise<void> {
    busy.value = true;
    pairError.value = null;

    const result = await api.pair(code.value);

    busy.value = false;

    if (result.kind === 'paired') {
        token.value = result.token;
        writeToken(result.token);
        version.value = 0;
        startPolling();

        return;
    }

    pairError.value = result.kind;
}

onMounted(async () => {
    await setLocale(detectLocale(navigator.language));
    stopListening = channel.listen(apply);
    channel.hello();

    if (token.value !== null) {
        startPolling();
    }
});

onBeforeUnmount(() => {
    stopListening?.();
    channel.close();

    if (timer !== null) {
        clearTimeout(timer);
    }
});

watch(
    () => shown.value.locale,
    (next) => {
        if (fed.value) {
            void setLocale(next);
        }
    },
);

const qr = computed(() => {
    const url = shown.value.receipt_url;

    if (url === null) {
        return null;
    }

    try {
        const matrix = encodeQr(url);

        return { size: matrix.length, path: qrPath(matrix) };
    } catch {
        return null;
    }
});
</script>

<template>
    <main
        class="flex min-h-svh flex-col gap-6 bg-background p-6 text-foreground sm:p-10"
        data-test="customer-display"
    >
        <template v-if="shown.status === 'idle'">
            <div class="flex flex-1 flex-col items-center justify-center gap-3">
                <h1 class="text-4xl font-semibold sm:text-6xl">
                    {{ t('pos::terminal.display.welcome') }}
                </h1>
                <p class="text-xl text-muted-foreground">
                    {{ t('pos::terminal.display.idle') }}
                </p>
            </div>
        </template>

        <template v-else>
            <ul class="flex flex-col divide-y rounded-lg border text-xl">
                <li
                    v-for="(line, index) in shown.lines"
                    :key="index"
                    class="flex items-baseline justify-between gap-4 px-4 py-3"
                >
                    <span>
                        {{ line.name }}
                        <span class="text-muted-foreground"
                            >× {{ formatQuantity(line.quantity) }}</span
                        >
                    </span>
                    <span class="font-medium tabular-nums">{{
                        line.total
                    }}</span>
                </li>
            </ul>

            <dl class="ml-auto flex w-full max-w-md flex-col gap-1 text-xl">
                <div
                    v-if="shown.totals.rounding"
                    class="flex justify-between text-muted-foreground"
                >
                    <dt>{{ t('pos::terminal.display.rounding') }}</dt>
                    <dd class="tabular-nums">{{ shown.totals.rounding }}</dd>
                </div>
                <div
                    class="flex justify-between text-4xl font-semibold sm:text-5xl"
                >
                    <dt>{{ t('pos::terminal.display.total') }}</dt>
                    <dd class="tabular-nums">{{ shown.totals.payable }}</dd>
                </div>
                <div
                    v-if="shown.totals.received"
                    class="flex justify-between text-muted-foreground"
                >
                    <dt>{{ t('pos::terminal.display.received') }}</dt>
                    <dd class="tabular-nums">{{ shown.totals.received }}</dd>
                </div>
                <div v-if="shown.totals.change" class="flex justify-between">
                    <dt>{{ t('pos::terminal.display.change') }}</dt>
                    <dd class="font-semibold tabular-nums">
                        {{ shown.totals.change }}
                    </dd>
                </div>
            </dl>

            <section
                v-if="shown.status === 'paid'"
                class="flex flex-col items-center gap-3 text-center"
            >
                <h2 class="text-3xl font-semibold">
                    {{ t('pos::terminal.display.thanks') }}
                </h2>
                <template v-if="qr">
                    <svg
                        :viewBox="`0 0 ${qr.size} ${qr.size}`"
                        class="size-44 bg-white p-2"
                        shape-rendering="crispEdges"
                        role="img"
                        :aria-label="t('pos::terminal.display.receipt_qr')"
                    >
                        <path :d="qr.path" fill="#000" />
                    </svg>
                    <p class="text-sm text-muted-foreground">
                        {{ t('pos::terminal.display.receipt_qr') }}
                    </p>
                </template>
            </section>
        </template>

        <form
            v-if="!fed && token === null"
            class="mx-auto flex w-full max-w-sm flex-col gap-3 rounded-lg border p-4"
            @submit.prevent="submit"
        >
            <h2 class="font-medium">
                {{ t('pos::terminal.display.pair.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('pos::terminal.display.pair.hint') }}
            </p>
            <Input
                :model-value="code"
                autocomplete="off"
                autocapitalize="characters"
                @update:model-value="
                    code = normalizePairingCode(String($event))
                "
                class="text-center font-mono text-xl tracking-widest uppercase"
                :aria-label="t('pos::terminal.display.pair.code')"
            />
            <Button type="submit" :disabled="busy || code.trim().length < 8">
                {{ t('pos::terminal.display.pair.submit') }}
            </Button>
            <p
                v-if="pairError === 'invalid'"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.display.pair.error.invalid') }}
            </p>
            <p
                v-else-if="pairError === 'throttled'"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.display.pair.error.throttled') }}
            </p>
            <p
                v-else-if="pairError === 'disabled'"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.display.pair.error.disabled') }}
            </p>
            <p
                v-else-if="pairError === 'failed'"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.display.pair.error.failed') }}
            </p>
        </form>

        <p
            v-if="reconnecting"
            class="text-center text-sm text-muted-foreground"
            role="status"
        >
            {{ t('pos::terminal.display.reconnecting') }}
        </p>
    </main>
</template>
