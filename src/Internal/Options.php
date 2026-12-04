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
 * Immutable snapshot of the minifier options for one run.
 *
 * @internal
 */
final class Options
{
    /**
     * @param list<string> $keptCommentPrefixes
     */
    public function __construct(
        public readonly bool $removeComments,
        public readonly array $keptCommentPrefixes,
        public readonly bool $removeWhitespaceAroundBlocks,
        public readonly bool $preserveLineBreaks,
        public readonly bool $trimScripts,
        public readonly bool $collapseStyles,
        public readonly bool $normalizeAttributes,
        public readonly bool $removeTrailingSlashes,
        public readonly bool $removeScriptComments,
        public readonly bool $removeAttributeQuotes,
        public readonly bool $removeOptionalTags,
        public readonly bool $removeTypeAttributes,
        public readonly bool $collapseBooleanAttributes,
        public readonly bool $removeEmptyAttributes,
    ) {
    }
}
