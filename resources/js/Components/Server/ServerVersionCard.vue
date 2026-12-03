<script setup lang="ts">
import ProgressBar from 'primevue/progressbar'
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { Severity } from '@/types/design'
import type { ServerUpgradeState, UpgradeStatus } from '@/types/server'

type Props = {
  /** A skeleton takes its place while it is undefined */
  versions?: ServerUpgradeState
  /** Shows the button to upgrade the server: in the dashboard, for the admins */
  canUpgrade?: boolean
}

const STATUS_SEVERITIES: Record<UpgradeStatus, Severity> = {
  pending: 'info',
  running: 'info',
  succeeded: 'success',
  failed: 'danger',
}

const props = defineProps<Props>()

const { showConfirm } = useConfirm()
const sending = ref(false)

const lastUpgrade = computed(() => props.versions?.lastUpgrade)
const upgrading = computed(
  () =>
    lastUpgrade.value?.status === 'pending' ||
    lastUpgrade.value?.status === 'running'
)

const versionTag = computed<{ severity: Severity; label: string }>(() => {
  if (!props.versions?.latestVersion || !props.versions.installedVersion) {
    return { severity: 'secondary', label: Translator.tl('unknown') }
  }

  return props.versions.updateAvailable
    ? { severity: 'warn', label: Translator.tl('update_available') }
    : { severity: 'success', label: Translator.tl('up_to_date') }
})

const showUpgradeButton = computed(
  () =>
    props.canUpgrade &&
    props.versions?.upgradable &&
    props.versions.updateAvailable &&
    !upgrading.value
)

async function upgrade() {
  const version = props.versions?.latestVersion
  const confirmed = await showConfirm(
    Translator.tl('upgrade_confirm', { version }),
    { okText: Translator.tl('upgrade_to', { version }) }
  )

  if (!confirmed) return

  router.post(
    route('server-upgrades.store'),
    {},
    {
      preserveScroll: true,
      onStart: () => (sending.value = true),
      onFinish: () => (sending.value = false),
    }
  )
}
</script>
<template>
  <AppCard
    block="diamond_ore"
    :title="Translator.tl('versions')"
    icon="system_update"
    data-server-version
  >
    <div v-if="versions" class="flex flex-col gap-4">
      <div class="flex flex-wrap items-center gap-2">
        <Tag
          :severity="versionTag.severity"
          :value="versionTag.label"
          data-version-state
        />
      </div>
      <dl class="grid grid-cols-2 gap-4">
        <div>
          <dt
            class="text-sm text-muted-color"
            v-text="Translator.tl('installed_version')"
          />
          <dd
            class="text-xl font-semibold"
            data-installed-version
            v-text="versions.installedVersion ?? '-'"
          />
        </div>
        <div>
          <dt
            class="text-sm text-muted-color"
            v-text="Translator.tl('latest_version')"
          />
          <dd
            class="text-xl font-semibold"
            data-latest-version
            v-text="versions.latestVersion ?? '-'"
          />
        </div>
      </dl>
      <AppButton
        v-if="showUpgradeButton"
        :label="
          Translator.tl('upgrade_to', { version: versions.latestVersion })
        "
        icon="upgrade"
        :loading="sending"
        data-upgrade-button
        @click="upgrade"
      />
      <section
        v-if="lastUpgrade"
        class="flex flex-col gap-2 border-t border-surface-200 pt-4 dark:border-surface-700"
        data-last-upgrade
      >
        <div class="flex flex-wrap items-center gap-2">
          <span
            class="text-sm text-muted-color"
            v-text="Translator.tl('last_upgrade')"
          />
          <Tag
            :severity="STATUS_SEVERITIES[lastUpgrade.status]"
            :value="Translator.tConstName('upgrade_status', lastUpgrade.status)"
          />
          <span
            class="text-sm"
            v-text="
              `${lastUpgrade.fromVersion ?? '?'} → ${lastUpgrade.toVersion}`
            "
          />
          <span
            v-if="lastUpgrade.finishedAt"
            class="text-sm text-muted-color"
            v-text="
              Translator.tl('time_ago', {
                time: Formatter.date(lastUpgrade.finishedAt, true),
              })
            "
          />
        </div>
        <ProgressBar
          v-if="upgrading"
          mode="indeterminate"
          class="h-1.5"
          data-upgrade-progress
        />
        <details v-if="lastUpgrade.log?.length" :open="upgrading">
          <summary
            class="cursor-pointer text-sm"
            v-text="Translator.tl('upgrade_log')"
          />
          <ol
            class="mt-2 flex flex-col gap-1 font-mono text-xs"
            data-upgrade-log
          >
            <li v-for="(line, index) in lastUpgrade.log" :key="index">
              <span
                class="text-muted-color"
                v-text="Formatter.timeFormat(line.at)"
              />
              {{ line.message }}
            </li>
          </ol>
        </details>
      </section>
    </div>
    <div v-else class="flex flex-col gap-3">
      <Skeleton width="8rem" height="1.75rem" />
      <Skeleton width="12rem" height="2.5rem" />
    </div>
  </AppCard>
</template>
