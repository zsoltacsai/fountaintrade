<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PermissionMatrix from '@/components/PermissionMatrix.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    destroy as destroyRole,
    store as storeRole,
    update as updateRole,
} from '@/routes/core/roles';
import type { PermissionGroup } from '@/types';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type RoleItem = {
    id: number;
    name: string;
    label: string;
    system: boolean;
    permissions: string[];
    assignable: boolean;
    members_count: number;
};

const props = defineProps<{
    roles: RoleItem[];
    permissionGroups: PermissionGroup[];
    canManage: boolean;
    customRolesEnabled: boolean;
}>();

const { t } = useI18n();
const page = usePage();

const systemRoles = computed(() => props.roles.filter((role) => role.system));
const customRoles = computed(() => props.roles.filter((role) => !role.system));
const canEdit = computed(() => props.canManage && props.customRolesEnabled);

const expanded = ref<Set<number>>(new Set());

const toggleExpanded = (id: number): void => {
    const next = new Set(expanded.value);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    expanded.value = next;
};

const editing = ref<'new' | number | null>(null);

const form = useForm<{ name: string; permissions: string[] }>({
    name: '',
    permissions: [],
});

const startCreate = (): void => {
    editing.value = 'new';
    form.reset();
    form.clearErrors();
};

const startEdit = (role: RoleItem): void => {
    editing.value = role.id;
    form.clearErrors();
    form.name = role.name;
    form.permissions = [...role.permissions];
};

const cancelEdit = (): void => {
    editing.value = null;
    form.reset();
    form.clearErrors();
};

const totalCount = computed(
    () => props.permissionGroups.flatMap((group) => group.permissions).length,
);

const clearPermissions = (): void => {
    form.permissions = [];
};

const submit = (): void => {
    const options = {
        preserveScroll: true,
        onSuccess: () => cancelEdit(),
    };

    if (editing.value === 'new') {
        form.post(storeRole.url(), options);

        return;
    }

    if (typeof editing.value === 'number') {
        form.put(updateRole.url(editing.value), options);
    }
};

const removeRole = (role: RoleItem): void => {
    if (
        !window.confirm(
            t('core::roles.form.delete_confirm', { name: role.name }),
        )
    ) {
        return;
    }

    router.delete(destroyRole.url(role.id), { preserveScroll: true });
};

const deleteError = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined;

    return errors?.role;
});
</script>

