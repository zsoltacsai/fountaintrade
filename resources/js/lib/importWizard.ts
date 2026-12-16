export type WizardStep =
    | 'columns'
    | 'check'
    | 'start'
    | 'progress'
    | 'result'
    | 'expired';

export const importStepByStatus: Record<string, WizardStep> = {
    uploaded: 'columns',
    mapped: 'check',
    validating: 'check',
    validation_failed: 'check',
    validated: 'start',
    dry_running: 'start',
    dry_run_done: 'start',
    queued: 'progress',
    running: 'progress',
    reverting: 'progress',
    completed: 'result',
    completed_with_errors: 'result',
    failed: 'result',
    cancelled: 'result',
    reverted: 'result',
    partially_reverted: 'result',
    expired: 'expired',
};

export function wizardStep(status: string, editingColumns = false): WizardStep {
    if (editingColumns) {
        return 'columns';
    }

    return importStepByStatus[status] ?? 'result';
}

export function wizardStepNumber(step: WizardStep): number {
    switch (step) {
        case 'columns':
            return 2;
        case 'check':
            return 3;
        case 'start':
            return 4;
        case 'progress':
        case 'result':
            return 5;
        default:
            return 0;
    }
}

export function mappingPayload(
    fields: { key: string }[],
    mapping: Record<string, string>,
): Record<string, number | null> {
    const payload: Record<string, number | null> = {};

    for (const field of fields) {
        const column = mapping[field.key] ?? '';

        payload[field.key] = column === '' ? null : Number(column);
    }

    return payload;
}

export function missingRequiredFields<
    Field extends { key: string; required: boolean },
>(fields: Field[], mapping: Record<string, string>): Field[] {
    return fields.filter(
        (field) => field.required && (mapping[field.key] ?? '') === '',
    );
}
