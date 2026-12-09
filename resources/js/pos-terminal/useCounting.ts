import { reactive } from 'vue';
import { ApiError } from './api';
import type { StockTakeResponse } from './api';
import {
    addScan,
    matchProduct,
    removeItem,
    setQuantity,
    toSubmission,
} from './count';
import type { CountItems } from './count';
import { useTerminal } from './terminal';

export type CountStatus =
    | 'idle'
    | 'loading'
    | 'ready'
    | 'none'
    | 'offline'
    | 'sending'
    | 'sent'
    | 'partial'
    | 'closed'
    | 'invalid'
    | 'stale'
    | 'failed';

type View = {
    stockTakeId: number | null;
    note: string | null;
    items: CountItems;
    sentAt: string | null;
    status: CountStatus;
    unknownCode: string | null;
    failedItems: number;
    staleItems: number;
};

let incoming: NonNullable<StockTakeResponse['stock_take']> | null = null;

const view = reactive<View>({
    stockTakeId: null,
    note: null,
    items: {},
    sentAt: null,
    status: 'idle',
    unknownCode: null,
    failedItems: 0,
    staleItems: 0,
});

export function useCounting() {
    const terminal = useTerminal();

    async function persist(): Promise<void> {
        const { storage } = terminal.counting();

        await storage?.setMeta('count', {
            stockTakeId: view.stockTakeId,
            items: { ...view.items },
            sentAt: view.sentAt,
        });
    }

    async function load(): Promise<void> {
        const { api, storage } = terminal.counting();

        if (api === null || storage === null) {
            return;
        }

        view.status = 'loading';

        const stored = await storage.getMeta('count');

        try {
            const response = await api.stockTake();
            const stockTake = response.stock_take;

            if (stockTake === null) {
                view.stockTakeId = stored?.stockTakeId ?? null;
                view.items = stored?.items ?? {};
                view.sentAt = stored?.sentAt ?? null;
                view.note = null;
                view.status = 'none';

                return;
            }

            view.note = stockTake.note;

            if (stored?.stockTakeId === stockTake.id) {
                view.stockTakeId = stockTake.id;
                view.items = stored.items;
                view.sentAt = stored.sentAt;
                incoming = null;
            } else if (hasUnsentCount(stored)) {
                incoming = stockTake;
                view.stockTakeId = stored?.stockTakeId ?? null;
                view.items = stored?.items ?? {};
                view.sentAt = null;
                view.staleItems = Object.keys(view.items).length;
                view.status = 'stale';

                return;
            } else {
                incoming = null;
                applyStockTake(stockTake);
            }

            view.status = 'ready';
            await persist();
        } catch (error) {
            view.items = stored?.items ?? {};
            view.stockTakeId = stored?.stockTakeId ?? null;
            view.sentAt = stored?.sentAt ?? null;
            view.status =
                error instanceof ApiError && error.failure === 'network'
                    ? 'offline'
                    : 'failed';
        }
    }

    function applyStockTake(
        stockTake: NonNullable<StockTakeResponse['stock_take']>,
    ): void {
        view.stockTakeId = stockTake.id;
        view.items = Object.fromEntries(
            stockTake.counted.map((line) => [
                String(line.product_id),
                line.quantity,
            ]),
        );
        view.sentAt = null;
    }

    async function discardStale(): Promise<void> {
        if (incoming === null) {
            return;
        }

        applyStockTake(incoming);
        incoming = null;
        view.staleItems = 0;
        view.status = 'ready';
        await persist();
    }

    function scan(code: string): boolean {
        const product = matchProduct(terminal.state.products, code);

        if (product === null) {
            view.unknownCode = code;

            return false;
        }

        view.unknownCode = null;
        view.items = addScan(view.items, product.id);
        view.sentAt = null;
        void persist();

        return true;
    }

    function changeQuantity(productId: number, quantity: string): void {
        view.items = setQuantity(view.items, productId, quantity);
        view.sentAt = null;
        void persist();
    }

    function remove(productId: number): void {
        view.items = removeItem(view.items, productId);
        view.sentAt = null;
        void persist();
    }

    async function send(): Promise<void> {
        const { api } = terminal.counting();

        if (
            api === null ||
            view.stockTakeId === null ||
            view.status === 'stale'
        ) {
            return;
        }

        view.status = 'sending';
        view.failedItems = 0;

        try {
            const outcome = await api.submitCounts(
                view.stockTakeId,
                toSubmission(view.items),
            );

            if (outcome.status === 'invalid') {
                view.status = 'invalid';

                return;
            }

            if (outcome.status !== 'ok') {
                view.status = 'closed';

                return;
            }

            view.failedItems = outcome.results.filter(
                (result) => result.status !== 'counted',
            ).length;
            view.sentAt = new Date().toISOString();
            view.status = view.failedItems > 0 ? 'partial' : 'sent';
            await persist();
        } catch (error) {
            view.status =
                error instanceof ApiError && error.failure === 'network'
                    ? 'offline'
                    : 'failed';
        }
    }

    function productName(productId: number): string {
        return (
            terminal.state.products.find((product) => product.id === productId)
                ?.name ?? `#${productId}`
        );
    }

    return {
        view,
        load,
        scan,
        changeQuantity,
        remove,
        send,
        discardStale,
        productName,
    };
}

function hasUnsentCount(
    stored: { items: CountItems; sentAt: string | null } | null | undefined,
): boolean {
    return (
        stored !== null &&
        stored !== undefined &&
        stored.sentAt === null &&
        Object.keys(stored.items).length > 0
    );
}
