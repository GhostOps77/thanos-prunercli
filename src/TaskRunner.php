<?php

namespace PrunerCLI;

use Aternos\Taskmaster\Taskmaster;


class TaskRunner {
  public static function run(Taskmaster $taskmaster): void {
    foreach ($taskmaster->waitAndHandleTasks() as $task) {
      if ($error = $task->getError()) {
        $taskmaster->stop();
        Debug::log(
          'TaskRunner', 'task "' . get_class($task) . '" failed: ' . $error->getMessage()
        );
        // Rethrow the task error unchanged; the caller prints it once with its scope tag.
        throw $error;
      }
    }
    $taskmaster->stop();
  }
}
