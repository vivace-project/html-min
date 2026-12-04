<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Tests\Support;

use Vivace\HtmlMin\Internal\Js;

/**
 * Oracle for the test suite: parses input and output with the spec-compliant HTML5 parser of PHP 8.4
 * (Dom\HTMLDocument, lexbor) and reports every difference a browser would see.
 *
 * Compared: element tree, attribute values, raw text (script/style/textarea/title/pre) and the rendered
 * text, approximated with the CSS white-space rules (collapsing, block boundaries, forced breaks,
 * replaced elements). Only the transformations the minifier documents are normalised away.
 */
final class SemanticDiff
{
    private const HTML_NS = 'http://www.w3.org/1999/xhtml';
    private const WS = " \t\n\r\f";
    private const RAW_EXACT = ['textarea', 'pre', 'listing', 'xmp', 'iframe', 'noembed', 'noframes', 'plaintext'];
    /** Boolean attributes (value irrelevant) per element, '*' = global. */
    private const BOOLEAN = [
        'allowfullscreen' => ['iframe'], 'alpha' => ['input'], 'async' => ['script'], 'autofocus' => ['*'],
        'autoplay' => ['audio', 'video'], 'checked' => ['input'], 'controls' => ['audio', 'video'], 'default' => ['track'],
        'defer' => ['script'], 'disabled' => ['button', 'fieldset', 'input', 'optgroup', 'option', 'select', 'textarea', 'link'],
        'formnovalidate' => ['button', 'input'], 'inert' => ['*'], 'ismap' => ['img'], 'itemscope' => ['*'],
        'loop' => ['audio', 'video'], 'multiple' => ['input', 'select'], 'muted' => ['audio', 'video'], 'nomodule' => ['script'],
        'novalidate' => ['form'], 'open' => ['details', 'dialog'], 'playsinline' => ['video'], 'readonly' => ['input', 'textarea'],
        'required' => ['input', 'select', 'textarea'], 'reversed' => ['ol'], 'selected' => ['option'], 'nowrap' => ['td', 'th'],
        'noshade' => ['hr'], 'compact' => ['dir', 'dl', 'menu', 'ol', 'ul'],
    ];
    private const BLOCKS = [
        'address', 'article', 'aside', 'blockquote', 'body', 'caption', 'center', 'dd', 'details', 'dialog', 'dir', 'div',
        'dl', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header',
        'hgroup', 'hr', 'html', 'legend', 'li', 'main', 'menu', 'nav', 'ol', 'p', 'pre', 'section', 'summary', 'table',
        'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul', 'head', 'option', 'optgroup', 'listing', 'search',
    ];
    private const REPLACED = [
        'img', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'video', 'audio', 'iframe', 'object', 'embed',
        'canvas', 'meter', 'progress',
    ];
    private const NO_TEXT = ['script', 'style', 'template', 'head', 'noscript', 'datalist'];
    private const FORMATTING = ['a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u'];
    private const JSON_TYPES = ['application/json', 'application/ld+json', 'importmap', 'speculationrules'];

    /** @var list<array{0: string, 1: string}> */
    private array $diffs = [];

    private function __construct(
        private readonly bool $ignoreWhitespaceOnlyFormattingClones,
        private readonly bool $scriptCommentsRemoved,
    ) {
    }

    public static function isAvailable(): bool
    {
        return class_exists(\Dom\HTMLDocument::class);
    }

