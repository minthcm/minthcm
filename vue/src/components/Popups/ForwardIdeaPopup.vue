<template>
    <div class="mint-popup-forward-idea">
        <Field
            view="edit"
            :defs="userNameDefs"
            :data="{ bean: form }"
            :label="languagesStore.label('LBL_FORWARD_IDEA_USER', MODULE)"
            :required="true"
            :isDirty="submitted"
            :errorMessage="errorMessage"
            :field="form.fields.user_name"
            :modelValue="form.fields.user_name.model"
            @update:modelValue="onUserChange"
        />
        <div class="mint-popup-buttons">
            <v-btn color="primary" :loading="loading" :disabled="loading" @click="submit">
                {{ languagesStore.label('LBL_FORWARD', MODULE) }}
            </v-btn>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import Field from '@/components/Fields/Field.vue'
import { useField } from '@/components/Fields/useField'
import { mintApi } from '@/api/api'
import { useLanguagesStore } from '@/store/languages'
import { useModulesStore, FieldVardef } from '@/store/modules'
import { usePopupsStore } from '@/store/popups'
import { useBean } from '@/composables/useBean'

interface ForwardIdeaPopupProps {
    data: {
        bean: ReturnType<typeof useBean>
    }
}

const MODULE = 'Ideas'

const props = defineProps<ForwardIdeaPopupProps>()
const emit = defineEmits(['close'])
const languagesStore = useLanguagesStore()
const modulesStore = useModulesStore()
const popupsStore = usePopupsStore()

// The decision maker relate field of Ideas, reused so the picker searches Users the same way
// as on the record view.
const userNameDefs = computed<FieldVardef>(
    () =>
        (modulesStore.modules[MODULE]?.vardefs as Record<string, FieldVardef> | undefined)?.user_name ?? {
            name: 'user_name',
            type: 'relate',
            module: 'Users',
            id_name: 'user_id',
            rname: 'name',
            label: 'LBL_FORWARD_IDEA_USER',
        },
)
const userIdDefs: FieldVardef = { name: 'user_id', type: 'id', label: 'LBL_USER_ID' }

// The relate field component reads its value from `data.bean.fields`; this local form carries
// only the two fields it needs instead of a full bean.
const form = reactive({
    attributes: {} as Record<string, unknown>,
    fields: {
        user_name: useField<string>(userNameDefs.value, ''),
        user_id: useField<string>(userIdDefs, ''),
    },
})

const submitted = ref(false)
const loading = ref(false)

const errorMessage = computed(() =>
    submitted.value && !form.fields.user_id.model ? 'LBL_MINT4_ERROR_REQUIRED_FIELD' : '',
)

function onUserChange(name: string, additionalFields?: Record<string, string>) {
    form.fields.user_name.model = name ?? ''
    form.fields.user_id.model = additionalFields?.user_id ?? ''
}

async function submit() {
    submitted.value = true
    if (!form.fields.user_id.model) {
        return
    }
    loading.value = true
    try {
        const response = await mintApi.post(`${MODULE}/forward`, {
            id: props.data.bean.id,
            module: MODULE,
            user_id: form.fields.user_id.model,
        })
        if (!response?.data?.success) {
            // A failed request is already reported by the global error handler.
            return
        }
        // The idea is already saved: confirm it before the reload, as GenericApiAction does,
        // so a failing retrieve() cannot swallow the success message.
        emit('close')
        await popupsStore.alert(languagesStore.label(response.data.message, MODULE))
        await props.data.bean.retrieve()
    } finally {
        loading.value = false
    }
}
</script>

<style scoped lang="scss">
.mint-popup-forward-idea {
    display: flex;
    flex-direction: column;
    gap: 32px;
    min-width: 400px;
    .mint-popup-buttons {
        display: flex;
        justify-content: flex-end;
        border-top: thin solid #0002;
        padding: 16px 0px 0px 0px;
    }
}
</style>
