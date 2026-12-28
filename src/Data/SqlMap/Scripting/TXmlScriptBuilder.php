<?php

/**
 * TXmlScriptBuilder class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\TPropertyValue;

/**
 * TXmlScriptBuilder builds the {@see ISqlNode} tree of a statement element.
 *
 * The builder reads the text and the dynamic SQL elements in the body of a
 * statement element:
 *
 * | Element | Node |
 * |---|---|
 * | text, CDATA | {@see TStaticTextSqlNode}, or {@see TTextSqlNode} when the text has a `$` |
 * | `<if>` | {@see TIfSqlNode} |
 * | `<choose>`, `<when>`, `<otherwise>` | {@see TChooseSqlNode} |
 * | `<trim>` | {@see TTrimSqlNode} |
 * | `<where>` | {@see TWhereSqlNode} |
 * | `<set>` | {@see TSetSqlNode} |
 * | `<foreach>` | {@see TForEachSqlNode} |
 * | `<bind>` | {@see TBindSqlNode} |
 * | `<dynamic>`, `<isNull>`, `<isEqual>`, and the other iBATIS conditional elements | {@see TConditionalTagSqlNode} |
 * | `<iterate>` | {@see TIterateTagSqlNode} |
 *
 * `<selectKey>` and the iBATIS.NET `<generate>` elements are skipped. `<include>`
 * elements are resolved before the builder runs. Any other element is a
 * configuration error.
 *
 * {@see getIsDynamic} reports whether the last built tree needs evaluation for
 * each execution. A tree without dynamic elements and substitutions is static and
 * {@see getStaticText} returns its SQL text.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TXmlScriptBuilder
{
	private bool $_isDynamic = false;
	private string $_staticText = '';
	private string $_configFile;
	private bool $_legacyTokens;

	/**
	 * @param string $configFile mapping file name, for error messages.
	 * @param bool $legacyTokens whether text with only iBATIS `$property$`
	 * substitutions stays static, for {@see \Prado\Data\SqlMap\Statements\TSimpleDynamicSql}.
	 */
	public function __construct(string $configFile = '', bool $legacyTokens = true)
	{
		$this->_configFile = $configFile;
		$this->_legacyTokens = $legacyTokens;
	}

	/**
	 * @return bool whether the last built tree has a dynamic element or a `${}` substitution.
	 */
	public function getIsDynamic(): bool
	{
		return $this->_isDynamic;
	}

	/**
	 * @return string the concatenated text of the last built tree. It is the
	 * complete SQL text when the tree is not dynamic.
	 */
	public function getStaticText(): string
	{
		return $this->_staticText;
	}

	/**
	 * Builds the node tree of a statement element.
	 * @param \DOMNode ...$elements statement elements. The trees of several
	 * elements are joined in order, as for a statement that extends another.
	 * @throws TSqlMapConfigurationException if the body has an unknown element or an invalid expression.
	 * @return TMixedSqlNode root node.
	 */
	public function build(\DOMNode ...$elements): TMixedSqlNode
	{
		$this->_isDynamic = false;
		$this->_staticText = '';
		$contents = [];
		foreach ($elements as $element) {
			array_push($contents, ...$this->parseChildren($element, true));
		}
		return new TMixedSqlNode($contents);
	}

	/**
	 * Builds the nodes for the children of an element.
	 * @param \DOMNode $parent parent element.
	 * @param bool $root whether the parent is the statement element.
	 * @return ISqlNode[] child nodes.
	 */
	protected function parseChildren(\DOMNode $parent, bool $root = false): array
	{
		$contents = [];
		foreach ($parent->childNodes as $child) {
			if ($child instanceof \DOMText) {
				$text = $child->nodeValue;
				if ($root) {
					$this->_staticText .= $text;
				}
				if (strpos($text, '$') !== false) {
					$contents[] = new TTextSqlNode($text);
					if (strpos($text, '${') !== false || (!$this->_legacyTokens && TTextSqlNode::isDynamicText($text))) {
						$this->_isDynamic = true;
					}
				} elseif (trim($text) !== '') {
					$contents[] = new TStaticTextSqlNode($text);
				}
			} elseif ($child instanceof \DOMElement) {
				$node = $this->parseElement($child);
				if ($node !== null) {
					$contents[] = $node;
					$this->_isDynamic = true;
				}
			}
		}
		return $contents;
	}

	/**
	 * Builds the node for a dynamic SQL element.
	 * @param \DOMElement $element dynamic SQL element.
	 * @throws TSqlMapConfigurationException if the element is unknown or lacks a required attribute.
	 * @return ?ISqlNode the node, null for an element that produces no SQL.
	 */
	protected function parseElement(\DOMElement $element): ?ISqlNode
	{
		$tag = strtolower($element->localName);
		if ($tag === 'iterate') {
			$this->markIterateIndex($element);
			return new TIterateTagSqlNode($tag, $this->parseContents($element), $this->getAttributes($element));
		}
		if (in_array($tag, TConditionalTagSqlNode::TAGS, true)) {
			return new TConditionalTagSqlNode($tag, $this->parseContents($element), $this->getAttributes($element));
		}
		switch ($element->localName) {
			case 'selectKey':
			case 'generate':
				return null;
			case 'if':
				return new TIfSqlNode($this->requireAttribute($element, 'test'), $this->parseContents($element));
			case 'choose':
				return $this->parseChoose($element);
			case 'trim':
				return new TTrimSqlNode(
					$this->parseContents($element),
					$this->getAttribute($element, 'prefix'),
					$this->getAttribute($element, 'prefixOverrides'),
					$this->getAttribute($element, 'suffix'),
					$this->getAttribute($element, 'suffixOverrides')
				);
			case 'where':
				return new TWhereSqlNode($this->parseContents($element));
			case 'set':
				return new TSetSqlNode($this->parseContents($element));
			case 'foreach':
				return new TForEachSqlNode(
					$this->requireAttribute($element, 'collection'),
					$this->parseContents($element),
					$this->getAttribute($element, 'item'),
					$this->getAttribute($element, 'index'),
					$this->getAttribute($element, 'open'),
					$this->getAttribute($element, 'close'),
					$this->getAttribute($element, 'separator'),
					TPropertyValue::ensureBoolean($this->getAttribute($element, 'nullable') ?? 'false')
				);
			case 'provider':
				return new TProviderSqlNode($this->requireAttribute($element, 'type'), $this->requireAttribute($element, 'method'));
			case 'bind':
				return new TBindSqlNode($this->requireAttribute($element, 'name'), $this->requireAttribute($element, 'value'));
		}
		throw new TSqlMapConfigurationException(
			'sqlmap_unknown_dynamic_element',
			$element->localName,
			$this->_configFile,
			$this->describe($element)
		);
	}

	/**
	 * @param \DOMElement $element `<choose>` element.
	 * @return TChooseSqlNode choose node.
	 */
	protected function parseChoose(\DOMElement $element): TChooseSqlNode
	{
		$whenNodes = [];
		$otherwise = null;
		foreach ($element->childNodes as $child) {
			if (!$child instanceof \DOMElement) {
				continue;
			}
			if ($child->localName === 'when') {
				$whenNodes[] = new TIfSqlNode($this->requireAttribute($child, 'test'), $this->parseContents($child));
			} elseif ($child->localName === 'otherwise' && $otherwise === null) {
				$otherwise = $this->parseContents($child);
			} else {
				throw new TSqlMapConfigurationException(
					'sqlmap_unknown_dynamic_element',
					$child->localName,
					$this->_configFile,
					$this->describe($element)
				);
			}
		}
		return new TChooseSqlNode($whenNodes, $otherwise);
	}

	private function parseContents(\DOMElement $element): TMixedSqlNode
	{
		return new TMixedSqlNode($this->parseChildren($element));
	}

	/**
	 * Replaces `[]` in the text of an `<iterate>` element with the index placeholder
	 * of {@see TIterateTagSqlNode}.
	 * @param \DOMElement $element `<iterate>` element.
	 */
	private function markIterateIndex(\DOMElement $element): void
	{
		foreach ($element->childNodes as $child) {
			if ($child instanceof \DOMCharacterData) {
				$child->data = str_replace('[]', '[' . TIterateTagSqlNode::INDEX_NAME . ']', $child->data);
			} elseif ($child instanceof \DOMElement) {
				$this->markIterateIndex($child);
			}
		}
	}

	/**
	 * @param \DOMElement $element element.
	 * @return array<string, string> attribute values indexed by name.
	 */
	private function getAttributes(\DOMElement $element): array
	{
		$attributes = [];
		foreach ($element->attributes as $attribute) {
			$attributes[$attribute->nodeName] = $attribute->nodeValue;
		}
		return $attributes;
	}

	private function getAttribute(\DOMElement $element, string $name): ?string
	{
		return $element->hasAttribute($name) ? $element->getAttribute($name) : null;
	}

	private function requireAttribute(\DOMElement $element, string $name): string
	{
		if (!$element->hasAttribute($name)) {
			throw new TSqlMapConfigurationException(
				'sqlmap_dynamic_element_attribute_required',
				$name,
				$element->localName,
				$this->_configFile,
				$this->describe($element)
			);
		}
		return $element->getAttribute($name);
	}

	/**
	 * @param \DOMElement $element element to describe.
	 * @return string the opening tag of the element, for error messages.
	 */
	private function describe(\DOMElement $element): string
	{
		$tag = '<' . $element->nodeName;
		foreach ($element->attributes as $attribute) {
			$tag .= ' ' . $attribute->nodeName . '="' . $attribute->nodeValue . '"';
		}
		return $tag . '>';
	}
}
