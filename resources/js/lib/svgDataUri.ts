export function svgToDataUri(svg: string): string {
    const bytes = new TextEncoder().encode(svg);
    let binary = '';

    for (const byte of bytes) {
        binary += String.fromCharCode(byte);
    }

    return `data:image/svg+xml;base64,${btoa(binary)}`;
}