    /**
     * @param bool $ignoreWhitespaceOnlyFormattingClones for misnested markup: the adoption agency
     *                                                   algorithm may clone a formatting element just for a whitespace text node
     * @param bool $scriptCommentsRemoved                compare inline JavaScript without its comments
     *
     * @return list<array{0: string, 1: string}> [category, message]
     */
    public static function compare(string $in, string $out, bool $ignoreWhitespaceOnlyFormattingClones = false, bool $scriptCommentsRemoved = false): array
    {
        $self = new self($ignoreWhitespaceOnlyFormattingClones, $scriptCommentsRemoved);
        if ('' !== trim($in, self::WS) && '' === trim($out, self::WS)) {
            return [['EMPTY_OUTPUT', \strlen($in).' bytes in, nothing out']];
        }
        $a = self::parse($in);
        $b = self::parse($out);
        $self->compareChildren($a, $b);
        $ta = self::renderedText($a);
        $tb = self::renderedText($b);
        if ($ta !== $tb) {
            $p = 0;
            $max = min(\strlen($ta), \strlen($tb));
            while ($p < $max && $ta[$p] === $tb[$p]) {
                ++$p;
            }
            $s = max(0, $p - 30);
            $self->diffs[] = ['TEXT', self::short(substr($ta, $s, 70)).' -> '.self::short(substr($tb, $s, 70))];
        }

        return $self->diffs;
    }

    /** @param list<array{0: string, 1: string}> $diffs */
    public static function format(array $diffs): string
    {
        return implode("\n", array_map(static fn (array $d): string => $d[0].': '.$d[1], $diffs));
    }

