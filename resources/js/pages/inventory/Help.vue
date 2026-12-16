<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { index as locationsIndex } from '@/routes/inventory/locations';
import { index as stockIndex } from '@/routes/inventory/stock';
import PageContainer from '@/components/PageContainer.vue';

const { t } = useI18n();
</script>

<template>
    <Head :title="t('inventory::inventory.help.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('inventory::inventory.help.title')"
            :description="t('inventory::inventory.help.description')"
        />

        <div class="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" as-child>
                <Link :href="locationsIndex()" data-test="help-locations-link">
                    {{ t('inventory::inventory.help.open_locations') }}
                </Link>
            </Button>
            <Button variant="outline" size="sm" as-child>
                <Link :href="stockIndex()" data-test="help-stock-link">
                    {{ t('inventory::inventory.help.open_stock') }}
                </Link>
            </Button>
        </div>

        <section class="flex flex-col gap-2">
            <h2 class="text-section-title">
                {{
                    t(
                        'inventory::inventory.help.sections.getting_started.title',
                    )
                }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.getting_started.p1') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.getting_started.p2') }}
            </p>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="text-section-title">
                {{ t('inventory::inventory.help.sections.locations.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.locations.p1') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.locations.p2') }}
            </p>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="text-section-title">
                {{ t('inventory::inventory.help.sections.movements.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.movements.p1') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.movements.p2') }}
            </p>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="text-section-title">
                {{ t('inventory::inventory.help.sections.quantities.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.quantities.p1') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.quantities.p2') }}
            </p>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="text-section-title">
                {{ t('inventory::inventory.help.sections.permissions.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.permissions.p1') }}
            </p>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="text-section-title">
                {{
                    t(
                        'inventory::inventory.help.sections.troubleshooting.title',
                    )
                }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.troubleshooting.p1') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.troubleshooting.p2') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('inventory::inventory.help.sections.troubleshooting.p3') }}
            </p>
        </section>
    </PageContainer>
</template>
