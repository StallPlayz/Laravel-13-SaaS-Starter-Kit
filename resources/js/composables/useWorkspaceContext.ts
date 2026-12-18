import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Workspace } from '@/types';

export function useWorkspaceContext() {
    const page = usePage();
    const availableWorkspaces = computed(
        () => page.props.auth.availableWorkspaces || [],
    );
    const routeWorkspace = computed(
        () => page.props.workspace as Workspace | undefined,
    );

    const activeWorkspace = computed(() => {
        const workspace = routeWorkspace.value;

        return (
            availableWorkspaces.value.find(
                (availableWorkspace) =>
                    availableWorkspace.id === workspace?.id,
            ) ??
            workspace ??
            page.props.auth.activeWorkspace
        );
    });

    const currentRole = computed(() => {
        const workspace = routeWorkspace.value;

        if (!workspace) {
            return page.props.auth.currentRole;
        }

        const matchingWorkspace = availableWorkspaces.value.find(
            (availableWorkspace) => availableWorkspace.id === workspace.id,
        );

        return (
            matchingWorkspace?.pivot?.role ??
            (workspace.id === page.props.auth.activeWorkspace?.id
                ? page.props.auth.currentRole
                : null)
        );
    });

    return { activeWorkspace, availableWorkspaces, currentRole };
}
