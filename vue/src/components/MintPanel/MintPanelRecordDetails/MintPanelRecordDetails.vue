<template>
    <div class="details-panel" :style="{ marginTop: store.bean.syncAttributes.photo ? '50px' : null }">
        <div class="tabs-container">
            <div class="header-container">
                <MintButton icon="mdi-arrow-left" @click="goBack" />
                <v-avatar
                    v-if="store.bean.syncAttributes.photo && (modules?.currentModule?.name === 'Users' || modules?.currentModule?.name === 'Employees')"
                    class="photo"
                    size="120"
                    :image="`legacy/index.php?entryPoint=download&id=${store.bean.id}_photo&type=Users`"
                    variant="outlined"
                    color="surface"
                />
                <div class="name-container">
                    <div class="module-name">{{ modules?.currentModule?.label }}</div>
                    <div v-if="!store.bean.isNew" class="bean-name">
                        <v-skeleton-loader
                            v-if="store.bean.isRetrieving"
                            type="heading"
                            :width="500"
                        />
                        <div v-if="!store.bean.isRetrieving">{{ store.bean.name }}</div>
                        <MintButton
                            :icon="isFavorite ? 'mdi-heart' : 'mdi-heart-outline'"
                            variant="nav"
                            size="small"
                            @click="
                                isFavorite
                                    ? favorites.removeFromFavorites(store.bean.module, store.bean.id)
                                    : favorites.addToFavorites(store.bean.module, store.bean.id, store.bean.name)
                            "
                        />
                    </div>
                </div>
            </div>
            <div class="buttons">
                <component
                    v-for="(HeaderComp, i) in headerComponentsList"
                    :key="i"
                    :is="HeaderComp"
                />
                <MintButton
                    v-if="store.view === 'detail' && store.bean.aclAccess?.edit === true"
                    class="ml-auto"
                    icon="mdi-pencil"
                    :text="`${languages.label('LBL_EDIT_BUTTON_LABEL')} ${languages.label('LBL_DETAILS')}`"
                    @click="edit"
                />
                <MintButton
                    v-if="store.view === 'detail' && store.bean.aclAccess?.edit === true && moduleHasRepeat && store.hasCyclicRecords"
                    class="ml-auto"
                    icon="mdi-pencil-box-multiple-outline"
                    :text="languages.label('LBL_EDIT_CYCLES_BUTTON_LABEL')"
                    @click="editCycles"
                />
                <div class="buttons" v-if="store.view === 'edit' && store.bean.aclAccess?.edit === true">
                    <MintButton
                        v-if="store.view === 'detail'"
                        class="ml-auto"
                        icon="mdi-pencil"
                        :text="mdAndDown ? '' : languages.label('LBL_EDIT_BUTTON_LABEL')"
                        @click="edit"
                    />
                    <div class="buttons" v-if="store.view === 'edit'">
                        <MintButton
                            v-if="!store.bean.isSaving"
                            icon="mdi-close"
                            :text="mdAndDown ? '' : languages.label('LBL_CANCEL_BUTTON_LABEL')"
                            @click="store.bean.duplicateDetected ? store.bean.clearDuplicateState() : cancel()"
                        />
                        <MintButton
                            v-if="!store.bean.duplicateDetected"
                            :disabled="!store.bean.isValid || store.bean.isSaving"
                            :icon="!store.bean.isSaving ? 'mdi-check' : ''"
                            :loading="store.bean.isSaving"
                            variant="primary"
                            :text="
                                mdAndDown
                                    ? ''
                                    : languages.label(store.bean.isSaving ? 'LBL_SAVING' : 'LBL_SAVE_BUTTON_LABEL')
                            "
                            @keydown.space.prevent="save"
                            @keyup.space.prevent
                            @keydown.enter.prevent="save"
                            @click="save(false)"
                        />
                        <MintButton
                            v-if="store.bean.duplicateDetected"
                            :disabled="!store.bean.isValid || store.bean.isSaving"
                            :icon="!store.bean.isSaving ? 'mdi-check' : ''"
                            :loading="store.bean.isSaving"
                            variant="primary"
                            :text="languages.label(store.bean.isSaving ? 'LBL_SAVING' : 'LBL_FORCE_SAVE_BUTTON_LABEL')"
                            @click="save(true)"
                        />
                    </div>
                </div>
                <v-menu v-if="!store.bean.isNew && actions.length" offset="16">
                    <template v-slot:activator="{ props, isActive }">
                        <MintButton
                            v-bind="props"
                            :active="isActive"
                            append-icon="mdi-menu-down"
                            :text="mdAndDown ? '' : languages.label('LBL_ESLIST_ACTIONS')"
                        />
                    </template>
                    <MintMenuList :items="/*props.data.actions*/ actions || []" />
                </v-menu>
                </div>
        </div>
        <div v-if="store.view === 'edit' && store.bean.validationError">
            <MintStatusBox type="error">
                {{ languages.label(store.bean.validationError, store.bean.module) }}
            </MintStatusBox>
        </div>
        <div v-if="store.view === 'edit' && store.bean.duplicateDetected">
            <MintDuplicateStatus :count="store.bean.duplicateCount" :module="store.bean.module" />
            <MintDuplicateTable :duplicated-records="store.bean.duplicatedRecords" />
        </div>
        <div>
            <v-expansion-panels multiple variant="accordion" class="details-accordion" v-model="expandedSections">
                <v-expansion-panel
                    v-for="(section, index) in props.data.sections"
                    :key="index"
                    :class="['mint-panel', section.fields.length <= 0 && 'mint-panel-disabled']"
                    :value="index"
                    bg-color="transparent"
                >
                    <v-expansion-panel-title class="mint-panel-title" hide-actions>
                        <div>
                            <v-icon
                                :icon="expandedSections.includes(index) ? 'mdi-chevron-down' : 'mdi-chevron-right'"
                            />
                            <span>{{
                                languages.label(section.title, modules.currentModule?.name) ??
                                languages.label(section.title) ??
                                section.title ??
                                ''
                            }}</span>
                        </div>
                    </v-expansion-panel-title>
                    <v-expansion-panel-text class="fields-container">
                        <div v-for="row in computeRows(section)" class="row" :key="row.map(f => f.name).join('-')">
                            <div v-for="n in row.length >= 2 ? 2 : 1" :key="row[n - 1]?.name ?? n - 1">
                                <v-skeleton-loader
                                    v-if="store.bean.isRetrieving"
                                    type="list-item-two-line"
                                    :width="150"
                                />
                                <Field
                                    v-if="row[n - 1] 
                                        && !store.bean.logic.hiddenFields.includes(row[n - 1].name)
                                        && !store.bean.isRetrieving"
                                    :ref="element => registerFieldRef(row[n - 1].name, element)"
                                    :view="
                                        store.bean.logic.readonlyFields.includes(row[n - 1].name) || row[n - 1].readonly
                                            ? 'detail'
                                            : store.view
                                    "
                                    :defs="row[n - 1]"
                                    :data="{ bean: store.bean }"
                                    :label="languages.label(row[n - 1].label, modules.currentModule?.name)"
                                    :options="store.bean.logic.fieldsOptions[row[n - 1].name]"
                                    :required="store.bean.logic.requiredFields.includes(row[n - 1].name)"
                                    :errorMessage="store.bean.errorMessages[row[n - 1].name]"
                                    :isDirty="store.bean.isDirty || store.bean.fields[row[n - 1].name]?.isDirty"
                                    :field="store.bean.fields[row[n - 1].name]"
                                    :modelValue="store.view === 'detail' ? store.bean.syncAttributes[row[n - 1].name] : store.bean.fields[row[n - 1].name]?.model"
                                    @update:modelValue="
                                        (value, additionalFields) =>
                                            store.updateField(row[n - 1].name, value, additionalFields)
                                    "
                                />
                            </div>
                        </div>
                    </v-expansion-panel-text>
                </v-expansion-panel>
            </v-expansion-panels>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref, onMounted, watch, nextTick, defineAsyncComponent } from 'vue'
