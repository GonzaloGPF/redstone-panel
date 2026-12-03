<script setup lang="ts">
/**
 * A block in 2D: the texture of its side, flat. Decorative unless it has a title.
 */
import { computed } from 'vue'
import { BLOCK_SIZE, facesOf, runsOf, type BlockName } from '@/objects/Blocks'

type Props = {
  block: BlockName
  title?: string
}

const props = defineProps<Props>()

const runs = computed(() => runsOf(facesOf(props.block).side))
</script>
<template>
  <svg
    xmlns="http://www.w3.org/2000/svg"
    :viewBox="`0 0 ${BLOCK_SIZE} ${BLOCK_SIZE}`"
    shape-rendering="crispEdges"
    :role="title ? 'img' : undefined"
    :aria-hidden="title ? undefined : 'true'"
    :data-block="block"
  >
    <title v-if="title" v-text="title" />
    <rect
      v-for="run in runs"
      :key="`${run.x}-${run.y}`"
      :x="run.x"
      :y="run.y"
      :width="run.width"
      height="1"
      :fill="run.color"
    />
  </svg>
</template>
