/**
 * What the Minecraft server says about itself (see MinecraftServerInterface). Only checkedAt is there when it is
 * offline, and the address is only given to the users of the panel.
 */
export type ServerStatus = {
  online: boolean
  address?: string
  latency: number | null
  motd: string | null
  version: string | null
  protocol: number | null
  players: number | null
  maxPlayers: number | null
  world: string | null
  gameMode: string | null
  checkedAt: string
}

export type World = {
  name: string
  folder: string
  current: boolean
  /** In bytes */
  size: number
  modifiedAt: string | null
}

export type GameSettings = {
  levelName: string | null
  gameMode: string | null
  difficulty: string | null
  maxPlayers: number | null
  allowCheats: boolean | null
  viewDistance: number | null
}

export type UpgradeStatus = 'pending' | 'running' | 'succeeded' | 'failed'

export type UpgradeSummary = {
  id: string
  fromVersion: string | null
  toVersion: string
  status: UpgradeStatus
  startedAt: string | null
  finishedAt: string | null
  /** Only for the admins */
  log?: { at: string; message: string }[]
}

/** What the home page tells about the server, besides its status (see ServerOverviewService) */
export type ServerOverview = {
  installedVersion: string | null
  latestVersion: string | null
  updateAvailable: boolean
  /** Whether this server can be upgraded from the panel: the demo one cannot */
  upgradable: boolean
  worlds: World[]
  settings: GameSettings
  lastUpgrade: UpgradeSummary | null
}
