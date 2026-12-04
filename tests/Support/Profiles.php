<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Tests\Support;

use Vivace\HtmlMin\HtmlMin;

/** Named minifier configurations the semantic, fuzz and benchmark tests run with. */
final class Profiles
{
    public const DEFAULT = 'default';
    public const ALL_OPTIONS = 'all options';
    public const CONSERVATIVE = 'conservative';
    public const LINE_BREAKS = 'line breaks';

    /** @return list<string> */
    public static function names(): array
    {
        return [self::DEFAULT, self::ALL_OPTIONS, self::CONSERVATIVE, self::LINE_BREAKS];
    }

    public static function create(string $name): HtmlMin
    {
        $minifier = (new HtmlMin())->failSafe(false);

        return match ($name) {
            self::DEFAULT => $minifier,
            self::ALL_OPTIONS => $minifier
                ->removeAttributeQuotes()
                ->removeOptionalTags()
                ->removeTypeAttributes()
                ->collapseBooleanAttributes()
                ->removeEmptyAttributes()
                ->removeScriptComments()
                ->removeTrailingSlashes(),
            self::CONSERVATIVE => $minifier->removeWhitespaceAroundBlocks(false),
            self::LINE_BREAKS => $minifier->preserveLineBreaks(),
            default => throw new \InvalidArgumentException("Unknown profile $name"),
        };
    }

    public static function removesScriptComments(string $name): bool
    {
        return self::ALL_OPTIONS === $name;
    }
}
