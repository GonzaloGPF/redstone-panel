<script lang="ts" setup>
import Tag from 'primevue/tag'
import { Head } from '@inertiajs/vue3'
import AppCard from '@/Components/Core/AppCard.vue'
import AppIcon from '@/Components/Core/AppIcon.vue'
import AppLogoMark from '@/Components/Core/AppLogoMark.vue'
import { Translator } from '@/objects/Translator'

const PERSONAL_SITE = 'https://zalospace.com'
const SOURCE_CODE = 'https://github.com/GonzaloGPF/redstone-panel'

const FEATURES = [
  { icon: 'dns', text: 'feature_status' },
  { icon: 'group', text: 'feature_players' },
  { icon: 'system_update', text: 'feature_upgrades' },
  { icon: 'public', text: 'feature_worlds' },
  { icon: 'campaign', text: 'feature_messages' },
]

const HIGHLIGHTS = [
  'highlight_ssr',
  'highlight_server',
  'highlight_operations',
  'highlight_backups',
  'highlight_quality',
]

const STACK = [
  'Laravel 13',
  'PHP 8.4',
  'Inertia v3 (SSR)',
  'Vue 3',
  'TypeScript',
  'PrimeVue 4',
  'Tailwind CSS 4',
  'MySQL',
  'Pest',
  'Larastan',
  'GitHub Actions',
]

const LINKS = [
  {
    href: PERSONAL_SITE,
    icon: 'person',
    text: 'personal_site',
    label: 'zalospace.com',
  },
  {
    href: SOURCE_CODE,
    icon: 'code',
    text: 'source_code',
    label: 'GonzaloGPF/redstone-panel',
  },
]

const t = (key: string) => Translator.t(`about.${key}`)
</script>
<template>
  <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 py-6">
    <Head :title="t('title')" />
    <header
      class="flex flex-col items-center gap-4 text-center sm:flex-row sm:text-left"
    >
      <AppLogoMark state="online" class="size-20 shrink-0" />
      <div class="flex flex-col gap-1">
        <h1 class="text-3xl font-bold md:text-4xl" v-text="t('title')" />
        <p class="text-muted-color" v-text="t('lead')" />
      </div>
    </header>
    <AppCard
      block="grass"
      :title="t('general_title')"
      icon="sports_esports"
      data-about-general
    >
      <div class="flex flex-col gap-4">
        <p v-text="t('general_intro')" />
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <li
            v-for="feature in FEATURES"
            :key="feature.text"
            class="flex items-start gap-3"
          >
            <AppIcon :icon="feature.icon" class="text-primary" />
            <span class="text-sm" v-text="t(feature.text)" />
          </li>
        </ul>
      </div>
    </AppCard>
    <AppCard
      block="redstone_ore"
      :title="t('technical_title')"
      icon="code"
      data-about-technical
    >
      <div class="flex flex-col gap-4">
        <p v-text="t('technical_intro')" />
        <ul class="flex list-disc flex-col gap-2 pl-5">
          <li
            v-for="highlight in HIGHLIGHTS"
            :key="highlight"
            class="text-sm"
            v-text="t(highlight)"
          />
        </ul>
        <div class="flex flex-col gap-2">
          <span
            class="text-sm font-semibold text-muted-color"
            v-text="t('stack')"
          />
          <div class="flex flex-wrap gap-2" data-about-stack>
            <Tag
              v-for="technology in STACK"
              :key="technology"
              severity="secondary"
              :value="technology"
            />
          </div>
        </div>
        <div
          class="flex flex-col gap-2 border-t border-surface-200 pt-4 dark:border-surface-700"
        >
          <span
            class="text-sm font-semibold text-muted-color"
            v-text="t('links_title')"
          />
          <div class="flex flex-col gap-3 sm:flex-row">
            <a
              v-for="link in LINKS"
              :key="link.href"
              :href="link.href"
              target="_blank"
              rel="noopener"
              class="flex items-center gap-3 rounded-lg border border-surface-200 px-4 py-3 transition-colors hover:border-primary dark:border-surface-700"
              data-about-link
            >
              <AppIcon :icon="link.icon" class="text-primary" />
              <span class="flex flex-col">
                <span class="text-sm text-muted-color" v-text="t(link.text)" />
                <span class="font-semibold" v-text="link.label" />
              </span>
            </a>
          </div>
        </div>
      </div>
    </AppCard>
  </div>
</template>
