import type { Page, PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { logout } from '@/routes';
import { forceChange } from '@/routes/password';
import type { User } from '@/types/auth';

type AuthUserFlag = Pick<User, 'must_change_password'>;

export interface AuthGuardOptions {
    initialUser?: AuthUserFlag | null;
    redirect?: (url: string) => void;
}

export function normalizePathname(targetUrl: URL | string): string {
    try {
        const parsed =
            targetUrl instanceof URL
                ? targetUrl
                : new URL(targetUrl, 'http://localhost');

        return parsed.pathname.replace(/\/+$/, '') || '/';
    } catch {
        const pathOnly = String(targetUrl).split(/[?#]/)[0] || '/';

        return pathOnly.replace(/\/+$/, '') || '/';
    }
}

export function isForcePasswordChangeExempt(
    targetUrl: URL | string,
    method = 'get',
): boolean {
    const pathname = normalizePathname(targetUrl);
    const normalizedMethod = method.toLowerCase();

    if (pathname === normalizePathname(forceChange.url())) {
        return true;
    }

    if (
        pathname === normalizePathname(logout.url()) &&
        normalizedMethod === 'post'
    ) {
        return true;
    }

    return false;
}

export function shouldAllowClientNavigation(
    targetUrl: URL | string,
    method: string,
    user: AuthUserFlag | null | undefined,
): boolean {
    if (!user?.must_change_password) {
        return true;
    }

    return isForcePasswordChangeExempt(targetUrl, method);
}

function readInitialAuthUser(): AuthUserFlag | null {
    if (typeof document === 'undefined') {
        return null;
    }

    try {
        const rawPage = document.getElementById('app')?.dataset.page;

        if (!rawPage) {
            return null;
        }

        const parsed = JSON.parse(rawPage) as {
            props?: { auth?: { user?: AuthUserFlag | null } };
        };

        return parsed.props?.auth?.user ?? null;
    } catch {
        return null;
    }
}

function extractUserFromPage(page: Page | undefined): AuthUserFlag | null {
    const auth = page?.props?.auth as
        | { user?: AuthUserFlag | null }
        | undefined;

    return auth?.user ?? null;
}

export function initializeAuthGuard(
    options: AuthGuardOptions = {},
): () => void {
    let currentUser: AuthUserFlag | null =
        options.initialUser !== undefined
            ? options.initialUser
            : readInitialAuthUser();

    const redirectToForceChange =
        options.redirect ??
        ((url: string) => {
            router.visit(url, { replace: true });
        });

    const removeBefore = router.on('before', (event) => {
        const visit = (event as CustomEvent<{ visit?: PendingVisit }>).detail
            ?.visit;

        if (!visit) {
            return true;
        }

        if (
            !shouldAllowClientNavigation(visit.url, visit.method, currentUser)
        ) {
            event.preventDefault();

            if (
                typeof window !== 'undefined' &&
                normalizePathname(window.location.pathname) !==
                    normalizePathname(forceChange.url())
            ) {
                redirectToForceChange(forceChange.url());
            }

            return false;
        }

        return true;
    });

    const removeNavigate = router.on('navigate', (event) => {
        const page = (event as CustomEvent<{ page?: Page }>).detail?.page;
        currentUser = extractUserFromPage(page);

        if (
            currentUser?.must_change_password &&
            page?.url &&
            !isForcePasswordChangeExempt(page.url, 'get')
        ) {
            redirectToForceChange(forceChange.url());
        }
    });

    const removeSuccess = router.on('success', (event) => {
        const page = (event as CustomEvent<{ page?: Page }>).detail?.page;
        currentUser = extractUserFromPage(page);
    });

    return () => {
        removeBefore();
        removeNavigate();
        removeSuccess();
    };
}
