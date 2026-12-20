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
			if (is_array($value) === true) {
				$filtered[$key] = $this->filterProblematicFields(data: $value, fieldsToRemove: $fieldsToRemove);
			} else {
				$filtered[$key] = $value;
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
	 * @param string $folderName Name for the folder.
	 * @param string $folderId ID for the folder.
	 * @param string $folderType Type attribute for the folder.
	 * @param string $childTagName Tag name for child elements.
	 *
	 * @return void
	 * @spec   openspec/specs/archimate-export/spec.md
	 */
	public function addObjectsToXml(
		\SimpleXMLElement $xml,
		array $objects,
		string $folderName,
		string $folderId,
		string $folderType,
		string $childTagName = 'element',
	): void {
		if (empty($objects) === true) {
			return;
		}

		$folder = $this->createFolderNode(
			parent: $xml,
			name: $folderName,
			id: $folderId,
			type: $folderType
		);

		foreach ($objects as $object) {
			$this->addObjectToFolder(folder: $folder, object: $object, childTagName: $childTagName);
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
			folderName: 'Application',
			folderId: 'folder-elements',
			folderType: 'application',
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
			folderName: 'Relations',
			folderId: 'folder-relations',
			folderType: 'relations',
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
		$this->logger->debug(
			'Adding views to XML',
			[
				'view_count' => count($views),
				'view_keys' => array_keys($views),
			]
		);

		if (empty($views) === true) {
			$this->logger->warning('No views to process');
			return;
		}

		$folder = $this->createFolderNode(
			parent: $xml,
			name: 'Views',
			id: 'folder-views',
			type: 'diagrams'
		);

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
			folderName: 'Organizations',
			folderId: 'folder-organizations',
			folderType: 'business',
			childTagName: 'item'
		);
	}//end addOrganizationsToXml()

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
			$this->logger->warning(
				'No valid view data found',
				[
					'view_keys' => array_keys($view),
					'view_structure' => $view,
				]
			);
			return;
		}

		$this->logTargetView(view: $view, viewData: $viewData);

		$nodeCountValue = $this->countListed(data: $viewData, key: 'node');
		$connectionCountValue = $this->countListed(data: $viewData, key: 'connection');

		$this->logger->debug(
			'Processing view with custom logic',
			[
				'has_node' => isset($viewData['node']) === true,
				'node_count' => $nodeCountValue,
				'has_connection' => isset($viewData['connection']) === true,
				'connection_count' => $connectionCountValue,
			]
		);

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
	 * Logs the extracted data of one known view, when this is that view.
	 *
	 * @param array $view     The view as stored.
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
					'node_count' => $this->countListed(data: $viewData, key: 'node'),
					'node_sample' => $nodeSampleValue,
				],
			]
		);
	}//end logTargetView()

	/**
	 * The number of entries under a key of the view data, 0 when it is not a list.
	 *
	 * @param array  $data The view data.
	 * @param string $key  The key to count under.
	 *
	 * @return int The number of entries.
	 */
	private function countListed(array $data, string $key): int {
		if (is_array($data[$key] ?? null) === true) {
			return count($data[$key]);
		}

		return 0;
	}//end countListed()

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
		} elseif (isset($object['xml_data']) === true) {
			// Format 2: Object with xml_data field (from database).
			$xmlData = $object['xml_data'];
			if (is_string($object['xml_data']) === true) {
				$xmlData = json_decode($object['xml_data'], true) ?? [];
			}

			if (is_array($xmlData) === true) {
				$this->arrayToXml(data: $xmlData, xml: $objectNode);
			}
		} else {
			// Format 3: Direct XML data (from convertFromOpenRegisterObjects).
			// This handles the case where $archiMateData['views'][$identifier] = $xmlData.
			$this->arrayToXml(data: $object, xml: $objectNode);
		}//end if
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
		$this->logger->info(
			'Retrieving all objects from AMEF register',
			[
				'register_id' => $registerId,
				'schema_count' => count($schemaIdMap),
			]
		);

		$allObjects = [];

		// Map schema types (singular) to section names used in XML generation.
		$sectionNameMap = [
			'element' => 'element',
			'relationship' => 'relationship',
			'view' => 'view',
			'organization' => 'organization',
			'property_definition' => 'property_definition',
			'model' => 'model',
		];

		// Query each schema separately (required for magic table routing).
		foreach ($schemaIdMap as $schemaId => $schemaType) {
			$query = [
				'@self' => [
					'register' => $registerId,
					'schema' => (int)$schemaId,
				],
				'_limit' => 10000,
			];

			try {
				// Read across organisations, so only GEMMA content: drawn objects stay with their organisation.
				$schemaObjects = ViewOrigin::importedOnly(objects: $objectService->searchObjects(query: $query, _rbac: false, _multitenancy: false));

				// Inject 'section' field if missing (magic table objects don't store it).
				$sectionName = $sectionNameMap[$schemaType] ?? $schemaType;
				foreach ($schemaObjects as &$obj) {
					if (is_object($obj) === true && method_exists($obj, 'jsonSerialize') === true) {
						$obj = $obj->jsonSerialize();
					}

					if (isset($obj['section']) === false) {
						$obj['section'] = $sectionName;
					}
				}

				unset($obj);

				$this->logger->info(
					'Objects retrieved for schema',
					[
						'schema_id' => $schemaId,
						'schema_type' => $schemaType,
						'count' => count($schemaObjects),
					]
				);

				$allObjects = array_merge($allObjects, $schemaObjects);
			} catch (\Exception $e) {
				$this->logger->warning(
					'Failed to retrieve objects for schema',
					[
						'schema_id' => $schemaId,
						'schema_type' => $schemaType,
						'error' => $e->getMessage(),
					]
				);
			}//end try
		}//end foreach

		// Fallback: if no schemaIdMap provided, try querying register directly.
		if (empty($schemaIdMap) === true) {
			$query = [
				'@self' => ['register' => $registerId],
				'_limit' => 10000,
			];

			try {
				$allObjects = ViewOrigin::importedOnly(objects: $objectService->searchObjects(query: $query, _rbac: false, _multitenancy: false));
			} catch (\Exception $e) {
				$this->logger->error(
					'Failed to retrieve objects from AMEF register',
					[
						'register_id' => $registerId,
						'error' => $e->getMessage(),
					]
				);
				throw new \RuntimeException('Failed to retrieve objects from database: ' . $e->getMessage());
			}
		}

		$this->logger->info(
			'Objects retrieved successfully from AMEF register',
			[
				'total_retrieved_count' => count($allObjects),
				'register_id' => $registerId,
			]
		);

		return $allObjects;
	}//end getObjectsFromDatabase()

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
			folderName: 'Property Definitions',
			folderId: 'folder-property-definitions',
			folderType: 'other',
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
		$objects = $this->getObjectsFromDatabase(
			objectService: $objectService,
			registerId: $registerId,
			schemaIdMap: $schemaIdMap
		);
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
				'objects_per_second' => round(count($objects) / $totalTime, 0),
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
		$this->logger->info(
			'Starting section-based XML generation from objects',
			[
				'object_count' => count($objects),
			]
		);

		$modelMetadata = $this->extractModelMetadata(objects: $objects);
		$propDefMap = $modelMetadata['propertyDefinitionMap'] ?? [];
		$xml = $this->createCleanArchiMateXml(modelMetadata: $modelMetadata);

		if (empty($modelMetadata) === false) {
			$this->addModelMetadataToXml(xml: $xml, modelMetadata: $modelMetadata);
		}

		$objectsBySection = $this->groupObjectsBySection(baseObjects: $objects);

		// The stored (singular) section of each XML section, in the order the sections are written.
		$storedSections = [
			'elements' => 'element',
			'relationships' => 'relationship',
			'organizations' => 'organization',
			'property_definitions' => 'property_definition',
			'views' => 'view',
		];
		$sectionCounts = [];
		foreach ($storedSections as $sectionName => $storedName) {
			$sectionObjects = ($objectsBySection[$storedName] ?? []);
			if (empty($sectionObjects) === false) {
				$sectionCounts[$sectionName] = count($sectionObjects);
				$this->writeSection(xml: $xml, sectionName: $sectionName, sectionObjects: $sectionObjects, propDefMap: $propDefMap);
			}
		}

		$this->logger->info(
			'Section-based XML generation completed',
			[
				'sections_found' => array_keys($objectsBySection),
				'section_counts' => $sectionCounts,
				'unmatched_objects' => count($objects) - array_sum(array_map('count', $objectsBySection)),
				'total_objects_processed' => count($objects),
				'sections_with_data' => array_keys($sectionCounts),
			]
		);

		return $this->formatXmlOutput(xmlString: $xml->asXML());
	}//end generateXmlFromObjects()

	/**
	 * Write one section: the organisations as the tree their object holds, every other section object by object.
	 *
	 * @param \SimpleXMLElement $xml The model.
	 * @param string $sectionName The XML section name.
	 * @param array $sectionObjects The section's objects.
	 * @param array $propDefMap The property definition map.
	 *
	 * @return void
	 */
	private function writeSection(\SimpleXMLElement $xml, string $sectionName, array $sectionObjects, array $propDefMap): void {
		$folder = $this->createSectionFolder(xml: $xml, sectionName: $sectionName);

		// Organisations are one tree object with the whole hierarchy in its xml field.
		if ($sectionName === 'organizations') {
			$this->addOrganizationTree(orgsFolder: $folder, objects: $sectionObjects);
			$this->logger->debug("Generated XML section: {$sectionName} (tree mode)", ['object_count' => count($sectionObjects)]);
			return;
		}

		foreach ($sectionObjects as $object) {
			$this->addObjectDirectlyToXmlWithProperties(
				folder: $folder,
				object: $object,
				sectionName: $sectionName,
				propertyDefinitionMap: $propDefMap
			);
		}

		$this->logger->debug("Generated XML section: {$sectionName}", ['object_count' => count($sectionObjects)]);
	}//end writeSection()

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
		if (isset($object['xml']) === true && is_array($object['xml']) === true && empty($object['xml']) === false) {
			$xmlData = $object['xml'];
			unset($xmlData['_essential_data']);
		} else {
			$xmlData = $this->cleanObjectDataForXml(object: $object, propDefMap: $propertyDefinitionMap);
		}

		if (empty($xmlData) === false) {
			if ($sectionName === 'views') {
				$this->addViewDataToXmlNode(viewNode: $objectNode, viewData: $xmlData);
			} else {
				$this->addCleanDataToXmlNode(
					node: $objectNode,
					data: $xmlData,
					sectionName: $sectionName,
					propertyDefinitionMap: $propertyDefinitionMap
				);
			}
		}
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
		$this->addViewAttributes(viewNode: $viewNode, viewData: $viewData);

		// XSD-required order for ViewType (Diagram): name → documentation → properties → node → connection.
		$this->addLongTextChild(parent: $viewNode, tagName: 'name', data: $viewData['name'] ?? null);
		$this->addLongTextChild(parent: $viewNode, tagName: 'documentation', data: $viewData['documentation'] ?? null);
		if (isset($viewData['properties']) === true && is_array($viewData['properties']) === true) {
			$this->addPropertiesToXml(node: $viewNode, properties: $viewData['properties']);
		}

		foreach ($this->asList(value: ($viewData['node'] ?? null)) as $nodeData) {
			$this->addNodeDataToXmlElement(nodeElement: $viewNode->addChild('node'), nodeData: $nodeData);
		}

		foreach ($this->asList(value: ($viewData['connection'] ?? null)) as $connectionData) {
			$this->arrayToXml(data: $connectionData, xml: $viewNode->addChild('connection'));
		}
	}//end addViewDataToXmlNode()

	/**
	 * The array entries of a value that is one entry or a list of them; anything but an array gives none.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int, array> The entries that are arrays.
	 */
	private function asList(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		if ($this->isList(arr: $value) === false) {
			$value = [$value];
		}

		return array_values(array_filter($value, 'is_array'));
	}//end asList()

	/**
	 * Add the attributes of a view: its declared ones, then the identifier and the xsi:type when still missing.
	 *
	 * @param \SimpleXMLElement $viewNode The view XML node.
	 * @param array $viewData The view data array.
	 *
	 * @return void
	 */
	private function addViewAttributes(\SimpleXMLElement $viewNode, array $viewData): void {
		foreach (($viewData['_attributes'] ?? []) as $attrKey => $attrValue) {
			// Skip duplicate attributes with a colon prefix.
			if (str_starts_with($attrKey, ':') === false) {
				$this->addAttributeInNamespace(element: $viewNode, key: $attrKey, value: (string)$attrValue);
			}
		}

		// The identifier, unless the attributes above already set it.
		$identifier = $viewData['_identifier'] ?? $viewData['identifier'] ?? null;
		if ($identifier !== null && isset($viewNode['identifier']) === false) {
			$viewNode->addAttribute('identifier', (string)$identifier);
		}

		foreach (['_xsi__type', 'xsi:type', '_xsi:type'] as $typeKey) {
			if (isset($viewData[$typeKey]) === true) {
				$viewNode->addAttribute('xsi:type', (string)$viewData[$typeKey], 'http://www.w3.org/2001/XMLSchema-instance');
				break;
			}
		}
	}//end addViewAttributes()

	/**
	 * Add node data to XML element with specialized handling.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return void
	 */
	private function addNodeDataToXmlElement(\SimpleXMLElement $nodeElement, array $nodeData): void {
		$this->addNodeAttributes(nodeElement: $nodeElement, nodeData: $nodeData);

		// XSD-required order for ViewNodeType: label → style → viewRef → node (nested).
		$this->addNodeLabel(nodeElement: $nodeElement, nodeData: $nodeData);
		$this->addNodeStyle(nodeElement: $nodeElement, nodeData: $nodeData);

		if (isset($nodeData['viewRef']) === true && is_array($nodeData['viewRef']) === true) {
			$vrElement = $nodeElement->addChild('viewRef');
			$this->arrayToXml(data: $nodeData['viewRef'], xml: $vrElement);
		}

		$this->addNestedNodes(nodeElement: $nodeElement, nodeData: $nodeData);
	}//end addNodeDataToXmlElement()

	/**
	 * Add one attribute, in its namespace when the prefix is declared on the document.
	 *
	 * @param \SimpleXMLElement $element The element.
	 * @param string $key The attribute name, possibly prefixed (`xsi:type`).
	 * @param string $value The value.
	 *
	 * @return void
	 */
	private function addAttributeInNamespace(\SimpleXMLElement $element, string $key, string $value): void {
		[$nsPrefix, $local] = $this->splitNamespacedKey(key: $key);
		if ($nsPrefix !== null) {
			$nsUri = $this->getNamespaceUri(xml: $element, prefix: $nsPrefix);
			if (empty($nsUri) === false) {
				$element->addAttribute($nsPrefix . ':' . $local, $value, $nsUri);
				return;
			}
		}

		$element->addAttribute($key, $value);
	}//end addAttributeInNamespace()

	/**
	 * Add the positioning and identification attributes of a node, then any other declared attributes.
	 *
	 * @param \SimpleXMLElement $nodeElement The node XML element.
	 * @param array $nodeData The node data array.
	 *
	 * @return void
	 */
	private function addNodeAttributes(\SimpleXMLElement $nodeElement, array $nodeData): void {
		$nodeAttributes = [
			'_identifier' => 'identifier',
			'_x' => 'x',
			'_y' => 'y',
			'_w' => 'w',
			'_h' => 'h',
			'_elementRef' => 'elementRef',
			'_xsi__type' => 'xsi:type',
		];

		$addedNodeAttrs = [];
		foreach ($nodeAttributes as $dataKey => $xmlAttr) {
			if (isset($nodeData[$dataKey]) === true) {
				$this->addAttributeInNamespace(element: $nodeElement, key: $xmlAttr, value: (string)$nodeData[$dataKey]);
				$addedNodeAttrs[] = $xmlAttr;
			}
		}

		if (isset($nodeData['_attributes']) === false) {
			return;
		}

		$knownAttrs = ['identifier', 'x', 'y', 'w', 'h', 'elementRef', 'xsi:type'];
		foreach ($nodeData['_attributes'] as $attrKey => $attrValue) {
			// Skip duplicate attributes with a colon prefix, and those already added from the direct keys.
			if (str_starts_with($attrKey, ':') === true
				|| in_array($attrKey, $knownAttrs) === true
				|| in_array($attrKey, $addedNodeAttrs) === true
			) {
				continue;
			}

			$this->addAttributeInNamespace(element: $nodeElement, key: $attrKey, value: (string)$attrValue);
		}
	}//end addNodeAttributes()

	/**
	 * Add the label of a node: a structure for an array, text otherwise.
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

		$labelElement = $nodeElement->addChild('label');
		if (is_array($nodeData['label']) === true) {
			$this->arrayToXml(data: $nodeData['label'], xml: $labelElement);
			return;
		}

		$labelElement[0] = (string)$nodeData['label'];
	}//end addNodeLabel()

	/**
	 * Add the style of a node in the XSD StyleType order: lineColor, fillColor, font.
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
		foreach (['lineColor', 'fillColor', 'font'] as $styleKey) {
			if (isset($nodeData['style'][$styleKey]) === true && is_array($nodeData['style'][$styleKey]) === true) {
				$child = $styleElement->addChild($styleKey);
				$this->arrayToXml(data: $nodeData['style'][$styleKey], xml: $child);
			}
		}
	}//end addNodeStyle()

	/**
	 * Add the nested nodes of a container or element node.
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
		if (isset($itemData['_identifierRef']) === true) {
			$itemNode->addAttribute('identifierRef', (string)$itemData['_identifierRef']);
		} elseif (isset($itemData['_attributes']['identifierRef']) === true) {
			$itemNode->addAttribute('identifierRef', (string)$itemData['_attributes']['identifierRef']);
		}

		// XSD order: label → documentation → item.
		$this->addOrganizationItemLabels(itemNode: $itemNode, labels: ($itemData['label'] ?? null));
		$this->addLongTextChild(parent: $itemNode, tagName: 'documentation', data: $itemData['documentation'] ?? null);

		$items = ($itemData['item'] ?? []);
		if (is_array($items) === true && $this->isList(arr: $items) === false) {
			$items = [$items];
		}

		if (is_array($items) === false) {
			return;
		}

		foreach ($items as $childItemData) {
			if (is_array($childItemData) === true) {
				$this->addOrganizationItemToXml(itemNode: $itemNode->addChild('item'), itemData: $childItemData);
			}
		}
	}//end addOrganizationItemToXml()

	/**
	 * Add the labels of an organisation item: structures for arrays, text for strings, a single label as a list of one.
	 *
	 * @param \SimpleXMLElement $itemNode The item XML node.
	 * @param mixed $labels The label data: a string, one label structure or a list of them.
	 *
	 * @return void
	 */
	private function addOrganizationItemLabels(\SimpleXMLElement $itemNode, mixed $labels): void {
		if (is_array($labels) === true && $this->isList(arr: $labels) === false) {
			$labels = [$labels];
		}

		if (is_array($labels) === false) {
			$labels = [$labels];
		}

		foreach ($labels as $labelData) {
			if (is_array($labelData) === true) {
				$this->arrayToXml(data: $labelData, xml: $itemNode->addChild('label'));
			} elseif (is_string($labelData) === true) {
				$labelElement = $itemNode->addChild('label');
				$labelElement[0] = $labelData;
			}
		}
	}//end addOrganizationItemLabels()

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
		$cleanData = $object;
		$metadataFields = ['section', 'identifier', 'model_identifier', '@self', 'extracted_at'];
		foreach ($metadataFields as $field) {
			unset($cleanData[$field]);
		}

		// Remove duplicate underscore fields that were created during parsing, keeping the clean attribute names.
		foreach (array_keys($cleanData) as $key) {
			if ($this->isDuplicateUnderscoreKey(key: $key, data: $cleanData) === true) {
				unset($cleanData[$key]);
			}
		}

		// Remove flattened properties that will be reconstructed separately.
		if (empty($propDefMap) === false) {
			foreach ($propDefMap as $propRef => $propName) {
				unset($cleanData[$propName]);
			}
		}

		return $cleanData;
	}//end cleanObjectDataForXml()

	/**
	 * Whether a key is a parsing duplicate: one with several leading underscores, or a single-underscore key whose clean name exists.
	 *
	 * @param mixed $key The key.
	 * @param array $data The data the key is in.
	 *
	 * @return boolean
	 */
	private function isDuplicateUnderscoreKey(mixed $key, array $data): bool {
		if (is_string($key) === false) {
			return false;
		}

		if (preg_match('/^_{2,}/', $key) === 1) {
			return true;
		}

		if (str_starts_with($key, '_') === false || in_array($key, ['_attributes', '_value', '_text', '_xsi__type'], true) === true) {
			return false;
		}

		return isset($data[substr($key, 1)]) === true;
	}//end isDuplicateUnderscoreKey()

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
		$attributes = $this->nodeAttributes(data: $data, isPropertyDefinition: ($sectionName === 'property_definitions'));

		foreach ($attributes as $attrName => $attrValue) {
			if ($attrName === 'xsi:type') {
				$node->addAttribute('xsi:type', $attrValue, 'http://www.w3.org/2001/XMLSchema-instance');
			} else {
				$node->addAttribute($attrName, $attrValue);
			}
		}

		// Handle child elements in XSD-required order (xs:sequence):.
		// NamedReferenceableType: name → documentation → properties.
		$this->addLongTextChild(parent: $node, tagName: 'name', data: $data['name'] ?? null);
		$this->addLongTextChild(parent: $node, tagName: 'documentation', data: $data['documentation'] ?? null);
		if (isset($data['properties']) === true && is_array($data['properties']) === true) {
			$this->addPropertiesToXml(node: $node, properties: $data['properties']);
		}

		// Add properties from root fields using propertyDefinitionMap ONLY if no properties were already processed.
		if (empty($propertyDefinitionMap) === false && isset($data['properties']) === false) {
			$this->addPropertiesFromRootFields(node: $node, object: $data, propDefMap: $propertyDefinitionMap);
		}
	}//end addCleanDataToXmlNode()

	/**
	 * Collect the XML attributes of a node from its identifier, `_attributes`, type keys and root fields.
	 *
	 * @param array $data The data array.
	 * @param boolean $isPropertyDefinition Whether the node is a property definition (its type is `type`, not `xsi:type`).
	 *
	 * @return array<string, string> The attributes by name.
	 */
	private function nodeAttributes(array $data, bool $isPropertyDefinition): array {
		$attributes = [];
		if (isset($data['identifier']) === true) {
			$attributes['identifier'] = (string)$data['identifier'];
		}

		if (isset($data['_attributes']) === true && is_array($data['_attributes']) === true) {
			$attributes = $this->addAttributesFromAttributesArray(
				attributes: $attributes,
				declared: $data['_attributes'],
				isPropertyDefinition: $isPropertyDefinition
			);
		}

		$attributes = $this->addTypeFromTypeKeys(attributes: $attributes, data: $data, isPropertyDefinition: $isPropertyDefinition);

		return $this->addAttributesFromRootFields(attributes: $attributes, data: $data, isPropertyDefinition: $isPropertyDefinition);
	}//end nodeAttributes()

	/**
	 * Take the known attributes from the `_attributes` array, skipping colon-prefixed duplicate keys.
	 *
	 * @param array<string, string> $attributes The attributes so far.
	 * @param array $declared The `_attributes` array.
	 * @param boolean $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return array<string, string> The attributes.
	 */
	private function addAttributesFromAttributesArray(array $attributes, array $declared, bool $isPropertyDefinition): array {
		foreach ($declared as $attrKey => $attrValue) {
			if (str_starts_with($attrKey, ':') === true) {
				continue;
			}

			if ($attrKey === 'xsi:type') {
				$name = 'xsi:type';
				if ($isPropertyDefinition === true) {
					$name = 'type';
				}

				$attributes[$name] = (string)$attrValue;
			} elseif (in_array($attrKey, ['identifier', 'source', 'target', 'accessType', 'isDirected', 'type']) === true) {
				$name = $attrKey;
				if ($attrKey === 'type' && $isPropertyDefinition === false) {
					$name = 'xsi:type';
				}

				$attributes[$name] = (string)$attrValue;
			}
		}

		return $attributes;
	}//end addAttributesFromAttributesArray()

	/**
	 * Take the node's type from the first type key that sets one not yet set.
	 *
	 * @param array<string, string> $attributes The attributes so far.
	 * @param array $data The data array.
	 * @param boolean $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return array<string, string> The attributes.
	 */
	private function addTypeFromTypeKeys(array $attributes, array $data, bool $isPropertyDefinition): array {
		$xsiTypes = ['xsi:type', 'xsi_type', '_xsi:type', '_xsi__type'];
		foreach ([...$xsiTypes, '_type'] as $typeKey) {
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
	}//end addTypeFromTypeKeys()

	/**
	 * Take the relationship attributes and the type from root-level fields, without overriding.
	 *
	 * @param array<string, string> $attributes The attributes so far.
	 * @param array $data The data array.
	 * @param boolean $isPropertyDefinition Whether the node is a property definition.
	 *
	 * @return array<string, string> The attributes.
	 */
	private function addAttributesFromRootFields(array $attributes, array $data, bool $isPropertyDefinition): array {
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
	}//end addAttributesFromRootFields()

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
			if (is_array($property) === false) {
				continue;
			}

			$propertyNode = $propertiesNode->addChild('property');
			$propDefRef = $this->propertyDefinitionRef(property: $property);
			if (empty($propDefRef) === false) {
				$propertyNode->addAttribute('propertyDefinitionRef', $propDefRef);
			}

			if (isset($property['value']) === true) {
				$this->addPropertyValue(propertyNode: $propertyNode, value: $property['value']);
			}
		}
	}//end addPropertiesToXml()

	/**
	 * The properties as a list: the import structure `property` (one or many), a list, or a single property.
	 *
	 * @param array $properties The properties array.
	 *
	 * @return array The property list.
	 */
	private function propertyList(array $properties): array {
		if (isset($properties['property']) === true) {
			if ($this->isList(arr: $properties['property']) === true) {
				return $properties['property'];
			}

			return [$properties['property']];
		}

		if ($this->isList(arr: $properties) === true) {
			return $properties;
		}

		return [$properties];
	}//end propertyList()

	/**
	 * The property definition reference: from its keys (including the import service's underscore forms), else `_attributes`.
	 *
	 * @param array $property The property.
	 *
	 * @return string|null The reference, or null.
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
	 * Add the value of a property: text, or a structure with its text and an optional language.
	 *
	 * @param \SimpleXMLElement $propertyNode The property node.
	 * @param mixed $value The value.
	 *
	 * @return void
	 */
	private function addPropertyValue(\SimpleXMLElement $propertyNode, mixed $value): void {
		$valueNode = $propertyNode->addChild('value');
		if (is_array($value) === false) {
			$valueNode[0] = (string)$value;
			return;
		}

		if (isset($value['_value']) === true) {
			$valueNode[0] = (string)$value['_value'];
		} elseif (isset($value['value']) === true) {
			$valueNode[0] = (string)$value['value'];
		}

		$this->addLanguageAttribute(node: $valueNode, data: $value);
	}//end addPropertyValue()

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
		// Prefer the xml field (it keeps the full structure with xml:lang from the import), else the flat field.
		$xmlField = $modelMetadata['xml'] ?? [];

		$this->addLanguageTextChild(xml: $xml, tagName: 'name', data: ($xmlField['name'] ?? $modelMetadata['name'] ?? null));
		$this->addLanguageTextChild(
			xml: $xml,
			tagName: 'documentation',
			data: ($xmlField['documentation'] ?? $modelMetadata['documentation'] ?? null)
		);

		$propsData = $xmlField['properties'] ?? $modelMetadata['properties'] ?? null;
		if ($propsData !== null && is_array($propsData) === true) {
			$this->addPropertiesToXml(node: $xml, properties: $propsData);
		}
	}//end addModelMetadataToXml()

	/**
	 * Add a child with its text and language: from a structure with `_value`, or from a plain string; nothing for null.
	 *
	 * @param \SimpleXMLElement $xml The parent.
	 * @param string $tagName The child tag.
	 * @param mixed $data The structure, the string or null.
	 *
	 * @return void
	 */
	private function addLanguageTextChild(\SimpleXMLElement $xml, string $tagName, mixed $data): void {
		if ($data === null) {
			return;
		}

		$node = $xml->addChild($tagName);
		if (is_array($data) === true && isset($data['_value']) === true) {
			$node[0] = (string)$data['_value'];
			$this->addLanguageAttribute(node: $node, data: $data);
		} elseif (is_string($data) === true) {
			$node[0] = $data;
		}
	}//end addLanguageTextChild()

	/**
	 * Add the xml:lang attribute from the first key that holds one, including the import service's double underscore forms.
	 *
	 * @param \SimpleXMLElement $node The node.
	 * @param array $data The data that may hold the language.
	 *
	 * @return void
	 */
	private function addLanguageAttribute(\SimpleXMLElement $node, array $data): void {
		foreach (['xml:lang', '_xml:lang', '_xml__lang', 'xml_lang'] as $longKey) {
			if (isset($data[$longKey]) === true) {
				$node->addAttribute('xml:lang', $data[$longKey], 'http://www.w3.org/XML/1998/namespace');
				return;
			}
		}
	}//end addLanguageAttribute()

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
		$this->logger->info(
			'Converting from OpenRegister objects back to ArchiMate format',
			[
				'total_objects' => count($objects),
			]
		);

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
			$this->logger->debug(
				'Processing objects for schema type',
				[
					'schema_type' => $schemaType,
					'object_count' => count($schemaObjects),
				]
			);

			foreach ($schemaObjects as $object) {
				$section = $this->mapSchemaTypeToSection(schemaType: $schemaType);
				$identifier = $object['identifier'] ?? '';
				$xmlData = json_decode($object['xml_data'] ?? '{}', true);

				if ($section === 'model_metadata') {
					$archiMateData['model_metadata'] = $xmlData;
					$this->logger->debug(
						'Added model metadata',
						[
							'identifier' => $identifier,
						]
					);
				} else {
					$archiMateData[$section][$identifier] = $xmlData;
					$this->logger->debug(
						'Added section object',
						[
							'section' => $section,
							'identifier' => $identifier,
							'schema_type' => $schemaType,
						]
					);
				}
			}//end foreach
		}//end foreach

		// Reconstruct the proper nested XML structure for export.
		$archiMateData = $this->reconstructNestedXmlStructure(archiMateData: $archiMateData);

		$this->logger->info(
			'Conversion completed',
			[
				'sections' => array_keys($archiMateData),
			]
		);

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
				$schemaType = $schemaIdMap[$schemaId];

				if (isset($organizedObjects[$schemaType]) === false) {
					$organizedObjects[$schemaType] = [];
				}

				$organizedObjects[$schemaType][] = $object;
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
			$items = [];
			foreach ($archiMateData['organizations'] as $org) {
				$items[] = $org;
			}

			$archiMateData['organizations'] = [
				'item' => $items,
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
		$startTime = microtime(true);
		$this->lastSkippedConnections = 0;
		$this->logger->info(
			'Starting organization ArchiMate export',
			[
				'organization' => $orgName,
				'gebruik_count' => count($gebruikData),
				'modules_count' => count($modulesData),
				'deelnames_count' => count($deelnamesData),
				'options' => $options,
			]
		);

		// Step 1: Get all base GEMMA objects.
		$baseObjects = $this->getObjectsFromDatabase(
			objectService: $objectService,
			registerId: $registerId,
			schemaIdMap: $schemaIdMap
		);

		// Step 2: Ensure Bron property definition.
		$sourcePropDefId = $this->ensureSourcePropertyDefinition(baseObjects: $baseObjects);

		// Step 3: Build lookup maps and generate elements per data type.
		$gebruiktAppElements = [];
		$gebruiktRelationships = [];
		if (($options['modules'] ?? true) === true) {
			[$moduleRefMap, $moduleNameMap] = $this->buildModuleLookupMaps(
				gebruikData: $gebruikData,
				modulesData: $modulesData
			);
			$gebruiktAppElements = $this->generateApplicationElements(
				moduleRefMap: $moduleRefMap,
				moduleNameMap: $moduleNameMap,
				sourcePropDefId: $sourcePropDefId
			);
			$gebruiktRelationships = $this->generateSpecializationRelationships(
				moduleRefMap: $moduleRefMap,
				sourcePropDefId: $sourcePropDefId
			);
		}

		$deelnamesAppElements = [];
		$deelnamesRelationships = [];
		if (($options['deelnames'] ?? false) === true && empty($deelnamesData) === false) {
			[$deelnameRefMap, $deelnameNameMap] = $this->buildModuleLookupMaps(
				gebruikData: $deelnamesData,
				modulesData: $modulesData
			);
			$deelnamesAppElements = $this->generateApplicationElements(
				moduleRefMap: $deelnameRefMap,
				moduleNameMap: $deelnameNameMap,
				sourcePropDefId: $sourcePropDefId,
				prefix: 'deelname',
				kind: 'shared',
				partnerMap: $this->buildPartnerMap(deelnamesData: $deelnamesData)
			);
			$deelnamesRelationships = $this->generateSpecializationRelationships(
				moduleRefMap: $deelnameRefMap,
				sourcePropDefId: $sourcePropDefId,
				prefix: 'deelname'
			);
		}

		// Merge all elements and relationships for view enrichment.
		$allAppElements = array_merge($gebruiktAppElements, $deelnamesAppElements);
		$allRelationships = array_merge($gebruiktRelationships, $deelnamesRelationships);

		// Step 4: Copy and enrich views with all elements.
		$viewCopies = $this->copyAndEnrichViews(
			baseObjects: $baseObjects,
			orgName: $orgName,
			appElements: $allAppElements,
			relationships: $allRelationships,
			sourcePropDefId: $sourcePropDefId
		);

		// Step 4b: The organisation's connections as flows (REQ-CDX-004), in the model only.
		$flows = [];
		if (($options['connections'] ?? false) === true) {
			$written = (new ConnectionFlows())->flows(
				connections: $connectionsData,
				elements: array_merge(self::elementIdentifiers(baseObjects: $baseObjects), self::applicationIdentifiers(appElements: $allAppElements)),
				sourcePropDefId: $sourcePropDefId
			);
			$flows = $written['relationships'];
			$this->lastSkippedConnections = $written['skipped'];
		}

		// Step 5: Build SWC organization folders with typed structure.
		$swcFolders = $this->buildSwcOrganizationFolders(
			gebruiktAppElements: $gebruiktAppElements,
			deelnamesAppElements: $deelnamesAppElements,
			relationships: $allRelationships,
			viewCopies: $viewCopies
		);

		// Step 6: Assemble into XML.
		$xml = $this->assembleOrganizationXml(
			baseObjects: $baseObjects,
			orgName: $orgName,
			appElements: $allAppElements,
			relationships: array_merge($allRelationships, $flows),
			viewCopies: $viewCopies,
			swcFolders: $swcFolders,
			sourcePropDefId: $sourcePropDefId
		);

		$totalTime = microtime(true) - $startTime;
		$this->logger->info(
			'Organization ArchiMate export completed',
			[
				'organization' => $orgName,
				'gebruikt_elements' => count($gebruiktAppElements),
				'deelnames_elements' => count($deelnamesAppElements),
				'relationships' => count($allRelationships),
				'view_copies' => count($viewCopies),
				'total_time_seconds' => round($totalTime, 3),
			]
		);

		return $xml;
	}//end exportOrganizationArchiMateXml()

	/**
	 * Build lookup maps from gebruik and modules data.
	 *
	 * @param array $gebruikData The gebruik data.
	 * @param array $modulesData The modules data.
	 *
	 * @return array Array of [moduleRefMap, moduleNameMap].
	 */
	private function buildModuleLookupMaps(array $gebruikData, array $modulesData): array {
		// ModuleId => name, from the modules, then from the usages for modules not listed.
		$moduleNameMap = [];
		foreach ($modulesData as $module) {
			if (is_object($module) === true && method_exists($module, 'jsonSerialize') === true) {
				$module = $module->jsonSerialize();
			}

			$id = $module['id'] ?? $module['@self']['id'] ?? null;
			$name = $module['name'] ?? $module['@self']['name'] ?? null;
			if ($id !== null && $name !== null) {
				$moduleNameMap[$id] = $name;
			}
		}

		// ModuleId => [refCompIdentifiers].
		$moduleRefMap = [];
		foreach ($gebruikData as $usage) {
			if (is_object($usage) === true && method_exists($usage, 'jsonSerialize') === true) {
				$usage = $usage->jsonSerialize();
			}

			$moduleId = $usage['module'] ?? null;
			if ($moduleId === null) {
				continue;
			}

			if (isset($moduleNameMap[$moduleId]) === false) {
				$moduleNameMap[$moduleId] = $usage['moduleName'] ?? $usage['@self']['name'] ?? 'Module';
			}

			$refComps = $usage['usedForReferenceComponents'] ?? [];
			if (is_array($refComps) === true) {
				$moduleRefMap = $this->addUsageReferenceComponents(moduleRefMap: $moduleRefMap, moduleId: $moduleId, refComps: $refComps);
			}
		}

		$this->logger->debug(
			'Module lookup maps built',
			[
				'modules_with_refs' => count($moduleRefMap),
				'modules_with_names' => count($moduleNameMap),
			]
		);

		return [$moduleRefMap, $moduleNameMap];
	}//end buildModuleLookupMaps()

	/**
	 * Add the reference components a usage is used for, as ArchiMate identifiers (id-{uuid}), once per module.
	 *
	 * @param array<string, array<int, string>> $moduleRefMap The module to identifiers map so far.
	 * @param mixed $moduleId The module id.
	 * @param array $refComps The reference components: uuid strings or objects with an id or uuid.
	 *
	 * @return array<string, array<int, string>> The map.
	 */
	private function addUsageReferenceComponents(array $moduleRefMap, mixed $moduleId, array $refComps): array {
		foreach ($refComps as $refComp) {
			$refCompUuid = ($refComp['id'] ?? $refComp['uuid'] ?? null);
			if (is_string($refComp) === true) {
				$refCompUuid = $refComp;
			}

			if ($refCompUuid === null) {
				continue;
			}

			$refCompIdentifier = 'id-' . $refCompUuid;
			if (in_array($refCompIdentifier, ($moduleRefMap[$moduleId] ?? [])) === false) {
				$moduleRefMap[$moduleId][] = $refCompIdentifier;
			}
		}

		return $moduleRefMap;
	}//end addUsageReferenceComponents()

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
			if (is_object($usage) === true && method_exists($usage, 'jsonSerialize') === true) {
				$usage = $usage->jsonSerialize();
			}

			if (is_array($usage) === false) {
				continue;
			}

			$moduleId = $usage['module'] ?? null;
			if (is_string($moduleId) === false && is_int($moduleId) === false) {
				continue;
			}

			$partner = $this->partnerNameOf(usage: $usage);

			if (is_string($partner) === false || $partner === '') {
				continue;
			}

			$partnerMap[$moduleId] ??= [];
			if (in_array($partner, $partnerMap[$moduleId], true) === false) {
				$partnerMap[$moduleId][] = $partner;
			}
		}//end foreach

		return $partnerMap;
	}//end buildPartnerMap()

	/**
	 * The name of the organisation behind a shared usage.
	 *
	 * @param array $usage The shared usage.
	 *
	 * @return mixed The `_sourceOrganization`, else the consumer's name, else null.
	 */
	private function partnerNameOf(array $usage): mixed {
		$partner = $usage['_sourceOrganization'] ?? null;
		if (empty($partner) === true && is_array($usage['consumer'] ?? null) === true) {
			$partner = $usage['consumer']['name'] ?? null;
		}

		return $partner;
	}//end partnerNameOf()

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
	 * @param string $prefix Optional prefix for IDs.
	 * @param string $kind own for the organisation's own applications, shared for deelnames.
	 * @param array $partnerMap Module ID to the names of the partners sharing it.
	 *
	 * @return array Array of element data arrays ready for XML generation.
	 */
	private function generateApplicationElements(
		array $moduleRefMap,
		array $moduleNameMap,
		string $sourcePropDefId,
		string $prefix = '',
		string $kind = 'own',
		array $partnerMap = [],
	): array {
		$elements = [];
		$idPrefix = 'id-swc-app-';
		if ($prefix !== '') {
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

		$this->logger->debug(
			'Generated specialization relationships',
			['count' => count($relationships), 'prefix' => $prefix]
		);
		return $relationships;
	}//end generateSpecializationRelationships()

	/**
	 * Copy qualifying views and inject application nodes.
	 *
	 * @param array $baseObjects The base objects from database.
	 * @param string $orgName The organization name.
	 * @param array $appElements Application elements.
	 * @param array $relationships Relationship data.
	 * @param string $sourcePropDefId Bron property definition ID.
	 *
	 * @return array Array of enriched view data arrays.
	 */
	private function copyAndEnrichViews(
		array $baseObjects,
		string $orgName,
		array $appElements,
		array $relationships,
		string $sourcePropDefId,
	): array {
		$viewCopies = [];

		// Build a reverse lookup: refCompIdentifier => [(appIdentifier, relIdentifier, moduleName)].
		// Derived from the actual generated elements and relationships (handles all prefixes).
		$refCompApps = $this->buildRefCompApps(appElements: $appElements, relationships: $relationships);

		// Iterate view objects.
		foreach ($baseObjects as $obj) {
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
			$viewCopy['name'] = ['_value' => $viewName . ' ' . $orgName];

			// Add Bron property to view.
			$viewCopy = $this->addSourceProperty(data: $viewCopy, sourcePropDefId: $sourcePropDefId);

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
		$elementMap = [];
		foreach ($appElements as $el) {
			$elementMap[$el['identifier']] = $el;
		}

		$refCompApps = [];
		$ownModules = [];
		foreach ($relationships as $rel) {
			$element = $elementMap[$rel['source']] ?? [];
			$kind = ($element['kind'] ?? 'own');
			if ($kind === 'own' && isset($element['moduleId']) === true) {
				$ownModules[$rel['target']][(string)$element['moduleId']] = true;
			}
		}

		foreach ($relationships as $rel) {
			$appIdentifier = $rel['source'];
			$refCompIdentifier = $rel['target'];
			$element = $elementMap[$appIdentifier] ?? [];
			$kind = ($element['kind'] ?? 'own');
			$moduleId = $element['moduleId'] ?? null;

			if ($kind === 'shared' && $moduleId !== null
				&& isset($ownModules[$refCompIdentifier][(string)$moduleId]) === true
			) {
				continue;
			}

			$refCompApps[$refCompIdentifier] ??= [];
			$refCompApps[$refCompIdentifier][] = [
				'appIdentifier' => $appIdentifier,
				'relIdentifier' => $rel['identifier'],
				'name' => $element['name'] ?? 'Module',
				'kind' => $kind,
				'partner' => $element['partner'] ?? null,
			];
		}

		return $refCompApps;
	}//end buildRefCompApps()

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

		foreach ($properties as $prop) {
			if (is_array($prop) === false) {
				continue;
			}

			// Check property definition name or ref.
			$value = $prop['value']['_value'] ?? $prop['value'] ?? null;
			// We look for a property whose name contains "Titel view SWC".
			// This is stored as the property's propertyDefinitionRef linking to a named definition.
			// For now, check if the property key/label matches.
			$propName = $prop['_name'] ?? $prop['name'] ?? '';
			if (is_string($propName) === true && stripos($propName, 'Titel view SWC') !== false && $value !== null) {
				if (is_string($value) === true) {
					return $value;
				}

				return null;
			}
		}

		return null;
	}//end getViewSwcTitle()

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

		if (isset($data['properties']) === false) {
			$data['properties'] = ['property' => [$sourceProp]];
		} elseif (isset($data['properties']['property']) === true) {
			if (isset($data['properties']['property']['_propertyDefinitionRef']) === true) {
				// Single property, convert to list.
				$data['properties']['property'] = [$data['properties']['property'], $sourceProp];
			} else {
				$data['properties']['property'][] = $sourceProp;
			}
		} else {
			$data['properties']['property'] = [$sourceProp];
		}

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
			if (is_array($node) === false) {
				continue;
			}

			$elementRef = $node['_elementRef'] ?? $node['_attributes']['elementRef'] ?? null;

			if ($elementRef !== null && isset($refCompApps[$elementRef]) === true) {
				$node = $this->injectApplicationNodes(
					node: $node,
					elementRef: $elementRef,
					apps: $refCompApps[$elementRef],
					newConnections: $newConnections
				);
			}

			// Recurse into nested nodes.
			if (isset($node['node']) === true && is_array($node['node']) === true) {
				$nestedNodes = $node['node'];
				if ($this->isList(arr: $nestedNodes) === false) {
					$nestedNodes = [$nestedNodes];
				}

				$node['node'] = $this->processNodesForInjection(
					nodes: $nestedNodes,
					refCompApps: $refCompApps,
					newConnections: $newConnections
				);
			}
		}//end foreach

		unset($node);

		return $nodes;
	}//end processNodesForInjection()

	/**
	 * Stack a child node for each application inside a reference component node, and record a connection to the parent for each.
	 *
	 * @param array $node The reference component node.
	 * @param string $elementRef The element the node shows.
	 * @param array $apps The applications to inject.
	 * @param array $newConnections The connections to add, appended to.
	 *
	 * @return array The node with the injected children.
	 */
	private function injectApplicationNodes(array $node, string $elementRef, array $apps, array &$newConnections): array {
		$parentW = (int)($node['_w'] ?? $node['_attributes']['w'] ?? 120);
		$parentH = (int)($node['_h'] ?? $node['_attributes']['h'] ?? 80);
		$parentIdentifier = $node['_identifier'] ?? $node['_attributes']['identifier'] ?? null;

		// Child node geometry.
		$childW = max($parentW - 20, 40);
		$childH = 18;
		$gap = 2;
		$childX = 10;

		// Ensure nested nodes array.
		if (isset($node['node']) === false) {
			$node['node'] = [];
		} elseif ($this->isList(arr: $node['node']) === false) {
			$node['node'] = [$node['node']];
		}

		$existingChildCount = count($node['node']);

		foreach ($apps as $index => $app) {
			$stackIndex = $existingChildCount + $index;
			$childY = $parentH - 5 - (($stackIndex + 1) * ($childH + $gap));
			if ($childY < 20) {
				$childY = 20 + ($stackIndex * ($childH + $gap));
			}

			$childNodeId = 'id-swc-node-' . $app['appIdentifier'] . '-' . str_replace('id-', '', $elementRef);

			$node['node'][] = [
				'_identifier' => $childNodeId,
				'_elementRef' => $app['appIdentifier'],
				'_xsi__type' => 'Element',
				'_x' => (string)$childX,
				'_y' => (string)max(20, $childY),
				'_w' => (string)$childW,
				'_h' => (string)$childH,
				'style' => $this->applicationNodeStyle(kind: $app['kind'] ?? 'own'),
			];

			// A connection for the relationship.
			if (empty($parentIdentifier) === false) {
				$newConnections[] = [
					'_identifier' => 'id-swc-conn-' . str_replace('id-swc-rel-', '', $app['relIdentifier']),
					'_relationshipRef' => $app['relIdentifier'],
					'_source' => $childNodeId,
					'_target' => $parentIdentifier,
					'_xsi__type' => 'Relationship',
				];
			}
		}

		return $node;
	}//end injectApplicationNodes()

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
	 * @param array $gebruiktAppElements Gebruikt application elements.
	 * @param array $deelnamesAppElements Deelnames application elements.
	 * @param array $relationships Relationship data.
	 * @param array $viewCopies View copy data.
	 *
	 * @return array Organization items for the SWC folders.
	 */
	private function buildSwcOrganizationFolders(
		array $gebruiktAppElements,
		array $deelnamesAppElements,
		array $relationships,
		array $viewCopies,
	): array {
		$folders = [];

		// Typed application folders — only created when data exists.
		if (empty($gebruiktAppElements) === false) {
			$items = [];
			foreach ($gebruiktAppElements as $el) {
				$items[] = ['_identifierRef' => $el['identifier']];
			}

			$folders[] = [
				'label' => ['_value' => 'Gebruikt (Stackiq)'],
				'items' => $items,
			];
		}

		if (empty($deelnamesAppElements) === false) {
			$items = [];
			foreach ($deelnamesAppElements as $el) {
				$items[] = ['_identifierRef' => $el['identifier']];
			}

			$folders[] = [
				'label' => ['_value' => 'Deelnames (Stackiq)'],
				'items' => $items,
			];
		}

		// Shared folders — always present when data exists.
		if (empty($relationships) === false) {
			$relItems = [];
			foreach ($relationships as $rel) {
				$relItems[] = ['_identifierRef' => $rel['identifier']];
			}

			$folders[] = [
				'label' => ['_value' => 'Relaties (Stackiq)'],
				'items' => $relItems,
			];
		}

		if (empty($viewCopies) === false) {
			$viewItems = [];
			foreach ($viewCopies as $vc) {
				$viewItems[] = ['_identifierRef' => $vc['identifier']];
			}

			$folders[] = [
				'label' => ['_value' => 'Views (Stackiq)'],
				'items' => $viewItems,
			];
		}

		return $folders;
	}//end buildSwcOrganizationFolders()

	/**
	 * Assemble the final organization-specific ArchiMate XML.
	 *
	 * @param array $baseObjects The base objects.
	 * @param string $orgName The organization name.
	 * @param array $appElements Application elements.
	 * @param array $relationships Relationship data.
	 * @param array $viewCopies View copy data.
	 * @param array $swcFolders SWC folder data.
	 * @param string $sourcePropDefId Bron property definition ID.
	 *
	 * @return string The assembled XML string.
	 */
	private function assembleOrganizationXml(
		array $baseObjects,
		string $orgName,
		array $appElements,
		array $relationships,
		array $viewCopies,
		array $swcFolders,
		string $sourcePropDefId,
	): string {
		$modelMetadata = $this->extractModelMetadata(objects: $baseObjects);
		$propDefMap = $modelMetadata['propertyDefinitionMap'] ?? [];

		$xml = $this->createCleanArchiMateXml(modelMetadata: $modelMetadata);
		$this->replaceModelName(xml: $xml, modelName: 'Stackiq ' . $orgName);

		$objectsBySection = $this->groupObjectsBySection(baseObjects: $baseObjects);

		$elementsFolder = $xml->addChild('elements');
		$this->addSectionObjects(folder: $elementsFolder, objects: ($objectsBySection['element'] ?? []), sectionName: 'elements', propDefMap: $propDefMap);
		$hasSharedBy = $this->addAppElements(elementsFolder: $elementsFolder, appElements: $appElements);

		$relsFolder = $xml->addChild('relationships');
		$this->addSectionObjects(
			folder: $relsFolder,
			objects: ($objectsBySection['relationship'] ?? []),
			sectionName: 'relationships',
			propDefMap: $propDefMap
		);
		$this->addSwcRelationships(relsFolder: $relsFolder, relationships: $relationships);

		$propDefsFolder = $xml->addChild('propertyDefinitions');
		$this->addSectionObjects(
			folder: $propDefsFolder,
			objects: ($objectsBySection['property_definition'] ?? []),
			sectionName: 'property_definitions',
			propDefMap: $propDefMap
		);
		$this->addSwcPropertyDefinitions(
			propDefsFolder: $propDefsFolder,
			relationships: $relationships,
			sourcePropDefId: $sourcePropDefId,
			hasSharedBy: $hasSharedBy
		);

		$orgsFolder = $xml->addChild('organizations');
		$this->addOrganizationTree(orgsFolder: $orgsFolder, objects: ($objectsBySection['organization'] ?? []));
		$this->addSwcOrganizationFolder(orgsFolder: $orgsFolder, orgName: $orgName, swcFolders: $swcFolders);

		$diagramsFolder = $xml->addChild('views')->addChild('diagrams');
		$this->addSectionObjects(folder: $diagramsFolder, objects: ($objectsBySection['view'] ?? []), sectionName: 'views', propDefMap: $propDefMap);
		foreach ($viewCopies as $vc) {
			$viewNode = $diagramsFolder->addChild('view');
			$this->addViewDataToXmlNode(viewNode: $viewNode, viewData: $vc['xml']);
		}

		return $this->formatXmlOutput(xmlString: $xml->asXML());
	}//end assembleOrganizationXml()

	/**
	 * Replace the model's name with the organisation's model name.
	 *
	 * @param \SimpleXMLElement $xml The model.
	 * @param string $modelName The new name.
	 *
	 * @return void
	 */
	private function replaceModelName(\SimpleXMLElement $xml, string $modelName): void {
		foreach ($xml->children() as $child) {
			if ($child->getName() === 'name') {
				$dom = dom_import_simplexml($child);
				$dom->parentNode->removeChild($dom);
				break;
			}
		}

		$nameEl = $xml->addChild('name', htmlspecialchars($modelName));
		$nameEl->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
	}//end replaceModelName()

	/**
	 * Group the base objects, as arrays, by their section.
	 *
	 * @param array $baseObjects The base objects.
	 *
	 * @return array<string, array> The objects per section; objects without a section are left out.
	 */
	private function groupObjectsBySection(array $baseObjects): array {
		$objectsBySection = [];
		foreach ($baseObjects as $object) {
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$object = $object->jsonSerialize();
			}

			$sectionName = $object['section'] ?? null;
			if (empty($sectionName) === false) {
				$objectsBySection[$sectionName][] = $object;
			}
		}

		return $objectsBySection;
	}//end groupObjectsBySection()

	/**
	 * Write the base objects of one section into its folder.
	 *
	 * @param \SimpleXMLElement $folder The section folder.
	 * @param array $objects The section's objects.
	 * @param string $sectionName The section name the writer knows.
	 * @param array $propDefMap The property definition map.
	 *
	 * @return void
	 */
	private function addSectionObjects(\SimpleXMLElement $folder, array $objects, string $sectionName, array $propDefMap): void {
		foreach ($objects as $obj) {
			if (is_object($obj) === true && method_exists($obj, 'jsonSerialize') === true) {
				$obj = $obj->jsonSerialize();
			}

			$this->addObjectDirectlyToXmlWithProperties(
				folder: $folder,
				object: $obj,
				sectionName: $sectionName,
				propertyDefinitionMap: $propDefMap
			);
		}
	}//end addSectionObjects()

	/**
	 * Add the Stackiq application elements.
	 *
	 * @param \SimpleXMLElement $elementsFolder The elements folder.
	 * @param array $appElements The application elements.
	 *
	 * @return boolean Whether an element names the partner that shares it.
	 */
	private function addAppElements(\SimpleXMLElement $elementsFolder, array $appElements): bool {
		$hasSharedBy = false;
		foreach ($appElements as $appEl) {
			$elNode = $elementsFolder->addChild('element');
			$elNode->addAttribute('identifier', $appEl['identifier']);
			$elNode->addAttribute('xsi:type', $appEl['xsi_type'], 'http://www.w3.org/2001/XMLSchema-instance');
			$nameChild = $elNode->addChild('name', htmlspecialchars($appEl['name']));
			$nameChild->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
			$propsEl = $elNode->addChild('properties');
			$propEl = $propsEl->addChild('property');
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
	}//end addAppElements()

	/**
	 * Add the Stackiq relationships.
	 *
	 * @param \SimpleXMLElement $relsFolder The relationships folder.
	 * @param array $relationships The relationships.
	 *
	 * @return void
	 */
	private function addSwcRelationships(\SimpleXMLElement $relsFolder, array $relationships): void {
		foreach ($relationships as $rel) {
			$relNode = $relsFolder->addChild('relationship');
			$relNode->addAttribute('identifier', $rel['identifier']);
			$relNode->addAttribute('xsi:type', $rel['xsi_type'], 'http://www.w3.org/2001/XMLSchema-instance');
			$relNode->addAttribute('source', $rel['source']);
			$relNode->addAttribute('target', $rel['target']);
			$propsEl = $relNode->addChild('properties');
			$propEl = $propsEl->addChild('property');
			$propEl->addAttribute('propertyDefinitionRef', $rel['bronPropDefId']);
			$propEl->addChild('value', 'Stackiq');
			foreach (($rel['properties'] ?? []) as $property) {
				$extraEl = $propsEl->addChild('property');
				$extraEl->addAttribute('propertyDefinitionRef', $property['ref']);
				$extraEl->addChild('value', htmlspecialchars($property['value'], ENT_XML1));
			}
		}
	}//end addSwcRelationships()

	/**
	 * Add the property definitions Stackiq's own nodes use: the connection flow
	 * properties (REQ-CDX-004), Bron when created here and Gedeeld door.
	 *
	 * @param \SimpleXMLElement $propDefsFolder The property definitions folder.
	 * @param array $relationships The relationships.
	 * @param string $sourcePropDefId The Bron property definition id.
	 * @param boolean $hasSharedBy Whether a shared element uses Gedeeld door.
	 *
	 * @return void
	 */
	private function addSwcPropertyDefinitions(
		\SimpleXMLElement $propDefsFolder,
		array $relationships,
		string $sourcePropDefId,
		bool $hasSharedBy,
	): void {
		if (str_contains(json_encode($relationships), 'id-swc-propdef-connection-') === true) {
			foreach (ConnectionFlows::PROPERTY_DEFINITIONS as $identifier => $name) {
				$this->addStringPropertyDefinition(folder: $propDefsFolder, identifier: $identifier, name: $name);
			}
		}

		if ($sourcePropDefId === 'id-swc-propdef-bron') {
			$this->addStringPropertyDefinition(folder: $propDefsFolder, identifier: $sourcePropDefId, name: 'Bron');
		}

		if ($hasSharedBy === true) {
			$this->addStringPropertyDefinition(folder: $propDefsFolder, identifier: self::SHARED_BY_PROPDEF_ID, name: 'Gedeeld door');
		}
	}//end addSwcPropertyDefinitions()

	/**
	 * Add one string property definition with a Dutch name.
	 *
	 * @param \SimpleXMLElement $folder The property definitions folder.
	 * @param string $identifier The identifier.
	 * @param string $name The name.
	 *
	 * @return void
	 */
	private function addStringPropertyDefinition(\SimpleXMLElement $folder, string $identifier, string $name): void {
		$node = $folder->addChild('propertyDefinition');
		$node->addAttribute('identifier', $identifier);
		$node->addAttribute('type', 'string');
		$nameChild = $node->addChild('name', $name);
		$nameChild->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
	}//end addStringPropertyDefinition()

	/**
	 * Write the existing organisation tree.
	 *
	 * @param \SimpleXMLElement $orgsFolder The organisations folder.
	 * @param array $objects The organisation section's objects.
	 *
	 * @return void
	 */
	private function addOrganizationTree(\SimpleXMLElement $orgsFolder, array $objects): void {
		foreach ($objects as $obj) {
			if (is_object($obj) === true && method_exists($obj, 'jsonSerialize') === true) {
				$obj = $obj->jsonSerialize();
			}

			$items = ($obj['xml'] ?? [])['item'] ?? null;
			if ($items === null) {
				continue;
			}

			if (isset($items[0]) === false) {
				$items = [$items];
			}

			foreach ($items as $itemData) {
				if (is_array($itemData) === true) {
					$itemNode = $orgsFolder->addChild('item');
					$this->addOrganizationItemToXml(itemNode: $itemNode, itemData: $itemData);
				}
			}
		}
	}//end addOrganizationTree()

	/**
	 * Add the Stackiq folder: a top-level folder named after the organisation, with sub-folders.
	 *
	 * @param \SimpleXMLElement $orgsFolder The organisations folder.
	 * @param string $orgName The organisation name.
	 * @param array $swcFolders The sub-folders.
	 *
	 * @return void
	 */
	private function addSwcOrganizationFolder(\SimpleXMLElement $orgsFolder, string $orgName, array $swcFolders): void {
		if (empty($swcFolders) === true) {
			return;
		}

		$orgFolder = $orgsFolder->addChild('item');
		$orgLabelEl = $orgFolder->addChild('label', htmlspecialchars($orgName));
		$orgLabelEl->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
		foreach ($swcFolders as $folderData) {
			$subFolder = $orgFolder->addChild('item');
			$labelEl = $subFolder->addChild('label', htmlspecialchars($folderData['label']['_value']));
			$labelEl->addAttribute('xml:lang', 'nl', 'http://www.w3.org/XML/1998/namespace');
			foreach ($folderData['items'] as $identifierRefItem) {
				$childItem = $subFolder->addChild('item');
				$childItem->addAttribute('identifierRef', $identifierRefItem['_identifierRef']);
			}
		}
	}//end addSwcOrganizationFolder()
}//end class