import Field from '@/components/Fields/Field.vue'
import { useRouter } from 'vue-router'
import { useFavoritesStore } from '@/store/favorites'
import { FieldVardef } from '@/store/modules'
import { useRecordViewStore } from '@/views/RecordView/RecordViewStore'
import { useLanguagesStore } from '@/store/languages'
import { useModulesStore } from '@/store/modules'
import MintButton from '@/components/MintButtons/MintButton.vue'
import MintStatusBox from '@/components/MintStatusBoxes/MintStatusBox.vue'
import MintMenuList, { MenuListItem } from '@/components/MintMenuList.vue'
import BeanActions from '@/business/BeanActions'
import { GenericApiAction } from '@/business/BeanActions/GenericApiAction'
import { useLocalStorageStore } from '@/store/localStorage'
import { useReturnLocationStore } from '@/store/returnLocation'
import { useDisplay } from 'vuetify'
import { cyclicRecordsApi } from '@/api/cyclicRecords.api'
import MintDuplicateStatus from '@/components/MintDuplicate/MintDuplicateStatus.vue'
import MintDuplicateTable from '@/components/MintDuplicate/MintDuplicateTable.vue'

const computeErrorMessages = () => {
    const errors: Record<string, string> = {}

    Object.values(props.data.sections).forEach((section) => {
        section.fields.flat().forEach((field) => {
            if (!field) {
                return
            }
            const fieldName = field.name
            if (
                store.bean.logic.hiddenFields.includes(fieldName)
                || store.bean.logic.readonlyFields.includes(fieldName)
            ) {
                return
            }
            const fieldComponent = fieldRefs.value[fieldName]
            let error: string | null = null

            if (fieldComponent) {
                error = fieldComponent.hasError()
            }
            if (!error && !store.bean.fields[fieldName]?.model && store.bean.logic.requiredFields.includes(fieldName)) {
                error = 'ERR_FIELD_REQUIRED'
            }

            if (error) {
                errors[fieldName] = error
            }
        })
    })

    return errors
}

