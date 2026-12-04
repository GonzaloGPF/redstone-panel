/**
 * What the Minecraft server says about itself (see MinecraftServerInterface). Only checkedAt is there when it is
 * offline, and the address is only given to the users of the panel.
 */
export type ServerStatus = {
  online: boolean
  /** The edition of Minecraft the server is of: the players need the same one */
  edition: 'bedrock' | 'java'
  address?: string
  motd: string | null
  version: string | null
  players: number | null
  maxPlayers: number | null
  world: string | null
  gameMode: string | null
  /** When it said it had started, while it is online */
  startedAt: string | null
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

/** A world of the trash, which is deleted for good at purgedAt */
export type TrashedWorld = {
  name: string
  /** Its name in the trash, which restores it */
  entry: string
  /** The folder it had in the worlds */
  folder: string
  /** In bytes */
  size: number
  trashedAt: string
  purgedAt: string
}

/** A pack uploaded to the panel, of resources (textures, sounds) or of behavior (entities, recipes, scripts) */
export type Addon = {
  uuid: string
  name: string
  description: string
  type: 'resource' | 'behavior'
  version: string
  /** The version of Minecraft it needs, if its manifest says it */
  minEngineVersion: string | null
  /** It needs a version of Minecraft newer than the one of the server */
  needsNewerServer: boolean
  /** It has scripts, which can need the experiments of the world */
  scripts: boolean
  /** The UUIDs of the packs it needs: the worlds that play it play the ones of the panel too */
  dependencies: string[]
  /** The UUIDs of the packs it needs that are not in the panel: they have to be uploaded too */
  missing: string[]
  /** In bytes */
  size: number
  /** The folders of the worlds that play it */
  worlds: string[]
}

/** An addon of the trash, which is deleted for good at purgedAt */
export type TrashedAddon = {
  uuid: string
  name: string
  type: 'resource' | 'behavior'
  version: string
  /** Its name in the trash, which restores it */
  entry: string
  /** In bytes */
  size: number
  trashedAt: string
  purgedAt: string
}

export type GameSettings = {
  levelName: string | null
  gameMode: string | null
  difficulty: string | null
  maxPlayers: number | null
  allowCheats: boolean | null
  viewDistance: number | null
  serverName: string | null
  forceGameMode: boolean | null
  tickDistance: number | null
  playerIdleTimeout: number | null
  defaultPlayerPermissionLevel: string | null
  texturepackRequired: boolean | null
  /** Only the users of the panel with a gamertag can join */
  allowList: boolean | null
}

export type Backup = {
  name: string
  /** The folder of the world, when it is in the server, or the start of the name of the backup */
  world: string
  /** In bytes */
  size: number
  createdAt: string
}

export type PlayerSummary = {
  name: string
  online: boolean
  /** Seconds played, the session on the way included */
  playtime: number
  lastSeenAt: string | null
}

/** How many have played and are playing. Who they are (list) is only given to the users of the panel */
export type Players = {
  total: number
  online: number
  list?: PlayerSummary[]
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

/** The versions of the server and its last upgrade: with its log, and the upgrade button, in the dashboard */
export type ServerUpgradeState = {
  installedVersion: string | null
  latestVersion: string | null
  updateAvailable: boolean
  /** Whether this server can be upgraded from the panel: the demo one cannot */
  upgradable: boolean
  lastUpgrade: UpgradeSummary | null
}

/** What the home page tells about the server, besides its status (see ServerOverviewService) */
export type ServerOverview = ServerUpgradeState & {
  worlds: World[]
  settings: GameSettings
  players: Players
}

/** The hours played in each of the last months (Y-m), by player, or all together without names (name null) */
export type PlayerActivity = {
  months: string[]
  players: { name: string | null; hours: number[] }[]
}

/** The hours played in each of the last days (Y-m-d), by player */
export type DailyActivity = {
  days: string[]
  players: { name: string | null; hours: number[] }[]
}

export type ServerOperationType =
  | 'switch_world'
  | 'restore_backup'
  | 'backup'
  | 'update_settings'
  | 'create_world'
  | 'import_world'
  | 'trash_world'
  | 'restore_world'
  | 'install_addon'
  | 'update_world_addons'
  | 'trash_addon'
  | 'restore_addon'

/** The last switch of world or restore of a backup, with its log: in the dashboard, for the admins */
export type ServerOperation = {
  id: string
  type: ServerOperationType
  /** The folder of the world, the name of the backup (restore), or the one of the world in the trash or the upload */
  target: string
  status: UpgradeStatus
  startedAt: string | null
  finishedAt: string | null
  log: { at: string; message: string }[]
}
