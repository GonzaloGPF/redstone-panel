<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppBlockCube from '@/Components/Core/AppBlockCube.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import AppEmpty from '@/Components/Core/AppEmpty.vue'
import AppModal from '@/Components/Core/AppModal.vue'
import ServerWorldCreateForm from '@/Components/Forms/ServerWorldCreateForm.vue'
import ServerWorldImportForm from '@/Components/Forms/ServerWorldImportForm.vue'
import { blockOfWorld } from '@/objects/Blocks'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { World } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  worlds?: World[]
  /**
   * Shows the buttons to play each of the other worlds or move it to the trash, and to create or import a world:
   * in the dashboard, for the admins
   */
  canManage?: boolean
  /** Another operation is on the way in the server: the buttons wait */
  busy?: boolean
  /** The largest .mcworld the panel takes, in megabytes */
  importMax?: number
  /** The days a world stays in the trash */
  trashDays?: number
}

const props = defineProps<Props>()

const { showConfirm } = useConfirm()
const sending = ref<string | null>(null)
const creating = ref(false)
const importing = ref(false)

async function trash(world: World) {
  const confirmed = await showConfirm(
    Translator.tl('trash_world_confirm', {
      world: world.name,
      days: props.trashDays ?? 30,
    }),
    { okText: Translator.tl('move_to_trash') }
  )

  if (!confirmed) return

  router.delete(route('server-worlds.destroy'), {
    data: { folder: world.folder },
    preserveScroll: true,
    onStart: () => (sending.value = world.folder),
    onFinish: () => (sending.value = null),
  })
}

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
        <div
          v-if="canManage && !world.current"
          class="flex w-full justify-end gap-2 sm:w-auto"
        >
          <AppButton
            :label="Translator.tl('play_this_world')"
            icon="swap_horiz"
            size="small"
            severity="secondary"
            :disabled="busy"
            :loading="sending === world.folder"
            data-switch-world
            @click="play(world)"
          />
          <AppButton
            :title="Translator.tl('move_to_trash')"
            :aria-label="Translator.tl('move_to_trash')"
            icon="delete"
            size="small"
            severity="danger"
            outlined
            :disabled="busy || sending === world.folder"
            data-trash-world
            @click="trash(world)"
          />
        </div>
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
    <template v-if="canManage && worlds" #footer>
      <div class="flex flex-wrap justify-end gap-2">
        <AppButton
          :label="Translator.tl('import_world')"
          icon="upload_file"
          size="small"
          severity="secondary"
          :disabled="busy"
          data-import-world
          @click="importing = true"
        />
        <AppButton
          :label="Translator.tl('new_world')"
          icon="add"
          size="small"
          :disabled="busy"
          data-new-world
          @click="creating = true"
        />
      </div>
      <AppModal
        v-model="creating"
        :title="Translator.tl('new_world')"
        class="w-[32rem] max-w-[95vw]"
        modal
        closable
        hide-actions
      >
        <ServerWorldCreateForm
          @success="creating = false"
          @cancel="creating = false"
        />
      </AppModal>
      <AppModal
        v-model="importing"
        :title="Translator.tl('import_world')"
        class="w-[32rem] max-w-[95vw]"
        modal
        closable
        hide-actions
      >
        <ServerWorldImportForm
          :max-size="importMax ?? 512"
          @success="importing = false"
          @cancel="importing = false"
        />
      </AppModal>
    </template>
  </AppCard>
</template>
