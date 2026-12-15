import { ref } from 'vue';
import type { Ref } from 'vue';

export type Density = 'comfortable' | 'compact';

const STORAGE_KEY = 'ft.density';

const density = ref<Density>('comfortable');

function apply(value: Density): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.density = value;
}

function stored(): Density | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const value = window.localStorage.getItem(STORAGE_KEY);

    return value === 'compact' || value === 'comfortable' ? value : null;
}

export function initializeDensity(): void {
    density.value = stored() ?? 'comfortable';
    apply(density.value);
}

export function useDensity(): {
    density: Ref<Density>;
    setDensity: (value: Density) => void;
} {
    const setDensity = (value: Density): void => {
        density.value = value;
        apply(value);

        if (typeof window !== 'undefined') {
            window.localStorage.setItem(STORAGE_KEY, value);
        }
    };

    return { density, setDensity };
}
