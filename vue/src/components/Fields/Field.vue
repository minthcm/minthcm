<template>
    <div ref="wrapperRef">
        <component
            v-if="!(props.view === 'detail' && props.defs?.hide_detail)"
            v-bind="{
                ...$attrs,
                ...( !['fieldset', 'date', 'age', 'datetime', 'datetimecombo', 'relate', 'parent'].includes(props.defs?.type) ? { name: props.defs.name } : {} )
            }"
            :aria-describedby="`${props.defs.name}-${instanceId}-help`"
            :aria-label="label"
            :is="FieldComponent"
            :class="classList"
            :data="data"
            :defs="defs"
            :label="label"
            :options="props.options"
            :state="fieldState"
            :hidePencil="true"
            :field="props.field"
            :modelValue="props.modelValue ?? props.field?.model ?? modelValue"
            :view="view"
        />
        <p :id="`${props.defs.name}-${instanceId}-help`" hidden>
            {{comment}}
        </p>
        <div v-if="errorMessage" class="field-error-message">
            {{ errorMessage }}
        </div>
    </div>
</template>

<script setup lang="ts">
import { defineAsyncComponent, computed, watch, ref, nextTick, getCurrentInstance } from 'vue'
import { useModulesStore } from '@/store/modules'
import { fieldConfig, componentLoaders } from '../Fields/Field.config'
import { FieldProps, FieldState } from './Field.model'
import { useLanguagesStore } from '@/store/languages'

const wrapperRef = ref<HTMLElement | null>(null)
const props = defineProps<FieldProps>()
const languagesStore = useLanguagesStore()
const modulesStore = useModulesStore()
const instanceId = getCurrentInstance()?.uid ?? 0

const hasError = () => {
    return errorMessage.value || null
}

const getFocusableElement = () => {
    if (!wrapperRef.value) return null

    return (
        wrapperRef.value.querySelector('input, textarea, select, [tabindex]')
    ) as HTMLElement | null
}

const focus = async () => {
    await nextTick()
    getFocusableElement()?.focus()
}

const getElement = () => wrapperRef.value

const label = computed(() => {
    if (props.view !== 'edit' || !props.required) {
        return props.label
    }
    return `${props.label} (${languagesStore.label('LBL_REQUIRED').toLowerCase()})`
})

const comment = computed(() => {
    if(props.defs.type === 'fieldset'){
        return modulesStore.currentModule?.vardefs[props.defs.properties?.fields?.[0]?.name]?.comment ?? '';
    }
    if(!props.defs?.comment){
        return ''
    }
    return props.defs.comment
})

const errorMessage = computed(() => {
    if (props.view !== 'edit') {
        return ''
    }
    if (props.errorMessage) {
        return languagesStore.label(props.errorMessage, modulesStore.currentModule?.name)
    }
    if (props.isDirty && props.required) {
        const fieldValue = props.field?.formatted?.server ?? props.modelValue
        if (fieldValue === null || fieldValue === undefined || fieldValue === '') {
            return languagesStore.label('ERR_FIELD_REQUIRED', modulesStore.currentModule?.name)
        }
    }
    return ''
})

const fieldState = computed<FieldState>(() => {
    if (props.view !== 'edit') {
        return 'normal'
    }
    if (errorMessage.value) {
        return 'error'
    }
    if (props.required) {
        return 'required'
    }
    return 'normal'
})

const classList = computed(() => {
    const classList = [`${props.view}-field-container`, `field-state-${fieldState.value}`]
    return classList
})

const resolvedFieldType = computed(() => {
    const type = props.defs?.type?.trim() ?? ''
    if (['date_entered', 'date_modified'].includes(props.defs?.name) && props.view === 'detail') {
        return 'datetimecombined'
    } else if (fieldConfig.allowedTypes[props.view].includes(type)) {
        return type
    } else if (fieldConfig.allowedTypes[props.view].includes(fieldConfig.typeMap[type])) {
        return fieldConfig.typeMap[type]
    }
    console.warn(`Field.vue resolveFieldType: type "${type}" is not defined for view "${props.view}"`)
    return fieldConfig.defaultType
})

// Reads resolvedFieldType lazily on purpose: the loader is re-created by the watch below whenever view/type change.
const loadFieldComponent = () => {
    const loaderKey = `${resolvedFieldType.value}/${props.view}`
    const loader = componentLoaders[loaderKey]
    if (loader) {
        return loader()
    }
    // A custom type may ship a {type}.ts config without a component for every view - fall back to the default type.
    const fallbackKey = `${fieldConfig.defaultType}/${props.view}`
    const fallbackLoader = componentLoaders[fallbackKey]
    if (!fallbackLoader) {
        throw new Error(`Field.vue loadFieldComponent: no component loader registered for "${loaderKey}" nor for "${fallbackKey}"`)
    }
    console.warn(`Field.vue loadFieldComponent: no component loader for "${loaderKey}", falling back to "${fallbackKey}"`)
    return fallbackLoader()
}

let FieldComponent = defineAsyncComponent(loadFieldComponent)

watch(
    () => [props.view, props.defs?.type],
    () => {
        FieldComponent = defineAsyncComponent(loadFieldComponent)
    },
    { immediate: true },
)

defineExpose({
    hasError,
    focus,
    getElement
})

</script>

<style lang="scss">
.detail-field-row {
    display: flex;
    flex-direction: row;
    justify-content: space-between;
    align-items: center;
}
.field-error-message {
    color: rgb(var(--v-theme-error));
    font-size: 12px;
    padding: 4px 8px;
}

.edit-field-container {
    .v-field__outline__start,
    .v-field__outline__notch::before,
    .v-field__outline__notch::after,
    .v-field__outline__end {
        opacity: 1;
    }

    &.field-state-normal {
        .v-field__outline__start,
        .v-field__outline__notch::before,
        .v-field__outline__notch::after,
        .v-field__outline__end {
            border-color: #dbdbdb;
        }

        .v-field-label.v-field-label--floating {
            background: rgb(var(--v-theme-surface));
            color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
            opacity: 1;
            margin: 0;
            padding: 0px 6px;
        }
    }

    &.field-state-required {
        .v-field-label.v-field-label--floating {
            background: rgb(var(--v-theme-surface));
            margin: 0;
            padding: 0px 6px;
        }
    }

    .v-field--active.v-field--variant-outlined .v-field__outline__notch::before {
        opacity: 0;
    }

    &.field-state-normal,
    &.field-state-required {
        &:hover {
            .v-field__outline__start,
            .v-field__outline__notch::before,
            .v-field__outline__notch::after,
            .v-field__outline__end {
                border-color: rgb(var(--v-theme-primary));
            }
        }

        .v-field--focused .v-field__outline__start,
        .v-field--focused .v-field__outline__notch::before,
        .v-field--focused .v-field__outline__notch::after,
        .v-field--focused .v-field__outline__end {
            border-color: rgb(var(--v-theme-primary));
        }
    }
}
</style>
