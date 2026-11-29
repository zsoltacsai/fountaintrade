<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';

type RoleOption = {
    name: string;
    label: string;
};

type InvitationItem = {
    id: number;
    email: string;
    role: string;
    role_label: string;
    expires_at: string;
    accepted_at: string | null;
    created_at: string | null;
};

const props = defineProps<{
    invitations: InvitationItem[];
    roles: RoleOption[];
}>();

const { t } = useI18n();

const form = useForm({
    email: '',
    role: props.roles[0]?.name ?? '',
});

const submit = (): void => {
    form.post('/app/invitations', {
        onSuccess: () => {
            form.reset('email');
        },
    });
};

const revokeInvitation = (id: number): void => {
    router.delete(`/app/invitations/${id}`);
};
</script>

<template>
    <Head :title="t('core::invitations.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8 p-6">
        <Heading
            :title="t('core::invitations.title')"
            :description="t('core::invitations.description')"
        />

        <form class="grid gap-4 sm:grid-cols-3" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="invite-email">{{
                    t('core::invitations.form.email')
                }}</Label>
                <Input
                    id="invite-email"
                    v-model="form.email"
                    type="email"
                    required
                    :placeholder="t('core::invitations.form.email_placeholder')"
                />
                <InputError :message="form.errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="invite-role">{{
                    t('core::invitations.form.role')
                }}</Label>
                <select
                    id="invite-role"
                    v-model="form.role"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="role in roles"
                        :key="role.name"
                        :value="role.name"
                    >
                        {{ role.label }}
                    </option>
                </select>
                <InputError :message="form.errors.role" />
            </div>

            <div class="flex items-end">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ t('core::invitations.form.submit') }}
                </Button>
            </div>
        </form>

        <div class="flex flex-col gap-3">
            <div
                v-for="invitation in invitations"
                :key="invitation.id"
                class="flex items-center justify-between rounded-lg border border-border p-4"
            >
                <div class="text-sm">
                    <p class="font-medium">{{ invitation.email }}</p>
                    <p class="text-muted-foreground">
                        {{ invitation.role_label }}
                    </p>
                </div>

                <Button
                    v-if="!invitation.accepted_at"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="revokeInvitation(invitation.id)"
                >
                    {{ t('core::invitations.form.revoke') }}
                </Button>
            </div>
        </div>
    </div>
</template>
