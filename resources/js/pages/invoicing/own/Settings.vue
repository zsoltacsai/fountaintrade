<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';

type Profile = {
    country_code: string;
    version: string;
    assurance: string;
    performs: string[];
    does_not_perform: string[];
    readiness: { code: string; message: string }[];
} | null;

const props = defineProps<{
    active: boolean;
    activated_at: string | null;
    issuance_enabled: boolean;
    declarations_version: string;
    declarations_approved: boolean;
    declarations: string[];
    profile: Profile;
}>();

const { t } = useI18n();
const activateForm = useForm({
    password: '',
    declarations: [] as string[],
});
const deactivateForm = useForm({ password: '' });

const toggleDeclaration = (key: string, checked: boolean): void => {
    activateForm.declarations = checked
        ? [...activateForm.declarations, key]
        : activateForm.declarations.filter((item) => item !== key);
};

const activate = (): void => {
    activateForm.post('/app/invoicing/own/activate', {
        preserveScroll: true,
        onFinish: () => activateForm.reset('password'),
    });
};

const deactivate = (): void => {
    deactivateForm.post('/app/invoicing/own/deactivate', {
        preserveScroll: true,
        onFinish: () => deactivateForm.reset('password'),
    });
};
</script>

<template>
    <Head :title="t('invoicing-own::own.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <Heading
            :title="t('invoicing-own::own.title')"
            :description="t('invoicing-own::own.description')"
        />

        <p class="text-sm font-medium">
            {{
                t(
                    props.active
                        ? 'invoicing-own::own.status.active'
                        : 'invoicing-own::own.status.inactive',
                )
            }}
        </p>
        <p
            v-if="!props.issuance_enabled"
            class="rounded-md border border-border p-3 text-sm"
        >
            {{ t('invoicing-own::own.status.issuance_off') }}
        </p>
        <p
            v-if="!props.declarations_approved"
            class="rounded-md border border-border p-3 text-sm"
        >
            {{ t('invoicing-own::own.status.declarations_unapproved') }}
        </p>
        <p
            v-if="props.profile === null"
            class="rounded-md border border-border p-3 text-sm"
        >
            {{ t('invoicing-own::own.status.no_profile') }}
        </p>

        <section
            v-if="props.profile !== null"
            class="grid gap-3 rounded-lg border border-border p-4"
        >
            <h2 class="text-lg font-semibold">
                {{ t('invoicing-own::own.profile.heading') }}:
                {{ props.profile.country_code }} {{ props.profile.version }}
            </h2>
            <div>
                <h3 class="text-sm font-semibold">
                    {{ t('invoicing-own::own.profile.performs') }}
                </h3>
                <ul class="list-disc pl-5 text-sm">
                    <li v-for="item in props.profile.performs" :key="item">
                        {{ item }}
                    </li>
                </ul>
            </div>
            <div>
                <h3 class="text-sm font-semibold">
                    {{ t('invoicing-own::own.profile.does_not_perform') }}
                </h3>
                <ul class="list-disc pl-5 text-sm">
                    <li
                        v-for="item in props.profile.does_not_perform"
                        :key="item"
                    >
                        {{ item }}
                    </li>
                </ul>
            </div>
            <div v-if="props.profile.readiness.length > 0">
                <h3 class="text-sm font-semibold">
                    {{ t('invoicing-own::own.profile.readiness') }}
                </h3>
                <ul class="list-disc pl-5 text-sm">
                    <li
                        v-for="issue in props.profile.readiness"
                        :key="issue.code"
                    >
                        {{ issue.message }}
                    </li>
                </ul>
            </div>
        </section>

        <form
            v-if="
                !props.active &&
                props.profile !== null &&
                props.declarations_approved
            "
            class="grid gap-4 rounded-lg border border-border p-4"
            @submit.prevent="activate"
        >
            <h2 class="text-lg font-semibold">
                {{ t('invoicing-own::own.declarations.heading') }}
            </h2>
            <p class="text-xs text-muted-foreground">
                {{
                    t('invoicing-own::own.declarations.version', {
                        version: props.declarations_version,
                    })
                }}
            </p>
            <label
                v-for="key in props.declarations"
                :key="key"
                class="flex items-start gap-2 text-sm"
            >
                <input
                    type="checkbox"
                    class="mt-1"
                    :checked="activateForm.declarations.includes(key)"
                    @change="
                        toggleDeclaration(
                            key,
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                <span>{{
                    t(`invoicing-own::own.declarations.items.${key}`)
                }}</span>
            </label>
            <InputError :message="activateForm.errors.declarations" />
            <div class="grid gap-2">
                <Label for="own-activate-password">
                    {{ t('invoicing-own::own.password') }}
                </Label>
                <Input
                    id="own-activate-password"
                    v-model="activateForm.password"
                    type="password"
                    autocomplete="current-password"
                    required
                />
                <InputError :message="activateForm.errors.password" />
            </div>
            <div>
                <Button type="submit" :disabled="activateForm.processing">
                    {{ t('invoicing-own::own.activate') }}
                </Button>
            </div>
        </form>

        <form
            v-if="props.active"
            class="grid gap-4 rounded-lg border border-border p-4"
            @submit.prevent="deactivate"
        >
            <div class="grid gap-2">
                <Label for="own-deactivate-password">
                    {{ t('invoicing-own::own.password') }}
                </Label>
                <Input
                    id="own-deactivate-password"
                    v-model="deactivateForm.password"
                    type="password"
                    autocomplete="current-password"
                    required
                />
                <InputError :message="deactivateForm.errors.password" />
            </div>
            <div>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="deactivateForm.processing"
                >
                    {{ t('invoicing-own::own.deactivate') }}
                </Button>
            </div>
        </form>
    </div>
</template>
