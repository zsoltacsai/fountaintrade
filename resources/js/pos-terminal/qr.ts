export type QrMatrix = boolean[][];

type BlockLayout = {
    ecPerBlock: number;
    groups: [blocks: number, dataWords: number][];
};

const LAYOUTS: Record<number, BlockLayout> = {
    1: { ecPerBlock: 10, groups: [[1, 16]] },
    2: { ecPerBlock: 16, groups: [[1, 28]] },
    3: { ecPerBlock: 26, groups: [[1, 44]] },
    4: { ecPerBlock: 18, groups: [[2, 32]] },
    5: { ecPerBlock: 24, groups: [[2, 43]] },
    6: { ecPerBlock: 16, groups: [[4, 27]] },
    7: { ecPerBlock: 18, groups: [[4, 31]] },
    8: {
        ecPerBlock: 22,
        groups: [
            [2, 38],
            [2, 39],
        ],
    },
    9: {
        ecPerBlock: 22,
        groups: [
            [3, 36],
            [2, 37],
        ],
    },
    10: {
        ecPerBlock: 26,
        groups: [
            [4, 43],
            [1, 44],
        ],
    },
};

const ALIGNMENT: Record<number, number[]> = {
    1: [],
    2: [6, 18],
    3: [6, 22],
    4: [6, 26],
    5: [6, 30],
    6: [6, 34],
    7: [6, 22, 38],
    8: [6, 24, 42],
    9: [6, 26, 46],
    10: [6, 28, 50],
};

const MAX_VERSION = 10;
const PAD_BYTES = [0xec, 0x11];

const EXP = Array.from({ length: 512 }, () => 0);
const LOG = Array.from({ length: 256 }, () => 0);

(() => {
    let value = 1;

    for (let i = 0; i < 255; i++) {
        EXP[i] = value;
        LOG[value] = i;
        value <<= 1;

        if (value & 0x100) {
            value ^= 0x11d;
        }
    }

    for (let i = 255; i < 512; i++) {
        EXP[i] = EXP[i - 255];
    }
})();

function multiply(a: number, b: number): number {
    return a === 0 || b === 0 ? 0 : EXP[LOG[a] + LOG[b]];
}

function generator(degree: number): number[] {
    let result = [1];

    for (let i = 0; i < degree; i++) {
        const next = Array.from({ length: result.length + 1 }, () => 0);

        result.forEach((coefficient, index) => {
            next[index] ^= coefficient;
            next[index + 1] ^= multiply(coefficient, EXP[i]);
        });
        result = next;
    }

    return result;
}

function remainder(data: number[], degree: number): number[] {
    const divisor = generator(degree);
    const result = Array.from({ length: degree }, () => 0);

    for (const byte of data) {
        const factor = byte ^ (result.shift() ?? 0);

        result.push(0);

        for (let i = 0; i < degree; i++) {
            result[i] ^= multiply(divisor[i + 1], factor);
        }
    }

    return result;
}

function dataCapacity(version: number): number {
    return LAYOUTS[version].groups.reduce(
        (total, [blocks, words]) => total + blocks * words,
        0,
    );
}

function chooseVersion(length: number): number {
    for (let version = 1; version <= MAX_VERSION; version++) {
        const countBits = version < 10 ? 8 : 16;

        if (
            Math.ceil((4 + countBits + length * 8) / 8) <= dataCapacity(version)
        ) {
            return version;
        }
    }

    throw new RangeError('The text is too long for the QR code.');
}

function dataWords(bytes: Uint8Array, version: number): number[] {
    const bits: number[] = [];
    const push = (value: number, count: number): void => {
        for (let i = count - 1; i >= 0; i--) {
            bits.push((value >>> i) & 1);
        }
    };

    push(0b0100, 4);
    push(bytes.length, version < 10 ? 8 : 16);
    bytes.forEach((byte) => push(byte, 8));

    const capacityBits = dataCapacity(version) * 8;

    push(0, Math.min(4, capacityBits - bits.length));

    while (bits.length % 8 !== 0) {
        bits.push(0);
    }

    const words: number[] = [];

    for (let i = 0; i < bits.length; i += 8) {
        words.push(parseInt(bits.slice(i, i + 8).join(''), 2));
    }

    for (let pad = 0; words.length < dataCapacity(version); pad++) {
        words.push(PAD_BYTES[pad % 2]);
    }

    return words;
}

