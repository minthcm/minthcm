<?php

namespace MintHCM\MintCLI\Commands;

use MintHCM\MintCLI\Services\HtaccessService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class SyncHtaccess extends Command
{
    protected static $defaultName = 'htaccess:sync';
    protected static $defaultDescription = 'Add missing security rules to the root .htaccess';

    protected function configure(): void
    {
        $this
            ->setHelp('Appends the MintHCM security rules that are missing from the root .htaccess. Existing lines are never changed or removed; the file is backed up before it is written.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = (new HtaccessService())->syncSecurityRules();
        return static::printResult(new SymfonyStyle($input, $output), $result) ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Prints the result of HtaccessService::syncSecurityRules(). Returns false only when writing failed.
     */
    public static function printResult(SymfonyStyle $io, array $result): bool
    {
        switch ($result['status']) {
            case HtaccessService::SYNC_ADDED:
                $io->text("<info>{$result['message']}</info>");
                $io->listing($result['added']);
                $io->text('Backup: ' . $result['backup']);
                return true;
            case HtaccessService::SYNC_UP_TO_DATE:
                $io->text("<info>{$result['message']}</info>");
                return true;
            case HtaccessService::SYNC_SKIPPED:
                $io->warning($result['message']);
                return true;
            default:
                $io->error($result['message']);
                return false;
        }
    }
}
