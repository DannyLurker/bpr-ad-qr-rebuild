import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    initializeAuthGuard,
    isForcePasswordChangeExempt,
    shouldAllowClientNavigation,
} from '@/lib/authGuard';

describe('isForcePasswordChangeExempt', () => {
    it('allows force password change GET and PUT/POST requests', () => {
        expect(
            isForcePasswordChangeExempt('/password/force-change', 'get'),
        ).toBe(true);
        expect(
            isForcePasswordChangeExempt(
                'https://kiosk.local/password/force-change?_method=PUT',
                'post',
            ),
        ).toBe(true);
        expect(
            isForcePasswordChangeExempt('/password/force-change/', 'put'),
        ).toBe(true);
    });

    it('allows logout only for POST requests', () => {
        expect(isForcePasswordChangeExempt('/logout', 'post')).toBe(true);
        expect(isForcePasswordChangeExempt('/logout', 'get')).toBe(false);
    });

    it('blocks other protected destinations', () => {
        expect(isForcePasswordChangeExempt('/dashboard', 'get')).toBe(false);
        expect(isForcePasswordChangeExempt('/settings/profile', 'get')).toBe(
            false,
        );
        expect(isForcePasswordChangeExempt('/receipt-generator', 'get')).toBe(
            false,
        );
    });
});

describe('shouldAllowClientNavigation', () => {
    it('allows all navigation for guests and users without must_change_password', () => {
        expect(shouldAllowClientNavigation('/dashboard', 'get', null)).toBe(
            true,
        );
        expect(
            shouldAllowClientNavigation('/dashboard', 'get', {
                must_change_password: false,
            }),
        ).toBe(true);
    });

    it('blocks navigation away from force-change while must_change_password is true', () => {
        const flaggedUser = { must_change_password: true };

        expect(
            shouldAllowClientNavigation('/dashboard', 'get', flaggedUser),
        ).toBe(false);
        expect(
            shouldAllowClientNavigation(
                '/receipt-generator',
                'get',
                flaggedUser,
            ),
        ).toBe(false);
        expect(
            shouldAllowClientNavigation(
                '/password/force-change',
                'get',
                flaggedUser,
            ),
        ).toBe(true);
        expect(
            shouldAllowClientNavigation('/logout', 'post', flaggedUser),
        ).toBe(true);
    });
});

describe('initializeAuthGuard', () => {
    const originalWindow = globalThis.window;
    const originalDocument = globalThis.document;
    let cleanup: (() => void) | undefined;

    afterEach(() => {
        cleanup?.();
        cleanup = undefined;
        vi.restoreAllMocks();

        if (originalWindow === undefined) {
            Reflect.deleteProperty(globalThis, 'window');
        } else {
            Object.defineProperty(globalThis, 'window', {
                value: originalWindow,
                configurable: true,
                writable: true,
            });
        }

        if (originalDocument === undefined) {
            Reflect.deleteProperty(globalThis, 'document');
        } else {
            Object.defineProperty(globalThis, 'document', {
                value: originalDocument,
                configurable: true,
                writable: true,
            });
        }
    });

    it('cancels Inertia before events away from /password/force-change and unlocks after success', () => {
        const listeners = new Map<string, Array<(event: unknown) => unknown>>();

        Object.defineProperty(globalThis, 'window', {
            value: { location: { pathname: '/password/force-change' } },
            configurable: true,
            writable: true,
        });

        vi.spyOn(router, 'on').mockImplementation(((
            type: string,
            callback: (event: unknown) => unknown,
        ) => {
            const list = listeners.get(type) ?? [];
            list.push(callback);
            listeners.set(type, list);

            return () => {
                listeners.set(
                    type,
                    (listeners.get(type) ?? []).filter((fn) => fn !== callback),
                );
            };
        }) as typeof router.on);

        const redirectSpy = vi.fn();

        cleanup = initializeAuthGuard({
            initialUser: { must_change_password: true },
            redirect: redirectSpy,
        });

        const dispatchBefore = (url: string, method = 'get') => {
            const preventDefault = vi.fn();
            const event = {
                detail: {
                    visit: {
                        url: new URL(url, 'http://localhost'),
                        method,
                    },
                },
                preventDefault,
            };
            const results = (listeners.get('before') ?? []).map((fn) =>
                fn(event),
            );

            return { preventDefault, results };
        };

        const blocked = dispatchBefore('/dashboard');
        expect(blocked.preventDefault).toHaveBeenCalledTimes(1);
        expect(blocked.results).toEqual([false]);
        expect(redirectSpy).not.toHaveBeenCalled();

        const allowedLogout = dispatchBefore('/logout', 'post');
        expect(allowedLogout.preventDefault).not.toHaveBeenCalled();
        expect(allowedLogout.results).toEqual([true]);

        // Simulate successful password update clearing must_change_password
        (listeners.get('success') ?? []).forEach((fn) =>
            fn({
                detail: {
                    page: {
                        url: '/dashboard',
                        props: {
                            auth: {
                                user: { must_change_password: false },
                            },
                        },
                    },
                },
            }),
        );

        const unlocked = dispatchBefore('/dashboard');
        expect(unlocked.preventDefault).not.toHaveBeenCalled();
        expect(unlocked.results).toEqual([true]);
    });

    it('redirects back to /password/force-change if navigate lands elsewhere while flagged', () => {
        const listeners = new Map<string, Array<(event: unknown) => unknown>>();

        Object.defineProperty(globalThis, 'window', {
            value: { location: { pathname: '/dashboard' } },
            configurable: true,
            writable: true,
        });

        vi.spyOn(router, 'on').mockImplementation(((
            type: string,
            callback: (event: unknown) => unknown,
        ) => {
            const list = listeners.get(type) ?? [];
            list.push(callback);
            listeners.set(type, list);

            return () => {};
        }) as typeof router.on);

        const redirectSpy = vi.fn();

        cleanup = initializeAuthGuard({
            initialUser: { must_change_password: true },
            redirect: redirectSpy,
        });

        (listeners.get('navigate') ?? []).forEach((fn) =>
            fn({
                detail: {
                    page: {
                        url: '/dashboard',
                        props: {
                            auth: {
                                user: { must_change_password: true },
                            },
                        },
                    },
                },
            }),
        );

        expect(redirectSpy).toHaveBeenCalledWith('/password/force-change');
    });
});
