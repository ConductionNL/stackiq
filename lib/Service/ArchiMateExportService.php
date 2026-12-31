<?php

/**
 * ArchiMate Export Service.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * ArchiMate Export Service for the Stackiq app
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\Stackiq\Service\ArchiMate\ConnectionFlows;
use OCA\Stackiq\Service\ArchiMate\XmlAttribute;
use OCA\Stackiq\Service\ArchiMate\XmlAttributeRun;
use Psr\Log\LoggerInterface;

/**
 * ArchiMate Export Service
 *
 * Provides generic array → XML conversion helpers for the AMEF export flow.
 * Respects the convention that attributes are stored with a leading underscore
 * and namespaced attributes use a `prefix__name` key (double underscore).
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the shared query guard.
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 * @SuppressWarnings(PHPMD.Superglobals)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 *
 * @spec openspec/specs/archimate-export/spec.md
 */
class ArchiMateExportService {

	/**
	 * The SWC organisation folders, by the part they list: the typed application folders first,
	 * then the shared ones. A folder is only written when its part has items.
	 *
	 * @var array<string, string>
	 */
	private const SWC_FOLDER_LABELS = [
		'gebruiktAppElements' => 'Gebruikt (Stackiq)',
		'deelnamesAppElements' => 'Deelnames (Stackiq)',
		'relationships' => 'Relaties (Stackiq)',
		'viewCopies' => 'Views (Stackiq)',
	];
	/**
	 * Fields that only belong in the <properties><property> structure, never as direct children.
	 */
	private const PROPERTY_LIKE_FIELDS = [
		'availability',
		'integrity',
		'confidentiality',
		'gemmaType',
		'objectId',
		'bivScoreBbn',
		'belangrijksteReden',
	];

	/**
	 * Nested structures whose property-like and invalid-tag fields are filtered out.
	 */
	private const NESTED_CONTAINER_KEYS = ['elementProperties', 'properties', 'viewNodes'];

	/**
	 * How many connections the last organisation export skipped.
	 *
	 * @var int
	 */
	private int $lastSkippedConnections = 0;

	/**
	 * The identifier of the "Gedeeld door" property definition the export adds.
	 */
	private const SHARED_BY_PROPDEF_ID = 'id-swc-propdef-gedeeld-door';

