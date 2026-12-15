<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';
import { useI18n } from '@/composables/useI18n';

defineOptions({
    layout: {
        title: 'auth.verify.title',
        description: 'auth.verify.description',
    },
});

const props = defineProps<{
    status?: string;
    expiresAt?: string | null;
}>();

const { t } = useI18n();

const deadline = computed<string | null>(() =>
    props.expiresAt
        ? new Intl.DateTimeFormat(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(props.expiresAt))
        : null,
);
</script>

<template>
    <Head :title="t('auth.verify.title')" />

    <div
        v-if="status === 'verification-link-sent'"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ t('auth.verify.sent') }}
    </div>

    <p
        v-if="deadline"
        class="mb-4 text-center text-sm text-muted-foreground"
        data-test="verify-deadline"
    >
        {{ t('auth.verify.deadline', { datetime: deadline }) }}
    </p>

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            {{ t('auth.verify.resend') }}
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            {{ t('common.logout') }}
        </TextLink>
    </Form>
</template>
