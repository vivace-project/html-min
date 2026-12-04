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
 * One minification run: a single pass over the input that follows the tokenizer states of the
 * WHATWG HTML spec. A new instance is created per call, so nothing leaks between documents.
 *
 * Guarantees (verified by the semantic test suite against the HTML5 parser of PHP 8.4):
 *  - attribute values, raw text (script/style), RCDATA (textarea/title) and <pre> stay byte-identical,
 *    except for the documented, meaning-preserving options;
 *  - only ASCII whitespace is touched (NBSP & co. are content), the input is processed as bytes;
 *  - whitespace is removed only where browsers don't render it, otherwise collapsed to one space; next to the
 *    tag of an inline element it stays, because CSS can render content there (::before, ::after);
 *  - no regex ever spans the document, so there are no PCRE limits to hit.
 *
 * @internal
 */
final class Minification
{
    private const BLOCK = 1;
    private const INLINE = 2;
    private const ATOMIC = 3;
    private const TRANSPARENT = 4;
    private const IGNORED = 5;

    /** Start tags that can be omitted when they have no attributes. */
    private const OPTIONAL_START = ['html' => true, 'head' => true, 'body' => true, 'tbody' => true, 'colgroup' => true];

    /** End tags that can be omitted unless followed by whitespace, a comment or (some) text. */
    private const OPTIONAL_END_STRUCTURE = ['html' => true, 'body' => true, 'head' => true, 'colgroup' => true, 'caption' => true];

    /**
     * The rest of a start/end tag after its name, as the tokenizer reads it (attribute name, optional
     * value, "/" outside of a self-closing "/>"); one anchored match instead of a loop per attribute.
     * A tag the pattern doesn't fit (unterminated quote, EOF) goes through readAttributesSlowly().
     */
    private const TAG_REST = '~\G((?:[ \t\n\r\f]++|/(?!>)|[^ \t\n\r\f/>][^ \t\n\r\f/>=]*+(?:[ \t\n\r\f]*+=[ \t\n\r\f]*+(?:"[^"]*+"|\'[^\']*+\'|(?!["\'])[^ \t\n\r\f>]*+)|(?=[ \t\n\r\f/>])))*+)(/?)>~';

    private const ATTRIBUTE = '~([^ \t\n\r\f/>][^ \t\n\r\f/>=]*+)(?:[ \t\n\r\f]*+=[ \t\n\r\f]*+("[^"]*+"|\'[^\']*+\'|[^ \t\n\r\f>]*+))?~';

    private readonly int $len;
    private int $i = 0;
    private string $out = '';
    /** text of the current run, not yet processed */
    private string $text = '';
    /** a collapsible space is owed; its fate depends on what follows */
    private bool $owed = false;
    private bool $owedNewline = false;
    /** inline markup emitted after the owed space (the space belongs in front of it) */
    private string $deferred = '';
    /** nothing visible since the last block boundary */
    private bool $lineStart = true;
    /** position of the next "--!>" comment end (PHP_INT_MAX = none left, -1 = unknown) */
    private int $nextBangClose = -1;
    /**
     * An optional tag waiting for the next token to decide whether it can be omitted:
     * [markup, rule (element name, "<name" for start tags), parent element, child whose end tag it omitted].
     *
     * @var array{0: string, 1: string, 2: ?string, 3: string}|null
     */
    private ?array $held = null;
    /** true = no-quirks mode for sure, false = quirks mode (no doctype), null = unknown (legacy doctype) */
    private ?bool $noQuirks = false;
    /** @var list<bool> line-start state outside of each open <template> */
    private array $templates = [];
    private readonly ElementStack $stack;

    public function __construct(
        private readonly string $h,
        private readonly Options $o,
    ) {
        $this->len = \strlen($h);
        $this->stack = new ElementStack();
    }

    public function run(): string
    {
        $h = $this->h;
        while ($this->i < $this->len) {
            $lt = strpos($h, '<', $this->i);
            if (false === $lt) {
                $this->text .= substr($h, $this->i);

                break;
            }
            $this->text .= substr($h, $this->i, $lt - $this->i);
            $this->i = $lt;
            $next = $h[$lt + 1] ?? '';

            if ('!' === $next) {
                $this->markupDeclaration($lt);
            } elseif ('?' === $next) {
                $this->bogusComment($lt);
            } elseif ('/' === $next) {
                $c = $h[$lt + 2] ?? '';
                if (self::isAsciiAlpha($c)) {
                    $this->tag($lt, true);
                } elseif ('>' === $c) {   // "</>" is dropped by the parser
                    $this->i = $lt + 3;
                } elseif ('' === $c) {    // "</" at EOF is text
                    $this->text .= '</';
                    $this->i = $lt + 2;
                } else {
                    $this->bogusComment($lt);
                }
            } elseif (self::isAsciiAlpha($next)) {
                $this->tag($lt, false);
            } else {                      // a literal "<" in text
                $this->text .= '<';
                $this->i = $lt + 1;
            }
        }
        $this->flushText();
        if ($this->owed) {                // trailing whitespace of the document
            $this->out .= $this->deferred;
            $this->owed = false;
            $this->deferred = '';
        }
        $this->resolveHeld('eof');

        // Leading whitespace is never rendered; trailing bytes may belong to verbatim content, so keep them.
        return ltrim($this->out, Html::WS);
    }