	/**
	 * The style of a nested application node, per kind: own or shared.
	 */
	private const APPLICATION_NODE_STYLES = [
		'own' => [
			'fillColor' => ['_r' => '200', '_g' => '255', '_b' => '200', '_a' => '100'],
			'lineColor' => ['_r' => '0', '_g' => '150', '_b' => '0'],
		],
		'shared' => [
			'fillColor' => ['_r' => '210', '_g' => '225', '_b' => '255', '_a' => '100'],
			'lineColor' => ['_r' => '40', '_g' => '80', '_b' => '170'],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger instance.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Convert an associative array into a SimpleXMLElement tree.
	 *
	 * Conventions handled:
	 * - Keys starting with `_` are written as attributes. Namespaced attributes
	 *   use `prefix__name` and will be emitted as `prefix:name` if the namespace
	 *   exists on the element.
	 * - `_value` key is treated as node text content.
	 * - `_text` key is treated as mixed content text.
	 * - Numeric arrays produce repeated child elements with the same tag name.
	 *
	 * @param array $data The data array to convert.
	 * @param \SimpleXMLElement $xml The XML element to populate.
	 *
	 * @return \SimpleXMLElement The populated XML element.
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function arrayToXml(array $data, \SimpleXMLElement $xml): \SimpleXMLElement {
		$run = new XmlAttributeRun(xml: $xml);
		$this->writeAttributesAndText(run: $run, data: $data);
		$this->writeLegacyAttributes(run: $run, data: $data);
		$this->appendChildren(xml: $xml, children: $this->childEntries(data: $data));

		return $xml;
	}//end arrayToXml()

	/**
	 * Write the `_value`/`_text` node text and the underscored-key attributes, in data order.
	 *
	 * @param XmlAttributeRun $run  The element and the attributes written so far.
	 * @param array           $data The data array being converted.
	 *
	 * @return void
	 */
	private function writeAttributesAndText(XmlAttributeRun $run, array $data): void {
		foreach ($data as $key => $value) {
			if ($key === '_value' || $key === '_text') {
				$run->setText(text: (string)$value);
				continue;
			}

			$name = $this->underscoredAttributeName(key: $key);
			if ($name !== null) {
				$this->writeAttribute(run: $run, attribute: new XmlAttribute(name: $name, value: $value));
			}
		}
	}//end writeAttributesAndText()

	/**
	 * Resolve the attribute name an underscored key writes, e.g. `_xml__lang` to `xml:lang`.
	 *
	 * The legacy `_attributes` bag is not an attribute, and keys that would
	 * create invalid XML (e.g. `___propertyDefinitionRef`, or a bare `_`) are skipped.
	 *
	 * @param string|int $key The data key.
	 *
	 * @return string|null The attribute name, or null when the key writes no attribute.
	 */
	private function underscoredAttributeName(string|int $key): ?string {
		if ($this->isUnderscoredAttributeKey(key: $key) === false) {
			return null;
		}

		$attrKey = substr($key, 1);
		if (str_starts_with($attrKey, '__') === true || $attrKey === '') {
			return null;
		}

		// Fix double underscores to colons (e.g., xml__lang -> xml:lang).
		return str_replace('__', ':', $attrKey);
	}//end underscoredAttributeName()

	/**
	 * Whether a key is an underscored attribute key (not the legacy `_attributes` bag).
	 *
	 * @param string|int $key The data key.
	 *
	 * @return bool
	 */
	private function isUnderscoredAttributeKey(string|int $key): bool {
		return is_string($key) === true && str_starts_with($key, '_') === true && $key !== '_attributes';
	}//end isUnderscoredAttributeKey()

	/**
	 * Write the legacy `_attributes` bag, skipping colon-prefixed and already written keys.
	 *
	 * @param XmlAttributeRun $run  The element and the attributes written so far.
	 * @param array           $data The data array being converted.
	 *
	 * @return void
	 */
	private function writeLegacyAttributes(XmlAttributeRun $run, array $data): void {
		foreach ($this->legacyAttributes(data: $data) as $attrKey => $attrValue) {
			if (str_starts_with($attrKey, ':') === true || $run->has(name: $attrKey) === true) {
				continue;
			}

			// Fix double underscores to colons.
			$this->writeAttribute(run: $run, attribute: new XmlAttribute(name: str_replace('__', ':', $attrKey), value: $attrValue));
		}
	}//end writeLegacyAttributes()

	/**
	 * The legacy `_attributes` bag of a data array, or an empty list when it has none.
	 *
	 * @param array $data The data array being converted.
	 *
	 * @return array
	 */
	private function legacyAttributes(array $data): array {
		if (isset($data['_attributes']) === true && is_array($data['_attributes']) === true) {
			return $data['_attributes'];
		}

		return [];
	}//end legacyAttributes()

	/**
	 * Write one attribute unless already written; a `prefix:local` name is written
	 * namespaced when the element knows the prefix, and as a plain name otherwise.
	 *
	 * @param XmlAttributeRun $run       The element and the attributes written so far.
	 * @param XmlAttribute    $attribute The attribute to write.
	 *
	 * @return void
	 */
	private function writeAttribute(XmlAttributeRun $run, XmlAttribute $attribute): void {
		if ($run->has(name: $attribute->name) === true) {
			return;
		}

		[$nsPrefix, $local] = $this->splitNamespacedKey(key: $attribute->name);
		$nsUri = $this->attributeNamespaceUri(xml: $run->xml, prefix: $nsPrefix);
		if (empty($nsUri) === false) {
			$run->xml->addAttribute($nsPrefix . ':' . $local, (string)$attribute->value, $nsUri);
			$run->record(name: $nsPrefix . ':' . $local);
			return;
		}

		$run->xml->addAttribute($attribute->name, (string)$attribute->value);
		$run->record(name: $attribute->name);
	}//end writeAttribute()

	/**
	 * The namespace URI for an attribute prefix, or an empty string for an unprefixed name.
	 *
	 * @param \SimpleXMLElement $xml    The element the attribute is written onto.
	 * @param string|null       $prefix The attribute's namespace prefix, null when it has none.
	 *
	 * @return string
	 */
	private function attributeNamespaceUri(\SimpleXMLElement $xml, ?string $prefix): string {
		if ($prefix === null) {
			return '';
		}

		return $this->getNamespaceUri(xml: $xml, prefix: $prefix);
	}//end attributeNamespaceUri()

	/**
	 * The entries of a data array that become child elements, with nested
	 * property containers filtered.
	 *
	 * @param array $data The data array being converted.
	 *
	 * @return array<string, mixed> Child values keyed by tag name.
	 */
	private function childEntries(array $data): array {
		$children = [];
		foreach ($data as $key => $value) {
			if ($this->isChildKey(key: $key) === true) {
				$children[$key] = $this->filterNestedContainer(key: $key, value: $value);
			}
		}

		return $children;
	}//end childEntries()

	/**
	 * Whether a data key becomes a child element.
	 *
	 * Underscored keys are attributes or text, colon-prefixed keys are
	 * artifacts from XML-to-JSON parsing, numeric keys are list items, and
	 * property-like fields only belong in the <properties> structure.
	 *
	 * @param string|int $key The data key.
	 *
	 * @return bool
	 */
	private function isChildKey(string|int $key): bool {
		if (is_int($key) === true) {
			return false;
		}

		if (str_starts_with($key, '_') === true || str_starts_with($key, ':') === true) {
			return false;
		}

		return in_array($key, self::PROPERTY_LIKE_FIELDS, true) === false;
	}//end isChildKey()

	/**
	 * Filter property-like and invalid-tag fields out of a nested container
	 * (elementProperties, properties, viewNodes); other values pass unchanged.
	 *
	 * @param string $key   The child key.
	 * @param mixed  $value The child value.
	 *
	 * @return mixed
	 */
	private function filterNestedContainer(string $key, mixed $value): mixed {
		if (in_array($key, self::NESTED_CONTAINER_KEYS, true) === true && is_array($value) === true) {
			return $this->filterProblematicFields(data: $value, fieldsToRemove: self::PROPERTY_LIKE_FIELDS);
		}

		return $value;
	}//end filterNestedContainer()

	/**
	 * Append the child elements; a list value repeats the tag once per item.
	 *
	 * @param \SimpleXMLElement    $xml      The element to append to.
	 * @param array<string, mixed> $children Child values keyed by tag name.
	 *
	 * @return void
	 */
	private function appendChildren(\SimpleXMLElement $xml, array $children): void {
		foreach ($children as $key => $value) {
			// Ensure key is always a string for XML tag names.
			$tagName = (string)$key;
			if (is_array($value) === true && $this->isList(arr: $value) === true) {
				foreach ($value as $item) {
					$this->fillNode(node: $xml->addChild($tagName), value: $item);
				}

				continue;
			}

			$this->fillNode(node: $xml->addChild($tagName), value: $value);
		}
	}//end appendChildren()

	/**
	 * Fill a child node: an array is converted recursively, a scalar becomes its text.
	 *
	 * @param \SimpleXMLElement $node  The child node.
	 * @param mixed             $value The child value.
	 *
	 * @return void
	 */
	private function fillNode(\SimpleXMLElement $node, mixed $value): void {
		if (is_array($value) === true) {
			$this->arrayToXml(data: $value, xml: $node);
			return;
		}

		$node[0] = (string)$value;
	}//end fillNode()

	/**
	 * Check if an array is a numeric list (sequential integer keys).
	 *
	 * @param array $arr The array to check.
	 *
	 * @return bool True if the array is a list.
	 */
	private function isList(array $arr): bool {
		return $arr === [] || array_keys($arr) === range(0, count($arr) - 1);
	}//end isList()

	/**
	 * Split a namespaced key into prefix and local parts.
	 *
	 * @param string $key The key to split.
	 *
	 * @return array Array of [prefix, localName].
	 */
	private function splitNamespacedKey(string $key): array {
		// Convert `xsi__type` to ['xsi', 'type'], and also handle already-converted
		// colon notation (e.g., 'xml:lang').
		foreach (['__', ':'] as $separator) {
			$parts = $this->splitOnSeparator(key: $key, separator: $separator);
			if ($parts !== null) {
				return $parts;
			}
		}

		return [null, $key];
	}//end splitNamespacedKey()

	/**
	 * Split a key on the first occurrence of a separator into two non-empty parts.
	 *
	 * @param string $key       The key to split.
	 * @param string $separator The separator.
	 *
	 * @return array|null Array of [prefix, localName], or null when the key does not split.
	 */
	private function splitOnSeparator(string $key, string $separator): ?array {
		$parts = explode($separator, $key, 2);
		if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
			return [$parts[0], $parts[1]];
		}

		return null;
	}//end splitOnSeparator()

	/**
	 * Recursively filter out problematic fields from nested data structures.
	 *
	 * @param array $data The data structure to filter.
	 * @param array $fieldsToRemove List of field names to remove.
	 *
	 * @return array Filtered data structure.
	 */
	private function filterProblematicFields(array $data, array $fieldsToRemove): array {
		$filtered = [];

		foreach ($data as $key => $value) {
			if (is_string($key) === false || $this->isProblematicField(key: $key, fieldsToRemove: $fieldsToRemove) === true) {
				continue;
			}

			// Recursively filter nested arrays.
			$filtered[$key] = $value;
			if (is_array($value) === true) {
				$filtered[$key] = $this->filterProblematicFields(data: $value, fieldsToRemove: $fieldsToRemove);
			}
		}

		return $filtered;
	}//end filterProblematicFields()

	/**
	 * Whether a field is problematic: it matches or starts with one of the fields
	 * to remove (e.g., "availabilityPrimaryReason"), or it holds characters that
	 * are invalid in an XML tag name (parentheses, etc.).
	 *
	 * @param string $key            The field name.
	 * @param array  $fieldsToRemove List of field names to remove.
	 *
	 * @return bool
	 */
	private function isProblematicField(string $key, array $fieldsToRemove): bool {
		foreach ($fieldsToRemove as $fieldPattern) {
			if (str_starts_with($key, $fieldPattern) === true) {
				return true;
			}
		}

		return preg_match('/[(),<>\/\\\]/', $key) === 1;
	}//end isProblematicField()

	/**
	 * Get the namespace URI for a given prefix from an XML element.
	 *
	 * @param \SimpleXMLElement $xml The XML element to inspect.
	 * @param string $prefix The namespace prefix to look up.
	 *
	 * @return string The namespace URI, or empty string if not found.
	 */
	private function getNamespaceUri(\SimpleXMLElement $xml, string $prefix): string {
		// Well-known namespaces — check first to avoid expensive getDocNamespaces calls.
		static $wellKnown = [
			'xml' => 'http://www.w3.org/XML/1998/namespace',
			'xsi' => 'http://www.w3.org/2001/XMLSchema-instance',
		];

		if (isset($wellKnown[$prefix]) === true) {
			return $wellKnown[$prefix];
		}

		$docNamespaces = $xml->getDocNamespaces(true);
		if ($docNamespaces === false) {
			return '';
		}

		return $docNamespaces[$prefix] ?? '';
	}//end getNamespaceUri()

	/**
	 * Create a clean ArchiMate XML structure with proper namespaces.
	 *
	 * @param array $modelMetadata Model metadata from the database.
	 *
	 * @return \SimpleXMLElement Root XML element ready for population.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function createCleanArchiMateXml(array $modelMetadata): \SimpleXMLElement {
		$modelName = $modelMetadata['name'] ?? 'ArchiMate Model';
		$modelId = $modelMetadata['identifier'] ?? 'model-' . uniqid();
		$schemaBase = 'http://www.opengroup.org/xsd/archimate/3.0/';
		$schemaXsd = 'http://www.opengroup.org/xsd/archimate/3.1/archimate3_Diagram.xsd';
		$schemaLoc = $schemaBase . ' ' . $schemaXsd;

		$xmlString = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<model xmlns="http://www.opengroup.org/xsd/archimate/3.0/"
       xmlns:xml="http://www.w3.org/XML/1998/namespace"
       xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
       xsi:schemaLocation="{$schemaLoc}"
       identifier="{$modelId}">
</model>
XML;

		$xml = simplexml_load_string($xmlString);
		if ($xml === false) {
			throw new \RuntimeException('Failed to create base ArchiMate XML structure');
		}

		return $xml;
	}//end createCleanArchiMateXml()

	/**
	 * Generic method to add any collection of objects to XML.
	 *
	 * @param \SimpleXMLElement $xml Root XML element.
	 * @param array $objects Array of objects from database.
	 * @param array{name: string, id: string, type: string} $folder The folder's name, ID and type attribute.
	 * @param string $childTagName Tag name for child elements.
	 *
	 * @return void
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function addObjectsToXml(
		\SimpleXMLElement $xml,
		array $objects,
		array $folder,
		string $childTagName = 'element',
	): void {
		if (empty($objects) === true) {
			return;
		}

		$node = $this->createFolderNode(parent: $xml, name: $folder['name'], id: $folder['id'], type: $folder['type']);

		foreach ($objects as $object) {
			$this->addObjectToFolder(folder: $node, object: $object, childTagName: $childTagName);
		}
	}//end addObjectsToXml()

	/**
	 * Builds a `<folder>` child node with the standard ArchiMate attributes.
	 *
	 * Extracted as part of task 4.3 — the repeated four-line pattern
	 * (`addChild('folder')` + three `addAttribute` calls) appeared in both
	 * {@see addObjectsToXml()} and {@see addViewsToXml()}.
	 *
	 * @param \SimpleXMLElement $parent The parent XML element.
	 * @param string $name Folder name (e.g. "Application").
	 * @param string $id Folder id (e.g. "folder-elements").
	 * @param string $type Folder type (e.g. "application").
	 *
	 * @return \SimpleXMLElement The newly-added folder node.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-4
	 */
	private function createFolderNode(
		\SimpleXMLElement $parent,
		string $name,
		string $id,
		string $type,
	): \SimpleXMLElement {
		$folder = $parent->addChild('folder');
		$folder->addAttribute('name', $name);
		$folder->addAttribute('id', $id);
		$folder->addAttribute('type', $type);

		return $folder;
	}//end createFolderNode()

	/**
	 * Convenience method for elements.
	 *
	 * @param \SimpleXMLElement $xml The root XML element.
	 * @param array $elements The elements to add.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function addElementsToXml(\SimpleXMLElement $xml, array $elements): void {
		$this->addObjectsToXml(
			xml: $xml,
			objects: $elements,
			folder: ['name' => 'Application', 'id' => 'folder-elements', 'type' => 'application'],
			childTagName: 'element'
		);
	}//end addElementsToXml()

	/**
	 * Convenience method for relationships.
	 *
	 * @param \SimpleXMLElement $xml The root XML element.
	 * @param array $relationships The relationships to add.
	 *
	 * @return void
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function addRelationshipsToXml(\SimpleXMLElement $xml, array $relationships): void {
		$this->addObjectsToXml(
			xml: $xml,
			objects: $relationships,
			folder: ['name' => 'Relations', 'id' => 'folder-relations', 'type' => 'relations'],
			childTagName: 'element'
		);
	}//end addRelationshipsToXml()

	/**
	 * Specialized method for views with custom node handling.
	 *
	 * @param \SimpleXMLElement $xml The root XML element.
	 * @param array $views The views to add.
	 *
	 * @return void
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function addViewsToXml(\SimpleXMLElement $xml, array $views): void {
		$this->logger->debug('Adding views to XML', ['view_count' => count($views), 'view_keys' => array_keys($views)]);

		if (empty($views) === true) {
			$this->logger->warning('No views to process');
			return;
		}

		$folder = $this->createFolderNode(parent: $xml, name: 'Views', id: 'folder-views', type: 'diagrams');

		foreach ($views as $view) {
			$this->addViewToFolder(folder: $folder, view: $view);
		}
	}//end addViewsToXml()

	/**
	 * Convenience method for organizations.
	 *
	 * @param \SimpleXMLElement $xml The root XML element.
	 * @param array $organizations The organizations to add.
	 *
	 * @return void
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function addOrganizationsToXml(\SimpleXMLElement $xml, array $organizations): void {
		$this->addObjectsToXml(
			xml: $xml,
			objects: $organizations,
			folder: ['name' => 'Organizations', 'id' => 'folder-organizations', 'type' => 'business'],
			childTagName: 'item'
		);
	}//end addOrganizationsToXml()

	/**
	 * Log debug diagnostics for a view that is about to be exported.
	 *
	 * @param array $view     The raw view data.
	 * @param array $viewData The extracted view data.
	 *
	 * @return void
	 */
	private function logViewDiagnostics(array $view, array $viewData): void {
		$this->logTargetView(view: $view, viewData: $viewData);

		$this->logger->debug(
			'Processing view with custom logic',
			[
				'has_node' => isset($viewData['node']) === true,
				'node_count' => $this->countOf(viewData: $viewData, key: 'node'),
				'has_connection' => isset($viewData['connection']) === true,
				'connection_count' => $this->countOf(viewData: $viewData, key: 'connection'),
			]
		);
	}//end logViewDiagnostics()

	/**
	 * Log the one view that is traced by its identifier, with its nodes.
	 *
	 * @param array $view     The raw view data.
	 * @param array $viewData The extracted view data.
	 *
	 * @return void
	 */
	private function logTargetView(array $view, array $viewData): void {
		$targetId = 'id-1c197dc3-71e5-40dc-8f5d-a96e983b41af';
		if (isset($viewData['_identifier']) === false || $viewData['_identifier'] !== $targetId) {
			return;
		}

		$nodeSampleValue = 'NO FIRST NODE';
		if (isset($viewData['node'][0]) === true) {
			$nodeSampleValue = $viewData['node'][0];
		}

		$this->logger->debug(
			'Found target view with specific ID',
			[
				'identifier' => $viewData['_identifier'],
				'raw_view' => $view,
				'extracted_view_data' => $viewData,
				'node_analysis' => [
					'has_node' => isset($viewData['node']) === true,
					'node_count' => $this->countOf(viewData: $viewData, key: 'node'),
					'node_sample' => $nodeSampleValue,
				],
			]
		);
	}//end logTargetView()

	/**
	 * How many entries a view holds under a key; 0 when it is absent or not a list.
	 *
	 * @param array  $viewData The extracted view data.
	 * @param string $key      The key, such as node or connection.
	 *
	 * @return int The count
	 */
	private function countOf(array $viewData, string $key): int {
		if (is_array($viewData[$key] ?? null) === false) {
			return 0;
		}

		return count($viewData[$key]);
	}//end countOf()

	/**
	 * Specialized method to add a view to the views folder with custom node handling.
	 *
	 * @param \SimpleXMLElement $folder The folder XML element.
	 * @param array $view The view data to add.
	 *
	 * @return void
	 */
	private function addViewToFolder(\SimpleXMLElement $folder, array $view): void {
		$viewNode = $folder->addChild('view');

		// Extract view data from different formats.
		$viewData = $this->extractViewData(view: $view);

		if ($viewData === null) {
			$this->logger->warning('No valid view data found', ['view_keys' => array_keys($view), 'view_structure' => $view]);
			return;
		}

		$this->logViewDiagnostics(view: $view, viewData: $viewData);

		// Process view attributes and basic properties.
		$this->addViewBasicData(viewNode: $viewNode, viewData: $viewData);

		// Process nodes with special handling.
		if (isset($viewData['node']) === true && is_array($viewData['node']) === true) {
			$this->addViewNodes(viewNode: $viewNode, nodes: $viewData['node']);
		}

		// Process connections with special handling.
		if (isset($viewData['connection']) === true && is_array($viewData['connection']) === true) {
			$this->addViewConnections(viewNode: $viewNode, connections: $viewData['connection']);
		}
	}//end addViewToFolder()

	/**
	 * Extract view data from different possible formats.
	 *
	 * @param array $view The view data to extract from.
	 *
	 * @return array|null The extracted view data, or null if not found.
	 */
	private function extractViewData(array $view): ?array {
		// Format 1: OpenRegister object format with properties.xml_data.
		if (isset($view['properties']['xml_data']) === true) {
			$xmlData = $view['properties']['xml_data'];
			if (is_string($view['properties']['xml_data']) === true) {
				$xmlData = json_decode($view['properties']['xml_data'], true) ?? [];
			}

			if (is_array($xmlData) === true) {
				return $xmlData;
			}

			return null;
		}

		// Format 2: Object with xml_data field (from database).
		if (isset($view['xml_data']) === true) {
			$xmlData = $view['xml_data'];
			if (is_string($view['xml_data']) === true) {
				$xmlData = json_decode($view['xml_data'], true) ?? [];
			}

			if (is_array($xmlData) === true) {
				return $xmlData;
			}

			return null;
		}

		// Format 3: Direct XML data (from convertFromOpenRegisterObjects).
		return $view;
	}//end extractViewData()

	/**
	 * Add basic view data (attributes, name, documentation, properties) to view node.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param array $viewData The view data array.
	 *
	 * @return void
	 */
	private function addViewBasicData(\SimpleXMLElement $viewNode, array $viewData): void {
		// The `_attributes` bag and underscored keys (`_identifier`, `_xsi__type`,
		// `_xsi:type`) are written by arrayToXml below. Writing them here as well
		// raised "Attribute already exists" and left a stray unnamespaced `type`
		// attribute on every typed view. Only the plain keys arrayToXml does not
		// turn into attributes are written here, as underscored aliases, so that
		// arrayToXml writes each attribute once, namespaced where it should be.
		$basicData = array_diff_key($viewData, ['node' => true, 'connection' => true, 'identifier' => true, 'xsi:type' => true]);
		if (isset($viewData['identifier']) === true && isset($viewData['_identifier']) === false) {
			$basicData['_identifier'] = $viewData['identifier'];
		}

		if (isset($viewData['xsi:type']) === true && isset($viewData['_xsi__type']) === false && isset($viewData['_xsi:type']) === false) {
			$basicData['_xsi__type'] = $viewData['xsi:type'];
		}

		// Add name, documentation, and properties using the generic arrayToXml method,
		// excluding the node and connection arrays, which are handled separately.
		$this->arrayToXml(data: $basicData, xml: $viewNode);
	}//end addViewBasicData()

	/**
	 * Add view nodes with proper nested structure handling.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param array $nodes The node data arrays.
	 *
	 * @return void
	 */
	private function addViewNodes(\SimpleXMLElement $viewNode, array $nodes): void {
		foreach ($nodes as $nodeData) {
			$node = $viewNode->addChild('node');
			$this->arrayToXml(data: $nodeData, xml: $node);
		}
	}//end addViewNodes()

	/**
	 * Add view connections with proper nested structure handling.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param array $connections The connection data arrays.
	 *
	 * @return void
	 */
	private function addViewConnections(\SimpleXMLElement $viewNode, array $connections): void {
		foreach ($connections as $connectionData) {
			$connection = $viewNode->addChild('connection');
			$this->arrayToXml(data: $connectionData, xml: $connection);
		}
	}//end addViewConnections()

	/**
	 * Generic method to add any object to a folder.
	 *
	 * @param \SimpleXMLElement $folder The folder XML element.
	 * @param array $object The object data.
	 * @param string $childTagName Tag name for child elements.
	 *
	 * @return void
	 */
	private function addObjectToFolder(\SimpleXMLElement $folder, array $object, string $childTagName = 'element'): void {
		$objectNode = $folder->addChild($childTagName);

		// Handle different data formats:.
		// 1. OpenRegister object format with properties.xml_data.
		// 2. Direct XML data from convertFromOpenRegisterObjects.
		// 3. Raw object data as fallback.
		if (isset($object['properties']['xml_data']) === true) {
			// Format 1: OpenRegister object format.
			$xmlData = $object['properties']['xml_data'];
			if (is_string($object['properties']['xml_data']) === true) {
				$xmlData = json_decode($object['properties']['xml_data'], true) ?? [];
			}

			if (is_array($xmlData) === true) {
				$this->arrayToXml(data: $xmlData, xml: $objectNode);
			}

			return;
		}

		if (isset($object['xml_data']) === true) {
			// Format 2: Object with xml_data field (from database).
			$xmlData = $object['xml_data'];
			if (is_string($object['xml_data']) === true) {
				$xmlData = json_decode($object['xml_data'], true) ?? [];
			}

			if (is_array($xmlData) === true) {
				$this->arrayToXml(data: $xmlData, xml: $objectNode);
			}

			return;
		}

		// Format 3: Direct XML data (from convertFromOpenRegisterObjects).
		// This handles the case where $archiMateData['views'][$identifier] = $xmlData.
		$this->arrayToXml(data: $object, xml: $objectNode);
	}//end addObjectToFolder()

	/**
	 * Get all objects from the AMEF register
	 *
	 * Queries each schema separately because OpenRegister's magic table routing
	 * requires both register AND schema in the query. Without schema, the query
	 * falls back to the generic objects table (which is empty for magic-table registers).
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService OpenRegister ObjectService.
	 * @param int $registerId AMEF register ID.
	 * @param array $schemaIdMap Mapping of schema IDs to schema types.
	 *
	 * @return array Array of objects from all schemas in the register.
	 *
	 * @throws \RuntimeException If retrieval fails.
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function getObjectsFromDatabase(
		\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService,
		int $registerId,
		array $schemaIdMap = [],
	): array {
		$this->logger->info('Retrieving all objects from AMEF register', ['register_id' => $registerId, 'schema_count' => count($schemaIdMap)]);

		$allObjects = [];

		// Query each schema separately (required for magic table routing).
		foreach ($schemaIdMap as $schemaId => $schemaType) {
			$scope      = ['register' => $registerId, 'schema' => (int)$schemaId, 'type' => (string)$schemaType];
			$allObjects = array_merge($allObjects, $this->objectsOfSchema(objectService: $objectService, scope: $scope));
		}

		// Fallback: if no schemaIdMap provided, try querying register directly.
		if (empty($schemaIdMap) === true) {
			$allObjects = $this->objectsOfRegister(objectService: $objectService, registerId: $registerId);
		}

		$summary = ['total_retrieved_count' => count($allObjects), 'register_id' => $registerId];
		$this->logger->info('Objects retrieved successfully from AMEF register', $summary);

		return $allObjects;
	}//end getObjectsFromDatabase()

	/**
	 * Get the imported objects of one schema, each carrying its section; a failing schema yields none.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService OpenRegister ObjectService.
	 * @param array $scope The register id, schema id and schema type (the section name).
	 *
	 * @return array The objects of that schema.
	 */
	private function objectsOfSchema(\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService, array $scope): array {
		$query = ['@self' => ['register' => $scope['register'], 'schema' => (int)$scope['schema']], '_limit' => 10000];
		$log   = ['schema_id' => $scope['schema'], 'schema_type' => $scope['type']];

		try {
			$found   = $this->searchImported(objectService: $objectService, query: $query);
			$objects = $this->withSection(objects: $found, section: $scope['type']);
			$this->logger->info('Objects retrieved for schema', $log + ['count' => count($objects)]);
			return $objects;
		} catch (\Exception $e) {
			$this->logger->warning('Failed to retrieve objects for schema', $log + ['error' => $e->getMessage()]);
			return [];
		}
	}//end objectsOfSchema()

	/**
	 * Get the imported objects of a whole register.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService OpenRegister ObjectService.
	 * @param int $registerId AMEF register ID.
	 *
	 * @return array The objects.
	 *
	 * @throws \RuntimeException If retrieval fails.
	 */
	private function objectsOfRegister(\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService, int $registerId): array {
		try {
			return $this->searchImported(objectService: $objectService, query: ['@self' => ['register' => $registerId], '_limit' => 10000]);
		} catch (\Exception $e) {
			$this->logger->error('Failed to retrieve objects from AMEF register', ['register_id' => $registerId, 'error' => $e->getMessage()]);
			throw new \RuntimeException('Failed to retrieve objects from database: ' . $e->getMessage());
		}
	}//end objectsOfRegister()

	/**
	 * Search across organisations, keeping only GEMMA content: drawn objects stay with their organisation.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService OpenRegister ObjectService.
	 * @param array $query The search query.
	 *
	 * @return array The imported (and legacy) objects.
	 */
	private function searchImported(\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService, array $query): array {
		$found = $objectService->searchObjects(query: SearchBounds::bounded(query: $query), _rbac: false, _multitenancy: false);
		return (new ViewOrigin())->importedOnly(objects: $found);
	}//end searchImported()

	/**
	 * Serialize objects and inject the 'section' field when missing (magic table objects do not store it).
	 *
	 * @param array $objects The objects.
	 * @param string $section The section name.
	 *
	 * @return array The objects as arrays carrying a section.
	 */
	private function withSection(array $objects, string $section): array {
		return array_map(
			static function ($obj) use ($section) {
				if (is_object($obj) === true && method_exists($obj, 'jsonSerialize') === true) {
					$obj = $obj->jsonSerialize();
				}

				$obj['section'] ??= $section;
				return $obj;
			},
			$objects
		);
	}//end withSection()

	/**
	 * Add property definitions to XML.
	 *
	 * @param \SimpleXMLElement $xml The root XML element.
	 * @param array $propertyDefinitions The property definitions.
	 *
	 * @return void
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function addPropertyDefinitionsToXml(\SimpleXMLElement $xml, array $propertyDefinitions): void {
		$this->addObjectsToXml(
			xml: $xml,
			objects: $propertyDefinitions,
			folder: ['name' => 'Property Definitions', 'id' => 'folder-property-definitions', 'type' => 'other'],
			childTagName: 'propertyDefinition'
		);
	}//end addPropertyDefinitionsToXml()

	/**
	 * Complete export process: get all objects from database and render XML in one go
	 *
	 * OPTIMIZED VERSION: This method processes 8000+ objects efficiently by:
	 * 1. Single database query to get all objects
	 * 2. Single pass through objects using section property directly
	 * 3. Direct XML generation without intermediate arrays
	 * 4. No JSON serialization overhead
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService OpenRegister ObjectService.
	 * @param int $registerId AMEF register ID.
	 * @param array $schemaIdMap Schema IDs to types mapping.
	 * @param string|null $organization Organization filter.
	 *
	 * @return string Generated XML.
	 * @spec   openspec/specs/archimate-export/spec.md
	 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-002-the-check-shall-run-before-an-import-or-against-an-imported-model-without-writing
	 */
	public function exportArchiMateXml(
		\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService,
		int $registerId,
		array $schemaIdMap,
		?string $organization = null,
	): string {

		$startTime = microtime(true);
		$this->logger->info(
			'Starting OPTIMIZED ArchiMate XML export process (using section property)',
			[
				'register_id' => $registerId,
				'organization_filter' => $organization,
			]
		);

		// Step 1: Get all objects from database (queries each schema separately for magic table support).
		$objects = $this->getObjectsFromDatabase(objectService: $objectService, registerId: $registerId, schemaIdMap: $schemaIdMap);
		$dbTime = microtime(true) - $startTime;

		// Step 2: Process and generate XML in single optimized pass (no schema mapping needed).
		$xml = $this->generateXmlFromObjects(objects: $objects);

		// Step 3: Run Quality Assurance checks on generated XML.
		$this->runQualityAssuranceChecks(xmlString: $xml);

		$totalTime = microtime(true) - $startTime;

		$this->logger->info(
			'OPTIMIZED ArchiMate XML export completed',
			[
				'total_objects' => count($objects),
				'xml_length' => strlen($xml),
				'db_time_seconds' => round($dbTime, 3),
				'total_time_seconds' => round($totalTime, 3),
				'objects_per_second' => round((float) count($objects) / $totalTime, 0),
			]
		);

		return $xml;
	}//end exportArchiMateXml()

	/**
	 * Generate XML directly from objects using section-based organization
	 *
	 * ULTRA-OPTIMIZED VERSION:
	 * - Single pass to organize objects by section
	 * - Direct XML generation per section
	 * - No unnecessary loops or checks
	 *
	 * The one generation the full export and the round-trip check share. It takes
	 * the objects as stored, or as the import's conversion builds them.
	 *
	 * @param array $objects Raw objects from database, or converted from a file.
	 *
	 * @return string Generated XML.
	 *
	 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-002-the-check-shall-run-before-an-import-or-against-an-imported-model-without-writing
	 */
	public function generateXmlFromObjects(array $objects): string {
		$this->logger->info('Starting section-based XML generation from objects', ['object_count' => count($objects)]);

		['xml' => $xml, 'propertyDefinitionMap' => $propDefMap] = $this->startModelXml(objects: $objects);

		// Step 1: Organize objects by section in single pass.
		$grouped = $this->groupObjectsBySection(objects: $objects);
		$objectsBySection = $grouped['sections'];

		// Step 2: Generate XML sections directly.
		$sectionCounts = $this->addSectionsToXml(xml: $xml, objectsBySection: $objectsBySection, propDefMap: $propDefMap);

		$this->logGenerationSummary(grouped: $grouped, sectionCounts: $sectionCounts);

		return $this->formatXmlOutput(xmlString: $xml->asXML());
	}//end generateXmlFromObjects()

	/**
	 * Create the base XML with the model name and properties when the objects carry them.
	 *
	 * @param array $objects Raw objects from database, or converted from a file.
	 *
	 * @return array{xml: \SimpleXMLElement, propertyDefinitionMap: array} The document and its property definitions.
	 */
	private function startModelXml(array $objects): array {
		$modelMetadata = $this->extractModelMetadata(objects: $objects);
		$xml = $this->createCleanArchiMateXml(modelMetadata: $modelMetadata);

		// Add model name and properties if available.
		if (empty($modelMetadata) === false) {
			$this->addModelMetadataToXml(xml: $xml, modelMetadata: $modelMetadata);
		}

		return ['xml' => $xml, 'propertyDefinitionMap' => ($modelMetadata['propertyDefinitionMap'] ?? [])];
	}//end startModelXml()

	/**
	 * Log what the section-based generation produced.
	 *
	 * @param array $grouped       The result of groupObjectsBySection.
	 * @param array $sectionCounts The object count of every written section.
	 *
	 * @return void
	 */
	private function logGenerationSummary(array $grouped, array $sectionCounts): void {
		$this->logger->info(
			'Section-based XML generation completed',
			[
				'sections_found' => array_keys($grouped['sections']),
				'section_counts' => $sectionCounts,
				'unmatched_objects' => $grouped['unmatched'],
				'total_objects_processed' => (array_sum(array_map('count', $grouped['sections'])) + $grouped['unmatched']),
				'sections_with_data' => array_keys($sectionCounts),
			]
		);
	}//end logGenerationSummary()

	/**
	 * Generate the XML sections in the order the schema requires.
	 *
	 * @param \SimpleXMLElement $xml              The model XML.
	 * @param array             $objectsBySection The objects grouped per section.
	 * @param array             $propDefMap       The property definition map.
	 *
	 * @return array<string, int> The object count per generated section.
	 */
	private function addSectionsToXml(\SimpleXMLElement $xml, array $objectsBySection, array $propDefMap): array {
		$sectionCounts = [];
		$validSections = ['elements', 'relationships', 'organizations', 'property_definitions', 'views'];

		foreach ($validSections as $sectionName) {
			$sectionObjects = $this->sectionObjectsFor(objectsBySection: $objectsBySection, sectionName: $sectionName);
			if (empty($sectionObjects) === true) {
				continue;
			}

			$sectionCounts[$sectionName] = count($sectionObjects);
			$this->addSectionToXml(
				xml: $xml,
				sectionName: $sectionName,
				sectionObjects: $sectionObjects,
				propDefMap: $propDefMap
			);
		}

		return $sectionCounts;
	}//end addSectionsToXml()

	/**
	 * Generate one section: the organisation tree, or a folder with every object.
	 *
	 * @param \SimpleXMLElement $xml            The model XML.
	 * @param string            $sectionName    The section name.
	 * @param array             $sectionObjects The objects of the section.
	 * @param array             $propDefMap     The property definition map.
	 *
	 * @return void
	 */
	private function addSectionToXml(\SimpleXMLElement $xml, string $sectionName, array $sectionObjects, array $propDefMap): void {
		// Organizations are stored as a single tree object with the full hierarchy.
		if ($sectionName === 'organizations') {
			$this->addOrganizationTreeToXml(xml: $xml, sectionObjects: $sectionObjects);
			return;
		}

		$sectionFolder = $this->createSectionFolder(xml: $xml, sectionName: $sectionName);
		foreach ($sectionObjects as $object) {
			$this->addObjectDirectlyToXmlWithProperties(
				folder: $sectionFolder,
				object: $object,
				sectionName: $sectionName,
				propertyDefinitionMap: $propDefMap
			);
		}

		$this->logger->debug("Generated XML section: {$sectionName}", ['object_count' => count($sectionObjects)]);
	}//end addSectionToXml()

	/**
	 * Group the objects by their stored section, counting the ones that name none.
	 *
	 * @param array $objects Raw objects from database, or converted from a file.
	 *
	 * @return array{sections: array, unmatched: int} The objects per section and the count without one.
	 */
	private function groupObjectsBySection(array $objects): array {
		$objectsBySection = [];
		$unmatchedCount = 0;

		foreach ($objects as $object) {
			// Serialize object if needed.
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$object = $object->jsonSerialize();
			}

			$sectionName = $object['section'] ?? null;

			if (empty($sectionName) === true) {
				$unmatchedCount++;
				continue;
			}

			$objectsBySection[$sectionName][] = $object;
		}

		return ['sections' => $objectsBySection, 'unmatched' => $unmatchedCount];
	}//end groupObjectsBySection()

