import { createRouter, createWebHashHistory, RouteLocationNormalized } from 'vue-router'
import { useBackendStore } from '@/store/backend'
import { useAuthStore } from '@/store/auth'
import { useLanguagesStore } from '@/store/languages'
import routes from './routes'
import { useRecordViewStore } from '@/views/RecordView/RecordViewStore'
import { useACL } from '@/composables/useACL'
import { useStatusBoxesStore } from '@/store/statusBoxes'
import { useReturnLocationStore } from '@/store/returnLocation'
import { unsavedChangesGuard } from './guards/unsavedChangesGuard'

const router = createRouter({
    history: createWebHashHistory(window.location.pathname),
    routes,
})

router.beforeEach(async (to, from) => {
    if (to.meta?.entryPoint) {
        return
    }
    const backend = useBackendStore()
    if (!backend.isInstalled) {
        return { name: 'install' }
    }
    const auth = useAuthStore()
    if (!backend.isInit) {
        if (to.meta?.isMcpLogin) {
            // MCP consent login renders before full init — just release the global spinner.
            backend.initialLoading = false
        } else {
            await backend.init()
        }
    }
    if (to.meta?.auth !== false && !auth.user?.id) {
        sessionStorage.setItem('auth_redirect', to.fullPath)
        return { name: 'auth-login', query: { redirect: to.path } }
    }
    if (to.meta?.adminOnly && !auth.user?.is_admin) {
        return { name: 'dashboard' }
    }
    if (auth.user?.id && to.name === 'auth-login') {
        const redirect = sessionStorage.getItem('auth_redirect')
        if (redirect && redirect !== to.fullPath) {
            sessionStorage.removeItem('auth_redirect')
            return redirect
        }
    }
    if (auth.user?.show_login_wizard && to.name !== 'setup-wizard') {
        return { name: 'setup-wizard' }
    }
    if (to.meta?.auth === false && auth.user?.id && !to.meta?.isMcpLogin) {
        return { name: 'dashboard' }
    }
    if (checkPermissions(to) === false) return false
    if (to.name === 'list') {
        const module = to.params.module?.toString()
        const legacy_list_params = {
            name: 'module-view',
            params: {
                module,
                action: 'index',
            },
        };
        if (backend.initData?.legacy_views?.[module]?.list) {
            return legacy_list_params;
        }
        if (backend.initData?.legacy_views?.[module]?.list === undefined) {
            console.warn('Legacy views not defined for module: ' + module + ". Using legacy list view.");
            return legacy_list_params;
        }
    } else if (to.name === 'record') {
        const module = to.params.module?.toString()
        if (backend.initData?.legacy_views?.[module]?.record) {
            return {
                name: 'module-view',
                params: {
                    module,
                    action: to.path.split('/')[3] || 'DetailView',
                    record: to.params.id,
                },
                query: to.query,
            }
        }
    }
})

function checkPermissions(to: RouteLocationNormalized): boolean | void {
    if (!to.params.module) return

    const view = to.name === 'list' || (to.name === 'module-view' && to.params.action === 'index') ? 'list' :
        (to.name === 'record' && !to.params.id) || (to.name === 'module-view' && to.params.action === 'EditView') ? 'edit' :
            (to.name === 'record' && to.params.id) || (to.name === 'module-view' && to.params.action === 'DetailView') ? 'view' : '';

    if (!view) return

    const access = useACL().hasAccess(to.params.module, view, true, true)

    if (!access) {
        useStatusBoxesStore().showStatus(
            view === 'list' ? 'module_access_error' : 'record_access_error',
            {
                type: 'error',
                message: useLanguagesStore().label(
                    view === 'list' ? 'LBL_MINT4_NO_ACCESS_TO_MODULE' : 'LBL_MINT4_NO_ACCESS_TO_RECORD'
                ),
                autoClose: true,
            }
        )
        return false
    }

    return true
}

// router.beforeEach((to, from) => {
//     const backend = useBackendStore()
//     const auth = useAuthStore()
//     // if (backend.initialLoading) {
//     //     return
//     // }
//     if (to.meta?.auth !== false && !auth.user?.id) {
//         return { name: 'auth-login' }
//     }
//     if (to.meta?.auth === false && auth.user?.id) {
//         return { name: 'dashboard' }
//     }
//     if (to.name === 'list') {
//         const module = to.params.module?.toString()
//         if (backend.initData?.legacy_views?.[module]?.list) {
//             return {
//                 name: 'module-view',
//                 params: {
//                     module,
//                     action: 'index',
//                 },
//             }
//         }
//     } else if (to.name === 'record') {
//         const module = to.params.module?.toString()
//         if (backend.initData?.legacy_views?.[module]?.record) {
//             return {
//                 name: 'module-view',
//                 params: {
//                     module,
//                     action: 'DetailView',
//                 },
//             }
//         }
//     }
// })

// Registered after the guard above on purpose: a navigation that guard rejects outright (no ACL for the
// target) must not cost the user their changes, and a navigation it answers with a redirect restarts the
// chain, so the question is asked once — for the target the user actually reaches.
router.beforeEach(unsavedChangesGuard)

router.afterEach(async (to, from) => {
    const languages = useLanguagesStore()
    const backend = useBackendStore()
    const regex = /\/modules\/([^/?]+)/
    const match = to.fullPath.match(regex)
    const module = match ? match[1] : ''
    const recordViewStore = useRecordViewStore()
    if (!module && to.name !== 'dashboard') {
        return
    }
    if (module && !languages.languages.modules[module]) {
        await languages.fetchModuleLanguage(module)
    }
    if (to.name === 'dashboard') {
        document.title = `${languages.label('LBL_DASHBOARD')} | ${backend.initData?.systemName}`
    } else if (
        to.name === 'record' &&
        module === recordViewStore.bean?.module_name &&
        languages.languages.modules[module]
    ) {
        document.title = `${recordViewStore.bean?.attributes.name} | ${languages.label('LBL_MODULE_NAME', module)} | ${backend.initData?.systemName
            }`
    } else if (languages.languages.modules[module]) {
        document.title = `${languages.label('LBL_MODULE_NAME', module)} | ${backend.initData?.systemName}`
    }
})

// A remembered return location only makes sense while the user is on the journey it was captured
// for. Wandering off - the menu, the search, another module - drops it, so that entering the
// calendar from scratch still opens the current week. #191870
router.afterEach((to, from) => {
    const returnLocation = useReturnLocationStore()
    const origin = returnLocation.peek()
    if (!origin || returnLocation.isOnJourney(to.path)) {
        return
    }
    // Saving a new record replaces its temporary address with the saved record's own one
    // (see useBean's save). That is the same journey continuing, not a departure.
    const savedNewRecord =
        from.path === origin.recordPath &&
        to.name === 'record' &&
        to.params.module === from.params.module
    if (savedNewRecord) {
        return returnLocation.followRecord(to.path)
    }
    returnLocation.clear()
})

export default router
