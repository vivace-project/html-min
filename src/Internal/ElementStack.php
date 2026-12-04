<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Internal;

/**
 * A light version of the "stack of open elements" of the HTML tree builder.
 *
 * It is not a full tree builder: it models the parts that decide whether a tag is a real boundary
 * (implied end tags, stray end tags, table context, foreign content), which is all the
 * whitespace logic needs. Names are lower-case.
 *
 * @internal
 */
final class ElementStack
{
    /** How an end tag closes its element: not at all, by scope rules, or by the "any other end tag" walk. */
    public const CLOSES_NOT = 0;
    public const CLOSES_BY_SCOPE = 1;
    public const CLOSES_BY_WALK = 2;

    private const FOREIGN = 1;
    private const VERBATIM = 2;
    private const SVG_TEXT = 4;

    /** @var list<string> */
    private array $names = [];

    /** @var list<int> */
    private array $flags = [];

    /** @var list<bool> namespace context *inside* each element: true = SVG/MathML */
    private array $foreignContext = [];

    /** @var array<string, int> */
    private array $count = [];

    /** Elements that put a marker on the list of active formatting elements. */
    private const MARKERS = ['applet' => true, 'object' => true, 'marquee' => true, 'template' => true, 'td' => true, 'th' => true, 'caption' => true];

    /** @var list<string> the list of active formatting elements, '|' = marker */
    private array $active = [];

    // Hot state, read directly by the tokenizer.

    /** inside SVG/MathML */
    public bool $foreign = false;

    /** depth of <pre>/<listing> (and <script>/<style> of SVG): text must stay byte-identical */
    public int $verbatim = 0;

    /** depth of SVG <text>/<tspan>/<textPath> */
    public int $svgText = 0;

    /** set when a formatting element was popped: only then can a reconstruction be pending */
    public bool $mayReconstruct = false;

    /** a formatting end tag closed over a block (adoption agency): the tree is no longer modelled exactly */
    public bool $misnested = false;

    /** document mode: true = no-quirks for sure, false = quirks for sure, null = unknown (legacy doctype) */
    private ?bool $noQuirks = false;

    public function setNoQuirks(?bool $noQuirks): void
    {
        $this->noQuirks = $noQuirks;
    }

    public function inForeign(): bool
    {
        return $this->foreign;
    }

    /** Inside <pre>/<listing>, or a <script>/<style> of SVG: text must stay byte-identical. */
    public function inVerbatim(): bool
    {
        return $this->verbatim > 0;
    }

    public function inSvgText(): bool
    {
        return $this->svgText > 0;
    }

    /**
     * Formatting elements closed implicitly (<p><b><div>, <li><b><li>) stay on the list of active formatting
     * elements and are cloned by the parser at the next character token - even whitespace. While that is
     * pending, whitespace must not be removed.
     */
    /**
     * After <b><p></b> the parser moves nodes around (adoption agency algorithm); from then on whitespace
     * is only collapsed, never removed.
     */
    public function isMisnested(): bool
    {
        return $this->misnested;
    }

    public function reconstructionPending(): bool
    {
        if (!$this->mayReconstruct) {
            return false;
        }
        if ([] === $this->missingFormattingElements()) {
            $this->mayReconstruct = false;

            return false;
        }

        return true;
    }

    /** The parser reconstructs the active formatting elements (before text and inline elements). */
    public function reconstruct(): void
    {
        if (!$this->mayReconstruct) {
            return;
        }
        foreach ($this->missingFormattingElements() as $name) {
            $this->pushElement($name); // the clone is open, it is already on the list
        }
        $this->mayReconstruct = false;
    }

    /** @return list<string> active formatting elements (after the last marker) that are not open */
    private function missingFormattingElements(): array
    {
        if ([] === $this->active) {
            return [];
        }
        $open = $this->count;
        $missing = [];
        for ($k = \count($this->active) - 1; $k >= 0 && '|' !== $this->active[$k]; --$k) {
            $name = $this->active[$k];
            if (($open[$name] ?? 0) > 0) {
                --$open[$name];
            } else {
                array_unshift($missing, $name);
            }
        }

        return $missing;
    }

    public function has(string $name): bool
    {
        return ($this->count[$name] ?? 0) > 0;
    }

    public function push(string $name): void
    {
        if (!$this->inForeign()) {
            if (isset(Html::FORMATTING[$name])) {
                $this->active[] = $name;
            } elseif (isset(self::MARKERS[$name])) {
                $this->active[] = '|';
            }
        }
        $this->pushElement($name);
    }

