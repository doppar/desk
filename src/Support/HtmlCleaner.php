<?php

namespace Doppar\Desk\Support;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text as TextNode;
use Doppar\Desk\Files\Uploads;

final class HtmlCleaner
{
    private const TAGS = [
        'p' => [], 'br' => [], 'hr' => [], 'h2' => [], 'h3' => [], 'h4' => [],
        'strong' => [], 'em' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [], 'code' => [], 'mark' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [], 'blockquote' => [], 'pre' => [],
        'a' => ['href', 'title', 'target'], 'img' => ['src', 'alt', 'title', 'width', 'height'],
        'figure' => [], 'figcaption' => [],
        'table' => [], 'caption' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];

    private const RENAMED = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'ins' => 'u', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4'];

    private const REMOVED = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet', 'template', 'noscript', 'svg', 'math', 'head', 'title', 'link', 'meta', 'base',
        'input', 'button', 'select', 'textarea', 'video', 'audio', 'canvas', 'frameset', 'noembed', 'noframes', 'xmp', 'plaintext',
    ];

    private const EMPTY = ['br', 'hr', 'img', 'td', 'th'];

    private const BLOCKS = ['p', 'hr', 'h2', 'h3', 'h4', 'ul', 'ol', 'blockquote', 'pre', 'figure', 'table', 'div'];

    public private(set) bool $hasRemoved = false;

    /**
     * Keep only the formatting that is known to be safe
     *
     * @param string $html
     * @return string
     */
    public function clean(string $html): string
    {
        $html = trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $html));

        if ($html !== '' && preg_match('/<[a-z!\/]/i', $html) !== 1 && str_contains($html, "\n")) {
            $html = '<p>' . preg_replace(['/\n{2,}/', '/\n/'], ['</p><p>', '<br>'], $html) . '</p>';
        }

        for ($turn = 0; $turn < 4 && $html !== ''; $turn++) {
            $before = $html;
            $html = $this->pass($html);

            if ($html === $before) {
                break;
            }
        }

        return $html;
    }

    /**
     * Get the text of clean HTML without its formatting
     *
     * @param string $html
     * @return string
     */
    public static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>', '</h2>', '</h3>', '</h4>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Read, clean and write the HTML once
     *
     * @param string $html
     * @return string
     */
    private function pass(string $html): string
    {
        $document = HTMLDocument::createFromString("<!DOCTYPE html><html><body>{$html}</body></html>", LIBXML_NOERROR, 'UTF-8');
        $body = $document->body;

        if ($body === null) {
            return '';
        }

        $this->visit($body);
        $this->wrap($body);

        while ($body->firstChild !== null && $this->isBlank($body->firstChild)) {
            $body->removeChild($body->firstChild);
        }

        while ($body->lastChild !== null && $this->isBlank($body->lastChild)) {
            $body->removeChild($body->lastChild);
        }

        return $this->isBlank($body) ? '' : trim($body->innerHTML);
    }

    /**
     * Determine if a node shows nothing
     *
     * @param Node $node
     * @return bool
     */
    private function isBlank(Node $node): bool
    {
        return trim(str_replace("\u{A0}", ' ', (string) $node->textContent)) === ''
            && (!$node instanceof Element || (!in_array($node->nodeName, ['HR', 'IMG', 'TABLE'], true) && $node->querySelector('img, hr, td, th') === null));
    }

    /**
     * Clean everything inside a node
     *
     * @param Node $parent
     * @return void
     */
    private function visit(Node $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof TextNode) {
                continue;
            }

            $tag = $node instanceof Element ? strtolower($node->localName) : '';

            if (!$node instanceof Element || in_array($tag, self::REMOVED, true)) {
                $this->hasRemoved = $this->hasRemoved || $node instanceof Element;
                $parent->removeChild($node);

                continue;
            }

            $this->visit($node);
            $name = self::RENAMED[$tag] ?? ($tag === 'div' && !$this->hasBlocks($node) && $parent->nodeName !== 'P' ? 'p' : $tag);

            if (!isset(self::TAGS[$name]) || !$this->isUseful($node, $name)) {
                $this->unwrap($node);

                continue;
            }

            if (!$node->hasChildNodes() && !in_array($name, self::EMPTY, true)) {
                $parent->removeChild($node);

                continue;
            }

            $this->rebuild($node, $name);
        }
    }

    /**
     * Replace an element by one with the safe attributes only
     *
     * @param Element $element
     * @param string $name
     * @return void
     */
    private function rebuild(Element $element, string $name): void
    {
        $clean = $element->ownerDocument?->createElement($name);

        if ($clean === null) {
            return;
        }

        foreach (self::TAGS[$name] as $attribute) {
            $value = $this->attribute($attribute, trim((string) $element->getAttribute($attribute)));

            if ($value !== null) {
                $clean->setAttribute($attribute, $value);
            }
        }

        if ($name === 'img' && !$clean->hasAttribute('alt')) {
            $clean->setAttribute('alt', '');
        }

        if ($clean->hasAttribute('target')) {
            $clean->setAttribute('rel', 'noopener');
        }

        while ($element->firstChild !== null) {
            $clean->appendChild($element->firstChild);
        }

        $element->replaceWith($clean);
    }

    /**
     * Get the safe value of an attribute
     *
     * @param string $name
     * @param string $value
     * @return string|null
     */
    private function attribute(string $name, string $value): ?string
    {
        return match (true) {
            $value === '' => null,
            $name === 'href' => $this->isSafeAddress($value, '/^(https?|mailto|tel):/i') ? $value : null,
            $name === 'src' => $this->isSafeAddress($value, '/^(https?|' . rtrim(Uploads::PREFIX, ':') . '):/i') ? $value : null,
            $name === 'target' => $value === '_blank' ? $value : null,
            in_array($name, ['width', 'height', 'colspan', 'rowspan', 'start'], true) => preg_match('/^\d{1,4}$/D', $value) === 1 ? $value : null,
            default => $value,
        };
    }

    /**
     * Determine if an address is relative or uses one of the known protocols
     *
     * @param string $address
     * @param string $protocols
     * @return bool
     */
    private function isSafeAddress(string $address, string $protocols): bool
    {
        if (preg_match('/[\x00-\x20\x7F]/', $address) === 1) {
            return false;
        }

        return preg_match($protocols, $address) === 1 || preg_match('/^[^\/?#]*:/', $address) !== 1;
    }

    /**
     * Determine if an element means something where it is, with the attributes that are left
     *
     * @param Element $element
     * @param string $name
     * @return bool
     */
    private function isUseful(Element $element, string $name): bool
    {
        if ($name === 'li' && !in_array($element->parentNode?->nodeName, ['UL', 'OL'], true)) {
            return false;
        }

        $needed = ['a' => 'href', 'img' => 'src'][$name] ?? null;

        return $needed === null || $this->attribute($needed, trim((string) $element->getAttribute($needed))) !== null;
    }

    /**
     * Replace an element by what is inside it
     *
     * @param Element $element
     * @return void
     */
    private function unwrap(Element $element): void
    {
        $element->replaceWith(...iterator_to_array($element->childNodes));
    }

    /**
     * Determine if an element has paragraphs, lists or other blocks right inside it
     *
     * @param Element $element
     * @return bool
     */
    private function hasBlocks(Element $element): bool
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof Element && in_array(strtolower($child->localName), self::BLOCKS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Put loose text into paragraphs
     *
     * @param Element $body
     * @return void
     */
    private function wrap(Element $body): void
    {
        $paragraph = null;

        foreach (iterator_to_array($body->childNodes) as $node) {
            if ($node instanceof Element && in_array(strtolower($node->localName), self::BLOCKS, true)) {
                $paragraph = null;

                continue;
            }

            if ($paragraph === null) {
                if (trim((string) $node->textContent) === '' && !$node instanceof Element) {
                    continue;
                }

                $paragraph = $body->ownerDocument?->createElement('p');

                if ($paragraph === null) {
                    return;
                }

                $body->insertBefore($paragraph, $node);
            }

            $paragraph->appendChild($node);
        }
    }
}
