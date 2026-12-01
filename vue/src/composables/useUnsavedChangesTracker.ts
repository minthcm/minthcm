import { computed, ref, Ref } from 'vue'
import { FieldVardef } from '@/store/modules'
import { useLanguagesStore } from '@/store/languages'
import { usePopupsStore } from '@/store/popups'

/** Vardef types whose value means a number, so a stored '1000.000000' and an edited '1000,00' are equal. */
const NUMERIC_FIELD_TYPES = ['int', 'float', 'double', 'decimal', 'currency', 'bool']

/**
 * Answers one question about a record form: does it hold changes that were never saved?
 *
 * It compares the fields' current values against a **baseline** captured when the form finished loading and
 * re-captured after every successful save. Nothing else is consulted, and that is deliberate:
 *
 *  - a baseline makes vardef defaults and MintLogic INIT rules harmless — whatever they filled in while the
 *    form loaded *is* the baseline, so it never reads as user work;
 *  - it does not depend on any per-field "was written" flag. `useField.isDirty` cannot be used for this:
 *    it lives on the field instance, and `useBean.setFields()` rebuilds instances on every MintLogic pass,
 *    which silently drops the flag. That is what made a changed end hour on a work schedule leave without
 *    a warning while a changed task name warned correctly;
 *  - it sees every way a value can change, including the field components that mutate their model in place
 *    instead of emitting (`datetime.edit.vue`, `file.edit.vue`, `id.edit.vue`).
 */
export function useUnsavedChangesTracker(bean: Ref<any>) {
    /** Field values as they were when the form finished loading, or as they were last saved. */
    const baseline = ref<Record<string, unknown> | null>(null)
    const isSaveInProgress = ref(false)

    const changedFields = computed<string[]>(() => {
        const values = baseline.value
        if (!values) {
            return []
        }
        return Object.keys(values).filter((name) => hasFieldChanged(name, values[name]))
    })

    /** A save in flight is not an abandonment: `useBean.save()` navigates by itself after creating a record. */
    const hasUnsavedChanges = computed(() => !isSaveInProgress.value && changedFields.value.length > 0)

    /** Call once the form has finished loading, including any prefill, and whenever it becomes saved again. */
    function captureBaseline() {
        baseline.value = snapshotValues()
    }

    function reset() {
        baseline.value = null
        isSaveInProgress.value = false
    }

    function beginSave() {
        isSaveInProgress.value = true
    }

    function endSave(saved: boolean) {
        isSaveInProgress.value = false
        if (saved) {
            captureBaseline()
        }
    }

    /** Asks whether the pending changes may be dropped. Resolves `true` when the user accepts losing them. */
    async function confirmDiscard(): Promise<boolean> {
        const text = useLanguagesStore().label('LBL_MINT4_UNSAVED_CHANGES_CONFIRM')
        return (await usePopupsStore().confirm(text)) === true
    }

    function hasFieldChanged(name: string, savedValue: unknown): boolean {
        const current = currentValue(name)
        if (isEmptyValue(current) && isEmptyValue(savedValue)) {
            return false
        }
        if (NUMERIC_FIELD_TYPES.includes(fieldDefs(name)?.type ?? '')) {
            const currentNumber = toComparableNumber(current)
            const savedNumber = toComparableNumber(savedValue)
            if (currentNumber !== null && savedNumber !== null) {
                return currentNumber !== savedNumber
            }
        }
        return JSON.stringify(current) !== JSON.stringify(savedValue)
    }

    /**
     * The value the field would send to the server. Both sides of every comparison are read the same way, so
     * no format conversion is involved and no field type can drift out of step with the baseline.
     */
    function currentValue(name: string) {
        return bean.value?.fields?.[name]?.formatted?.server
    }

    function snapshotValues(): Record<string, unknown> {
        const values: Record<string, unknown> = {}
        Object.keys(bean.value?.fields ?? {}).forEach((name) => {
            values[name] = detachValue(currentValue(name))
        })
        return values
    }

    function fieldDefs(name: string): FieldVardef | undefined {
        return bean.value?.fieldDefs?.[name]
    }

    return {
        hasUnsavedChanges,
        captureBaseline,
        reset,
        beginSave,
        endSave,
        confirmDiscard,
    }
}

/** Arrays and objects are copied, so that a value mutated in place cannot quietly change the baseline too. */
function detachValue(value: unknown): unknown {
    if (!value || typeof value !== 'object') {
        return value
    }
    try {
        return JSON.parse(JSON.stringify(value))
    } catch {
        return value
    }
}

function isEmptyValue(value: unknown): boolean {
    return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)
}

/** Returns null whenever the value is not unambiguously numeric — the caller then compares shapes instead. */
function toComparableNumber(value: unknown): number | null {
    if (typeof value === 'boolean') {
        return value ? 1 : 0
    }
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : null
    }
    if (typeof value !== 'string' || value.trim() === '') {
        return null
    }
    const normalised = value.replace(/\s/g, '').replace(',', '.')
    if ((normalised.match(/\./g) ?? []).length > 1) {
        return null
    }
    const parsed = Number(normalised)
    return Number.isFinite(parsed) ? parsed : null
}
