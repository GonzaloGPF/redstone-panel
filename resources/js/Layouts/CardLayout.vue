<script setup lang="ts">
import AppAlert from '@/Components/Core/AppAlert.vue'
import AppToolbar from '@/Components/Core/AppToolbar.vue'
import Card from 'primevue/card'
import { Head } from '@inertiajs/vue3'
import { textureUri, type BlockName } from '@/objects/Blocks'
import { ActionName } from '@/types/actions'

type Props = {
  title?: string
  icon?: string
  description?: string
  alert?: string
  alertType?: string
  withoutHead?: boolean
  actions?: ActionName[]
  prependActions?: ActionName[]
  iconOnly?: boolean
  /** The block of the strip on top of the card, as AppCard has it */
  block?: BlockName
}

defineEmits(['view', 'create', 'edit', 'delete', 'restore', 'download', 'back'])
withDefaults(defineProps<Props>(), { iconOnly: true, block: 'grass' })
</script>
<template>
  <Card
    class="overflow-hidden border-2 border-surface-700 shadow-none dark:border-surface-950"
    :data-block="block"
  >
    <template #header>
      <div
        class="h-3 [image-rendering:pixelated]"
        :style="{ backgroundImage: textureUri(block), backgroundSize: '3rem' }"
        data-card-strip
      />
    </template>
    <template #title>
      <Head v-if="!withoutHead" :title="title" />
      <AppToolbar
        :title="title"
        :actions="actions"
        :prepend-actions="prependActions"
        :icon-only="iconOnly"
        @click="$emit($event)"
        class="p-2"
      />
    </template>
    <template #content>
      <div class="flex flex-col">
        <AppAlert
          v-if="!!alert"
          :message="alert"
          :type="alertType"
          class="mb-3"
        />
        <slot />
      </div>
    </template>
  </Card>
</template>
