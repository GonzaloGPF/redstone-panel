<script setup lang="ts">
/**
 * A block in 3D: a cube in isometric perspective, with its top lit and its sides in shadow, as the game draws them.
 * Each face is its texture, skewed onto the cube. Decorative unless it has a title.
 */
import { computed } from 'vue'
import { BLOCK_SIZE, facesOf, runsOf, type BlockName } from '@/objects/Blocks'

type Props = {
  block: BlockName
  title?: string
}

const props = defineProps<Props>()

/** Each face takes the square of its texture (BLOCK_SIZE wide) to its place in the cube, two BLOCK_SIZE wide */
const FACES = [
  { name: 'top', matrix: `1 0.5 -1 0.5 ${BLOCK_SIZE} 0`, shade: 0 },
  { name: 'left', matrix: `1 0.5 0 1 0 ${BLOCK_SIZE / 2}`, shade: 0.18 },
  {
    name: 'right',
    matrix: `1 -0.5 0 1 ${BLOCK_SIZE} ${BLOCK_SIZE}`,
    shade: 0.36,
  },
] as const

const faces = computed(() => {
  const { top, side } = facesOf(props.block)

  return FACES.map((face) => ({
    ...face,
    runs: runsOf(face.name === 'top' ? top : side),
  }))
})
</script>
<template>
  <svg
    xmlns="http://www.w3.org/2000/svg"
    :viewBox="`0 0 ${BLOCK_SIZE * 2} ${BLOCK_SIZE * 2}`"
    :role="title ? 'img' : undefined"
    :aria-hidden="title ? undefined : 'true'"
    :data-block="block"
  >
    <title v-if="title" v-text="title" />
    <g
      v-for="face in faces"
      :key="face.name"
      :transform="`matrix(${face.matrix})`"
    >
      <!-- A bit taller than a pixel, so no seam shows between the rows once skewed -->
      <rect
        v-for="run in face.runs"
        :key="`${run.x}-${run.y}`"
        :x="run.x"
        :y="run.y"
        :width="run.width + 0.04"
        height="1.04"
        :fill="run.color"
      />
      <rect
        v-if="face.shade"
        :width="BLOCK_SIZE"
        :height="BLOCK_SIZE"
        fill="#000"
        :fill-opacity="face.shade"
      />
    </g>
  </svg>
</template>
