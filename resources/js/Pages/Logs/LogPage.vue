<script setup lang="ts">
import { Head, router, usePoll } from '@inertiajs/vue3'
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { debounce } from 'lodash-es'
import { reactive, ref, watch } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import AppEmpty from '@/Components/Core/AppEmpty.vue'
import iSearch from '@/Components/Inputs/iSearch.vue'
import iSelect from '@/Components/Inputs/iSelect.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { InputValue } from '@/types/input'
import type { LogLevel, LogPage, LogSource } from '@/types/log'

/**
 * The last entries of the log of the server or of the panel, the newest first: for the admins. The log, the text to
 * look for and the least serious level are in the url, and the entries are polled.
 */
type Props = {
  filters: { source: LogSource; search: string | null; level: LogLevel | null }
  /** Deferred: skeletons take its place while it is undefined */
  log?: LogPage
}

const props = defineProps<Props>()

const SOURCES: LogSource[] = ['server', 'panel']
const POLL_INTERVAL = 10_000
const SEARCH_DEBOUNCE_MS = 400

const SEVERITIES: Record<LogLevel, string> = {
  debug: 'secondary',
  info: 'info',
  warning: 'warn',
  error: 'danger',
}

// The inputs take undefined, not null, as nothing
const query = reactive<{
  source: LogSource
  search: InputValue
  level: InputValue
}>({
  source: props.filters.source,
  search: props.filters.search ?? undefined,
  level: props.filters.level ?? undefined,
})

// Only what is chosen goes to the url
const reload = () =>
  router.get(
    route('logs.show'),
    {
      source: query.source,
      ...(query.search ? { search: String(query.search) } : {}),
      ...(query.level ? { level: String(query.level) } : {}),
    },
    { preserveState: true, preserveScroll: true, replace: true }
  )

watch(() => [query.source, query.level], reload)
watch(() => query.search, debounce(reload, SEARCH_DEBOUNCE_MS))

const { showConfirm } = useConfirm()
const clearing = ref(false)

// What the log has until now is no longer shown; the file is kept
async function clear() {
  const confirmed = await showConfirm(Translator.tl('clear_log_confirm'), {
    okText: Translator.tl('clear_log'),
  })

  if (!confirmed) return

  router.delete(route('logs.destroy'), {
    data: { source: query.source },
    preserveScroll: true,
    onStart: () => (clearing.value = true),
    onFinish: () => (clearing.value = false),
  })
}

// A poll that fails (the panel is being deployed, 503) leaves the page as it is: the next one will tell
usePoll(POLL_INTERVAL, { only: ['log'], onHttpException: () => false })
</script>
<template>
  <div class="flex flex-col gap-6 pb-6">
    <Head :title="Translator.tl('logs')" />
    <AppCard
      block="stone"
      :title="Translator.tl('logs')"
      icon="receipt_long"
      data-logs
    >
      <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-3">
          <div class="flex gap-2" role="tablist">
            <AppButton
              v-for="source in SOURCES"
              :key="source"
              :label="Translator.tConstName('log_sources', source)"
              :severity="query.source === source ? undefined : 'secondary'"
              :outlined="query.source !== source"
              size="small"
              role="tab"
              :aria-selected="query.source === source"
              :data-log-source="source"
              @click="query.source = source"
            />
          </div>
          <iSearch
            v-model="query.search"
            name="search"
            class="min-w-48 flex-1"
            hide-label
            :placeholder="Translator.actionTitle('search')"
          />
          <iSelect
            v-model="query.level"
            name="level"
            src="log_levels"
            class="w-48"
            :placeholder="Translator.tl('min_level')"
            hide-label
            clearable
          />
          <AppButton
            v-if="log?.file"
            :label="Translator.tl('clear_log')"
            icon="delete_sweep"
            severity="secondary"
            outlined
            size="small"
            :loading="clearing"
            data-log-clear
            @click="clear"
          />
        </div>
        <p v-if="log?.file" class="text-xs text-muted-color" data-log-file>
          {{
            Translator.tl('log_showing', { limit: log.limit, file: log.file })
          }}
          <span
            v-if="log.clearedAt"
            data-log-cleared
            v-text="
              Translator.tl('log_cleared_at', {
                date: Formatter.dateTimeFormat(log.clearedAt),
              })
            "
          />
        </p>
        <!-- The newest entries are at the top: the box scrolls to the older ones -->
        <ul
          v-if="log?.entries.length"
          class="flex max-h-[60vh] flex-col divide-y divide-surface-200 overflow-y-auto rounded border border-surface-200 px-3 font-mono text-xs dark:divide-surface-700 dark:border-surface-700"
          data-log-entries
        >
          <li
            v-for="(entry, index) in log.entries"
            :key="`${entry.at}-${index}`"
            class="flex flex-wrap items-start gap-x-3 gap-y-1 py-1.5"
            data-log-entry
            :data-level="entry.level"
          >
            <span
              class="w-36 shrink-0 text-muted-color"
              v-text="entry.at ?? ''"
            />
            <Tag
              :severity="SEVERITIES[entry.level]"
              :value="Translator.tConstName('log_levels', entry.level)"
              class="w-24 shrink-0"
            />
            <span
              class="min-w-0 flex-1 break-all whitespace-pre-wrap"
              data-log-message
              v-text="entry.message"
            />
            <details v-if="entry.details" class="w-full" data-log-details>
              <summary
                class="cursor-pointer text-muted-color"
                v-text="Translator.tl('log_details')"
              />
              <pre
                class="mt-1 max-h-96 overflow-auto rounded bg-surface-100 p-2 dark:bg-surface-800"
                v-text="entry.details"
              />
            </details>
          </li>
        </ul>
        <AppEmpty
          v-else-if="log"
          :label="Translator.tl(log.file ? 'no_log_entries' : 'no_log_file')"
          class="text-muted-color"
        />
        <div v-else class="flex flex-col gap-3">
          <Skeleton width="100%" height="1.25rem" />
          <Skeleton width="90%" height="1.25rem" />
          <Skeleton width="95%" height="1.25rem" />
        </div>
      </div>
    </AppCard>
  </div>
</template>
