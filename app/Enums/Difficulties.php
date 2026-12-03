<?php

namespace App\Enums;

/**
 * The difficulties of a Bedrock server (difficulty in server.properties)
 */
enum Difficulties: string
{
    case PEACEFUL = 'peaceful';
    case EASY = 'easy';
    case NORMAL = 'normal';
    case HARD = 'hard';
}
