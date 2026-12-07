import { useI18n } from '@/composables/useI18n';

export function useBillingLabels() {
    const { t } = useI18n();

    function statusLabel(status: string): string {
        switch (status) {
            case 'trialing':
                return t('billing::billing.status.trialing');
            case 'active':
                return t('billing::billing.status.active');
            case 'past_due':
                return t('billing::billing.status.past_due');
            case 'suspended':
                return t('billing::billing.status.suspended');
            default:
                return t('billing::billing.status.canceled');
        }
    }

    function modeLabel(mode: string): string {
        switch (mode) {
            case 'trial':
                return t('billing::billing.mode.trial');
            case 'paid':
                return t('billing::billing.mode.paid');
            default:
                return t('billing::billing.mode.comped');
        }
    }

    function eventLabel(event: string): string {
        switch (event) {
            case 'subscription_granted':
                return t('billing::billing.admin.timeline.granted');
            case 'subscription_trial_started':
                return t('billing::billing.admin.timeline.trial_started');
            case 'subscription_trial_expired':
                return t('billing::billing.admin.timeline.trial_expired');
            case 'subscription_payment_failed':
                return t('billing::billing.admin.timeline.payment_failed');
            case 'subscription_payment_succeeded':
                return t('billing::billing.admin.timeline.payment_succeeded');
            case 'subscription_grace_expired':
                return t('billing::billing.admin.timeline.grace_expired');
            case 'subscription_comped_expired':
                return t('billing::billing.admin.timeline.comped_expired');
            case 'subscription_suspended':
                return t('billing::billing.admin.timeline.suspended');
            case 'subscription_reactivated':
                return t('billing::billing.admin.timeline.reactivated');
            default:
                return t('billing::billing.admin.timeline.canceled');
        }
    }

    return { statusLabel, modeLabel, eventLabel };
}
