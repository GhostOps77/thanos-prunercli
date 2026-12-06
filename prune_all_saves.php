#!/usr/bin/php
<?php

require_once 'vendor/autoload.php';

use Aternos\Taskmaster\Taskmaster;
use GetOpt\{GetOpt, Operand, Option};

use PrunerCLI\{Debug, SavesPrunerTaskFactory, TaskRunner, TimeInput, Utils, WorldStore};


$getopt = new GetOpt([
  Option::create('h', 'help', GetOpt::NO_ARGUMENT)
    ->setDescription('Shows this help message'),
  Option::create('d', 'debug', GetOpt::NO_ARGUMENT)
    ->setDescription('Prints what the script is doing, step by step'),
  Option::create('t', 'min-inhabitated-time', GetOpt::OPTIONAL_ARGUMENT)
    ->setDefaultValue(TimeInput::DEFAULT_MIN_INHABITATED_TIME)
    ->setDescription(
      'Minimum time a chunk must remain inhabited to avoid being deleted. '
      . '(Usage: #d#h#m#s#ms or #gt).'
    )
]);


$getopt->addOperands([
  Operand::create('inst-mc-dir', Operand::REQUIRED)
    ->setDescription("minecraft folder of the MC Instance")
]);


$getopt->getHelp()->setTexts([
  'usage-options' => 'options',
  'usage-operands' => 'arguments',
  'operands-title' => "Arguments:\n",
  'options-title' => "Options:\n",
  'options-listing' => ', ',
  'commands-title' => "Commands:\n"
]);


function prune_all_saves(string $inst_mc_dir, int $min_inhabitated_time) {
  $taskmaster = new Taskmaster();
  $taskmaster->autoDetectWorkers(8);
  $taskmaster->addTaskFactory(
    new SavesPrunerTaskFactory($inst_mc_dir, $min_inhabitated_time)
  );

  TaskRunner::run($taskmaster);
  WorldStore::saveAllLastPlayed($inst_mc_dir);
}


try {
  $getopt->process();

  if ($getopt->getOption('help')) {
    echo $getopt->getHelpText();
    exit(0);
  }

  if ($getopt->getOption('debug'))
    Debug::enable();

  $inst_mc_dir = Utils::win_to_wsl_linux_path($getopt->getOperand('inst-mc-dir'));
  $time_input = $getopt->getOption('min-inhabitated-time');
  $min_inhabitated_time = TimeInput::parse($time_input);

  Debug::log('prune_all_saves', 'instance: "' . $inst_mc_dir . '"');
  Debug::log(
    'prune_all_saves', 'minimum inhabited time: ' . $min_inhabitated_time
    . ' ticks (input: "' . $time_input . '")'
  );

  prune_all_saves($inst_mc_dir, $min_inhabitated_time);
} catch (Exception $e) {
  if (count($argv) === 1 or $getopt->getOption('help')) {
    echo $getopt->getHelpText();
    exit(0);
  }

  if ($e instanceof \GetOpt\ArgumentException) {
    echo $e->getMessage() . PHP_EOL . PHP_EOL . $getopt->getHelpText();
    exit(1);
  }

  echo '[prune_all_saves] Error: ' . $e->getMessage() . PHP_EOL;
  exit(1);
}
