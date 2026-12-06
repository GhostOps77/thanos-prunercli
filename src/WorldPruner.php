<?php

namespace PrunerCLI;

use Aternos\IO\System\Directory\Directory;
use Aternos\Thanos\Pattern\Factory\ForceLoadedChunkPatternFactory;
use Aternos\Thanos\Pattern\InhabitedTimePattern;
use Aternos\Thanos\Thanos;
use Aternos\Thanos\World\World;
use RuntimeException;
use Throwable;


class WorldPruner {
  public static function prune(
    string $input_dir, ?string $output_dir = null, int $min_inhabitated_time = 0
  ): int {
    $given_input_dir = $input_dir;
    $input_dir = realpath(rtrim($input_dir, DIRECTORY_SEPARATOR));

    if ($input_dir === false or !is_dir($input_dir))
      throw new RuntimeException(
        '[WorldPruner::prune] Input world path does not exist or is not a directory: "'
        . $given_input_dir . '"'
      );

    if (count(scandir($input_dir)) === 2)
      throw new RuntimeException(
        '[WorldPruner::prune] Input world directory is empty: "' . $input_dir . '"'
      );

    Debug::log(
      'WorldPruner', 'pruning "' . basename($input_dir) . '" (min inhabited time: '
      . $min_inhabitated_time . ' ticks)'
    );

    $move_output = false;

    if ($output_dir === null) {
      // The output has to live on the same filesystem as the world, otherwise
      // the final rename() fails with "Invalid cross-device link" (e.g. /tmp vs /mnt/<drive>).
      $output_dir = dirname($input_dir) . DIRECTORY_SEPARATOR
        . '.thanos-tmp-' . uniqid();
      $move_output = true;
      Debug::log('WorldPruner', 'temporary output: "' . $output_dir . '"');
    } else if (!file_exists($output_dir)) {
      if (!mkdir($output_dir, recursive: true) and !is_dir($output_dir))
        throw new RuntimeException(
          '[WorldPruner::prune] Could not create output directory: "' . $output_dir . '"'
        );
      Debug::log('WorldPruner', 'created output directory: "' . $output_dir . '"');
    } else if (!is_dir($output_dir)) {
      throw new RuntimeException(
        '[WorldPruner::prune] Output path exists but is not a directory: "'
        . $output_dir . '"'
      );
    } else if (count(scandir($output_dir)) !== 2) {
      throw new RuntimeException(
        '[WorldPruner::prune] Output directory must be empty, but it already contains files: "'
        . $output_dir . '"'
      );
    }

    $start_time = microtime(true);
    $destination = new Directory($output_dir);
    $world = World::open($input_dir);
    $thanos = new Thanos([
      new ForceLoadedChunkPatternFactory(),
      new InhabitedTimePattern($min_inhabitated_time, false),
    ]);

    Debug::log('WorldPruner', 'snapping into "' . $output_dir . '"');

    try {
      $removed_chunks = $thanos->snap($world, $destination);
    } catch (Throwable $e) {
      if ($move_output) {
        try {
          $destination->delete();
        } catch (Throwable) {
          // Keep the original error.
        }
      }
      throw $e;
    }

    Debug::log('WorldPruner', 'removed ' . $removed_chunks . ' chunks');

    if ($move_output) {
      // Swap the pruned copy into place without ever deleting the only copy:
      // world -> backup, temp -> world, then delete the backup.
      $backup_path = dirname($input_dir) . DIRECTORY_SEPARATOR
        . '.thanos-old-' . uniqid();

      Debug::log('WorldPruner', 'moving original world to backup: "' . $backup_path . '"');

      if (!@rename($input_dir, $backup_path))
        throw new RuntimeException(
          '[WorldPruner::prune] Could not rename the original world to a backup path: "'
          . $input_dir . '" -> "' . $backup_path . '". The pruned world is still at "'
          . $destination->getPath() . '".'
        );

      Debug::log('WorldPruner', 'moving pruned world into place: "' . $input_dir . '"');

      try {
        $destination->move($input_dir);
      } catch (Throwable $e) {
        $restored = @rename($backup_path, $input_dir);
        throw new RuntimeException(
          '[WorldPruner::prune] Could not move the pruned world into place: "'
          . $destination->getPath() . '" -> "' . $input_dir . '" ('
          . $e->getMessage() . '). '
          . ($restored
            ? 'The original world was restored.'
            : 'Restoring the original world failed; it is at "' . $backup_path . '".'),
          previous: $e
        );
      }

      Debug::log('WorldPruner', 'deleting backup: "' . $backup_path . '"');
      (new Directory($backup_path))->delete();
    }

    $duration = round(microtime(true) - $start_time, 2);
    Debug::log('WorldPruner', 'done with "' . basename($input_dir) . '" in ' . $duration . 's');

    echo sprintf(
      'Removed %d chunks in %.2f seconds from "%s"', $removed_chunks, $duration,
      basename($input_dir)
    ) . PHP_EOL;

    return $removed_chunks;
  }
}
