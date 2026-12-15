<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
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

        <div
            v-else
            class="overflow-hidden rounded-xl border bg-card shadow-card"
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {{
                                t('channels::channels.connections.columns.name')
                            }}
                        </TableHead>
                        <TableHead>
                            {{
                                t(
                                    'channels::channels.connections.columns.connector',
                                )
                            }}
                        </TableHead>
                        <TableHead>
                            {{
                                t(
                                    'channels::channels.connections.columns.status',
                                )
                            }}
                        </TableHead>
                        <TableHead>
                            {{
                                t('channels::channels.connections.columns.mode')
                            }}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="connection in connections"
                        :key="connection.id"
                    >
                        <TableCell>
                            <Link
                                :href="`/app/channels/connections/${connection.id}`"
                                class="underline"
                            >
                                {{ connection.name }}
                            </Link>
                        </TableCell>
                        <TableCell>{{ connection.connector }}</TableCell>
                        <TableCell>
                            {{
                                t(
                                    `channels::channels.connections.status.${connection.status}`,
                                )
                            }}
                        </TableCell>
                        <TableCell>
                            {{
                                t(
                                    `channels::channels.connections.mode.${connection.mode}`,
                                )
                            }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