	/**
	 * The objects stored under one XML section, whether their section is written singular or plural.
	 *
	 * @param array  $objectsBySection The objects per stored section name.
	 * @param string $sectionName      The plural XML section name.
	 *
	 * @return array The objects of that section.
	 */
	private function sectionObjectsFor(array $objectsBySection, string $sectionName): array {
		// Map singular section names to plural for XML generation.
		$sectionMapping = [
			'element' => 'elements',
			'relationship' => 'relationships',
			'view' => 'views',
			'organization' => 'organizations',
			'property_definition' => 'property_definitions',
		];

		$sectionObjects = [];
		foreach ($objectsBySection as $dbSection => $objects) {
			if (isset($sectionMapping[$dbSection]) === true && $sectionMapping[$dbSection] === $sectionName) {
				$sectionObjects = array_merge($sectionObjects, $objects);
			}
		}

		return $sectionObjects;
	}//end sectionObjectsFor()

	/**
	 * Write the stored organizations tree as items directly under the organizations folder.
	 *
	 * @param \SimpleXMLElement $xml           The root XML element.
	 * @param array             $sectionObjects The organizations objects.
	 *
	 * @return void
	 */
	private function addOrganizationTreeToXml(\SimpleXMLElement $xml, array $sectionObjects): void {
		$orgFolder = $this->createSectionFolder(xml: $xml, sectionName: 'organizations');
		foreach ($sectionObjects as $object) {
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$object = $object->jsonSerialize();
			}

			// The xml field contains the raw organizations data with 'item' array.
			$items = ($object['xml'] ?? [])['item'] ?? null;
			if ($items === null) {
				continue;
			}

			// Ensure items is a list (could be single assoc array for one top-level folder).
			if (isset($items[0]) === false) {
				$items = [$items];
			}

			foreach ($items as $itemData) {
				if (is_array($itemData) === true) {
					$itemNode = $orgFolder->addChild('item');
					$this->addOrganizationItemToXml(itemNode: $itemNode, itemData: $itemData);
				}
			}
		}//end foreach