    private function pushElement(string $name): void
    {
        $foreign = $this->inForeign();
        $flags = 0;
        if ('svg' === $name || 'math' === $name) {
            $flags |= self::FOREIGN;
        }
        if ('pre' === $name || 'listing' === $name || ($foreign && ('script' === $name || 'style' === $name))) {
            $flags |= self::VERBATIM;
            ++$this->verbatim;
        }
        if ($foreign && ('text' === $name || 'tspan' === $name || 'textpath' === $name)) {
            $flags |= self::SVG_TEXT;
            ++$this->svgText;
        }

        $this->names[] = $name;
        $this->flags[] = $flags;
        $this->foreign = ($flags & self::FOREIGN) !== 0 || ($foreign && 'foreignobject' !== $name);
        $this->foreignContext[] = $this->foreign;
        $this->count[$name] = ($this->count[$name] ?? 0) + 1;
    }

    /** @var list<string> elements closed without an end tag by the current start tag */
    private array $implicitlyClosed = [];

    /**
     * Applies the implied end tags a start tag causes in the HTML namespace.
     *
     * @return list<string> the elements that were closed that way (their end tags are absent)
     */
    public function closeImpliedBy(string $start): array
    {
        $this->implicitlyClosed = [];
        if (isset(Html::CLOSES_P[$start]) && $this->hasInScope('p', Html::BUTTON_SCOPE)) {
            if ('table' !== $start || true === $this->noQuirks) {
                $this->popUntil('p');
            } elseif (null === $this->noQuirks) {
                $this->misnested = true; // <p><table>: nested in quirks mode only, and the mode is unknown
            }
        }

        switch ($start) {
            case 'li':
                $this->closeListItem(['li' => true]);

                break;
            case 'dd':
            case 'dt':
                $this->closeListItem(['dd' => true, 'dt' => true]);

                break;
            case 'option':
                if ('option' === $this->top()) {
                    $this->pop();
                }

                break;
            case 'optgroup':
                if ('option' === $this->top()) {
                    $this->pop();
                }
                if ('optgroup' === $this->top()) {
                    $this->pop();
                }

                break;
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                if (isset(Html::HEADINGS[$this->top() ?? ''])) {
                    $this->pop();
                }

                break;
            case 'td':
            case 'th':
                $this->popNearest(['td' => true, 'th' => true], Html::TABLE_SCOPE);
                if ('table' === $this->top()) {          // the parser inserts <tbody><tr>
                    $this->push('tbody');
                }
                if (\in_array($this->top(), ['tbody', 'thead', 'tfoot'], true)) {
                    $this->push('tr');
                }

                break;
            case 'tr':
                $this->popNearest(['tr' => true], Html::TABLE_SCOPE);
                if ('table' === $this->top()) {          // the parser inserts <tbody>
                    $this->push('tbody');
                }

                break;
            case 'col':
                if ('table' === $this->top()) {          // the parser inserts <colgroup>
                    $this->push('colgroup');
                }

                break;
            case 'tbody':
            case 'thead':
            case 'tfoot':
                $this->popNearest(['tbody' => true, 'thead' => true, 'tfoot' => true], Html::TABLE_SCOPE);

                break;
            case 'colgroup':
                if ('colgroup' === $this->top()) {
                    $this->pop();
                }

                break;
            case 'a':
            case 'button':
            case 'select':
                if ($this->hasInScope($start, Html::DEFAULT_SCOPE)) {
                    $this->popUntil($start);
                }

                break;
        }
        $closed = $this->implicitlyClosed;
        $this->implicitlyClosed = [];

        return $closed;
    }

    /**
     * Closes the element an end tag refers to, following the end tag rules of the "in body" insertion mode.
     *
     * @return bool false for a stray end tag the parser ignores
     */
    public function close(string $name): bool
    {
        return $this->closeTarget($this->target($name)[0]);
    }

    /** Closes the element target() found for an end tag. */
    public function closeTarget(?string $target): bool
    {
        if (null !== $target && isset(Html::FORMATTING[$target])) {
            for ($k = \count($this->names) - 1; $k >= 0 && $this->names[$k] !== $target; --$k) {
                if (isset(Html::SPECIAL[$this->names[$k]])) {
                    $this->misnested = true;

                    break;
                }
            }
        }
        if (null === $target || !$this->popUntil($target)) {
            return false;
        }
        if (isset(Html::FORMATTING[$target])) { // its own end tag takes it off the list
            for ($k = \count($this->active) - 1; $k >= 0 && '|' !== $this->active[$k]; --$k) {
                if ($this->active[$k] === $target) {
                    array_splice($this->active, $k, 1);

                    break;
                }
            }
        }

        return true;
    }

    /**
     * How an end tag with this name would close an open element (and with it everything inside).
     *
     * @return self::CLOSES_*
     */
    public function closeKind(string $name): int
    {
        [$target, $kind] = $this->target($name);

        return null === $target ? self::CLOSES_NOT : $kind;
    }

