<?php

namespace PrunerCLI;


use Aternos\Taskmaster\Taskmaster;
// use Aternos\Thanos\{Helper, Thanos};
use Aternos\Thanos\Pattern\Factory\ForceLoadedChunkPatternFactory;
use Aternos\Thanos\Pattern\InhabitedTimePattern;
use Aternos\Thanos\Thanos;
// use Aternos\Thanos\World\AnvilWorld;
use Aternos\Thanos\World\World;
use \Aternos\IO\System\Directory\Directory;
use Aternos\Nbt\IO\Reader\GZipCompressedStringReader;
use Aternos\Nbt\NbtFormat;
use Aternos\Nbt\Tag\{CompoundTag, Tag};
use RuntimeException;
use Throwable;


const TIME_PARSER_RE = '/^(?!$)(?:(?:(?\'days\'\d+)d)?(?:(?\'hr\'\d+)hr?)?(?:(?\'min\'\d+)m(?!s))?(?:(?\'sec\'\d+)(?:s(?:ec)?)?)?|(?\'gt\'\d+)g?t)$/i';

const GAME_TICKS_PER_SECOND = 20; # 1sec = 20gt
const GAME_TICKS_PER_MINUTE = GAME_TICKS_PER_SECOND * 60;
const GAME_TICKS_PER_HOUR = GAME_TICKS_PER_MINUTE * 60;
const GAME_TICKS_PER_DAY = GAME_TICKS_PER_HOUR * 24;
const CONFIG_FILENAME = '.thanos_config.json';


class Utils {
  public const GAME_TICKS_PER_SECOND = GAME_TICKS_PER_SECOND;
  public const GAME_TICKS_PER_MINUTE = GAME_TICKS_PER_MINUTE;
  public const GAME_TICKS_PER_HOUR = GAME_TICKS_PER_HOUR;
  public const GAME_TICKS_PER_DAY = GAME_TICKS_PER_DAY;

  const DEFAULT_MIN_INHABITATED_TIME = 10 * GAME_TICKS_PER_MINUTE; // 10 mins

  /**
   * Prints a tagged error message and stops the script.
   * The "$scope" tag identifies the exact place the error came from.
   */
  public static function fail(string $scope, string $message): never {
    echo '[' . $scope . '] ' . $message . PHP_EOL;
    exit(1);
  }

  public static function run_tasks(Taskmaster $taskmaster) {
    foreach ($taskmaster->waitAndHandleTasks() as $task) {
      if ($error = $task->getError()) {
        $taskmaster->stop();
        throw new RuntimeException(
          '[Utils::run_tasks] Task "' . get_class($task) . '" failed: '
          . $error->getMessage(), previous: $error
        );
      }
    }
    $taskmaster->stop();
  }

  public static function prune_world(
    string $input_dir, ?string $output_dir = null, int $min_inhabitated_time = 0
  ) {
    $given_input_dir = $input_dir;
    $input_dir = realpath(rtrim($input_dir, DIRECTORY_SEPARATOR));

    if ($input_dir === false or !is_dir($input_dir))
      self::fail(
        'Utils::prune_world',
        'Input world path does not exist or is not a directory: "' . $given_input_dir . '"'
      );

    if (count(scandir($input_dir)) === 2)
      self::fail('Utils::prune_world', 'Input world directory is empty: "' . $input_dir . '"');

    $moveOutput = false;

    if ($output_dir === null) {
      // The output has to live on the same filesystem as the world, otherwise
      // the final rename() fails with "Invalid cross-device link" (e.g. /tmp vs /mnt/<drive>).
      $output_dir = dirname($input_dir) . DIRECTORY_SEPARATOR
        . '.thanos-tmp-' . uniqid();
      $moveOutput = true;
    } else if (!file_exists($output_dir)) {
      if (!mkdir($output_dir, recursive: true) and !is_dir($output_dir))
        self::fail(
          'Utils::prune_world', 'Could not create output directory: "' . $output_dir . '"'
        );
    } else if (!is_dir($output_dir)) {
      self::fail(
        'Utils::prune_world',
        'Output path exists but is not a directory: "' . $output_dir . '"'
      );
    } else if (count(scandir($output_dir)) !== 2) {
      self::fail(
        'Utils::prune_world',
        'Output directory must be empty, but it already contains files: "' . $output_dir . '"'
      );
    }

    $startTime = microtime(true);
    $destination = new Directory($output_dir);
    $world = World::open($input_dir);
    $thanos = new Thanos([
      new ForceLoadedChunkPatternFactory(),
      new InhabitedTimePattern($min_inhabitated_time, false),
    ]);
    // $thanos->setMinInhabitedTime($min_inhabitated_time);

    try {
      $removedChunks = $thanos->snap($world, $destination);
    } catch (Throwable $e) {
      if ($moveOutput) {
        try {
          $destination->delete();
        } catch (Throwable) {
          // Keep the original error.
        }
      }
      throw $e;
    }

    if ($moveOutput) {
      // Swap the pruned copy into place without ever deleting the only copy:
      // world -> backup, temp -> world, then delete the backup.
      $backup_path = dirname($input_dir) . DIRECTORY_SEPARATOR
        . '.thanos-old-' . uniqid();

      if (!@rename($input_dir, $backup_path))
        self::fail(
          'Utils::prune_world',
          'Could not rename the original world to a backup path: "'
          . $input_dir . '" -> "' . $backup_path
          . '". The pruned world is still at "' . $destination->getPath() . '".'
        );

      try {
        $destination->move($input_dir);
      } catch (Throwable $e) {
        $restored = @rename($backup_path, $input_dir);
        throw new RuntimeException(
          '[Utils::prune_world] Could not move the pruned world into place: "'
          . $destination->getPath() . '" -> "' . $input_dir . '" ('
          . $e->getMessage() . '). '
          . ($restored
            ? 'The original world was restored.'
            : 'Restoring the original world failed; it is at "' . $backup_path . '".'),
          previous: $e
        );
      }

      (new Directory($backup_path))->delete();
    }

    echo sprintf(
      'Removed %d chunks in %.2f seconds from "%s"', $removedChunks,
      round(microtime(true) - $startTime, 2), basename($input_dir)
    ) . PHP_EOL;
  }


