<template>
    <div>
        <label>{{ props.label }}</label>
        <!--
            Teleported to <body> while in EITHER fullscreen mode: `.details-accordion`'s ancestor
            `.v-expansion-panels` has `position:relative; z-index:1`, which creates its OWN
            stacking context. Our editor's `z-index:10000` only wins against OTHER descendants
            *inside* that stacking context -- against Mint's top bar/side menu (sibling subtrees
            entirely outside it, `z-index:1990`), the whole `.v-expansion-panels` subtree is
            compared as one unit at z-index 1 and always loses, no matter how high the editor's
            own z-index is. That's the real cause of "hidden under/behind Mint's top bar and side
            menu" (#192735) -- moving the editor's DOM out to <body> escapes that trapped stacking
            context entirely, the standard fix for a modal/overlay stuck under a nearby ancestor.

            This also covers true browser fullscreen (`isFullscreen`): confirmed in practice (user
            report after the first fix) that the Fullscreen API's "top layer" compositing does NOT
            reliably escape this trap either -- Mint's top bar/side menu still partially covered
            the editor after entering real fullscreen. Teleporting for both modes is the safe,
            uniform fix regardless of which browser-level mechanism is actually in play.
        -->
        <Teleport to="body" :disabled="!isPageFullscreen && !isFullscreen">
            <MdEditor
                ref="mdEditorRef"
                language="en-US"
                :modelValue="props.modelValue || ''"
                :preview="true"
                :sanitize="sanitize"
                :theme="mdTheme"
                @update:modelValue="(v) => $emit('update:modelValue', v)"
            />
        </Teleport>
    </div>
</template>

<script setup lang="ts">
import { FieldProps } from '../Field.model'
import { MdEditor } from 'md-editor-v3'
import { onMounted, onBeforeUnmount, defineEmits, ref, computed } from 'vue'
import 'md-editor-v3/lib/style.css'
import DOMPurify from 'dompurify'
import { useThemeStore } from '@/store/theme'

const props = defineProps<FieldProps>()
const emit = defineEmits(['update:modelValue'])
const themeStore = useThemeStore()
const mdTheme = computed<'light' | 'dark'>(() => (themeStore.activeTheme === 'dark' ? 'dark' : 'light'))
// Live-preview renders raw modelValue as HTML on every keystroke (renderDelay:0, see
// plugins/mdEditor.ts) -- without sanitizing it first, a payload like `<img src=x onerror=...>`
// in the markdown content would execute in the editing user's browser. Same fix as
// markdown.detail.vue's `sanitize` prop.
const sanitize = (html: string) => DOMPurify.sanitize(html)
// On a new record `props.modelValue` is `null`. md-editor-v3's preview panel does
// `modelValue.split('\n')` directly in its setup() (unguarded), so passing `null` on the first
// render crashes it permanently -- the preview pane silently never mounts at all (#192735, root
// cause behind "the preview doesn't update live": it wasn't just debounced, it never existed).
// The `onMounted` decode below fixes the *stored* value after mount, too late for that first render.
onMounted(() => {
    var txt = document.createElement('textarea')
    txt.innerHTML = props.modelValue || ''
    emit('update:modelValue', txt.value)
})

