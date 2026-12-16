<script lang="ts" setup>
import Menubar from 'primevue/menubar'
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import AppImage from '@/Components/Core/AppImage.vue'
import { Translator } from '@/objects/Translator'

const page = usePage()
const items = computed(() => [
  {
    label: page.props.appName,
    icon: 'home',
  },
])
</script>
<template>
  <Menubar :model="items" class="flex justify-center">
    <template #end>
      <a
        href="https://www.minecraft.net/en-us/download"
        target="_blank"
        rel="noopener noreferrer"
        :title="Translator.tl('download_minecraft')"
        class="transition-opacity hover:opacity-80"
      >
        <AppImage
          src="/images/minecraft-logo.png"
          :alt="Translator.tl('download_minecraft')"
          width="24"
          height="24"
        />
      </a>
    </template>
  </Menubar>
</template>