const scrollToFirstError = async (errors: Record<string, string>) => {
    const errorFields = Object.keys(errors)
    if (!errorFields.length) {
        return
    }
    const firstFieldName = errorFields[0]

    const currentSections = [...expandedSections.value]

    Object.keys(props.data.sections).forEach((key) => {
        const section = props.data.sections[key]
        const sectionFieldNames = section.fields.flat().map(f => f?.name)
        if (sectionFieldNames.includes(firstFieldName) && !currentSections.includes(key)) {
            currentSections.push(key)
        }
    })

    expandedSections.value = currentSections

    await nextTick()
    await nextTick()

    const waitForRef = (name: string, maxAttempts = 10): Promise<any> => {
        return new Promise((resolve) => {
            let attempts = 0
            const check = () => {
                const comp = fieldRefs.value[name]
                if (comp) {
                    resolve(comp)
                } else if (++attempts < maxAttempts) {
                    requestAnimationFrame(check)
                } else {
                    resolve(null)
                }
            }
            check()
        })
    }

    const fieldComponent = fieldRefs.value[firstFieldName] || await waitForRef(firstFieldName)
    if (fieldComponent) {
        fieldComponent.getElement()?.scrollIntoView({ behavior: 'smooth', block: 'center' })
        fieldComponent.focus()
    }
}

const fieldRefs = ref<Record<string, any>>({})

const registerFieldRef = (name: string, element: any) => {
    if (element) {
        fieldRefs.value[name] = element
    } else {
        delete fieldRefs.value[name]
    }
}

interface Props {
    data: {
        sections: Array<{
            title: string
            collapsed?: boolean
            fields: Array<FieldVardef>[]
        }>
        actions?: (string | { name: string } | Record<string, any>)[]
        headerComponents?: string[]
    }
}

const props = defineProps<Props>()
const store = useRecordViewStore()
const languages = useLanguagesStore()
const modules = useModulesStore()
const router = useRouter()
const { mdAndDown } = useDisplay()

const favorites = useFavoritesStore()
const storage = useLocalStorageStore()
const returnLocation = useReturnLocationStore()

const expandedSections = computed({
    get: () => {
        if (!storage.hasPanelSections(store.bean.module, 'MintPanelRecordDetails')) {
            return []
        }
        return storage.getPanelSections(store.bean.module, 'MintPanelRecordDetails')
    },
    set: (value: string[]) => storage.setPanelSections(store.bean.module, 'MintPanelRecordDetails', value),
})

