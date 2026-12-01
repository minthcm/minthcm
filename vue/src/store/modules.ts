import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import { useBackendStore } from './backend'
import { useUrlStore } from './url'
import { useLanguagesStore } from './languages'
import { useRoute } from 'vue-router'
import { filterDef } from '@/utils/qsOperatorsTypes'
import { MenuListOnClickActionData } from '@/components/MintMenuList.vue'

/** backend defs */
export interface ModulesDefs {
    [name: string]: {
        name: string
        icon: string
        actions: ModuleAction[]
        vardefs: unknown
        metadata: ModuleMetadata
        acl: { [view: string]: number }
        audited?: boolean
    }
}

export interface Modules {
    [name: string]: Module
}

export interface Module {
    name: string
    label: string
    icon: string
    actions: ModuleAction[]
    vardefs: unknown
    metadata: ModuleMetadata
    acl: { [view: string]: number }
    audited?: boolean
}

export interface ModuleAction {
    name: string
    url: string
    action: string
    original_url: string
    icon: string
    params: ModuleActionParams,
    onClickActionData: MenuListOnClickActionData,
}

export interface ModuleActionParams {
    view: string
}

interface SubpanelColumn {
    name: string
    label: string
    type: string
    usage?: string
}

export interface ModuleMetadata {
    Subpanels: {
        [key: string]: {
            properties: { [key: string]: string | number }
            columns: null | { [key: string]: SubpanelColumn }
        }
    }
    RecordView: any
}

interface SubpanelColumn {
    name: string
    label: string
    type: string
    usage?: string
}

export interface ModuleMetadata {
    Subpanels: {
        [key: string]: {
            properties: { [key: string]: string | number }
            columns: null | { [key: string]: SubpanelColumn }
        }
    }
    RecordView: any
}

export interface FieldVardef {
    name: string
    type: string
    label: string
    inputType?: string
    config_key?: string
    id_name?: string
    type_name?: string
    options?: string | Record<string, string>
    options_colors?: string
    default?: string
    readonly?: boolean
    properties?: PropertiesObject
    filters?: { [moduleName: string]: filterDef[] } | filterDef[]
    comment?: string
    hide_detail?: boolean
    additional_info?: string
    upload_handler?: string
    static_value?: string
    visible_when?: Array<{ field: string; value: any }>
}

interface PropertiesObject {
    separator: string
    fields: FieldVardef[]
}

export const useModulesStore = defineStore('modules', () => {
    const route = useRoute()
    const backend = useBackendStore()
    const languages = useLanguagesStore()

    const modulesDefs = ref<ModulesDefs | null>(null)

    const defaultIcon = 'mdi-star'

    const modules = computed<Modules>(() => {
        const modules: Modules = {}
        if (!modulesDefs.value) {
            return modules
        }
        Object.values(modulesDefs.value).forEach((m) => {
            const label = languages.languages.app_list_strings['moduleList']?.[m.name] ?? m.name
            let icon = m.icon || defaultIcon
            if (m.icon?.slice(0, 4) !== 'mdi-') {
                icon = `mdi-${m.icon}`
            }

            const moduleData = { 
                ...m,
                icon,
                label
            }
            moduleData.actions = getModuleActions(moduleData.actions)
            
            modules[m.name] = moduleData
        })
        return modules
    })

    const currentModule = computed(() => {
        const url = useUrlStore()
        const moduleName = route.params.module ?? url.module
        if (moduleName && typeof moduleName === 'string') {
            return modules.value[moduleName]
        }
        return null
    })

    const visibleModules = computed(() => {
        return backend.initData?.menu_modules.map((moduleName) => modules.value[moduleName]) ?? []
    })

    function getModuleActions(actions: Array<ModuleAction>) {
        const response: ModuleAction[] = []
        for (const action of actions) {
            if(!action.original_url){
                action.original_url = action.url
            }
            if (action.params?.view && action.params.view != route.params.action) {
                continue 
            }

            const recordId: string = route.params?.record ?? ''
            action.url = action.original_url?.replace('{record_id}', recordId)

            response.push(action)
        }
        return response
    }

    return {
        modules,
        modulesDefs,
        defaultIcon,
        visibleModules,
        currentModule,
    }
})