// md-editor-v3's "page fullscreen" mode always expands to `position:fixed; inset:0`, i.e. the
// whole browser viewport, regardless of where the field lives on the page. Bound it instead to
// the record edit form (the accordion holding all field sections), leaving Mint's action bar
// above it untouched -- see the <Teleport> comment above for the other half of this fix (why the
// toolbar was unreachable even once correctly positioned).
//
// True browser fullscreen (via the Fullscreen API -- see plugins/mdEditor.ts) does NOT get the
// same bounding treatment -- it should genuinely cover the entire screen, and the library's own
// `position:fixed; inset:0` is already correct for that. It DOES still need the <Teleport>
// though (see comment above): the Fullscreen API's "top layer" compositing turned out not to
// reliably escape Mint's stacking context trap in practice.
//
// `pageFullscreen`/`fullscreen` are NOT real Vue emits on <MdEditor> (its declared `emits` list
// only has update:modelValue/onChange/onSave/...) -- they only exist on the imperative API
// exposed via a template ref (`mdEditorRef.value.on(eventName, cb)`). A template
// `@pageFullscreen="..."` listener silently does nothing.
const mdEditorRef = ref<InstanceType<typeof MdEditor> | null>(null)
const isPageFullscreen = ref(false)
const isFullscreen = ref(false)
// The Teleport above moves the editor's DOM to <body> once `isPageFullscreen` flips, at which
// point `.closest('.details-accordion')` from the editor no longer finds it (it's not a DOM
// ancestor anymore). Capture the accordion element itself -- not just derived numbers -- once,
// while the editor is still in its original place, and reuse that same reference afterwards.
//
// top/height are captured ONCE too (not re-measured live): once the editor becomes
// `position:fixed` it leaves `.details-accordion`'s normal flow, which shrinks the accordion's
// own height (it was one of the things making it tall) -- re-measuring after that point would
// "correct" a good initial measurement into a wrong, collapsed one. left/width stay
// live-recomputed on resize: block-level width comes from the parent, not summed from children,
// so it isn't affected by that same shrink.
let cachedFormEl: HTMLElement | null = null
let cachedTop = 0
let cachedHeight = 0

const applyPageFullscreenBounds = () => {
    const editorEl = mdEditorRef.value?.$el as HTMLElement | undefined
    if (!editorEl || !cachedFormEl) {
        return
    }
    const rect = cachedFormEl.getBoundingClientRect()
    // The library's own `.md-editor-fullscreen` rule pins ALL FOUR edges via logical insets
    // (`inset-inline-start/end`, `inset-block-start/end`: 0) plus `width/height:auto` (only
    // `position/width/height` carry `!important` there -- `inset-*` don't, but our earlier
    // top/left-only version still left the box over-constrained, with `right`/`bottom` sometimes
    // winning over our `left`/`width`). Pin all four physical edges ourselves so nothing is left
    // for the library's rule to fill in.
    editorEl.style.setProperty('top', `${cachedTop}px`, 'important')
    editorEl.style.setProperty('left', `${rect.left}px`, 'important')
    editorEl.style.setProperty('right', `${window.innerWidth - rect.right}px`, 'important')
    editorEl.style.setProperty('bottom', `${window.innerHeight - cachedTop - cachedHeight}px`, 'important')
    editorEl.style.setProperty('width', `${rect.width}px`, 'important')
    editorEl.style.setProperty('height', `${cachedHeight}px`, 'important')
}

const clearPageFullscreenBounds = () => {
    const editorEl = mdEditorRef.value?.$el as HTMLElement | undefined
    editorEl?.style.removeProperty('top')
    editorEl?.style.removeProperty('left')
    editorEl?.style.removeProperty('right')
    editorEl?.style.removeProperty('bottom')
    editorEl?.style.removeProperty('width')
    editorEl?.style.removeProperty('height')
}

// rAF-throttled: without this, dragging a window edge can fire `resize` dozens of times a
// second, each one forcing a reflow (getBoundingClientRect()) + 6x style.setProperty() in
// applyPageFullscreenBounds(). Coalescing to at most once per animation frame keeps that work
// off the hot resize path while still tracking the viewport live.
let resizeRafId: number | null = null

const onResize = () => {
    if (resizeRafId !== null) {
        return
    }
    resizeRafId = window.requestAnimationFrame(() => {
        resizeRafId = null
        applyPageFullscreenBounds()
    })
}

const stopTrackingResize = () => {
    window.removeEventListener('resize', onResize)
    if (resizeRafId !== null) {
        window.cancelAnimationFrame(resizeRafId)
        resizeRafId = null
    }
}

