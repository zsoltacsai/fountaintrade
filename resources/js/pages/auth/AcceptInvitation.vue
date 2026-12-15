<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { login, privacy, terms } from '@/routes';

const props = defineProps<{
    token: string;
    email: string;
    role: string;
    roleLabel: string;
    tenantName: string;
    expiresAt: string;
    userExists: boolean;
    isAuthenticated: boolean;
    passwordRules: string;
    legalVersions: {
        terms: string;
        privacy: string;
    };
}>();

defineOptions({
    layout: {
        title: 'core::invitations.accept.title',
        description: 'core::invitations.accept.description',
    },
});

const { t } = useI18n();

const acceptForm = useForm({});
const registerForm = useForm({
    name: '',
    password: '',
    password_confirmation: '',
    terms_accepted: false,
    privacy_accepted: false,
});

const submitAccept = (): void => {
    acceptForm.post(`/invitations/${props.token}/accept`);
};

const submitRegister = (): void => {
    registerForm.post(`/invitations/${props.token}/accept`, {
        onFinish: () => {
            registerForm.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <Head :title="t('core::invitations.accept.title')" />

    <div class="flex flex-col gap-6">
        <div
            class="rounded-lg border border-border bg-muted/40 p-4 text-sm text-muted-foreground"
        >
            <p class="font-medium text-foreground">
                {{ tenantName }}
            </p>
            <p class="mt-1">
                {{ t('core::invitations.accept.invited_email') }}
                <span class="font-medium text-foreground">{{ email }}</span>
            </p>
            <p class="mt-1">
                {{ t('core::invitations.accept.role') }}
                <span class="font-medium text-foreground">{{ roleLabel }}</span>
            </p>
        </div>

        <div v-if="userExists && !isAuthenticated" class="flex flex-col gap-4">
            <p class="text-sm text-muted-foreground">
                {{ t('core::invitations.accept.existing_account') }}
            </p>
            <TextLink
                :href="login()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-xs hover:bg-primary/90"
            >
                {{ t('core::invitations.accept.login') }}
            </TextLink>
        </div>

        <form
            v-else-if="isAuthenticated"
            class="flex flex-col gap-4"
            @submit.prevent="submitAccept"
        >
            <Button
                type="submit"
                class="w-full"
                :disabled="acceptForm.processing"
            >
                <Spinner v-if="acceptForm.processing" />
                {{ t('core::invitations.accept.submit') }}
            </Button>
        </form>

        <form
            v-else
            class="flex flex-col gap-6"
            @submit.prevent="submitRegister"
        >
            <p
                class="text-sm text-muted-foreground"
                data-test="invitation-plan-note"
            >
                {{
                    t('core::invitations.accept.plan_note', {
                        tenant: tenantName,
                    })
                }}
            </p>

            <div class="grid gap-4">
                <div class="grid gap-2">
                    <Label for="name">{{
                        t('core::invitations.accept.name')
                    }}</Label>
                    <Input
                        id="name"
                        v-model="registerForm.name"
                        type="text"
                        required
                        autocomplete="name"
                        :placeholder="
                            t('core::invitations.accept.name_placeholder')
                        "
                    />
                    <InputError :message="registerForm.errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="password">{{
                        t('core::invitations.accept.password')
                    }}</Label>
                    <PasswordInput
                        id="password"
                        v-model="registerForm.password"
                        required
                        autocomplete="new-password"
                        :placeholder="t('core::invitations.accept.password')"
                        :passwordrules="passwordRules"
                    />
                    <InputError :message="registerForm.errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation">{{
                        t('core::invitations.accept.confirm_password')
                    }}</Label>
                    <PasswordInput
                        id="password_confirmation"
                        v-model="registerForm.password_confirmation"
                        required
                        autocomplete="new-password"
                        :placeholder="
                            t('core::invitations.accept.confirm_password')
                        "
                        :passwordrules="passwordRules"
                    />
                    <InputError
                        :message="registerForm.errors.password_confirmation"
                    />
                </div>

                <div class="grid gap-1.5">
                    <Label
                        for="terms_accepted"
                        class="flex items-start gap-3 leading-snug"
                    >
                        <Checkbox
                            id="terms_accepted"
                            :model-value="registerForm.terms_accepted"
                            data-test="invitation-terms-accepted"
                            @update:model-value="
                                (value) =>
                                    (registerForm.terms_accepted =
                                        value === true)
                            "
                        />
                        <span>{{
                            t('core::invitations.accept.terms_accepted', {
                                version: legalVersions.terms,
                            })
                        }}</span>
                    </Label>
                    <p class="ps-7 text-xs text-muted-foreground">
                        <a
                            :href="terms().url"
                            target="_blank"
                            rel="noopener"
                            class="underline underline-offset-4"
                            >{{ t('core::registration.documents.terms') }}</a
                        >
                    </p>
                    <InputError :message="registerForm.errors.terms_accepted" />
                </div>

                <div class="grid gap-1.5">
                    <Label
                        for="privacy_accepted"
                        class="flex items-start gap-3 leading-snug"
                    >
                        <Checkbox
                            id="privacy_accepted"
                            :model-value="registerForm.privacy_accepted"
                            data-test="invitation-privacy-accepted"
                            @update:model-value="
                                (value) =>
                                    (registerForm.privacy_accepted =
                                        value === true)
                            "
                        />
                        <span>{{
                            t('core::invitations.accept.privacy_accepted', {
                                version: legalVersions.privacy,
                            })
                        }}</span>
                    </Label>
                    <p class="ps-7 text-xs text-muted-foreground">
                        <a
                            :href="privacy().url"
                            target="_blank"
                            rel="noopener"
                            class="underline underline-offset-4"
                            >{{ t('core::registration.documents.privacy') }}</a
                        >
                    </p>
                    <InputError
                        :message="registerForm.errors.privacy_accepted"
                    />
                </div>

                <Button
                    type="submit"
                    class="w-full"
                    :disabled="registerForm.processing"
                >
                    <Spinner v-if="registerForm.processing" />
                    {{ t('core::invitations.accept.register') }}
                </Button>
            </div>
        </form>
    </div>
</template>
