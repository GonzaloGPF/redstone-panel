<script lang="ts" setup>
import AppDataTable from '@/Components/Core/AppDataTable.vue'
import AppModal from '@/Components/Core/AppModal.vue'
import PlayerForm from '@/Components/Forms/PlayerForm.vue'
import { playerColumns } from '@/config/columns/playerColumns'
import { playerFilters } from '@/config/filters/playerFilters'
import useCrud from '@/composables/useCrud'
import { Translator } from '@/objects/Translator'
import { Player } from '@/types'

/**
 * The players of the log of the server. Editing one links them to a user of the panel, or unlinks them.
 */
const { table, item, title, showModal, onAction, onSaved } =
  useCrud<Player>('player')
</script>
<template>
  <div>
    <AppDataTable
      ref="table"
      :src="route('players.index')"
      :columns="playerColumns"
      :filters-data="playerFilters"
      :actions="['edit']"
      :title="title"
      @action="onAction"
    />
    <AppModal
      v-model="showModal"
      :title="Translator.tl('link_player')"
      class="w-[28rem] max-w-[95vw]"
      modal
      closable
      hide-actions
    >
      <PlayerForm
        v-if="item"
        :player="item"
        @success="onSaved"
        @cancel="showModal = false"
      />
    </AppModal>
  </div>
</template>
