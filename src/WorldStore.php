<?php

namespace PrunerCLI;

use Aternos\Nbt\IO\Reader\GZipCompressedStringReader;
use Aternos\Nbt\NbtFormat;
use Aternos\Nbt\Tag\{CompoundTag, Tag};
use RuntimeException;
use Throwable;


class WorldStore {
  public const CONFIG_FILENAME = '.thanos_config.json';
  protected const TEMP_PREFIX = '.thanos-';

  public static function getSavesDir(string $inst_mc_dir): string {
    if (
      !is_dir($inst_mc_dir)
      or basename(rtrim($inst_mc_dir, DIRECTORY_SEPARATOR)) !== 'minecraft'
    )
      throw new RuntimeException(
        '[WorldStore::getSavesDir] Instance path must be the "minecraft" directory of a '
        . 'Minecraft instance, got: "' . $inst_mc_dir . '"'
      );

    $saves_dir = rtrim($inst_mc_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
      . 'saves' . DIRECTORY_SEPARATOR;

    if (!is_dir($saves_dir))
      throw new RuntimeException(
        '[WorldStore::getSavesDir] Saves directory does not exist: "' . $saves_dir . '"'
      );

    return $saves_dir;
  }

  /**
   * @return string[] absolute world directories (with trailing separator)
   */
  public static function getWorldDirs(string $inst_mc_dir): array {
    $saves_dir = self::getSavesDir($inst_mc_dir);
    $res = [];

    foreach (scandir($saves_dir) as $world_dir) {
      if ($world_dir === '.' or $world_dir === '..')
        continue;

      // Leftover temporary/backup folders are not worlds.
      if (str_starts_with($world_dir, self::TEMP_PREFIX))
        continue;

      $world_dir_abs = $saves_dir . $world_dir . DIRECTORY_SEPARATOR;

      if (!is_dir($world_dir_abs))
        continue;

      $res[] = $world_dir_abs;
    }

    return $res;
  }

  public static function readLastPlayed(string $world_dir, ?string $world_name = null): int {
    $world_name ??= basename(rtrim($world_dir, DIRECTORY_SEPARATOR));
    $level_dat_path = rtrim($world_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
      . 'level.dat';

    if (!is_file($level_dat_path))
      throw new RuntimeException(
        '[WorldStore::readLastPlayed] World "' . $world_name
        . '" has no level.dat file: "' . $level_dat_path . '"'
      );

    $level_dat_content = file_get_contents($level_dat_path);

    if ($level_dat_content === false)
      throw new RuntimeException(
        '[WorldStore::readLastPlayed] Could not read level.dat of world "'
        . $world_name . '": "' . $level_dat_path . '"'
      );

    try {
      $nbt_data = Tag::load(new GZipCompressedStringReader(
        $level_dat_content, NbtFormat::JAVA_EDITION
      ));
    } catch (Throwable $e) {
      throw new RuntimeException(
        '[WorldStore::readLastPlayed] Could not parse level.dat of world "'
        . $world_name . '": ' . $e->getMessage(), previous: $e
      );
    }

    if (!$nbt_data instanceof CompoundTag)
      throw new RuntimeException(
        '[WorldStore::readLastPlayed] level.dat of world "' . $world_name
        . '" is not a compound NBT tag.'
      );

    $data_tag = $nbt_data->getCompound('Data');

    if ($data_tag === null)
      throw new RuntimeException(
        '[WorldStore::readLastPlayed] level.dat of world "' . $world_name
        . '" is missing the "Data" tag.'
      );

    $last_played_tag = $data_tag->getLong('LastPlayed');

    if ($last_played_tag === null)
      throw new RuntimeException(
        '[WorldStore::readLastPlayed] level.dat of world "' . $world_name
        . '" is missing the "LastPlayed" tag.'
      );

    return $last_played_tag->getValue();
  }

  /**
   * @return array<string, int>
   */
  public static function readConfig(string $inst_mc_dir): array {
    $config_path = rtrim($inst_mc_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
      . self::CONFIG_FILENAME;

    if (!file_exists($config_path))
      return [];

    if (is_dir($config_path))
      throw new RuntimeException(
        '[WorldStore::readConfig] Config path is a directory instead of a file: "'
        . $config_path . '"'
      );

    $config_content = file_get_contents($config_path);

    if ($config_content === false)
      throw new RuntimeException(
        '[WorldStore::readConfig] Could not read config file: "' . $config_path . '"'
      );

    $decoded_config = json_decode($config_content, true);

    if (
      !is_array($decoded_config)
      or !isset($decoded_config['last_played_timestamps'])
      or !is_array($decoded_config['last_played_timestamps'])
    )
      throw new RuntimeException(
        '[WorldStore::readConfig] Config file is corrupt or is missing '
        . '"last_played_timestamps": "' . $config_path . '". Delete the file to reset it.'
      );

    return $decoded_config['last_played_timestamps'];
  }

  public static function writeConfig(string $inst_mc_dir, array $last_played_timestamps): void {
    $config_path = rtrim($inst_mc_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
      . self::CONFIG_FILENAME;

    $result = file_put_contents($config_path, json_encode([
      'last_played_timestamps' => $last_played_timestamps
    ]));

    if ($result === false)
      throw new RuntimeException(
        '[WorldStore::writeConfig] Could not write config file: "' . $config_path . '"'
      );
  }

  public static function saveAllLastPlayed(string $inst_mc_dir): void {
    $worlds_dir_list = self::getWorldDirs($inst_mc_dir);

    if (empty($worlds_dir_list))
      throw new RuntimeException(
        '[WorldStore::saveAllLastPlayed] No worlds found in saves directory: "'
        . self::getSavesDir($inst_mc_dir) . '"'
      );

    $last_played_timestamps = [];

    foreach ($worlds_dir_list as $world_dir_abs)
      $last_played_timestamps[basename($world_dir_abs)]
        = self::readLastPlayed($world_dir_abs);

    self::writeConfig($inst_mc_dir, $last_played_timestamps);
  }
}
