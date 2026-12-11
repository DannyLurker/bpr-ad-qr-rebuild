import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    createRenderer,
    createSSRApp,
    defineComponent,
    h,
    nextTick,
    ref,
    type Component,
} from 'vue';
import { renderToString } from 'vue/server-renderer';
import KioskExitDialog from '@/components/kiosk/KioskExitDialog.vue';
import KioskFullscreenGate from '@/components/kiosk/KioskFullscreenGate.vue';
import KioskSessionEndedOverlay from '@/components/kiosk/KioskSessionEndedOverlay.vue';
import { useKioskExitDialog } from '@/composables/useKioskExitDialog';
import { useKioskExitHotspot } from '@/composables/useKioskExitHotspot';
import { useKioskFullscreen } from '@/composables/useKioskFullscreen';
import { useKioskHeartbeat } from '@/composables/useKioskHeartbeat';
import { apiRequest } from '@/lib/apiClient';

const mockForm = vi.hoisted(() => ({
    clearErrors: vi.fn(),
    errors: {} as Record<string, string>,
    form: undefined as
        | {
              email: string;
              password: string;
              processing: boolean;
          }
        | undefined,
    post: vi.fn(),
    processing: false,
    reset: vi.fn(),
}));

vi.mock('@/lib/apiClient', () => ({ apiRequest: vi.fn() }));
vi.mock('@/routes', () => ({ login: () => '/login' }));
vi.mock('@/routes/kiosk', () => ({ exit: { url: () => '/kiosk/exit' } }));

vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h, reactive } = await import('vue');

    return {
        Link: defineComponent({
            props: { href: { type: String, required: true } },
            setup(props, { slots }) {
                return () => h('a', { href: props.href }, slots.default?.());
            },
        }),
        useForm: () => {
            const form = reactive({
                email: '',
                password: '',
                processing: mockForm.processing,
                errors: { ...mockForm.errors },
                post: mockForm.post,
                reset: mockForm.reset,
                clearErrors: mockForm.clearErrors,
            });

            mockForm.form = form;

            return form;
        },
    };
});

vi.mock('@/components/AppLogo.vue', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        default: defineComponent({
            setup() {
                return () => h('span', 'BPR Agra Dhana');
            },
        }),
    };
});

vi.mock('@lucide/vue', async () => {
    const { defineComponent, h } = await import('vue');
    const icon = (name: string) =>
        defineComponent({
            setup() {
                return () => h('span', { 'data-icon': name });
            },
        });

    return {
        Expand: icon('expand'),
        KeyRound: icon('key-round'),
        LogIn: icon('log-in'),
        MonitorCheck: icon('monitor-check'),
    };
});

vi.mock('@/components/ui/button', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        Button: defineComponent({
            setup(_, { attrs, slots }) {
                return () => h('button', attrs, slots.default?.());
            },
        }),
    };
});

vi.mock('@/components/ui/dialog', async () => {
    const { defineComponent, h } = await import('vue');
    const slotComponent = (tag: string) =>
        defineComponent({
            setup(_, { attrs, slots }) {
                return () => h(tag, attrs, slots.default?.());
            },
        });

    return {
        Dialog: defineComponent({
            props: { open: { type: Boolean, default: false } },
            setup(props, { slots }) {
                return () =>
                    props.open
                        ? h('div', { role: 'dialog' }, slots.default?.())
                        : null;
            },
        }),
        DialogContent: slotComponent('section'),
        DialogDescription: slotComponent('p'),
        DialogFooter: slotComponent('footer'),
        DialogHeader: slotComponent('header'),
        DialogTitle: slotComponent('h2'),
    };
});

vi.mock('@/components/ui/input', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        Input: defineComponent({
            props: { modelValue: { type: String, default: '' } },
            emits: ['update:modelValue'],
            setup(props, { attrs, emit }) {
                return () =>
                    h('input', {
                        ...attrs,
                        value: props.modelValue,
                        onInput: (event: Event) => {
                            emit(
                                'update:modelValue',
                                (event.target as HTMLInputElement).value,
                            );
                        },
                    });
            },
        }),
    };
});

vi.mock('@/components/ui/label', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        Label: defineComponent({
            setup(_, { attrs, slots }) {
                return () => h('label', attrs, slots.default?.());
            },
        }),
    };
});

vi.mock('@/components/ui/spinner', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        Spinner: defineComponent({
            setup() {
                return () => h('span', { 'data-spinner': true });
            },
        }),
    };
});

