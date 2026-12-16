<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

const props = defineProps<{
    configured: boolean;
    sandboxUrl: string;
}>();

const { t } = useI18n();
const form = useForm({
    login: '',
    tax_number: '',
    password: '',
    signing_key: '',
    exchange_key: '',
});

const save = (): void => {
    form.put('/app/invoicing/nav-incoming/settings', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
};

const testConnection = (): void => {
    router.post(
        '/app/invoicing/nav-incoming/settings/test-connection',
        {},
        {
            preserveScroll: true,
        },
    );
};
</script>

<template>
    <Head :title="t('invoicing-nav-incoming::nav.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('invoicing-nav-incoming::nav.title')"
            :description="t('invoicing-nav-incoming::nav.description')"
        />

        <PageSection class="grid gap-3">
            <h3 class="font-medium">
                {{ t('invoicing-nav-incoming::nav.sandbox_title') }}
            </h3>
            <p class="text-sm text-muted-foreground">
                {{ t('invoicing-nav-incoming::nav.sandbox_description') }}
            </p>
            <code class="text-xs break-all">{{ sandboxUrl }}</code>
            <p class="text-sm">
                {{
                    t(
                        props.configured
                            ? 'invoicing-nav-incoming::nav.configured'
                            : 'invoicing-nav-incoming::nav.not_configured',
                    )
                }}
            </p>
            <Button
                type="button"
                variant="outline"
                :disabled="!configured"
                @click="testConnection"
            >
                {{ t('invoicing-nav-incoming::nav.test_connection') }}
            </Button>
        </PageSection>

        <PageSection as="form" class="grid gap-5" @submit.prevent="save">
            <div class="grid gap-2">
                <Label for="nav-login">{{
                    t('invoicing-nav-incoming::nav.login')
                }}</Label>
                <Input id="nav-login" v-model="form.login" autocomplete="off" />
                <InputError :message="form.errors.login" />
            </div>

            <div class="grid gap-2">
                <Label for="nav-tax-number">{{
                    t('invoicing-nav-incoming::nav.tax_number')
                }}</Label>
                <Input
                    id="nav-tax-number"
                    v-model="form.tax_number"
                    inputmode="numeric"
                    autocomplete="off"
                />
                <InputError :message="form.errors.tax_number" />
            </div>

            <div class="grid gap-2">
                <Label for="nav-password">{{
                    t('invoicing-nav-incoming::nav.password')
                }}</Label>
                <Input
                    id="nav-password"
                    v-model="form.password"
                    type="password"
                    autocomplete="new-password"
                />
                <InputError :message="form.errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="nav-signing-key">{{
                    t('invoicing-nav-incoming::nav.signing_key')
                }}</Label>
                <Input
                    id="nav-signing-key"
                    v-model="form.signing_key"
                    type="password"
                    autocomplete="new-password"
                />
                <InputError :message="form.errors.signing_key" />
            </div>

            <div class="grid gap-2">
                <Label for="nav-exchange-key">{{
                    t('invoicing-nav-incoming::nav.exchange_key')
                }}</Label>
                <Input
                    id="nav-exchange-key"
                    v-model="form.exchange_key"
                    type="password"
                    autocomplete="new-password"
                />
                <InputError :message="form.errors.exchange_key" />
            </div>

            <p class="text-sm text-muted-foreground">
                {{ t('invoicing-nav-incoming::nav.secret_handling') }}
            </p>

            <Button type="submit" :disabled="form.processing">
                {{ t('invoicing-nav-incoming::nav.save') }}
            </Button>
        </PageSection>
    </PageContainer>
</template>
