import { describe, expect, it } from 'vite-plus/test';
import { looksLikeEmail } from '../email';

describe('receipt e-mail check', () => {
    it('accepts ordinary addresses', () => {
        expect(looksLikeEmail('buyer@example.com')).toBe(true);
        expect(looksLikeEmail('first.last+tag@mail.example.co.uk')).toBe(true);
    });

    it('refuses the shapes the server would ignore', () => {
        for (const value of [
            '',
            'a@b',
            '@example.com',
            'buyer@',
            'buyer@@example.com',
            'buy er@example.com',
            '.buyer@example.com',
            'buyer.@example.com',
            'bu..yer@example.com',
            'buyer@example..com',
            'buyer@-example.com',
            'buyer@example.com.',
            'buyer@exa_mple.com',
            'buyer@example.com\r\nBcc: x@example.com',
        ]) {
            expect(looksLikeEmail(value), value).toBe(false);
        }
    });

    it('refuses over-long addresses', () => {
        expect(looksLikeEmail(`${'a'.repeat(65)}@example.com`)).toBe(false);
        expect(looksLikeEmail(`a@${'b'.repeat(190)}.com`)).toBe(false);
    });
});
