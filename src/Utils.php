<?php

namespace PrunerCLI;

use RuntimeException;


class Utils {
  /**
   * Prints a tagged error message and stops the script.
   * The "$scope" tag identifies the exact place the error came from.
   */
  public static function fail(string $scope, string $message): never {
    throw new RuntimeException('[' . $scope . '] ' . $message);
  }

  public static function win_to_wsl_linux_path(string $path): string {
    $res = str_replace('\\', '/', $path);
    if (strpos($res, ':/') === 1)# and IntlChar::isalpha($res[0]))
      $res = '/mnt/' . strtolower($res[0]) . substr($res, 2);

    if (!is_dir($res) or !file_exists($res))
      self::fail(
        'Utils::win_to_wsl_linux_path',
        'Path does not exist or is not a directory: "' . $path . '"'
      );

    $res = realpath($res);

    if ($res == false)
      self::fail(
        'Utils::win_to_wsl_linux_path',
        'Could not resolve path to a real directory: "' . $path . '"'
      );

    return $res . DIRECTORY_SEPARATOR;
  }
}
