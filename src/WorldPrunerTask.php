<?php

namespace PrunerCLI;

use Aternos\Taskmaster\Task\Task;
use Exception;


class WorldPrunerTask extends Task {
  public function __construct(
    protected string $input_dir,
    protected ?string $output_dir,
    protected int $min_inhabitated_time = 6000,
  ) {}

  public function run(): void {
    WorldPruner::prune($this->input_dir, $this->output_dir, $this->min_inhabitated_time);
  }

  /**
   * Keep the error for {@link Task::getError()} without printing it.
   * Taskmaster's default implementation writes the message to stderr, which
   * would duplicate the error that the CLI prints once it catches it.
   */
  public function handleError(Exception $error): void {
    $this->error = $error;
  }
}
