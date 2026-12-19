export type OnboardingStepStatus = 'pending' | 'completed' | 'skipped';

export type OnboardingStep = {
    key: string;
    title: string;
    description: string;
    status: OnboardingStepStatus;
    can_apply: boolean;
    settings_url: string | null;
    current: Record<string, unknown>;
    options: Record<string, unknown>;
};

export type OnboardingOverview = {
    dismissed: boolean;
    can_manage: boolean;
    total: number;
    done: number;
    steps: OnboardingStep[];
};

export type OnboardingSummary = {
    total: number;
    done: number;
    remaining: number;
    can_manage: boolean;
};