vi.mock('@/components/InputError.vue', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        default: defineComponent({
            props: { message: { type: String, default: '' } },
            setup(props, { attrs }) {
                return () =>
                    props.message ? h('p', attrs, props.message) : null;
            },
        }),
    };
});

type TestNode = { children: TestNode[]; parent: TestNode | null };

const makeNode = (): TestNode => ({ children: [], parent: null });

const renderer = createRenderer<TestNode, TestNode>({
    patchProp: () => {},
    insert(node, parent, anchor) {
        node.parent = parent;
        const index = anchor ? parent.children.indexOf(anchor) : -1;
        parent.children.splice(
            index < 0 ? parent.children.length : index,
            0,
            node,
        );
    },
    remove(node) {
        if (node.parent) {
            node.parent.children.splice(node.parent.children.indexOf(node), 1);
        }
    },
    createElement: makeNode,
    createText: makeNode,
    createComment: makeNode,
    setText: () => {},
    setElementText: () => {},
    parentNode: (node) => node.parent,
    nextSibling(node) {
        if (!node.parent) {
            return null;
        }

        return (
            node.parent.children[node.parent.children.indexOf(node) + 1] ?? null
        );
    },
});

const mount = (component: Component) => {
    const root = makeNode();
    const app = renderer.createApp(component);

    app.mount(root);

    return { unmount: () => app.unmount() };
};

const renderSsr = async (
    component: Component,
    props: Record<string, unknown> = {},
): Promise<string> => {
    const app = createSSRApp({ render: () => h(component, props) });

    return renderToString(app);
};

const originalDocument = globalThis.document;

type MockDocument = {
    fullscreenElement: object | null;
    fullscreenEnabled: boolean;
    documentElement: {
        requestFullscreen?: ReturnType<typeof vi.fn>;
    };
    addEventListener: ReturnType<typeof vi.fn>;
    removeEventListener: ReturnType<typeof vi.fn>;
};

const installMockDocument = ({
    fullscreenEnabled = true,
    requestFullscreen,
}: {
    fullscreenEnabled?: boolean;
    requestFullscreen?: ((document: MockDocument) => Promise<void>) | null;
} = {}) => {
    const listeners = new Map<string, EventListener>();
    const mockDocument: MockDocument = {
        fullscreenElement: null,
        fullscreenEnabled,
        documentElement: {},
        addEventListener: vi.fn((name: string, listener: EventListener) => {
            listeners.set(name, listener);
        }),
        removeEventListener: vi.fn((name: string) => {
            listeners.delete(name);
        }),
    };

    if (requestFullscreen !== null) {
        mockDocument.documentElement.requestFullscreen = vi.fn(() =>
            (requestFullscreen ?? (async () => {}))(mockDocument),
        );
    }

    Object.defineProperty(globalThis, 'document', {
        value: mockDocument,
        configurable: true,
        writable: true,
    });

    return { listeners, mockDocument };
};

const mountFullscreen = () => {
    let fullscreen: ReturnType<typeof useKioskFullscreen> | undefined;
    const Harness = defineComponent({
        setup() {
            fullscreen = useKioskFullscreen();

            return () => h('div');
        },
    });
    const mounted = mount(Harness);

    if (!fullscreen) {
        throw new Error('useKioskFullscreen did not initialize');
    }

    return { fullscreen, mounted };
};

const elementText = (html: string, tag: string, id: string): string | null => {
    const match = html.match(
        new RegExp(`<${tag}[^>]*id="${id}"[^>]*>([\\s\\S]*?)</${tag}>`),
    );

    return match
        ? match[1]
              .replace(/<[^>]+>/g, '')
              .replace(/\s+/g, ' ')
              .trim()
        : null;
};

