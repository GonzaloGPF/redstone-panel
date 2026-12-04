<?php

namespace App\Enums;

/**
 * How serious a line of a log is: the levels of Bedrock (INFO, WARN, ERROR) and of the panel (from DEBUG to
 * EMERGENCY) are told as these four.
 */
enum LogLevels: string
{
    case DEBUG = 'debug';
    case INFO = 'info';
    case WARNING = 'warning';
    case ERROR = 'error';

    /**
     * The level of a level of Bedrock or of the panel: a notice is information, and the critical ones are errors.
     */
    public static function fromLogged(string $level): self
    {
        return match (strtolower($level)) {
            'debug' => self::DEBUG,
            'warn', 'warning' => self::WARNING,
            'error', 'critical', 'alert', 'emergency' => self::ERROR,
            default => self::INFO,
        };
    }

    /**
     * Whether it is as serious as $level, or more.
     */
    public function atLeast(self $level): bool
    {
        $order = array_column(self::cases(), 'value');

        return array_search($this->value, $order, true) >= array_search($level->value, $order, true);
    }
}