const title = computed(() => {
    return languages.label(props.data?.title ?? 'LBL_DETAILS', modules.currentModule?.name)
})

const computeRows = (panel) => {
    const panelFiltered = panel.fields.filter((row) =>
        row.some((field) => !store.bean.logic.hiddenFields.includes(field.name)),
    )

    if (!mdAndDown.value) {
        return panelFiltered
    }

    const singleFieldRows = []
    panelFiltered.forEach((row) => {
        row.forEach((field) => {
            singleFieldRows.push([field])
        })
    })

    return singleFieldRows
}

const edit = async () => {
    try {
        await store.bean.fetchInitialLogic()
    } catch {
        // Calculated fields are recalculated on save anyway — keep the rules loaded with the record
    }
    store.view = 'edit'
    store.inlineEditField = ''
    store.inlineEditFieldSaving = ''
    replaceViewPath('DetailView', 'EditView')
}

const cancel = async () => {
    if (store.hasUnsavedChanges && !(await store.confirmDiscardEdits())) {
        return
    }
    if (store.bean.isNew) {
        // Restored before goBack() navigates, otherwise the router guard asks a second time about changes
        // the user has just agreed to lose. The view is left alone: the record is gone a moment later, and
        // switching it to detail mode would show one frame of a record that was never created.
        store.bean.restore()
        store.captureBaseline()
        return goBack()
    }
    store.discardEdits()
    replaceViewPath('EditView', 'DetailView')
}

const save = async (force = false) => {
    if (store.bean.isSaving) {
        return
    }
    const prevInlineEditField = store.inlineEditField
    if (prevInlineEditField) {
        store.inlineEditFieldSaving = prevInlineEditField
    }
    store.inlineEditField = ''
    // Marked before the request: creating a record navigates from inside useBean.save(), and that
    // navigation must not be mistaken for the user walking away from an unsaved form.
    store.beginSave()
    let response
    try {
        response = await store.bean.save(force, {
            editCycles: store.editCycles,
            onCyclicComplete: () => {
                store.hasCyclicRecords = true
            },
        })
    } finally {
        // Never leave the save bracket open: a still-open bracket would mute the warning for good.
        store.endSave(!!response?.status)
    }
    if (response.status) {
        store.view = 'detail'
        store.editCycles = false
        store.inlineEditField = ''
        store.inlineEditFieldSaving = ''
        replaceViewPath('EditView', 'DetailView')
    } else {
        store.inlineEditField = prevInlineEditField
        const dynamicErrors = computeErrorMessages()
        scrollToFirstError(dynamicErrors)
    }
}

const actions = computed<MenuListItem[]>(() => {
    const actions: MenuListItem[] = []

    props.data.actions?.forEach((action) => {
        const isGeneric = typeof action === 'object' && action !== null && 'api_route' in action
        const actionName = typeof action === 'string' ? action : action.name
        const actionClass = isGeneric ? GenericApiAction : BeanActions[actionName]
        if (typeof actionClass !== 'function') {
            console.warn(`Action ${actionName} not defined in BeanActions`)
            return
        }
        const optionDefs = typeof action === 'string' ? {} : action
        const actionObject = new actionClass(store.bean, optionDefs)
        if (actionObject.isAvailable()) {
            actions.push(actionObject.toMenuListItem())
        }
    })
    return actions
})

const headerComponentsList = computed(() =>
    (props.data.headerComponents ?? []).map((name) =>
        defineAsyncComponent(() => import(`@/components/${name}/${name}.vue`))
    )
)

const goBack = () => {
    // A place the record was opened from wins over the browser history, because history alone
    // cannot survive a refresh on the record or an entry from a link. #191870
    //
    // Read without consuming: the destination may still need the stored view state to rebuild
    // itself (the dashboard restores its calendar dashlet from it once the page has loaded).
    // Whoever uses the state consumes it; anything left over is dropped by the router guard as
    // soon as the user navigates off the journey.
    const origin = returnLocation.peek()
    if (origin) {
        return router.push(origin.routerLocation)
    }
    if (!router.options.history.state.back) {
        return router.push({ name: 'list', params: { module: modules.currentModule?.name } })
    }
    router.back()
}

