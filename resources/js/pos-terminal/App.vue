<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { formatRemaining } from './clock';
import CountScreen from './CountScreen.vue';
import DocumentsPanel from './DocumentsPanel.vue';
import { locale, t } from './i18n';
import PairScreen from './PairScreen.vue';
import RepairForm from './RepairForm.vue';
import ReceiptView from './ReceiptView.vue';
import SaleScreen from './SaleScreen.vue';
import { useTerminal } from './terminal';
import { useDisplayPublisher } from './useDisplay';

const terminal = useTerminal();
const { state, lock } = terminal;
const display = useDisplayPublisher();
const view = ref<'sale' | 'count'>('sale');
const countEnabled = computed(() => state.settings?.mobile_count === true);

onMounted(() => {
    void terminal.start();
});

const pending = computed(
    () =>
        state.documents.filter((document) => document.status === 'pending')
            .length,
);
const conflicts = computed(
    () =>
        state.documents.filter((document) => document.status === 'conflict')
            .length,
);
const invalid = computed(
    () =>
        state.documents.filter((document) => document.status === 'invalid')
            .length,
);

const lockMessage = computed(() => {
    switch (lock.value.kind) {
        case 'never':
            return t('pos::terminal.lock.never');
        case 'expired':
            return t('pos::terminal.lock.expired', {
                hours: terminal.windowHours.value,
            });
        case 'clock_back':
            return t('pos::terminal.lock.clock_back');
        default:
            return null;
    }
});

const remaining = computed(() =>
    lock.value.kind === 'open' ? formatRemaining(lock.value.remainingMs) : null,
);