function codewords(words: number[], version: number): number[] {
    const layout = LAYOUTS[version];
    const blocks: number[][] = [];
    let offset = 0;

    for (const [count, size] of layout.groups) {
        for (let i = 0; i < count; i++) {
            blocks.push(words.slice(offset, offset + size));
            offset += size;
        }
    }

    const checks = blocks.map((block) => remainder(block, layout.ecPerBlock));
    const longest = Math.max(...blocks.map((block) => block.length));
    const result: number[] = [];

    for (let i = 0; i < longest; i++) {
        blocks.forEach((block) => {
            if (i < block.length) {
                result.push(block[i]);
            }
        });
    }

    for (let i = 0; i < layout.ecPerBlock; i++) {
        checks.forEach((check) => result.push(check[i]));
    }

    return result;
}

function bit(value: number, index: number): boolean {
    return ((value >>> index) & 1) !== 0;
}

class Grid {
    readonly size: number;
    readonly modules: boolean[][];
    readonly reserved: boolean[][];

    constructor(readonly version: number) {
        this.size = 17 + version * 4;
        this.modules = Array.from({ length: this.size }, () =>
            Array.from({ length: this.size }, () => false),
        );
        this.reserved = Array.from({ length: this.size }, () =>
            Array.from({ length: this.size }, () => false),
        );
    }

    setFunction(x: number, y: number, dark: boolean): void {
        this.modules[y][x] = dark;
        this.reserved[y][x] = true;
    }

    drawFinder(cx: number, cy: number): void {
        for (let dy = -4; dy <= 4; dy++) {
            for (let dx = -4; dx <= 4; dx++) {
                const x = cx + dx;
                const y = cy + dy;

                if (x >= 0 && x < this.size && y >= 0 && y < this.size) {
                    const distance = Math.max(Math.abs(dx), Math.abs(dy));

                    this.setFunction(x, y, distance !== 2 && distance !== 4);
                }
            }
        }
    }

    drawAlignment(cx: number, cy: number): void {
        for (let dy = -2; dy <= 2; dy++) {
            for (let dx = -2; dx <= 2; dx++) {
                this.setFunction(
                    cx + dx,
                    cy + dy,
                    Math.max(Math.abs(dx), Math.abs(dy)) !== 1,
                );
            }
        }
    }

    drawFunctionPatterns(): void {
        for (let i = 0; i < this.size; i++) {
            this.setFunction(6, i, i % 2 === 0);
            this.setFunction(i, 6, i % 2 === 0);
        }

        this.drawFinder(3, 3);
        this.drawFinder(this.size - 4, 3);
        this.drawFinder(3, this.size - 4);

        const positions = ALIGNMENT[this.version];
        const last = positions.length - 1;

        positions.forEach((py, i) => {
            positions.forEach((px, j) => {
                if (
                    !(
                        (i === 0 && j === 0) ||
                        (i === 0 && j === last) ||
                        (i === last && j === 0)
                    )
                ) {
                    this.drawAlignment(px, py);
                }
            });
        });

        this.drawFormat(0);
        this.drawVersion();
    }

    drawFormat(mask: number): void {
        const data = (0 << 3) | mask;
        let rem = data;

        for (let i = 0; i < 10; i++) {
            rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
        }

        const bits = ((data << 10) | rem) ^ 0x5412;

        for (let i = 0; i <= 5; i++) {
            this.setFunction(8, i, bit(bits, i));
        }

        this.setFunction(8, 7, bit(bits, 6));
        this.setFunction(8, 8, bit(bits, 7));
        this.setFunction(7, 8, bit(bits, 8));

        for (let i = 9; i < 15; i++) {
            this.setFunction(14 - i, 8, bit(bits, i));
        }

        for (let i = 0; i < 8; i++) {
            this.setFunction(this.size - 1 - i, 8, bit(bits, i));
        }

        for (let i = 8; i < 15; i++) {
            this.setFunction(8, this.size - 15 + i, bit(bits, i));
        }

        this.setFunction(8, this.size - 8, true);
    }

    drawVersion(): void {
        if (this.version < 7) {
            return;
        }

        let rem = this.version;

        for (let i = 0; i < 12; i++) {
            rem = (rem << 1) ^ ((rem >>> 11) * 0x1f25);
        }

        const bits = (this.version << 12) | rem;

        for (let i = 0; i < 18; i++) {
            const dark = bit(bits, i);
            const a = this.size - 11 + (i % 3);
            const b = Math.floor(i / 3);

            this.setFunction(a, b, dark);
            this.setFunction(b, a, dark);
        }
    }

