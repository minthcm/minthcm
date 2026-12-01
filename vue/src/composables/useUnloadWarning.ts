import { onBeforeUnmount, onMounted } from 'vue'

/**
 * Warns the user before the browser leaves the page — a refresh, a closed tab, an address typed into the
 * bar — for as long as `hasPendingChanges()` reports work that would be lost.
 *
 * The dialog belongs to the browser: its wording cannot be changed and it offers no way to save, which is
 * why in-app navigation is handled by a router guard instead of this.
 */
export function useUnloadWarning(hasPendingChanges: () => boolean) {
    function warnBeforeUnload(event: BeforeUnloadEvent) {
        if (!hasPendingChanges()) {
            return
        }
        event.preventDefault()
        // Older browsers only show the prompt when returnValue is set.
        event.returnValue = ''
    }

    onMounted(() => window.addEventListener('beforeunload', warnBeforeUnload))
    onBeforeUnmount(() => window.removeEventListener('beforeunload', warnBeforeUnload))
}