    // ------------------------------------------------------------------ tokens

    private function markupDeclaration(int $lt): void
    {
        $h = $this->h;
        if ('<!--' === substr($h, $lt, 4)) {
            $this->comment($lt);

            return;
        }
        if ($this->stack->foreign && '<![CDATA[' === substr($h, $lt, 9)) {
            $e = strpos($h, ']]>', $lt + 9);
            $end = false === $e ? $this->len : $e + 3;
            $this->flushText();
            $this->resolveHeld('text');
            $this->emitInline(substr($h, $lt, $end - $lt));
            $this->i = $end;

            return;
        }
        if (0 === strncasecmp(substr($h, $lt, 9), '<!doctype', 9)) {
            $e = strpos($h, '>', $lt);
            $end = false === $e ? $this->len : $e + 1;
            $this->flushText();
            $this->resolveHeld('text');
            $this->blockBoundary();
            $doctype = substr($h, $lt, $end - $lt);
            $this->out .= $this->collapse($doctype);
            $this->lineStart = true;
            $this->noQuirks = self::documentMode($doctype);
            $this->stack->setNoQuirks($this->noQuirks);
            $this->i = $end;

            return;
        }
        $this->bogusComment($lt);
    }

    /** "<?...>", "<!x...>", "</ x>": a comment node that ends at the first ">". Kept verbatim. */
    private function bogusComment(int $lt): void
    {
        $e = strpos($this->h, '>', $lt + 2);
        $end = false === $e ? $this->len : $e + 1;
        $this->flushText();
        $this->resolveHeld('comment');
        $this->emitInline(substr($this->h, $lt, $end - $lt));
        $this->i = $end;
    }

    private function comment(int $lt): void
    {
        $h = $this->h;
        $p = $lt + 4;
        if (($h[$p] ?? '') === '>') {             // "<!-->"
            [$content, $end] = ['', $p + 1];
        } elseif ('->' === substr($h, $p, 2)) {   // "<!--->"
            [$content, $end] = ['', $p + 2];
        } else {
            $close = strpos($h, '-->', $p);
            if (\PHP_INT_MAX !== $this->nextBangClose && $this->nextBangClose < $p) {
                $bang = strpos($h, '--!>', $p);
                $this->nextBangClose = false === $bang ? \PHP_INT_MAX : $bang;
            }
            if (false === $close && \PHP_INT_MAX === $this->nextBangClose) {
                // unterminated: the rest of the document is a comment for the browser
                $this->flushText();
                $this->resolveHeld('comment');
                $this->emitInline(substr($h, $lt));
                $this->i = $this->len;

                return;
            }
            if (false === $close || $this->nextBangClose < $close) {
                $content = substr($h, $p, $this->nextBangClose - $p);
                $end = $this->nextBangClose + 4;
            } else {
                $content = substr($h, $p, $close - $p);
                $end = $close + 3;
            }
        }

        $this->i = $end;
        if ($this->o->removeComments && !$this->keepComment($content)) {
            return; // the text around it simply continues
        }
        $this->flushText();
        $this->resolveHeld('comment');
        $this->emitInline(substr($h, $lt, $end - $lt));
    }

