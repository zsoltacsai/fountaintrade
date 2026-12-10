import { describe, expect, it } from 'vite-plus/test';
import { svgToDataUri } from './svgDataUri';

describe('svgToDataUri', () => {
    it('encodes an svg as a base64 image data uri', () => {
        const uri = svgToDataUri(
            '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
        );

        expect(uri.startsWith('data:image/svg+xml;base64,')).toBe(true);
        expect(atob(uri.slice('data:image/svg+xml;base64,'.length))).toBe(
            '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
        );
    });

    it('keeps non-ascii characters intact', () => {
        const svg = '<svg><title>árvíztűrő</title></svg>';
        const encoded = svgToDataUri(svg).slice(
            'data:image/svg+xml;base64,'.length,
        );
        const decoded = new TextDecoder().decode(
            Uint8Array.from(atob(encoded), (char) => char.charCodeAt(0)),
        );

        expect(decoded).toBe(svg);
    });

    it('never lets markup escape the image context', () => {
        const uri = svgToDataUri('<svg><script>alert(1)</script></svg>');

        expect(uri).not.toContain('<');
    });
});