    /**
     * The open element an end tag closes (null if the parser ignores the end tag) and how.
     *
     * @return array{0: ?string, 1: self::CLOSES_BY_SCOPE|self::CLOSES_BY_WALK}
     */
    public function target(string $name): array
    {
        if ($this->inForeign()) {
            return [$this->has($name) ? $name : null, self::CLOSES_BY_WALK];
        }
        if (isset(Html::HEADINGS[$name])) { // </h2> closes an open <h1> as well
            for ($k = \count($this->names) - 1; $k >= 0; --$k) {
                $n = $this->names[$k];
                if (isset(Html::HEADINGS[$n])) {
                    return [$n, self::CLOSES_BY_SCOPE];
                }
                if (isset(Html::DEFAULT_SCOPE[$n])) {
                    return [null, self::CLOSES_BY_SCOPE];
                }
            }

            return [null, self::CLOSES_BY_SCOPE];
        }
        $scope = match (true) {
            'li' === $name => Html::LIST_ITEM_SCOPE,
            'p' === $name => Html::BUTTON_SCOPE,
            'table' === $name || isset(Html::TABLE_PARTS[$name]) => Html::TABLE_SCOPE,
            isset(Html::SCOPED_END_TAGS[$name]) || isset(Html::RAW_TEXT[$name]) || 'body' === $name || 'html' === $name || 'head' === $name => Html::DEFAULT_SCOPE,
            default => null,
        };
        if (null !== $scope) {
            return [$this->hasInScope($name, $scope) ? $name : null, self::CLOSES_BY_SCOPE];
        }
        // "any other end tag": walk up, but a special element in the way makes it a stray end tag
        for ($k = \count($this->names) - 1; $k >= 0; --$k) {
            $n = $this->names[$k];
            if ($n === $name) {
                return [$name, self::CLOSES_BY_WALK];
            }
            if (isset(Html::SPECIAL[$n])) {
                return [null, self::CLOSES_BY_WALK];
            }
        }

        return [null, self::CLOSES_BY_WALK];
    }

    /** @param array<string, bool> $boundaries */
    public function hasInScope(string $name, array $boundaries): bool
    {
        if (!$this->has($name)) {
            return false;
        }
        for ($k = \count($this->names) - 1; $k >= 0; --$k) {
            $n = $this->names[$k];
            if ($n === $name) {
                return true;
            }
            if (isset($boundaries[$n])) {
                return false;
            }
        }

        return false;
    }

    /** The current node (the parent of whatever comes next). */
    public function current(): ?string
    {
        return $this->top();
    }

    private function top(): ?string
    {
        return [] === $this->names ? null : $this->names[\count($this->names) - 1];
    }

    /**
     * The <li>/<dd>/<dt> start tag rule: walk up from the current node; a special element other than
     * address, div and p in the way means nothing is closed.
     *
     * @param array<string, bool> $targets
     */
    private function closeListItem(array $targets): void
    {
        for ($k = \count($this->names) - 1; $k >= 0; --$k) {
            $n = $this->names[$k];
            if (isset($targets[$n])) {
                $this->popUntil($n);

                return;
            }
            if (isset(Html::SPECIAL[$n]) && 'address' !== $n && 'div' !== $n && 'p' !== $n) {
                return;
            }
        }
    }

    /**
     * @param array<string, bool> $targets
     * @param array<string, bool> $boundaries
     */
    private function popNearest(array $targets, array $boundaries): void
    {
        for ($k = \count($this->names) - 1; $k >= 0; --$k) {
            $n = $this->names[$k];
            if (isset($targets[$n])) {
                $this->popUntil($n);

                return;
            }
            if (isset($boundaries[$n])) {
                return;
            }
        }
    }

    private function popUntil(string $name): bool
    {
        while ([] !== $this->names) {
            if ($this->pop() === $name) {
                return true;
            }
        }

        return false;
    }

    private function pop(): string
    {
        $name = array_pop($this->names) ?? '';
        $flags = array_pop($this->flags) ?? 0;
        $this->implicitlyClosed[] = $name;
        array_pop($this->foreignContext);
        $this->foreign = [] !== $this->foreignContext && $this->foreignContext[\count($this->foreignContext) - 1];
        $this->count[$name] = ($this->count[$name] ?? 1) - 1;
        if (isset(Html::FORMATTING[$name])) {
            $this->mayReconstruct = true;
        }
        if (isset(self::MARKERS[$name])) { // clear the list up to the last marker
            while ([] !== $this->active && '|' !== array_pop($this->active)) {
            }
            $this->mayReconstruct = true; // entries before the marker count again
        }
        if (($flags & self::VERBATIM) !== 0) {
            --$this->verbatim;
        }
        if (($flags & self::SVG_TEXT) !== 0) {
            --$this->svgText;
        }

        return $name;
    }
}
