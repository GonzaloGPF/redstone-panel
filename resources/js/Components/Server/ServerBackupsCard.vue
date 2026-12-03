<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import AppEmpty from '@/Components/Core/AppEmpty.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { Backup } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  backups?: Backup[]
  /** Shows a button to restore each backup, and another to back up now: for the admins */
  canRestore?: boolean
  /** Another operation is on the way in the server: the buttons wait */
  busy?: boolean
}

defineProps<Props>()

const { showConfirm } = useConfirm()
const sending = ref<string | null>(null)
const backingUp = ref(false)

function backUp() {
  router.post(
    route('server-backups.store'),
    {},
    {
      preserveScroll: true,
      onStart: () => (backingUp.value = true),
      onFinish: () => (backingUp.value = false),
    }
  )
}

async function restore(backup: Backup) {
  const confirmed = await showConfirm(
    Translator.tl('restore_confirm', {
      world: backup.world,
      date: Formatter.dateTimeFormat(backup.createdAt),
    }),
    { okText: Translator.actionTitle('restore') }
  )

  if (!confirmed) return

  router.post(
    route('server-restores.store'),
    { backup: backup.name },
    {
      preserveScroll: true,
      onStart: () => (sending.value = backup.name),
      onFinish: () => (sending.value = null),
    }
  )
}
</script>
<template>
  <AppCard
    block="bricks"
    :title="Translator.tl('backups')"
    icon="inventory_2"
    data-server-backups
  >
    <div class="flex flex-col gap-3">
      <div
        v-if="backups?.length || canRestore"
        class="flex flex-wrap items-center gap-3"
      >
        <p
          v-if="backups?.length"
          class="text-sm text-muted-color"
          v-text="
            Translator.tl('latest_backup', {
              time: Formatter.date(backups[0].createdAt, true),
            })
          "
        />
        <AppButton
          v-if="canRestore"
          :label="Translator.tl('backup_now')"
          icon="backup"
          size="small"
          class="ml-auto"
          :disabled="busy"
          :loading="backingUp"
          data-backup-now
          @click="backUp"
        />
      </div>
      <ul v-if="backups?.length" class="flex flex-col gap-2">
        <li
          v-for="backup in backups"
          :key="backup.name"
          class="flex flex-wrap items-center gap-x-3 gap-y-1"
          data-backup
        >
          <span
            class="text-sm font-medium"
            v-text="Formatter.dateTimeFormat(backup.createdAt)"
          />
          <Tag severity="secondary" :value="backup.world" data-backup-world />
          <span
            class="ml-auto text-sm text-muted-color"
            v-text="Formatter.bytes(backup.size)"
          />
          <AppButton
            v-if="canRestore"
            :label="Translator.actionTitle('restore')"
            icon="settings_backup_restore"
            size="small"
            severity="secondary"
            :disabled="busy"
            :loading="sending === backup.name"
            data-restore-backup
            @click="restore(backup)"
          />
        </li>
      </ul>
      <AppEmpty
        v-else-if="backups"
        :label="Translator.tl('no_backups')"
        class="text-muted-color"
      />
      <div v-else class="flex flex-col gap-3">
        <Skeleton width="60%" height="1rem" />
        <Skeleton width="100%" height="1.25rem" />
      </div>
    </div>
  </AppCard>
</template>
