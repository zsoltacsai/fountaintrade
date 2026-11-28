<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';

const props = defineProps<{
    token: string;
    email: string;
    role: string;
    tenantName: string;
    expiresAt: string;
    userExists: boolean;
    isAuthenticated: boolean;
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Accept invitation',
        description: 'Join your workspace using the invitation below',
    },
});

const acceptForm = useForm({});
const registerForm = useForm({
    name: '',
    password: '',
    password_confirmation: '',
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
    <Head title="Accept invitation" />

    <div class="flex flex-col gap-6">
        <div
            class="rounded-lg border border-border bg-muted/40 p-4 text-sm text-muted-foreground"
        >
            <p class="font-medium text-foreground">
                {{ tenantName }}
            </p>
            <p class="mt-1">
                Invited email:
                <span class="font-medium text-foreground">{{ email }}</span>
            </p>
            <p class="mt-1">
                Role:
                <span class="font-medium text-foreground">{{ role }}</span>
            </p>
        </div>

        <div v-if="userExists && !isAuthenticated" class="flex flex-col gap-4">
            <p class="text-sm text-muted-foreground">
                An account with this email address already exists. Please log in
                to accept the invitation.
            </p>
            <TextLink
                :href="login()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-xs hover:bg-primary/90"
            >
                Log in to accept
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
                Accept invitation
            </Button>
        </form>

        <form
            v-else
            class="flex flex-col gap-6"
            @submit.prevent="submitRegister"
        >
            <div class="grid gap-4">
                <div class="grid gap-2">
                    <Label for="name">Name</Label>
                    <Input
                        id="name"
                        v-model="registerForm.name"
                        type="text"
                        required
                        autocomplete="name"
                        placeholder="Full name"
                    />
                    <InputError :message="registerForm.errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="password">Password</Label>
                    <PasswordInput
                        id="password"
                        v-model="registerForm.password"
                        required
                        autocomplete="new-password"
                        placeholder="Password"
                        :passwordrules="passwordRules"
                    />
                    <InputError :message="registerForm.errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation">Confirm password</Label>
                    <PasswordInput
                        id="password_confirmation"
                        v-model="registerForm.password_confirmation"
                        required
                        autocomplete="new-password"
                        placeholder="Confirm password"
                        :passwordrules="passwordRules"
                    />
                    <InputError
                        :message="registerForm.errors.password_confirmation"
                    />
                </div>

                <Button
                    type="submit"
                    class="w-full"
                    :disabled="registerForm.processing"
                >
                    <Spinner v-if="registerForm.processing" />
                    Create account and join
                </Button>
            </div>
        </form>
    </div>
</template>
