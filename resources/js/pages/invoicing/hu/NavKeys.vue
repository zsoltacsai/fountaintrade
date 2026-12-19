<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ActionLink from '@/components/ActionLink.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';

type EnvironmentState = {
    available: boolean;
    configured: boolean;
    changed_at: string | null;
    verified_at: string | null;
    pending: boolean;
    last_attempt_code: string | null;
    last_attempt_at: string | null;
};

type ProductionApproval = {
    platform_enabled: boolean;
    approved: boolean;
    approved_at: string | null;
    legal_name: string;
    tax_number: string | null;
    open_work: number;
};

const props = defineProps<{
    environments: Record<'test' | 'production', EnvironmentState>;
    production_approval: ProductionApproval;
}>();

const { t } = useI18n();
const { isActive } = useFeatures();
const incomingEnabled = isActive('invoicing-hu.incoming-invoices');
const environment = ref<'test' | 'production'>('test');
const state = computed(() => props.environments[environment.value]);
const form = useForm({
    login: '',
    password: '',
    tax_number: '',
    signing_key: '',
    exchange_key: '',
    current_password: '',
});
const confirmation = useForm({ current_password: '' });
const approvalForm = useForm({ confirmation: '', current_password: '' });
const approvalRevoke = useForm({ current_password: '' });
const approvalBase = '/app/invoicing/hu/nav-keys/production-approval';
const formatTime = (value: string): string => new Date(value).toLocaleString();
const base = (): string => `/app/invoicing/hu/nav-keys/${environment.value}`;

const approveProduction = (): void => {
    approvalForm.post(approvalBase, {
        preserveScroll: true,
        onFinish: () => approvalForm.reset(),
    });
};

const revokeApproval = (): void => {
    approvalRevoke.post(`${approvalBase}/revoke`, {
        preserveScroll: true,
        onFinish: () => approvalRevoke.reset(),
    });
};

const submit = (): void => {
    form.post(base(), {
        preserveScroll: true,
        onFinish: () => form.reset(),
    });
};

const verifyPending = (): void => {
    confirmation.post(`${base()}/verify`, {
        preserveScroll: true,
        onFinish: () => confirmation.reset(),
    });
};

const revoke = (): void => {
    confirmation.post(`${base()}/revoke`, {
        preserveScroll: true,
        onFinish: () => confirmation.reset(),
    });
};

const discardPending = (): void => {
    confirmation.post(`${base()}/discard`, {
        preserveScroll: true,
        onFinish: () => confirmation.reset(),
    });
};
</script>

