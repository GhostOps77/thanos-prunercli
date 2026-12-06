<?php

namespace PrunerCLI;


class Debug {
  protected static bool $enabled = false;

  public static function enable(): void {
    self::$enabled = true;
    putenv('THANOS_DEBUG=1');
  }

  public static function isEnabled(): bool {
    return self::$enabled || getenv('THANOS_DEBUG') === '1';
  }

  public static function log(string $scope, string $message): void {
    if (!self::isEnabled())
      return;

    echo '[debug] ' . $scope . ': ' . $message . PHP_EOL;
  }
}
