<script setup lang="ts">
import ProgressBar from 'primevue/progressbar'
import Tag from 'primevue/tag'
import { computed } from 'vue'
import AppCard from '@/Components/Core/AppCard.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { Severity } from '@/types/design'
import type { ServerOperation, UpgradeStatus } from '@/types/server'

type Props = {
  /** The last switch of world or restore of a backup */
  operation: ServerOperation
}

const STATUS_SEVERITIES: Record<UpgradeStatus, Severity> = {
  pending: 'info',
  running: 'info',
  succeeded: 'success',
  failed: 'danger',
}

const props = defineProps<Props>()

const running = computed(
  () =>
    props.operation.status === 'pending' || props.operation.status === 'running'
)
</script>
<template>
  <AppCard
    block="redstone_ore"
    :title="Translator.tl('last_operation')"
    icon="build"
    data-server-operation
  >
    <div class="flex flex-col gap-2">
      <div class="flex flex-wrap items-center gap-2">
        <span
          class="font-semibold"
          v-text="
            Translator.tConstName('server_operation_type', operation.type)
          "
        />
        <Tag
          :severity="STATUS_SEVERITIES[operation.status]"
          :value="Translator.tConstName('upgrade_status', operation.status)"
          data-operation-status
        />
        <span class="text-sm" v-text="operation.target" />
        <span
          v-if="operation.finishedAt"
          class="text-sm text-muted-color"
          v-text="
            Translator.tl('time_ago', {
              time: Formatter.date(operation.finishedAt, true),
            })
          "
        />
      </div>
      <ProgressBar
        v-if="running"
        mode="indeterminate"
        class="h-1.5"
        data-operation-progress
      />
      <details v-if="operation.log.length" :open="running">
        <summary
          class="cursor-pointer text-sm"
          v-text="Translator.tl('operation_log')"
        />
        <ol
          class="mt-2 flex flex-col gap-1 font-mono text-xs"
          data-operation-log
        >
          <li v-for="(line, index) in operation.log" :key="index">
            <span
              class="text-muted-color"
              v-text="Formatter.timeFormat(line.at)"
            />
            {{ line.message }}
          </li>
        </ol>
      </details>
    </div>
  </AppCard>
</template>
