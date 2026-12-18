import { describe, expect, it } from 'vitest';
import {
    canResend,
    isWaiting,
    mergeDeliveries,
    recipientProblem,
    resendDelivery,
    sendDelivery,
    splitRecipients,
    statusTone,
} from '@/lib/invoiceDeliveries';
import type { DeliveryStatus, InvoiceDelivery } from '@/lib/invoiceDeliveries';

function item(id: number, status: DeliveryStatus = 'sent'): InvoiceDelivery {
    return {
        id,
        invoice_id: 1,
        attempt_of_delivery_id: null,
        status,
        status_label: status,
        tracking: null,
        recipient: 'a***@x.hu',
        recipient_cleared: false,
        subject: null,
        failure_code: null,
        queued_at: '2026-12-18T10:00:00Z',
        sent_at: null,
        delivered_at: null,
        failed_at: null,
    };
}

describe('invoice deliveries helpers', () => {
    it('splits on commas, semicolons and whitespace and drops duplicates', () => {
        expect(splitRecipients(' A@x.hu,b@x.hu;\n a@X.hu  c@x.hu,, ')).toEqual([
            'A@x.hu',
            'b@x.hu',
            'c@x.hu',
        ]);
        expect(splitRecipients('   ')).toEqual([]);
    });

    it('classifies recipient problems', () => {
        expect(recipientProblem(['a@x.hu', 'b@x.hu', 'c@x.hu'])).toBe('none');
        expect(recipientProblem(['a@x.hu', 'b@x.hu', 'c@x.hu', 'd@x.hu'])).toBe(
            'too_many',
        );
        expect(recipientProblem(['a@x.hu', 'nope'])).toBe('invalid');
        expect(recipientProblem(['a@x'])).toBe('invalid');
    });

    it('knows which statuses wait and which can be resent', () => {
        const waiting: DeliveryStatus[] = [
            'queued',
            'sending',
            'sent',
            'delayed',
        ];
        const settled: DeliveryStatus[] = [
            'delivered',
            'failed',
            'suppressed',
            'bounced',
            'complained',
        ];

        expect(waiting.map(isWaiting)).toEqual([true, true, true, true]);
        expect(settled.map(isWaiting)).toEqual([
            false,
            false,
            false,
            false,
            false,
        ]);
        expect(canResend(item(1, 'queued'))).toBe(false);
        expect(canResend(item(1, 'sending'))).toBe(false);
        expect(canResend(item(1, 'sent'))).toBe(true);
        expect(canResend(item(1, 'bounced'))).toBe(true);
    });

    it('maps statuses to the shared badge tones', () => {
        expect(statusTone('delivered')).toBe('success');
        expect(statusTone('delayed')).toBe('warning');
        expect(statusTone('bounced')).toBe('danger');
        expect(statusTone('failed')).toBe('danger');
        expect(statusTone('sent')).toBe('info');
        expect(statusTone('queued')).toBe('neutral');
    });

    it('merges by id and sorts the newest first', () => {
        const merged = mergeDeliveries(
            [item(2, 'sent'), item(1, 'sent')],
            [item(3, 'queued'), item(2, 'delivered')],
        );

        expect(merged.map((entry) => `${entry.id}:${entry.status}`)).toEqual([
            '3:queued',
            '2:delivered',
            '1:sent',
        ]);
    });

    it('turns network failures into an error result', async () => {
        const failing = (async () => {
            throw new Error('offline');
        }) as unknown as typeof fetch;

        await expect(
            sendDelivery(
                1,
                { recipients: ['a@x.hu'], message: null },
                '',
                failing,
            ),
        ).resolves.toEqual({ kind: 'error' });
        await expect(resendDelivery(1, 2, '', failing)).resolves.toEqual({
            kind: 'error',
        });
    });
});
