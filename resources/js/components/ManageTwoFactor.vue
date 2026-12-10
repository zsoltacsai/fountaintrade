<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorRecoveryCodesDialog from '@/components/TwoFactorRecoveryCodesDialog.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { disable, enable } from '@/routes/two-factor';
import { useI18n } from '@/composables/useI18n';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
    twoFactorRequired?: boolean;
    autoStartSetup?: boolean;
    recoveryCodesRemaining?: number;
};

const props = withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    twoFactorEnabled: false,
    twoFactorRequired: false,
    autoStartSetup: false,
    recoveryCodesRemaining: 0,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);
const { t } = useI18n();

onMounted(() => {
    if (
        !props.canManageTwoFactor ||
        props.twoFactorEnabled ||
        !props.autoStartSetup
    ) {
        return;
    }

    router.post(
        enable.url(),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                showSetupModal.value = true;
            },
        },
    );
});

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <div v-if="canManageTwoFactor" class="space-y-6">
        <Heading
            variant="small"
            :title="t('two_factor.title')"
            :description="t('two_factor.description')"
        />

        <div
            v-if="!twoFactorEnabled"
            class="flex flex-col items-start justify-start space-y-4"
        >
            <p
                v-if="twoFactorRequired || autoStartSetup"
                role="status"
                class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                data-test="two-factor-onboarding-notice"
            >
                {{
                    twoFactorRequired
                        ? t('two_factor.required_notice')
                        : t('two_factor.onboarding_notice')
                }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('two_factor.disabled_text') }}
            </p>

            <div>
                <Button v-if="hasSetupData" @click="showSetupModal = true">
                    <ShieldCheck />{{ t('two_factor.continue_setup') }}
                </Button>
                <Form
                    v-else
                    v-bind="enable.form()"
                    @success="showSetupModal = true"
                    #default="{ processing }"
                >
                    <Button type="submit" :disabled="processing">
                        {{ t('two_factor.enable') }}
                    </Button>
                </Form>
            </div>
        </div>

        <div v-else class="flex flex-col items-start justify-start space-y-4">
            <p class="text-sm text-muted-foreground">
                {{ t('two_factor.enabled_text') }}
            </p>

            <div class="relative inline">
                <Form v-bind="disable.form()" #default="{ processing }">
                    <Button
                        variant="destructive"
                        type="submit"
                        :disabled="processing"
                    >
                        {{ t('two_factor.disable') }}
                    </Button>
                </Form>
            </div>

            <TwoFactorRecoveryCodes :remaining="recoveryCodesRemaining" />
        </div>

        <TwoFactorRecoveryCodesDialog />

        <TwoFactorSetupModal
            v-model:isOpen="showSetupModal"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />
    </div>
</template>
