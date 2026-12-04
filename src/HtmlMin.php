<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin;

use Vivace\HtmlMin\Internal\Minification;
use Vivace\HtmlMin\Internal\Options;

/**
 * HTML minifier: removes whitespace and comments without changing what the browser renders.
 *
 *     $html = (new HtmlMin())->minify($html);
 *
 * The minifier is a single pass over the markup that follows the HTML tokenizer, it keeps no state
 * between calls and never returns less than it got: if anything goes wrong, the input is returned.
 */
final class HtmlMin
{
    /**
     * Comments whose (trimmed) content starts with one of these are kept: conditional comments,
     * "important" comments, SSI/ESI directives and the markers of Knockout, Livewire, Vue teleports, Lit and Qwik.
     * Comments of up to two characters are always kept (React/Vue/Svelte hydration markers).
     */
    public const DEFAULT_KEPT_COMMENT_PREFIXES = [
        '[', ']', '<!', '!', '#', 'esi', 'ko ', '/ko', 'Livewire', 'teleport', 'lit-', '/lit-', '?lit$', 'qv', '/qv',
    ];

    private bool $onlyIfDoctype = false;
    private bool $removeComments = true;
    /** @var list<string> */
    private array $keptCommentPrefixes = self::DEFAULT_KEPT_COMMENT_PREFIXES;
    private bool $removeWhitespaceAroundBlocks = true;
    private bool $preserveLineBreaks = false;
    private bool $trimScripts = true;
    private bool $collapseStyles = true;
    private bool $normalizeAttributes = true;
    private bool $removeTrailingSlashes = false;
    private bool $removeScriptComments = false;
    private bool $removeAttributeQuotes = false;
    private bool $removeOptionalTags = false;
    private bool $removeTypeAttributes = false;
    private bool $collapseBooleanAttributes = false;
    private bool $removeEmptyAttributes = false;
    private bool $failSafe = true;

    public function minify(string $html): string
    {
        if ('' === $html || ($this->onlyIfDoctype && !self::startsWithDoctype($html))) {
            return $html;
        }

        try {
            return (new Minification($html, $this->options()))->run();
        } catch (\Throwable $e) {
            if ($this->failSafe) {
                return $html;
            }

            throw $e;
        }
    }

    /**
     * Remove HTML comments and CSS comments in <style>/style="" (default: true).
     * Kept: conditional comments, hydration/framework markers, configured prefixes and CSS "/*! ... *\/".
     */
    public function removeComments(bool $enable = true): self
    {
        $this->removeComments = $enable;

        return $this;
    }

    /** Keep additional comments, e.g. keepCommentsStartingWith('google_ad_section'). */
    public function keepCommentsStartingWith(string ...$prefixes): self
    {
        foreach ($prefixes as $prefix) {
            if ('' !== $prefix && !\in_array($prefix, $this->keptCommentPrefixes, true)) {
                $this->keptCommentPrefixes[] = $prefix;
            }
        }

        return $this;
    }

    /**
     * Remove whitespace next to block-level elements, where browsers don't render it (default: true).
     * Disable for "conservative" mode: whitespace is only ever collapsed to a single space, which is
     * safe even if your CSS turns block elements into inline ones.
     */
    public function removeWhitespaceAroundBlocks(bool $enable = true): self
    {
        $this->removeWhitespaceAroundBlocks = $enable;

        return $this;
    }

    /**
     * Collapse whitespace that contains a line break to a single line break instead of a space or
     * nothing (default: false). Gives one element per line without any indentation.
     */
    public function preserveLineBreaks(bool $enable = true): self
    {
        $this->preserveLineBreaks = $enable;

        return $this;
    }

    /**
     * Remove indentation, trailing whitespace and blank lines inside inline JavaScript and JSON
     * <script> elements (default: true). Line breaks are kept, so ASI and // comments are unaffected;
     * code that can't be lexed with confidence is left untouched.
     */
    public function trimScripts(bool $enable = true): self
    {
        $this->trimScripts = $enable;

        return $this;
    }

    /** Collapse whitespace inside <style> elements, outside of strings and comments (default: true). */
    public function collapseStyles(bool $enable = true): self
    {
        $this->collapseStyles = $enable;

        return $this;
    }

