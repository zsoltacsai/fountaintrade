<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Building2, Inbox } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { switchMethod } from '@/routes/core/tenants';
import PageContainer from '@/components/PageContainer.vue';

type SelectableTenant = {
    id: number;
    name: string;
    current: boolean;
    last_used: boolean;
};

defineProps<{
    tenants: SelectableTenant[];
}>();

const { t } = useI18n();

const select = (tenant: SelectableTenant): void => {
    if (tenant.current) {
        return;
    }

    router.post(switchMethod(tenant.id).url);
};
</script>

<template>
    <Head :title="t('core::tenancy.select.title')" />

    <PageContainer width="2xl">
        <template v-if="tenants.length > 0">
            <Heading
                :title="t('core::tenancy.select.title')"
                :description="t('core::tenancy.select.description')"
            />

            <ul class="flex flex-col gap-3" data-test="tenant-list">
                <li
                    v-for="tenant in tenants"
                    :key="tenant.id"
                    class="flex items-center justify-between gap-4 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <Building2
                            class="size-5 shrink-0 text-muted-foreground"
                        />
                        <span class="truncate font-medium">{{
                            tenant.name
                        }}</span>
                        <Badge v-if="tenant.current" variant="secondary">
                            {{ t('core::tenancy.select.current') }}
                        </Badge>
                        <Badge v-else-if="tenant.last_used" variant="outline">
                            {{ t('core::tenancy.select.last_used') }}
                        </Badge>
                    </div>
                    <Button
                        :variant="tenant.current ? 'outline' : 'default'"
                        :data-test="`select-tenant-${tenant.id}`"
                        @click="select(tenant)"
                    >
                        {{ t('core::tenancy.select.open') }}
                    </Button>
                </li>
            </ul>
        </template>

        <div
            v-else
            class="flex flex-col items-center gap-4 rounded-xl border border-dashed border-sidebar-border/70 p-10 text-center dark:border-sidebar-border"
            data-test="tenant-empty-state"
        >
            <Inbox class="size-10 text-muted-foreground" />
            <Heading
                :title="t('core::tenancy.empty.title')"
                :description="t('core::tenancy.empty.description')"
            />
        </div>
    </PageContainer>
</template>
