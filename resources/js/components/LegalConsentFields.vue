<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import { privacy as privacyRoute, terms as termsRoute } from '@/routes';

const terms = defineModel<boolean>('terms', { required: true });
const privacy = defineModel<boolean>('privacy', { required: true });

defineProps<{
    versions: {
        terms: string;
        privacy: string;
    };
    termsError?: string;
    privacyError?: string;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="grid gap-4">
        <div class="grid gap-1.5">
            <Label
                for="terms_accepted"
                class="flex items-start gap-3 leading-snug"
            >
                <Checkbox
                    id="terms_accepted"
                    :model-value="terms"
                    data-test="invitation-terms-accepted"
                    @update:model-value="(value) => (terms = value === true)"
                />
                <span>{{
                    t('core::invitations.accept.terms_accepted', {
                        version: versions.terms,
                    })
                }}</span>
            </Label>
            <p class="ps-7 text-xs text-muted-foreground">
                <a
                    :href="termsRoute().url"
                    target="_blank"
                    rel="noopener"
                    class="underline underline-offset-4"
                    >{{ t('core::registration.documents.terms') }}</a
                >
            </p>
            <InputError :message="termsError" />
        </div>

        <div class="grid gap-1.5">
            <Label
                for="privacy_accepted"
                class="flex items-start gap-3 leading-snug"
            >
                <Checkbox
                    id="privacy_accepted"
                    :model-value="privacy"
                    data-test="invitation-privacy-accepted"
                    @update:model-value="(value) => (privacy = value === true)"
                />
                <span>{{
                    t('core::invitations.accept.privacy_accepted', {
                        version: versions.privacy,
                    })
                }}</span>
            </Label>
            <p class="ps-7 text-xs text-muted-foreground">
                <a
                    :href="privacyRoute().url"
                    target="_blank"
                    rel="noopener"
                    class="underline underline-offset-4"
                    >{{ t('core::registration.documents.privacy') }}</a
                >
            </p>
            <InputError :message="privacyError" />
        </div>
    </div>
</template>
