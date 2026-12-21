<?php

/**
 * Stackiq: issue a report token for a self-hosted or instance environment.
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

use OCA\Stackiq\Service\Environment\EnvironmentReportService;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ stackiq:environment:report-token <environment uuid>` prints a new report token for
 * a self-hosted or instance environment once and replaces the earlier one. Staff without shell access
 * use `POST /api/environments/{id}/report-token`.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
 */
class EnvironmentReportTokenCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param EnvironmentReportService $reports The reports.
	 */
	public function __construct(
		private readonly EnvironmentReportService $reports,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, argument and help.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'stackiq:environment:report-token')
			->setDescription(description: 'Issue a new report token for a self-hosted or instance environment (shown once; replaces the earlier one).')
			->addArgument(name: 'environment', mode: InputArgument::REQUIRED, description: 'The environment uuid.');
	}//end configure()

	/**
	 * Issue and print the token.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return integer 0 when issued, 1 when no environment with this id takes reports.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$token = $this->reports->issueTokenAsAdmin(environment: (string) $input->getArgument('environment'));
		if ($token === null) {
			$output->writeln('<error>No environment with this id takes reports.</error>');
			return 1;
		}

		$output->writeln('Report token (shown once, only its hash is kept):');
		$output->writeln($token);
		$output->writeln('The client posts its versions to /index.php/apps/stackiq/api/environments/report with "Authorization: Bearer <token>".');

		return 0;
	}//end execute()
}//end class
