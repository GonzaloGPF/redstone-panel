<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import AppEmpty from '@/Components/Core/AppEmpty.vue'
import AppIcon from '@/Components/Core/AppIcon.vue'
import AppModal from '@/Components/Core/AppModal.vue'
import ServerAddonUploadForm from '@/Components/Forms/ServerAddonUploadForm.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { Addon, World } from '@/types/server'

/**
 * The addons uploaded to the panel, with the worlds that play them: they are uploaded and moved to the trash here,
 * and each world chooses its own in the card of the worlds. In the dashboard, for the admins.
 */
type Props = {
  /** Skeletons take their place while it is undefined */
  addons?: Addon[]
  /** To tell the names of the worlds that play each addon */
  worlds?: World[]
  /** Another operation is on the way in the server: the buttons wait */
  busy?: boolean
  /** The largest file the panel takes, in megabytes */
  importMax?: number
  /** The days an addon stays in the trash */
  trashDays?: number
}

const props = defineProps<Props>()

const { showConfirm } = useConfirm()
const sending = ref<string | null>(null)
const uploading = ref(false)

// The names of the worlds that play an addon, by their folders
const worldNames = (addon: Addon) =>
  addon.worlds
    .map(
      (folder) =>
        props.worlds?.find((world) => world.folder === folder)?.name ?? folder
    )
    .join(', ')

async function trash(addon: Addon) {
  const confirmed = await showConfirm(
    Translator.tl('trash_addon_confirm', {
      addon: addon.name,
      days: props.trashDays ?? 30,
    }),
    { okText: Translator.tl('move_to_trash') }
  )

  if (!confirmed) return

  router.delete(route('server-addons.destroy'), {
    data: { uuid: addon.uuid },
    preserveScroll: true,
    onStart: () => (sending.value = addon.uuid),
    onFinish: () => (sending.value = null),
  })
}
</script>
<template>
  <AppCard
    block="oak_planks"
    :title="Translator.tl('addons')"
    icon="extension"
    data-server-addons
  >
    <ul
      v-if="addons?.length"
      class="flex flex-col divide-y divide-surface-200 dark:divide-surface-700"
    >
      <li
        v-for="addon in addons"
        :key="addon.uuid"
        class="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0"
        data-addon
      >
        <AppIcon
          :icon="addon.type === 'resource' ? 'palette' : 'smart_toy'"
          class="text-2xl text-muted-color"
        />
        <div class="flex min-w-0 flex-1 flex-col">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-semibold" v-text="addon.name" />
            <span
              class="text-xs text-muted-color"
              v-text="`v${addon.version}`"
            />
            <Tag
              severity="secondary"
              :value="Translator.tl(`${addon.type}_pack`)"
            />
            <Tag
              v-if="addon.scripts"
              severity="warn"
              :value="Translator.tl('addon_scripts')"
            />
          </div>
          <span
            v-if="addon.description"
            class="truncate text-xs text-muted-color"
            v-text="addon.description"
          />
          <span
            v-if="addon.missing.length"
            class="text-xs text-red-600 dark:text-red-400"
            data-addon-missing
            v-text="Translator.tl('addon_missing')"
          />
          <span
            v-if="addon.needsNewerServer"
            class="text-xs text-red-600 dark:text-red-400"
            data-addon-newer
            v-text="
              Translator.tl('addon_newer_server', {
                version: addon.minEngineVersion ?? '',
              })
            "
          />
          <span
            v-if="addon.scripts"
            class="text-xs text-amber-700 dark:text-amber-400"
            data-addon-scripts
            v-text="Translator.tl('addon_scripts_hint')"
          />
          <span
            class="text-xs text-muted-color"
            data-addon-worlds
            v-text="
              addon.worlds.length
                ? Translator.tl('played_in', { worlds: worldNames(addon) })
                : Translator.tl('played_nowhere')
            "
          />
        </div>
        <span
          class="text-sm text-muted-color"
          v-text="Formatter.bytes(addon.size)"
        />
        <AppButton
          :title="Translator.tl('move_to_trash')"
          :aria-label="Translator.tl('move_to_trash')"
          icon="delete"
          size="small"
          severity="danger"
          outlined
          :disabled="busy"
          :loading="sending === addon.uuid"
          data-trash-addon
          @click="trash(addon)"
        />
      </li>
    </ul>
    <AppEmpty
      v-else-if="addons"
      :label="Translator.tl('no_addons')"
      class="text-muted-color"
    />
    <div v-else class="flex flex-col gap-3">
      <Skeleton width="100%" height="1.5rem" />
    </div>
    <template v-if="addons" #footer>
      <div class="flex justify-end">
        <AppButton
          :label="Translator.tl('upload_addon')"
          icon="upload_file"
          size="small"
          :disabled="busy"
          data-upload-addon
          @click="uploading = true"
        />
      </div>
      <AppModal
        v-model="uploading"
        :title="Translator.tl('upload_addon')"
        class="w-[32rem] max-w-[95vw]"
        modal
        closable
        hide-actions
      >
        <ServerAddonUploadForm
          :max-size="importMax ?? 512"
          @success="uploading = false"
          @cancel="uploading = false"
        />
      </AppModal>
    </template>
  </AppCard>
</template>
