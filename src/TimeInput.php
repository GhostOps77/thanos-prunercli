<?php

namespace PrunerCLI;

use RuntimeException;


class TimeInput {
  public const GAME_TICKS_PER_SECOND = 20; # 1sec = 20gt
  public const GAME_TICKS_PER_MINUTE = self::GAME_TICKS_PER_SECOND * 60;
  public const GAME_TICKS_PER_HOUR = self::GAME_TICKS_PER_MINUTE * 60;
  public const GAME_TICKS_PER_DAY = self::GAME_TICKS_PER_HOUR * 24;

  public const DEFAULT_MIN_INHABITATED_TIME = 10 * self::GAME_TICKS_PER_MINUTE; // 10 mins

  protected const TIME_PARSER_RE = '/^(?!$)(?:(?:(?\'days\'\d+)d)?(?:(?\'hr\'\d+)hr?)?(?:(?\'min\'\d+)m(?!s))?(?:(?\'sec\'\d+)(?:s(?:ec)?)?)?|(?\'gt\'\d+)g?t)$/i';

  public static function parse(string $timeString): int {
    $normalized_time = preg_replace('/\s+/', '', ltrim($timeString, "0"));

    if (
      !preg_match_all(
        self::TIME_PARSER_RE, $normalized_time, $matches, PREG_SET_ORDER, 0
      )
      or empty($matches)
    )
      throw new RuntimeException(
        '[TimeInput::parse] Invalid inhabited time "' . $timeString . '". '
        . 'Use <days>d<hr>h<min>m<sec>s or <ticks>gt, e.g. "5m", "1h30m" or "72000gt".'
      );

    $min_inhabitated_time = (
      intval($matches[0]['days'] ?? 0) * self::GAME_TICKS_PER_DAY
      + intval($matches[0]['hr'] ?? 0) * self::GAME_TICKS_PER_HOUR
      + intval($matches[0]['min'] ?? 0) * self::GAME_TICKS_PER_MINUTE
      + intval($matches[0]['sec'] ?? 0) * self::GAME_TICKS_PER_SECOND
    ) or intval($matches[0]['gt'] ?? 0);

    if ($min_inhabitated_time <= 0)
      throw new RuntimeException(
        '[TimeInput::parse] Minimum inhabited time must be greater than 0, but "'
        . $timeString . '" parses to ' . $min_inhabitated_time . ' ticks.'
      );

    return $min_inhabitated_time;
  }
}