const replaceViewPath = (needle: string, replacement: string) => {
    const pathSegments = window.location.href.split('/')
    if (pathSegments.includes(needle)) {
        const location = window.location.href.replace(needle, replacement)
        window.history.replaceState(null, '', location)
    }
}

const isFavorite = computed(() => favorites.isFavorite(store.bean.module, store.bean.id))

/** True when the current module has the repeat_type field (i.e. supports recurring records). */
const moduleHasRepeat = computed(() => !!modules.modules[store.bean.module]?.vardefs?.repeat_type)

const editCycles = () => {
    store.view = 'edit'
    store.editCycles = true
    store.inlineEditField = ''
    store.inlineEditFieldSaving = ''
    replaceViewPath('DetailView', 'EditView')
}

onMounted(async () => {
    if (!storage.hasPanelSections(store.bean.module, 'MintPanelRecordDetails')) {
        let array = []
        const keys = Object.keys(props.data.sections)
        for (let i = 0; i < keys.length; i++) {
            const key = keys[i]
            if (!props.data.sections[key].collapsed) {
                array.push(key)
            }
        }
        expandedSections.value = array
    }

    // Check if this record is the parent of a repeat series
    if (store.bean.id && moduleHasRepeat.value) {
        try {
            const res = await cyclicRecordsApi.canEditRepeat(store.bean.module, store.bean.id)
            store.hasCyclicRecords = res.data?.hasCyclicRecords === true
        } catch {
            store.hasCyclicRecords = false
        }
    }
})

watch(
    () => [store.bean.errorMessages, store.view],
    ([newError, newView]) => {
        if (store.view === 'edit') {
            const errorFields = Object.keys(newError)
            const sectionsToExpand = [] as string[]
            Object.keys(props.data.sections).forEach((key) => {
                const section = props.data.sections[key]
                const sectionFieldNames = section.fields.flat().map((field) => field.name)
                if (sectionFieldNames.some((name) => errorFields.includes(name))) {
                    sectionsToExpand.push(key)
                }
            })
            expandedSections.value = Array.from(new Set([...expandedSections.value, ...sectionsToExpand]))
        }
    },
)
</script>

<style scoped lang="scss">
.details-panel {
    border-radius: 16px;
    background: rgb(var(--v-theme-surface));
    box-shadow: 0px 1px 12px #00997619;

    h1 {
        font-size: 20px;
    }

    .tabs-container {
        padding: 16px;
        display: flex;
        align-items: center;
        gap: 16px;
        border-bottom: 1px solid #dbdbdb;

        .buttons {
            display: flex;
            gap: 16px;
            justify-content: end;
        }

        > *:first-child {
            flex: 1;
        }
    }

    .fields-container {
        display: flex;
        flex-direction: column;

        .row {
            display: flex;
            gap: 24px;

            > * {
                flex: 1;
            }

            margin-bottom: 24px;
        }
    }
}

.details-accordion {
    :deep(.v-expansion-panel__shadow) {
        display: none;
    }
}

.mint-panel {
    .mint-panel-title {
        color: rgb(var(--v-theme-secondary));
        font-size: 15px;
        font-weight: 600;
        padding: 16px;
        text-transform: uppercase;
        letter-spacing: 0.47px;
        padding: 12px 16px;

        > div {
            display: flex;
            align-items: center;
            gap: 8px;
        }
    }

    .mint-panel-content {
        :deep(.v-expansion-panel-text__wrapper) {
            padding: 0px;
        }
    }
}

.header-container {
    display: flex;
    align-items: center;
    gap: 16px;

    .photo {
        margin-top: -75px;
        border: thick solid rgb(var(--v-theme-surface));
    }

    .name-container {
        display: flex;
        flex-direction: column;

        .module-name {
            font-size: 12px;
            color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
        }

        .bean-name {
            display: flex;
            gap: 16px;
            align-items: center;
            font-size: 24px;
            font-weight: 600;
            line-height: 1;
        }
    }
}
</style>
