#!/usr/bin/php
<?php

require_once 'vendor/autoload.php';

use GetOpt\{GetOpt, Operand, Option};
use PrunerCLI\{Debug, Utils, WorldStore};

$getopt = new GetOpt([
  Option::create('h', 'help', GetOpt::NO_ARGUMENT)
    ->setDescription('Shows this help message'),
  Option::create('d', 'debug', GetOpt::NO_ARGUMENT)
    ->setDescription('Prints what the script is doing, step by step'),
]);

$getopt->addOperand(
  Operand::create("inst-mc-dir", Operand::REQUIRED)
    ->setDescription("minecraft folder of the MC Instance")
);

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

  $inst_mc_dir = Utils::win_to_wsl_linux_path($getopt->getOperand('inst-mc-dir'));
  Debug::log('save_last_played', 'instance: "' . $inst_mc_dir . '"');

  WorldStore::saveAllLastPlayed($inst_mc_dir);

  Debug::log('save_last_played', 'last-played config written');
} catch (Exception $e) {
  if (count($argv) === 1 or $getopt->getOption('help')) {
    echo $getopt->getHelpText();
    exit(0);
  }

  if ($e instanceof \GetOpt\ArgumentException) {
    echo $e->getMessage() . PHP_EOL . PHP_EOL . $getopt->getHelpText();
    exit(1);
  }

  echo '[save_last_played] Error: ' . $e->getMessage() . PHP_EOL;
  exit(1);
}
