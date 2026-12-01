<template>
    <MintComments v-if="!recordStore.bean.isNew" v-show="isVisible" />
</template>

<script setup lang="ts">
import { computed } from 'vue'
import MintComments from '@/components/MintComments/MintComments.vue'
import { useMintCommentsStore } from '@/components/MintComments/MintCommentsStore'
import { useRecordViewStore } from '@/views/RecordView/RecordViewStore'

defineProps<{ data: any }>()

const recordStore = useRecordViewStore()
const commentsStore = useMintCommentsStore()

// In the edit view the panel only makes sense when the record already has comments.
const isVisible = computed(
    () => recordStore.view !== 'edit' || (!commentsStore.isInitialLoading && commentsStore.comments.length > 0),
)
</script>
