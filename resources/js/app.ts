import { createInertiaApp } from '@inertiajs/vue3';
import { configureEcho } from '@laravel/echo-vue';
import axios from 'axios';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import type { ChannelAuthorizationCallback } from 'pusher-js';
import { initializeTheme } from '@/composables/useAppearance';
import PlatformAdminLayout from '@/layouts/app/PlatformAdminLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import MailboxLayout from '@/layouts/mailbox/Layout.vue';
import ProjectLayout from '@/layouts/projects/ProjectLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import WorkspaceSettingsLayout from '@/layouts/workspaces/SettingsLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

if (typeof window !== 'undefined') {
    window.axios = axios;
    window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

    window.Pusher = Pusher;

    configureEcho({
        broadcaster: 'reverb',
    });

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
        authorizer: (channel: any) => {
            return {
                authorize: (
                    socketId: string,
                    callback: ChannelAuthorizationCallback,
                ) => {
                    axios
                        .post('/broadcasting/auth', {
                            socket_id: socketId,
                            channel_name: channel.name,
                        })
                        .then((response) => {
                            callback(null, response.data);
                        })
                        .catch((error) => {
                            callback(error, null);
                        });
                },
            };
        },
    });
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name === 'workspaces/Public':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('Admin/'):
                return PlatformAdminLayout;
            case name === 'settings/Billing':
                return AppLayout;
            case name.startsWith('Mailbox/'):
                return [AppLayout, MailboxLayout];
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('workspaces/settings/'):
                return [AppLayout, WorkspaceSettingsLayout];
            case name === 'projects/Create' || name === 'projects/Index':
                return AppLayout;
            case name.startsWith('projects/'):
                return [AppLayout, ProjectLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

if (typeof window !== 'undefined') {
    initializeTheme();
    initializeFlashToast();
}
