/**
 * Pixel art blocks in the style of Minecraft: 16×16 textures drawn here from a seed, not taken from the game. The
 * same block is always drawn the same, in the server (SSR) and in the browser, so the page hydrates without changes.
 */

export const BLOCK_SIZE = 16

/** A texture: BLOCK_SIZE rows of BLOCK_SIZE colors */
export type Texture = string[][]

/** The faces a block shows: the top one and the sides (all of them alike) */
export type BlockFaces = { top: Texture; side: Texture }

/** The blocks the worlds are drawn with: the map from a world to its block chooses among them */
export const WORLD_BLOCKS = [
  'grass',
  'snowy_grass',
  'sand',
  'stone',
  'cobblestone',
  'oak_log',
  'oak_planks',
  'bricks',
  'diamond_ore',
  'gold_ore',
  'redstone_ore',
  'mossy_cobblestone',
] as const

export const BLOCKS = [...WORLD_BLOCKS, 'dirt', 'bedrock'] as const

export type BlockName = (typeof BLOCKS)[number]

/** A number from a text, always the same for the same text (FNV-1a) */
export function hashOf(text: string): number {
  let hash = 0x811c9dc5

  for (let index = 0; index < text.length; index++) {
    hash ^= text.charCodeAt(index)
    hash = Math.imul(hash, 0x01000193)
  }

  return hash >>> 0
}

/** Random numbers in [0, 1) that are always the same for the same seed (mulberry32) */
function randomFrom(seed: number): () => number {
  let state = seed

  return () => {
    state = (state + 0x6d2b79f5) | 0
    let value = Math.imul(state ^ (state >>> 15), 1 | state)
    value = (value + Math.imul(value ^ (value >>> 7), 61 | value)) ^ value

    return ((value ^ (value >>> 14)) >>> 0) / 4294967296
  }
}

type Random = () => number

function pick<T>(random: Random, items: readonly T[]): T {
  return items[Math.floor(random() * items.length)]
}

function filled(paint: (x: number, y: number) => string): Texture {
  return Array.from({ length: BLOCK_SIZE }, (_, y) =>
    Array.from({ length: BLOCK_SIZE }, (_, x) => paint(x, y))
  )
}

/** Each pixel takes one of the colors, the first ones more often than the last ones */
function noise(random: Random, colors: readonly string[]): Texture {
  return filled(() => colors[Math.floor(random() ** 1.6 * colors.length)])
}

const DIRT = ['#866043', '#79553a', '#96694a', '#6c4b33', '#b08359']
const STONE = ['#7d7d7d', '#858585', '#737373', '#8f8f8f', '#686868']
const GRASS = ['#6aa84f', '#5e9a44', '#78b85a', '#548c3c', '#86c466']
const SNOW = ['#f4f8fb', '#e8eef3', '#ffffff', '#dce5ec']
const SAND = ['#dcd0a0', '#d4c690', '#e4dab0', '#c9b97f']
const MOSS = ['#5f7f3b', '#4f6e2f', '#6e9046']

function dirt(random: Random): Texture {
  const texture = noise(random, DIRT)

  // A few pebbles
  for (let count = 0; count < 3; count++) {
    texture[Math.floor(random() * BLOCK_SIZE)][
      Math.floor(random() * BLOCK_SIZE)
    ] = pick(random, ['#7a7a7a', '#8c8c8c'])
  }

  return texture
}

/** Dirt with a layer on top (grass, snow) that drips down unevenly */
function layered(random: Random, top: readonly string[]): Texture {
  const texture = dirt(random)

  for (let x = 0; x < BLOCK_SIZE; x++) {
    const depth = 2 + Math.floor(random() * 3) + (random() < 0.15 ? 2 : 0)

    for (let y = 0; y < depth; y++) {
      texture[y][x] = top[Math.floor(random() ** 1.4 * top.length)]
    }
  }

  return texture
}

