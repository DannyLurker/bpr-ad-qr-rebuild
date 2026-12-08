import type { Component } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import KioskLayout from '@/layouts/KioskLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';

export type PageLayout = Component | [Component, Component] | null;

/**
 * Resolve the layout for an Inertia page by its component name.
 *
 * Kiosk pages use their own shell so the back-office sidebar never leaks into
 * the lobby device surface.
 */
export function resolveLayout(name: string): PageLayout {
    switch (true) {
        case name.startsWith('auth/'):
            return AuthLayout;
        case name.startsWith('kiosk/'):
            return KioskLayout;
        case name.startsWith('settings/'):
            return [AppLayout, SettingsLayout];
        default:
            return AppLayout;
    }
}
