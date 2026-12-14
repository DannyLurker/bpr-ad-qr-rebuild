import inertia from "@inertiajs/vite";
import { wayfinder } from "@laravel/vite-plugin-wayfinder";
import tailwindcss from "@tailwindcss/vite";
import vue from "@vitejs/plugin-vue";
import laravel from "laravel-vite-plugin";
import { defineConfig, lazyPlugins } from "vite-plus";

const dockerDev = process.env.VITE_DOCKER_DEV === "true";
const devOrigin =
    process.env.VITE_ORIGIN ||
    (dockerDev ? process.env.APP_URL || "https://localhost" : undefined);

// makesure the ipconfig match to device ip address, otherwise hmr will not work
const hmrHost = process.env.VITE_HMR_HOST || "192.168.10.252";
const hmrClientPort =
    process.env.VITE_HMR_CLIENT_PORT ||
    (dockerDev ? process.env.APP_HTTPS_PORT || "443" : undefined);
const dockerAllowedHosts = [
    ...(devOrigin ? [new URL(devOrigin).hostname] : []),
    ...(process.env.LAN_HOSTNAME ? [process.env.LAN_HOSTNAME] : []),
    ...(process.env.LAN_IP ? [process.env.LAN_IP] : []),
    hmrHost,
    "localhost",
    "127.0.0.1",
    "::1",
];

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ["resources/css/app.css", "resources/js/app.ts"],
            refresh: true,
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        host: "0.0.0.0",
        ...(devOrigin ? { origin: devOrigin } : {}),
        ...(dockerDev
            ? { allowedHosts: [...new Set(dockerAllowedHosts)] }
            : {}),
        port: 5173,
        strictPort: true,
        hmr: {
            host: hmrHost,
            ...(process.env.VITE_HMR_PROTOCOL ||
            hmrClientPort ||
            process.env.VITE_HMR_PATH ||
            process.env.VITE_HMR_HOST
                ? {
                      ws: {
                          ...(process.env.VITE_HMR_PROTOCOL
                              ? { protocol: process.env.VITE_HMR_PROTOCOL }
                              : {}),
                          ...(hmrClientPort
                              ? {
                                    clientPort: Number(hmrClientPort),
                                }
                              : {}),
                          ...(process.env.VITE_HMR_PATH
                              ? { path: process.env.VITE_HMR_PATH }
                              : {}),
                          ...(process.env.VITE_HMR_HOST
                              ? { host: process.env.VITE_HMR_HOST }
                              : {}),
                      },
                  }
                : {}),
        },
        watch: {
            ...(process.env.VITE_USE_POLLING === "true"
                ? { usePolling: true }
                : {}),
            ignored: [
                "**/.agents/**",
                "**/.claude/**",
                "**/.cursor/**",
                "**/.junie/**",
                "**/vendor/**",
            ],
        },
    },
    lint: {
        ignorePatterns: [
            "vendor/**",
            "node_modules/**",
            "public/**",
            "bootstrap/ssr/**",
            "tailwind.config.js",
            "resources/js/actions/**",
            "resources/js/components/ui/*",
            "resources/js/routes/**",
            "resources/js/types/open-api.d.ts",
            "resources/js/wayfinder/**",
            ".agents/**",
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: "css",
        ignorePatterns: [
            ".github/**",
            "composer.json",
            "resources/js/components/ui/*",
            "resources/js/types/open-api.d.ts",
            "resources/views/mail/*",
            ".agents/**",
        ],
        sortTailwindcss: {
            functions: ["clsx", "cn", "cva"],
            stylesheet: "resources/css/app.css",
        },
    },
});