    private static function parse(string $html): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR);
    }

    /** @return list<\Dom\Node> */
    private function significantChildren(\Dom\Node $n): array
    {
        $out = [];
        $run = null;      // first text node of the current text run (runs are split by comments)
        $runText = '';
        foreach ($n->childNodes as $c) {
            if (\XML_COMMENT_NODE === $c->nodeType) {
                continue;
            }
            if (\XML_TEXT_NODE === $c->nodeType) {
                $run ??= $c;
                $runText .= (string) $c->textContent;

                continue;
            }
            if (null !== $run && '' !== trim($runText, self::WS)) {
                $out[] = $run;
            }
            [$run, $runText] = [null, ''];
            if ($this->ignoreWhitespaceOnlyFormattingClones && $c instanceof \Dom\Element
                && \in_array(strtolower($c->localName), self::FORMATTING, true)
                && null === $c->firstElementChild && '' === trim((string) $c->textContent, self::WS)) {
                continue;
            }
            $out[] = $c;
        }
        if (null !== $run && '' !== trim($runText, self::WS)) {
            $out[] = $run;
        }

        return $out;
    }

    private function compareChildren(\Dom\Node $a, \Dom\Node $b): void
    {
        $ca = $this->significantChildren($a);
        $cb = $this->significantChildren($b);
        $sig = static function (array $list): string {
            $names = [];
            foreach ($list as $node) {
                $names[] = $node instanceof \Dom\Element ? strtolower($node->localName) : '#text';
            }

            return implode(',', $names);
        };
        if ($sig($ca) !== $sig($cb)) {
            $this->diffs[] = ['STRUCTURE', self::path($a).': ['.$sig($ca).'] -> ['.$sig($cb).']'];

            return;
        }
        foreach ($ca as $k => $x) {
            $y = $cb[$k];
            if (!$x instanceof \Dom\Element || !$y instanceof \Dom\Element) {
                continue;
            }
            $this->compareElement($x, $y);
        }
    }

    private function compareElement(\Dom\Element $x, \Dom\Element $y): void
    {
        $name = strtolower($x->localName);
        $ax = self::attributes($x);
        $ay = self::attributes($y);
        foreach (array_map('strval', array_keys($ax + $ay)) as $attr) {
            $vx = $ax[$attr] ?? null;
            $vy = $ay[$attr] ?? null;
            if (null !== $vx && null !== $vy) {
                [$vx, $vy] = [$this->normalizeAttribute($attr, $vx), $this->normalizeAttribute($attr, $vy)];
            }
            if ($vx !== $vy) {
                $this->diffs[] = ['ATTR', self::path($x)."[$attr]: ".self::short((string) $vx).' -> '.self::short((string) $vy)];
            }
        }

        if (self::HTML_NS === $x->namespaceURI) {
            if (\in_array($name, self::RAW_EXACT, true)) {
                if ($x->textContent !== $y->textContent) {
                    $this->diffs[] = ['RAWTEXT', self::path($x).': '.self::short((string) $x->textContent).' -> '.self::short((string) $y->textContent)];
                }
                if ('pre' !== $name && 'listing' !== $name) {
                    return;
                }
            } elseif ('script' === $name) {
                $type = strtolower(trim((string) $x->getAttribute('type')));
                $isCode = '' === $type || str_contains($type, 'javascript') || 'module' === $type
                    || \in_array($type, self::JSON_TYPES, true) || str_ends_with($type, '+json');
                $tx = (string) $x->textContent;
                $ty = (string) $y->textContent;
                if ($isCode ? $this->code($tx) !== $this->code($ty) : $tx !== $ty) {
                    $this->diffs[] = ['RAWTEXT', self::path($x).': '.self::short($tx).' -> '.self::short($ty)];
                }

                return;
            } elseif ('title' === $name) {
                if (self::collapsed((string) $x->textContent) !== self::collapsed((string) $y->textContent)) {
                    $this->diffs[] = ['RAWTEXT', self::path($x).': '.self::short((string) $x->textContent).' -> '.self::short((string) $y->textContent)];
                }

                return;
            } elseif ('style' === $name) {
                if (self::css((string) $x->textContent) !== self::css((string) $y->textContent)) {
                    $this->diffs[] = ['RAWTEXT', self::path($x).': '.self::short((string) $x->textContent).' -> '.self::short((string) $y->textContent)];
                }

                return;
            }
        }
        if ('template' === $name && $x instanceof \Dom\HTMLElement && $y instanceof \Dom\HTMLElement) {
            // template contents live in a separate fragment: compare them as a document of their own
            foreach (self::compare($x->innerHTML, $y->innerHTML, $this->ignoreWhitespaceOnlyFormattingClones, $this->scriptCommentsRemoved) as [$category, $message]) {
                $this->diffs[] = [$category, self::path($x).' (content) '.$message];
            }

            return;
        }
        $this->compareChildren($x, $y);
    }

    /**
     * Attributes with the equivalences a browser makes: boolean attributes only exist, a default type
     * equals no type, an empty class/id/style equals none.
     *
     * @return array<string, string>
     */
    private static function attributes(\Dom\Element $el): array
    {
        $element = strtolower($el->localName);
        $isHtml = self::HTML_NS === $el->namespaceURI;
        $r = [];
        foreach ($el->attributes as $attr) {
            $name = $attr->name;
            $value = $attr->value;
            if ($isHtml) {
                $lname = strtolower($name);
                $applies = self::BOOLEAN[$lname] ?? [];
                if (\in_array('*', $applies, true) || \in_array($element, $applies, true)) {
                    $value = '';
                }
                if (\in_array($lname, ['class', 'id', 'style'], true) && '' === trim($value, self::WS)) {
                    continue;
                }
                if ('type' === $lname && self::isDefaultType($element, $value, $el)) {
                    continue;
                }
            }
            $r[$name] = $value;
        }

        return $r;
    }

    private static function isDefaultType(string $element, string $value, \Dom\Element $el): bool
    {
        $type = strtolower(trim($value, self::WS));

        return match ($element) {
            'script' => \in_array($type, ['text/javascript', 'application/javascript', 'text/ecmascript', 'application/ecmascript', 'application/x-javascript', 'text/x-javascript', 'text/jscript', 'text/livescript'], true)
                || 1 === preg_match('#^text/javascript1\.[0-5]$#', $type),
            'style' => 'text/css' === $type,
            'link' => 'text/css' === $type && 1 === preg_match('/(^|\s)stylesheet(\s|$)/i', (string) $el->getAttribute('rel')),
            default => false,
        };
    }

    /** The documented attribute normalisations. */
    private function normalizeAttribute(string $name, string $value): string
    {
        $lname = strtolower($name);
        if ('class' === $lname) {
            return self::collapsed($value);
        }
        if ('style' === $lname) {
            return self::css($value);
        }
        $first = $lname[0] ?? '';
        if ('@' === $first || ':' === $first || str_starts_with($lname, 'x-') || str_starts_with($lname, 'v-')
            || 1 === preg_match('/^on[a-z]+$/', $lname)) {
            return $this->code($value);
        }

        return $value;
    }

    /** CSS without comments (except "/*!") and insignificant whitespace. */
    private static function css(string $s): string
    {
        $s = (string) preg_replace(['~/\*(?!!).*?\*/~s', '/[ \t\n\r\f]+/', '/ ?([{};,]) ?/'], [' ', ' ', '$1'], $s);

        return trim($s, ' ');
    }

    private static function collapsed(string $s): string
    {
        return trim((string) preg_replace('/[ \t\n\r\f]+/', ' ', $s), ' ');
    }

    private function code(string $s): string
    {
        return self::lines($this->scriptCommentsRemoved ? (Js::trimLines($s, true) ?? $s) : $s);
    }

    /** Code compared line by line, ignoring indentation, trailing whitespace and blank lines. */
    private static function lines(string $s): string
    {
        $lines = array_filter(array_map(static fn (string $l): string => trim($l, " \t\f\x0B\r"), explode("\n", $s)), static fn (string $l): bool => '' !== $l);

        return implode("\n", $lines);
    }

    /** Text as CSS lays it out (approximation): collapse ASCII whitespace, drop it at line/block edges. */
    private static function renderedText(\Dom\HTMLDocument $doc): string
    {
        $buf = '';
        $walk = static function (\Dom\Node $n) use (&$walk, &$buf): void {
            foreach ($n->childNodes as $c) {
                if (\XML_TEXT_NODE === $c->nodeType) {
                    $buf .= $c->textContent;

                    continue;
                }
                if (!$c instanceof \Dom\Element) {
                    continue;
                }
                $name = strtolower($c->localName);
                $isHtml = self::HTML_NS === $c->namespaceURI;
                if ($isHtml && \in_array($name, self::NO_TEXT, true)) {
                    continue;
                }
                if ($isHtml && 'input' === $name && 'hidden' === strtolower(trim((string) $c->getAttribute('type')))) {
                    continue;
                }
                if ($isHtml && 'br' === $name) {
                    $buf .= "\u{2028}";

                    continue;
                }
                if (\in_array($name, self::REPLACED, true)) {
                    $buf .= "\u{FFFC}";

                    continue;
                }
                $block = $isHtml && \in_array($name, self::BLOCKS, true);
                if ($block) {
                    $buf .= "\u{2029}";
                }
                if ($isHtml && ('pre' === $name || 'listing' === $name)) {
                    $buf .= str_replace([' ', "\n", "\t"], ['·', '¶', '→'], (string) $c->textContent);
                } else {
                    $walk($c);
                }
                if ($block) {
                    $buf .= "\u{2029}";
                }
            }
        };
        if (null !== $doc->documentElement) {
            $walk($doc->documentElement);
        }
        $buf = (string) preg_replace('/[ \t\n\r\f]+/', ' ', $buf);
        $buf = (string) preg_replace('/ ?([\x{2028}\x{2029}]) ?/u', '$1', $buf);
        $buf = (string) preg_replace('/\x{2029}+/u', "\u{2029}", $buf);

        return trim($buf, " \u{2029}");
    }

    private static function path(\Dom\Node $n): string
    {
        $p = [];
        while ($n instanceof \Dom\Element) {
            $p[] = strtolower($n->localName);
            $n = $n->parentNode;
        }

        return implode('>', array_reverse($p));
    }

    private static function short(string $s, int $len = 90): string
    {
        $j = (string) json_encode($s, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE);

        return \strlen($j) > $len ? substr($j, 0, $len).'..."' : $j;
    }
}
