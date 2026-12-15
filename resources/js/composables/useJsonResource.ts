import { onBeforeUnmount, ref, toValue, watch } from 'vue';
import type { MaybeRefOrGetter, Ref } from 'vue';

export type ResourceStatus = 'loading' | 'ready' | 'error';

export type JsonResource<T> = {
    data: Ref<T | null>;
    status: Ref<ResourceStatus>;
    httpStatus: Ref<number | null>;
    reload: () => Promise<void>;
};

export function useJsonResource<T>(
    url: MaybeRefOrGetter<string | null>,
): JsonResource<T> {
    const data = ref(null) as Ref<T | null>;
    const status = ref<ResourceStatus>('loading');
    const httpStatus = ref<number | null>(null);
    let controller: AbortController | null = null;
    let sequence = 0;

    const reload = async (): Promise<void> => {
        controller?.abort();
        const target = toValue(url);
        const current = ++sequence;

        if (target === null) {
            data.value = null;
            status.value = 'ready';

            return;
        }

        controller = new AbortController();
        status.value = 'loading';
        httpStatus.value = null;

        try {
            const response = await fetch(target, {
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (current !== sequence) {
                return;
            }

            httpStatus.value = response.status;

            if (!response.ok) {
                status.value = 'error';

                return;
            }

            data.value = (await response.json()) as T;
            status.value = 'ready';
        } catch (error) {
            if (
                current !== sequence ||
                (error as Error).name === 'AbortError'
            ) {
                return;
            }

            status.value = 'error';
        }
    };

    watch(() => toValue(url), reload, { immediate: true });

    onBeforeUnmount(() => {
        sequence++;
        controller?.abort();
    });

    return { data, status, httpStatus, reload };
}