    private function keepComment(string $content): bool
    {
        $t = trim($content, Html::WS);
        if (\strlen($t) <= 2) {
            return true; // hydration markers: <!---->, <!-- -->, <!--$-->, <!--/$-->, <!--[-->, <!--]-->, ...
        }
        foreach ($this->o->keptCommentPrefixes as $prefix) {
            if (str_starts_with($t, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function tag(int $lt, bool $isEnd): void
    {
        $h = $this->h;
        $nameStart = $lt + ($isEnd ? 2 : 1);
        $p = $nameStart + strcspn($h, " \t\n\r\f/>", $nameStart);
        $name = substr($h, $nameStart, $p - $nameStart);
        $lname = strtolower($name);

        $attributes = null; // parsed lazily: most tags are copied as they are
        if (($h[$p] ?? '') === '>') {          // <div>, </div>: no attributes
            [$raw, $selfClosing, $end] = ['', false, $p + 1];
        } elseif (1 === preg_match(self::TAG_REST, $h, $m, 0, $p)) {
            [$raw, $selfClosing, $end] = [$m[1], '/' === $m[2], $p + \strlen($m[0])];
        } else {
            $parsed = $this->readAttributesSlowly($p);
            if (null === $parsed) { // EOF inside a tag: browsers drop it, we keep it verbatim
                $this->flushText();
                $this->resolveHeld('text');
                $this->emitInline(substr($h, $lt));
                $this->i = $this->len;

                return;
            }
            [$attributes, $selfClosing, $end] = $parsed;
            $raw = null;
        }
        $this->i = $end;

        $this->flushText();
        if ($isEnd) {
            $this->endTag($name, $lname);
        } else {
            $this->startTag($name, $lname, $raw, $attributes, $selfClosing);
        }
    }

    /**
     * @return list<array{0: string, 1: ?string, 2: string}> attributes as [name, value, quote]
     */
    private static function parseAttributes(string $raw): array
    {
        $attributes = [];
        if ('' === $raw || strspn($raw, Html::WS.'/') === \strlen($raw)
            || preg_match_all(self::ATTRIBUTE, $raw, $all, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL) < 1) {
            return [];
        }
        foreach ($all as $a) {
            $value = $a[2];
            $quote = null !== $value && '' !== $value && ('"' === $value[0] || "'" === $value[0]) ? $value[0] : '';
            $attributes[] = [(string) $a[1], '' === $quote ? $value : substr($value, 1, -1), $quote];
        }

        return $attributes;
    }

    /**
     * The attribute states of the tokenizer, step by step (for tags the fast pattern doesn't fit).
     *
     * @return array{0: list<array{0: string, 1: ?string, 2: string}>, 1: bool, 2: int}|null
     */
    private function readAttributesSlowly(int $p): ?array
    {
        $h = $this->h;
        $attributes = [];
        while (true) {
            $p += strspn($h, Html::WS, $p);
            if ($p >= $this->len) {
                return null;
            }
            $c = $h[$p];
            if ('>' === $c) {
                return [$attributes, false, $p + 1];
            }
            if ('/' === $c) {
                if (($h[$p + 1] ?? '') === '>') {
                    return [$attributes, true, $p + 2];
                }
                ++$p;

                continue;
            }
            $nameStart = $p;
            $p += 1 + strcspn($h, Html::WS.'/>=', $p + 1); // a leading "=" belongs to the name (spec)
            $name = substr($h, $nameStart, $p - $nameStart);
            $q = $p + strspn($h, Html::WS, $p);
            if (($h[$q] ?? '') !== '=') {
                $attributes[] = [$name, null, ''];

                continue;
            }
            ++$q;
            $q += strspn($h, Html::WS, $q);
            $quote = $h[$q] ?? '';
            if ('"' === $quote || "'" === $quote) {
                $e = strpos($h, $quote, $q + 1);
                if (false === $e) {
                    return null;
                }
                $attributes[] = [$name, substr($h, $q + 1, $e - $q - 1), $quote];
                $p = $e + 1;
            } else {
                $e = $q + strcspn($h, Html::WS.'>', $q);
                $attributes[] = [$name, substr($h, $q, $e - $q), ''];
                $p = $e;
            }
        }
    }

    /**
     * @param ?string                                            $raw        the attribute text as written (null: not available)
     * @param list<array{0: string, 1: ?string, 2: string}>|null $attributes parsed attributes (null: parse $raw when needed)
     */
    private function startTag(string $name, string $lname, ?string $raw, ?array $attributes, bool $selfClosing): void
    {
        if (null === $attributes && ('input' === $lname || 'script' === $lname || null === $raw || !$this->cleanAttributes($raw))) {
            $attributes = self::parseAttributes((string) $raw);
        }
        $foreign = $this->stack->foreign;
        $omittedBefore = $this->resolveHeld('start', $foreign ? '' : $lname);
        $kind = $this->kindOfStart($lname, $attributes ?? [], $foreign); // <input> is always parsed
        if (self::BLOCK === $kind) {
            $this->blockBoundary(); // whitespace before the tag is parsed before its implied end tags
        }
        if (!$foreign && isset(Html::IMPLIES_END_TAGS[$lname])) {
            // elements closed implicitly right now have no end tag in the output either
            $implicit = $this->stack->closeImpliedBy($lname);
            if ([] !== $implicit && '' === $omittedBefore) {
                $omittedBefore = $implicit[\count($implicit) - 1];
            }
        }

        if (null === $attributes) { // not parsed: $raw is clean
            // already minimal: single spaces, nothing to normalize - copy it as written
            // the last attribute has an unquoted value if its (space-free) token contains "="
            $lastUnquoted = '' !== $raw && '"' !== $raw[-1] && "'" !== $raw[-1]
                && str_contains(substr($raw, (int) strrpos($raw, ' ') + 1), '=');
            $rendered = $raw;
        } else {
            [$rendered, $lastUnquoted] = $this->renderAttributes($lname, $attributes, $foreign);
        }
        $slash = '';
        if ($selfClosing && !($this->o->removeTrailingSlashes && !$foreign && isset(Html::VOID[$lname]))) {
            $slash = $lastUnquoted ? ' /' : '/';
        }
        $markup = '<'.$name.$rendered.$slash.'>';

        switch ($kind) {
            case self::BLOCK:
                if ($this->canOmitStartTag($lname, '' === $raw ? [] : $attributes ?? [['', null, '']], $foreign, $omittedBefore)) {
                    $this->held = [$markup, '<'.$lname, null, ''];
                } else {
                    $this->out .= $markup;
                }
                $this->lineStart = true;

                break;
            case self::ATOMIC:
                $this->emitContent($markup);

                break;
            default:
                if (!$foreign && 'template' === $lname) {
                    $this->enterTemplate($markup);
                } elseif (self::INLINE === $kind && !$foreign) {
                    $this->emitElementTag($markup);
                } else {
                    $this->emitInline($markup);
                }
        }

        if ($this->stack->mayReconstruct && !$foreign && (self::INLINE === $kind || self::ATOMIC === $kind)) {
            $this->stack->reconstruct();
        }
        $isVoid = !$foreign && isset(Html::VOID[$lname]);
        if (self::IGNORED === $kind || $isVoid || ($foreign && $selfClosing)) {
            return;
        }
        $this->stack->push($lname);
        if (self::ATOMIC === $kind) {
            $this->lineStart = true; // inside <button>, <select>, <svg>, ...: a new line box
        }

        if (!$foreign && isset(Html::RAW_TEXT[$lname])) {
            $this->rawText($lname, $attributes ?? []);
        } elseif (!$foreign && 'plaintext' === $lname) {
            $this->emitInline(substr($this->h, $this->i));
            $this->i = $this->len;
        }
    }

    private function endTag(string $name, string $lname): void
    {
        $markup = '</'.$name.'>';
        $foreign = $this->stack->foreign;
        // a formatting end tag (</b>, </i>, ...) with a block still open inside rearranges the tree
        // (adoption agency), so it must never stand in for an omitted end tag
        [$target, $closeKind] = $this->stack->target($lname);
        $standsIn = $foreign || isset(Html::FORMATTING[$lname]) || null === $target ? ElementStack::CLOSES_NOT : $closeKind;
        $omittedChild = $this->resolveHeld('end', $foreign ? '' : $lname, $standsIn);

        if (!$foreign && ('br' === $lname || ('p' === $lname && !$this->stack->hasInScope('p', Html::BUTTON_SCOPE)))) {
            // "</br>" is parsed as <br>, a stray "</p>" as an empty <p></p>: both are boundaries
            $this->blockBoundary();
            $this->out .= $markup;
            $this->lineStart = true;

            return;
        }
        // only an element that is the current node may lose its end tag: if the end tag closes other
        // elements too (misnesting), those would stay open without it and change the tree
        $isCurrent = $this->stack->current() === $lname;
        $kind = $foreign
            ? ('svg' === $lname || 'math' === $lname ? self::ATOMIC : self::INLINE)
            : $this->kindOf($lname);
        if (null !== $target && (self::BLOCK === $kind || self::ATOMIC === $kind)) {
            $this->blockBoundary(); // whitespace before the tag is parsed while the element is still open
        }
        if (!$this->stack->closeTarget($target)) {
            $this->emitInline($markup); // stray end tag: ignored by the parser

            return;
        }
        $parent = $this->stack->current();
        $omittable = $this->o->removeOptionalTags && !$foreign && $isCurrent && !$this->stack->misnested
            && (isset(Html::OPTIONAL_END_FOLLOWERS[$lname]) || isset(self::OPTIONAL_END_STRUCTURE[$lname]));

        if (self::BLOCK === $kind) {
            $this->blockBoundary();
            if ($omittable) {
                $this->held = [$markup, $lname, $parent, $omittedChild];
            } else {
                $this->out .= $markup;
            }
            $this->lineStart = true;
        } elseif (self::ATOMIC === $kind) {
            $this->blockBoundary(); // end of the inline-block's own line box
            $this->out .= $markup;
            $this->lineStart = false;
        } elseif ($omittable && !$this->owed) { // </rt>, </rp>
            $this->held = [$markup, $lname, $parent, $omittedChild];
        } elseif (!$foreign && 'template' === $lname && [] !== $this->templates) {
            $this->leaveTemplate($markup);
        } elseif (self::INLINE === $kind && !$foreign) {
            $this->emitElementTag($markup);
        } else {
            $this->emitInline($markup);
        }
    }

    /**
     * Template contents (and declarative shadow roots) are a document fragment of their own: whitespace
     * inside never collapses with whitespace outside, and where the fragment ends up is unknown, so its
     * edges are treated conservatively (collapsed, not removed).
     */
    private function enterTemplate(string $markup): void
    {
        if ($this->owed) {
            $this->out .= $this->separator().$this->deferred;
            $this->owed = false;
            $this->deferred = '';
        }
        $this->out .= $markup;
        $this->templates[] = $this->lineStart;
        $this->lineStart = false;
    }

    private function leaveTemplate(string $markup): void
    {
        if ($this->owed) {
            $this->out .= $this->separator().$this->deferred;
            $this->owed = false;
            $this->deferred = '';
        }
        $this->out .= $markup;
        $this->lineStart = array_pop($this->templates) ?? false;
    }

    /**
     * @param list<array{0: string, 1: ?string, 2: string}> $attributes
     */
    private function rawText(string $lname, array $attributes): void
    {
        $close = $this->findEndTag($lname);
        $raw = substr($this->h, $this->i, $close - $this->i);
        if ('script' === $lname) {
            $type = strtolower(trim(explode(';', self::attribute($attributes, 'type') ?? '')[0], Html::WS));
            if (isset(Html::JS_TYPES[$type]) && ($this->o->trimScripts || $this->o->removeScriptComments)) {
                $raw = Js::trimLines($raw, $this->o->removeScriptComments) ?? $raw;
            } elseif ((isset(Html::JSON_TYPES[$type]) || str_ends_with($type, '+json')) && $this->o->trimScripts) {
                $raw = Js::trimJsonLines($raw) ?? $raw;
            }
        } elseif ('style' === $lname && $this->o->collapseStyles) {
            $raw = Css::minify($raw, $this->o->preserveLineBreaks, $this->o->removeComments) ?? $raw;
        } elseif ('title' === $lname && !$this->stack->foreign) {
            // document.title strips and collapses ASCII whitespace anyway
            $raw = trim((string) preg_replace('/[ \t\n\r\f]+/', ' ', $raw), ' ');
        }
        $this->emitInline($raw);
        $this->i = $close;
    }

    private function findEndTag(string $lname): int
    {
        $length = \strlen($lname);
        $from = $this->i;
        while (($pos = strpos($this->h, '</', $from)) !== false) {
            if (0 === strncasecmp(substr($this->h, $pos + 2, $length), $lname, $length)) {
                $after = $this->h[$pos + 2 + $length] ?? '';
                if ('' === $after || '/' === $after || '>' === $after || str_contains(Html::WS, $after)) {
                    return $pos;
                }
            }
            $from = $pos + 2;
        }

        return $this->len;
    }

    // ------------------------------------------------------------------ optional tags

    /**
     * @param list<array{0: string, 1: ?string, 2: string}> $attributes
     */
    private function canOmitStartTag(string $lname, array $attributes, bool $foreign, string $omittedBefore): bool
    {
        if (!$this->o->removeOptionalTags || $foreign || [] !== $attributes || !isset(self::OPTIONAL_START[$lname]) || $this->stack->misnested) {
            return false;
        }
        // <tbody>/<colgroup> must stay right after a section/colgroup whose end tag was omitted
        if ('tbody' === $lname && ('tbody' === $omittedBefore || 'thead' === $omittedBefore || 'tfoot' === $omittedBefore)) {
            return false;
        }

        return !('colgroup' === $lname && 'colgroup' === $omittedBefore);
    }

    /**
     * Called before anything else is written: decides whether the held optional tag is omitted.
     *
     * @param 'start'|'end'|'text'|'comment'|'ws'|'eof' $event
     * @param int                                       $closeKind how an end tag closes an open element (ElementStack::CLOSES_*)
     *
     * @return string the rule of the omitted tag, '' if nothing was omitted
     */
    private function resolveHeld(string $event, string $name = '', int $closeKind = ElementStack::CLOSES_NOT): string
    {
        if (null === $this->held) {
            return '';
        }
        [$markup, $rule, $parent, $omittedChild] = $this->held;
        $this->held = null;
        if ($this->stack->misnested) { // the tree is no longer modelled exactly: keep every tag
            $this->out .= $markup;

            return '';
        }
        // the child whose end tag was omitted is still open in the output: if it is special, the implied
        // closing by <li>/<dd>/<dt> or by an "any other end tag" stops at it
        $childBlocks = '' !== $omittedChild && 'p' !== $omittedChild && isset(Html::SPECIAL[$omittedChild]);
        if ($childBlocks && (('start' === $event && \in_array($name, ['li', 'dd', 'dt'], true)) || ('end' === $event && ElementStack::CLOSES_BY_WALK === $closeKind))) {
            $this->out .= $markup;

            return '';
        }
        if ($this->omittable($rule, $parent, $event, $name, $closeKind)) {
            return $rule;
        }
        $this->out .= $markup;

        return '';
    }

    /** The optional tag rules of the WHATWG HTML spec ("immediately followed by" = the next token). */
    private function omittable(string $rule, ?string $parent, string $event, string $name, int $closeKind): bool
    {
        switch ($rule) {
            case '<html':
                return 'comment' !== $event && 'ws' !== $event;
            case '<head':
                return 'start' === $event || ('end' === $event && 'head' === $name);
            case '<body':
                return ('start' === $event && !isset(Html::BODY_START_REQUIRED_BEFORE[$name]))
                    || 'text' === $event || ('end' === $event && ('body' === $name || 'html' === $name));
            case '<tbody':
                return 'start' === $event && 'tr' === $name;
            case '<colgroup':
                return 'start' === $event && 'col' === $name;
            case 'html':
            case 'body':
                return 'start' === $event || 'end' === $event || 'text' === $event || 'eof' === $event;
            case 'head':
                // a <noscript> right after </head> belongs to the body, without </head> to the head
                return ('start' === $event && 'noscript' !== $name) || 'end' === $event || 'text' === $event;
            case 'colgroup':
            case 'caption':
                return 'start' === $event || 'end' === $event;
        }
        if ('start' === $event) {
            if ('p' === $rule && 'table' === $name && true !== $this->noQuirks) {
                return false; // in quirks mode <table> does not close an open <p>
            }

            return isset(Html::OPTIONAL_END_FOLLOWERS[$rule][$name]);
        }
        // "no more content in the parent": the end tag of the parent or an ancestor closes it, but only if it
        // still does with the omitted element open (an "any other end tag" stops at special elements)
        $closesThrough = ElementStack::CLOSES_BY_SCOPE === $closeKind
            || (ElementStack::CLOSES_BY_WALK === $closeKind && !isset(Html::SPECIAL[$rule]));
        // an end tag with the same name would close the element itself once its end tag is gone
        if ('end' === $event && null !== $parent && $closesThrough && $name !== $rule && isset(Html::OPTIONAL_END_AT_PARENT_END[$rule])) {
            return !('p' === $rule && (isset(Html::P_END_REQUIRED_IN[$parent]) || str_contains($parent, '-')));
        }

        return false;
    }

    // ------------------------------------------------------------------ classification

    /**
     * @param list<array{0: string, 1: ?string, 2: string}> $attributes
     */
    private function kindOfStart(string $lname, array $attributes, bool $foreign): int
    {
        if ($foreign) {
            return self::INLINE;
        }
        if (isset(Html::TABLE_PARTS[$lname]) && !$this->stack->has('table') && !$this->stack->has('template')) {
            return self::IGNORED;
        }
        if ('input' === $lname && 0 === strcasecmp(trim(self::attribute($attributes, 'type') ?? '', Html::WS), 'hidden')) {
            return self::TRANSPARENT;
        }

        return $this->kindOf($lname);
    }

    private function kindOf(string $lname): int
    {
        return match (true) {
            isset(Html::BLOCK[$lname]) => self::BLOCK,
            isset(Html::ATOMIC[$lname]) => self::ATOMIC,
            isset(Html::TRANSPARENT[$lname]) => self::TRANSPARENT,
            default => self::INLINE,
        };
    }

    // ------------------------------------------------------------------ attributes

    /** Attribute text that rendering would not change (the common case for generated markup). */
    private function cleanAttributes(string $raw): bool
    {
        if ('' === $raw) {
            return true;
        }
        $o = $this->o;

        return ' ' === $raw[0] && ' ' !== $raw[-1]
            && false === strpbrk($raw, "\t\n\r\f") && !str_contains($raw, '  ') && !str_contains($raw, '/*')
            && !$o->removeAttributeQuotes && !$o->collapseBooleanAttributes && !$o->removeTypeAttributes && !$o->removeEmptyAttributes;
    }

    /**
     * @param list<array{0: string, 1: ?string, 2: string}> $attributes
     *
     * @return array{0: string, 1: bool} rendered attributes, whether the last value is unquoted
     */
    private function renderAttributes(string $element, array $attributes, bool $foreign): array
    {
        $o = $this->o;
        $s = '';
        $lastUnquoted = false;
        $optimize = !$foreign && ($o->collapseBooleanAttributes || $o->removeTypeAttributes || $o->removeEmptyAttributes);
        foreach ($attributes as [$name, $value, $quote]) {
            $normalize = null !== $value && $o->normalizeAttributes && false !== strpbrk($value, Html::WS);
            $lattr = $normalize || $optimize ? strtolower($name) : '';
            if ($normalize) {
                $value = $this->normalizeAttribute($lattr, (string) $value);
            }
            if ($optimize && null !== $value) {
                if ($o->collapseBooleanAttributes
                    && (isset(Html::BOOLEAN_ATTRIBUTES[$lattr][$element]) || isset(Html::BOOLEAN_ATTRIBUTES[$lattr]['*']))) {
                    $value = null;
                } elseif ($o->removeTypeAttributes && 'type' === $lattr && self::isDefaultType($element, $value, $attributes)) {
                    continue;
                } elseif ($o->removeEmptyAttributes && isset(Html::EMPTY_REMOVABLE[$lattr]) && '' === trim($value, Html::WS)) {
                    continue;
                }
            }

            $lastUnquoted = false;
            if (null === $value || ('' === $value && $o->removeAttributeQuotes)) {
                $s .= ' '.$name; // x="" and x are the same
            } elseif ('' === $quote || ($o->removeAttributeQuotes && false === strpbrk($value, Html::WS."\"'=<>`"))) {
                $s .= ' '.$name.'='.$value;
                $lastUnquoted = true;
            } else {
                $s .= ' '.$name.'='.$quote.$value.$quote;
            }
        }

        return [$s, $lastUnquoted];
    }

    /** Only attributes whose whitespace is provably insignificant are touched. */
    private function normalizeAttribute(string $lattr, string $value): string
    {
        if ('class' === $lattr) {
            return trim((string) preg_replace('/[ \t\n\r\f]+/', ' ', $value), ' ');
        }
        if ('style' === $lattr) {
            return Css::minify($value, false, $this->o->removeComments) ?? $value;
        }
        if (false === strpbrk($value, "\r\n")) {
            return $value;
        }
        $first = $lattr[0];
        $isScript = '@' === $first || ':' === $first
            || str_starts_with($lattr, 'x-') || str_starts_with($lattr, 'v-')
            || 1 === preg_match('/^on[a-z]+$/', $lattr);

        return $isScript ? (Js::trimLines($value, $this->o->removeScriptComments) ?? $value) : $value;
    }

    /**
     * @param list<array{0: string, 1: ?string, 2: string}> $attributes
     */
    private static function isDefaultType(string $element, string $value, array $attributes): bool
    {
        $type = strtolower(trim($value, Html::WS));

        return match ($element) {
            'script' => '' !== $type && 'module' !== $type && isset(Html::JS_TYPES[$type]),
            'style' => 'text/css' === $type,
            'link' => 'text/css' === $type && 1 === preg_match('/(^|[ \t\n\r\f])stylesheet([ \t\n\r\f]|$)/i', self::attribute($attributes, 'rel') ?? ''),
            default => false,
        };
    }

    /**
     * @param list<array{0: string, 1: ?string, 2: string}> $attributes
     */
    private static function attribute(array $attributes, string $lname): ?string
    {
        foreach ($attributes as [$name, $value]) {
            if (strtolower($name) === $lname) {
                return $value ?? '';
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ whitespace engine

    private function flushText(): void
    {
        if ('' === $this->text) {
            return;
        }
        $t = $this->text;
        $this->text = '';

        if ($this->stack->verbatim > 0) {
            $this->resolveHeld('text');
            $this->emitContent($t);

            return;
        }
        if (strspn($t, Html::WS) === \strlen($t)) { // indentation between tags: the most common text
            if (!$this->stack->foreign || $this->stack->svgText > 0) {
                $this->whitespace(false !== strpbrk($t, "\r\n")); // (between SVG/MathML elements it renders nothing)
            }

            return;
        }

        $t = $this->collapse($t);
        $first = $t[0];
        $last = $t[-1];
        $leading = ' ' === $first || "\n" === $first;
        if (1 === \strlen($t) && $leading) {
            $this->whitespace("\n" === $first);

            return;
        }
        $trailing = ' ' === $last || "\n" === $last;
        if ($leading) {
            $this->whitespace("\n" === $first);
        }
        $core = substr($t, $leading ? 1 : 0, \strlen($t) - ($leading ? 1 : 0) - ($trailing ? 1 : 0));
        if ('' !== $core) {
            $this->resolveHeld('text');
            $this->emitContent($core);
        }
        if ($trailing) {
            $this->whitespace("\n" === $last);
        }
    }

    /** Collapses ASCII whitespace runs to one space (or one line break when preserving them). */
    private function collapse(string $t): string
    {
        if ($this->o->preserveLineBreaks) {
            $t = preg_replace(['/[ \t\f]*[\r\n][ \t\r\n\f]*/', '/[ \t\f]{2,}|[\t\f]/'], ["\n", ' '], $t);
        } else {
            $t = strtr($t, "\t\n\r\f", '    ');
            if (str_contains($t, '  ')) {
                $t = preg_replace('/ {2,}/', ' ', $t);
            }
        }
        if (null === $t) {
            throw new \RuntimeException('Whitespace collapsing failed: '.preg_last_error_msg());
        }

        return $t;
    }

    private function whitespace(bool $newline): void
    {
        if ($this->stack->misnested || ($this->stack->mayReconstruct && $this->stack->reconstructionPending())) {
            // the parser clones the pending formatting elements right here, even for whitespace:
            // keep it, at exactly this position (an earlier owed space stays at its own position)
            $this->resolveHeld('ws');
            if ($this->owed && '' === $this->deferred) {
                $this->owedNewline = $this->owedNewline || $newline; // adjacent: one space
                $this->out .= $this->separator();
            } else {
                if ($this->owed) {
                    $this->out .= $this->separator().$this->deferred;
                }
                $this->owedNewline = $newline;
                $this->out .= $this->separator();
            }
            $this->owed = false;
            $this->deferred = '';
            $this->stack->reconstruct();

            return;
        }
        if ($this->owed) {
            $this->owedNewline = $this->owedNewline || $newline;

            return;
        }
        $keepAtLineStart = !$this->o->removeWhitespaceAroundBlocks || ($this->o->preserveLineBreaks && $newline);
        if ($this->lineStart && !$keepAtLineStart) {
            return; // never rendered at the start of a line box
        }
        $this->resolveHeld('ws');
        $this->owed = true;
        $this->owedNewline = $newline;
        $this->deferred = '';
    }

    private function separator(): string
    {
        return $this->o->preserveLineBreaks && $this->owedNewline ? "\n" : ' ';
    }

    /** Visible content follows: the owed space is rendered, so it is written at its original position. */
    private function emitContent(string $s): void
    {
        if ($this->owed) {
            $this->out .= $this->separator().$this->deferred;
            $this->owed = false;
            $this->deferred = '';
        }
        $this->out .= $s;
        $this->lineStart = false;
        if ($this->stack->mayReconstruct) {
            $this->stack->reconstruct(); // text and inline content make the parser reconstruct in any case
        }
    }

    /**
     * The start or end tag of an inline element. The markup does not show whether it renders anything: CSS can put
     * content right there (the icon of an icon font in an empty <i class="fa-...">, a marker in ::after), so the tag
     * counts as visible content. An owed space is written in front of it, and whitespace after it is not at the
     * start of a line. Whitespace on both sides of the tag stays, as in "a <b> b": with content in b::before the
     * browser renders both spaces.
     */
    private function emitElementTag(string $s): void
    {
        if ($this->owed) {
            $this->out .= $this->separator().$this->deferred;
            $this->owed = false;
            $this->deferred = '';
            if ($this->stack->mayReconstruct) {
                $this->stack->reconstruct(); // the space is text: the parser reconstructs in front of it
            }
        }
        $this->out .= $s;
        $this->lineStart = false;
    }

    /** Markup that renders nothing by itself (kept comments, invisible elements, foreign tags). */
    private function emitInline(string $s): void
    {
        if ($this->owed) {
            $this->deferred .= $s;
        } else {
            $this->out .= $s;
        }
    }

    /** A block boundary follows: the owed space would not be rendered. */
    private function blockBoundary(): void
    {
        if (!$this->owed) {
            return;
        }
        $keep = !$this->o->removeWhitespaceAroundBlocks || ($this->o->preserveLineBreaks && $this->owedNewline);
        $this->out .= ($keep ? $this->separator() : '').$this->deferred;
        if ($keep) {
            $this->stack->reconstruct();
        }
        $this->owed = false;
        $this->deferred = '';
    }

    /**
     * The document mode a doctype selects, as far as it matters here: true for no-quirks or limited-quirks
     * (where <table> closes an open <p>), null when it would need the full quirks table to tell.
     */
    private static function documentMode(string $doctype): ?bool
    {
        $d = strtolower(trim((string) preg_replace('/\s+/', ' ', substr($doctype, 9, -1))));
        if ('html' === $d || 'html system "about:legacy-compat"' === $d || "html system 'about:legacy-compat'" === $d) {
            return true;
        }
        if (1 === preg_match('#^html public "-//w3c//dtd (xhtml 1\.[01] (strict|transitional|frameset)|html 4\.01 strict)//en" "[^"]+"$#', $d)) {
            return true; // limited quirks or no quirks
        }

        return null;
    }

    private static function isAsciiAlpha(string $c): bool
    {
        return ($c >= 'a' && $c <= 'z') || ($c >= 'A' && $c <= 'Z');
    }
}
