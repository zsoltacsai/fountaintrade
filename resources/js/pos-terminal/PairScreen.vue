<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from './i18n';
import { normalizePairingCode } from './pairing';
import { useTerminal } from './terminal';
import type { PairError } from './terminal';

const terminal = useTerminal();
const code = ref('');
const busy = ref(false);
const error = ref<PairError | null>(null);

async function submit(): Promise<void> {
    busy.value = true;
    error.value = await terminal.pair(code.value);
    busy.value = false;
}
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center gap-6 p-6"
    >
        <div>
            <h1 class="text-2xl font-semibold">
                {{ t('pos::terminal.pair.title') }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                {{ t('pos::terminal.pair.hint') }}
            </p>
        </div>

        <form class="flex flex-col gap-3" @submit.prevent="submit">
            <label class="text-sm font-medium" for="pairing-code">{{
                t('pos::terminal.pair.code')
            }}</label>
            <Input
                id="pairing-code"
                :model-value="code"
                @update:model-value="
                    code = normalizePairingCode(String($event))
                "
                autocomplete="off"
                autocapitalize="characters"
                class="text-center font-mono text-xl tracking-widest uppercase"
            />
            <Button type="submit" :disabled="busy || code.trim().length < 8">
                {{
                    busy
                        ? t('pos::terminal.pair.working')
                        : t('pos::terminal.pair.submit')
                }}
            </Button>
            <p v-if="error" class="text-sm text-destructive" role="alert">
                {{ t(`pos::terminal.pair.error.${error}`) }}
            </p>
        </form>
    </div>
</template>
