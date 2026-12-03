import type { FunctionalComponent } from 'vue'
import AppChip from '@/Components/Core/AppChip.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import { Player } from '@/types'
import { TableColumn } from '@/types/table'

/** When the player was last seen, as "3 days" */
const LastSeen: FunctionalComponent<{ value?: string | null }> = (props) =>
  props.value ? Formatter.date(props.value, true) : '-'

export const playerColumns: TableColumn<Player>[] = [
  { field: 'name' },
  {
    field: 'user_id',
    header: 'user',
    component: AppChip,
    props: (player) => ({
      label: player.user?.name ?? Translator.tl('without_account'),
    }),
  },
  {
    field: 'last_seen_at',
    component: LastSeen,
    props: (player) => ({ value: player.last_seen_at }),
  },
]
