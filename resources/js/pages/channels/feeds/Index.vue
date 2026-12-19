<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useI18n } from '@/composables/useI18n';

type FeedProfile = {
    id: number;
    name: string;
    format: string;
    locale: string;
    currency_code: string;
    only_in_stock: boolean;
    enabled: boolean;
    scope: string;
    shipping_delay_days: number | null;
    additional_image_template: string | null;
    additional_image_count: number;
    token_rotated_at: string | null;
};

const FLASH_KEY = 'feed_url';
const FLASH_STOCK_KEY = 'feed_stock_url';

const props = defineProps<{
    profiles: FeedProfile[];
    can_manage: boolean;
    limit: number;
}>();

const { t } = useI18n();
const page = usePage();

const revealedUrl = ref<string | null>(null);
const revealedStockUrl = ref<string | null>(null);
const copiedValue = ref<string | null>(null);

const copyUrl = async (value: string) => {
    try {
        await navigator.clipboard.writeText(value);
        copiedValue.value = value;
    } catch {
        copiedValue.value = null;
    }
};

const hasPepita = computed(() =>
    props.profiles.some((profile) => profile.format === 'pepita_xml'),
);
const reveal = (value: unknown, stock: unknown) => {
    if (typeof value === 'string' && value !== '') {
        revealedUrl.value = value;
        revealedStockUrl.value =
            typeof stock === 'string' && stock !== '' ? stock : null;
        copiedValue.value = null;
    }
};

let stopListening: (() => void) | undefined;

onMounted(() => {
    stopListening = router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash as
            | Record<string, unknown>
            | undefined;

        reveal(flash?.[FLASH_KEY], flash?.[FLASH_STOCK_KEY]);
    });

    const current = page.flash as Record<string, unknown> | undefined;

    reveal(current?.[FLASH_KEY], current?.[FLASH_STOCK_KEY]);
});

onUnmounted(() => {
    stopListening?.();
    revealedUrl.value = null;
    revealedStockUrl.value = null;
});

const feedError = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined;

    return errors?.feeds ?? null;
});

const canCreate = computed(
    () => props.can_manage && props.profiles.length < props.limit,
);

const createForm = useForm({
    name: '',
    locale: 'hu',
    currency_code: 'HUF',
    link_template: '',
    image_template: '',
    only_in_stock: false,
    scope: 'all',
    format: 'google_merchant',
    default_brand: '',
    shipping_delay_days: '',
    additional_image_template: '',
    additional_image_count: '0',
});

const submit = () =>
    createForm.post('/app/channels/feeds', {
        preserveScroll: true,
        onSuccess: () => createForm.reset(),
    });

const rotate = (profile: FeedProfile) => {
    if (window.confirm(t('channels-feeds::feeds.actions.confirm_rotate'))) {
        router.post(`/app/channels/feeds/${profile.id}/rotate`);
    }
};

const toggle = (profile: FeedProfile) =>
    router.post(
        `/app/channels/feeds/${profile.id}/${profile.enabled ? 'disable' : 'enable'}`,
    );

const destroy = (profile: FeedProfile) => {
    if (window.confirm(t('channels-feeds::feeds.actions.confirm_delete'))) {
        router.delete(`/app/channels/feeds/${profile.id}`);
    }
};
</script>