<template>
    <Head :title="t('invoicing-hu::nav-keys.page.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('invoicing-hu::nav-keys.page.title')"
            :description="t('invoicing-hu::nav-keys.page.description')"
        />

        <PageSection
            v-if="incomingEnabled"
            class="grid gap-2 text-sm"
            data-test="nav-keys-incoming-note"
        >
            <p>{{ t('invoicing-hu::incoming.nav_keys_note') }}</p>
            <div>
                <ActionLink href="/app/invoicing/hu/incoming-invoices">
                    {{ t('invoicing-hu::incoming.page.title') }}
                </ActionLink>
            </div>
        </PageSection>

        <PageSection class="grid gap-3">
            <Label>{{ t('invoicing-hu::nav-keys.page.environment') }}</Label>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="environment" type="radio" value="test" />
                {{ t('invoicing-hu::nav-keys.page.environment_test') }}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="environment"
                    type="radio"
                    value="production"
                    :disabled="!props.environments.production.available"
                />
                {{ t('invoicing-hu::nav-keys.page.environment_production') }}
            </label>
            <p
                v-if="!props.environments.production.available"
                class="text-sm text-muted-foreground"
            >
                {{ t('invoicing-hu::nav-keys.page.environment_unavailable') }}
            </p>
            <p class="text-sm">
                {{
                    t(
                        state.configured
                            ? 'invoicing-hu::nav-keys.page.configured'
                            : 'invoicing-hu::nav-keys.page.not_configured',
                    )
                }}
            </p>
            <p v-if="state.verified_at" class="text-sm">
                {{
                    t('invoicing-hu::nav-keys.page.verified_at', {
                        time: formatTime(state.verified_at),
                    })
                }}
            </p>
            <p v-else-if="state.configured" class="text-sm">
                {{ t('invoicing-hu::nav-keys.page.never_verified') }}
            </p>
        </PageSection>

        <PageSection class="grid gap-3" data-test="nav-production-approval">
            <h2 class="text-base font-medium">
                {{ t('invoicing-hu::nav-keys.approval.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('invoicing-hu::nav-keys.approval.description') }}
            </p>
            <p
                v-if="!props.production_approval.platform_enabled"
                class="text-sm"
            >
                {{ t('invoicing-hu::nav-keys.approval.platform_disabled') }}
            </p>
            <template v-if="props.production_approval.approved">
                <p v-if="props.production_approval.approved_at" class="text-sm">
                    {{
                        t('invoicing-hu::nav-keys.approval.approved_at', {
                            time: formatTime(
                                props.production_approval.approved_at,
                            ),
                        })
                    }}
                </p>
                <p
                    v-if="props.production_approval.open_work > 0"
                    class="text-sm"
                >
                    {{
                        t('invoicing-hu::nav-keys.approval.open_work', {
                            count: props.production_approval.open_work,
                        })
                    }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        t('invoicing-hu::nav-keys.approval.revoke_description')
                    }}
                </p>
                <div class="grid gap-2">
                    <Label for="nav-approval-revoke-password">{{
                        t('invoicing-hu::nav-keys.page.current_password')
                    }}</Label>
                    <Input
                        id="nav-approval-revoke-password"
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
                                .login
                        "
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="approvalRevoke.processing"
                    @click="revokeApproval"
                >
                    {{ t('invoicing-hu::nav-keys.approval.revoke') }}
                </Button>
            </template>
            <form
                v-else-if="props.production_approval.platform_enabled"
                class="grid gap-3"
                @submit.prevent="approveProduction"
            >
                <p class="text-sm">
                    {{ t('invoicing-hu::nav-keys.approval.not_approved') }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        t('invoicing-hu::nav-keys.approval.confirmation_hint', {
                            name: props.production_approval.legal_name,
                            tax: props.production_approval.tax_number ?? '-',
                        })
                    }}
                </p>
                <div class="grid gap-2">
                    <Label for="nav-approval-confirmation">{{
                        t('invoicing-hu::nav-keys.approval.confirmation')
                    }}</Label>
                    <Input
                        id="nav-approval-confirmation"
                        v-model="approvalForm.confirmation"
                        autocomplete="off"
                    />
                    <InputError :message="approvalForm.errors.confirmation" />
                </div>
                <div class="grid gap-2">
                    <Label for="nav-approval-password">{{
                        t('invoicing-hu::nav-keys.page.current_password')
                    }}</Label>
                    <Input
                        id="nav-approval-password"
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
                                .login
                        "
                    />
                </div>
                <Button type="submit" :disabled="approvalForm.processing">
                    {{ t('invoicing-hu::nav-keys.approval.submit') }}
                </Button>
            </form>
        </PageSection>

        <PageSection v-if="state.configured" class="grid gap-3">
            <p class="text-sm text-muted-foreground">
                {{ t('invoicing-hu::nav-keys.page.revoke_description') }}
            </p>
            <div class="grid gap-2">
                <Label for="nav-keys-revoke-password">{{
                    t('invoicing-hu::nav-keys.page.current_password')
                }}</Label>
                <Input
                    id="nav-keys-revoke-password"
                    v-model="confirmation.current_password"
                    type="password"
                    autocomplete="current-password"
                />
                <InputError :message="confirmation.errors.current_password" />
            </div>
            <Button
                type="button"
                variant="outline"
                :disabled="confirmation.processing"
                @click="revoke"
            >
                {{ t('invoicing-hu::nav-keys.page.revoke') }}
            </Button>
        </PageSection>

        <PageSection v-if="state.pending" class="grid gap-3">
            <p class="text-sm">
                {{ t('invoicing-hu::nav-keys.page.pending') }}
            </p>
            <p v-if="state.last_attempt_code" class="text-sm">
                {{
                    t('invoicing-hu::nav-keys.page.last_attempt', {
                        code: state.last_attempt_code,
                    })
                }}
            </p>
            <div class="grid gap-2">
                <Label for="nav-keys-confirm">{{
                    t('invoicing-hu::nav-keys.page.current_password')
                }}</Label>
                <Input
                    id="nav-keys-confirm"
                    v-model="confirmation.current_password"
                    type="password"
                    autocomplete="current-password"
                />
                <InputError :message="confirmation.errors.current_password" />
            </div>
            <div class="flex gap-2">
                <Button
                    type="button"
                    :disabled="confirmation.processing"
                    @click="verifyPending"
                >
                    {{ t('invoicing-hu::nav-keys.page.verify_pending') }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="confirmation.processing"
                    @click="discardPending"
                >
                    {{ t('invoicing-hu::nav-keys.page.discard_pending') }}
                </Button>
            </div>
        </PageSection>

        <PageSection as="form" class="grid gap-5" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="nav-keys-login">{{
                    t('invoicing-hu::nav-keys.page.login')
                }}</Label>
                <Input
                    id="nav-keys-login"
                    v-model="form.login"
                    autocomplete="off"
                />
                <InputError :message="form.errors.login" />
            </div>
            <div class="grid gap-2">
                <Label for="nav-keys-tax-number">{{
                    t('invoicing-hu::nav-keys.page.tax_number')
                }}</Label>
                <Input
                    id="nav-keys-tax-number"
                    v-model="form.tax_number"
                    inputmode="numeric"
                    autocomplete="off"
                />
                <InputError :message="form.errors.tax_number" />
            </div>
            <div class="grid gap-2">
                <Label for="nav-keys-password">{{
                    t('invoicing-hu::nav-keys.page.password')
                }}</Label>
                <Input
                    id="nav-keys-password"
                    v-model="form.password"
                    type="password"
                    autocomplete="new-password"
                />
                <InputError :message="form.errors.password" />
            </div>
            <div class="grid gap-2">
                <Label for="nav-keys-signing-key">{{
                    t('invoicing-hu::nav-keys.page.signing_key')
                }}</Label>
                <Input
                    id="nav-keys-signing-key"
                    v-model="form.signing_key"
                    type="password"
                    autocomplete="new-password"
                />
                <InputError :message="form.errors.signing_key" />
            </div>
            <div class="grid gap-2">
                <Label for="nav-keys-exchange-key">{{
                    t('invoicing-hu::nav-keys.page.exchange_key')
                }}</Label>
                <Input
                    id="nav-keys-exchange-key"
                    v-model="form.exchange_key"
                    type="password"
                    autocomplete="new-password"
                />
                <InputError :message="form.errors.exchange_key" />
            </div>
            <div class="grid gap-2">
                <Label for="nav-keys-current-password">{{
                    t('invoicing-hu::nav-keys.page.current_password')
                }}</Label>
                <Input
                    id="nav-keys-current-password"
                    v-model="form.current_password"
                    type="password"
                    autocomplete="current-password"
                />
                <InputError :message="form.errors.current_password" />
            </div>

            <p class="text-sm text-muted-foreground">
                {{ t('invoicing-hu::nav-keys.page.secret_handling') }}
            </p>

            <Button type="submit" :disabled="form.processing">
                {{ t('invoicing-hu::nav-keys.page.submit') }}
            </Button>
        </PageSection>
    </PageContainer>
</template>