describe('kiosk fullscreen gate', () => {
    const supportedCopy =
        'Untuk menjaga kenyamanan dan keamanan layanan, aktifkan layar penuh sebelum menggunakan terminal.';
    const unsupportedCopy =
        'Browser ini tidak mendukung mode layar penuh. Silakan hubungi petugas untuk melanjutkan layanan.';

    afterEach(() => {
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

    it('tracks fullscreen changes and requests fullscreen on activation (AC-4)', async () => {
        const { listeners, mockDocument } = installMockDocument({
            requestFullscreen: async (document) => {
                document.fullscreenElement = document.documentElement;
            },
        });
        const { fullscreen, mounted } = mountFullscreen();

        expect(fullscreen.isSupported.value).toBe(true);
        expect(fullscreen.isFullscreen.value).toBe(false);

        await fullscreen.enterFullscreen();
        listeners.get('fullscreenchange')?.(new Event('fullscreenchange'));

        expect(
            mockDocument.documentElement.requestFullscreen,
        ).toHaveBeenCalledOnce();
        expect(fullscreen.isFullscreen.value).toBe(true);

        mockDocument.fullscreenElement = null;
        listeners.get('fullscreenchange')?.(new Event('fullscreenchange'));

        expect(fullscreen.isFullscreen.value).toBe(false);
        mounted.unmount();
        expect(mockDocument.removeEventListener).toHaveBeenCalledOnce();
    });

    it('reports an unsupported browser when fullscreen is disabled (AC-4)', async () => {
        const { mockDocument } = installMockDocument({
            fullscreenEnabled: false,
        });
        const { fullscreen, mounted } = mountFullscreen();

        expect(fullscreen.isSupported.value).toBe(false);
        await fullscreen.enterFullscreen();

        expect(
            mockDocument.documentElement.requestFullscreen,
        ).not.toHaveBeenCalled();
        expect(fullscreen.activationError.value).toBeNull();
        mounted.unmount();
    });

    it('reports an unsupported browser when the Fullscreen API is missing (AC-4)', async () => {
        const { mockDocument } = installMockDocument({
            requestFullscreen: null,
        });
        const { fullscreen, mounted } = mountFullscreen();

        expect(fullscreen.isSupported.value).toBe(false);
        expect('requestFullscreen' in mockDocument.documentElement).toBe(false);

        await fullscreen.enterFullscreen();

        expect(fullscreen.activationError.value).toBeNull();
        mounted.unmount();
    });

    it('shows the Indonesian error when the browser rejects fullscreen (AC-4)', async () => {
        installMockDocument({
            requestFullscreen: async () => {
                throw new Error('fullscreen denied');
            },
        });
        const { fullscreen, mounted } = mountFullscreen();

        await fullscreen.enterFullscreen();

        expect(fullscreen.activationError.value).toBe(
            'Layar penuh tidak dapat diaktifkan. Silakan coba kembali.',
        );
        mounted.unmount();
    });

    it('renders the exact supported and unsupported gate copy (AC-4)', async () => {
        const unsupported = await renderSsr(KioskFullscreenGate, {
            isSupported: false,
            activationError: null,
        });
        const supported = await renderSsr(KioskFullscreenGate, {
            isSupported: true,
            activationError: 'Layar penuh gagal diaktifkan.',
        });

        expect(elementText(supported, 'h1', 'kiosk-fullscreen-title')).toBe(
            'Aktifkan Layar Penuh',
        );
        expect(
            elementText(supported, 'p', 'kiosk-fullscreen-description'),
        ).toBe(supportedCopy);
        expect(elementText(unsupported, 'h1', 'kiosk-fullscreen-title')).toBe(
            'Layar Penuh Tidak Tersedia',
        );
        expect(
            elementText(unsupported, 'p', 'kiosk-fullscreen-description'),
        ).toBe(unsupportedCopy);

        expect(supported).not.toContain('Layar Penuh Tidak Tersedia');
        expect(supported).not.toContain(unsupportedCopy);
        expect(unsupported).not.toContain(supportedCopy);
        expect(unsupported).not.toContain('Aktifkan Layar Penuh</button>');

        expect(supported).toContain('role="alert"');
        expect(supported).toContain('Layar penuh gagal diaktifkan.');
    });

    it('announces the gate as a labelled modal dialog (AC-4)', async () => {
        const html = await renderSsr(KioskFullscreenGate, {
            isSupported: true,
            activationError: null,
        });

        expect(html).toContain('role="dialog"');
        expect(html).toContain('aria-modal="true"');
        expect(html).toContain('aria-labelledby="kiosk-fullscreen-title"');
        expect(html).toContain(
            'aria-describedby="kiosk-fullscreen-description"',
        );

        expect(elementText(html, 'h1', 'kiosk-fullscreen-title')).toBe(
            'Aktifkan Layar Penuh',
        );
        expect(elementText(html, 'p', 'kiosk-fullscreen-description')).toBe(
            supportedCopy,
        );
    });
});

describe('kiosk ended session overlay', () => {
    it('blocks the page and links the customer back to login', async () => {
        const html = await renderSsr(KioskSessionEndedOverlay);

        expect(html).toContain('role="alertdialog"');
        expect(html).toContain('Sesi Kios Berakhir');
        expect(html).toContain('Masuk Kembali');
        expect(html).toContain('href="/login"');
    });
});

describe('kiosk exit hotspot', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('opens after the configured number of clicks inside the window', () => {
        const onOpen = vi.fn();
        let registerClick: () => void;
        const Harness = defineComponent({
            setup() {
                registerClick = useKioskExitHotspot(3, 2000, onOpen);

                return () => h('div');
            },
        });
        const mounted = mount(Harness);

        registerClick!();
        registerClick!();
        expect(onOpen).not.toHaveBeenCalled();
        registerClick!();

        expect(onOpen).toHaveBeenCalledOnce();
        mounted.unmount();
    });

    it('starts a new count after the click window expires', () => {
        const onOpen = vi.fn();
        let registerClick: () => void;
        const Harness = defineComponent({
            setup() {
                registerClick = useKioskExitHotspot(3, 2000, onOpen);

                return () => h('div');
            },
        });
        const mounted = mount(Harness);

        registerClick!();
        registerClick!();
        vi.advanceTimersByTime(2000);
        registerClick!();

        expect(onOpen).not.toHaveBeenCalled();
        mounted.unmount();
    });
});

describe('kiosk exit dialog', () => {
    beforeEach(() => {
        mockForm.clearErrors.mockClear();
        mockForm.post.mockClear();
        mockForm.reset.mockClear();
        mockForm.errors = {};
        mockForm.processing = false;
        mockForm.form = undefined;
    });

    it('renders credential fields and communicates errors and processing', async () => {
        mockForm.errors = { email: 'Kredensial Admin tidak valid.' };
        mockForm.processing = true;
        const html = await renderSsr(KioskExitDialog, { open: true });

        expect(html).toContain('role="dialog"');
        expect(html).toContain('Keluar dari Kios');
        expect(html).toContain('id="kiosk-exit-email"');
        expect(html).toContain('id="kiosk-exit-password"');
        expect(html).toContain('aria-invalid="true"');
        expect(html).toContain('Kredensial Admin tidak valid.');
        expect(html).toContain('disabled');
    });

    it('submits credentials and clears the password and errors when closed', async () => {
        const open = ref(true);
        let exitDialog: ReturnType<typeof useKioskExitDialog>;
        const Harness = defineComponent({
            setup() {
                exitDialog = useKioskExitDialog(open);

                return () => h('div');
            },
        });
        const mounted = mount(Harness);

        exitDialog!.form.email = 'admin@example.test';
        exitDialog!.form.password = 'secret-password';
        exitDialog!.submitExitRequest();

        expect(mockForm.post).toHaveBeenCalledWith(
            '/kiosk/exit',
            expect.objectContaining({ preserveScroll: true }),
        );

        const options = mockForm.post.mock.calls[0]?.[1] as {
            onFinish: () => void;
        };
        options.onFinish();
        expect(mockForm.reset).toHaveBeenCalledWith('password');

        open.value = false;
        await nextTick();

        expect(mockForm.reset).toHaveBeenCalledWith();
        expect(mockForm.clearErrors).toHaveBeenCalledOnce();
        mounted.unmount();
    });
});

describe('kiosk heartbeat', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.mocked(apiRequest).mockReset();
    });
    afterEach(() => vi.useRealTimers());

    it('ends the kiosk session on 401 and stops future heartbeat requests', async () => {
        vi.mocked(apiRequest).mockResolvedValue({
            ok: false,
            status: 401,
            message: 'Sesi tidak terautentikasi.',
            error: { code: 'UNAUTHENTICATED', details: null },
            meta: null,
        });
        let heartbeat: ReturnType<typeof useKioskHeartbeat>;
        const Harness = defineComponent({
            setup() {
                heartbeat = useKioskHeartbeat(30);

                return () => h('div');
            },
        });
        const mounted = mount(Harness);

        await vi.waitFor(() => {
            expect(heartbeat!.sessionEnded.value).toBe(true);
        });
        expect(apiRequest).toHaveBeenCalledOnce();

        await vi.advanceTimersByTimeAsync(60000);
        expect(apiRequest).toHaveBeenCalledOnce();
        mounted.unmount();
    });
});
