export type Point = { x: number; y: number };

export function niceMax(value: number): number {
    if (value <= 0) {
        return 1;
    }

    const exponent = Math.floor(Math.log10(value));
    const base = 10 ** exponent;
    const fraction = value / base;
    const step = fraction <= 1 ? 1 : fraction <= 2 ? 2 : fraction <= 5 ? 5 : 10;

    return step * base;
}

export function linePath(points: Point[]): string {
    if (points.length === 0) {
        return '';
    }

    return points
        .map(
            (point, index) =>
                `${index === 0 ? 'M' : 'L'}${point.x.toFixed(2)} ${point.y.toFixed(2)}`,
        )
        .join(' ');
}

export function smoothPath(points: Point[]): string {
    if (points.length < 3) {
        return linePath(points);
    }

    let path = `M${points[0].x.toFixed(2)} ${points[0].y.toFixed(2)}`;

    for (let index = 0; index < points.length - 1; index++) {
        const previous = points[index - 1] ?? points[index];
        const current = points[index];
        const next = points[index + 1];
        const after = points[index + 2] ?? next;
        const tension = 6;
        const c1x = current.x + (next.x - previous.x) / tension;
        const c1y = current.y + (next.y - previous.y) / tension;
        const c2x = next.x - (after.x - current.x) / tension;
        const c2y = next.y - (after.y - current.y) / tension;

        path += ` C${c1x.toFixed(2)} ${c1y.toFixed(2)} ${c2x.toFixed(2)} ${c2y.toFixed(2)} ${next.x.toFixed(2)} ${next.y.toFixed(2)}`;
    }

    return path;
}

export function evenTickIndexes(length: number, maxTicks: number): number[] {
    if (length <= maxTicks) {
        return Array.from({ length }, (_, index) => index);
    }

    const step = Math.ceil(length / maxTicks);
    const indexes: number[] = [];

    for (let index = length - 1; index >= 0; index -= step) {
        indexes.unshift(index);
    }

    return indexes;
}
