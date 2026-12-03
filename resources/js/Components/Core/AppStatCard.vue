<script setup lang="ts">
import type { BlockName } from '@/objects/Blocks'
import Skeleton from 'primevue/skeleton'
import { computed } from 'vue'
import AppCard from '@/Components/Core/AppCard.vue'
import { Formatter } from '@/objects/Formatter'

type Props = {
  label: string
  icon?: string
  /** The block of its section (see AppCard) */
  block?: BlockName
  /** A pulsing skeleton takes its place while it is undefined (the statistic is still loading). Null is no value: - */
  value?: number | null
  /** How the value is written: as a number in the language of the user, unless another is given (12.5 h, 48 MB) */
  formatter?: (value: number) => string
}

const props = defineProps<Props>()

const formatted = computed(() => {
  if (props.value === undefined) return ''
  if (props.value === null) return '-'

  return (props.formatter ?? Formatter.number)(props.value)
})
</script>
<template>
  <AppCard :title="label" :icon="icon" :block="block" data-stat-card>
    <Skeleton v-if="value === undefined" width="5rem" height="2.5rem" />
    <p v-else class="text-4xl font-semibold" v-text="formatted" />
  </AppCard>
</template>