    drawCodewords(words: number[]): void {
        let index = 0;

        for (let right = this.size - 1; right >= 1; right -= 2) {
            if (right === 6) {
                right = 5;
            }

            for (let vertical = 0; vertical < this.size; vertical++) {
                for (let j = 0; j < 2; j++) {
                    const x = right - j;
                    const upward = ((right + 1) & 2) === 0;
                    const y = upward ? this.size - 1 - vertical : vertical;

                    if (!this.reserved[y][x] && index < words.length * 8) {
                        this.modules[y][x] = bit(
                            words[index >>> 3],
                            7 - (index & 7),
                        );
                        index++;
                    }
                }
            }
        }
    }

    applyMask(mask: number): void {
        for (let y = 0; y < this.size; y++) {
            for (let x = 0; x < this.size; x++) {
                if (this.reserved[y][x]) {
                    continue;
                }

                const invert = [
                    (x + y) % 2 === 0,
                    y % 2 === 0,
                    x % 3 === 0,
                    (x + y) % 3 === 0,
                    (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0,
                    ((x * y) % 2) + ((x * y) % 3) === 0,
                    (((x * y) % 2) + ((x * y) % 3)) % 2 === 0,
                    (((x + y) % 2) + ((x * y) % 3)) % 2 === 0,
                ][mask];

                if (invert) {
                    this.modules[y][x] = !this.modules[y][x];
                }
            }
        }
    }

    penalty(): number {
        let score = 0;
        const lines: boolean[][] = [];

        for (let i = 0; i < this.size; i++) {
            lines.push(this.modules[i]);
            lines.push(this.modules.map((row) => row[i]));
        }

        for (const line of lines) {
            let run = 1;

            for (let i = 1; i <= line.length; i++) {
                if (i < line.length && line[i] === line[i - 1]) {
                    run++;
                } else {
                    if (run >= 5) {
                        score += 3 + (run - 5);
                    }

                    run = 1;
                }
            }

            const text = line.map((dark) => (dark ? '1' : '0')).join('');

            for (const pattern of ['10111010000', '00001011101']) {
                let at = text.indexOf(pattern);

                while (at !== -1) {
                    score += 40;
                    at = text.indexOf(pattern, at + 1);
                }
            }
        }

        let dark = 0;

        for (let y = 0; y < this.size; y++) {
            for (let x = 0; x < this.size; x++) {
                if (this.modules[y][x]) {
                    dark++;
                }

                if (
                    x + 1 < this.size &&
                    y + 1 < this.size &&
                    this.modules[y][x] === this.modules[y][x + 1] &&
                    this.modules[y][x] === this.modules[y + 1][x] &&
                    this.modules[y][x] === this.modules[y + 1][x + 1]
                ) {
                    score += 3;
                }
            }
        }

        const total = this.size * this.size;

        return (
            score + Math.floor(Math.abs(dark * 20 - total * 10) / total) * 10
        );
    }
}

export function encodeQr(text: string, forcedMask?: number): QrMatrix {
    const bytes = new TextEncoder().encode(text);
    const version = chooseVersion(bytes.length);
    const words = codewords(dataWords(bytes, version), version);
    let best: Grid | null = null;
    let bestScore = Number.POSITIVE_INFINITY;
    const masks =
        forcedMask === undefined ? [0, 1, 2, 3, 4, 5, 6, 7] : [forcedMask];

    for (const mask of masks) {
        const grid = new Grid(version);

        grid.drawFunctionPatterns();
        grid.drawCodewords(words);
        grid.applyMask(mask);
        grid.drawFormat(mask);

        const score = grid.penalty();

        if (score < bestScore) {
            best = grid;
            bestScore = score;
        }
    }

    if (best === null) {
        throw new RangeError('The QR code could not be built.');
    }

    return best.modules;
}

export function qrPath(matrix: QrMatrix): string {
    const parts: string[] = [];

    matrix.forEach((row, y) => {
        let x = 0;

        while (x < row.length) {
            if (!row[x]) {
                x++;

                continue;
            }

            const start = x;

            while (x < row.length && row[x]) {
                x++;
            }

            parts.push(`M${start} ${y}h${x - start}v1h-${x - start}z`);
        }
    });

    return parts.join('');
}
