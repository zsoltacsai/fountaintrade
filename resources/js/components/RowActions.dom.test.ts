// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string) =>
            key === 'ui.table.row_actions' ? 'Row actions' : key,
    }),
}));

const { default: RowActions } = await import('@/components/RowActions.vue');
const { DropdownMenuItem } = await import('@/components/ui/dropdown-menu');

type Handlers = {
    edit: () => void;
    archive: () => void;
    locked: () => void;
};

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function settle(): Promise<void> {
    for (let pass = 0; pass < 6; pass += 1) {
        await nextTick();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
}

function mountMenu(handlers: Handlers): HTMLElement {
    const host = document.createElement('div');
    document.body.appendChild(host);

    app = createApp({
        render: () =>
            h(RowActions, { label: 'Row actions: Apple pie' }, () => [
                h(DropdownMenuItem, { onSelect: handlers.edit }, () => 'Edit'),
                h(
                    DropdownMenuItem,
                    { disabled: true, onSelect: handlers.locked },
                    () => 'Locked',
                ),
                h(
                    DropdownMenuItem,
                    { variant: 'destructive', onSelect: handlers.archive },
                    () => 'Archive',
                ),
            ]),
    });
    app.mount(host);

    return host;
}

function trigger(): HTMLElement {
    return document.querySelector('[data-test="row-actions"]') as HTMLElement;
}

function menu(): HTMLElement | null {
    return document.querySelector('[role="menu"]');
}

function menuItems(): HTMLElement[] {
    return Array.from(document.querySelectorAll('[role="menuitem"]'));
}

function press(target: Element, key: string): void {
    target.dispatchEvent(
        new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }),
    );
}

function open(): void {
    trigger().focus();
    press(trigger(), 'Enter');
}

function handlers(): Handlers {
    return { edit: vi.fn(), archive: vi.fn(), locked: vi.fn() };
}

describe('RowActions in a DOM', () => {
    it('starts closed with the trigger announcing the menu', async () => {
        mountMenu(handlers());
        await settle();

        expect(menu()).toBeNull();
        expect(trigger().getAttribute('aria-haspopup')).toBe('menu');
        expect(trigger().getAttribute('aria-expanded')).toBe('false');
        expect(trigger().getAttribute('aria-label')).toBe(
            'Row actions: Apple pie',
        );
    });

    it.each(['Enter', ' ', 'ArrowDown'])(
        'opens when %j is pressed on the trigger',
        async (key) => {
            mountMenu(handlers());
            trigger().focus();
            press(trigger(), key);
            await settle();

            expect(menu()).not.toBeNull();
            expect(trigger().getAttribute('aria-expanded')).toBe('true');
        },
    );

    it('closes on Escape', async () => {
        mountMenu(handlers());
        open();
        await settle();

        press(menu() as HTMLElement, 'Escape');
        await settle();

        expect(menu()).toBeNull();
        expect(trigger().getAttribute('aria-expanded')).toBe('false');
    });

    it('closes when the pointer goes down outside the menu', async () => {
        mountMenu(handlers());
        open();
        await settle();

        expect(menu()).not.toBeNull();

        document.body.dispatchEvent(
            new MouseEvent('pointerdown', {
                button: 0,
                bubbles: true,
                cancelable: true,
            }),
        );
        await settle();

        expect(menu()).toBeNull();
    });

    it('runs the action of a selected item once and closes the menu', async () => {
        const spies = handlers();
        mountMenu(spies);
        open();
        await settle();

        menuItems()[0].click();
        await settle();

        expect(spies.edit).toHaveBeenCalledTimes(1);
        expect(spies.archive).not.toHaveBeenCalled();
        expect(menu()).toBeNull();
    });

    it('does not run a disabled item and exposes it as disabled', async () => {
        const spies = handlers();
        mountMenu(spies);
        open();
        await settle();

        const locked = menuItems()[1];
        locked.click();
        await settle();

        expect(locked.getAttribute('aria-disabled')).toBe('true');
        expect(locked.hasAttribute('data-disabled')).toBe(true);
        expect(spies.locked).not.toHaveBeenCalled();
    });

    it('marks the destructive item and leaves the confirmation to its handler', async () => {
        const spies = handlers();
        mountMenu(spies);
        open();
        await settle();

        const archive = menuItems()[2];

        expect(archive.getAttribute('data-variant')).toBe('destructive');
        expect(spies.archive).not.toHaveBeenCalled();

        archive.click();
        await settle();

        expect(spies.archive).toHaveBeenCalledTimes(1);
    });

    it('moves the focus between the items with the arrow keys and skips the disabled one', async () => {
        mountMenu(handlers());
        open();
        await settle();

        const [edit, , archive] = menuItems();
        edit.focus();
        press(edit, 'ArrowDown');
        await settle();

        expect(document.activeElement).toBe(archive);

        press(archive, 'ArrowUp');
        await settle();

        expect(document.activeElement).toBe(edit);
    });
});