const networkLabel = computed(() =>
    state.network === 'online'
        ? t('pos::terminal.network.online')
        : state.network === 'offline'
          ? t('pos::terminal.network.offline')
          : t('pos::terminal.network.unknown'),
);
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <p
            v-if="state.storageError"
            class="m-6 rounded-md border border-destructive p-4 text-destructive"
        >
            {{ t('pos::terminal.storage_error') }}
        </p>

        <template v-else-if="state.ready">
            <PairScreen v-if="state.credentials === null" />

            <template v-else>
                <header
                    class="no-print flex flex-wrap items-center gap-3 border-b px-4 py-2 text-sm print:hidden"
                >
                    <strong>{{
                        state.settings?.location?.name ??
                        state.credentials.device.name
                    }}</strong>
                    <span class="text-muted-foreground"
                        >{{ state.credentials.device.name }} ·
                        {{ state.credentials.device.receipt_prefix }}</span
                    >
                    <span
                        class="rounded-full px-2 py-0.5"
                        :class="
                            state.network === 'offline'
                                ? 'bg-amber-100 text-amber-900'
                                : 'bg-emerald-100 text-emerald-900'
                        "
                    >
                        {{ networkLabel }}
                    </span>
                    <span v-if="remaining" class="text-muted-foreground">
                        {{
                            t('pos::terminal.lock.remaining', {
                                time: remaining,
                            })
                        }}
                    </span>
                    <span
                        v-if="pending > 0"
                        class="rounded-full bg-sky-100 px-2 py-0.5 text-sky-900"
                    >
                        {{
                            t('pos::terminal.queue.pending', { count: pending })
                        }}
                    </span>
                    <span
                        v-if="conflicts > 0"
                        class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-900"
                    >
                        {{
                            t('pos::terminal.queue.conflicts', {
                                count: conflicts,
                            })
                        }}
                    </span>
                    <span
                        v-if="invalid > 0"
                        class="rounded-full bg-red-100 px-2 py-0.5 text-red-900"
                    >
                        {{
                            t('pos::terminal.queue.invalid', { count: invalid })
                        }}
                    </span>
                    <span class="ml-auto flex flex-wrap items-center gap-2">
                        <template v-if="countEnabled">
                            <Button
                                size="sm"
                                :variant="
                                    view === 'sale' ? 'default' : 'outline'
                                "
                                data-test="view-sale"
                                @click="view = 'sale'"
                            >
                                {{ t('pos::terminal.count.tab_sale') }}
                            </Button>
                            <Button
                                size="sm"
                                :variant="
                                    view === 'count' ? 'default' : 'outline'
                                "
                                data-test="view-count"
                                @click="view = 'count'"
                            >
                                {{ t('pos::terminal.count.tab_count') }}
                            </Button>
                        </template>
                        <template v-if="display.available.value">
                            <Button
                                size="sm"
                                variant="outline"
                                data-test="display-open"
                                @click="display.openSecondScreen()"
                            >
                                {{ t('pos::terminal.display.open') }}
                            </Button>
                            <Button
                                v-if="!display.relayActive.value"
                                size="sm"
                                variant="outline"
                                data-test="display-pair"
                                :disabled="state.network === 'offline'"
                                @click="display.pairTablet()"
                            >
                                {{ t('pos::terminal.display.pair_tablet') }}
                            </Button>
                            <Button
                                v-else
                                size="sm"
                                variant="outline"
                                data-test="display-stop"
                                @click="display.stopTablet()"
                            >
                                {{ t('pos::terminal.display.stop_tablet') }}
                            </Button>
                        </template>
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="state.syncing"
                            @click="terminal.sync()"
                        >
                            {{
                                state.syncing
                                    ? t('pos::terminal.sync.running')
                                    : t('pos::terminal.sync.now')
                            }}
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="
                                terminal.changeLocale(
                                    locale === 'hu' ? 'en' : 'hu',
                                )
                            "
                        >
                            {{ locale === 'hu' ? 'EN' : 'HU' }}
                        </Button>
                    </span>
                </header>

                <p
                    v-if="display.tabletCode.value"
                    class="no-print bg-sky-50 px-4 py-2 text-sm text-sky-900 print:hidden"
                    data-test="display-code"
                >
                    {{
                        t('pos::terminal.display.tablet_code', {
                            code: display.tabletCode.value.code,
                            minutes: display.tabletCode.value.minutes,
                        })
                    }}
                </p>
                <p
                    v-else-if="display.tabletFailed.value"
                    class="no-print bg-red-100 px-4 py-2 text-sm text-red-900 print:hidden"
                    role="alert"
                >
                    {{ t('pos::terminal.display.tablet_failed') }}
                </p>
                <template v-if="state.failure === 'unauthorized'">
                    <p
                        class="no-print bg-red-100 px-4 py-2 text-sm text-red-900 print:hidden"
                        role="alert"
                    >
                        {{ t('pos::terminal.failure.unauthorized') }}
                    </p>
                    <RepairForm />
                </template>
                <p
                    v-else-if="state.failure === 'disabled'"
                    class="no-print bg-red-100 px-4 py-2 text-sm text-red-900 print:hidden"
                    role="alert"
                >
                    {{ t('pos::terminal.failure.disabled') }}
                </p>
                <p
                    v-else-if="state.failure === 'throttled'"
                    class="no-print bg-amber-100 px-4 py-2 text-sm text-amber-900 print:hidden"
                    role="status"
                >
                    {{ t('pos::terminal.failure.throttled') }}
                </p>
                <p
                    v-else-if="state.failure === 'server'"
                    class="no-print bg-amber-100 px-4 py-2 text-sm text-amber-900 print:hidden"
                    role="status"
                >
                    {{ t('pos::terminal.failure.server') }}
                </p>
                <p
                    v-if="lockMessage"
                    class="no-print bg-amber-100 px-4 py-2 text-sm text-amber-900 print:hidden"
                    role="alert"
                >
                    {{ lockMessage }}
                </p>
                <p
                    v-else-if="lock.kind === 'open' && lock.warning"
                    class="no-print bg-amber-50 px-4 py-2 text-sm text-amber-900 print:hidden"
                >
                    {{ t('pos::terminal.lock.warning') }}
                </p>

                <main
                    class="grid flex-1 gap-4 p-4 lg:grid-cols-[2fr_1fr] print:hidden"
                >
                    <CountScreen v-if="countEnabled && view === 'count'" />
                    <SaleScreen v-else />
                    <DocumentsPanel />
                </main>

                <ReceiptView
                    v-if="state.receipt"
                    :sale="state.receipt"
                    @close="state.receipt = null"
                />
            </template>
        </template>
    </div>
</template>