<template>
    <Head :title="t('channels-feeds::feeds.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="t('channels-feeds::feeds.title')"
            :description="t('channels-feeds::feeds.description')"
        />

        <PageSection
            v-if="revealedUrl"
            as="div"
            class="flex flex-col gap-2"
            data-test="feed-url-revealed"
        >
            <p class="text-sm font-medium">
                {{ t('channels-feeds::feeds.revealed.title') }}
            </p>
            <code
                class="rounded-md bg-muted p-2 text-sm break-all"
                data-test="feed-url"
                >{{ revealedUrl }}</code
            >
            <template v-if="revealedStockUrl">
                <p class="text-sm font-medium">
                    {{ t('channels-feeds::feeds.revealed.stock_title') }}
                </p>
                <code
                    class="rounded-md bg-muted p-2 text-sm break-all"
                    data-test="feed-stock-url"
                    >{{ revealedStockUrl }}</code
                >
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="feed-stock-url-copy"
                        @click="copyUrl(revealedStockUrl)"
                    >
                        {{
                            t(
                                copiedValue === revealedStockUrl
                                    ? 'channels-feeds::feeds.revealed.copied'
                                    : 'channels-feeds::feeds.revealed.copy',
                            )
                        }}
                    </Button>
                </div>
            </template>
            <p class="text-sm text-muted-foreground">
                {{ t('channels-feeds::feeds.revealed.warning') }}
            </p>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    data-test="feed-url-copy"
                    @click="copyUrl(revealedUrl)"
                >
                    {{
                        t(
                            copiedValue === revealedUrl
                                ? 'channels-feeds::feeds.revealed.copied'
                                : 'channels-feeds::feeds.revealed.copy',
                        )
                    }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    data-test="feed-url-dismiss"
                    @click="
                        revealedUrl = null;
                        revealedStockUrl = null;
                    "
                >
                    {{ t('channels-feeds::feeds.revealed.dismiss') }}
                </Button>
            </div>
        </PageSection>

        <PageSection v-if="hasPepita" as="div" data-test="pepita-unvalidated">
            <p class="text-sm text-muted-foreground">
                {{ t('channels-feeds::feeds.pepita.unvalidated') }}
            </p>
        </PageSection>

        <p v-if="profiles.length === 0" class="text-sm" data-test="feeds-empty">
            {{ t('channels-feeds::feeds.empty') }}
        </p>

        <PageSection as="div" flush v-else>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{
                            t('channels-feeds::feeds.columns.name')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.columns.format')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.columns.language')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.columns.currency')
                        }}</TableHead>
                        <TableHead>{{
                            t('channels-feeds::feeds.columns.status')
                        }}</TableHead>
                        <TableHead v-if="can_manage">{{
                            t('channels-feeds::feeds.columns.actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="profile in profiles"
                        :key="profile.id"
                        data-test="feed-row"
                    >
                        <TableCell>{{ profile.name }}</TableCell>
                        <TableCell>{{
                            t(`channels-feeds::feeds.format.${profile.format}`)
                        }}</TableCell>
                        <TableCell>{{
                            t(`channels-feeds::feeds.locales.${profile.locale}`)
                        }}</TableCell>
                        <TableCell>{{ profile.currency_code }}</TableCell>
                        <TableCell>{{
                            t(
                                profile.enabled
                                    ? 'channels-feeds::feeds.status.enabled'
                                    : 'channels-feeds::feeds.status.disabled',
                            )
                        }}</TableCell>
                        <TableCell
                            v-if="can_manage"
                            class="flex flex-wrap gap-2"
                        >
                            <Button as-child variant="outline" size="sm">
                                <Link
                                    :href="`/app/channels/feeds/${profile.id}/products`"
                                    data-test="feed-products"
                                >
                                    {{
                                        t('channels-feeds::feeds.products.open')
                                    }}
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                data-test="feed-rotate"
                                @click="rotate(profile)"
                            >
                                {{ t('channels-feeds::feeds.actions.rotate') }}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                data-test="feed-toggle"
                                @click="toggle(profile)"
                            >
                                {{
                                    t(
                                        profile.enabled
                                            ? 'channels-feeds::feeds.actions.disable'
                                            : 'channels-feeds::feeds.actions.enable',
                                    )
                                }}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                data-test="feed-delete"
                                @click="destroy(profile)"
                            >
                                {{ t('channels-feeds::feeds.actions.delete') }}
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </PageSection>

        <PageSection
            v-if="canCreate"
            as="form"
            class="flex flex-col gap-4"
            data-test="feed-create"
            @submit.prevent="submit"
        >
            <h2 class="text-base font-medium">
                {{ t('channels-feeds::feeds.create.title') }}
            </h2>
            <div class="grid gap-2">
                <Label for="feed-name">{{
                    t('channels-feeds::feeds.create.name')
                }}</Label>
                <Input
                    id="feed-name"
                    v-model="createForm.name"
                    maxlength="120"
                    required
                />
                <p
                    v-if="createForm.errors.name"
                    class="text-sm text-destructive"
                >
                    {{ createForm.errors.name }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="feed-locale">{{
                    t('channels-feeds::feeds.create.locale')
                }}</Label>
                <select
                    id="feed-locale"
                    v-model="createForm.locale"
                    class="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    <option value="hu">
                        {{ t('channels-feeds::feeds.locales.hu') }}
                    </option>
                    <option value="en">
                        {{ t('channels-feeds::feeds.locales.en') }}
                    </option>
                </select>
            </div>
            <div class="grid gap-2">
                <Label for="feed-currency">{{
                    t('channels-feeds::feeds.create.currency')
                }}</Label>
                <Input
                    id="feed-currency"
                    v-model="createForm.currency_code"
                    maxlength="3"
                    required
                />
            </div>
            <div class="grid gap-2">
                <Label for="feed-link">{{
                    t('channels-feeds::feeds.create.link_template')
                }}</Label>
                <Input
                    id="feed-link"
                    v-model="createForm.link_template"
                    type="url"
                    maxlength="500"
                    required
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('channels-feeds::feeds.create.link_hint') }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="feed-image">{{
                    t('channels-feeds::feeds.create.image_template')
                }}</Label>
                <Input
                    id="feed-image"
                    v-model="createForm.image_template"
                    type="url"
                    maxlength="500"
                    required
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('channels-feeds::feeds.create.image_hint') }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="feed-format">{{
                    t('channels-feeds::feeds.create.format')
                }}</Label>
                <select
                    id="feed-format"
                    v-model="createForm.format"
                    class="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    <option value="google_merchant">
                        {{ t('channels-feeds::feeds.format.google_merchant') }}
                    </option>
                    <option value="meta_csv">
                        {{ t('channels-feeds::feeds.format.meta_csv') }}
                    </option>
                    <option value="pepita_xml">
                        {{ t('channels-feeds::feeds.format.pepita_xml') }}
                    </option>
                </select>
            </div>
            <div v-if="createForm.format === 'meta_csv'" class="grid gap-2">
                <Label for="feed-brand">{{
                    t('channels-feeds::feeds.create.default_brand')
                }}</Label>
                <Input
                    id="feed-brand"
                    v-model="createForm.default_brand"
                    maxlength="100"
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('channels-feeds::feeds.create.default_brand_hint') }}
                </p>
            </div>
            <template v-if="createForm.format !== 'meta_csv'">
                <div class="grid gap-2">
                    <Label for="feed-extra-images">{{
                        t(
                            'channels-feeds::feeds.create.additional_image_template',
                        )
                    }}</Label>
                    <Input
                        id="feed-extra-images"
                        v-model="createForm.additional_image_template"
                        maxlength="500"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'channels-feeds::feeds.create.additional_image_hint',
                            )
                        }}
                    </p>
                </div>
                <div class="grid gap-2">
                    <Label for="feed-extra-count">{{
                        t('channels-feeds::feeds.create.additional_image_count')
                    }}</Label>
                    <Input
                        id="feed-extra-count"
                        v-model="createForm.additional_image_count"
                        type="number"
                        min="0"
                        max="9"
                    />
                </div>
            </template>
            <template v-if="createForm.format === 'pepita_xml'">
                <div class="grid gap-2">
                    <Label for="feed-delay">{{
                        t('channels-feeds::feeds.create.shipping_delay_days')
                    }}</Label>
                    <Input
                        id="feed-delay"
                        v-model="createForm.shipping_delay_days"
                        type="number"
                        min="0"
                        max="365"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'channels-feeds::feeds.create.shipping_delay_hint',
                            )
                        }}
                    </p>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ t('channels-feeds::feeds.pepita.unvalidated') }}
                </p>
            </template>
            <div class="grid gap-2">
                <Label for="feed-scope">{{
                    t('channels-feeds::feeds.create.scope')
                }}</Label>
                <select
                    id="feed-scope"
                    v-model="createForm.scope"
                    class="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    <option value="all">
                        {{ t('channels-feeds::feeds.scope.all') }}
                    </option>
                    <option value="selected">
                        {{ t('channels-feeds::feeds.scope.selected') }}
                    </option>
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="createForm.only_in_stock" type="checkbox" />
                {{ t('channels-feeds::feeds.create.only_in_stock') }}
            </label>
            <p
                v-if="feedError"
                class="text-sm text-destructive"
                data-test="feed-error"
            >
                {{ feedError }}
            </p>
            <div>
                <Button type="submit" :disabled="createForm.processing">
                    {{ t('channels-feeds::feeds.create.submit') }}
                </Button>
            </div>
        </PageSection>

        <p class="text-xs text-muted-foreground">
            {{ t('channels-feeds::feeds.limit', { limit: limit }) }}
        </p>

        <Link href="/app/channels" class="text-sm underline">
            {{ t('channels-feeds::feeds.back') }}
        </Link>
    </PageContainer>
</template>
