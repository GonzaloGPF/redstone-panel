<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppBlockCube from '@/Components/Core/AppBlockCube.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import AppEmpty from '@/Components/Core/AppEmpty.vue'
import { blockOfWorld } from '@/objects/Blocks'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { TrashedWorld } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  worlds?: TrashedWorld[]
  /** Another operation is on the way in the server: the buttons wait */
  busy?: boolean
}

defineProps<Props>()

const { showConfirm } = useConfirm()
const sending = ref<string | null>(null)

async function restore(world: TrashedWorld) {
  const confirmed = await showConfirm(
    Translator.tl('restore_world_confirm', { world: world.name }),
    { okText: Translator.tl('restore_world') }
  )

  if (!confirmed) return

  router.put(
    route('server-world-trash.update'),
    { entry: world.entry },
    {
      preserveScroll: true,
      onStart: () => (sending.value = world.entry),
      onFinish: () => (sending.value = null),
    }
  )
}
</script>
<template>
  <AppCard
    block="dirt"
    :title="Translator.tl('world_trash')"
    icon="delete"
    data-world-trash
  >
    <ul
      v-if="worlds?.length"
      class="flex flex-col divide-y divide-surface-200 dark:divide-surface-700"
    >
      <li
        v-for="world in worlds"
        :key="world.entry"
        class="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0"
        data-trashed-world
      >
        <AppBlockCube
          :block="blockOfWorld(world.name)"
          class="size-8 shrink-0 opacity-50 grayscale"
        />
        <div class="flex min-w-0 flex-col">
          <span class="font-semibold" v-text="world.name" />
          <span
            class="text-xs text-muted-color"
            v-text="
              Translator.tl('trashed_ago', {
                time: Formatter.date(world.trashedAt, true),
              })
            "
          />
          <span
            class="text-xs text-muted-color"
            data-purged-at
            v-text="
              Translator.tl('purged_at', {
                date: Formatter.date(world.purgedAt),
              })
            "
          />
        </div>
        <span
          class="ml-auto text-sm text-muted-color"
          v-text="Formatter.bytes(world.size)"
        />
        <AppButton
          :label="Translator.tl('restore_world')"
          icon="restore_from_trash"
          size="small"
          severity="secondary"
          :disabled="busy"
          :loading="sending === world.entry"
          data-restore-world
          @click="restore(world)"
        />
      </li>
    </ul>
    <AppEmpty
      v-else-if="worlds"
      :label="Translator.tl('trash_empty')"
      class="text-muted-color"
    />
    <div v-else class="flex flex-col gap-3">
      <Skeleton width="100%" height="1.5rem" />
    </div>
  </AppCard>
</template>
