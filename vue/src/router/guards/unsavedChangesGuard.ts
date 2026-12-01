import { RouteLocationNormalized } from 'vue-router'
import { useRecordViewStore } from '@/views/RecordView/RecordViewStore'

/**
 * Stops a navigation that would silently drop changes the user entered in a record form, letting them
 * either abandon those changes or stay in the form and save them.
 *
 * Registered as a global guard instead of a component leave guard on purpose: the subpanel edit and
 * create actions jump from one record's EditView straight to another's, which reuses the RecordView
 * component and therefore never fires `beforeRouteLeave`.
 */
export async function unsavedChangesGuard(to: RouteLocationNormalized): Promise<boolean | void> {
    const store = useRecordViewStore()

    if (!store.hasUnsavedChanges || isUnblockableTarget(to)) {
        return
    }

    if (!(await store.confirmDiscardEdits())) {
        return false
    }

    // Dropped before the navigation resolves: guards that answer with a redirect location restart the
    // whole guard chain, and a form still holding changes would ask the user twice about a single click.
    store.discardEdits()
}

/**
 * Login, password reset and the installer must never be blocked — an expired session would otherwise
 * trap the user in a form they can no longer save.
 */
function isUnblockableTarget(to: RouteLocationNormalized): boolean {
    return to.meta?.entryPoint === true || to.meta?.auth === false
}