  public static function parse_time_input(string $timeString): int {
    $normalized_time = preg_replace('/\s+/', '', ltrim($timeString, "0"));

    if (
      !preg_match_all(
        TIME_PARSER_RE, $normalized_time, $matches, PREG_SET_ORDER, 0
      )
      or empty($matches)
    )
      self::fail(
        'Utils::parse_time_input',
        'Invalid inhabited time "' . $timeString . '". Use <days>d<hr>h<min>m<sec>s '
        . 'or <ticks>gt, e.g. "5m", "1h30m" or "72000gt".'
      );

    $min_inhabitated_time = (
      intval($matches[0]['days'] ?? 0) * GAME_TICKS_PER_DAY
      + intval($matches[0]['hr'] ?? 0) * GAME_TICKS_PER_HOUR
      + intval($matches[0]['min'] ?? 0) * GAME_TICKS_PER_MINUTE
      + intval($matches[0]['sec'] ?? 0) * GAME_TICKS_PER_SECOND
    ) or intval($matches[0]['gt'] ?? 0);

    if ($min_inhabitated_time <= 0)
      self::fail(
        'Utils::parse_time_input',
        'Minimum inhabited time must be greater than 0, but "' . $timeString
        . '" parses to ' . $min_inhabitated_time . ' ticks.'
      );

    return $min_inhabitated_time;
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

  public static function save_all_worlds_last_played_value_to_config(string $inst_mc_dir) {
    if (
      !is_dir($inst_mc_dir)
      or basename(rtrim($inst_mc_dir, DIRECTORY_SEPARATOR)) !== 'minecraft'
    )
      self::fail(
        'Utils::save_all_worlds_last_played_value_to_config',
        'Instance path must be the "minecraft" directory of a Minecraft instance, got: "'
        . $inst_mc_dir . '"'
      );

    $inst_mc_dir = rtrim($inst_mc_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $saves_dir = $inst_mc_dir . 'saves' . DIRECTORY_SEPARATOR;

    if (!is_dir($saves_dir))
      self::fail(
        'Utils::save_all_worlds_last_played_value_to_config',
        'Saves directory does not exist: "' . $saves_dir . '"'
      );

    $worlds_dirs_list = scandir($saves_dir);

    if (count($worlds_dirs_list) === 2)
      self::fail(
        'Utils::save_all_worlds_last_played_value_to_config',
        'No worlds found in saves directory: "' . $saves_dir . '"'
      );

    $last_played_json = [];

    foreach ($worlds_dirs_list as $world_dir) {
      if ($world_dir === '.' or $world_dir === '..')
        continue;

      // Leftover temporary/backup folders are not worlds.
      if (str_starts_with($world_dir, '.thanos-'))
        continue;

      $world_dir_abs = $saves_dir . $world_dir . DIRECTORY_SEPARATOR;

      if (!is_dir($world_dir_abs))
        continue;

      $level_dat_path = $world_dir_abs . 'level.dat';

      if (!is_file($level_dat_path))
        self::fail(
          'Utils::save_all_worlds_last_played_value_to_config',
          'World "' . $world_dir . '" has no level.dat file: "' . $level_dat_path . '"'
        );

      $nbt_data = Tag::load(new GZipCompressedStringReader(
        file_get_contents($level_dat_path),
        NbtFormat::JAVA_EDITION
      ));

      if (!$nbt_data instanceof CompoundTag)
        self::fail(
          'Utils::save_all_worlds_last_played_value_to_config',
          'level.dat of world "' . $world_dir . '" is not a compound NBT tag.'
        );

      $data_tag = $nbt_data->getCompound('Data');

      if ($data_tag === null)
        self::fail(
          'Utils::save_all_worlds_last_played_value_to_config',
          'level.dat of world "' . $world_dir . '" is missing the "Data" tag.'
        );

      $last_played_tag = $data_tag->getLong('LastPlayed');

      if ($last_played_tag === null)
        self::fail(
          'Utils::save_all_worlds_last_played_value_to_config',
          'level.dat of world "' . $world_dir . '" is missing the "LastPlayed" tag.'
        );

      $last_played_json[$world_dir] = $last_played_tag->getValue();
    }

    $res = [];
    $res['last_played_timestamps'] = $last_played_json;
    $config_path = $inst_mc_dir . CONFIG_FILENAME;

    if (file_put_contents($config_path, json_encode($res)) === false)
      self::fail(
        'Utils::save_all_worlds_last_played_value_to_config',
        'Could not write config file: "' . $config_path . '"'
      );
  }
}
