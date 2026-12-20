<?php

/**
 * Stackiq environment probe import command.
 *
 * @category  Command
 * @package   OCA\Stackiq\Command
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Command;

use OCA\Stackiq\Service\Environment\EnvironmentProbeImport;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ stackiq:environment:import-probes <file.json> [--dry-run]`: imports a
 * monitor list, a JSON array of {name, url, interval, paused}, as environments
 * with uptime probes (design D5). A second run of the same file changes nothing.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
 */
class EnvironmentProbeImportCommand extends Command {

	/**
	 * Set the importer.
	 *
	 * @param EnvironmentProbeImport $importer The import service.
	 */
	public function __construct(
		private readonly EnvironmentProbeImport $importer,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, argument and option.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'stackiq:environment:import-probes')
			->setDescription(description: 'Import a monitor list (JSON array of {name, url, interval, paused}) as environments with uptime probes.')
			->addArgument(name: 'file', mode: InputArgument::REQUIRED, description: 'The JSON file.')
			->addOption(name: 'dry-run', mode: InputOption::VALUE_NONE, description: 'Report what would change, save nothing.');
	}//end configure()

	/**
	 * Read the file, import it and print the counts and the refused rows.
	 *
	 * @param InputInterface  $input  The arguments.
	 * @param OutputInterface $output The console.
	 *
	 * @return int 0 when the file was read, 1 when it could not be.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$file     = (string) $input->getArgument('file');
		$monitors = null;
		if (is_readable($file) === true) {
			$monitors = json_decode((string) file_get_contents($file), true);
		}

		if (is_array($monitors) === false || array_is_list($monitors) === false) {
			$output->writeln('<error>The file is not a readable JSON array of monitors.</error>');
			return 1;
		}

		$dryRun = ($input->getOption('dry-run') === true);
		$report = $this->importOrPreview(monitors: $monitors, dryRun: $dryRun);
		$counts = sprintf('created %d, updated %d, unchanged %d', $report['created'], $report['updated'], $report['unchanged']);
		$output->writeln($counts.', refused '.count($report['refused']));
		if ($dryRun === true) {
			$output->writeln('Dry run: nothing was saved.');
		}
		foreach ($report['refused'] as $row) {
			$output->writeln('  refused '.$row['url'].': '.$row['reason']);
		}

		return 0;
	}//end execute()

	/**
	 * Import, or only preview on a dry run.
	 *
	 * @param list<mixed> $monitors The monitor list.
	 * @param bool        $dryRun   Whether nothing may be saved.
	 *
	 * @return array{created: int, updated: int, unchanged: int, refused: list<array{url: string, reason: string}>}
	 */
	private function importOrPreview(array $monitors, bool $dryRun): array {
		if ($dryRun === true) {
			return $this->importer->preview(monitors: $monitors);
		}

		return $this->importer->import(monitors: $monitors);
	}//end importOrPreview()
}//end class
