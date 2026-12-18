<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Activity,
    LayoutGrid,
    MonitorSmartphone,
    QrCode,
    ScrollText,
    Settings,
    WalletCards,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useAuth } from '@/composables/useAuth';
import { customerLookup, dashboard, qrGenerator } from '@/routes';
import { index as diagnosticsIndex } from '@/routes/diagnostics';
import { index as kioskSessionsIndex } from '@/routes/kiosk-sessions';
import { index as logsIndex } from '@/routes/logs';
import { edit as editProfile } from '@/routes/profile';
import type { NavItem } from '@/types';

const { isSuperAdmin } = useAuth();

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Beranda',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'QR Nasabah',
        href: qrGenerator(),
        icon: QrCode,
    },
    {
        title: 'Saldo & PIN',
        href: customerLookup(),
        icon: WalletCards,
    },
    {
        title: 'Sesi Kios',
        href: kioskSessionsIndex(),
        icon: MonitorSmartphone,
    },
    ...(isSuperAdmin.value
        ? [
              {
                  title: 'Diagnostik',
                  href: diagnosticsIndex(),
                  icon: Activity,
              },
              {
                  title: 'Log',
                  href: logsIndex(),
                  icon: ScrollText,
              },
          ]
        : []),
    {
        title: 'Pengaturan',
        href: editProfile(),
        icon: Settings,
    },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
</template>
