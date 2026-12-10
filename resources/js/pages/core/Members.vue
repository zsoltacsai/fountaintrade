<script setup lang="ts">
import { Head, Link, router, useForm, useHttp } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { index as invitationsIndex } from '@/routes/core/invitations';
import { destroy as destroyMember } from '@/routes/core/members';
import { store as transferOwnership } from '@/routes/core/members/ownership';
import { update as updateRole } from '@/routes/core/members/role';
import { reset as resetTwoFactor } from '@/routes/core/members/two-factor';
import { store as confirmPassword } from '@/routes/password/confirm';

type RoleOption = {
    name: string;
    label: string;
};

type MemberItem = {
    id: number;
    name: string;
    email: string;
    status: string;
    joined_at: string | null;
    roles: string[];
    role_labels: string[];
    is_self: boolean;
    is_owner: boolean;
    can_change_role: boolean;
    can_remove: boolean;
    can_transfer_ownership: boolean;
    two_factor_enabled: boolean;
    can_reset_two_factor: boolean;
};

const props = defineProps<{
    members: MemberItem[];
    roles: RoleOption[];
    canManage: boolean;
    isOwner: boolean;
    invitationsEnabled: boolean;
}>();

const { t, formatDate } = useI18n();

const editingId = ref<number | null>(null);
const roleForm = useForm({ role: '' });

const transferTarget = ref<MemberItem | null>(null);
const transferOpen = computed({
    get: () => transferTarget.value !== null,
    set: (open: boolean) => {
        if (!open) {
            closeTransfer();
        }
    },
});
const transferForm = useForm({ actor_role: '' });
const confirmHttp = useHttp<{ password: string }>({ password: '' });
const transferError = ref<string | null>(null);
const transferring = ref(false);

const resetTarget = ref<MemberItem | null>(null);
const resetOpen = computed({
    get: () => resetTarget.value !== null,
    set: (open: boolean) => {
        if (!open) {
            closeReset();
        }
    },
});
const resetError = ref<string | null>(null);
const resetting = ref(false);
const resetForm = useForm({});

const nonOwnerRoles = computed(() => props.roles);

const startEdit = (member: MemberItem): void => {
    editingId.value = member.id;
    roleForm.clearErrors();
    roleForm.role = member.roles[0] ?? props.roles[0]?.name ?? '';
};

const cancelEdit = (): void => {
    editingId.value = null;
    roleForm.clearErrors();
};

