import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    initializeTheme,
    updateTheme,
    useAppearance,
} from '@/composables/useAppearance';

describe('useAppearance light mode lock', () => {
    const originalWindow = globalThis.window;
    const originalDocument = globalThis.document;
    const originalLocalStorageDescriptor = Object.getOwnPropertyDescriptor(
        globalThis,
        'localStorage',
    );

    let classSet: Set<string>;
    let styleRecord: { colorScheme: string };
    let storageMap: Map<string, string>;

    beforeEach(() => {
        classSet = new Set(['dark']);
        styleRecord = { colorScheme: 'dark' };
        storageMap = new Map([['appearance', 'dark']]);

        const mockDocument = {
            cookie: 'appearance=dark',
            documentElement: {
                classList: {
                    add: (...tokens: string[]) =>
                        tokens.forEach((t) => classSet.add(t)),
                    remove: (...tokens: string[]) =>
                        tokens.forEach((t) => classSet.delete(t)),
                    contains: (token: string) => classSet.has(token),
                    toggle: (token: string, force?: boolean) => {
                        if (force === undefined) {
                            if (classSet.has(token)) {
                                classSet.delete(token);
                                return false;
                            }
                            classSet.add(token);
                            return true;
                        }
                        if (force) {
                            classSet.add(token);
                        } else {
                            classSet.delete(token);
                        }
                        return force;
                    },
                },
                style: styleRecord,
            },
        };

        const mockWindow = {
            matchMedia: vi.fn().mockReturnValue({
                matches: true,
                addEventListener: vi.fn(),
                removeEventListener: vi.fn(),
            }),
        };

        const mockLocalStorage = {
            getItem: (key: string) => storageMap.get(key) ?? null,
            setItem: (key: string, value: string) => storageMap.set(key, value),
            removeItem: (key: string) => storageMap.delete(key),
        };

        Object.defineProperty(globalThis, 'window', {
            value: mockWindow,
            configurable: true,
            writable: true,
        });
        Object.defineProperty(globalThis, 'document', {
            value: mockDocument,
            configurable: true,
            writable: true,
        });
        Object.defineProperty(globalThis, 'localStorage', {
            value: mockLocalStorage,
            configurable: true,
            writable: true,
        });
    });

    afterEach(() => {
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

        if (originalLocalStorageDescriptor === undefined) {
            Reflect.deleteProperty(globalThis, 'localStorage');
        } else {
            Object.defineProperty(
                globalThis,
                'localStorage',
                originalLocalStorageDescriptor,
            );
        }
    });

    it('removes any .dark class and forces light colorScheme on initializeTheme', () => {
        initializeTheme();

        expect(classSet.has('dark')).toBe(false);
        expect(styleRecord.colorScheme).toBe('light');
    });

    it('ignores dark and system theme requests in updateTheme and updateAppearance', () => {
        const { appearance, resolvedAppearance, updateAppearance } =
            useAppearance();

        expect(appearance.value).toBe('light');
        expect(resolvedAppearance.value).toBe('light');

        updateTheme('dark');
        expect(classSet.has('dark')).toBe(false);
        expect(styleRecord.colorScheme).toBe('light');

        classSet.add('dark');
        updateAppearance('dark');
        expect(appearance.value).toBe('light');
        expect(resolvedAppearance.value).toBe('light');
        expect(classSet.has('dark')).toBe(false);
        expect(styleRecord.colorScheme).toBe('light');

        classSet.add('dark');
        updateAppearance('system');
        expect(appearance.value).toBe('light');
        expect(resolvedAppearance.value).toBe('light');
        expect(classSet.has('dark')).toBe(false);
    });
});
