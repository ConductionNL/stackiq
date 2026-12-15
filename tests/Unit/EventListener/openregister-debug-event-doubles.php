<?php

/**
 * Runtime doubles for the OpenRegister events the debug listener projects
 * that tests/Stubs does not ship (lock, unlock, revert, register, schema and
 * organisation events), plus a concrete object entity.
 *
 * Required explicitly by OpenRegisterEventsDebugListenerGoldenTest, NOT placed
 * in `tests/Stubs/`, so nothing else in the suite sees them. Each declaration
 * is guarded: where the real class is autoloadable it wins.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener {
	/**
	 * A concrete object entity with fixed values.
	 */
	class DebugListenerObjectEntity extends \OCA\OpenRegister\Db\ObjectEntity {
		/**
		 * Constructor.
		 *
		 * @param array $values The entity values.
		 */
		public function __construct(public array $values) {
			$this->owner = ($values['owner'] ?? null);
		}

		/**
		 * The values by getter name.
		 *
		 * @param string $method The getter.
		 * @param array  $args   Unused.
		 *
		 * @return mixed
		 */
		public function __call(string $method, array $args) {
			return ($this->values[lcfirst(substr($method, 3))] ?? null);
		}

		/** @return mixed */
		public function getId() {
			return $this->values['id'];
		}

		/** @return string|null */
		public function getUuid(): ?string {
			return $this->values['uuid'];
		}

		/** @return array */
		public function getObject(): array {
			return $this->values['object'];
		}

		/** @return string|null */
		public function getRegister(): ?string {
			return $this->values['register'];
		}

		/** @return string|null */
		public function getSchema(): ?string {
			return $this->values['schema'];
		}

		/**
		 * The fixed locker: the real ObjectEntity declares this getter, so the magic one never answers it.
		 *
		 * @return string|null
		 */
		public function getLockedBy(): ?string {
			return ($this->values['lockedBy'] ?? null);
		}

		/**
		 * @param mixed $object Unused.
		 *
		 * @return void
		 */
		public function setObject($object=null) {
		}

		/** @return array */
		public function jsonSerialize(): array {
			return $this->values;
		}
	}

	/**
	 * A register, schema or organisation double with fixed getters.
	 */
	class DebugListenerEntity {
		/**
		 * Constructor.
		 *
		 * @param array $values The values by getter name.
		 */
		public function __construct(private array $values) {
		}

		/**
		 * The values by getter name.
		 *
		 * @param string $method The getter.
		 * @param array  $args   Unused.
		 *
		 * @return mixed
		 */
		public function __call(string $method, array $args) {
			return ($this->values[lcfirst(substr($method, 3))] ?? null);
		}
	}

	/**
	 * An OpenRegister database entity with these values.
	 *
	 * Where the real class is a Nextcloud entity (a run with OpenRegister
	 * installed, as in CI) the real class is built through its setters, so the
	 * real events, which type their entity, accept it. Against tests/Stubs it
	 * is a DebugListenerEntity.
	 *
	 * @param string               $class  The OpenRegister entity class.
	 * @param array<string, mixed> $values Field values by field name.
	 *
	 * @return object The entity.
	 */
	function debugListenerDbEntity(string $class, array $values): object {
		if (class_exists($class) === true && is_subclass_of($class, \OCP\AppFramework\Db\Entity::class) === false) {
			// The tests/Stubs class, loaded ahead of OpenRegister in the booted run: the real events type against it.
			return debugListenerStubEntity(class: $class, values: $values);
		}

		if (class_exists($class) === false) {
			return new DebugListenerEntity($values);
		}

		$entity = new $class();
		foreach ($values as $field => $value) {
			$entity->{'set' . ucfirst($field)}($value);
		}

		return $entity;
	}

	if (class_exists('OCA\\OpenRegister\\Db\\Register') === true
		&& is_subclass_of('OCA\\OpenRegister\\Db\\Register', \OCP\AppFramework\Db\Entity::class) === false
	) {
		/**
		 * The tests/Stubs Register, which has no getters, answering them from its values.
		 */
		class DebugListenerStubRegister extends \OCA\OpenRegister\Db\Register {

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $values Values by field name.
			 */
			public function __construct(private array $values) {
				parent::__construct(data: $values);
			}

			/**
			 * The values by getter name.
			 *
			 * @param string $method The getter.
			 * @param array  $args   Unused.
			 *
			 * @return mixed
			 */
			public function __call(string $method, array $args) {
				return ($this->values[lcfirst(substr($method, 3))] ?? null);
			}
		}
	}

	if (class_exists('OCA\\OpenRegister\\Db\\Organisation') === true
		&& is_subclass_of('OCA\\OpenRegister\\Db\\Organisation', \OCP\AppFramework\Db\Entity::class) === false
		&& interface_exists('OCA\\OpenRegister\\Kernel\\Contracts\\OrganisationInterface') === true
	) {
		/**
		 * The tests/Stubs Organisation as the OrganisationInterface OpenRegister's real organisation events type against.
		 */
		class DebugListenerStubOrganisation extends \OCA\OpenRegister\Db\Organisation implements \OCA\OpenRegister\Kernel\Contracts\OrganisationInterface {

			/**
			 * The fields the listener reads.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => $this->getId(), 'name' => $this->getName()];
			}
		}
	}

	/**
	 * A tests/Stubs OpenRegister class with these values: the Register double above, or the stub
	 * built through its own setters; a DebugListenerEntity where the stub has neither.
	 *
	 * @param string               $class  The OpenRegister entity class (a stub here).
	 * @param array<string, mixed> $values Field values by field name.
	 *
	 * @return object The entity.
	 */
	function debugListenerStubEntity(string $class, array $values): object {
		if ($class === 'OCA\\OpenRegister\\Db\\Register' && class_exists(DebugListenerStubRegister::class) === true) {
			return new DebugListenerStubRegister($values);
		}

		foreach (array_keys($values) as $field) {
			if (method_exists($class, 'set' . ucfirst($field)) === false) {
				return new DebugListenerEntity($values);
			}
		}

		if ($class === 'OCA\\OpenRegister\\Db\\Organisation' && class_exists(DebugListenerStubOrganisation::class) === true) {
			$class = DebugListenerStubOrganisation::class;
		}

		$entity = new $class();
		foreach ($values as $field => $value) {
			$entity->{'set' . ucfirst($field)}($value);
		}

		return $entity;
	}
}

namespace OCA\OpenRegister\Event {
	if (class_exists(ObjectLockedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class ObjectLockedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $object The object.
			 */
			public function __construct(private $object) {
			}

			/**
			 * The object.
			 *
			 * @return mixed
			 */
			public function getObject() {
				return $this->object;
			}
		}
	}

	if (class_exists(ObjectUnlockedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class ObjectUnlockedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $object The object.
			 */
			public function __construct(private $object) {
			}

			/**
			 * The object.
			 *
			 * @return mixed
			 */
			public function getObject() {
				return $this->object;
			}
		}
	}

	if (class_exists(ObjectRevertedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class ObjectRevertedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $object The object.
			 * @param mixed $until The revert point.
			 */
			public function __construct(private $object, private $until=null) {
			}

			/**
			 * The object.
			 *
			 * @return mixed
			 */
			public function getObject() {
				return $this->object;
			}

			/**
			 * The revert point.
			 *
			 * @return mixed
			 */
			public function getRevertPoint() {
				return $this->until;
			}
		}
	}

	if (class_exists(RegisterCreatedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class RegisterCreatedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $register The register.
			 */
			public function __construct(private $register) {
			}

			/**
			 * The register.
			 *
			 * @return mixed
			 */
			public function getRegister() {
				return $this->register;
			}
		}
	}

	if (class_exists(RegisterUpdatedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class RegisterUpdatedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $newRegister The register after the update.
			 * @param mixed $oldRegister The register before the update.
			 */
			public function __construct(private $newRegister, private $oldRegister) {
			}

			/**
			 * The register after the update.
			 *
			 * @return mixed
			 */
			public function getNewRegister() {
				return $this->newRegister;
			}

			/**
			 * The register before the update.
			 *
			 * @return mixed
			 */
			public function getOldRegister() {
				return $this->oldRegister;
			}
		}
	}

	if (class_exists(RegisterDeletedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class RegisterDeletedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $register The register.
			 */
			public function __construct(private $register) {
			}

			/**
			 * The register.
			 *
			 * @return mixed
			 */
			public function getRegister() {
				return $this->register;
			}
		}
	}

	if (class_exists(SchemaCreatedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class SchemaCreatedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $schema The schema.
			 */
			public function __construct(private $schema) {
			}

			/**
			 * The schema.
			 *
			 * @return mixed
			 */
			public function getSchema() {
				return $this->schema;
			}
		}
	}

	if (class_exists(SchemaUpdatedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class SchemaUpdatedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $newSchema The schema after the update.
			 * @param mixed $oldSchema The schema before the update.
			 */
			public function __construct(private $newSchema, private $oldSchema) {
			}

			/**
			 * The schema after the update.
			 *
			 * @return mixed
			 */
			public function getNewSchema() {
				return $this->newSchema;
			}

			/**
			 * The schema before the update.
			 *
			 * @return mixed
			 */
			public function getOldSchema() {
				return $this->oldSchema;
			}
		}
	}

	if (class_exists(SchemaDeletedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class SchemaDeletedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $schema The schema.
			 */
			public function __construct(private $schema) {
			}

			/**
			 * The schema.
			 *
			 * @return mixed
			 */
			public function getSchema() {
				return $this->schema;
			}
		}
	}

	if (class_exists(OrganisationCreatedEvent::class) === false) {
		/**
		 * Double with the real event's constructor: the entity (and what goes with it) first.
		 */
		class OrganisationCreatedEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $organisation The organisation.
			 */
			public function __construct(private $organisation) {
			}

			/**
			 * The organisation.
			 *
			 * @return mixed
			 */
			public function getOrganisation() {
				return $this->organisation;
			}
		}
	}
}
