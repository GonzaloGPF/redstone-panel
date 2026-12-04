<?php

namespace App\Services\Minecraft;

/**
 * The trash of the addons (minecraft.addons_trash_path), outside their library: each pack is kept in a folder named
 * after when it was trashed and its UUID ("2026-12-03_101500 0f1e2d3c-...").
 */
class AddonTrashService extends TrashService
{
    protected function root(): string
    {
        return config()->string('minecraft.addons_trash_path');
    }
}
