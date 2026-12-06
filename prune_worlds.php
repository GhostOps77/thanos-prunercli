#!/usr/bin/php
<?php

require_once 'vendor/autoload.php';

use Aternos\Taskmaster\Taskmaster;
use GetOpt\{GetOpt, Operand, Option};
use PrunerCLI\{Debug, TaskRunner, TimeInput, Utils, WorldsPrunerTaskFactory};


function prune_all_worlds(
  array $worlds_dir_list, ?string $output_dir = null, int $min_inhabitated_time = 0
) {
  $taskmaster = new Taskmaster();
  $taskmaster->autoDetectWorkers(6);

  $taskmaster->addTaskFactory(
    new WorldsPrunerTaskFactory($worlds_dir_list, $output_dir, $min_inhabitated_time)
  );

  TaskRunner::run($taskmaster);
}


$getopt = new GetOpt([
  Option::create('h', 'help', GetOpt::NO_ARGUMENT)
    ->setDescription('Shows this help message'),
  Option::create('d', 'debug', GetOpt::NO_ARGUMENT)
    ->setDescription('Prints what the script is doing, step by step'),
  Option::create('o', 'output-dir', GetOpt::OPTIONAL_ARGUMENT)
    ->setDescription('Output directory path for the pruned world'),
  Option::create('t', 'min-inhabitated-time', GetOpt::OPTIONAL_ARGUMENT)
    ->setDefaultValue(TimeInput::DEFAULT_MIN_INHABITATED_TIME)
    ->setDescription(
      'Minimum time a chunk must remain inhabited to avoid being deleted. '
      . '(Usage: #d#h#m#s#ms or #gt).'
    ),
]);


$getopt->addOperands([
  Operand::create('worlds', Operand::MULTIPLE+Operand::REQUIRED)
    ->setDescription('Input directory path of the world'),
]);


$getopt->getHelp()->setTexts([
  'usage-options' => 'options',
  'usage-operands' => 'arguments',
  'operands-title' => "Arguments:\n",
  'options-title' => "Options:\n",
  'options-listing' => ', ',
  'commands-title' => "Commands:\n"
]);


try {
  $getopt->process();

  if ($getopt->getOption('help')) {
    echo $getopt->getHelpText();
    exit(0);
  }

  if ($getopt->getOption('debug'))
    Debug::enable();

  $output_dir = $getopt->getOption('output-dir');

  $worlds_dir_list = array_map(
    fn(string $world_dir) => Utils::win_to_wsl_linux_path($world_dir),
    $getopt->getOperand('worlds')
  );

  $output_dir = $output_dir === null ? null : Utils::win_to_wsl_linux_path($output_dir);

  $time_input = $getopt->getOption('min-inhabitated-time');
  $min_inhabitated_time = TimeInput::parse($time_input);

  Debug::log('prune_worlds', 'worlds: ' . count($worlds_dir_list));
  foreach ($worlds_dir_list as $world_dir)
    Debug::log('prune_worlds', '  "' . $world_dir . '"');
  Debug::log(
    'prune_worlds', 'output directory: '
    . ($output_dir ?? '(temporary sibling of each world)')
  );
  Debug::log(
    'prune_worlds', 'minimum inhabited time: ' . $min_inhabitated_time
    . ' ticks (input: "' . $time_input . '")'
  );

  prune_all_worlds($worlds_dir_list, $output_dir, $min_inhabitated_time);
} catch (Exception $e) {
  if (count($argv) === 1 or $getopt->getOption('help')) {
    echo $getopt->getHelpText();
    exit(0);
  }

  if ($e instanceof \GetOpt\ArgumentException) {
    echo $e->getMessage() . PHP_EOL . PHP_EOL . $getopt->getHelpText();
    exit(1);
  }

  echo '[prune_worlds] Error: ' . $e->getMessage() . PHP_EOL;
  exit(1);
}
