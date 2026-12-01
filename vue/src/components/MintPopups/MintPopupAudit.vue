<template>
    <div class="mint-popup-audit">
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="audit-message">
            {{ label('LBL_AUDIT_LOAD_ERROR') }}
        </v-alert>
        <template v-else>
            <v-data-table-server
                class="audit-table"
                :headers="headers"
                :items="items"
                :items-length="total"
                :items-per-page="paginateBy"
                :loading="isLoading"
                v-model:sort-by="sortBy"
                must-sort
                hide-default-footer
                :no-data-text="label('LBL_AUDIT_NO_CHANGES')"
            >
                <template v-slot:[`item.old_value`]="{ item }">
                    <span class="audit-value">{{ displayValue(item, 'before') }}</span>
                </template>
                <template v-slot:[`item.new_value`]="{ item }">
                    <span class="audit-value">{{ displayValue(item, 'after') }}</span>
                </template>
                <template v-slot:[`item.date_created`]="{ item }">
                    {{ displayDate(item.date_created) }}
                </template>
            </v-data-table-server>
            <MintDataTablePagination
                v-if="total > paginateBy"
                tableName="audit"
                :total="total"
                :paginateBy="paginateBy"
                :page="page"
                @pageChanged="changePage"
            />
        </template>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import MintDataTablePagination from '@/components/MintDataTablePagination/MintDataTablePagination.vue'
import { auditApi, AuditEntry, AuditSortKey } from '@/api/audit.api'
import { useBackendStore } from '@/store/backend'
import { useLanguagesStore } from '@/store/languages'
import { FieldVardef, useModulesStore } from '@/store/modules'
import { formatAuditValue } from './MintPopupAudit/formatAuditValue'

interface Props {
    data: {
        module: string
        id: string
    }
}

const props = defineProps<Props>()
const languages = useLanguagesStore()
const modules = useModulesStore()
const backend = useBackendStore()

const DEFAULT_PAGINATE_BY = 10
// Table column key -> API sort key
const SORT_KEYS: { [column: string]: AuditSortKey } = {
    field_label: 'field_name',
    created_by_name: 'created_by',
    date_created: 'date_created',
}

const items = ref<AuditEntry[]>([])
const total = ref(0)
const page = ref(0) // 0-based, as in MintDataTablePagination
const isLoading = ref(false)
const error = ref(false)
const sortBy = ref<{ key: string; order: 'asc' | 'desc' }[]>([{ key: 'date_created', order: 'desc' }])

const paginateBy = computed(() => {
    const configured = Number(backend.initData?.global?.list_max_entries_per_subpanel)
    return configured > 0 ? configured : DEFAULT_PAGINATE_BY
})

const label = (key: string) => languages.label(key, 'Audit')

const headers = computed(() => [
    { key: 'field_label', title: label('LBL_FIELD_NAME'), sortable: true },
    { key: 'old_value', title: label('LBL_OLD_NAME'), sortable: false },
    { key: 'new_value', title: label('LBL_NEW_VALUE'), sortable: false },
    { key: 'created_by_name', title: label('LBL_CREATED_BY'), sortable: true },
    { key: 'date_created', title: label('LBL_LIST_DATE'), sortable: true },
])

const vardefs = computed(() => (modules.modules[props.data.module]?.vardefs ?? {}) as { [field: string]: FieldVardef })
const boolLabels = computed(() => ({ yes: languages.label('LBL_YES'), no: languages.label('LBL_NO') }))

function displayValue(item: AuditEntry, which: 'before' | 'after') {
    return formatAuditValue(
        item[which],
        which === 'before' ? item.before_display : item.after_display,
        vardefs.value[item.field_name],
        item.data_type,
        boolLabels.value,
    )
}

function displayDate(value: string) {
    return formatAuditValue(value, null, undefined, 'datetime', boolLabels.value)
}

let abortController: AbortController | null = null

async function load() {
    abortController?.abort()
    abortController = new AbortController()
    const signal = abortController.signal
    const sort = sortBy.value[0]

    isLoading.value = true
    try {
        const response = await auditApi.fetchAudit(
            props.data.module,
            props.data.id,
            {
                page: page.value + 1,
                paginateBy: paginateBy.value,
                sortBy: SORT_KEYS[sort?.key] ?? 'date_created',
                sortOrder: sort?.order ?? 'desc',
            },
            signal,
        )
        if (signal.aborted) {
            return
        }
        if (response.status !== 200 || !Array.isArray(response.data?.items)) {
            throw new Error(`Audit request failed with status ${response.status}`)
        }
        items.value = response.data.items
        total.value = response.data.total
        error.value = false
    } catch (e) {
        if (signal.aborted) {
            return
        }
        error.value = true
    } finally {
        if (!signal.aborted) {
            isLoading.value = false
        }
    }
}

function changePage(newPage: number) {
    page.value = newPage
    load()
}

watch(sortBy, () => {
    page.value = 0
    load()
})

onMounted(async () => {
    await languages.fetchModuleLanguage('Audit')
    load()
})

onUnmounted(() => abortController?.abort())
</script>

<style scoped lang="scss">
.mint-popup-audit {
    width: 80vw;
    max-width: 1100px;

    .audit-message {
        margin: 8px 0;
    }

    .audit-table {
        background: transparent;
    }

    .audit-value {
        white-space: pre-wrap;
        word-break: break-word;
    }
}
</style>
