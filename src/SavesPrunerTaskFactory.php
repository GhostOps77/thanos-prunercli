<?php

namespace PrunerCLI;

use Aternos\Nbt\IO\Reader\GZipCompressedStringReader;
use Aternos\Nbt\NbtFormat;
use Aternos\Nbt\Tag\{CompoundTag, Tag};

use PrunerCLI\WorldsPrunerTaskFactory;

use Generator;


class SavesPrunerTaskFactory extends WorldsPrunerTaskFactory {
  protected Generator $taskGenerator;
  protected array $last_played_json;

  public function __construct(
    protected string $inst_mc_dir,
    protected int $min_inhabitated_time = 0
  ) {
    $thanos_config_path = $this->inst_mc_dir . CONFIG_FILENAME;
    $this->last_played_json = [];

    if (!file_exists($thanos_config_path)) {
      // No config yet: every world is treated as recently played and pruned.
    } else if (is_dir($thanos_config_path)) {
      Utils::fail(
        'SavesPrunerTaskFactory',
        'Config path is a directory instead of a file: "' . $thanos_config_path . '"'
      );
    } else {
      $thanos_config_file_content = file_get_contents($thanos_config_path);

      if ($thanos_config_file_content === false)
        Utils::fail(
          'SavesPrunerTaskFactory',
          'Could not read config file: "' . $thanos_config_path . '"'
        );

      $decoded_config = json_decode($thanos_config_file_content, true);

      if (
        !is_array($decoded_config)
        or !isset($decoded_config['last_played_timestamps'])
        or !is_array($decoded_config['last_played_timestamps'])
      )
        Utils::fail(
          'SavesPrunerTaskFactory',
          'Config file is corrupt or is missing "last_played_timestamps": "'
          . $thanos_config_path . '". Delete the file to reset it.'
        );

      $this->last_played_json = $decoded_config['last_played_timestamps'];
    }

    $this->output_dir = null;
    $this->worlds_dir_list = $this->getSavesDirList();
    $this->taskGenerator = $this->generateTasks();
  }

  /**
   * @return string[]
   */
  protected function getSavesDirList(): array {
    $saves_dir = $this->inst_mc_dir . 'saves' . DIRECTORY_SEPARATOR;

    if (!file_exists($saves_dir) or !is_dir($saves_dir))
      Utils::fail(
        'SavesPrunerTaskFactory::getSavesDirList',
        'Saves directory does not exist for instance: "' . $saves_dir . '"'
      );

    $worlds_dir_list = scandir($saves_dir);
    $res = array();

    foreach ($worlds_dir_list as $world_dir) {
      if ($world_dir === '.' or $world_dir === '..')
        continue;

      // Leftover temporary/backup folders are not worlds.
      if (str_starts_with($world_dir, '.thanos-'))
        continue;

      $world_dir_abs = $saves_dir . $world_dir . DIRECTORY_SEPARATOR;

      if (!is_dir($world_dir_abs) or !file_exists($world_dir_abs))
        continue;

      $level_dat_path = $world_dir_abs . 'level.dat';

      if (!is_file($level_dat_path))
        Utils::fail(
          'SavesPrunerTaskFactory::getSavesDirList',
          'World "' . $world_dir . '" has no level.dat file: "' . $level_dat_path . '"'
        );

      $world_nbt_data = Tag::load(
        new GZipCompressedStringReader(
          file_get_contents($level_dat_path), NbtFormat::JAVA_EDITION
        )
      );

      if (!$world_nbt_data instanceof CompoundTag)
        Utils::fail(
          'SavesPrunerTaskFactory::getSavesDirList',
          'level.dat of world "' . $world_dir . '" is not a compound NBT tag.'
        );

      $data_tag = $world_nbt_data->getCompound('Data');

      if ($data_tag === null)
        Utils::fail(
          'SavesPrunerTaskFactory::getSavesDirList',
          'level.dat of world "' . $world_dir . '" is missing the "Data" tag.'
        );

      $last_played_tag = $data_tag->getLong('LastPlayed');

      if ($last_played_tag === null)
        Utils::fail(
          'SavesPrunerTaskFactory::getSavesDirList',
          'level.dat of world "' . $world_dir . '" is missing the "LastPlayed" tag.'
        );

      $world_last_played_timestamp = $last_played_tag->getValue();
      $world_last_played_old = $this->last_played_json[$world_dir] ?? -1;

      // echo $world_dir . ' ' . $world_last_played_old . ' ' . $world_last_played_timestamp . PHP_EOL;
      if ($world_last_played_old === -1 or $world_last_played_old < $world_last_played_timestamp)
        array_push($res, $world_dir_abs);

      else
        echo 'Skipping "' . $world_dir . '" world (haven\'t played recently).' . PHP_EOL;
    }

    return $res;
  }
}