const onPageFullscreenChange = (status: boolean) => {
    if (!status) {
        clearPageFullscreenBounds()
        stopTrackingResize()
        cachedFormEl = null
        isPageFullscreen.value = false
        return
    }
    const editorEl = mdEditorRef.value?.$el as HTMLElement | undefined
    const formEl = editorEl?.closest('.details-accordion') as HTMLElement | null
    // Flip this regardless of whether `formEl` is found: md-editor-v3's internal state is already
    // page-fullscreen at this point (its own `.md-editor-fullscreen` class, `position:fixed;
    // inset:0`), and the <Teleport> above (`:disabled="!isPageFullscreen && !isFullscreen"`) is
    // what escapes Mint's stacking-context trap -- see the <Teleport> comment for why. Leaving
    // this `false` when `formEl` is missing would silently reproduce the original #192735 bug
    // (editor trapped under Mint's top bar/menu) for any markdown field rendered outside
    // `.details-accordion`.
    isPageFullscreen.value = true
    if (!formEl) {
        // No form to bound to -- fall back to the library's own full-viewport geometry (still
        // correctly escaped from the stacking-context trap via Teleport) instead of leaving the
        // editor trapped. Warn so this edge case (a markdown field outside `.details-accordion`)
        // is visible instead of silently degrading.
        console.warn(
            'markdown.edit.vue: page-fullscreen bounding element (.details-accordion) not found -- ' +
                'falling back to full-viewport fullscreen instead of bounding to the record form.'
        )
        return
    }
    cachedFormEl = formEl
    const rect = formEl.getBoundingClientRect()
    // Clamp to the viewport: `.details-accordion` is frequently taller than the viewport (long
    // forms), and whatever the page's scroll position happens to be at the moment of clicking
    // gets baked into this fixed top -- unclamped, a mid-scroll click can end up with a negative
    // (or otherwise out-of-viewport) top, pushing the toolbar off-screen above the fold. Since
    // `position:fixed` doesn't scroll, that content would then be permanently unreachable rather
    // than just requiring a scroll -- exactly the "can't close it" bug this fix exists for.
    cachedTop = Math.max(0, rect.top)
    cachedHeight = Math.min(rect.height, window.innerHeight - cachedTop)
    applyPageFullscreenBounds()
    // Viewport resize while already in fullscreen only needs left/width/right re-derived (see
    // cachedTop/cachedHeight comment above for why top/height stay fixed for the session).
    window.addEventListener('resize', onResize)
}

// True fullscreen only needs the <Teleport> above -- its own `position:fixed; inset:0` is
// already the right geometry, no bounding math needed here.
const onFullscreenChange = (status: boolean) => {
    isFullscreen.value = status
}

onMounted(() => {
    // `.on()` is a real, exposed method (verified at runtime) -- md-editor-v3 declares it in its
    // own types, but not on the exported `MdEditor` component's public instance type, hence the cast.
    ;(mdEditorRef.value as any)?.on('pageFullscreen', onPageFullscreenChange)
    ;(mdEditorRef.value as any)?.on('fullscreen', onFullscreenChange)
})

onBeforeUnmount(() => {
    // Symmetric with onPageFullscreenChange(false): if the component unmounts while page
    // fullscreen is still active (e.g. navigating away mid-edit), don't leave the Teleported
    // node's inline positioning/listeners dangling.
    clearPageFullscreenBounds()
    stopTrackingResize()
})
</script>

<style scoped lang="scss">
label {
    font-size: 12px;
    color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

// md-editor-v3 cascades chrome colors (toolbar, input, dropdowns, modals) from these two variables
// defined on the .md-editor root — overriding them here is enough for the whole editor (not just
// the preview) to use Mint colors instead of the built-in, hardcoded black dark theme background.
:deep(.md-editor) {
    --md-bk-color: rgb(var(--v-theme-surface));
    --md-color: rgb(var(--v-theme-on-surface));
}

// Overriding --md-bk-color/--md-color alone is not enough — the library derives blockquote/code/table
// backgrounds from a separate family of variables (--md-theme-*), hardcoded per theme
// (e.g. --md-theme-bg-color-inset: #ececec/#111). We override them here so the cascade
// inherits Mint colors instead of the library's built-in colors in both themes.
:deep(.md-editor-preview) {
    background-color: rgb(var(--v-theme-surface));
    color: rgb(var(--v-theme-on-surface));
    --md-theme-bg-color: rgb(var(--v-theme-surface));
    --md-theme-bg-color-inset: rgba(var(--v-theme-on-surface), 0.06);
    --md-theme-code-block-bg-color: rgba(var(--v-theme-on-surface), 0.06);
    --md-theme-code-block-color: rgb(var(--v-theme-on-surface));
    --md-theme-table-td-border-color: rgba(var(--v-theme-on-surface), 0.12);
    --md-theme-table-stripe-color: rgba(var(--v-theme-on-surface), 0.03);

    p,
    li {
        line-height: 1.6;
    }
}
</style>