		$this->logger->debug(
			'Generated XML section: organizations (tree mode)',
			[
				'object_count' => count($sectionObjects),
			]
		);
	}//end addOrganizationTreeToXml()

	/**
	 * Create section element in XML (matching original ArchiMate structure).
	 *
	 * @param \SimpleXMLElement $xml The root XML element.
	 * @param string $sectionName The section name.
	 *
	 * @return \SimpleXMLElement|null The created section element.
	 */
	private function createSectionFolder(\SimpleXMLElement $xml, string $sectionName): ?\SimpleXMLElement {
		// Map our section names to proper ArchiMate XML elements.
		$sectionMapping = [
			'elements' => 'elements',
			'relationships' => 'relationships',
			'views' => 'views',
			'organizations' => 'organizations',
			'property_definitions' => 'propertyDefinitions',
		];

		$xmlElementName = $sectionMapping[$sectionName] ?? $sectionName;
		$sectionElement = $xml->addChild($xmlElementName);

		// Views need a <diagrams> wrapper element according to ArchiMate standard.
		if ($sectionName === 'views') {
			return $sectionElement->addChild('diagrams');
		}

		return $sectionElement;
	}//end createSectionFolder()

	/**
	 * Add object directly to XML with properties from root fields.
	 *
	 * @param \SimpleXMLElement $folder The folder XML element.
	 * @param array $object The object data.
	 * @param string $sectionName The section name.
	 * @param array $propertyDefinitionMap Property definition map.
	 *
	 * @return void
	 */
	private function addObjectDirectlyToXmlWithProperties(
		\SimpleXMLElement $folder,
		array $object,
		string $sectionName,
		array $propertyDefinitionMap,
	): void {
		$tagName = match ($sectionName) {
			'organizations' => 'item',
			'property_definitions' => 'propertyDefinition',
			'views' => 'view',
			'relationships' => 'relationship',
			'elements' => 'element',
			default => 'element'
		};

		$objectNode = $folder->addChild($tagName);
		// Prefer the 'xml' field (original ArchiMate structure preserved during import).
		// over cleanObjectDataForXml which loses array structure for name/documentation.
		$xmlData = null;
		if (isset($object['xml']) === true && is_array($object['xml']) === true && empty($object['xml']) === false) {
			$xmlData = $object['xml'];
			unset($xmlData['_essential_data']);
		}

		if ($xmlData === null) {
			$xmlData = $this->cleanObjectDataForXml(object: $object, propDefMap: $propertyDefinitionMap);
		}

		if (empty($xmlData) === true) {
			return;
		}

		if ($sectionName === 'views') {
			$this->addViewDataToXmlNode(viewNode: $objectNode, viewData: $xmlData);
			return;
		}

		$this->addCleanDataToXmlNode(
			node: $objectNode,
			data: $xmlData,
			sectionName: $sectionName,
			propertyDefinitionMap: $propertyDefinitionMap
		);
	}//end addObjectDirectlyToXmlWithProperties()

	/**
	 * Add view data to XML node with specialized handling for nodes and connections.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param array $viewData The view data array.
	 *
	 * @return void
	 */
	private function addViewDataToXmlNode(\SimpleXMLElement $viewNode, array $viewData): void {
		$this->addViewAttributes(viewNode: $viewNode, attributes: $viewData['_attributes'] ?? []);
		$this->addViewIdentifier(viewNode: $viewNode, viewData: $viewData);
		$this->addViewXsiType(viewNode: $viewNode, viewData: $viewData);

		// XSD-required order for ViewType (Diagram): name → documentation → properties → node → connection.
		$this->addLongTextChild(parent: $viewNode, tagName: 'name', data: $viewData['name'] ?? null);
		$this->addLongTextChild(parent: $viewNode, tagName: 'documentation', data: $viewData['documentation'] ?? null);
		if (isset($viewData['properties']) === true && is_array($viewData['properties']) === true) {
			$this->addPropertiesToXml(node: $viewNode, properties: $viewData['properties']);
		}

		$this->addDiagramNodes(viewNode: $viewNode, items: $viewData['node'] ?? null);
		$this->addDiagramConnections(viewNode: $viewNode, items: $viewData['connection'] ?? null);
	}//end addViewDataToXmlNode()

	/**
	 * Add the view's own attributes, skipping duplicates with a colon prefix.
	 *
	 * @param \SimpleXMLElement $viewNode   The view XML node.
	 * @param array             $attributes The attribute map.
	 *
	 * @return void
	 */
	private function addViewAttributes(\SimpleXMLElement $viewNode, array $attributes): void {
		foreach ($attributes as $attrKey => $attrValue) {
			if (str_starts_with($attrKey, ':') === false) {
				$this->addPossiblyNamespacedAttribute(element: $viewNode, attribute: new XmlAttribute(name: $attrKey, value: $attrValue));
			}
		}
	}//end addViewAttributes()

	/**
	 * Add the identifier attribute unless the attributes already set it.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param array             $viewData The view data array.
	 *
	 * @return void
	 */
	private function addViewIdentifier(\SimpleXMLElement $viewNode, array $viewData): void {
		$identifier = $viewData['_identifier'] ?? $viewData['identifier'] ?? null;
		if ($identifier !== null && isset($viewNode['identifier']) === false) {
			$viewNode->addAttribute('identifier', (string) $identifier);
		}
	}//end addViewIdentifier()

	/**
	 * Add the xsi:type attribute from the first type key present.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param array             $viewData The view data array.
	 *
	 * @return void
	 */
	private function addViewXsiType(\SimpleXMLElement $viewNode, array $viewData): void {
		foreach (['_xsi__type', 'xsi:type', '_xsi:type'] as $typeKey) {
			if (isset($viewData[$typeKey]) === true) {
				$xsiNs = 'http://www.w3.org/2001/XMLSchema-instance';
				$viewNode->addAttribute('xsi:type', (string) $viewData[$typeKey], $xsiNs);
				return;
			}
		}
	}//end addViewXsiType()

	/**
	 * Add the node children of a view, each filled with positioning data.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param mixed             $items    The list (or single entry) from the view data.
	 *
	 * @return void
	 */
	private function addDiagramNodes(\SimpleXMLElement $viewNode, mixed $items): void {
		foreach ($this->viewItems(items: $items) as $itemData) {
			$this->addNodeDataToXmlElement(nodeElement: $viewNode->addChild('node'), nodeData: $itemData);
		}
	}//end addDiagramNodes()

	/**
	 * Add the connection children of a view, each filled generically.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param mixed             $items    The list (or single entry) from the view data.
	 *
	 * @return void
	 */
	private function addDiagramConnections(\SimpleXMLElement $viewNode, mixed $items): void {
		foreach ($this->viewItems(items: $items) as $itemData) {
			$this->arrayToXml(data: $itemData, xml: $viewNode->addChild('connection'));
		}
	}//end addDiagramConnections()

	/**
	 * The array entries of a view's node or connection data; a single associative entry counts as a list of one.
	 *
	 * @param mixed $items The list (or single entry) from the view data.
	 *
	 * @return array<int, array> The entries that are arrays.
	 */
	private function viewItems(mixed $items): array {
		if (is_array($items) === false) {
			return [];
		}

		if ($this->isList(arr: $items) === false) {
			$items = [$items];
		}

		return array_values(array_filter($items, 'is_array'));
	}//end viewItems()

	/**
	 * Add node data to XML element with specialized handling.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return void
	 */
	private function addNodeDataToXmlElement(\SimpleXMLElement $nodeElement, array $nodeData): void {
		$addedNodeAttrs = $this->addNodePositionAttributes(nodeElement: $nodeElement, nodeData: $nodeData);

		// Also check regular attributes array.
		if (isset($nodeData['_attributes']) === true) {
			$this->addNodeExtraAttributes(
				nodeElement: $nodeElement,
				attributes: $nodeData['_attributes'],
				addedNodeAttrs: $addedNodeAttrs
			);
		}

		// XSD-required order for ViewNodeType: label → style → viewRef → node (nested).
		$this->addNodeLabel(nodeElement: $nodeElement, nodeData: $nodeData);
		$this->addNodeStyle(nodeElement: $nodeElement, nodeData: $nodeData);
		$this->addNodeViewRef(nodeElement: $nodeElement, nodeData: $nodeData);
		$this->addNestedNodes(nodeElement: $nodeElement, nodeData: $nodeData);
	}//end addNodeDataToXmlElement()

	/**
	 * Add one attribute, namespaced when its prefix resolves to a known namespace URI.
	 *
	 * @param \SimpleXMLElement $element The element receiving the attribute.
	 * @param XmlAttribute $attribute The attribute: name, possibly prefixed (xsi:type), and value.
	 *
	 * @return void
	 */
	private function addPossiblyNamespacedAttribute(\SimpleXMLElement $element, XmlAttribute $attribute): void {
		[$nsPrefix, $local] = $this->splitNamespacedKey(key: $attribute->name);
		if ($nsPrefix !== null) {
			$nsUri = $this->getNamespaceUri(xml: $element, prefix: $nsPrefix);
			if (empty($nsUri) === false) {
				$element->addAttribute($nsPrefix . ':' . $local, (string) $attribute->value, $nsUri);
				return;
			}
		}

		$element->addAttribute($attribute->name, (string) $attribute->value);
	}//end addPossiblyNamespacedAttribute()

	/**
	 * Add the positioning and identification attributes of a node.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return string[] The attribute names that were added.
	 */
	private function addNodePositionAttributes(\SimpleXMLElement $nodeElement, array $nodeData): array {
		$nodeAttributes = [
			'_identifier' => 'identifier',
			'_x' => 'x',
			'_y' => 'y',
			'_w' => 'w',
			'_h' => 'h',
			'_elementRef' => 'elementRef',
			'_xsi__type' => 'xsi:type',
		];

		$added = [];
		foreach ($nodeAttributes as $dataKey => $xmlAttr) {
			if (isset($nodeData[$dataKey]) === true) {
				$this->addPossiblyNamespacedAttribute(element: $nodeElement, attribute: new XmlAttribute(name: $xmlAttr, value: $nodeData[$dataKey]));
				$added[] = $xmlAttr;
			}
		}

		return $added;
	}//end addNodePositionAttributes()

	/**
	 * Add the remaining node attributes from the regular attributes array.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $attributes The attributes array of the node.
	 * @param string[] $addedNodeAttrs Attribute names already written.
	 *
	 * @return void
	 */
	private function addNodeExtraAttributes(\SimpleXMLElement $nodeElement, array $attributes, array $addedNodeAttrs): void {
		$knownAttrs = ['identifier', 'x', 'y', 'w', 'h', 'elementRef', 'xsi:type'];
		foreach ($attributes as $attrKey => $attrValue) {
			// Skip duplicate attributes with colon prefix, and ones already written from the direct keys.
			if (str_starts_with($attrKey, ':') === true
				|| in_array($attrKey, $knownAttrs) === true
				|| in_array($attrKey, $addedNodeAttrs) === true
			) {
				continue;
			}

			$this->addPossiblyNamespacedAttribute(element: $nodeElement, attribute: new XmlAttribute(name: $attrKey, value: $attrValue));
		}
	}//end addNodeExtraAttributes()

	/**
	 * Add the label child of a node (used in Label nodes).
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return void
	 */
	private function addNodeLabel(\SimpleXMLElement $nodeElement, array $nodeData): void {
		if (isset($nodeData['label']) === false) {
			return;
		}

		$labelData = $nodeData['label'];
		$labelElement = $nodeElement->addChild('label');
		if (is_array($labelData) === true) {
			$this->arrayToXml(data: $labelData, xml: $labelElement);
			return;
		}

		$labelElement[0] = (string)$labelData;
	}//end addNodeLabel()

	/**
	 * Add the style child of a node in StyleType order: lineColor, fillColor, font.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return void
	 */
	private function addNodeStyle(\SimpleXMLElement $nodeElement, array $nodeData): void {
		if (isset($nodeData['style']) === false || is_array($nodeData['style']) === false) {
			return;
		}

		$styleElement = $nodeElement->addChild('style');
		$styleData = $nodeData['style'];
		foreach (['lineColor', 'fillColor', 'font'] as $styleKey) {
			if (isset($styleData[$styleKey]) === true && is_array($styleData[$styleKey]) === true) {
				$child = $styleElement->addChild($styleKey);
				$this->arrayToXml(data: $styleData[$styleKey], xml: $child);
			}
		}
	}//end addNodeStyle()

	/**
	 * Add the viewRef child of a node.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return void
	 */
	private function addNodeViewRef(\SimpleXMLElement $nodeElement, array $nodeData): void {
		if (isset($nodeData['viewRef']) === true && is_array($nodeData['viewRef']) === true) {
			$vrElement = $nodeElement->addChild('viewRef');
			$this->arrayToXml(data: $nodeData['viewRef'], xml: $vrElement);
		}
	}//end addNodeViewRef()

	/**
	 * Add the nested nodes (Container/Element type) of a node.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return void
	 */
	private function addNestedNodes(\SimpleXMLElement $nodeElement, array $nodeData): void {
		if (isset($nodeData['node']) === false || is_array($nodeData['node']) === false) {
			return;
		}

		$nestedNodes = $nodeData['node'];
		if ($this->isList(arr: $nestedNodes) === false) {
			$nestedNodes = [$nestedNodes];
		}

		foreach ($nestedNodes as $nestedNodeData) {
			if (is_array($nestedNodeData) === true) {
				$nestedNodeElement = $nodeElement->addChild('node');
				$this->addNodeDataToXmlElement(nodeElement: $nestedNodeElement, nodeData: $nestedNodeData);
			}
		}
	}//end addNestedNodes()

	/**
	 * Add organization item to XML with XSD-required child order.
	 *
	 * @param \SimpleXMLElement $itemNode The item XML node.
	 * @param array $itemData The item data array.
	 *
	 * @return void
	 */
	private function addOrganizationItemToXml(\SimpleXMLElement $itemNode, array $itemData): void {
		$identifierRef = $itemData['_identifierRef'] ?? ($itemData['_attributes']['identifierRef'] ?? null);
		if ($identifierRef !== null) {
			$itemNode->addAttribute('identifierRef', (string)$identifierRef);
		}

		// XSD order: label → documentation → item.
		$this->addOrganizationLabels(itemNode: $itemNode, labels: $itemData['label'] ?? null);

		$this->addLongTextChild(parent: $itemNode, tagName: 'documentation', data: $itemData['documentation'] ?? null);

		foreach ($this->asList(value: $itemData['item'] ?? null) as $childItemData) {
			if (is_array($childItemData) === true) {
				$childNode = $itemNode->addChild('item');
				$this->addOrganizationItemToXml(itemNode: $childNode, itemData: $childItemData);
			}
		}
	}//end addOrganizationItemToXml()

	/**
	 * Add the label children of an organization item (a string, one label array or a list of either).
	 *
	 * @param \SimpleXMLElement $itemNode The item XML node.
	 * @param mixed $labels The label data as found on the item.
	 *
	 * @return void
	 */
	private function addOrganizationLabels(\SimpleXMLElement $itemNode, mixed $labels): void {
		foreach ($this->asList(value: $labels) as $labelData) {
			if (is_array($labelData) === true) {
				$labelElement = $itemNode->addChild('label');
				$this->arrayToXml(data: $labelData, xml: $labelElement);
			} elseif (is_string($labelData) === true) {
				$labelElement = $itemNode->addChild('label');
				$labelElement[0] = $labelData;
			}
		}
	}//end addOrganizationLabels()

	/**
	 * Normalise a value that may be absent, a single entry or a list into a list.
	 *
	 * @param mixed $value The value to normalise.
	 *
	 * @return array The entries (empty when the value is null).
	 */
	private function asList(mixed $value): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === true && $this->isList(arr: $value) === true) {
			return $value;
		}

		return [$value];
	}//end asList()

	/**
	 * Format XML output with proper indentation and line breaks.
	 *
	 * @param string $xmlString The raw XML string.
	 *
	 * @return string The formatted XML string.
	 */
	private function formatXmlOutput(string $xmlString): string {
		// Use DOMDocument to format the XML with proper indentation.
		$dom = new \DOMDocument('1.0', 'UTF-8');
		$dom->preserveWhiteSpace = false;
		$dom->formatOutput = true;

		// Load the XML string.
		if ($dom->loadXML($xmlString) === true) {
			return $dom->saveXML();
		}

		// If formatting fails, return original string.
		return $xmlString;
	}//end formatXmlOutput()

	/**
	 * Clean object data for XML export.
	 *
	 * @param array $object The object data to clean.
	 * @param array $propDefMap Property definition map.
	 *
	 * @return array The cleaned object data.
	 */
	private function cleanObjectDataForXml(array $object, array $propDefMap = []): array {
		// Remove our metadata fields.
		$cleanData = array_diff_key($object, array_flip(['section', 'identifier', 'model_identifier', '@self', 'extracted_at']));

		// Remove duplicate underscore fields that were created during parsing; keep the clean attribute names.
		$shadowed  = array_filter(array_keys($cleanData), fn (mixed $key): bool => $this->isParsingDuplicateKey(key: $key, data: $cleanData));
		$cleanData = array_diff_key($cleanData, array_flip($shadowed));

		// Remove flattened properties that will be reconstructed separately.
		foreach ($propDefMap as $propName) {
			unset($cleanData[$propName]);
		}

		return $cleanData;
	}//end cleanObjectDataForXml()

	/**
	 * Whether a key is a duplicate the XML parsing created: one starting with two or more
	 * underscores, or a single-underscore copy of a clean key that is also present.
	 *
	 * @param mixed $key  The key.
	 * @param array $data The object data the key is in.
	 *
	 * @return bool True when the key should be left out of the export.
	 */
	private function isParsingDuplicateKey(mixed $key, array $data): bool {
		if (is_string($key) === false || str_starts_with($key, '_') === false) {
			return false;
		}

		if (preg_match('/^_{2,}/', $key) === 1) {
			return true;
		}

		if (in_array($key, ['_attributes', '_value', '_text', '_xsi__type'], true) === true) {
			return false;
		}

		return isset($data[substr($key, 1)]);
	}//end isParsingDuplicateKey()

	/**
	 * Add clean data to XML node with proper ArchiMate structure.
	 *
	 * @param \SimpleXMLElement $node The XML node.
	 * @param array $data The data array.
	 * @param string|null $sectionName The section name.
	 * @param array $propertyDefinitionMap Property definition map.
	 *
	 * @return void
	 */
	private function addCleanDataToXmlNode(
		\SimpleXMLElement $node,
		array $data,
		?string $sectionName = null,
		array $propertyDefinitionMap = [],
	): void {
		$isPropertyDefinition = ($sectionName === 'property_definitions');
		$attributes = $this->declaredAttributes(data: $data, isPropertyDefinition: $isPropertyDefinition);
		$attributes = $this->typeKeyAttributes(
			data: $data,
			attributes: $attributes,
			isPropertyDefinition: $isPropertyDefinition
		);
		$attributes = $this->rootFieldAttributes(
			data: $data,
			attributes: $attributes,
			isPropertyDefinition: $isPropertyDefinition
		);

		foreach ($attributes as $attrName => $attrValue) {
			if ($attrName === 'xsi:type') {
				$node->addAttribute('xsi:type', $attrValue, 'http://www.w3.org/2001/XMLSchema-instance');
				continue;
			}

			$node->addAttribute($attrName, $attrValue);
		}

		$this->addCleanDataChildren(node: $node, data: $data, propertyDefinitionMap: $propertyDefinitionMap);
	}//end addCleanDataToXmlNode()

	/**
	 * Collect the identifier and the `_attributes` entries of a data array.
	 *
	 * @param array $data The data array.
	 * @param bool $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return array<string,string> The attributes to write.
	 */
	private function declaredAttributes(array $data, bool $isPropertyDefinition): array {
		$attributes = $this->identifierAttribute(data: $data);
		if (is_array($data['_attributes'] ?? null) === false) {
			return $attributes;
		}

		foreach ($data['_attributes'] as $attrKey => $attrValue) {
			$name = $this->exportedAttributeName(key: $attrKey, isPropertyDefinition: $isPropertyDefinition);
			if ($name !== null) {
				$attributes[$name] = (string)$attrValue;
			}
		}

		return $attributes;
	}//end declaredAttributes()

	/**
	 * The identifier attribute of a data array, when it has an identifier.
	 *
	 * @param array $data The data array.
	 *
	 * @return array<string,string> The identifier attribute, or none.
	 */
	private function identifierAttribute(array $data): array {
		if (isset($data['identifier']) === false) {
			return [];
		}

		return ['identifier' => (string)$data['identifier']];
	}//end identifierAttribute()

	/**
	 * The name an imported attribute is written under, or null when it is not written.
	 *
	 * Colon-prefixed duplicate keys are skipped; xsi:type and type both become `type` on a
	 * property definition and `xsi:type` elsewhere; identifier, source, target, accessType and
	 * isDirected keep their name.
	 *
	 * @param mixed $key                  The attribute key from `_attributes`.
	 * @param bool  $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return string|null The attribute name.
	 */
	private function exportedAttributeName(mixed $key, bool $isPropertyDefinition): string|null {
		if (str_starts_with($key, ':') === true) {
			return null;
		}

		if ($key === 'xsi:type' || $key === 'type') {
			return $this->typeAttributeName(isPropertyDefinition: $isPropertyDefinition);
		}

		if (in_array($key, ['identifier', 'source', 'target', 'accessType', 'isDirected']) === true) {
			return $key;
		}

		return null;
	}//end exportedAttributeName()

	/**
	 * The type attribute's name: `type` on a property definition, `xsi:type` elsewhere.
	 *
	 * @param bool $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return string The attribute name.
	 */
	private function typeAttributeName(bool $isPropertyDefinition): string {
		if ($isPropertyDefinition === true) {
			return 'type';
		}

		return 'xsi:type';
	}//end typeAttributeName()

	/**
	 * Add the first usable type key of a data array to the attributes.
	 *
	 * @param array $data The data array.
	 * @param array<string,string> $attributes Attributes collected so far.
	 * @param bool $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return array<string,string> The attributes including the type key.
	 */
	private function typeKeyAttributes(array $data, array $attributes, bool $isPropertyDefinition): array {
		$xsiTypes = ['xsi:type', 'xsi_type', '_xsi:type', '_xsi__type'];
		foreach (['xsi:type', 'xsi_type', '_xsi:type', '_xsi__type', '_type'] as $typeKey) {
			if (isset($data[$typeKey]) === false) {
				continue;
			}

			if ($typeKey === '_type' && $isPropertyDefinition === true && isset($attributes['type']) === false) {
				$attributes['type'] = (string)$data[$typeKey];
				break;
			}

			if (in_array($typeKey, $xsiTypes) === true && isset($attributes['xsi:type']) === false) {
				$attributes['xsi:type'] = (string)$data[$typeKey];
				break;
			}
		}

		return $attributes;
	}//end typeKeyAttributes()

	/**
	 * Add root-level relationship attributes of a data array that are not yet set.
	 *
	 * @param array $data The data array.
	 * @param array<string,string> $attributes Attributes collected so far.
	 * @param bool $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return array<string,string> The attributes including root fields.
	 */
	private function rootFieldAttributes(array $data, array $attributes, bool $isPropertyDefinition): array {
		foreach (['source', 'target', 'accessType', 'isDirected', 'type'] as $attrName) {
			if (isset($data[$attrName]) === false || isset($attributes[$attrName]) === true) {
				continue;
			}

			if ($attrName !== 'type') {
				$attributes[$attrName] = (string)$data[$attrName];
			} elseif ($isPropertyDefinition === true) {
				$attributes['type'] = (string)$data[$attrName];
			} elseif (isset($attributes['xsi:type']) === false) {
				$attributes['xsi:type'] = (string)$data[$attrName];
			}
		}

		return $attributes;
	}//end rootFieldAttributes()

	/**
	 * Add name, documentation and properties children in XSD-required order.
	 *
	 * @param \SimpleXMLElement $node The XML node.
	 * @param array $data The data array.
	 * @param array $propertyDefinitionMap Property definition map.
	 *
	 * @return void
	 */
	private function addCleanDataChildren(\SimpleXMLElement $node, array $data, array $propertyDefinitionMap): void {
		// NamedReferenceableType: name, documentation, properties.
		$this->addLongTextChild(parent: $node, tagName: 'name', data: $data['name'] ?? null);
		$this->addLongTextChild(parent: $node, tagName: 'documentation', data: $data['documentation'] ?? null);
		if (isset($data['properties']) === true && is_array($data['properties']) === true) {
			$this->addPropertiesToXml(node: $node, properties: $data['properties']);
		}

		// Root-field properties only when no properties were processed.
		if (empty($propertyDefinitionMap) === false && isset($data['properties']) === false) {
			$this->addPropertiesFromRootFields(node: $node, object: $data, propDefMap: $propertyDefinitionMap);
		}
	}//end addCleanDataChildren()

	/**
	 * Add properties to XML node using propertyDefinitionMap from model.
	 *
	 * @param \SimpleXMLElement $node XML node to add properties to.
	 * @param array $object The object with root-level properties.
	 * @param array $propDefMap Map of property name to ref.
	 *
	 * @return void
	 */
	private function addPropertiesFromRootFields(
		\SimpleXMLElement $node,
		array $object,
		array $propDefMap,
	): void {
		// Find all root-level fields that match a propertyDefinitionMap entry.
		$properties = [];
		foreach ($propDefMap as $propRef => $propName) {
			if (isset($object[$propName]) === true) {
				$properties[] = [
					'propertyDefinitionRef' => $propRef,
					'value' => $object[$propName],
				];
			}
		}

		if (empty($properties) === false) {
			$propertiesNode = $node->addChild('properties');
			foreach ($properties as $property) {
				$propertyNode = $propertiesNode->addChild('property');
				$propertyNode->addAttribute('propertyDefinitionRef', $property['propertyDefinitionRef']);
				$valueNode = $propertyNode->addChild('value');
				$valueNode[0] = (string)$property['value'];
			}
		}
	}//end addPropertiesFromRootFields()

	/**
	 * Add properties section to XML.
	 *
	 * @param \SimpleXMLElement $node The XML node.
	 * @param array $properties The properties array.
	 *
	 * @return void
	 */
	private function addPropertiesToXml(\SimpleXMLElement $node, array $properties): void {
		if (empty($properties) === true) {
			return;
		}

		$propertiesNode = $node->addChild('properties');
		foreach ($this->propertyList(properties: $properties) as $property) {
			if (is_array($property) === true) {
				$this->addPropertyToXml(propertiesNode: $propertiesNode, property: $property);
			}
		}
	}//end addPropertiesToXml()

	/**
	 * The list of property arrays in any of the shapes the import and the register produce.
	 *
	 * @param array $properties The properties: properties.property (one or many), a list, or a single property.
	 *
	 * @return array The properties as a list.
	 */
	private function propertyList(array $properties): array {
		// Structure from import: properties.property (single object or array).
		if (isset($properties['property']) === true) {
			$inner = $properties['property'];
			if ($this->isList(arr: $inner) === true) {
				return $inner;
			}

			return [$inner];
		}

		if ($this->isList(arr: $properties) === true) {
			return $properties;
		}

		return [$properties];
	}//end propertyList()

	/**
	 * Add one property element with its definition reference and value.
	 *
	 * @param \SimpleXMLElement $propertiesNode The properties element.
	 * @param array $property The property.
	 *
	 * @return void
	 */
	private function addPropertyToXml(\SimpleXMLElement $propertiesNode, array $property): void {
		$propertyNode = $propertiesNode->addChild('property');
		$propDefRef   = $this->propertyDefinitionRef(property: $property);
		if (empty($propDefRef) === false) {
			$propertyNode->addAttribute('propertyDefinitionRef', $propDefRef);
		}

		if (isset($property['value']) === true) {
			$this->addPropertyValue(propertyNode: $propertyNode, value: $property['value']);
		}
	}//end addPropertyToXml()

	/**
	 * The property definition reference, in any of its forms (including double underscore from the import service).
	 *
	 * @param array $property The property.
	 *
	 * @return string|null The reference, null when there is none.
	 */
	private function propertyDefinitionRef(array $property): ?string {
		foreach (['propertyDefinitionRef', '_propertyDefinitionRef', '___propertyDefinitionRef'] as $refKey) {
			if (isset($property[$refKey]) === true) {
				return (string)$property[$refKey];
			}
		}

		if (isset($property['_attributes']['propertyDefinitionRef']) === true) {
			return (string)$property['_attributes']['propertyDefinitionRef'];
		}

		return null;
	}//end propertyDefinitionRef()

	/**
	 * Add the value element of a property: a plain value, or an array with _value / value and an optional xml:lang.
	 *
	 * @param \SimpleXMLElement $propertyNode The property element.
	 * @param mixed $value The property value.
	 *
	 * @return void
	 */
	private function addPropertyValue(\SimpleXMLElement $propertyNode, mixed $value): void {
		$valueNode = $propertyNode->addChild('value');
		if (is_array($value) === false) {
			$valueNode[0] = (string)$value;
			return;
		}

		$text = $value['_value'] ?? $value['value'] ?? null;
		if ($text !== null) {
			$valueNode[0] = (string)$text;
		}

		$this->addValueLang(valueNode: $valueNode, value: $value);
	}//end addPropertyValue()

	/**
	 * Add xml:lang to a value element when present, in any of its forms (including double underscore from the import service).
	 *
	 * @param \SimpleXMLElement $valueNode The value element.
	 * @param array $value The value array.
	 *
	 * @return void
	 */
	private function addValueLang(\SimpleXMLElement $valueNode, array $value): void {
		foreach (['xml:lang', '_xml:lang', '_xml__lang', 'xml_lang'] as $longKey) {
			if (isset($value[$longKey]) === true) {
				$valueNode->addAttribute('xml:lang', $value[$longKey], 'http://www.w3.org/XML/1998/namespace');
				return;
			}
		}
	}//end addValueLang()

	/**
	 * Add a child element with text content and optional xml:lang attribute.
	 *
	 * @param \SimpleXMLElement $parent The parent XML element.
	 * @param string $tagName The tag name for the child.
	 * @param mixed $data The text data or array with _value.
	 *
	 * @return void
	 */
	private function addLongTextChild(\SimpleXMLElement $parent, string $tagName, $data): void {
		if ($data === null) {
			return;
		}

		if (is_array($data) === true) {
			$childNode = $parent->addChild($tagName);
			if (isset($data['_value']) === true) {
				$childNode[0] = (string)$data['_value'];
			}

			foreach (['xml:lang', '_xml:lang', '_xml__lang', 'xml_lang'] as $longKey) {
				if (isset($data[$longKey]) === true) {
					$childNode->addAttribute('xml:lang', $data[$longKey], 'http://www.w3.org/XML/1998/namespace');
					break;
				}
			}
		} elseif (is_string($data) === true && $data !== '') {
			$childNode = $parent->addChild($tagName);
			$childNode[0] = $data;
		}
	}//end addLangTextChild()

	/**
	 * Extract model metadata from objects.
	 *
	 * @param array $objects The objects to extract metadata from.
	 *
	 * @return array The model metadata array.
	 */
	private function extractModelMetadata(array $objects): array {
		foreach ($objects as $object) {
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$object = $object->jsonSerialize();
			}

			if (isset($object['section']) === true && $object['section'] === 'model') {
				return (array)$object;
			}
		}

		return [];
	}//end extractModelMetadata()

	/**
	 * Add model metadata (name, documentation, properties) to XML root.
	 *
	 * @param \SimpleXMLElement $xml The root XML element.
	 * @param array $modelMetadata The model metadata.
	 *
	 * @return void
	 */
	private function addModelMetadataToXml(\SimpleXMLElement $xml, array $modelMetadata): void {
		// Prefer xml field data (preserves full array structure with xml:lang from import), fall back to the flat field.
		$xmlField = $modelMetadata['xml'] ?? [];
		foreach (['name', 'documentation'] as $element) {
			$text = $xmlField[$element] ?? $modelMetadata[$element] ?? null;
			if ($text !== null) {
				$this->fillLanguageText(node: $xml->addChild($element), text: $text);
			}
		}

		$propsData = $xmlField['properties'] ?? $modelMetadata['properties'] ?? null;
		if (is_array($propsData) === true) {
			$this->addPropertiesToXml(node: $xml, properties: $propsData);
		}
	}//end addModelMetadataToXml()

	/**
	 * Fill a name or documentation node: a plain string, or an array with its _value and an
	 * optional xml:lang under one of the keys the import writes.
	 *
	 * @param \SimpleXMLElement $node The node to fill.
	 * @param mixed             $text The text: a string, or an array with _value.
	 *
	 * @return void
	 */
	private function fillLanguageText(\SimpleXMLElement $node, mixed $text): void {
		if (is_string($text) === true) {
			$text = ['_value' => $text];
		}

		if (is_array($text) === false || isset($text['_value']) === false) {
			return;
		}

		$node[0] = (string)$text['_value'];
		$language = $this->languageOf(text: $text);
		if ($language !== null) {
			$node->addAttribute('xml:lang', $language, 'http://www.w3.org/XML/1998/namespace');
		}
	}//end fillLanguageText()

	/**
	 * The xml:lang of an imported text, under the first of the keys the import writes it as.
	 *
	 * @param array $text The text array.
	 *
	 * @return mixed The language, or null when it has none.
	 */
	private function languageOf(array $text): mixed {
		foreach (['xml:lang', '_xml:lang', '_xml__lang', 'xml_lang'] as $langKey) {
			if (isset($text[$langKey]) === true) {
				return $text[$langKey];
			}
		}

		return null;
	}//end languageOf()

	/**
	 * Convert OpenRegister objects back to ArchiMate format
	 *
	 * @param array $objects OpenRegister objects from all schemas.
	 * @param array $schemaIdMap Mapping of schema IDs to schema types.
	 *
	 * @return array ArchiMate data structure.
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function convertFromOpenRegisterObjects(array $objects, array $schemaIdMap): array {
		$this->logger->info('Converting from OpenRegister objects back to ArchiMate format', ['total_objects' => count($objects)]);

		// First, organize objects by schema type based on their schema ID.
		$organizedObjects = $this->organizeObjectsBySchemaType(objects: $objects, schemaIdMap: $schemaIdMap);

		$archiMateData = [
			'model_metadata' => [],
			'elements' => [],
			'relationships' => [],
			'organizations' => [],
			'views' => [],
			'property_definitions' => [],
		];

		// Process organized objects by schema type.
		foreach ($organizedObjects as $schemaType => $schemaObjects) {
			$this->logger->debug('Processing objects for schema type', ['schema_type' => $schemaType, 'object_count' => count($schemaObjects)]);

			foreach ($schemaObjects as $object) {
				$section = $this->mapSchemaTypeToSection(schemaType: $schemaType);
				$identifier = $object['identifier'] ?? '';
				$xmlData = json_decode($object['xml_data'] ?? '{}', true);

				if ($section === 'model_metadata') {
					$archiMateData['model_metadata'] = $xmlData;
					$this->logger->debug('Added model metadata', ['identifier' => $identifier]);
					continue;
				}

				$archiMateData[$section][$identifier] = $xmlData;
				$this->logger->debug('Added section object', ['section' => $section, 'identifier' => $identifier, 'schema_type' => $schemaType]);
			}//end foreach
		}//end foreach

		// Reconstruct the proper nested XML structure for export.
		$archiMateData = $this->reconstructNestedXmlStructure(archiMateData: $archiMateData);

		$this->logger->info('Conversion completed', ['sections' => array_keys($archiMateData)]);

		return $archiMateData;
	}//end convertFromOpenRegisterObjects()

	/**
	 * Organize objects by schema type based on their schema ID
	 *
	 * @param array $objects Raw objects from database.
	 * @param array $schemaIdMap Mapping of schema IDs to schema types.
	 *
	 * @return array Objects organized by schema type.
	 */
	private function organizeObjectsBySchemaType(array $objects, array $schemaIdMap): array {
		$organizedObjects = [];

		// Organize objects by their schema.
		foreach ($objects as $object) {
			// Serialize the object if it's not already an array.
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$object = $object->jsonSerialize();
			}

			$schemaId = $object['@self']['schema'] ?? null;

			if ($schemaId !== false && isset($schemaIdMap[$schemaId]) === true) {
				$organizedObjects[$schemaIdMap[$schemaId]][] = $object;
			}
		}

		return $organizedObjects;
	}//end organizeObjectsBySchemaType()

	/**
	 * Map schema type to ArchiMate section name
	 *
	 * @param string $schemaType Schema type from AMEF config.
	 *
	 * @return string Section name for ArchiMate data structure.
	 */
	private function mapSchemaTypeToSection(string $schemaType): string {
		$mapping = [
			'model' => 'model_metadata',
			'element' => 'elements',
			'relationship' => 'relationships',
			'view' => 'views',
			'organization' => 'organizations',
			'property_definition' => 'property_definitions',
		];

		return $mapping[$schemaType] ?? $schemaType;
	}//end mapSchemaTypeToSection()

	/**
	 * Reconstruct the proper nested XML structure for export
	 *
	 * @param array $archiMateData Flattened ArchiMate data.
	 *
	 * @return array Properly nested XML structure.
	 */
	private function reconstructNestedXmlStructure(array $archiMateData): array {
		// Reconstruct views with diagrams wrapper.
		if (empty($archiMateData['views']) === false && is_array($archiMateData['views']) === true) {
			$archiMateData['views'] = [
				'diagrams' => $archiMateData['views'],
			];
		}

		// Reconstruct organizations with items wrapper.
		if (empty($archiMateData['organizations']) === false && is_array($archiMateData['organizations']) === true) {
			$archiMateData['organizations'] = [
				'item' => array_values($archiMateData['organizations']),
			];
		}

		return $archiMateData;
	}//end reconstructNestedXmlStructure()

	/**
	 * Run comprehensive Quality Assurance checks on exported XML
	 *
	 * @param string $xmlString The generated XML string.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException If any QA check fails.
	 */
	private function runQualityAssuranceChecks(string $xmlString): void {
		$this->logger->info('Running Quality Assurance checks on exported XML');

		try {
			$xml = new \SimpleXMLElement($xmlString);

			// QA Check 1: Every <element> has xsi:type and unique identifier.
			$this->validateElementsHaveTypeAndIdentifier(xml: $xml);

			// QA Check 2: Every <relationship> has xsi:type, source, target with valid references.
			$this->validateRelationshipsHaveSourceTarget(xml: $xml);

			// QA Check 3: No empty <property/> tags; all have propertyDefinitionRef and <value>.
			$this->validatePropertiesAreNotEmpty(xml: $xml);

			// QA Check 4: propid-2 exists for all elements and value === identifier.
			$this->validateObjectIdProperty(xml: $xml);

			// QA Check 5: name/documentation are trimmed and whitespace normalized.
			$this->validateTextContentNormalized(xml: $xml);

			$this->logger->info('All Quality Assurance checks passed successfully');
		} catch (\Exception $e) {
			$this->logger->error('Quality Assurance check failed: ' . $e->getMessage());
			throw new \InvalidArgumentException('Export QA validation failed: ' . $e->getMessage());
		}//end try
	}//end runQualityAssuranceChecks()

	/**
	 * Validate that every element has xsi:type and unique identifier.
	 *
	 * @param \SimpleXMLElement $xml The XML to validate.
	 *
	 * @return void
	 */
	private function validateElementsHaveTypeAndIdentifier(\SimpleXMLElement $xml): void {
		$elements = $xml->xpath('//element');
		$identifiers = [];

		foreach ($elements as $element) {
			$attributes = $element->attributes();

			// Check xsi:type exists.
			$xsiType = $element->attributes('http://www.w3.org/2001/XMLSchema-instance');
			if (isset($xsiType['type']) === false) {
				throw new \InvalidArgumentException('Element missing xsi:type: ' . (string)$attributes['identifier']);
			}

			// Check identifier exists and is unique.
			if (isset($attributes['identifier']) === false) {
				throw new \InvalidArgumentException('Element missing identifier');
			}

			$identifier = (string)$attributes['identifier'];
			if (in_array($identifier, $identifiers) === true) {
				throw new \InvalidArgumentException('Duplicate identifier found: ' . $identifier);
			}

			$identifiers[] = $identifier;
		}//end foreach

		$this->logger->debug('Validated ' . count($elements) . ' elements with unique identifiers and xsi:type');
	}//end validateElementsHaveTypeAndIdentifier()

	/**
	 * Validate that every relationship has xsi:type, source, target.
	 *
	 * @param \SimpleXMLElement $xml The XML to validate.
	 *
	 * @return void
	 */
	private function validateRelationshipsHaveSourceTarget(\SimpleXMLElement $xml): void {
		$relationships = $xml->xpath('//relationship');
		$allIdentifiers = [];

		// Collect all valid identifiers from elements and relationships.
		foreach ($xml->xpath('//*[@identifier]') as $node) {
			$allIdentifiers[] = (string)$node->attributes()['identifier'];
		}

		foreach ($relationships as $relationship) {
			$attributes = $relationship->attributes();

			// Check xsi:type exists.
			$xsiType = $relationship->attributes('http://www.w3.org/2001/XMLSchema-instance');
			if (isset($xsiType['type']) === false) {
				throw new \InvalidArgumentException('Relationship missing xsi:type: ' . (string)$attributes['identifier']);
			}

			// Check source exists and references valid identifier.
			if (isset($attributes['source']) === false) {
				throw new \InvalidArgumentException('Relationship missing source: ' . (string)$attributes['identifier']);
			}

			$source = (string)$attributes['source'];
			if (in_array($source, $allIdentifiers) === false) {
				throw new \InvalidArgumentException('Relationship source references non-existent identifier: ' . $source);
			}

			// Check target exists and references valid identifier.
			if (isset($attributes['target']) === false) {
				throw new \InvalidArgumentException('Relationship missing target: ' . (string)$attributes['identifier']);
			}

			$target = (string)$attributes['target'];
			if (in_array($target, $allIdentifiers) === false) {
				throw new \InvalidArgumentException('Relationship target references non-existent identifier: ' . $target);
			}
		}//end foreach

		$this->logger->debug('Validated ' . count($relationships) . ' relationships with valid source/target references');
	}//end validateRelationshipsHaveSourceTarget()

	/**
	 * Validate that no properties are empty.
	 *
	 * @param \SimpleXMLElement $xml The XML to validate.
	 *
	 * @return void
	 */
	private function validatePropertiesAreNotEmpty(\SimpleXMLElement $xml): void {
		$properties = $xml->xpath('//property');

		foreach ($properties as $property) {
			$attributes = $property->attributes();

			// Check propertyDefinitionRef exists.
			if (isset($attributes['propertyDefinitionRef']) === false) {
				throw new \InvalidArgumentException('Property missing propertyDefinitionRef');
			}

			// Check value element exists and has content.
			$valueElements = $property->xpath('value');
			if (empty($valueElements) === true) {
				$propRef = (string)$attributes['propertyDefinitionRef'];
				throw new \InvalidArgumentException("Property missing value element: $propRef");
			}

			$value = trim((string)$valueElements[0]);
			$propRef = (string)$attributes['propertyDefinitionRef'];
			if (empty($value) === true) {
				throw new \InvalidArgumentException("Property has empty value: $propRef");
			}
		}//end foreach

		$this->logger->debug('Validated ' . count($properties) . ' properties have propertyDefinitionRef and non-empty values');
	}//end validatePropertiesAreNotEmpty()

	/**
	 * Validate that propid-2 exists for all elements.
	 *
	 * @param \SimpleXMLElement $xml The XML to validate.
	 *
	 * @return void
	 */
	private function validateObjectIdProperty(\SimpleXMLElement $xml): void {
		$elements = $xml->xpath('//element');

		foreach ($elements as $element) {
			$identifier = (string)$element->attributes()['identifier'];

			// Find propid-2 property.
			$objectIdProps = $element->xpath('properties/property[@propertyDefinitionRef="propid-2"]');
			if (empty($objectIdProps) === true) {
				throw new \InvalidArgumentException('Element missing propid-2 property: ' . $identifier);
			}

			$valueElements = $objectIdProps[0]->xpath('value');
			if (empty($valueElements) === true) {
				throw new \InvalidArgumentException('Element propid-2 missing value: ' . $identifier);
			}

			$objectIdValue = trim((string)$valueElements[0]);
			$expectedValue = str_replace('id-', '', $identifier);
			// Remove 'id-' prefix for comparison.
			if ($objectIdValue !== $expectedValue) {
				throw new \InvalidArgumentException(
					sprintf(
						'Element propid-2 value mismatch. Expected: %s, Got: %s (Element: %s)',
						$expectedValue,
						$objectIdValue,
						$identifier
					)
				);
			}
		}//end foreach

		$this->logger->debug('Validated propid-2 property for ' . count($elements) . ' elements');
	}//end validateObjectIdProperty()

	/**
	 * Validate that name/documentation text content is normalized.
	 *
	 * @param \SimpleXMLElement $xml The XML to validate.
	 *
	 * @return void
	 */
	private function validateTextContentNormalized(\SimpleXMLElement $xml): void {
		$textElements = $xml->xpath('//name | //documentation | //value');

		foreach ($textElements as $element) {
			$content = (string)$element;
			$trimmed = trim($content);
			$normalized = preg_replace('/\s+/', ' ', $trimmed);
			// Normalize multiple whitespace to single space.
			if ($content !== $normalized) {
				$tagName = $element->getName();
				$parentId = '';
				$parentIdentifier = $element->xpath('../@identifier');
				if (is_array($parentIdentifier) === true && $parentIdentifier !== []) {
					$parentId = ' (Parent: ' . (string)$parentIdentifier[0] . ')';
				}

				throw new \InvalidArgumentException(
					sprintf(
						"Text content not normalized in <%s>%s. Expected: '%s', Got: '%s'",
						$tagName,
						$parentId,
						$normalized,
						$content
					)
				);
			}
		}//end foreach

		$this->logger->debug('Validated ' . count($textElements) . ' text elements are properly trimmed and normalized');
	}//end validateTextContentNormalized()

	// =======================================================.
	// Organization-specific ArchiMate export.
	// =======================================================.

	/**
	 * Export organization-enriched ArchiMate XML.
	 *
	 * Takes the base GEMMA model objects, adds the organization's applications
	 * as ApplicationComponent elements, creates SpecializationRelationships to
	 * referentiecomponenten, copies views with applications plotted inside, and
	 * adds SWC-specific organization folders.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService The object service.
	 * @param int $registerId AMEF register ID.
	 * @param array $schemaIdMap Schema ID to type map.
	 * @param string $orgName Organization name.
	 * @param string $orgUuid Organization UUID.
	 * @param array $gebruikData Usage objects.
	 * @param array $modulesData Module objects.
	 * @param array $deelnamesData Deelnames data.
	 * @param array $options Export options.
	 * @param array $connectionsData The connection objects, written as flows when options.connections is true (REQ-CDX-004).
	 *
	 * @return string Generated XML.
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function exportOrganizationArchiMateXml(
		\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService,
		int $registerId,
		array $schemaIdMap,
		string $orgName,
		string $orgUuid,
		array $gebruikData,
		array $modulesData,
		array $deelnamesData = [],
		array $options = [],
		array $connectionsData = [],
	): string {
		return $this->exportOrganization(
			parts: [
				'objectService'   => $objectService,
				'registerId'      => $registerId,
				'schemaIdMap'     => $schemaIdMap,
				'orgName'         => $orgName,
				'orgUuid'         => $orgUuid,
				'gebruikData'     => $gebruikData,
				'modulesData'     => $modulesData,
				'deelnamesData'   => $deelnamesData,
				'options'         => $options,
				'connectionsData' => $connectionsData,
			]
		);
	}//end exportOrganizationArchiMateXml()

	/**
	 * Application elements and specializations for the organisation's own usage.
	 *
	 * @param array $parts Keys options, gebruikData, modulesData, sourcePropDefId.
	 *
	 * @return array{0: array, 1: array} The elements and the relationships (both empty when modules are off).
	 */
	private function ownUsageElements(array $parts): array
	{
		if (($parts['options']['modules'] ?? true) !== true) {
			return [[], []];
		}

		[$moduleRefMap, $moduleNameMap] = $this->buildModuleLookupMaps(
			gebruikData: $parts['gebruikData'],
			modulesData: $parts['modulesData']
		);

		return [
			$this->generateApplicationElements(
				moduleRefMap: $moduleRefMap,
				moduleNameMap: $moduleNameMap,
				sourcePropDefId: $parts['sourcePropDefId']
			),
			$this->generateSpecializationRelationships(moduleRefMap: $moduleRefMap, sourcePropDefId: $parts['sourcePropDefId']),
		];
	}//end ownUsageElements()

	/**
	 * Application elements and specializations for the shared usage (deelnames).
	 *
	 * @param array $parts Keys options, deelnamesData, modulesData, sourcePropDefId.
	 *
	 * @return array{0: array, 1: array} The elements and the relationships (both empty when deelnames are off or empty).
	 */
	private function sharedUsageElements(array $parts): array
	{
		if (($parts['options']['deelnames'] ?? false) !== true || empty($parts['deelnamesData']) === true) {
			return [[], []];
		}

		[$deelnameRefMap, $deelnameNameMap] = $this->buildModuleLookupMaps(
			gebruikData: $parts['deelnamesData'],
			modulesData: $parts['modulesData']
		);

		return [
			$this->generateApplicationElements(
				moduleRefMap: $deelnameRefMap,
				moduleNameMap: $deelnameNameMap,
				sourcePropDefId: $parts['sourcePropDefId'],
				partnerMap: $this->buildPartnerMap(deelnamesData: $parts['deelnamesData'])
			),
			$this->generateSpecializationRelationships(
				moduleRefMap: $deelnameRefMap,
				sourcePropDefId: $parts['sourcePropDefId'],
				prefix: 'deelname'
			),
		];
	}//end sharedUsageElements()

	/**
	 * Run the organization export from the parts the public method collected.
	 *
	 * @param array $parts The export inputs, keyed as the public method's parameters.
	 *
	 * @return string Generated XML.
	 */
	private function exportOrganization(array $parts): string
	{
		$startTime = microtime(true);
		$this->lastSkippedConnections = 0;
		$this->logExportStart(parts: $parts);

		// Steps 1 and 2: the base GEMMA objects and the Bron property definition.
		$baseObjects     = $this->getObjectsFromDatabase(
			objectService: $parts['objectService'],
			registerId: $parts['registerId'],
			schemaIdMap: $parts['schemaIdMap']
		);
		$sourcePropDefId = $this->ensureSourcePropertyDefinition(baseObjects: $baseObjects);

		// Step 3: elements and relationships per usage kind.
		$usage = $this->organizationUsage(parts: $parts, sourcePropDefId: $sourcePropDefId);

		// Step 4: copy and enrich views with all elements.
		$viewCopies = $this->viewCopiesFor(parts: $parts, baseObjects: $baseObjects, usage: $usage, sourcePropDefId: $sourcePropDefId);

		// Step 4b: the organisation's connections as flows (REQ-CDX-004), in the model only.
		$flows = $this->connectionFlowsFor(parts: $parts, baseObjects: $baseObjects, appElements: $usage['appElements'], sourcePropDefId: $sourcePropDefId);

		// Step 5: SWC organization folders with typed structure.
		$swcFolders = $this->swcFoldersFor(usage: $usage, viewCopies: $viewCopies);

		// Step 6: assemble into XML.
		$xml = $this->assembleOrganizationXml(parts: [
			'baseObjects'     => $baseObjects,
			'orgName'         => $parts['orgName'],
			'appElements'     => $usage['appElements'],
			'relationships'   => array_merge($usage['relationships'], $flows),
			'viewCopies'      => $viewCopies,
			'swcFolders'      => $swcFolders,
			'sourcePropDefId' => $sourcePropDefId,
		]);

		$this->logExportDone(orgName: $parts['orgName'], usage: $usage, viewCopies: $viewCopies, startTime: $startTime);

		return $xml;
	}//end exportOrganization()

	/**
	 * The base views copied for the organisation and enriched with all its elements.
	 *
	 * @param array  $parts           The export inputs.
	 * @param array  $baseObjects     The base GEMMA objects.
	 * @param array  $usage           The organisation's elements and relationships per usage kind.
	 * @param string $sourcePropDefId The Bron property definition id.
	 *
	 * @return array The view copies.
	 */
	private function viewCopiesFor(array $parts, array $baseObjects, array $usage, string $sourcePropDefId): array
	{
		return $this->copyAndEnrichViews(parts: [
			'baseObjects'     => $baseObjects,
			'orgName'         => $parts['orgName'],
			'appElements'     => $usage['appElements'],
			'relationships'   => $usage['relationships'],
			'sourcePropDefId' => $sourcePropDefId,
		]);
	}//end viewCopiesFor()

	/**
	 * The SWC organization folders with their typed structure.
	 *
	 * @param array $usage      The organisation's elements and relationships per usage kind.
	 * @param array $viewCopies The enriched view copies.
	 *
	 * @return array The folders.
	 */
	private function swcFoldersFor(array $usage, array $viewCopies): array
	{
		return $this->buildSwcOrganizationFolders(parts: [
			'gebruiktAppElements'  => $usage['gebruiktAppElements'],
			'deelnamesAppElements' => $usage['deelnamesAppElements'],
			'relationships'        => $usage['relationships'],
			'viewCopies'           => $viewCopies,
		]);
	}//end swcFoldersFor()

	/**
	 * Log the counts an organization export starts from.
	 *
	 * @param array $parts The export inputs.
	 *
	 * @return void
	 */
	private function logExportStart(array $parts): void
	{
		$this->logger->info(
			'Starting organization ArchiMate export',
			[
				'organization' => $parts['orgName'],
				'gebruik_count' => count($parts['gebruikData']),
				'modules_count' => count($parts['modulesData']),
				'deelnames_count' => count($parts['deelnamesData']),
				'options' => $parts['options'],
			]
		);
	}//end logExportStart()

	/**
	 * Build the own-usage and shared-usage elements and relationships.
	 *
	 * @param array  $parts           The export inputs.
	 * @param string $sourcePropDefId The Bron property definition id.
	 *
	 * @return array The per-kind elements plus the merged appElements and relationships.
	 */
	private function organizationUsage(array $parts, string $sourcePropDefId): array
	{
		$shared = ['options' => $parts['options'], 'modulesData' => $parts['modulesData'], 'sourcePropDefId' => $sourcePropDefId];

		[$gebruiktAppElements, $gebruiktRelationships] = $this->ownUsageElements(parts: $shared + ['gebruikData' => $parts['gebruikData']]);
		[$deelnamesAppElements, $deelnamesRelationships] = $this->sharedUsageElements(parts: $shared + ['deelnamesData' => $parts['deelnamesData']]);

		return [
			'gebruiktAppElements'  => $gebruiktAppElements,
			'deelnamesAppElements' => $deelnamesAppElements,
			'appElements'          => array_merge($gebruiktAppElements, $deelnamesAppElements),
			'relationships'        => array_merge($gebruiktRelationships, $deelnamesRelationships),
		];
	}//end organizationUsage()

	/**
	 * The organisation's connections as flow relationships, when the export asks for them.
	 *
	 * @param array  $parts           The export inputs.
	 * @param array  $baseObjects     The base GEMMA objects.
	 * @param array  $appElements     The application elements.
	 * @param string $sourcePropDefId The Bron property definition id.
	 *
	 * @return array The flow relationships.
	 */
	private function connectionFlowsFor(array $parts, array $baseObjects, array $appElements, string $sourcePropDefId): array
	{
		if (($parts['options']['connections'] ?? false) !== true) {
			return [];
		}

		$written = (new ConnectionFlows())->flows(
			connections: $parts['connectionsData'],
			elements: array_merge(self::elementIdentifiers(baseObjects: $baseObjects), self::applicationIdentifiers(appElements: $appElements)),
			sourcePropDefId: $sourcePropDefId
		);
		$this->lastSkippedConnections = $written['skipped'];

		return $written['relationships'];
	}//end connectionFlowsFor()

	/**
	 * Log the result of an organization export.
	 *
	 * @param string $orgName    The organization name.
	 * @param array  $usage      The result of organizationUsage().
	 * @param array  $viewCopies The enriched view copies.
	 * @param float  $startTime  The microtime the export started.
	 *
	 * @return void
	 */
	private function logExportDone(string $orgName, array $usage, array $viewCopies, float $startTime): void
	{
		$this->logger->info(
			'Organization ArchiMate export completed',
			[
				'organization' => $orgName,
				'gebruikt_elements' => count($usage['gebruiktAppElements']),
				'deelnames_elements' => count($usage['deelnamesAppElements']),
				'relationships' => count($usage['relationships']),
				'view_copies' => count($viewCopies),
				'total_time_seconds' => round(microtime(true) - $startTime, 3),
			]
		);
	}//end logExportDone()

	/**
	 * Build lookup maps from gebruik and modules data.
	 *
	 * @param array $gebruikData The gebruik data.
	 * @param array $modulesData The modules data.
	 *
	 * @return array Array of [moduleRefMap, moduleNameMap].
	 */
	private function buildModuleLookupMaps(array $gebruikData, array $modulesData): array {
		// Refs: module id to reference component identifiers; names: module id to name.
		$maps = ['refs' => [], 'names' => $this->moduleNames(modulesData: $modulesData)];
		foreach ($gebruikData as $usage) {
			$this->addUsageToLookupMaps(maps: $maps, usage: $this->serialised(object: $usage));
		}

		$this->logger->debug(
			'Module lookup maps built',
			['modules_with_refs' => count($maps['refs']), 'modules_with_names' => count($maps['names'])]
		);

		return [$maps['refs'], $maps['names']];
	}//end buildModuleLookupMaps()

	/**
	 * Module id to name, for the modules that have both.
	 *
	 * @param array $modulesData The modules data.
	 *
	 * @return array<string|int, string> The names.
	 */
	private function moduleNames(array $modulesData): array {
		$names = [];
		foreach ($modulesData as $module) {
			$module = $this->serialised(object: $module);
			$id     = $module['id'] ?? $module['@self']['id'] ?? null;
			$name   = $module['name'] ?? $module['@self']['name'] ?? null;
			if ($id !== null && $name !== null) {
				$names[$id] = $name;
			}
		}

		return $names;
	}//end moduleNames()

	/**
	 * Add one gebruik to the lookup maps: its module's name when not yet known, and the
	 * reference components it is used for, each once.
	 *
	 * @param array $maps  Keyed by refs and names, the maps being built.
	 * @param mixed $usage The serialised gebruik.
	 *
	 * @return void
	 */
	private function addUsageToLookupMaps(array &$maps, mixed $usage): void {
		$moduleId = $usage['module'] ?? null;
		if ($moduleId === null) {
			return;
		}

		$maps['names'][$moduleId] ??= ($usage['moduleName'] ?? $usage['@self']['name'] ?? 'Module');

		$identifiers = $this->referenceComponentIdentifiers(refComps: $usage['usedForReferenceComponents'] ?? []);
		if ($identifiers !== []) {
			$maps['refs'][$moduleId] = array_values(array_unique(array_merge((array) ($maps['refs'][$moduleId] ?? []), $identifiers)));
		}
	}//end addUsageToLookupMaps()

	/**
	 * The ArchiMate identifiers (id-{uuid}) of a gebruik's reference components.
	 *
	 * @param mixed $refComps The usedForReferenceComponents value: UUIDs or objects with an id or uuid.
	 *
	 * @return list<string> The identifiers, in order; none when the value is not a list.
	 */
	private function referenceComponentIdentifiers(mixed $refComps): array {
		if (is_array($refComps) === false) {
			return [];
		}

		$identifiers = [];
		foreach ($refComps as $refComp) {
			$uuid = $this->referenceComponentUuid(refComp: $refComp);
			if ($uuid !== null) {
				$identifiers[] = 'id-' . $uuid;
			}
		}

		return $identifiers;
	}//end referenceComponentIdentifiers()

	/**
	 * A reference component's UUID: the string itself, else its id or uuid.
	 *
	 * @param mixed $refComp A UUID or an object with an id or uuid.
	 *
	 * @return mixed The UUID, or null when it has none.
	 */
	private function referenceComponentUuid(mixed $refComp): mixed {
		if (is_string($refComp) === true) {
			return $refComp;
		}

		return ($refComp['id'] ?? $refComp['uuid'] ?? null);
	}//end referenceComponentUuid()

	/**
	 * The names of the partners that share each module, from deelname gebruik.
	 *
	 * The partner is the organisation that owns the gebruik: its consumer's
	 * name, or the `_sourceOrganization` the view enrichment attaches.
	 *
	 * @param array $deelnamesData The deelname gebruik objects.
	 *
	 * @return array<string, list<string>> Module ID to partner names, in first-seen order.
	 * @spec   openspec/changes/archive/2026-11-28-architecture-shared-usage-on-views
	 */
	private function buildPartnerMap(array $deelnamesData): array {
		$partnerMap = [];
		foreach ($deelnamesData as $usage) {
			[$moduleId, $partner] = $this->modulePartner(usage: $this->serialised(object: $usage));
			if ($partner === null) {
				continue;
			}

			$partnerMap[$moduleId] ??= [];
			if (in_array($partner, $partnerMap[$moduleId], true) === false) {
				$partnerMap[$moduleId][] = $partner;
			}
		}

		return $partnerMap;
	}//end buildPartnerMap()

	/**
	 * The module and partner name of one deelname gebruik.
	 *
	 * @param mixed $usage The serialised deelname gebruik.
	 *
	 * @return array{0: string|int|null, 1: string|null} The module id and the partner, both null when either is missing.
	 */
	private function modulePartner(mixed $usage): array {
		if (is_array($usage) === false) {
			return [null, null];
		}

		$moduleId = $usage['module'] ?? null;
		$partner  = $this->partnerName(usage: $usage);
		if ((is_string($moduleId) === false && is_int($moduleId) === false) || $partner === null) {
			return [null, null];
		}

		return [$moduleId, $partner];
	}//end modulePartner()

	/**
	 * The partner that owns a deelname gebruik: the source organisation the view enrichment
	 * attaches, else its consumer's name.
	 *
	 * @param array $usage The deelname gebruik.
	 *
	 * @return string|null The partner name, or null when it has none.
	 */
	private function partnerName(array $usage): ?string {
		$partner = $usage['_sourceOrganization'] ?? null;
		if (empty($partner) === true) {
			$partner = $this->consumerName(usage: $usage);
		}

		if (is_string($partner) === false || $partner === '') {
			return null;
		}

		return $partner;
	}//end partnerName()

	/**
	 * The name of a deelname gebruik's consumer, or null when it has no consumer object.
	 *
	 * @param array $usage The deelname gebruik.
	 *
	 * @return mixed The consumer's name as stored.
	 */
	private function consumerName(array $usage): mixed {
		if (is_array($usage['consumer'] ?? null) === false) {
			return null;
		}

		return ($usage['consumer']['name'] ?? null);
	}//end consumerName()

	/**
	 * Check if a Bron property definition exists in base objects, add one if not.
	 *
	 * @param array $baseObjects The base objects to check.
	 *
	 * @return string The propertyDefinition identifier for Bron.
	 */
	private function ensureSourcePropertyDefinition(array &$baseObjects): string {
		$sourceId = 'id-swc-propdef-bron';

		// Check if "Bron" already exists.
		foreach ($baseObjects as $obj) {
			if (is_object($obj) === true && method_exists($obj, 'jsonSerialize') === true) {
				$obj = $obj->jsonSerialize();
			}

			$section = $obj['section'] ?? '';
			if ($section === 'property_definition') {
				$xml = $obj['xml'] ?? [];
				$name = $xml['name']['_value'] ?? $xml['name'] ?? null;
				if ($name === 'Bron') {
					$existingId = $xml['_identifier'] ?? $obj['identifier'] ?? null;
					if (empty($existingId) === false) {
						$this->logger->debug('Found existing Bron property definition', ['id' => $existingId]);
						return $existingId;
					}
				}
			}
		}

		$this->logger->debug('Bron property definition not found, will create', ['id' => $sourceId]);
		return $sourceId;
	}//end ensureBronPropertyDefinition()

	/**
	 * How many connections the last organisation export skipped: an end was not in the model.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/archive/2026-11-25-connections-diagram-and-graph-export/specs/connection-diagram-and-export/spec.md#requirement-req-cdx-004-the-organisation-archimate-export-can-carry-the-organisations-connections
	 */
	public function lastSkippedConnections(): int {
		return $this->lastSkippedConnections;
	}//end lastSkippedConnections()

	/**
	 * The element identifier of every base element, by its object id: the national provisions a connection can target.
	 *
	 * @param array<int, mixed> $baseObjects The base AMEF objects.
	 *
	 * @return array<string, string> Identifiers by object id.
	 */
	private static function elementIdentifiers(array $baseObjects): array {
		$identifiers = [];
		foreach ($baseObjects as $object) {
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$object = $object->jsonSerialize();
			}

			$objectId = (string)($object['id'] ?? $object['@self']['id'] ?? '');
			$identifier = (string)($object['xml']['_identifier'] ?? $object['identifier'] ?? '');
			if (($object['section'] ?? '') === 'element' && $objectId !== '' && $identifier !== '') {
				$identifiers[$objectId] = $identifier;
			}
		}

		return $identifiers;
	}//end elementIdentifiers()

	/**
	 * The element identifier of every exported application, by module id; the first one wins.
	 *
	 * @param array<int, array<string, mixed>> $appElements The generated application elements.
	 *
	 * @return array<string, string> Identifiers by module id.
	 */
	private static function applicationIdentifiers(array $appElements): array {
		$identifiers = [];
		foreach ($appElements as $element) {
			$moduleId = (string)($element['moduleId'] ?? '');
			if ($moduleId !== '' && isset($identifiers[$moduleId]) === false) {
				$identifiers[$moduleId] = $element['identifier'];
			}
		}

		return $identifiers;
	}//end applicationIdentifiers()

	/**
	 * Generate ApplicationComponent element arrays for each module.
	 *
	 * @param array $moduleRefMap Module to ref component ID map.
	 * @param array $moduleNameMap Module to name map.
	 * @param string $sourcePropDefId Bron property definition ID.
	 * @param array<string, array<int, string>>|null $partnerMap Null for the organisation's own applications; for
	 *                                                          deelnames (shared) the module ID to the names of
	 *                                                          the partners sharing it.
	 *
	 * @return array Array of element data arrays ready for XML generation.
	 */
	private function generateApplicationElements(
		array $moduleRefMap,
		array $moduleNameMap,
		string $sourcePropDefId,
		?array $partnerMap=null,
	): array {
		$elements = [];
		$kind     = 'own';
		$prefix   = '';
		$idPrefix = 'id-swc-app-';
		if ($partnerMap !== null) {
			$kind     = 'shared';
			$prefix   = 'deelname';
			$idPrefix = $prefix . '-app-';
		}

		foreach ($moduleRefMap as $moduleId => $refCompIds) {
			$appIdentifier = $idPrefix . $moduleId;
			$name = $moduleNameMap[$moduleId] ?? 'Module';

			$partner = null;
			if ($kind === 'shared' && empty($partnerMap[$moduleId]) === false) {
				$partner = implode(', ', $partnerMap[$moduleId]);
			}

			$elements[] = [
				'identifier' => $appIdentifier,
				'name' => $name,
				'xsi_type' => 'ApplicationComponent',
				'bronPropDefId' => $sourcePropDefId,
				'moduleId' => $moduleId,
				'kind' => $kind,
				'partner' => $partner,
			];
		}

		$this->logger->debug('Generated application elements', ['count' => count($elements), 'prefix' => $prefix]);
		return $elements;
	}//end generateApplicationElements()

	/**
	 * Generate SpecializationRelationship arrays for module to refcomp mappings.
	 *
	 * @param array $moduleRefMap Module to ref component ID map.
	 * @param string $sourcePropDefId Bron property definition ID.
	 * @param string $prefix Optional prefix for IDs.
	 *
	 * @return array Array of relationship data arrays.
	 */
	private function generateSpecializationRelationships(
		array $moduleRefMap,
		string $sourcePropDefId,
		string $prefix = '',
	): array {
		$relationships = [];
		$appIdPrefix = 'id-swc-app-';
		if ($prefix !== '') {
			$appIdPrefix = $prefix . '-app-';
		}

		$relIdPrefix = 'id-swc-rel-';
		if ($prefix !== '') {
			$relIdPrefix = $prefix . '-rel-';
		}

		foreach ($moduleRefMap as $moduleId => $refCompIds) {
			$appIdentifier = $appIdPrefix . $moduleId;

			foreach ($refCompIds as $refCompIdentifier) {
				$relIdentifier = $relIdPrefix . $moduleId . '-' . str_replace('id-', '', $refCompIdentifier);

				$relationships[] = [
					'identifier' => $relIdentifier,
					'xsi_type' => 'SpecializationRelationship',
					'source' => $appIdentifier,
					'target' => $refCompIdentifier,
					'bronPropDefId' => $sourcePropDefId,
				];
			}
		}

		$this->logger->debug('Generated specialization relationships', ['count' => count($relationships), 'prefix' => $prefix]);
		return $relationships;
	}//end generateSpecializationRelationships()

	/**
	 * Copy qualifying views and inject application nodes.
	 *
	 * @param array $parts Keyed by baseObjects, orgName, appElements, relationships, sourcePropDefId: The base objects from database;
	 *                     The organization name; Application elements; Relationship data; Bron property definition ID.
	 *
	 * @return array Array of enriched view data arrays.
	 */
	private function copyAndEnrichViews(array $parts): array {
		$viewCopies = [];

		// Build a reverse lookup: refCompIdentifier => [(appIdentifier, relIdentifier, moduleName)].
		// Derived from the actual generated elements and relationships (handles all prefixes).
		$refCompApps = $this->buildRefCompApps(appElements: $parts['appElements'], relationships: $parts['relationships']);

		// Iterate view objects.
		foreach ($parts['baseObjects'] as $obj) {
			if (is_object($obj) === true && method_exists($obj, 'jsonSerialize') === true) {
				$obj = $obj->jsonSerialize();
			}

			$section = $obj['section'] ?? '';
			if ($section !== 'view') {
				continue;
			}

			$xmlData = $obj['xml'] ?? [];
			if (empty($xmlData) === true) {
				continue;
			}

			$originalIdentifier = $xmlData['_identifier'] ?? $obj['identifier'] ?? null;
			if ($originalIdentifier === null) {
				continue;
			}

			// Deep-copy the view XML.
			$viewCopy = json_decode(json_encode($xmlData), true);

			// Assign new identifier.
			$newIdentifier = 'id-swc-view-' . str_replace('id-', '', $originalIdentifier);
			$viewCopy['_identifier'] = $newIdentifier;
			if (isset($viewCopy['_attributes']['identifier']) === true) {
				$viewCopy['_attributes']['identifier'] = $newIdentifier;
			}

			// Rename view: use Titel view SWC property or fallback to original name.
			$viewName = $this->getViewSwcTitle(viewData: $viewCopy) ?? $this->getViewName(viewData: $viewCopy);
			$viewCopy['name'] = ['_value' => $viewName . ' ' . $parts['orgName']];

			// Add Bron property to view.
			$viewCopy = $this->addSourceProperty(data: $viewCopy, sourcePropDefId: $parts['sourcePropDefId']);

			// Inject application nodes and connections.
			$viewCopy = $this->injectApplicationNodesInView(viewData: $viewCopy, refCompApps: $refCompApps);

			$viewCopies[] = [
				'identifier' => $newIdentifier,
				'xml' => $viewCopy,
				'section' => 'view',
			];
		}//end foreach

		$this->logger->debug('Copied and enriched views', ['count' => count($viewCopies)]);
		return $viewCopies;
	}//end copyAndEnrichViews()

	/**
	 * The applications to nest per reference component, each with its kind.
	 *
	 * Every entry carries `kind` (own or shared) and `partner` (the partners'
	 * names for a shared one, else null). An application both owned and
	 * shared for the same reference component is listed once, as own.
	 *
	 * @param array $appElements Application elements.
	 * @param array $relationships Relationship data.
	 *
	 * @return array Reference component identifier to its application entries.
	 * @spec   openspec/changes/archive/2026-11-28-architecture-shared-usage-on-views
	 */
	private function buildRefCompApps(array $appElements, array $relationships): array {
		$elementMap  = $this->elementsByIdentifier(appElements: $appElements);
		$ownModules  = $this->ownModulesByRefComp(relationships: $relationships, elementMap: $elementMap);
		$refCompApps = [];
		foreach ($relationships as $rel) {
			$element = $elementMap[$rel['source']] ?? [];
			if ($this->isSharedCopyOfOwn(element: $element, ownModules: ($ownModules[$rel['target']] ?? [])) === true) {
				continue;
			}

			$refCompApps[$rel['target']][] = $this->refCompAppEntry(rel: $rel, element: $element);
		}

		return $refCompApps;
	}//end buildRefCompApps()

	/**
	 * The application elements by their identifier.
	 *
	 * @param array $appElements Application elements.
	 *
	 * @return array<string, array> The elements.
	 */
	private function elementsByIdentifier(array $appElements): array {
		$elementMap = [];
		foreach ($appElements as $el) {
			$elementMap[$el['identifier']] = $el;
		}

		return $elementMap;
	}//end elementsByIdentifier()

	/**
	 * The modules each reference component has as an own application.
	 *
	 * @param array $relationships Relationship data, from application to reference component.
	 * @param array $elementMap    The application elements by identifier.
	 *
	 * @return array<string, array<string, true>> Reference component identifier to its own module ids.
	 */
	private function ownModulesByRefComp(array $relationships, array $elementMap): array {
		$ownModules = [];
		foreach ($relationships as $rel) {
			$element = $elementMap[$rel['source']] ?? [];
			if (($element['kind'] ?? 'own') === 'own' && isset($element['moduleId']) === true) {
				$ownModules[$rel['target']][(string)$element['moduleId']] = true;
			}
		}

		return $ownModules;
	}//end ownModulesByRefComp()

	/**
	 * Whether an application is shared for a module the reference component already has as its own.
	 *
	 * @param array $element    The application element.
	 * @param array $ownModules The reference component's own module ids.
	 *
	 * @return bool True when the shared entry is left out in favour of the own one.
	 */
	private function isSharedCopyOfOwn(array $element, array $ownModules): bool {
		$moduleId = $element['moduleId'] ?? null;
		return ($element['kind'] ?? 'own') === 'shared' && $moduleId !== null && isset($ownModules[(string)$moduleId]) === true;
	}//end isSharedCopyOfOwn()

	/**
	 * One application entry of a reference component.
	 *
	 * @param array $rel     The relationship from the application to the reference component.
	 * @param array $element The application element.
	 *
	 * @return array{appIdentifier: string, relIdentifier: string, name: string, kind: string, partner: mixed} The entry.
	 */
	private function refCompAppEntry(array $rel, array $element): array {
		return [
			'appIdentifier' => $rel['source'],
			'relIdentifier' => $rel['identifier'],
			'name' => $element['name'] ?? 'Module',
			'kind' => ($element['kind'] ?? 'own'),
			'partner' => $element['partner'] ?? null,
		];
	}//end refCompAppEntry()

	/**
	 * Extract "Titel view SWC" property value from view XML data.
	 *
	 * @param array $viewData The view data array.
	 *
	 * @return string|null The SWC title, or null if not found.
	 */
	private function getViewSwcTitle(array $viewData): ?string {
		$properties = $viewData['properties']['property'] ?? $viewData['properties'] ?? [];
		if (is_array($properties) === false) {
			return null;
		}

		// Normalize to list.
		if (isset($properties['_propertyDefinitionRef']) === true) {
			$properties = [$properties];
		}

		$value = $this->propertyValue(prop: ($this->firstSwcTitleProperty(properties: $properties) ?? []));
		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end getViewSwcTitle()

	/**
	 * The first property whose name contains "Titel view SWC" and that has a value.
	 *
	 * @param array $properties The view's properties.
	 *
	 * @return array|null The property, or null when there is none.
	 */
	private function firstSwcTitleProperty(array $properties): array|null {
		foreach ($properties as $prop) {
			if (is_array($prop) === false) {
				continue;
			}

			if ($this->isSwcTitleName(name: ($prop['_name'] ?? $prop['name'] ?? '')) === true && $this->propertyValue(prop: $prop) !== null) {
				return $prop;
			}
		}

		return null;
	}//end firstSwcTitleProperty()

	/**
	 * Whether a property name contains "Titel view SWC", in any case.
	 *
	 * @param mixed $name The property's name.
	 *
	 * @return bool True for the SWC title property.
	 */
	private function isSwcTitleName(mixed $name): bool {
		return is_string($name) === true && stripos($name, 'Titel view SWC') !== false;
	}//end isSwcTitleName()

	/**
	 * A property's value: its value's `_value`, else its value as stored.
	 *
	 * @param array $prop The property.
	 *
	 * @return mixed The value, or null when it has none.
	 */
	private function propertyValue(array $prop): mixed {
		return ($prop['value']['_value'] ?? $prop['value'] ?? null);
	}//end propertyValue()

	/**
	 * Extract view name from view XML data.
	 *
	 * @param array $viewData The view data array.
	 *
	 * @return string The view name.
	 */
	private function getViewName(array $viewData): string {
		if (isset($viewData['name']['_value']) === true) {
			return $viewData['name']['_value'];
		}

		if (isset($viewData['name']) === true && is_string($viewData['name']) === true) {
			return $viewData['name'];
		}

		return 'View';
	}//end getViewName()

	/**
	 * Add Bron=Stackiq property to an XML data array.
	 *
	 * @param array $data The data array.
	 * @param string $sourcePropDefId The Bron property definition ID.
	 *
	 * @return array The updated data array.
	 */
	private function addSourceProperty(array $data, string $sourcePropDefId): array {
		$sourceProp = [
			'_propertyDefinitionRef' => $sourcePropDefId,
			'value' => ['_value' => 'Stackiq'],
		];

		$existing = ($data['properties']['property'] ?? []);
		if (isset($existing['_propertyDefinitionRef']) === true) {
			// Single property, convert to list.
			$existing = [$existing];
		}

		$existing[] = $sourceProp;
		$data['properties']['property'] = $existing;

		return $data;
	}//end addBronProperty()

	/**
	 * Walk the view node tree and inject application child nodes.
	 *
	 * @param array $viewData The view data array.
	 * @param array $refCompApps The ref component apps map.
	 *
	 * @return array The updated view data.
	 */
	private function injectApplicationNodesInView(array $viewData, array $refCompApps): array {
		// Inject into top-level nodes.
		if (isset($viewData['node']) === true && is_array($viewData['node']) === true) {
			$nodes = $viewData['node'];
			if ($this->isList(arr: $nodes) === false) {
				$nodes = [$nodes];
			}

			$newConnections = [];
			$viewData['node'] = $this->processNodesForInjection(
				nodes: $nodes,
				refCompApps: $refCompApps,
				newConnections: $newConnections
			);

			// Add connections to the view.
			if (empty($newConnections) === false) {
				if (isset($viewData['connection']) === false) {
					$viewData['connection'] = [];
				} elseif ($this->isList(arr: $viewData['connection']) === false) {
					$viewData['connection'] = [$viewData['connection']];
				}

				foreach ($newConnections as $conn) {
					$viewData['connection'][] = $conn;
				}
			}
		}//end if

		return $viewData;
	}//end injectApplicationNodesInView()

	/**
	 * Recursively process nodes, injecting application child nodes.
	 *
	 * @param array $nodes The nodes to process.
	 * @param array $refCompApps The ref component apps map.
	 * @param array $newConnections Accumulator for new connections.
	 *
	 * @return array The processed nodes.
	 */
	private function processNodesForInjection(array $nodes, array $refCompApps, array &$newConnections): array {
		foreach ($nodes as &$node) {
			if (is_array($node) === true) {
				$newConnections = [...$newConnections, ...$this->injectIntoNode(node: $node, refCompApps: $refCompApps)];
			}
		}

		unset($node);

		return $nodes;
	}//end processNodesForInjection()

	/**
	 * Inject the applications into one view node and, recursively, into its children.
	 *
	 * @param array $node        The view node, changed in place.
	 * @param array $refCompApps The ref component apps map.
	 *
	 * @return list<array> The new connections: the node's own first, then its children's.
	 */
	private function injectIntoNode(array &$node, array $refCompApps): array {
		$connections = [];
		$apps        = $this->applicationsForNode(node: $node, refCompApps: $refCompApps);
		if ($apps !== null) {
			$connections = $this->injectApplications(node: $node, apps: $apps);
		}

		if (is_array($node['node'] ?? null) === true) {
			$node['node'] = $this->processNodesForInjection(nodes: $this->childNodeList(node: $node), refCompApps: $refCompApps, newConnections: $connections);
		}

		return $connections;
	}//end injectIntoNode()

	/**
	 * The applications to nest in a view node, or null when its element is not a reference component with applications.
	 *
	 * @param array $node        The view node.
	 * @param array $refCompApps The ref component apps map.
	 *
	 * @return array|null The applications.
	 */
	private function applicationsForNode(array $node, array $refCompApps): array|null {
		$elementRef = $node['_elementRef'] ?? $node['_attributes']['elementRef'] ?? null;
		if ($elementRef === null || isset($refCompApps[$elementRef]) === false) {
			return null;
		}

		return $refCompApps[$elementRef];
	}//end applicationsForNode()

	/**
	 * A node's children as a list: none when it has no `node` entry, one when it has a single child.
	 *
	 * @param array $node The view node.
	 *
	 * @return array The child nodes.
	 */
	private function childNodeList(array $node): array {
		if (isset($node['node']) === false) {
			return [];
		}

		if ($this->isList(arr: $node['node']) === false) {
			return [$node['node']];
		}

		return $node['node'];
	}//end childNodeList()

	/**
	 * Nest one child node per application in a reference component node, stacked below the
	 * children it already has, and answer a connection from each to the node.
	 *
	 * @param array $node The reference component's view node, changed in place.
	 * @param array $apps The applications, each with appIdentifier, relIdentifier and kind.
	 *
	 * @return list<array> The new connections; none when the node has no identifier.
	 */
	private function injectApplications(array &$node, array $apps): array {
		$parentIdentifier = $node['_identifier'] ?? $node['_attributes']['identifier'] ?? null;
		$placement        = $this->applicationPlacement(node: $node);
		$node['node']     = $this->childNodeList(node: $node);
		$first            = count($node['node']);
		$connections      = [];
		foreach ($apps as $index => $app) {
			$child          = $this->applicationChildNode(app: $app, placement: $placement + ['stack' => ($first + (int) $index)]);
			$node['node'][] = $child;
			if (empty($parentIdentifier) === false) {
				$connections[] = $this->applicationConnection(app: $app, ends: [$child['_identifier'], $parentIdentifier]);
			}
		}

		return $connections;
	}//end injectApplications()

	/**
	 * Where a reference component's application nodes go: its element ref, the child width
	 * (20 narrower than the node, at least 40) and the node's height.
	 *
	 * @param array $node The reference component's view node.
	 *
	 * @return array{ref: string, width: int, height: int} The placement.
	 */
	private function applicationPlacement(array $node): array {
		return [
			'ref' => ($node['_elementRef'] ?? $node['_attributes']['elementRef']),
			'width' => max((int)($node['_w'] ?? $node['_attributes']['w'] ?? 120) - 20, 40),
			'height' => (int)($node['_h'] ?? $node['_attributes']['h'] ?? 80),
		];
	}//end applicationPlacement()

	/**
	 * The child node of one application inside a reference component node: 18 high, 10 in from
	 * the left, stacked up from the bottom with a gap of 2, or down from the top margin when
	 * the node is too small.
	 *
	 * @param array $app       The application, with appIdentifier and kind.
	 * @param array $placement Keyed by ref, width, height and stack: the reference component's element ref, the child's
	 *                         width, the parent's height, and the child's place in the stack.
	 *
	 * @return array The child node.
	 */
	private function applicationChildNode(array $app, array $placement): array {
		return [
			'_identifier' => 'id-swc-node-' . $app['appIdentifier'] . '-' . str_replace('id-', '', $placement['ref']),
			'_elementRef' => $app['appIdentifier'],
			'_xsi__type' => 'Element',
			'_x' => '10',
			'_y' => (string)$this->stackedChildY(height: $placement['height'], stack: $placement['stack']),
			'_w' => (string)$placement['width'],
			'_h' => '18',
			'style' => $this->applicationNodeStyle(kind: $app['kind'] ?? 'own'),
		];
	}//end applicationChildNode()

	/**
	 * The y of the stack-th application node: up from the parent's bottom in steps of 20, or
	 * down from the top margin of 20 when that would leave the node.
	 *
	 * @param int $height The parent node's height.
	 * @param int $stack  The child's place in the stack, from 0.
	 *
	 * @return int The y.
	 */
	private function stackedChildY(int $height, int $stack): int {
		$childY = ($height - 5 - (($stack + 1) * 20));
		if ($childY < 20) {
			return (20 + ($stack * 20));
		}

		return $childY;
	}//end stackedChildY()

	/**
	 * The connection that draws an application's relationship from its child node to the reference component node.
	 *
	 * @param array $app  The application, with relIdentifier.
	 * @param array $ends The child node's identifier and the parent node's identifier.
	 *
	 * @return array The connection.
	 */
	private function applicationConnection(array $app, array $ends): array {
		return [
			'_identifier' => 'id-swc-conn-' . str_replace('id-swc-rel-', '', $app['relIdentifier']),
			'_relationshipRef' => $app['relIdentifier'],
			'_source' => $ends[0],
			'_target' => $ends[1],
			'_xsi__type' => 'Relationship',
		];
	}//end applicationConnection()

	/**
	 * The style of a nested application node: own green, shared blue.
	 *
	 * @param string $kind own or shared; anything else is styled as own.
	 *
	 * @return array The style array, in the StyleType order of the writer.
	 * @spec   openspec/changes/archive/2026-11-28-architecture-shared-usage-on-views
	 */
	private function applicationNodeStyle(string $kind): array {
		$colours = self::APPLICATION_NODE_STYLES[$kind] ?? self::APPLICATION_NODE_STYLES['own'];

		return [
			'fillColor' => $colours['fillColor'],
			'lineColor' => $colours['lineColor'],
			'font' => ['_name' => 'Segoe UI', '_size' => '9'],
		];
	}//end applicationNodeStyle()

	/**
	 * Build SWC organization folder items.
	 *
	 * @param array $parts Keyed by gebruiktAppElements, deelnamesAppElements, relationships, viewCopies: Gebruikt application elements;
	 *                     Deelnames application elements; Relationship data; View copy data.
	 *
	 * @return array Organization items for the SWC folders.
	 */
	private function buildSwcOrganizationFolders(array $parts): array {
		$folders = [];
		foreach (self::SWC_FOLDER_LABELS as $part => $label) {
			if (empty($parts[$part]) === false) {
				$items     = array_map(static fn (array $item): array => ['_identifierRef' => $item['identifier']], $parts[$part]);
				$folders[] = ['label' => ['_value' => $label], 'items' => array_values($items)];
			}
		}

		return $folders;
	}//end buildSwcOrganizationFolders()

	/**
	 * Assemble the final organization-specific ArchiMate XML.
	 *
	 * @param array $parts Keyed by baseObjects, orgName, appElements, relationships, viewCopies, swcFolders, sourcePropDefId: The base
	 *                     objects, the organization name, the application elements, the relationships,
	 *                     the view copies, the SWC folders and the Bron property definition ID.
	 *
	 * @return string The assembled XML string.
	 */
	private function assembleOrganizationXml(array $parts): string {
		$modelMetadata = $this->extractModelMetadata(objects: $parts['baseObjects']);
		$propDefMap    = ($modelMetadata['propertyDefinitionMap'] ?? []);

		$xml = $this->createCleanArchiMateXml(modelMetadata: $modelMetadata);
		$this->replaceModelName(xml: $xml, name: ('Stackiq '.$parts['orgName']));

		$bySection = $this->groupBySection(objects: $parts['baseObjects']);

		$this->appendModelFolders(xml: $xml, bySection: $bySection, propDefMap: $propDefMap, parts: $parts);

		$this->appendOrganizations(
			orgsFolder: $xml->addChild('organizations'),
			objects: ($bySection['organization'] ?? []),
			parts: $parts
		);

		$this->appendViewFolders(xml: $xml, bySection: $bySection, propDefMap: $propDefMap, parts: $parts);

		return $this->formatXmlOutput(xmlString: $xml->asXML());

	}//end assembleOrganizationXml()

	/**
	 * Write the elements, relationships and property definitions folders of an organisation's model.
	 *
	 * @param \SimpleXMLElement $xml        The model.
	 * @param array             $bySection  The base objects grouped by section.
	 * @param array             $propDefMap The property definition map of the base model.
	 * @param array             $parts      The assembly parts (appElements, relationships, SWC data).
	 *
	 * @return void
	 */
	private function appendModelFolders(\SimpleXMLElement $xml, array $bySection, array $propDefMap, array $parts): void {
		$elementsFolder = $xml->addChild('elements');
		$this->writeSection(
			folder: $elementsFolder,
			objects: ($bySection['element'] ?? []),
			sectionName: 'elements',
			propDefMap: $propDefMap
		);
		$hasSharedBy = $this->appendAppElements(folder: $elementsFolder, appElements: $parts['appElements']);

		$relsFolder = $xml->addChild('relationships');
		$this->writeSection(
			folder: $relsFolder,
			objects: ($bySection['relationship'] ?? []),
			sectionName: 'relationships',
			propDefMap: $propDefMap
		);
		$this->appendSwcRelationships(folder: $relsFolder, relationships: $parts['relationships']);

		$propDefsFolder = $xml->addChild('propertyDefinitions');
		$this->writeSection(
			folder: $propDefsFolder,
			objects: ($bySection['property_definition'] ?? []),
			sectionName: 'property_definitions',
			propDefMap: $propDefMap
		);
		$this->appendPropertyDefinitions(folder: $propDefsFolder, parts: $parts, hasSharedBy: $hasSharedBy);
	}//end appendModelFolders()

	/**
	 * Write the views folder: the base views, then each organisation view copy.
	 *
	 * @param \SimpleXMLElement $xml        The model.
	 * @param array             $bySection  The base objects grouped by section.
	 * @param array             $propDefMap The property definition map of the base model.
	 * @param array             $parts      The assembly parts; its viewCopies are appended.
	 *
	 * @return void
	 */
	private function appendViewFolders(\SimpleXMLElement $xml, array $bySection, array $propDefMap, array $parts): void {
		$diagramsFolder = $xml->addChild('views')->addChild('diagrams');
		$this->writeSection(
			folder: $diagramsFolder,
			objects: ($bySection['view'] ?? []),
			sectionName: 'views',
			propDefMap: $propDefMap
		);
		foreach ($parts['viewCopies'] as $viewCopy) {
			$this->addViewDataToXmlNode(viewNode: $diagramsFolder->addChild('view'), viewData: $viewCopy['xml']);
		}
	}//end appendViewFolders()

	/**
	 * Replace the model's name with the organisation's.
	 *
	 * @param \SimpleXMLElement $xml  The model.
	 * @param string            $name The new model name.
	 *
	 * @return void
	 */
	private function replaceModelName(\SimpleXMLElement $xml, string $name): void {
		foreach ($xml->children() as $child) {
			if ($child->getName() === 'name') {
				$dom = dom_import_simplexml($child);
				$dom->parentNode->removeChild($dom);
				break;
			}
		}

		$nameEl = $xml->addChild('name', htmlspecialchars($name));
		$nameEl->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');

	}//end replaceModelName()

	/**
	 * Group the base objects by their section.
	 *
	 * @param array<int,mixed> $objects The base objects.
	 *
	 * @return array<string,array<int,array<string,mixed>>> The serialised objects per section.
	 */
	private function groupBySection(array $objects): array {
		$bySection = [];
		foreach ($objects as $object) {
			$object      = $this->serialised(object: $object);
			$sectionName = ($object['section'] ?? null);
			if (empty($sectionName) === false) {
				$bySection[$sectionName][] = $object;
			}
		}

		return $bySection;

	}//end groupBySection()

	/**
	 * An object as an array, whether it is an entity or already one.
	 *
	 * @param mixed $object The object.
	 *
	 * @return mixed The array form where the object can serialise itself.
	 */
	private function serialised(mixed $object): mixed {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return $object->jsonSerialize();
		}

		return $object;

	}//end serialised()

	/**
	 * Write one section's stored objects into a folder.
	 *
	 * @param \SimpleXMLElement        $folder      The folder to write into.
	 * @param array<int,mixed>         $objects     The section's objects.
	 * @param string                   $sectionName The section as the writer names it.
	 * @param array<string,mixed>      $propDefMap  The property definition map.
	 *
	 * @return void
	 */
	private function writeSection(\SimpleXMLElement $folder, array $objects, string $sectionName, array $propDefMap): void {
		foreach ($objects as $object) {
			$this->addObjectDirectlyToXmlWithProperties(
				folder: $folder,
				object: $this->serialised(object: $object),
				sectionName: $sectionName,
				propertyDefinitionMap: $propDefMap
			);
		}

	}//end writeSection()

	/**
	 * Add the application elements.
	 *
	 * @param \SimpleXMLElement $folder      The elements folder.
	 * @param array<int,mixed>  $appElements The application elements.
	 *
	 * @return bool Whether a shared application names its partner.
	 */
	private function appendAppElements(\SimpleXMLElement $folder, array $appElements): bool {
		$hasSharedBy = false;
		foreach ($appElements as $appEl) {
			$elNode = $folder->addChild('element');
			$elNode->addAttribute('identifier', $appEl['identifier']);
			$elNode->addAttribute('xsi:type', $appEl['xsi_type'], 'http://www.w3.org/2001/XMLSchema-instance');
			$nameChild = $elNode->addChild('name', htmlspecialchars($appEl['name']));
			$nameChild->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
			$propsEl = $elNode->addChild('properties');
			$propEl  = $propsEl->addChild('property');
			$propEl->addAttribute('propertyDefinitionRef', $appEl['bronPropDefId']);
			$propEl->addChild('value', 'Stackiq');
			// A shared application names the partner that shares it.
			if (($appEl['kind'] ?? 'own') === 'shared' && empty($appEl['partner']) === false) {
				$sharedByProp = $propsEl->addChild('property');
				$sharedByProp->addAttribute('propertyDefinitionRef', self::SHARED_BY_PROPDEF_ID);
				$sharedByProp->addChild('value', htmlspecialchars($appEl['partner']));
				$hasSharedBy = true;
			}
		}

		return $hasSharedBy;

	}//end appendAppElements()

	/**
	 * Add the relationships the export derives.
	 *
	 * @param \SimpleXMLElement $folder        The relationships folder.
	 * @param array<int,mixed>  $relationships The derived relationships.
	 *
	 * @return void
	 */
	private function appendSwcRelationships(\SimpleXMLElement $folder, array $relationships): void {
		foreach ($relationships as $rel) {
			$relNode = $folder->addChild('relationship');
			$relNode->addAttribute('identifier', $rel['identifier']);
			$relNode->addAttribute('xsi:type', $rel['xsi_type'], 'http://www.w3.org/2001/XMLSchema-instance');
			$relNode->addAttribute('source', $rel['source']);
			$relNode->addAttribute('target', $rel['target']);
			$propsEl = $relNode->addChild('properties');
			$propEl  = $propsEl->addChild('property');
			$propEl->addAttribute('propertyDefinitionRef', $rel['bronPropDefId']);
			$propEl->addChild('value', 'Stackiq');
			foreach (($rel['properties'] ?? []) as $property) {
				$extraEl = $propsEl->addChild('property');
				$extraEl->addAttribute('propertyDefinitionRef', $property['ref']);
				$extraEl->addChild('value', htmlspecialchars($property['value'], ENT_XML1));
			}
		}

	}//end appendSwcRelationships()

	/**
	 * Add the property definitions the export itself needs.
	 *
	 * @param \SimpleXMLElement  $folder      The property definitions folder.
	 * @param array<string,mixed> $parts       The assembled parts.
	 * @param bool                $hasSharedBy Whether a shared element uses the "Gedeeld door" property.
	 *
	 * @return void
	 */
	private function appendPropertyDefinitions(\SimpleXMLElement $folder, array $parts, bool $hasSharedBy): void {
		// The connection flow properties (REQ-CDX-004), when a flow uses them.
		if (str_contains(json_encode($parts['relationships']), 'id-swc-propdef-connection-') === true) {
			foreach (ConnectionFlows::PROPERTY_DEFINITIONS as $identifier => $name) {
				$this->addStringPropertyDefinition(folder: $folder, identifier: $identifier, name: $name);
			}
		}

		// The Bron property definition, when we created it.
		if ($parts['sourcePropDefId'] === 'id-swc-propdef-bron') {
			$this->addStringPropertyDefinition(folder: $folder, identifier: $parts['sourcePropDefId'], name: 'Bron');
		}

		if ($hasSharedBy === true) {
			$this->addStringPropertyDefinition(folder: $folder, identifier: self::SHARED_BY_PROPDEF_ID, name: 'Gedeeld door');
		}

	}//end appendPropertyDefinitions()

	/**
	 * Add one string property definition.
	 *
	 * @param \SimpleXMLElement $folder     The property definitions folder.
	 * @param string            $identifier The definition's identifier.
	 * @param string            $name       Its name.
	 *
	 * @return void
	 */
	private function addStringPropertyDefinition(\SimpleXMLElement $folder, string $identifier, string $name): void {
		$node = $folder->addChild('propertyDefinition');
		$node->addAttribute('identifier', $identifier);
		$node->addAttribute('type', 'string');
		$nameEl = $node->addChild('name', $name);
		$nameEl->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');

	}//end addStringPropertyDefinition()

	/**
	 * Write the organisation tree: the stored one, then the export's own folders.
	 *
	 * @param \SimpleXMLElement  $orgsFolder The organizations folder.
	 * @param array<int,mixed>   $objects    The stored organization objects.
	 * @param array<string,mixed> $parts      The assembled parts.
	 *
	 * @return void
	 */
	private function appendOrganizations(\SimpleXMLElement $orgsFolder, array $objects, array $parts): void {
		foreach ($objects as $object) {
			$this->appendStoredOrganizationItems(orgsFolder: $orgsFolder, object: $object);
		}

		// A top-level folder named after the organisation, with sub-folders.
		if (empty($parts['swcFolders']) === true) {
			return;
		}

		$this->appendOrganizationFolders(orgsFolder: $orgsFolder, parts: $parts);

	}//end appendOrganizations()

	/**
	 * Write the items of one stored organization object.
	 *
	 * @param \SimpleXMLElement $orgsFolder The organizations folder.
	 * @param mixed             $object     The stored organization object.
	 *
	 * @return void
	 */
	private function appendStoredOrganizationItems(\SimpleXMLElement $orgsFolder, mixed $object): void {
		$items = ($this->serialised(object: $object)['xml']['item'] ?? null);
		if ($items === null) {
			return;
		}

		if (isset($items[0]) === false) {
			$items = [$items];
		}

		foreach ($items as $itemData) {
			if (is_array($itemData) === true) {
				$this->addOrganizationItemToXml(itemNode: $orgsFolder->addChild('item'), itemData: $itemData);
			}
		}

	}//end appendStoredOrganizationItems()

	/**
	 * Write the export's own folder named after the organisation, with its sub-folders.
	 *
	 * @param \SimpleXMLElement  $orgsFolder The organizations folder.
	 * @param array<string,mixed> $parts      The assembled parts.
	 *
	 * @return void
	 */
	private function appendOrganizationFolders(\SimpleXMLElement $orgsFolder, array $parts): void {
		$orgFolder  = $orgsFolder->addChild('item');
		$orgLabelEl = $orgFolder->addChild('label', htmlspecialchars($parts['orgName']));
		$orgLabelEl->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
		foreach ($parts['swcFolders'] as $folderData) {
			$subFolder = $orgFolder->addChild('item');
			$labelEl   = $subFolder->addChild('label', htmlspecialchars($folderData['label']['_value']));
			$labelEl->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
			foreach ($folderData['items'] as $identifierRefItem) {
				$subFolder->addChild('item')->addAttribute('identifierRef', $identifierRefItem['_identifierRef']);
			}
		}

	}//end appendOrganizationFolders()
}//end class
