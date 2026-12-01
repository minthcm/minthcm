/**
 * plugins/mdEditor.ts
 *
 * Global configuration for md-editor-v3 (markdown field). `config()` is the *only* way to set
 * these options -- md-editor-v3 reads them from an internal module-level singleton, not from
 * per-instance props on `<MdEditor>` (there is no `editorConfig` prop on the component itself).
 *
 * - `editorExtensions.screenfull`: by default md-editor-v3 lazy-loads its optional extensions
 *   (screenfull, highlight.js, katex, ...) from an external CDN (unpkg.com) at runtime.
 *   `screenfull` powers the editor's true browser-fullscreen button -- if that CDN request fails
 *   or is blocked (offline deployment, CSP, ad-blocker), the fullscreen button silently does
 *   nothing. We self-host it as a regular npm dependency instead, so the fullscreen button
 *   doesn't depend on an external CDN being reachable from the client's browser.
 *
 * - `editorConfig.renderDelay`: the markdown preview panel is debounced 500ms by default, which
 *   reads as "the preview doesn't update live" while typing (#192735). Set to 0 to render on
 *   every keystroke.
 *
 * Called once from `main.ts`, before the app mounts.
 */

import { config } from 'md-editor-v3'
import screenfull from 'screenfull'

export function configureMdEditor() {
    config({
        editorExtensions: {
            screenfull: {
                instance: screenfull,
            },
        },
        editorConfig: {
            renderDelay: 0,
        },
    })
}
