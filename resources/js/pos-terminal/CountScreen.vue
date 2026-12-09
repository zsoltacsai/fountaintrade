<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from './i18n';
import {
    createDetector,
    createScanSession,
    scannerSupported,
    startCamera,
    startScanLoop,
} from './scanner';
import type { CameraFailure, DetectorLike } from './scanner';
import { useCounting } from './useCounting';

const counting = useCounting();
const { view } = counting;

const video = ref<HTMLVideoElement | null>(null);
const code = ref('');
const scanning = ref(false);
const starting = ref(false);
const cameraProblem = ref<CameraFailure | null>(null);
const session = createScanSession(
    () => startCamera(video.value as HTMLVideoElement),
    () =>
        startScanLoop({
            video: video.value as HTMLVideoElement,
            detector: createDetector() as DetectorLike,
            onCode: (value) => {
                counting.scan(value);
            },
        }),
);

const supported = scannerSupported();
const rows = computed(() =>
    Object.entries(view.items)
        .map(([productId, quantity]) => ({
            productId: Number(productId),
            quantity,
            name: counting.productName(Number(productId)),
        }))
        .sort((left, right) => left.name.localeCompare(right.name)),
);
const canSend = computed(
    () =>
        view.stockTakeId !== null &&
        rows.value.length > 0 &&
        view.status !== 'sending' &&
        view.status !== 'stale',
);

onMounted(() => {
    void counting.load();
});

onBeforeUnmount(() => {
    stop();
});

function submitCode(): void {
    counting.scan(code.value);
    code.value = '';
}

async function start(): Promise<void> {
    const element = video.value;
    const detector = createDetector();

    if (element === null || detector === null) {
        cameraProblem.value = 'unavailable';

        return;
    }

    cameraProblem.value = null;
    starting.value = true;

    const result = await session.start();

    sync();

    if (
        result === 'denied' ||
        result === 'unavailable' ||
        result === 'playback_failed'
    ) {
        cameraProblem.value = result;
    }
}

function stop(): void {
    session.stop();
    sync();
}

function sync(): void {
    starting.value = session.starting;
    scanning.value = session.active;
}
</script>

<template>
    <section class="flex flex-col gap-4" data-test="count-screen">
        <header>
            <h2 class="text-lg font-semibold">
                {{ t('pos::terminal.count.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('pos::terminal.count.hint') }}
            </p>
        </header>

        <p v-if="view.status === 'loading'" class="text-sm">
            {{ t('pos::terminal.count.loading') }}
        </p>
        <p
            v-else-if="view.status === 'none'"
            class="rounded-md border p-3 text-sm"
            role="status"
        >
            {{ t('pos::terminal.count.none_open') }}
        </p>
        <p
            v-else-if="view.status === 'offline'"
            class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
            role="status"
        >
            {{ t('pos::terminal.count.offline') }}
        </p>
        <p
            v-else-if="view.status === 'failed'"
            class="text-sm text-destructive"
            role="alert"
        >
            {{ t('pos::terminal.count.failed') }}
        </p>
        <p
            v-else-if="view.status === 'closed'"
            class="text-sm text-destructive"
            role="alert"
        >
            {{ t('pos::terminal.count.closed') }}
        </p>
        <p
            v-else-if="view.status === 'invalid'"
            class="text-sm text-destructive"
            role="alert"
        >
            {{ t('pos::terminal.count.invalid') }}
        </p>
        <div
            v-else-if="view.status === 'stale'"
            class="flex flex-col gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
            role="alert"
            data-test="count-stale"
        >
            <p>
                {{ t('pos::terminal.count.stale', { count: view.staleItems }) }}
            </p>
            <Button
                type="button"
                variant="outline"
                data-test="count-discard"
                @click="counting.discardStale()"
            >
                {{ t('pos::terminal.count.discard') }}
            </Button>
        </div>
        <p
            v-else-if="view.status === 'sent'"
            class="text-sm text-emerald-700"
            role="status"
        >
            {{ t('pos::terminal.count.sent') }}
        </p>
        <p
            v-else-if="view.status === 'partial'"
            class="text-sm text-amber-800"
            role="alert"
        >
            {{ t('pos::terminal.count.partial', { count: view.failedItems }) }}
        </p>
        <p v-if="view.note" class="text-sm text-muted-foreground">
            {{ view.note }}
        </p>

        <div class="flex flex-col gap-2">
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="supported && !scanning"
                    type="button"
                    variant="outline"
                    :disabled="starting"
                    data-test="count-scan-start"
                    @click="start"
                >
                    {{ t('pos::terminal.count.scan_start') }}
                </Button>
                <Button
                    v-if="scanning"
                    type="button"
                    variant="outline"
                    data-test="count-scan-stop"
                    @click="stop"
                >
                    {{ t('pos::terminal.count.scan_stop') }}
                </Button>
            </div>
            <p v-if="!supported" class="text-sm text-muted-foreground">
                {{ t('pos::terminal.count.scan_unsupported') }}
            </p>
            <p
                v-if="cameraProblem === 'denied'"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.count.camera_denied') }}
            </p>
            <p
                v-else-if="cameraProblem === 'playback_failed'"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.count.camera_playback_failed') }}
            </p>
            <p
                v-else-if="cameraProblem === 'unavailable'"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('pos::terminal.count.camera_unavailable') }}
            </p>
            <video
                v-show="scanning"
                ref="video"
                class="aspect-video w-full max-w-md rounded-md bg-black"
                playsinline
                muted
            />
        </div>

        <form class="flex gap-2" @submit.prevent="submitCode">
            <Input
                v-model="code"
                autocomplete="off"
                :placeholder="t('pos::terminal.count.code_placeholder')"
                :aria-label="t('pos::terminal.count.code_label')"
                data-test="count-code"
            />
            <Button type="submit" variant="outline">
                {{ t('pos::terminal.count.add') }}
            </Button>
        </form>
        <p
            v-if="view.unknownCode"
            class="text-sm text-destructive"
            role="alert"
        >
            {{
                t('pos::terminal.count.unknown_code', {
                    code: view.unknownCode,
                })
            }}
        </p>

        <p v-if="rows.length === 0" class="text-sm text-muted-foreground">
            {{ t('pos::terminal.count.empty') }}
        </p>
        <ul v-else class="flex flex-col divide-y rounded-lg border">
            <li
                v-for="row in rows"
                :key="row.productId"
                class="flex items-center gap-3 px-3 py-2"
                :data-test="`count-row-${row.productId}`"
            >
                <span class="flex-1">{{ row.name }}</span>
                <Input
                    :model-value="row.quantity"
                    inputmode="decimal"
                    class="w-24 text-right"
                    :aria-label="t('pos::terminal.count.quantity')"
                    @change="
                        counting.changeQuantity(
                            row.productId,
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                />
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    @click="counting.remove(row.productId)"
                >
                    {{ t('pos::terminal.count.remove') }}
                </Button>
            </li>
        </ul>

        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                :disabled="!canSend"
                data-test="count-send"
                @click="counting.send()"
            >
                {{
                    view.status === 'sending'
                        ? t('pos::terminal.count.sending')
                        : t('pos::terminal.count.send')
                }}
            </Button>
            <Button type="button" variant="outline" @click="counting.load()">
                {{ t('pos::terminal.count.reload') }}
            </Button>
        </div>
    </section>
</template>
