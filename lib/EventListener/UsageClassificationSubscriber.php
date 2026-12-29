<?php

/**
 * Usage Classification Subscriber
 *
 * Keeps a usage's overall BBN level and its classification stamp right on every save.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-security-baseline-classification/specs/baseline-classification/spec.md#requirement-req-bcl-002-the-overall-bbn-level-shall-be-the-highest-of-the-three-aspects-on-every-save
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\OpenRegisterLookup;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\UsageClassification;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * On create and update of a usage, sets `bbnLevel` to the highest of its three
 * aspects and stamps `classifiedAt` and `classifiedBy` when an aspect changed
 * (security-baseline-classification D2). An API write keeps the level right
 * too, since every save passes here. The write-back is itself a save, so it
 * comes back as an update event; it then changes nothing and writes nothing.
 *
 * @spec openspec/changes/archive/2026-11-24-security-baseline-classification/specs/baseline-classification/spec.md#requirement-req-bcl-002-the-overall-bbn-level-shall-be-the-highest-of-the-three-aspects-on-every-save
 */
class UsageClassificationSubscriber implements IEventListener {
	use ObjectEventPayload;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Handle a created or updated object.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness — the derived bbnLevel must be right when the saving request reads it back.
	 * A deferred write-back would answer with the stale level; it is one save, and none when nothing changed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-security-baseline-classification/specs/baseline-classification/spec.md#requirement-req-bcl-002-the-overall-bbn-level-shall-be-the-highest-of-the-three-aspects-on-every-save
	 */
	#[Override]
	public function handle(Event $event): void {
		$object = $this->extractObjectFromEvent(event: $event);
		if ($object === null || $this->isUsage(object: $object) === false) {
			return;
		}

		$usage = (array)$object->getObject();
		$patch = (new UsageClassification())->patch(
			usage: $usage,
			previous: $this->previousOf(event: $event),
			stamp: ['classifiedAt' => gmdate('Y-m-d\TH:i:s\Z'), 'classifiedBy' => $this->userId()]
		);
		if ($patch === []) {
			return;
		}

		$this->writeBack(object: $object, data: array_merge($usage, $patch));
	}//end handle()

	/**
	 * The usage as it was before an update, or an empty array for a create.
	 *
	 * @param Event $event The event.
	 *
	 * @return array
	 */
	private function previousOf(Event $event): array {
		if ($event instanceof ObjectUpdatedEvent && $event->getOldObject() !== null) {
			return (array)$event->getOldObject()->getObject();
		}

		return [];
	}//end previousOf()

	/**
	 * Save the usage with its derived fields; a failure is logged and never reaches the host save.
	 *
	 * @param object $object The saved object.
	 * @param array  $data   The usage data including the derived fields.
	 *
	 * @return void
	 */
	private function writeBack(object $object, array $data): void {
		try {
			$this->container->get(OpenRegisterLookup::class)->objectService()->saveObject(
				object: $data,
				options: self::saveOptionsOf(object: $object)
			);
		} catch (\Throwable $exception) {
			$this->container->get(LoggerInterface::class)->error(
				'UsageClassificationSubscriber: could not write the derived BBN level',
				['objectId' => $object->getId(), 'exception' => $exception->getMessage()]
			);
		}
	}//end writeBack()

	/**
	 * The save options that update the object in place.
	 *
	 * @param object $object The saved object.
	 *
	 * @return ObjectSaveOptions
	 */
	private static function saveOptionsOf(object $object): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
			uuid: $object->getUuid(),
			extend: []
		);
	}//end saveOptionsOf()

	/**
	 * Whether the object is a usage: its schema is the configured usage schema.
	 *
	 * @param object $object The object.
	 *
	 * @return bool
	 */
	private function isUsage(object $object): bool {
		$schemaId = $this->container->get(ObjectTypeLocatorInterface::class)->getSchemaIdForObjectType('usage');
		if ($schemaId === null) {
			return false;
		}

		return ((int)$object->getSchema()) === ((int)$schemaId);
	}//end isUsage()

	/**
	 * The user who saved, or an empty string for a save without a session.
	 *
	 * @return string
	 */
	private function userId(): string {
		$user = $this->container->get(IUserSession::class)->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end userId()
}//end class