    /**
     * Normalize whitespace inside attribute values where it is provably insignificant (default: true):
     * class (token list), style (CSS) and the indentation of multi-line script attributes
     * (on*, x-*, v-*, @*, :*). All other attribute values are never touched.
     */
    public function normalizeAttributes(bool $enable = true): self
    {
        $this->normalizeAttributes = $enable;

        return $this;
    }

    // ------------------------------------------------------------------ opt-in optimizations

    /**
     * Remove comments from inline JavaScript (default: false). Keeps "/*! ... *\/" and "//# sourceMappingURL".
     *
     * Opt-in because it is not provably safe: telling a regex literal from a division needs a heuristic
     * (the script is left untouched when the lexer is unsure) and code may read its own source text via
     * Function.prototype.toString().
     */
    public function removeScriptComments(bool $enable = true): self
    {
        $this->removeScriptComments = $enable;

        return $this;
    }

    /** Write attribute values without quotes where the spec allows it: class="nav" -> class=nav, x="" -> x. */
    public function removeAttributeQuotes(bool $enable = true): self
    {
        $this->removeAttributeQuotes = $enable;

        return $this;
    }

    /**
     * Omit tags the HTML spec declares optional: </li>, </p>, </td>, </tr>, </option>, <html>, <head>, <body>,
     * </body>, </html>, <tbody>, ... The parsed DOM stays identical. Tags with attributes are kept.
     */
    public function removeOptionalTags(bool $enable = true): self
    {
        $this->removeOptionalTags = $enable;

        return $this;
    }

    /** Remove default type attributes: <script type="text/javascript">, <style type="text/css">, stylesheet links. */
    public function removeTypeAttributes(bool $enable = true): self
    {
        $this->removeTypeAttributes = $enable;

        return $this;
    }

    /**
     * Write boolean attributes without value: disabled="disabled" -> disabled. Only on the elements the
     * attribute is boolean for, so custom elements and components are never touched. Note that CSS
     * selectors like [disabled="disabled"] no longer match.
     */
    public function collapseBooleanAttributes(bool $enable = true): self
    {
        $this->collapseBooleanAttributes = $enable;

        return $this;
    }

    /** Remove class="", id="" and style="" (never alt="", value="", title="" or lang="", they carry meaning). */
    public function removeEmptyAttributes(bool $enable = true): self
    {
        $this->removeEmptyAttributes = $enable;

        return $this;
    }

    /** Write HTML void elements as <br> instead of <br /> (default: false). SVG/MathML are never touched. */
    public function removeTrailingSlashes(bool $enable = true): self
    {
        $this->removeTrailingSlashes = $enable;

        return $this;
    }

    /**
     * Only minify documents that start with a <!DOCTYPE> (after optional BOM, whitespace and comments).
     * Useful when the input may be something other than HTML (default: false).
     */
    public function onlyIfDoctype(bool $enable = true): self
    {
        $this->onlyIfDoctype = $enable;

        return $this;
    }

    /** Return the input unchanged instead of throwing if minification fails (default: true). */
    public function failSafe(bool $enable = true): self
    {
        $this->failSafe = $enable;

        return $this;
    }

    private function options(): Options
    {
        return new Options(
            removeComments: $this->removeComments,
            keptCommentPrefixes: $this->keptCommentPrefixes,
            removeWhitespaceAroundBlocks: $this->removeWhitespaceAroundBlocks,
            preserveLineBreaks: $this->preserveLineBreaks,
            trimScripts: $this->trimScripts,
            collapseStyles: $this->collapseStyles,
            normalizeAttributes: $this->normalizeAttributes,
            removeTrailingSlashes: $this->removeTrailingSlashes,
            removeScriptComments: $this->removeScriptComments,
            removeAttributeQuotes: $this->removeAttributeQuotes,
            removeOptionalTags: $this->removeOptionalTags,
            removeTypeAttributes: $this->removeTypeAttributes,
            collapseBooleanAttributes: $this->collapseBooleanAttributes,
            removeEmptyAttributes: $this->removeEmptyAttributes,
        );
    }

    private static function startsWithDoctype(string $html): bool
    {
        $p = str_starts_with($html, "\xEF\xBB\xBF") ? 3 : 0;
        while (true) {
            $p += strspn($html, " \t\n\r\f", $p);
            if ('<!--' !== substr($html, $p, 4)) {
                return 0 === strncasecmp(substr($html, $p, 9), '<!doctype', 9);
            }
            $end = strpos($html, '-->', $p + 4);
            if (false === $end) {
                return false;
            }
            $p = $end + 3;
        }
    }
}
