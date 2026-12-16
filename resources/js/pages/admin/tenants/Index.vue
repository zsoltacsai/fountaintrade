<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type TenantRow = {
    id: number;
    name: string;
    slug: string;
    status: string;
    country_code: string;
    currency_code: string;
    users_count: number;
    plan: string | null;
    plan_name: string | null;
    created_at: string | null;
};

type Paginator = {
    data: TenantRow[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    tenants: Paginator;
    filters: { search: string; status: string };
    statuses: string[];
}>();

const { t } = useI18n();

const statusLabels: Record<string, string> = {
    active: t('admin.status.active'),
    trial: t('admin.status.trial'),
    suspended: t('admin.status.suspended'),
};

const search = ref(props.filters.search);
const status = ref(props.filters.status);

function apply(): void {
    router.get(
        '/admin/tenants',
        { search: search.value, status: status.value },
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <Head :title="t('admin.tenants.title')" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ t('admin.tenants.title') }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('admin.tenants.total', { count: tenants.total }) }}
                </p>
            </div>
            <Link href="/admin" class="text-sm underline underline-offset-4">
                {{ t('admin.nav.dashboard') }}
            </Link>
        </div>

        <PageSection
            as="form"
            class="flex flex-wrap gap-2"
            @submit.prevent="apply"
        >
            <input
                v-model="search"
                type="search"
                :placeholder="t('admin.tenants.search')"
                class="h-10 min-w-56 rounded-lg border px-3 text-sm"
            />
            <select
                v-model="status"
                class="h-10 rounded-lg border px-3 text-sm"
                :aria-label="t('admin.tenants.status')"
            >
                <option value="">{{ t('admin.tenants.all_statuses') }}</option>
                <option v-for="value in statuses" :key="value" :value="value">
                    {{ statusLabels[value] ?? value }}
                </option>
            </select>
            <button
                type="submit"
                class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background"
            >
                {{ t('admin.tenants.filter') }}
            </button>
        </PageSection>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{ t('admin.tenants.name') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.tenants.plan') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.tenants.status') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.tenants.users') }}
                        </TableHead>
                        <TableHead>
                            {{ t('admin.tenants.created') }}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="tenant in tenants.data" :key="tenant.id">
                        <TableCell>
                            <Link
                                :href="`/admin/tenants/${tenant.id}`"
                                class="font-medium underline-offset-4 hover:underline"
                            >
                                {{ tenant.name }}
                            </Link>
                            <span
                                class="ml-2 font-mono text-xs text-muted-foreground"
                            >
                                {{ tenant.slug }}
                            </span>
                        </TableCell>
                        <TableCell>
                            {{ tenant.plan_name ?? '—' }}
                        </TableCell>
                        <TableCell>
                            <span
                                class="rounded-full border px-2 py-0.5 text-xs"
                            >
                                {{
                                    statusLabels[tenant.status] ?? tenant.status
                                }}
                            </span>
                        </TableCell>
                        <TableCell>{{ tenant.users_count }}</TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ tenant.created_at?.slice(0, 10) }}
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="tenants.data.length === 0">
                        <TableCell
                            colspan="5"
                            class="text-center text-muted-foreground"
                        >
                            {{ t('admin.tenants.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <div class="flex items-center justify-between text-sm">
            <span class="text-muted-foreground">
                {{
                    t('admin.tenants.page', {
                        current: tenants.current_page,
                        last: tenants.last_page,
                    })
                }}
            </span>
            <div class="flex gap-2">
                <button
                    type="button"
                    class="rounded-lg border px-3 py-1.5 disabled:opacity-50"
                    :disabled="tenants.prev_page_url === null"
                    @click="
                        router.get(
                            tenants.prev_page_url ?? '/admin/tenants',
                            {},
                            { preserveState: true },
                        )
                    "
                >
                    {{ t('admin.tenants.previous') }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border px-3 py-1.5 disabled:opacity-50"
                    :disabled="tenants.next_page_url === null"
                    @click="
                        router.get(
                            tenants.next_page_url ?? '/admin/tenants',
                            {},
                            { preserveState: true },
                        )
                    "
                >
                    {{ t('admin.tenants.next') }}
                </button>
            </div>
        </div>
    </PageContainer>
</template>
