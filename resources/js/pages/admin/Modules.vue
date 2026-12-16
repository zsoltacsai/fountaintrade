<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type ModuleRow = {
    name: string;
    version: string;
    description: string;
    requires: Record<string, string>;
    plans: string[];
    features: string[];
    permissions: number;
};

defineProps<{
    modules: ModuleRow[];
}>();

const { t } = useI18n();

function list(values: string[]): string {
    return values.length === 0 ? t('admin.modules.none') : values.join(', ');
}
</script>

<template>
    <Head :title="t('admin.modules.title')" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ t('admin.modules.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('admin.modules.description') }}
                </p>
            </div>
            <Link href="/admin" class="text-sm underline underline-offset-4">
                {{ t('admin.nav.dashboard') }}
            </Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <PageSection v-for="module in modules" :key="module.name">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="text-sm font-semibold">{{ module.name }}</h2>
                    <span class="font-mono text-xs text-muted-foreground">
                        {{ t('admin.modules.version') }} {{ module.version }}
                    </span>
                </div>
                <p
                    v-if="module.description"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{ module.description }}
                </p>
                <dl class="mt-3 grid gap-1 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.modules.requires') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{
                                list(
                                    Object.entries(module.requires).map(
                                        ([name, range]) => `${name} ${range}`,
                                    ),
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.modules.plans') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ list(module.plans) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.modules.features') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ list(module.features) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('admin.modules.permissions') }}
                        </dt>
                        <dd class="font-mono text-xs">
                            {{ module.permissions }}
                        </dd>
                    </div>
                </dl>
            </PageSection>
        </div>
    </PageContainer>
</template>
