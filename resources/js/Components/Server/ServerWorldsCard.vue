<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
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
import type { World } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  worlds?: World[]
  /** Shows a button to play each of the other worlds: in the dashboard, for the admins */
  canSwitch?: boolean
  /** Another operation is on the way in the server: the buttons wait */
  busy?: boolean
}

defineProps<Props>()

const { showConfirm } = useConfirm()
const sending = ref<string | null>(null)

async function play(world: World) {
  const confirmed = await showConfirm(
    Translator.tl('switch_world_confirm', { world: world.name }),
    { okText: Translator.tl('play_this_world') }
  )

  if (!confirmed) return

  router.put(
    route('server-world.update'),
    { folder: world.folder },
    {
      preserveScroll: true,
      onStart: () => (sending.value = world.folder),
      onFinish: () => (sending.value = null),
    }
  )
}
</script>
<template>
  <AppCard
    block="sand"
    :title="Translator.tl('worlds')"
    icon="public"
    data-server-worlds
  >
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
        <AppBlockCube
          :block="blockOfWorld(world.name)"
          class="size-8 shrink-0"
          data-world-block
        />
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
        <AppButton
          v-if="canSwitch && !world.current"
          :label="Translator.tl('play_this_world')"
          icon="swap_horiz"
          size="small"
          severity="secondary"
          :disabled="busy"
          :loading="sending === world.folder"
          data-switch-world
          @click="play(world)"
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
