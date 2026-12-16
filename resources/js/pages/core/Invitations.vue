<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type RoleOption = {
    name: string;
    label: string;
};

type InvitationStatus = 'pending' | 'expired' | 'accepted';

type InvitationItem = {
    id: number;
    email: string;
    role: string;
    role_label: string;
    status: InvitationStatus;
    expires_at: string;
    accepted_at: string | null;
    created_at: string | null;
};

const props = defineProps<{
    invitations: InvitationItem[];
    roles: RoleOption[];
}>();

const { t, formatDate } = useI18n();

const statusVariants = {
    pending: 'secondary',
    expired: 'outline',
    accepted: 'default',
} as const;

const statusDate = (invitation: InvitationItem): string =>
    t(`core::invitations.dates.${invitation.status}`, {
        date: formatDate(
            invitation.status === 'accepted' && invitation.accepted_at
                ? invitation.accepted_at
                : invitation.expires_at,
        ),
    });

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

    <PageContainer width="3xl">
        <Heading
            :title="t('core::invitations.title')"
            :description="t('core::invitations.description')"
        />

        <PageSection
            as="form"
            class="grid gap-4 sm:grid-cols-3"
            @submit.prevent="submit"
        >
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
                <NativeSelect id="invite-role" v-model="form.role">
                    <option
                        v-for="role in roles"
                        :key="role.name"
                        :value="role.name"
                    >
                        {{ role.label }}
                    </option>
                </NativeSelect>
                <InputError :message="form.errors.role" />
            </div>

            <div class="flex items-end">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ t('core::invitations.form.submit') }}
                </Button>
            </div>
        </PageSection>

        <div
            v-if="invitations.length === 0"
            class="flex flex-col items-center gap-1 rounded-lg border border-dashed border-border bg-card p-8 text-center"
        >
            <p class="font-medium">{{ t('core::invitations.empty.title') }}</p>
            <p class="text-sm text-muted-foreground">
                {{ t('core::invitations.empty.description') }}
            </p>
        </div>

        <div v-else class="flex flex-col gap-3">
            <PageSection
                as="div"
                v-for="invitation in invitations"
                :key="invitation.id"
                class="flex flex-wrap items-center justify-between gap-3"
            >
                <div class="min-w-0 text-sm">
                    <p class="truncate font-medium">{{ invitation.email }}</p>
                    <p class="text-muted-foreground">
                        {{ invitation.role_label }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ statusDate(invitation) }}
                    </p>
                </div>

                <Badge :variant="statusVariants[invitation.status]">
                    {{ t(`core::invitations.status.${invitation.status}`) }}
                </Badge>

                <Button
                    v-if="!invitation.accepted_at"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="revokeInvitation(invitation.id)"
                >
                    {{ t('core::invitations.form.revoke') }}
                </Button>
            </PageSection>
        </div>
    </PageContainer>
</template>
