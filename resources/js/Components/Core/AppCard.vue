<script setup lang="ts">
import Card from 'primevue/card'
import { computed } from 'vue'
import AppBlock from '@/Components/Core/AppBlock.vue'
import AppIcon from '@/Components/Core/AppIcon.vue'
import { textureUri, type BlockName } from '@/objects/Blocks'
import type { Severity } from '@/types/design'

type Props = {
  title?: string
  description?: string
  icon?: string
  /** Colors the outline and the title of the card. Without it, the card is the plain one. */
  severity?: Severity
  /**
   * The block of its section: a strip of its texture on top of the card, as the layer of grass of a block, and the
   * block in 2D instead of the icon of the title
   */
  block?: BlockName
}

type CardStyle = {
  card: string
  title: string
}

// Complete class names, so Tailwind can find them
const SEVERITY_STYLES: Record<Severity, CardStyle> = {
  secondary: {
    card: 'border-surface-400',
    title: 'text-surface-600 dark:text-surface-300',
  },
  success: {
    card: 'border-green-500',
    title: 'text-green-600 dark:text-green-400',
  },
  info: {
    card: 'border-sky-500',
    title: 'text-sky-600 dark:text-sky-400',
  },
  warn: {
    card: 'border-orange-500',
    title: 'text-orange-600 dark:text-orange-400',
  },
  help: {
    card: 'border-purple-500',
    title: 'text-purple-600 dark:text-purple-400',
  },
  danger: {
    card: 'border-red-500',
    title: 'text-red-600 dark:text-red-400',
  },
  contrast: {
    card: 'border-surface-900 dark:border-surface-0',
    title: 'text-surface-900 dark:text-surface-0',
  },
}

const props = defineProps<Props>()

const styles = computed(() =>
  props.severity ? SEVERITY_STYLES[props.severity] : undefined
)

/** Each pixel of the texture, three of the screen: the strip shows its top four rows */
const strip = computed(() =>
  props.block
    ? { backgroundImage: textureUri(props.block), backgroundSize: '3rem' }
    : undefined
)
</script>
<template>
  <Card
    :class="[
      'overflow-hidden border-2 shadow-none [--p-card-body-gap:1rem]',
      styles?.card ?? 'border-surface-700 dark:border-surface-950',
    ]"
    :data-block="block"
  >
    <template v-if="strip" #header>
      <div
        class="h-3 [image-rendering:pixelated]"
        :style="strip"
        data-card-strip
      />
    </template>
    <template v-if="title || icon || block" #title>
      <div :class="['flex items-center gap-2', styles?.title]">
        <AppBlock v-if="block" :block="block" class="size-6 shrink-0" />
        <AppIcon v-else-if="icon" :icon="icon" />
        <span v-if="title" v-text="title" />
      </div>
    </template>
    <template v-if="description" #subtitle>{{ description }}</template>
    <template #content>
      <slot />
    </template>
    <template v-if="$slots.footer" #footer>
      <slot name="footer" />
    </template>
  </Card>
</template>
