<?php

namespace PrunerCLI;


class SavesPrunerTaskFactory extends WorldsPrunerTaskFactory {
  protected array $last_played_json;

  public function __construct(
    protected string $inst_mc_dir,
    protected int $min_inhabitated_time = 0
  ) {
    Debug::log('SavesPrunerTaskFactory', 'reading config for "' . $this->inst_mc_dir . '"');
    $this->last_played_json = WorldStore::readConfig($this->inst_mc_dir);
    Debug::log(
      'SavesPrunerTaskFactory',
      'remembered last-played values: ' . count($this->last_played_json)
    );

    $this->output_dir = null;
    $this->worlds_dir_list = $this->getSavesDirList();
    $this->taskGenerator = $this->generateTasks();
  }

  /**
   * @return string[]
   */
  protected function getSavesDirList(): array {
    $res = [];

    foreach (WorldStore::getWorldDirs($this->inst_mc_dir) as $world_dir_abs) {
      $world_dir = basename($world_dir_abs);
      $world_last_played_timestamp = WorldStore::readLastPlayed($world_dir_abs, $world_dir);
      $world_last_played_old = $this->last_played_json[$world_dir] ?? -1;

      if (
        $world_last_played_old === -1
        or $world_last_played_old < $world_last_played_timestamp
      ) {
        Debug::log(
          'SavesPrunerTaskFactory', 'world "' . $world_dir . '" changed ('
          . $world_last_played_old . ' -> ' . $world_last_played_timestamp . ') -> prune'
        );
        $res[] = $world_dir_abs;
      }

      else {
        Debug::log(
          'SavesPrunerTaskFactory', 'world "' . $world_dir . '" unchanged ('
          . $world_last_played_timestamp . ') -> skip'
        );
        echo 'Skipping "' . $world_dir . '" world (haven\'t played recently).' . PHP_EOL;
      }
    }

    return $res;
  }
}
