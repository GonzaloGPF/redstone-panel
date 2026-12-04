<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import AppIcon from '@/Components/Core/AppIcon.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { Addon, TrashedAddon } from '@/types/server'

/**
 * The addons of the trash, to take them back to the addons: in the dashboard, for the admins, while there is any.
 */
type Props = {
  addons: TrashedAddon[]
  /** The addons there are: one that was uploaded again cannot be taken out of the trash */
  installed?: Addon[]
  /** Another operation is on the way in the server: the buttons wait */
  busy?: boolean
}

const props = defineProps<Props>()

const { showConfirm } = useConfirm()
const sending = ref<string | null>(null)

const isInstalled = (addon: TrashedAddon) =>
  !!props.installed?.some(({ uuid }) => uuid === addon.uuid)

async function restore(addon: TrashedAddon) {
  const confirmed = await showConfirm(
    Translator.tl('restore_addon_confirm', { addon: addon.name }),
    { okText: Translator.tl('restore_world') }
  )

  if (!confirmed) return

  router.put(
    route('server-addon-trash.update'),
    { entry: addon.entry },
    {
      preserveScroll: true,
      onStart: () => (sending.value = addon.entry),
      onFinish: () => (sending.value = null),
    }
  )
}
</script>
<template>
  <AppCard
    block="dirt"
    :title="Translator.tl('addon_trash')"
    icon="delete"
    data-addon-trash
  >
    <ul
      class="flex flex-col divide-y divide-surface-200 dark:divide-surface-700"
    >
      <li
        v-for="addon in addons"
        :key="addon.entry"
        class="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0"
        data-trashed-addon
      >
        <AppIcon
          :icon="addon.type === 'resource' ? 'palette' : 'smart_toy'"
          class="text-2xl text-muted-color opacity-50"
        />
        <div class="flex min-w-0 flex-col">
          <span
            class="font-semibold"
            v-text="`${addon.name} v${addon.version}`"
          />
          <span
            class="text-xs text-muted-color"
            v-text="
              Translator.tl('trashed_ago', {
                time: Formatter.date(addon.trashedAt, true),
              })
            "
          />
          <span
            class="text-xs text-muted-color"
            v-text="
              Translator.tl('purged_at', {
                date: Formatter.date(addon.purgedAt),
              })
            "
          />
        </div>
        <span
          class="ml-auto text-sm text-muted-color"
          v-text="Formatter.bytes(addon.size)"
        />
        <AppButton
          :label="Translator.tl('restore_world')"
          icon="restore_from_trash"
          size="small"
          severity="secondary"
          :disabled="busy || isInstalled(addon)"
          :loading="sending === addon.entry"
          data-restore-addon
          @click="restore(addon)"
        />
      </li>
    </ul>
  </AppCard>
</template>
