<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageSection from '@/components/PageSection.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';

type ProductionState = {
    platform_enabled: boolean;
    approved: boolean;
    approved_at: string | null;
    legal_name: string;
    tax_number: string | null;
    open_work: number;
    credentials_configured: boolean;
    credentials_verified_at: string | null;
};

defineProps<{ production: ProductionState }>();

const { t } = useI18n();
const base = '/app/receipt-data/production';
const formatTime = (value: string): string => new Date(value).toLocaleString();

const approvalForm = useForm({ confirmation: '', current_password: '' });
const approvalRevoke = useForm({ current_password: '' });
const credentialsForm = useForm({
    login: '',
    password: '',
    tax_number: '',
    signing_key: '',
    exchange_key: '',
    current_password: '',
});
const credentialsRevoke = useForm({ current_password: '' });

const approve = (): void => {
    approvalForm.post(`${base}/approval`, {
        preserveScroll: true,
        onFinish: () => approvalForm.reset(),
    });
};

const revokeApproval = (): void => {
    approvalRevoke.post(`${base}/approval/revoke`, {
        preserveScroll: true,
        onFinish: () => approvalRevoke.reset(),
    });
};

const saveCredentials = (): void => {
    credentialsForm.post(`${base}/credentials`, {
        preserveScroll: true,
        onFinish: () => credentialsForm.reset(),
    });
};

const revokeCredentials = (): void => {
    credentialsRevoke.post(`${base}/credentials/revoke`, {
        preserveScroll: true,
        onFinish: () => credentialsRevoke.reset(),
    });
};
</script>

