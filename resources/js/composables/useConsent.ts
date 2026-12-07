import { router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

export type ConsentCategory = 'necessary' | 'analytics' | 'marketing';

export type ConsentCategories = Record<ConsentCategory, boolean>;

type StoredConsent = {
    version: string;
    categories: ConsentCategories;
    decidedAt: string;
};

const STORAGE_KEY = 'vendolum.consent';
const ENDPOINT = '/consent';

const state = reactive({
    version: '',
    visible: false,
    saving: false,
    stored: null as StoredConsent | null,
    defaults: {
        necessary: true,
        analytics: false,
        marketing: false,
    } as ConsentCategories,
    globalPrivacyControl: false,
});

function readStored(): StoredConsent | null {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);

        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw) as Partial<StoredConsent>;

        if (
            typeof parsed.version !== 'string' ||
            typeof parsed.decidedAt !== 'string' ||
            typeof parsed.categories !== 'object' ||
            parsed.categories === null
        ) {
            return null;
        }

        return {
            version: parsed.version,
            decidedAt: parsed.decidedAt,
            categories: {
                necessary: true,
                analytics: Boolean(parsed.categories.analytics),
                marketing: Boolean(parsed.categories.marketing),
            },
        };
    } catch {
        return null;
    }
}

function writeStored(value: StoredConsent): void {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(value));
    } catch {
        return;
    }
}

function decide(
    categories: ConsentCategories,
    source: 'banner' | 'settings' = 'banner',
): void {
    const decision: StoredConsent = {
        version: state.version,
        decidedAt: new Date().toISOString(),
        categories: {
            necessary: true,
            analytics: categories.analytics,
            marketing: categories.marketing,
        },
    };

    state.saving = true;

    router.post(
        ENDPOINT,
        { categories: decision.categories, source },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                writeStored(decision);
                state.stored = decision;
                state.visible = false;
            },
            onFinish: () => {
                state.saving = false;
            },
        },
    );
}

function acceptAll(): void {
    decide({ necessary: true, analytics: true, marketing: true });
}

function rejectOptional(): void {
    decide({ necessary: true, analytics: false, marketing: false });
}

function open(): void {
    state.visible = true;
}

type ServerDecision = {
    decided: boolean;
    categories: Partial<ConsentCategories>;
    decidedAt: string | null;
    globalPrivacyControl?: boolean;
};

function init(version: string, decision?: ServerDecision): void {
    state.version = version;
    state.stored = readStored();
    state.globalPrivacyControl = decision?.globalPrivacyControl === true;
    state.defaults = {
        necessary: true,
        analytics: decision?.categories.analytics === true,
        marketing: decision?.categories.marketing === true,
    };

    if (
        (state.stored === null || state.stored.version !== version) &&
        decision?.decided === true &&
        decision.decidedAt !== null
    ) {
        state.stored = {
            version,
            decidedAt: decision.decidedAt,
            categories: {
                necessary: true,
                analytics: decision.categories.analytics === true,
                marketing: decision.categories.marketing === true,
            },
        };
    }

    state.visible = state.stored === null || state.stored.version !== version;
}

function effective(): ConsentCategories {
    if (state.globalPrivacyControl) {
        return { necessary: true, analytics: false, marketing: false };
    }

    if (state.stored !== null && state.stored.version === state.version) {
        return state.stored.categories;
    }

    return state.defaults;
}

function allows(category: ConsentCategory): boolean {
    if (category === 'necessary') {
        return true;
    }

    return effective()[category] === true;
}

export function useConsent() {
    return {
        state,
        decided: computed(
            () =>
                state.stored !== null && state.stored.version === state.version,
        ),
        init,
        decide,
        acceptAll,
        rejectOptional,
        open,
        allows,
        gpc: computed(() => state.globalPrivacyControl),
        categories: computed((): ConsentCategories => ({
            ...effective(),
            necessary: true,
        })),
    };
}
