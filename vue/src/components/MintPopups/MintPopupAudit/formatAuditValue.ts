import { ref } from 'vue'
import { fieldConfig } from '@/components/Fields/Field.config'
import { FieldVardef } from '@/store/modules'

/**
 * Formats a raw audit value the way the record shows the field: related record names come ready
 * from the API (`display`), everything else goes through the field type's own formatter
 * (enum labels, user date/time format, ...). A value that cannot be formatted stays raw.
 */
export function formatAuditValue(
    value: string | null,
    display: string | null,
    defs: FieldVardef | undefined,
    dataType: string,
    boolLabels: { yes: string; no: string },
): string {
    if (display) {
        return display
    }
    if (value === null || value === undefined || value === '') {
        return ''
    }

    const type = (defs?.type || dataType || '').trim()
    const resolvedType = fieldConfig.typeMap[type] || type

    if (resolvedType === 'bool') {
        return ['1', 'true'].includes(String(value).toLowerCase()) ? boolLabels.yes : boolLabels.no
    }

    const fieldInterface = fieldConfig.fields[resolvedType]
    if (!fieldInterface?.userFormatter) {
        return value
    }

    try {
        const effectiveDefs = defs ?? ({ name: '', type, label: '' } as FieldVardef)
        // `ref()` unwraps the refs inside the app-format model (e.g. MintDate), as `useField` does;
        // without it date formatters read `isValid` / `formatted` as raw refs and return nothing.
        const model = ref(fieldInterface.toAppFormat ? fieldInterface.toAppFormat(value) : value).value
        const formatted = fieldInterface.userFormatter(model, effectiveDefs)
        const text = Array.isArray(formatted) ? formatted.join(', ') : String(formatted ?? '')
        return text === '' ? value : text
    } catch {
        return value
    }
}
