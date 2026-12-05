<script setup lang="ts">
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import type { PermissionGroup, PermissionItem } from '@/types';

const props = withDefaults(
    defineProps<{
        groups: PermissionGroup[];
        modelValue: string[];
        readonly?: boolean;
    }>(),
    { readonly: false },
);

const emit = defineEmits<{
    'update:modelValue': [value: string[]];
}>();

const { t } = useI18n();

const selected = computed(() => new Set(props.modelValue));

const label = (item: PermissionItem): string => {
    const translated = t(`core::permissions.labels.${item.name}`);

    return translated.startsWith('core::permissions.labels.')
        ? item.description || item.name
        : translated;
};

const groupLabel = (module: string): string => {
    const translated = t(`core::permissions.groups.${module}`);

    return translated.startsWith('core::permissions.groups.')
        ? module
        : translated;
};

const selectable = (group: PermissionGroup): PermissionItem[] =>
    group.permissions.filter((permission) => permission.held);

const selectedCount = (group: PermissionGroup): number =>
    group.permissions.filter((permission) =>
        selected.value.has(permission.name),
    ).length;

const allSelected = (group: PermissionGroup): boolean =>
    selectable(group).length > 0 &&
    selectable(group).every((permission) =>
        selected.value.has(permission.name),
    );

const emitNames = (names: Set<string>): void => {
    emit('update:modelValue', [...names]);
};

const toggle = (permission: PermissionItem, checked: boolean): void => {
    const next = new Set(props.modelValue);

    if (checked) {
        next.add(permission.name);
    } else {
        next.delete(permission.name);
    }

    emitNames(next);
};

const toggleGroup = (group: PermissionGroup): void => {
    const next = new Set(props.modelValue);
    const everySelected = allSelected(group);

    for (const permission of selectable(group)) {
        if (everySelected) {
            next.delete(permission.name);
        } else {
            next.add(permission.name);
        }
    }

    emitNames(next);
};
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2" data-test="permission-matrix">
        <section
            v-for="group in groups"
            :key="group.module"
            class="grid content-start gap-2 rounded-md border border-border p-3 text-sm"
            :data-test="`matrix-group-${group.module}`"
        >
            <div class="flex items-center justify-between gap-2">
                <h4 class="font-medium">{{ groupLabel(group.module) }}</h4>
                <span class="text-xs text-muted-foreground">
                    {{
                        t('core::roles.matrix.group_count', {
                            selected: selectedCount(group),
                            total: group.permissions.length,
                        })
                    }}
                </span>
            </div>

            <Button
                v-if="!readonly && selectable(group).length > 0"
                type="button"
                size="sm"
                variant="ghost"
                class="justify-self-start px-2"
                :data-test="`matrix-toggle-${group.module}`"
                @click="toggleGroup(group)"
            >
                {{
                    allSelected(group)
                        ? t('core::roles.matrix.clear_group')
                        : t('core::roles.matrix.select_group')
                }}
            </Button>

            <label
                v-for="permission in group.permissions"
                :key="permission.name"
                class="flex items-start gap-2"
                :class="{
                    'text-muted-foreground': !readonly && !permission.held,
                }"
                :title="
                    !readonly && !permission.held
                        ? t('core::roles.form.not_held')
                        : undefined
                "
            >
                <input
                    type="checkbox"
                    class="mt-0.5 size-4 rounded border-input"
                    :checked="selected.has(permission.name)"
                    :disabled="readonly || !permission.held"
                    :data-test="`perm-${permission.name}`"
                    @change="
                        toggle(
                            permission,
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                <span>{{ label(permission) }}</span>
            </label>
        </section>
    </div>
</template>
