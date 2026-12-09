import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    buildDisplayState,
    createRelayPublisher,
    IDLE_STATE,
    openDisplayChannel,
} from './display';
import type { DisplayState } from './display';
import { vatRateFor } from './documents';
import { formatMoney, locale } from './i18n';
import { lineAmounts, parseMajor } from './money';
import { useTerminal } from './terminal';

const RELAY_KEY = 'pos-display-relay';
const SECOND_SCREEN = 'vendolum-pos-display';

function readRelay(): boolean {
    try {
        return window.localStorage.getItem(RELAY_KEY) === '1';
    } catch {
        return false;
    }
}

function writeRelay(active: boolean): void {
    try {
        if (active) {
            window.localStorage.setItem(RELAY_KEY, '1');
        } else {
            window.localStorage.removeItem(RELAY_KEY);
        }
    } catch {
        return;
    }
}

export function useDisplayPublisher() {
    const terminal = useTerminal();
    const { state, totals, changeDue } = terminal;
    const relayActive = ref(readRelay());
    const tabletCode = ref<{ code: string; minutes: number } | null>(null);
    const tabletFailed = ref(false);
    const channel = openDisplayChannel();
    const relay = createRelayPublisher({
        publish: (display) => terminal.publishDisplay(display),
    });

    const available = computed(() => state.settings?.customer_display === true);

    const current = computed<DisplayState>(() => {
        const settings = state.settings;

        if (settings === null) {
            return { ...IDLE_STATE, locale: locale.value };
        }

        const digits = settings.currency.fraction_digits;
        const format = (minor: number): string =>
            formatMoney(minor, settings.currency.code, digits);
        const receipt = state.receipt;

        return buildDisplayState({
            locale: locale.value,
            format,
            cart: state.cart.map((line) => ({
                name: line.name,
                quantity: line.quantity,
                totalMinor: lineAmounts({
                    unitMinor: line.priceMinor,
                    quantity: line.quantity,
                    basis: line.basis,
                    rateBasisPoints:
                        vatRateFor(settings.vat_rates, line.vatRateCode)
                            ?.rate_basis_points ?? 0,
                }).gross,
            })),
            payableMinor: totals.value.payable,
            roundingMinor: totals.value.rounding,
            receivedMinor:
                state.method === 'cash'
                    ? parseMajor(state.cashInput, digits)
                    : null,
            changeMinor: changeDue.value,
            receipt:
                receipt === null
                    ? null
                    : {
                          lines: receipt.view.lines.map((line) => ({
                              name: line.name,
                              quantity: line.quantity,
                              grossMinor: line.gross,
                          })),
                          payableMinor: receipt.view.payable,
                          roundingMinor: receipt.view.rounding,
                          paidMinor: receipt.view.paid,
                          changeMinor: receipt.view.change,
                          url: `${window.location.origin}/receipt/${receipt.receipt_token}`,
                      },
        });
    });

    const stopWatching = watch(
        current,
        (next) => {
            if (!available.value) {
                return;
            }

            channel.post(next);

            if (relayActive.value) {
                relay(next);
            }
        },
        { immediate: true },
    );

    const stopHello = channel.onHello(() => {
        if (available.value) {
            channel.post(current.value);
        }
    });

    onBeforeUnmount(() => {
        stopWatching();
        stopHello();
        channel.close();
    });

    function openSecondScreen(): void {
        window.open(
            '/pos-terminal/display',
            SECOND_SCREEN,
            'popup,width=1024,height=768',
        );
    }

    async function pairTablet(): Promise<void> {
        tabletFailed.value = false;

        const issued = await terminal.displayPairingCode();

        if (issued === null) {
            tabletFailed.value = true;

            return;
        }

        tabletCode.value = {
            code: issued.code,
            minutes: issued.expires_in_minutes,
        };
        relayActive.value = true;
        writeRelay(true);
        relay(current.value);
    }

    function stopTablet(): void {
        relayActive.value = false;
        tabletCode.value = null;
        writeRelay(false);
    }

    return {
        available,
        relayActive,
        tabletCode,
        tabletFailed,
        openSecondScreen,
        pairTablet,
        stopTablet,
    };
}
