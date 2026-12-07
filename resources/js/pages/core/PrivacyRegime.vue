<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import { show as tenantSettings } from '@/routes/core/tenant-settings';

type Regime = {
    key: string;
    name: string;
    summary: string;
    country_code: string;
    us_state: string | null;
    laws: string[];
    state_law: string | null;
    state_law_verified: boolean;
    authority: { name: string; url: string };
    request_deadline_days: number;
    request_extension_days: number;
    breach_notice_hours: number | null;
    consent_model: 'opt_in' | 'opt_out';
    honors_gpc: boolean;
    requires_sale_opt_out: boolean;
    transfer_mechanism: 'scc' | 'uk_addendum' | 'contractual_terms';
    accounting_retention_years: number;
    accounting_retention_verified: boolean;
    dpa_annex: string;
};

defineProps<{
    regime: Regime;
    reviewed: boolean;
}>();

const { t, formatNumber } = useI18n();

const unit = (value: number, unit: 'day' | 'hour' | 'year'): string =>
    formatNumber(value, { style: 'unit', unit, unitDisplay: 'long' });
</script>

<template>
    <Head :title="t('core::privacy.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <Heading
            :title="t('core::privacy.title')"
            :description="t('core::privacy.description')"
        />

        <p
            v-if="!reviewed"
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
            data-test="privacy-draft-notice"
        >
            {{ t('core::privacy.draft_notice') }}
        </p>

        <section
            class="flex flex-col gap-3 rounded-lg border border-border p-4"
            data-test="privacy-regime-basis"
        >
            <h3 class="font-medium">{{ regime.name }}</h3>
            <p class="text-sm text-muted-foreground">{{ regime.summary }}</p>
            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('core::privacy.basis.country') }}
                    </dt>
                    <dd>{{ regime.country_code }}</dd>
                </div>
                <div v-if="regime.us_state">
                    <dt class="text-muted-foreground">
                        {{ t('core::privacy.basis.state') }}
                    </dt>
                    <dd>{{ regime.us_state }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('core::privacy.basis.laws') }}
                    </dt>
                    <dd>{{ regime.laws.join(', ') }}</dd>
                </div>
                <div v-if="regime.state_law">
                    <dt class="text-muted-foreground">
                        {{ t('core::privacy.basis.state_law') }}
                    </dt>
                    <dd>
                        {{ regime.state_law }}
                        <span
                            v-if="!regime.state_law_verified"
                            class="text-xs text-muted-foreground"
                            data-test="privacy-state-law-unverified"
                        >
                            ({{ t('core::privacy.state_law_unverified') }})
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('core::privacy.basis.authority') }}
                    </dt>
                    <dd>
                        <a
                            :href="regime.authority.url"
                            class="underline"
                            rel="noopener noreferrer"
                            target="_blank"
                        >
                            {{ regime.authority.name }}
                        </a>
                    </dd>
                </div>
            </dl>
        </section>

        <section
            class="flex flex-col gap-2 rounded-lg border border-border p-4 text-sm"
            data-test="privacy-regime-duties"
        >
            <h3 class="font-medium">{{ t('core::privacy.duties.title') }}</h3>
            <p>
                <span class="text-muted-foreground">
                    {{ t('core::privacy.duties.requests') }}:
                </span>
                {{
                    t('core::privacy.duties.requests_value', {
                        days: unit(regime.request_deadline_days, 'day'),
                        extension: unit(regime.request_extension_days, 'day'),
                    })
                }}
            </p>
            <p>
                <span class="text-muted-foreground">
                    {{ t('core::privacy.duties.breach') }}:
                </span>
                {{
                    regime.breach_notice_hours === null
                        ? t('core::privacy.duties.breach_none')
                        : t('core::privacy.duties.breach_value', {
                              hours: unit(regime.breach_notice_hours, 'hour'),
                          })
                }}
            </p>
            <p>
                <span class="text-muted-foreground">
                    {{ t('core::privacy.duties.retention') }}:
                </span>
                {{
                    t('core::privacy.duties.retention_value', {
                        years: unit(regime.accounting_retention_years, 'year'),
                    })
                }}
            </p>
            <p
                v-if="!regime.accounting_retention_verified"
                class="text-xs text-muted-foreground"
                data-test="privacy-retention-unverified"
            >
                {{ t('core::privacy.retention_unverified') }}
            </p>
        </section>

        <section
            class="flex flex-col gap-2 rounded-lg border border-border p-4 text-sm"
            data-test="privacy-regime-consent"
        >
            <h3 class="font-medium">{{ t('core::privacy.consent.title') }}</h3>
            <p v-if="regime.consent_model === 'opt_in'">
                {{ t('core::privacy.consent.opt_in') }}
            </p>
            <p v-else>{{ t('core::privacy.consent.opt_out') }}</p>
            <p v-if="regime.honors_gpc">
                {{ t('core::privacy.consent.gpc') }}
            </p>
            <p v-if="regime.requires_sale_opt_out">
                {{ t('core::privacy.consent.sale_opt_out') }}
            </p>
        </section>

        <section
            class="flex flex-col gap-2 rounded-lg border border-border p-4 text-sm"
            data-test="privacy-regime-transfers"
        >
            <h3 class="font-medium">
                {{ t('core::privacy.transfers.title') }}
            </h3>
            <p v-if="regime.transfer_mechanism === 'scc'">
                {{ t('core::privacy.transfers.scc') }}
            </p>
            <p v-else-if="regime.transfer_mechanism === 'uk_addendum'">
                {{ t('core::privacy.transfers.uk_addendum') }}
            </p>
            <p v-else>{{ t('core::privacy.transfers.contractual_terms') }}</p>
            <p class="text-muted-foreground">
                {{
                    t('core::privacy.transfers.annex', {
                        annex: regime.dpa_annex.toUpperCase(),
                    })
                }}
            </p>
        </section>

        <div>
            <Link
                :href="tenantSettings.url()"
                class="text-sm underline"
                data-test="privacy-back"
            >
                {{ t('core::tenant-settings.title') }}
            </Link>
        </div>
    </div>
</template>