const submitRole = (member: MemberItem): void => {
    roleForm.put(updateRole.url(member.id), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const removeMember = (member: MemberItem): void => {
    if (
        !window.confirm(
            t('core::members.actions.remove_confirm', { name: member.name }),
        )
    ) {
        return;
    }

    router.delete(destroyMember.url(member.id), { preserveScroll: true });
};

const openTransfer = (member: MemberItem): void => {
    transferTarget.value = member;
    transferError.value = null;
    transferForm.reset();
    transferForm.clearErrors();
    confirmHttp.reset();
    confirmHttp.clearErrors();
};

const closeTransfer = (): void => {
    transferTarget.value = null;
    confirmHttp.reset();
};

const submitTransfer = async (): Promise<void> => {
    const target = transferTarget.value;

    if (target === null) {
        return;
    }

    transferError.value = null;
    confirmHttp.clearErrors();
    transferring.value = true;

    try {
        await confirmHttp.submit(confirmPassword());
    } catch {
        transferring.value = false;
        transferError.value = t('core::members.transfer.failed');

        return;
    }

    if (confirmHttp.hasErrors) {
        transferring.value = false;
        transferError.value = t('core::members.transfer.password_invalid');

        return;
    }

    transferForm.post(transferOwnership.url(target.id), {
        preserveScroll: true,
        onSuccess: () => closeTransfer(),
        onError: () => {
            transferError.value = t('core::members.transfer.failed');
        },
        onFinish: () => {
            transferring.value = false;
        },
    });
};

const openReset = (member: MemberItem): void => {
    resetTarget.value = member;
    resetError.value = null;
    confirmHttp.reset();
    confirmHttp.clearErrors();
};

const closeReset = (): void => {
    resetTarget.value = null;
    confirmHttp.reset();
};

const submitReset = async (): Promise<void> => {
    const target = resetTarget.value;

    if (target === null) {
        return;
    }

    resetError.value = null;
    confirmHttp.clearErrors();
    resetting.value = true;

    try {
        await confirmHttp.submit(confirmPassword());
    } catch {
        resetting.value = false;
        resetError.value = t('core::members.two_factor.failed');

        return;
    }

    if (confirmHttp.hasErrors) {
        resetting.value = false;
        resetError.value = t('core::members.transfer.password_invalid');

        return;
    }

    resetForm.post(resetTwoFactor.url(target.id), {
        preserveScroll: true,
        onSuccess: () => closeReset(),
        onError: () => {
            resetError.value = t('core::members.two_factor.failed');
        },
        onFinish: () => {
            resetting.value = false;
        },
    });
};

const joinedLabel = (member: MemberItem): string | null =>
    member.joined_at
        ? t('core::members.joined', { date: formatDate(member.joined_at) })
        : null;
</script>

<template>
    <Head :title="t('core::members.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8 p-6">
        <Heading
            :title="t('core::members.title')"
            :description="t('core::members.description')"
        />

        <p
            v-if="!canManage"
            class="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground"
            data-test="members-read-only"
        >
            {{ t('core::members.read_only') }}
        </p>

        <div
            v-if="members.length === 0"
            class="flex flex-col items-center gap-1 rounded-lg border border-dashed border-border p-8 text-center"
        >
            <p class="font-medium">{{ t('core::members.empty.title') }}</p>
            <p class="text-sm text-muted-foreground">
                {{ t('core::members.empty.description') }}
            </p>
        </div>

        <ul v-else class="flex flex-col gap-3">
            <li
                v-for="member in members"
                :key="member.id"
                class="flex flex-col gap-3 rounded-lg border border-border p-4"
                :data-test="`member-${member.id}`"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 text-sm">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            <span class="truncate">{{ member.name }}</span>
                            <Badge v-if="member.is_self" variant="outline">
                                {{ t('core::members.you') }}
                            </Badge>
                        </p>
                        <p class="truncate text-muted-foreground">
                            {{ member.email }}
                        </p>
                        <p
                            v-if="joinedLabel(member)"
                            class="text-muted-foreground"
                        >
                            {{ joinedLabel(member) }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Badge
                            v-for="label in member.role_labels"
                            :key="label"
                            :variant="member.is_owner ? 'default' : 'secondary'"
                        >
                            {{ label }}
                        </Badge>
                        <Badge
                            :variant="
                                member.two_factor_enabled
                                    ? 'secondary'
                                    : 'outline'
                            "
                            :data-test="`member-two-factor-${member.id}`"
                        >
                            {{
                                member.two_factor_enabled
                                    ? t('core::members.two_factor.enabled')
                                    : t('core::members.two_factor.disabled')
                            }}
                        </Badge>
                        <Badge
                            v-if="member.status !== 'active'"
                            variant="outline"
                        >
                            {{ t(`core::members.status.${member.status}`) }}
                        </Badge>
                    </div>
                </div>

                <form
                    v-if="editingId === member.id"
                    class="flex flex-wrap items-end gap-3"
                    @submit.prevent="submitRole(member)"
                >
                    <div class="grid gap-2">
                        <Label :for="`member-role-${member.id}`">{{
                            t('core::members.actions.role')
                        }}</Label>
                        <select
                            :id="`member-role-${member.id}`"
                            v-model="roleForm.role"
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
                        <InputError :message="roleForm.errors.role" />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="roleForm.processing"
                    >
                        <Spinner v-if="roleForm.processing" />
                        {{ t('core::members.actions.save') }}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="cancelEdit"
                    >
                        {{ t('core::members.actions.cancel') }}
                    </Button>
                </form>

                <div
                    v-else-if="
                        member.can_change_role ||
                        member.can_remove ||
                        member.can_transfer_ownership ||
                        member.can_reset_two_factor
                    "
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        v-if="member.can_change_role && roles.length > 0"
                        type="button"
                        size="sm"
                        variant="outline"
                        :data-test="`member-change-role-${member.id}`"
                        @click="startEdit(member)"
                    >
                        {{ t('core::members.actions.change_role') }}
                    </Button>
                    <Button
                        v-if="member.can_transfer_ownership"
                        type="button"
                        size="sm"
                        variant="outline"
                        :data-test="`member-transfer-${member.id}`"
                        @click="openTransfer(member)"
                    >
                        {{ t('core::members.actions.transfer') }}
                    </Button>
                    <Button
                        v-if="member.can_reset_two_factor"
                        type="button"
                        size="sm"
                        variant="outline"
                        :data-test="`member-reset-two-factor-${member.id}`"
                        @click="openReset(member)"
                    >
                        {{ t('core::members.two_factor.reset') }}
                    </Button>
                    <Button
                        v-if="member.can_remove"
                        type="button"
                        size="sm"
                        variant="outline"
                        class="text-destructive"
                        :data-test="`member-remove-${member.id}`"
                        @click="removeMember(member)"
                    >
                        {{ t('core::members.actions.remove') }}
                    </Button>
                </div>
            </li>
        </ul>

        <p
            v-if="canManage && invitationsEnabled"
            class="text-sm text-muted-foreground"
        >
            {{ t('core::members.invitations_hint') }}
            <Link
                :href="invitationsIndex()"
                class="underline underline-offset-4"
            >
                {{ t('core::invitations.nav') }}
            </Link>
        </p>

        <Dialog v-model:open="transferOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            t('core::members.transfer.title', {
                                name: transferTarget?.name ?? '',
                            })
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{ t('core::members.transfer.description') }}
                    </DialogDescription>
                </DialogHeader>

                <form
                    class="grid gap-4"
                    data-test="transfer-form"
                    @submit.prevent="submitTransfer"
                >
                    <div class="grid gap-2">
                        <Label for="transfer-password">{{
                            t('core::members.transfer.password')
                        }}</Label>
                        <PasswordInput
                            id="transfer-password"
                            v-model="confirmHttp.password"
                            autocomplete="current-password"
                            required
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="transfer-actor-role">{{
                            t('core::members.transfer.actor_role')
                        }}</Label>
                        <select
                            id="transfer-actor-role"
                            v-model="transferForm.actor_role"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="">
                                {{ t('core::members.transfer.keep_owner') }}
                            </option>
                            <option
                                v-for="role in nonOwnerRoles"
                                :key="role.name"
                                :value="role.name"
                            >
                                {{ role.label }}
                            </option>
                        </select>
                        <InputError :message="transferForm.errors.actor_role" />
                    </div>

                    <InputError :message="transferError ?? undefined" />

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="closeTransfer"
                        >
                            {{ t('core::members.actions.cancel') }}
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                transferring || confirmHttp.password === ''
                            "
                            data-test="transfer-submit"
                        >
                            <Spinner v-if="transferring" />
                            {{ t('core::members.transfer.submit') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="resetOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            t('core::members.two_factor.reset_title', {
                                name: resetTarget?.name ?? '',
                            })
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{ t('core::members.two_factor.reset_description') }}
                    </DialogDescription>
                </DialogHeader>

                <form
                    class="grid gap-4"
                    data-test="two-factor-reset-form"
                    @submit.prevent="submitReset"
                >
                    <div class="grid gap-2">
                        <Label for="reset-password">{{
                            t('core::members.transfer.password')
                        }}</Label>
                        <PasswordInput
                            id="reset-password"
                            v-model="confirmHttp.password"
                            autocomplete="current-password"
                            required
                        />
                    </div>

                    <InputError :message="resetError ?? undefined" />

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="closeReset"
                        >
                            {{ t('core::members.actions.cancel') }}
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="resetting || confirmHttp.password === ''"
                            data-test="two-factor-reset-submit"
                        >
                            <Spinner v-if="resetting" />
                            {{ t('core::members.two_factor.reset_submit') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
