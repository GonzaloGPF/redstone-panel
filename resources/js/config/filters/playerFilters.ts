import type { FilterField } from '@/types/filter'

export const playerFilters: FilterField[] = [
  { name: 'name' },
  { name: 'linked', input: 'boolean' },
  { name: 'last_seen_at', input: 'date', range: true },
]
