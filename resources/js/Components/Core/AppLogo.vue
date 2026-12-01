<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import AppLogoMark from '@/Components/Core/AppLogoMark.vue'

// The name comes from the props, not from the document: the SSR server has none
const page = usePage()
</script>
<template>
  <div class="flex justify-center flex-col mx-auto items-center">
    <AppLogoMark :title="page.props.appName" class="w-24 md:w-32 lg:w-40" />
    <h1
      id="title"
      class="text-lg md:text-5xl lg:text-6xl mt-3 font-bold whitespace-nowrap"
      v-text="page.props.appName"
    />
  </div>
</template>