<template>
    <PageSection class="grid gap-4" data-test="receipt-production">
        <h3 class="font-medium">
            {{ t('receipt-data::production.page.title') }}
        </h3>
        <p class="text-sm text-muted-foreground">
            {{ t('receipt-data::production.page.description') }}
        </p>
        <p v-if="!production.platform_enabled" class="text-sm">
            {{ t('receipt-data::production.page.platform_disabled') }}
        </p>

        <div class="grid gap-3" data-test="receipt-production-approval">
            <h4 class="text-sm font-medium">
                {{ t('receipt-data::production.approval.title') }}
            </h4>
            <template v-if="production.approved">
                <p v-if="production.approved_at" class="text-sm">
                    {{
                        t('receipt-data::production.approval.approved_at', {
                            time: formatTime(production.approved_at),
                        })
                    }}
                </p>
                <p v-if="production.open_work > 0" class="text-sm">
                    {{
                        t('receipt-data::production.approval.open_work', {
                            count: production.open_work,
                        })
                    }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'receipt-data::production.approval.revoke_description',
                        )
                    }}
                </p>
                <div class="grid gap-2">
                    <Label for="receipt-approval-revoke-password">{{
                        t(
                            'receipt-data::production.credentials.current_password',
                        )
                    }}</Label>
                    <Input
                        id="receipt-approval-revoke-password"
                        v-model="approvalRevoke.current_password"
                        type="password"
                        autocomplete="current-password"
                    />
                    <InputError
                        :message="approvalRevoke.errors.current_password"
                    />
                    <InputError
                        :message="
                            (approvalRevoke.errors as Record<string, string>)
                                .production
                        "
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="approvalRevoke.processing"
                    @click="revokeApproval"
                >
                    {{ t('receipt-data::production.approval.revoke') }}
                </Button>
            </template>
            <form
                v-else-if="production.platform_enabled"
                class="grid gap-3"
                @submit.prevent="approve"
            >
                <p class="text-sm">
                    {{ t('receipt-data::production.approval.not_approved') }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'receipt-data::production.approval.confirmation_hint',
                            {
                                name: production.legal_name,
                                tax: production.tax_number ?? '-',
                            },
                        )
                    }}
                </p>
                <div class="grid gap-2">
                    <Label for="receipt-approval-confirmation">{{
                        t('receipt-data::production.approval.confirmation')
                    }}</Label>
                    <Input
                        id="receipt-approval-confirmation"
                        v-model="approvalForm.confirmation"
                        autocomplete="off"
                    />
                    <InputError :message="approvalForm.errors.confirmation" />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-approval-password">{{
                        t(
                            'receipt-data::production.credentials.current_password',
                        )
                    }}</Label>
                    <Input
                        id="receipt-approval-password"
                        v-model="approvalForm.current_password"
                        type="password"
                        autocomplete="current-password"
                    />
                    <InputError
                        :message="approvalForm.errors.current_password"
                    />
                    <InputError
                        :message="
                            (approvalForm.errors as Record<string, string>)
                                .production
                        "
                    />
                </div>
                <Button type="submit" :disabled="approvalForm.processing">
                    {{ t('receipt-data::production.approval.submit') }}
                </Button>
            </form>
        </div>

        <div class="grid gap-3" data-test="receipt-production-credentials">
            <h4 class="text-sm font-medium">
                {{ t('receipt-data::production.credentials.title') }}
            </h4>
            <p class="text-sm">
                {{
                    t(
                        production.credentials_configured
                            ? 'receipt-data::production.credentials.configured'
                            : 'receipt-data::production.credentials.not_configured',
                    )
                }}
            </p>
            <p v-if="production.credentials_verified_at" class="text-sm">
                {{
                    t('receipt-data::production.credentials.verified_at', {
                        time: formatTime(production.credentials_verified_at),
                    })
                }}
            </p>

            <template v-if="production.credentials_configured">
                <div class="grid gap-2">
                    <Label for="receipt-credentials-revoke-password">{{
                        t(
                            'receipt-data::production.credentials.current_password',
                        )
                    }}</Label>
                    <Input
                        id="receipt-credentials-revoke-password"
                        v-model="credentialsRevoke.current_password"
                        type="password"
                        autocomplete="current-password"
                    />
                    <InputError
                        :message="credentialsRevoke.errors.current_password"
                    />
                    <InputError
                        :message="
                            (credentialsRevoke.errors as Record<string, string>)
                                .production
                        "
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="credentialsRevoke.processing"
                    @click="revokeCredentials"
                >
                    {{ t('receipt-data::production.credentials.revoke') }}
                </Button>
            </template>

            <p
                v-if="!production.approved"
                class="text-sm text-muted-foreground"
            >
                {{ t('receipt-data::production.credentials.needs_approval') }}
            </p>
            <form v-else class="grid gap-4" @submit.prevent="saveCredentials">
                <div class="grid gap-2">
                    <Label for="receipt-credentials-login">{{
                        t('receipt-data::production.credentials.login')
                    }}</Label>
                    <Input
                        id="receipt-credentials-login"
                        v-model="credentialsForm.login"
                        autocomplete="off"
                    />
                    <InputError :message="credentialsForm.errors.login" />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-credentials-tax-number">{{
                        t('receipt-data::production.credentials.tax_number')
                    }}</Label>
                    <Input
                        id="receipt-credentials-tax-number"
                        v-model="credentialsForm.tax_number"
                        inputmode="numeric"
                        autocomplete="off"
                    />
                    <InputError :message="credentialsForm.errors.tax_number" />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-credentials-password">{{
                        t('receipt-data::production.credentials.password')
                    }}</Label>
                    <Input
                        id="receipt-credentials-password"
                        v-model="credentialsForm.password"
                        type="password"
                        autocomplete="new-password"
                    />
                    <InputError :message="credentialsForm.errors.password" />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-credentials-signing-key">{{
                        t('receipt-data::production.credentials.signing_key')
                    }}</Label>
                    <Input
                        id="receipt-credentials-signing-key"
                        v-model="credentialsForm.signing_key"
                        type="password"
                        autocomplete="new-password"
                    />
                    <InputError :message="credentialsForm.errors.signing_key" />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-credentials-exchange-key">{{
                        t('receipt-data::production.credentials.exchange_key')
                    }}</Label>
                    <Input
                        id="receipt-credentials-exchange-key"
                        v-model="credentialsForm.exchange_key"
                        type="password"
                        autocomplete="new-password"
                    />
                    <InputError
                        :message="credentialsForm.errors.exchange_key"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="receipt-credentials-current-password">{{
                        t(
                            'receipt-data::production.credentials.current_password',
                        )
                    }}</Label>
                    <Input
                        id="receipt-credentials-current-password"
                        v-model="credentialsForm.current_password"
                        type="password"
                        autocomplete="current-password"
                    />
                    <InputError
                        :message="credentialsForm.errors.current_password"
                    />
                    <InputError
                        :message="
                            (credentialsForm.errors as Record<string, string>)
                                .production
                        "
                    />
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ t('receipt-data::production.page.secret_handling') }}
                </p>
                <Button type="submit" :disabled="credentialsForm.processing">
                    {{ t('receipt-data::production.credentials.submit') }}
                </Button>
            </form>
        </div>
    </PageSection>
</template>
