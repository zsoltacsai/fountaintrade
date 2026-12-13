<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';

defineProps<{
    connections: {
        id: number;
        connector: string;
        name: string;
        status: string;
        mode: string;
        store_name: string | null;
    }[];
    can_manage: boolean;
}>();

const { t } = useI18n();
</script>

<template>
    <Head :title="t('channels::channels.connections.title')" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-6">
        <Heading
            :title="t('channels::channels.connections.title')"
            :description="t('channels::channels.connections.description')"
        />

        <div v-if="can_manage">
            <Button as-child>
                <Link
                    href="/app/channels/connections/create"
                    data-test="connection-add"
                >
                    {{ t('channels::channels.connections.add') }}
                </Link>
            </Button>
        </div>

        <p
            v-if="connections.length === 0"
            class="text-sm"
            data-test="connections-empty"
        >
            {{ t('channels::channels.connections.empty') }}
        </p>

        <table v-else class="w-full text-left text-sm">
            <thead>
                <tr class="border-b">
                    <th class="py-2">
                        {{ t('channels::channels.connections.columns.name') }}
                    </th>
                    <th class="py-2">
                        {{
                            t(
                                'channels::channels.connections.columns.connector',
                            )
                        }}
                    </th>
                    <th class="py-2">
                        {{ t('channels::channels.connections.columns.status') }}
                    </th>
                    <th class="py-2">
                        {{ t('channels::channels.connections.columns.mode') }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="connection in connections"
                    :key="connection.id"
                    class="border-b"
                >
                    <td class="py-2">
                        <Link
                            :href="`/app/channels/connections/${connection.id}`"
                            class="underline"
                        >
                            {{ connection.name }}
                        </Link>
                    </td>
                    <td class="py-2">{{ connection.connector }}</td>
                    <td class="py-2">
                        {{
                            t(
                                `channels::channels.connections.status.${connection.status}`,
                            )
                        }}
                    </td>
                    <td class="py-2">
                        {{
                            t(
                                `channels::channels.connections.mode.${connection.mode}`,
                            )
                        }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
