<?php
namespace MintHCM\MintCLI\Commands;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

class RunTestsCommand extends Command
{
    protected static $defaultName = 'tests:run';
    protected static $defaultDescription = 'Run PHPUnit test suites for MintHCM (api and legacy)';

    private const SUITE_API = 'api';
    private const SUITE_LEGACY = 'legacy';
    private const SUITE_ALL = 'all';

    private const STATUS_OK = 'ok';
    private const STATUS_FAIL = 'fail';
    private const STATUS_SKIPPED = 'skipped';

    protected function configure()
    {
        $this
            ->setHelp('Runs the PHPUnit suites defined in api/phpunit.xml and legacy/phpunit.xml (same as "composer test" in api/ plus phpunit in legacy/).')
            ->addOption('suite', null, InputOption::VALUE_REQUIRED, 'Suite to run: api, legacy or all', self::SUITE_ALL)
            ->addOption('filter', null, InputOption::VALUE_REQUIRED, 'Pass --filter to PHPUnit (to every run suite)', null)
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $suite = (string) $input->getOption('suite');
        $rootDir = dirname(__DIR__, 4);
        $suiteDirs = [
            self::SUITE_API => $rootDir . '/api',
            self::SUITE_LEGACY => $rootDir . '/legacy',
        ];

        if ($suite === self::SUITE_ALL) {
            $selected = array_keys($suiteDirs);
        } elseif (isset($suiteDirs[$suite])) {
            $selected = [$suite];
        } else {
            $io->error('Invalid --suite value. Allowed: api, legacy, all.');
            return Command::FAILURE;
        }

        $statuses = [];
        $skipped = [];
        foreach ($selected as $name) {
            $dir = $suiteDirs[$name];
            $missingPhpunit = !is_file($dir . '/vendor/phpunit/phpunit/phpunit');
            $missingConfig = !is_file($dir . '/phpunit.xml');
            if ($missingPhpunit || $missingConfig) {
                $statuses[$name] = self::STATUS_SKIPPED;
                $skipped[$name] = ['phpunit' => $missingPhpunit, 'config' => $missingConfig];
                continue;
            }

            $io->title("Running PHPUnit tests for MintHCM {$name}...");

            $command = [PHP_BINARY, $dir . '/vendor/phpunit/phpunit/phpunit', '--configuration', $dir . '/phpunit.xml'];
            if ($input->getOption('filter') !== null) {
                $command[] = '--filter';
                $command[] = $input->getOption('filter');
            }

            $process = new Process($command, $dir);
            $process->setTimeout(null);
            $process->run(function ($type, $buffer) use ($output) {
                $output->write($buffer);
            });

            $statuses[$name] = $process->getExitCode() === 0 ? self::STATUS_OK : self::STATUS_FAIL;
        }

        $io->section('Summary');
        $labels = [
            self::STATUS_OK => '<info>OK</info>',
            self::STATUS_FAIL => '<error>FAIL</error>',
            self::STATUS_SKIPPED => '<comment>SKIPPED</comment>',
        ];
        foreach ($statuses as $name => $status) {
            $io->writeln(sprintf('%s: %s', $name, $labels[$status]));
        }

        foreach ($skipped as $name => $missing) {
            $io->newLine();
            if ($missing['config']) {
                $io->writeln("<comment>{$name} tests were not run: {$name}/phpunit.xml is missing (repository incomplete or outdated).</comment>");
                continue;
            }
            $io->writeln("<comment>{$name} tests were not run: PHPUnit is missing in {$name}/vendor. Install dependencies (including dev) and run again:</comment>");
            $io->newLine();
            $io->writeln("    cd {$name} && composer install && cd ..");
            $io->writeln("    php MintCLI tests:run --suite={$name}");
        }

        return array_unique(array_values($statuses)) === [self::STATUS_OK] ? Command::SUCCESS : Command::FAILURE;
    }
}
