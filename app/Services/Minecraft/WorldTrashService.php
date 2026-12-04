<?php

namespace App\Services\Minecraft;

/**
 * The trash of the worlds (minecraft.trash_path), outside the worlds of the server: each world is kept in a folder
 * named after when it was trashed and its folder in the worlds ("2026-12-03_101500 Creative island").
 */
class WorldTrashService extends TrashService
{
    protected function root(): string
    {
        return config()->string('minecraft.trash_path');
    }
}
