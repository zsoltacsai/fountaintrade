<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PostalCityChoices from '@/components/PostalCityChoices.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useDefaultCountry } from '@/composables/useDefaultCountry';
import { useI18n } from '@/composables/useI18n';
import { usePostalCityAutofill } from '@/composables/usePostalCityAutofill';
import { help as helpRoute } from '@/routes/inventory';
import {
    destroy as destroyLocation,
    store as storeLocation,
    update as updateLocation,
} from '@/routes/inventory/locations';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';

type LocationItem = {
    id: number;
    code: string;
    name: string;
    address_line1: string | null;
    address_line2: string | null;
    city: string | null;
    postal_code: string | null;
    active: boolean;
    updated_at: string | null;
};

const props = defineProps<{
    locations: LocationItem[];
    canManage: boolean;
}>();

const { t } = useI18n();

const editingId = ref<number | null>(null);

const createForm = useForm({
    code: '',
    name: '',
    address_line1: '',
    address_line2: '',
    city: '',
    postal_code: '',
    active: true,
});

const editForm = useForm({
    code: '',
    name: '',
    address_line1: '',
    address_line2: '',
    city: '',
    postal_code: '',
    active: true,
});

const defaultCountry = useDefaultCountry();

const createAutofill = usePostalCityAutofill({
    country: () => defaultCountry.value,
    postalCode: () => createForm.postal_code,
    city: () => createForm.city,
    setCity: (value) => {
        createForm.city = value;
    },
});

const editAutofill = usePostalCityAutofill({
    country: () => defaultCountry.value,
    postalCode: () => editForm.postal_code,
    city: () => editForm.city,
    setCity: (value) => {
        editForm.city = value;
    },
});

const submitCreate = (): void => {
    createForm.post(storeLocation.url(), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                'code',
                'name',
                'address_line1',
                'address_line2',
                'city',
                'postal_code',
            );
        },
    });
};

