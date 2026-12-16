<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type TenantDetail = {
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
    deletion_scheduled_for: string | null;
    profile: {
        company_name: string | null;
        tax_number: string | null;
        contact_email: string | null;
        phone: string | null;
    };
    entitlement: {
        plan: string | null;
        addons: string[];
        limit_overrides: Record<string, number | null>;
    };
};

const props = defineProps<{
    tenant: TenantDetail;
    plans: { slug: string; name: string; is_public: boolean }[];
    modules: {
        installed: string[];
        overrides: Record<string, boolean>;
    };
}>();

const { t, formatDate } = useI18n();

const statusLabels: Record<string, string> = {
    active: t('admin.status.active'),
    trial: t('admin.status.trial'),
    suspended: t('admin.status.suspended'),
};

const statusForm = useForm({ status: props.tenant.status });
const planForm = useForm({
    plan: props.tenant.plan ?? props.plans[0]?.slug ?? '',
    addons: [...props.tenant.entitlement.addons],
});

const moduleState = Object.fromEntries(
    props.modules.installed.map((module) => [
        module,
        props.modules.overrides[module] ?? true,
    ]),
) as Record<string, boolean>;

const moduleForm = useForm({ modules: moduleState });

function saveStatus(): void {
    statusForm.patch(`/admin/tenants/${props.tenant.id}/status`, {
        preserveScroll: true,
    });
}

function savePlan(): void {
    planForm.patch(`/admin/tenants/${props.tenant.id}/plan`, {
        preserveScroll: true,
    });
}

function saveModules(): void {
    moduleForm.put(`/admin/tenants/${props.tenant.id}/modules`, {
        preserveScroll: true,
    });
}

function resetModules(): void {
    useForm({}).delete(`/admin/tenants/${props.tenant.id}/modules`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="tenant.name" />

    <PageContainer width="full">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-page-title">
                    {{ tenant.name }}
                </h1>
                <p class="mt-1 font-mono text-xs text-muted-foreground">
                    {{ tenant.slug }} · {{ tenant.country_code }} ·
                    {{ tenant.currency_code }} · {{ tenant.users_count }}
                    {{ t('admin.tenants.users') }}
                </p>
            </div>
            <Link
                href="/admin/tenants"
                class="text-sm underline underline-offset-4"
            >
                {{ t('admin.tenants.back') }}
            </Link>
        </div>

        <p
            v-if="tenant.deletion_scheduled_for"
            class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm"
        >
            {{
                t('admin.tenant.deletion_scheduled', {
                    date: formatDate(tenant.deletion_scheduled_for),
                })
            }}
        </p>

        <div class="grid gap-4 lg:grid-cols-2">
            <PageSection>
                <h2 class="text-sm font-semibold">
                    {{ t('admin.tenant.status') }}
                </h2>
                <form
                    class="mt-3 flex flex-wrap items-end gap-2"
                    @submit.prevent="saveStatus"
                >
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('admin.tenants.status') }}
                        </span>
                        <select
                            v-model="statusForm.status"
                            class="h-10 rounded-lg border px-3"
                        >
                            <option
                                v-for="(label, value) in statusLabels"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </label>
                    <button
                        type="submit"
                        class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                        :disabled="statusForm.processing"
                    >
                        {{ t('admin.common.save') }}
                    </button>
                    <p
                        v-if="statusForm.errors.status"
                        class="text-sm text-red-600"
                    >
                        {{ statusForm.errors.status }}
                    </p>
                </form>
            </PageSection>

            <PageSection>
                <h2 class="text-sm font-semibold">
                    {{ t('admin.tenant.plan') }}
                </h2>
                <form
                    class="mt-3 flex flex-wrap items-end gap-2"
                    @submit.prevent="savePlan"
                >
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-muted-foreground">
                            {{ t('admin.tenants.plan') }}
                        </span>
                        <select
                            v-model="planForm.plan"
                            class="h-10 rounded-lg border px-3"
                        >
                            <option
                                v-for="plan in plans"
                                :key="plan.slug"
                                :value="plan.slug"
                            >
                                {{ plan.name }} ({{ plan.slug }})
                            </option>
                        </select>
                    </label>
                    <button
                        type="submit"
                        class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                        :disabled="planForm.processing"
                    >
                        {{ t('admin.common.save') }}
                    </button>
                    <p v-if="planForm.errors.plan" class="text-sm text-red-600">
                        {{ planForm.errors.plan }}
                    </p>
                </form>
                <p
                    v-if="tenant.entitlement.addons.length > 0"
                    class="mt-3 text-xs text-muted-foreground"
                >
                    {{ t('admin.tenant.addons') }}:
                    {{ tenant.entitlement.addons.join(', ') }}
                </p>
            </PageSection>

            <PageSection class="lg:col-span-2">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold">
                        {{ t('admin.tenant.modules') }}
                    </h2>
                    <button
                        type="button"
                        class="text-sm underline underline-offset-4"
                        @click="resetModules"
                    >
                        {{ t('admin.tenant.reset_modules') }}
                    </button>
                </div>
                <form
                    class="mt-3 flex flex-col gap-2"
                    @submit.prevent="saveModules"
                >
                    <label
                        v-for="module in modules.installed"
                        :key="module"
                        class="flex items-center gap-3 text-sm"
                    >
                        <input
                            v-model="moduleForm.modules[module]"
                            type="checkbox"
                            class="size-4"
                        />
                        <span class="font-mono">{{ module }}</span>
                    </label>
                    <p
                        v-if="modules.installed.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('admin.tenant.no_modules') }}
                    </p>
                    <div>
                        <button
                            type="submit"
                            class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                            :disabled="moduleForm.processing"
                        >
                            {{ t('admin.common.save') }}
                        </button>
                    </div>
                </form>
            </PageSection>

            <PageSection class="lg:col-span-2">
                <h2 class="text-sm font-semibold">
                    {{ t('admin.tenant.profile') }}
                </h2>
                <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('admin.tenant.company_name') }}
                        </dt>
                        <dd>{{ tenant.profile.company_name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('admin.tenant.tax_number') }}
                        </dt>
                        <dd>{{ tenant.profile.tax_number ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('admin.tenant.contact_email') }}
                        </dt>
                        <dd>{{ tenant.profile.contact_email ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('admin.tenant.phone') }}
                        </dt>
                        <dd>{{ tenant.profile.phone ?? '—' }}</dd>
                    </div>
                </dl>
            </PageSection>
        </div>
    </PageContainer>
</template>
