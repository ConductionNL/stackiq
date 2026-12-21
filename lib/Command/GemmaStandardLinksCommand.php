<?php

/**
 * Stackiq GEMMA Standard Links Command
 *
 * Back-fills the GEMMA standard links on reference components and standard
 * versions that an earlier ArchiMate import saved without them.
 *
 * @category Command
 * @package  OCA\Stackiq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Command;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * `occ stackiq:gemma:link-standards [--dry-run]`.
 *
 * Reads the imported GEMMA elements and relationships, derives the links the
 * import writes (see GemmaStandardLinker), and patches only the link properties
 * that differ from what is stored. A second run finds nothing to write. It reads
 * and writes without RBAC and organisation scoping, as the import does.
 *
 * @spec openspec/specs/archimate-import/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class GemmaStandardLinksCommand extends Command {

	/**
	 * Build the command.
	 *
	 * @param ContainerInterface $container Container, for the lazy ObjectService resolve.
	 * @param LoggerInterface    $logger    The logger the linker reports to.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Declare the command.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archimate-import/spec.md
	 */
	#[Override]
	protected function configure(): void {
		$this->setName('stackiq:gemma:link-standards')
			->setDescription('Back-fill the GEMMA standard links on imported reference components and standard versions.')
			->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would be written, write nothing.')
			->addOption('register', null, InputOption::VALUE_REQUIRED, 'The GEMMA register slug.', 'vng-gemma')
			->addOption('element-schema', null, InputOption::VALUE_REQUIRED, 'The element schema slug.', 'element')
			->addOption('relation-schema', null, InputOption::VALUE_REQUIRED, 'The relation schema slug.', 'relation');
	}//end configure()

	/**
	 * Run the back-fill.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when every needed write landed (or none was needed), 1 otherwise.
	 *
	 * @spec openspec/specs/archimate-import/spec.md
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$backfill = $this->startBackfill(input: $input, output: $output);
		if ($backfill === null) {
			return 1;
		}

		$this->writeChanges(backfill: $backfill);
		$this->report(backfill: $backfill, output: $output);

		if ($backfill->counts['failed'] > 0) {
			return 1;
		}

		return 0;
	}//end execute()

	/**
	 * Read the GEMMA objects and work out the link changes they need.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output, for a read failure.
	 *
	 * @return GemmaLinkBackfill|null The run, or null when the objects could not be read.
	 */
	private function startBackfill(InputInterface $input, OutputInterface $output): ?GemmaLinkBackfill {
		$backfill        = new GemmaLinkBackfill();
		$backfill->input = $input;
		$links           = new GemmaLinkChanges(logger: $this->logger);
		try {
			$backfill->objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$objects = $links->read(
				objectService: $backfill->objectService,
				register: (string) $input->getOption('register'),
				schemas: [
					'element'      => (string) $input->getOption('element-schema'),
					'relationship' => (string) $input->getOption('relation-schema'),
				]
			);
		} catch (Throwable $e) {
			$output->writeln('<error>could not read the GEMMA objects: '.$e->getMessage().'</error>');
			return null;
		}

		$backfill->dryRun  = $input->getOption('dry-run') === true;
		$backfill->changes = $links->changes(stored: $objects);
		$backfill->counts  = ['checked' => count($objects), 'needed' => count($backfill->changes), 'written' => 0, 'failed' => 0];
		return $backfill;
	}//end startBackfill()

	/**
	 * Write every change, counting the writes that landed and failed; a dry run writes nothing.
	 *
	 * @param GemmaLinkBackfill $backfill The run.
	 *
	 * @return void
	 */
	private function writeChanges(GemmaLinkBackfill $backfill): void {
		foreach ($backfill->changes as $id => $data) {
			if ($backfill->dryRun === true) {
				continue;
			}

			$outcome = 'failed';
			if ($this->write(objectService: $backfill->objectService, change: ['id' => $id, 'data' => $data, 'input' => $backfill->input]) === true) {
				$outcome = 'written';
			}

			$backfill->counts[$outcome]++;
		}
	}//end writeChanges()

	/**
	 * List every change (verbose), then the summary.
	 *
	 * @param GemmaLinkBackfill $backfill The run.
	 * @param OutputInterface   $output   Console output.
	 *
	 * @return void
	 */
	private function report(GemmaLinkBackfill $backfill, OutputInterface $output): void {
		foreach ($backfill->changes as $id => $data) {
			$output->writeln('  '.$id.': '.implode(', ', array_keys($data)), OutputInterface::VERBOSITY_VERBOSE);
		}

		$output->writeln($this->summary(backfill: $backfill));
	}//end report()

	/**
	 * The one-line summary of a run.
	 *
	 * @param GemmaLinkBackfill $backfill The run.
	 *
	 * @return string The summary.
	 */
	private function summary(GemmaLinkBackfill $backfill): string {
		$summary = sprintf(
			'%d GEMMA objects read, %d need links, %d written, %d failed',
			$backfill->counts['checked'],
			$backfill->counts['needed'],
			$backfill->counts['written'],
			$backfill->counts['failed']
		);
		if ($backfill->dryRun === true) {
			$summary .= ' (dry run)';
		}

		return $summary;
	}//end summary()

	/**
	 * Patch one object's link properties.
	 *
	 * @param object                                                         $objectService The OpenRegister ObjectService.
	 * @param array{id: string, data: array<string, mixed>, input: InputInterface} $change The object id, the link properties and the input.
	 *
	 * @return bool True when the write landed.
	 */
	private function write(object $objectService, array $change): bool {
		try {
			// Patch, so the properties the read did not return keep their values.
			$objectService->patchObject(
				new ObjectPatch(
					objectId: $change['id'],
					data: $change['data'],
					target: $this->elementTarget(input: $change['input'])
				),
				_rbac: false,
				_multitenancy: false
			);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('GEMMA standard link write failed', ['id' => $change['id'], 'error' => $e->getMessage()]);
			return false;
		}
	}//end write()

	/**
	 * The register and element schema the links are patched in.
	 *
	 * @param InputInterface $input The command input.
	 *
	 * @return ObjectFindTarget The target.
	 */
	private function elementTarget(InputInterface $input): ObjectFindTarget {
		return new ObjectFindTarget(
			register: (string) $input->getOption('register'),
			schema: (string) $input->getOption('element-schema')
		);
	}//end elementTarget()
}//end class