/** Stone with clusters of a mineral */
function ore(random: Random, mineral: readonly string[]): Texture {
  const texture = noise(random, STONE)

  // Clusters of up to 3×3, the middle pixel always there and the corners less often
  for (let count = 0; count < 5; count++) {
    const x = 1 + Math.floor(random() * (BLOCK_SIZE - 3))
    const y = 1 + Math.floor(random() * (BLOCK_SIZE - 3))

    for (let dy = -1; dy <= 1; dy++) {
      for (let dx = -1; dx <= 1; dx++) {
        const corner = dx !== 0 && dy !== 0
        const chance = dx === 0 && dy === 0 ? 1 : corner ? 0.25 : 0.7

        if (random() < chance) {
          texture[y + dy][x + dx] = pick(random, mineral)
        }
      }
    }
  }

  return texture
}

/** Rounded stones with dark joints: each pixel belongs to the closest of some points (a Voronoi diagram) */
function cobblestone(random: Random, moss: boolean): Texture {
  const points = Array.from({ length: 11 }, () => ({
    x: random() * BLOCK_SIZE,
    y: random() * BLOCK_SIZE,
    color: pick(random, ['#8a8a8a', '#7a7a7a', '#9a9a9a', '#727272']),
  }))
  const closest = (x: number, y: number) => {
    let best = 0
    let bestDistance = Infinity

    points.forEach((point, index) => {
      // The texture tiles: the distance wraps around the edges
      const dx = Math.min(
        Math.abs(point.x - x),
        BLOCK_SIZE - Math.abs(point.x - x)
      )
      const dy = Math.min(
        Math.abs(point.y - y),
        BLOCK_SIZE - Math.abs(point.y - y)
      )
      const distance = dx * dx + dy * dy

      if (distance < bestDistance) {
        bestDistance = distance
        best = index
      }
    })

    return best
  }

  return filled((x, y) => {
    const cell = closest(x + 0.5, y + 0.5)
    const joint =
      closest(x + 1.5, y + 0.5) !== cell || closest(x + 0.5, y + 1.5) !== cell

    if (joint) return pick(random, ['#4f4f4f', '#5a5a5a'])
    if (moss && random() < 0.3) return pick(random, MOSS)

    return random() < 0.2 ? '#a5a5a5' : points[cell].color
  })
}

function planks(random: Random): Texture {
  const tones = ['#a2824e', '#9a7a48', '#ad8b55']
  const seams = Array.from({ length: 4 }, () =>
    Math.floor(random() * BLOCK_SIZE)
  )

  return filled((x, y) => {
    const plank = Math.floor(y / 4)

    if (y % 4 === 3) return '#6e5330'
    if (x === seams[plank]) return '#7c5e36'

    return random() < 0.25
      ? pick(random, ['#b69462', '#8f7041'])
      : tones[plank % tones.length]
  })
}

function logSide(random: Random): Texture {
  const stripes = Array.from({ length: BLOCK_SIZE }, () =>
    pick(random, ['#6b5231', '#5a442a', '#76603c', '#4d3a23'])
  )

  return filled((x) => (random() < 0.12 ? '#3f2f1c' : stripes[x]))
}

function logTop(random: Random): Texture {
  return filled((x, y) => {
    const ring = Math.max(Math.abs(x - 7.5), Math.abs(y - 7.5))

    if (ring > 6.5) return pick(random, ['#6b5231', '#5a442a'])

    return Math.floor(ring) % 2 === 0
      ? pick(random, ['#b79157', '#ad8850'])
      : pick(random, ['#9c7a46', '#93713f'])
  })
}

function bricks(random: Random): Texture {
  return filled((x, y) => {
    const row = Math.floor(y / 4)
    const offset = row % 2 === 0 ? 0 : 4

    if (y % 4 === 3 || (x + offset) % 8 === 7) return '#bab2a6'

    return random() < 0.3
      ? pick(random, ['#a65d48', '#8a4535'])
      : pick(random, ['#97503f', '#9d5642'])
  })
}

