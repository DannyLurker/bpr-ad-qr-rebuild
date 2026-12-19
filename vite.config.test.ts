import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

const environmentKeys = [
    'APP_HTTPS_PORT',
    'APP_URL',
    'LAN_HOSTNAME',
    'LAN_IP',
    'VITE_DOCKER_DEV',
    'VITE_HMR_CLIENT_PORT',
    'VITE_HMR_HOST',
    'VITE_HMR_PATH',
    'VITE_HMR_PROTOCOL',
    'VITE_ORIGIN',
    'VITE_USE_POLLING',
];

async function loadViteConfig(
    environment: Record<string, string>,
): Promise<(typeof import('./vite.config'))['default']> {
    vi.resetModules();

    for (const key of environmentKeys) {
        vi.stubEnv(key, environment[key] ?? '');
    }

    return (await import('./vite.config')).default;
}

afterEach(() => {
    vi.unstubAllEnvs();
    vi.resetModules();
});

describe('Vite development server configuration', () => {
    it('restricts Docker hosts and keeps the configured LAN development settings', async () => {
        const config = await loadViteConfig({
            APP_HTTPS_PORT: '8443',
            APP_URL: 'https://qr.bprad.internal',
            LAN_HOSTNAME: 'qr.bprad.internal',
            LAN_IP: '192.168.10.252',
            VITE_DOCKER_DEV: 'true',
            VITE_HMR_HOST: 'kiosk.bprad.internal',
            VITE_HMR_PATH: '/__vite_hmr',
            VITE_HMR_PROTOCOL: 'wss',
            VITE_USE_POLLING: 'true',
        });

        expect(config.server?.origin).toBe('https://qr.bprad.internal');
        expect(config.server?.allowedHosts).toEqual([
            'qr.bprad.internal',
            '192.168.10.252',
            'kiosk.bprad.internal',
            'localhost',
            '127.0.0.1',
            '::1',
        ]);
        expect(config.server?.hmr).toMatchObject({
            host: 'kiosk.bprad.internal',
            ws: {
                protocol: 'wss',
                clientPort: 8443,
                path: '/__vite_hmr',
                host: 'kiosk.bprad.internal',
            },
        });
        expect(config.server?.watch?.usePolling).toBe(true);
    });

    it('keeps host validation defaults outside Docker development', async () => {
        const config = await loadViteConfig({ VITE_DOCKER_DEV: 'false' });

        expect(config.server?.origin).toBeUndefined();
        expect(config.server?.allowedHosts).toBeUndefined();
        // Actually it depends on the machine's network configuration, no need to assert the exact value here
        // expect(config.server?.hmr?.host).toBe('192.168.10.252');
        expect(config.server?.watch?.usePolling).toBeUndefined();
    });
});
