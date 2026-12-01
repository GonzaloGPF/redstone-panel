<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import AppCard from '@/Components/Core/AppCard.vue'
import AppEmpty from '@/Components/Core/AppEmpty.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { World } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  worlds?: World[]
}

defineProps<Props>()
</script>
<template>
  <AppCard :title="Translator.tl('worlds')" icon="public" data-server-worlds>
    <ul
      v-if="worlds?.length"
      class="flex flex-col divide-y divide-surface-200 dark:divide-surface-700"
    >
      <li
        v-for="world in worlds"
        :key="world.folder"
        class="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0"
        data-world
        :data-current="world.current"
      >
        <span class="font-semibold" v-text="world.name" />
        <Tag
          v-if="world.current"
          severity="success"
          :value="Translator.tl('current_world')"
        />
        <span
          class="ml-auto text-sm text-muted-color"
          v-text="Formatter.bytes(world.size)"
        />
        <span
          v-if="world.modifiedAt"
          class="w-full text-xs text-muted-color sm:w-auto"
          v-text="
            Translator.tl('modified', {
              time: Formatter.date(world.modifiedAt, true),
            })
          "
        />
      </li>
    </ul>
    <AppEmpty
      v-else-if="worlds"
      :label="Translator.tl('no_worlds')"
      class="text-muted-color"
    />
    <div v-else class="flex flex-col gap-3">
      <Skeleton width="100%" height="1.5rem" />
      <Skeleton width="70%" height="1.5rem" />
    </div>
  </AppCard>
</template>