/** The textures of each block: the random numbers come from its name, so they are always the same */
const PAINTERS: Record<BlockName, (random: Random) => BlockFaces> = {
  grass: (random) => ({
    top: noise(random, GRASS),
    side: layered(random, GRASS),
  }),
  snowy_grass: (random) => ({
    top: noise(random, SNOW),
    side: layered(random, SNOW),
  }),
  dirt: (random) => ({ top: dirt(random), side: dirt(random) }),
  sand: (random) => ({ top: noise(random, SAND), side: noise(random, SAND) }),
  stone: (random) => ({
    top: noise(random, STONE),
    side: noise(random, STONE),
  }),
  cobblestone: (random) => {
    const texture = cobblestone(random, false)

    return { top: texture, side: texture }
  },
  mossy_cobblestone: (random) => {
    const texture = cobblestone(random, true)

    return { top: texture, side: texture }
  },
  oak_log: (random) => ({ top: logTop(random), side: logSide(random) }),
  oak_planks: (random) => {
    const texture = planks(random)

    return { top: texture, side: texture }
  },
  bricks: (random) => {
    const texture = bricks(random)

    return { top: texture, side: texture }
  },
  diamond_ore: (random) => {
    const texture = ore(random, ['#5decf5', '#2bc8d4', '#a1fbe8'])

    return { top: texture, side: texture }
  },
  gold_ore: (random) => {
    const texture = ore(random, ['#fcee4b', '#e2b521', '#fff7a8'])

    return { top: texture, side: texture }
  },
  redstone_ore: (random) => {
    const texture = ore(random, ['#ff2020', '#b00000', '#ff6a6a'])

    return { top: texture, side: texture }
  },
  bedrock: (random) => {
    const texture = noise(random, [
      '#565656',
      '#3b3b3b',
      '#2a2a2a',
      '#7a7a7a',
      '#191919',
    ])

    return { top: texture, side: texture }
  },
}

const drawn = new Map<BlockName, BlockFaces>()

/** The faces of a block, drawn once */
export function facesOf(block: BlockName): BlockFaces {
  let faces = drawn.get(block)

  if (!faces) {
    faces = PAINTERS[block](randomFrom(hashOf(block)))
    drawn.set(block, faces)
  }

  return faces
}

/** The block of a world: always the same for the same name, chosen among WORLD_BLOCKS */
export function blockOfWorld(name: string): BlockName {
  return WORLD_BLOCKS[hashOf(name.trim().toLowerCase()) % WORLD_BLOCKS.length]
}

/** A pixel run: the pixels of a row of the same color, painted as one rectangle */
export type PixelRun = { x: number; y: number; width: number; color: string }

/** The pixels of a texture, joined in runs, so the SVG has fewer elements */
export function runsOf(texture: Texture): PixelRun[] {
  const runs: PixelRun[] = []

  texture.forEach((row, y) => {
    let start = 0

    for (let x = 1; x <= row.length; x++) {
      if (x === row.length || row[x] !== row[start]) {
        runs.push({ x: start, y, width: x - start, color: row[start] })
        start = x
      }
    }
  })

  return runs
}

const uris = new Map<string, string>()

/** A face of a block as an image for CSS (a data URI of an SVG), to tile it as a background */
export function textureUri(
  block: BlockName,
  face: keyof BlockFaces = 'side'
): string {
  const key = `${block}:${face}`
  let uri = uris.get(key)

  if (!uri) {
    const rects = runsOf(facesOf(block)[face])
      .map(
        (run) =>
          `<rect x="${run.x}" y="${run.y}" width="${run.width}" height="1" fill="${run.color}"/>`
      )
      .join('')
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${BLOCK_SIZE} ${BLOCK_SIZE}" shape-rendering="crispEdges">${rects}</svg>`

    uri = `url('data:image/svg+xml;utf8,${encodeURIComponent(svg)}')`
    uris.set(key, uri)
  }

  return uri
}