const startEdit = (location: LocationItem): void => {
    editingId.value = location.id;
    editForm.clearErrors();
    editForm.code = location.code;
    editForm.name = location.name;
    editForm.address_line1 = location.address_line1 ?? '';
    editForm.address_line2 = location.address_line2 ?? '';
    editForm.city = location.city ?? '';
    editForm.postal_code = location.postal_code ?? '';
    editForm.active = location.active;
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.put(updateLocation.url(editingId.value), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const removeLocation = (location: LocationItem): void => {
    if (
        !window.confirm(
            t('inventory::inventory.locations.delete_confirm', {
                name: location.name,
            }),
        )
    ) {
        return;
    }

    router.delete(destroyLocation.url(location.id), { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('inventory::inventory.locations.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('inventory::inventory.locations.title')"
            :description="t('inventory::inventory.locations.description')"
        />

        <ActionLinkBar>
            <ActionLink :href="helpRoute().url" data-test="locations-help-link">
                {{ t('inventory::inventory.help.nav') }}
            </ActionLink>
        </ActionLinkBar>

        <PageSection
            as="form"
            v-if="canManage && editingId === null"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="submitCreate"
        >
            <div class="grid gap-2">
                <Label for="location-code">{{
                    t('inventory::inventory.locations.form.code')
                }}</Label>
                <Input
                    id="location-code"
                    data-test="location-code"
                    v-model="createForm.code"
                    required
                    :placeholder="
                        t(
                            'inventory::inventory.locations.form.code_placeholder',
                        )
                    "
                />
                <InputError :message="createForm.errors.code" />
            </div>

            <div class="grid gap-2">
                <Label for="location-name">{{
                    t('inventory::inventory.locations.form.name')
                }}</Label>
                <Input
                    id="location-name"
                    data-test="location-name"
                    v-model="createForm.name"
                    required
                    :placeholder="
                        t(
                            'inventory::inventory.locations.form.name_placeholder',
                        )
                    "
                />
                <InputError :message="createForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="location-address-line1">{{
                    t('inventory::inventory.locations.form.address_line1')
                }}</Label>
                <Input
                    id="location-address-line1"
                    v-model="createForm.address_line1"
                    :placeholder="
                        t(
                            'inventory::inventory.locations.form.address_line1_placeholder',
                        )
                    "
                />
                <InputError :message="createForm.errors.address_line1" />
            </div>

            <div class="grid gap-2">
                <Label for="location-address-line2">{{
                    t('inventory::inventory.locations.form.address_line2')
                }}</Label>
                <Input
                    id="location-address-line2"
                    v-model="createForm.address_line2"
                />
                <InputError :message="createForm.errors.address_line2" />
            </div>

            <div class="grid gap-2">
                <Label for="location-city">{{
                    t('inventory::inventory.locations.form.city')
                }}</Label>
                <Input id="location-city" v-model="createForm.city" />
                <PostalCityChoices
                    :candidates="createAutofill.candidates.value"
                    @choose="createAutofill.choose"
                />
                <InputError :message="createForm.errors.city" />
            </div>

            <div class="grid gap-2">
                <Label for="location-postal-code">{{
                    t('inventory::inventory.locations.form.postal_code')
                }}</Label>
                <Input
                    id="location-postal-code"
                    v-model="createForm.postal_code"
                />
                <InputError :message="createForm.errors.postal_code" />
            </div>

            <div class="grid gap-1">
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="createForm.active"
                        type="checkbox"
                        class="size-4 rounded border-input"
                    />
                    {{ t('inventory::inventory.locations.form.active') }}
                </label>
                <p class="text-xs text-muted-foreground">
                    {{ t('inventory::inventory.locations.form.active_help') }}
                </p>
            </div>

            <div class="flex items-end justify-end">
                <Button
                    type="submit"
                    data-test="location-submit"
                    :disabled="createForm.processing"
                >
                    <Spinner v-if="createForm.processing" />
                    {{ t('inventory::inventory.locations.form.create') }}
                </Button>
            </div>
        </PageSection>

        <PageSection
            as="form"
            tone="editing"
            v-if="canManage && editingId !== null"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="submitEdit"
        >
            <div class="grid gap-2">
                <Label for="edit-location-code">{{
                    t('inventory::inventory.locations.form.code')
                }}</Label>
                <Input
                    id="edit-location-code"
                    v-model="editForm.code"
                    required
                />
                <InputError :message="editForm.errors.code" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-location-name">{{
                    t('inventory::inventory.locations.form.name')
                }}</Label>
                <Input
                    id="edit-location-name"
                    v-model="editForm.name"
                    required
                />
                <InputError :message="editForm.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-location-address-line1">{{
                    t('inventory::inventory.locations.form.address_line1')
                }}</Label>
                <Input
                    id="edit-location-address-line1"
                    v-model="editForm.address_line1"
                />
                <InputError :message="editForm.errors.address_line1" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-location-address-line2">{{
                    t('inventory::inventory.locations.form.address_line2')
                }}</Label>
                <Input
                    id="edit-location-address-line2"
                    v-model="editForm.address_line2"
                />
                <InputError :message="editForm.errors.address_line2" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-location-city">{{
                    t('inventory::inventory.locations.form.city')
                }}</Label>
                <Input id="edit-location-city" v-model="editForm.city" />
                <PostalCityChoices
                    :candidates="editAutofill.candidates.value"
                    @choose="editAutofill.choose"
                />
                <InputError :message="editForm.errors.city" />
            </div>

            <div class="grid gap-2">
                <Label for="edit-location-postal-code">{{
                    t('inventory::inventory.locations.form.postal_code')
                }}</Label>
                <Input
                    id="edit-location-postal-code"
                    v-model="editForm.postal_code"
                />
                <InputError :message="editForm.errors.postal_code" />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="editForm.active"
                    type="checkbox"
                    class="size-4 rounded border-input"
                />
                {{ t('inventory::inventory.locations.form.active') }}
            </label>

            <div class="flex items-end justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="editForm.processing"
                    @click="cancelEdit"
                >
                    {{ t('inventory::inventory.locations.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('inventory::inventory.locations.form.update') }}
                </Button>
            </div>
        </PageSection>

        <PageSection as="div" flush>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="font-medium">
                            {{ t('inventory::inventory.locations.form.code') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('inventory::inventory.locations.form.name') }}
                        </TableHead>
                        <TableHead class="font-medium">
                            {{ t('inventory::inventory.locations.form.city') }}
                        </TableHead>
                        <TableHead class="text-right font-medium"></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="location in locations" :key="location.id">
                        <TableCell class="font-mono text-xs">
                            {{ location.code }}
                        </TableCell>
                        <TableCell>
                            <div class="font-medium">{{ location.name }}</div>
                            <div
                                v-if="location.address_line1"
                                class="text-xs text-muted-foreground"
                            >
                                {{ location.address_line1 }}
                            </div>
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ location.city ?? '' }}
                        </TableCell>
                        <TableCell class="text-right">
                            <div class="flex items-center justify-end gap-2">
                                <span
                                    v-if="!location.active"
                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900"
                                >
                                    {{
                                        t(
                                            'inventory::inventory.locations.inactive',
                                        )
                                    }}
                                </span>
                                <template v-if="canManage">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEdit(location)"
                                    >
                                        {{
                                            t(
                                                'inventory::inventory.locations.form.edit',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        :disabled="location.active"
                                        @click="removeLocation(location)"
                                    >
                                        {{
                                            t(
                                                'inventory::inventory.locations.form.delete',
                                            )
                                        }}
                                    </Button>
                                </template>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="locations.length === 0">
                        <TableCell
                            colspan="4"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('inventory::inventory.locations.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>
    </PageContainer>
</template>