<template>
    <Head :title="t('core::roles.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('core::roles.title')"
            :description="t('core::roles.description')"
        />

        <Alert v-if="deleteError" variant="destructive" data-test="roles-error">
            <AlertDescription>{{ deleteError }}</AlertDescription>
        </Alert>

        <section class="flex flex-col gap-3">
            <h3 class="text-sm font-medium text-muted-foreground">
                {{ t('core::roles.sections.system') }}
            </h3>

            <PageSection
                as="div"
                v-for="role in systemRoles"
                :key="role.id"
                class="flex flex-col gap-3"
                :data-test="`role-${role.name}`"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 text-sm">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            {{ role.label }}
                            <Badge variant="secondary">
                                {{ t('core::roles.badges.system') }}
                            </Badge>
                        </p>
                        <p class="text-muted-foreground">
                            {{
                                t('core::roles.permissions_count', {
                                    count: role.permissions.length,
                                })
                            }}
                            ·
                            {{
                                t('core::roles.members_count', {
                                    count: role.members_count,
                                })
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="role.permissions.length > 0"
                        type="button"
                        size="sm"
                        variant="outline"
                        :aria-expanded="expanded.has(role.id)"
                        @click="toggleExpanded(role.id)"
                    >
                        {{
                            expanded.has(role.id)
                                ? t('core::roles.hide_permissions')
                                : t('core::roles.show_permissions')
                        }}
                    </Button>
                </div>

                <p
                    v-if="role.permissions.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('core::roles.no_permissions') }}
                </p>

                <div
                    v-if="expanded.has(role.id)"
                    class="flex flex-col gap-2 border-t border-border pt-3"
                >
                    <p class="text-xs text-muted-foreground">
                        {{ t('core::roles.matrix.system_read_only') }}
                    </p>
                    <PermissionMatrix
                        :groups="permissionGroups"
                        :model-value="role.permissions"
                        readonly
                    />
                </div>
            </PageSection>
        </section>

        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-sm font-medium text-muted-foreground">
                    {{ t('core::roles.sections.custom') }}
                </h3>
                <Button
                    v-if="canEdit && editing === null"
                    type="button"
                    size="sm"
                    data-test="role-new"
                    @click="startCreate"
                >
                    {{ t('core::roles.form.new') }}
                </Button>
            </div>

            <Alert v-if="!customRolesEnabled" data-test="roles-locked">
                <AlertTitle>{{ t('core::roles.locked.title') }}</AlertTitle>
                <AlertDescription>
                    {{ t('core::roles.locked.description') }}
                </AlertDescription>
            </Alert>

            <p
                v-else-if="!canManage"
                class="rounded-lg border border-dashed border-border bg-card p-4 text-sm text-muted-foreground"
            >
                {{ t('core::roles.read_only') }}
            </p>

            <PageSection
                as="form"
                v-if="canEdit && editing !== null"
                class="flex flex-col gap-4"
                data-test="role-form"
                @submit.prevent="submit"
            >
                <h4 class="font-medium">
                    {{
                        editing === 'new'
                            ? t('core::roles.form.new')
                            : t('core::roles.form.edit')
                    }}
                </h4>

                <div class="grid gap-2">
                    <Label for="role-name">{{
                        t('core::roles.form.name')
                    }}</Label>
                    <Input
                        id="role-name"
                        v-model="form.name"
                        required
                        maxlength="64"
                        :placeholder="t('core::roles.form.name_placeholder')"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <fieldset class="grid gap-3">
                    <legend class="text-sm font-medium">
                        {{ t('core::roles.form.permissions') }}
                    </legend>
                    <p class="text-xs text-muted-foreground">
                        {{ t('core::roles.form.permissions_help') }}
                    </p>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p
                            class="text-xs text-muted-foreground"
                            data-test="role-selected-count"
                        >
                            {{
                                t('core::roles.matrix.selected', {
                                    selected: form.permissions.length,
                                    total: totalCount,
                                })
                            }}
                        </p>
                        <Button
                            v-if="form.permissions.length > 0"
                            type="button"
                            size="sm"
                            variant="ghost"
                            data-test="role-clear-permissions"
                            @click="clearPermissions"
                        >
                            {{ t('core::roles.matrix.clear_all') }}
                        </Button>
                    </div>

                    <PermissionMatrix
                        v-model="form.permissions"
                        :groups="permissionGroups"
                    />
                    <InputError :message="form.errors.permissions" />
                </fieldset>

                <div class="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="role-submit"
                    >
                        <Spinner v-if="form.processing" />
                        {{
                            editing === 'new'
                                ? t('core::roles.form.create')
                                : t('core::roles.form.save')
                        }}
                    </Button>
                    <Button type="button" variant="outline" @click="cancelEdit">
                        {{ t('core::roles.form.cancel') }}
                    </Button>
                </div>
            </PageSection>

            <div
                v-if="customRoles.length === 0 && customRolesEnabled"
                class="flex flex-col items-center gap-1 rounded-lg border border-dashed border-border bg-card p-8 text-center"
            >
                <p class="font-medium">
                    {{ t('core::roles.custom_empty.title') }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ t('core::roles.custom_empty.description') }}
                </p>
            </div>

            <PageSection
                as="div"
                v-for="role in customRoles"
                :key="role.id"
                class="flex flex-col gap-3"
                :data-test="`role-${role.id}`"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 text-sm">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            <span class="truncate">{{ role.label }}</span>
                            <Badge variant="outline">
                                {{ t('core::roles.badges.custom') }}
                            </Badge>
                        </p>
                        <p class="text-muted-foreground">
                            {{
                                t('core::roles.permissions_count', {
                                    count: role.permissions.length,
                                })
                            }}
                            ·
                            {{
                                t('core::roles.members_count', {
                                    count: role.members_count,
                                })
                            }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="role.permissions.length > 0"
                            type="button"
                            size="sm"
                            variant="outline"
                            :aria-expanded="expanded.has(role.id)"
                            @click="toggleExpanded(role.id)"
                        >
                            {{
                                expanded.has(role.id)
                                    ? t('core::roles.hide_permissions')
                                    : t('core::roles.show_permissions')
                            }}
                        </Button>
                        <Button
                            v-if="canEdit && editing === null"
                            type="button"
                            size="sm"
                            variant="outline"
                            :data-test="`role-edit-${role.id}`"
                            @click="startEdit(role)"
                        >
                            {{ t('core::roles.form.edit_action') }}
                        </Button>
                        <Button
                            v-if="canManage && editing === null"
                            type="button"
                            size="sm"
                            variant="outline"
                            class="text-destructive"
                            :data-test="`role-delete-${role.id}`"
                            @click="removeRole(role)"
                        >
                            {{ t('core::roles.form.delete') }}
                        </Button>
                    </div>
                </div>

                <p
                    v-if="role.permissions.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('core::roles.no_permissions') }}
                </p>

                <div
                    v-if="expanded.has(role.id)"
                    class="border-t border-border pt-3"
                >
                    <PermissionMatrix
                        :groups="permissionGroups"
                        :model-value="role.permissions"
                        readonly
                    />
                </div>
            </PageSection>
        </section>
    </PageContainer>
</template>
