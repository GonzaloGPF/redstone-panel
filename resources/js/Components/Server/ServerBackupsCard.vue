<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import AppCard from '@/Components/Core/AppCard.vue'
import AppEmpty from '@/Components/Core/AppEmpty.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { Backup } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  backups?: Backup[]
}

defineProps<Props>()
</script>
<template>
  <AppCard
    :title="Translator.tl('backups')"
    icon="inventory_2"
    data-server-backups
  >
    <div v-if="backups?.length" class="flex flex-col gap-3">
      <p
        class="text-sm text-muted-color"
        v-text="
          Translator.tl('latest_backup', {
            time: Formatter.date(backups[0].createdAt, true),
          })
        "
      />
      <ul class="flex flex-col gap-2">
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
          <span
            class="ml-auto text-sm text-muted-color"
            v-text="Formatter.bytes(backup.size)"
          />
        </li>
      </ul>
    </div>
    <AppEmpty
      v-else-if="backups"
      :label="Translator.tl('no_backups')"
      class="text-muted-color"
    />
    <div v-else class="flex flex-col gap-3">
      <Skeleton width="60%" height="1rem" />
      <Skeleton width="100%" height="1.25rem" />
    </div>
  </AppCard>
</template>
