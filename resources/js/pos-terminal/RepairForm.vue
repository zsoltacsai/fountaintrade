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

    if (error.value === null) {
        code.value = '';
    }
}
</script>

<template>
    <form
        class="no-print flex flex-wrap items-center gap-2 bg-red-50 px-4 py-2 text-sm print:hidden"
        @submit.prevent="submit"
    >
        <label class="font-medium" for="repair-code">{{
            t('pos::terminal.repair.label')
        }}</label>
        <Input
            id="repair-code"
            :model-value="code"
            @update:model-value="code = normalizePairingCode(String($event))"
            autocomplete="off"
            autocapitalize="characters"
            class="w-44 text-center font-mono tracking-widest uppercase"
        />
        <Button
            type="submit"
            size="sm"
            :disabled="busy || code.trim().length < 8"
        >
            {{
                busy
                    ? t('pos::terminal.pair.working')
                    : t('pos::terminal.repair.submit')
            }}
        </Button>
        <p v-if="error" class="w-full text-destructive" role="alert">
            {{ t(`pos::terminal.pair.error.${error}`) }}
        </p>
    </form>
</template>
