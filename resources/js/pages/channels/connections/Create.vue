<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';

const props = defineProps<{
    connectors: { key: string; credential_fields: string[] }[];
}>();

const { t } = useI18n();

const form = useForm({
    connector: props.connectors[0]?.key ?? '',
    name: '',
    base_url: '',
});

const submit = () => form.post('/app/channels/connections');
</script>

<template>
    <Head :title="t('channels::channels.connections.create.title')" />

    <PageContainer width="xl">
        <Heading :title="t('channels::channels.connections.create.title')" />

        <p
            v-if="connectors.length === 0"
            class="text-sm"
            data-test="no-connectors"
        >
            {{ t('channels::channels.connections.no_connectors') }}
        </p>

        <PageSection
            as="form"
            v-else
            class="flex flex-col gap-4"
            @submit.prevent="submit"
        >
            <div class="grid gap-2">
                <Label for="connector">{{
                    t('channels::channels.connections.create.connector')
                }}</Label>
                <select
                    id="connector"
                    v-model="form.connector"
                    class="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    <option
                        v-for="connector in connectors"
                        :key="connector.key"
                        :value="connector.key"
                    >
                        {{ connector.key }}
                    </option>
                </select>
            </div>
            <div class="grid gap-2">
                <Label for="name">{{
                    t('channels::channels.connections.create.name')
                }}</Label>
                <Input id="name" v-model="form.name" maxlength="120" required />
                <p v-if="form.errors.name" class="text-sm text-destructive">
                    {{ form.errors.name }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="base_url">{{
                    t('channels::channels.connections.create.base_url')
                }}</Label>
                <Input
                    id="base_url"
                    v-model="form.base_url"
                    type="url"
                    placeholder="https://"
                    required
                />
                <p class="text-xs text-muted-foreground">
                    {{
                        t('channels::channels.connections.create.base_url_hint')
                    }}
                </p>
                <p
                    v-if="form.errors.base_url"
                    class="text-sm text-destructive"
                    data-test="base-url-error"
                >
                    {{ form.errors.base_url }}
                </p>
            </div>
            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                    {{ t('channels::channels.connections.create.submit') }}
                </Button>
                <Link
                    href="/app/channels/connections"
                    class="text-sm underline"
                >
                    {{ t('channels::channels.connections.back') }}
                </Link>
            </div>
        </PageSection>
    </PageContainer>
</template>
