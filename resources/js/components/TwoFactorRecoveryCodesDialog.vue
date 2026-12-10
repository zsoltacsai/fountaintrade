<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, Download } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';

const FLASH_KEY = 'twoFactorRecoveryCodes';

const { t } = useI18n();
const page = usePage();
const { copy, copied } = useClipboard();

const codes = ref<string[]>([]);
const isOpen = ref<boolean>(false);
const saved = ref<boolean>(false);

const show = (value: unknown): void => {
    if (!Array.isArray(value)) {
        return;
    }

    const list = value.filter(
        (code): code is string => typeof code === 'string',
    );

    if (list.length === 0) {
        return;
    }

    codes.value = list;
    saved.value = false;
    isOpen.value = true;
};

const close = (): void => {
    isOpen.value = false;
    codes.value = [];
    saved.value = false;
};

const download = (): void => {
    const blob = new Blob([codes.value.join('\n') + '\n'], {
        type: 'text/plain',
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = 'recovery-codes.txt';
    link.click();
    URL.revokeObjectURL(url);
};

let stopListening: (() => void) | undefined;

onMounted(() => {
    stopListening = router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash as
            | Record<string, unknown>
            | undefined;

        show(flash?.[FLASH_KEY]);
    });

    show((page.flash as Record<string, unknown> | undefined)?.[FLASH_KEY]);
});

onUnmounted(() => {
    stopListening?.();
    codes.value = [];
});
</script>

<template>
    <Dialog :open="isOpen">
        <DialogContent
            class="sm:max-w-md"
            :show-close-button="false"
            data-test="recovery-codes-dialog"
            @escape-key-down.prevent
            @pointer-down-outside.prevent
            @interact-outside.prevent
        >
            <DialogHeader>
                <DialogTitle>{{
                    t('two_factor.recovery.dialog_title')
                }}</DialogTitle>
                <DialogDescription>
                    {{ t('two_factor.recovery.dialog_description') }}
                </DialogDescription>
            </DialogHeader>

            <ul
                role="list"
                :aria-label="t('two_factor.recovery.list_label')"
                class="grid gap-1 rounded-lg bg-muted p-4 font-mono text-sm"
                data-test="recovery-codes-list"
            >
                <li v-for="code in codes" :key="code">{{ code }}</li>
            </ul>

            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="copy(codes.join('\n'))"
                >
                    <Check v-if="copied" class="size-4" />
                    <Copy v-else class="size-4" />
                    {{
                        copied
                            ? t('two_factor.recovery.copied')
                            : t('two_factor.recovery.copy')
                    }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="download"
                >
                    <Download class="size-4" />
                    {{ t('two_factor.recovery.download') }}
                </Button>
            </div>

            <div class="flex items-center gap-2">
                <Checkbox id="recovery-codes-saved" v-model="saved" />
                <Label for="recovery-codes-saved">{{
                    t('two_factor.recovery.saved')
                }}</Label>
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    :disabled="!saved"
                    data-test="recovery-codes-close"
                    @click="close"
                >
                    {{ t('two_factor.recovery.close') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
