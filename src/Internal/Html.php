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
 * Element categories taken from the WHATWG HTML spec and the default CSS of browsers.
 *
 * @internal
 */
final class Html
{
    /** ASCII whitespace as defined by the HTML spec. NBSP and other Unicode spaces are content. */
    public const WS = " \t\n\r\f";

    /** Elements without content and without an end tag. */
    public const VOID = [
        'area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true, 'hr' => true, 'img' => true,
        'input' => true, 'link' => true, 'meta' => true, 'source' => true, 'track' => true, 'wbr' => true,
        'basefont' => true, 'bgsound' => true, 'frame' => true, 'keygen' => true, 'param' => true,
    ];

    /** Content is not markup: copied byte for byte up to the matching end tag. */
    public const RAW_TEXT = [
        'script' => true, 'style' => true, 'textarea' => true, 'title' => true,
        'xmp' => true, 'iframe' => true, 'noembed' => true, 'noframes' => true,
    ];

    /**
     * Whitespace next to these tags is never rendered: block-level boxes (default UA stylesheet),
     * forced line breaks and document structure.
     */
    public const BLOCK = [
        'html' => true, 'head' => true, 'body' => true, 'title' => true,
        'address' => true, 'article' => true, 'aside' => true, 'blockquote' => true, 'br' => true, 'caption' => true,
        'center' => true, 'col' => true, 'colgroup' => true, 'dd' => true, 'details' => true, 'dialog' => true,
        'dir' => true, 'div' => true, 'dl' => true, 'dt' => true, 'fieldset' => true, 'figcaption' => true,
        'figure' => true, 'footer' => true, 'form' => true, 'frame' => true, 'frameset' => true, 'h1' => true,
        'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true, 'header' => true, 'hgroup' => true,
        'hr' => true, 'legend' => true, 'li' => true, 'listing' => true, 'main' => true, 'menu' => true, 'nav' => true,
        'ol' => true, 'optgroup' => true, 'option' => true, 'p' => true, 'pre' => true, 'search' => true,
        'section' => true, 'summary' => true, 'table' => true, 'tbody' => true, 'td' => true, 'tfoot' => true,
        'th' => true, 'thead' => true, 'tr' => true, 'ul' => true, 'xmp' => true, 'plaintext' => true,
    ];

    /** Atomic inline boxes: whitespace around them is significant, inside them a new line box starts. */
    public const ATOMIC = [
        'img' => true, 'input' => true, 'button' => true, 'select' => true, 'textarea' => true, 'video' => true,
        'audio' => true, 'iframe' => true, 'object' => true, 'embed' => true, 'canvas' => true, 'svg' => true,
        'math' => true, 'meter' => true, 'progress' => true,
    ];

    /** Generate no box at all: they neither produce nor separate rendered text. */
    public const TRANSPARENT = [
        'script' => true, 'style' => true, 'template' => true, 'noscript' => true, 'link' => true, 'meta' => true,
        'base' => true, 'area' => true, 'source' => true, 'track' => true, 'param' => true,
        'datalist' => true,
    ];

    /** Start/end tags of these are ignored by the parser outside of a table. */
    public const TABLE_PARTS = [
        'caption' => true, 'col' => true, 'colgroup' => true, 'tbody' => true, 'td' => true, 'tfoot' => true,
        'th' => true, 'thead' => true, 'tr' => true,
    ];

    /** Start tags that close an open <p> ("close a p element" in the tree construction rules). */
    public const CLOSES_P = [
        'address' => true, 'article' => true, 'aside' => true, 'blockquote' => true, 'center' => true,
        'details' => true, 'dialog' => true, 'dir' => true, 'div' => true, 'dl' => true, 'fieldset' => true,
        'figcaption' => true, 'figure' => true, 'footer' => true, 'form' => true, 'h1' => true, 'h2' => true,
        'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true, 'header' => true, 'hgroup' => true, 'hr' => true,
        'main' => true, 'menu' => true, 'nav' => true, 'ol' => true, 'p' => true, 'pre' => true, 'section' => true,
        'summary' => true, 'table' => true, 'ul' => true, 'li' => true, 'dd' => true, 'dt' => true,
        'listing' => true, 'xmp' => true, 'plaintext' => true, 'search' => true,
    ];

    public const HEADINGS = ['h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true];

    /** Start tags that can close open elements (or insert implied ones) in the tree builder. */
    public const IMPLIES_END_TAGS = self::CLOSES_P + [
        'option' => true, 'optgroup' => true, 'td' => true, 'th' => true, 'tr' => true, 'tbody' => true,
        'thead' => true, 'tfoot' => true, 'col' => true, 'colgroup' => true, 'a' => true, 'button' => true,
        'select' => true,
    ];

    /** "Has an element in scope" boundaries. */
    public const DEFAULT_SCOPE = [
        'applet' => true, 'caption' => true, 'html' => true, 'table' => true, 'td' => true, 'th' => true,
        'marquee' => true, 'object' => true, 'template' => true, 'svg' => true, 'math' => true,
        'foreignobject' => true,
    ];

    public const BUTTON_SCOPE = self::DEFAULT_SCOPE + ['button' => true];

    public const LIST_ITEM_SCOPE = self::DEFAULT_SCOPE + ['ol' => true, 'ul' => true];

    public const TABLE_SCOPE = ['html' => true, 'table' => true, 'template' => true];

    public const JS_TYPES = [
        '' => true, 'module' => true, 'text/javascript' => true, 'application/javascript' => true,
        'text/ecmascript' => true, 'application/ecmascript' => true, 'application/x-javascript' => true,
        'text/x-javascript' => true, 'text/jscript' => true, 'text/livescript' => true,
        'text/javascript1.0' => true, 'text/javascript1.1' => true, 'text/javascript1.2' => true,
        'text/javascript1.3' => true, 'text/javascript1.4' => true, 'text/javascript1.5' => true,
    ];

    public const JSON_TYPES = [
        'application/json' => true, 'application/ld+json' => true, 'importmap' => true,
        'speculationrules' => true,
    ];

    /**
     * Boolean attributes and the elements they are boolean on ('*' = global). Restricted to the elements of
     * the spec, so custom elements and framework components that read the value are never touched.
     * "hidden" is not boolean any more (hidden="until-found").
     */
    public const BOOLEAN_ATTRIBUTES = [
        'allowfullscreen' => ['iframe' => true], 'alpha' => ['input' => true], 'async' => ['script' => true],
        'autofocus' => ['*' => true], 'autoplay' => ['audio' => true, 'video' => true], 'checked' => ['input' => true],
        'controls' => ['audio' => true, 'video' => true], 'default' => ['track' => true], 'defer' => ['script' => true],
        'disabled' => ['button' => true, 'fieldset' => true, 'input' => true, 'optgroup' => true, 'option' => true, 'select' => true, 'textarea' => true, 'link' => true],
        'disablepictureinpicture' => ['video' => true], 'disableremoteplayback' => ['audio' => true, 'video' => true],
        'formnovalidate' => ['button' => true, 'input' => true], 'inert' => ['*' => true], 'ismap' => ['img' => true],
        'itemscope' => ['*' => true], 'loop' => ['audio' => true, 'video' => true], 'multiple' => ['input' => true, 'select' => true],
        'muted' => ['audio' => true, 'video' => true], 'nomodule' => ['script' => true], 'novalidate' => ['form' => true],
        'open' => ['details' => true, 'dialog' => true], 'playsinline' => ['video' => true],
        'readonly' => ['input' => true, 'textarea' => true], 'required' => ['input' => true, 'select' => true, 'textarea' => true],
        'reversed' => ['ol' => true], 'selected' => ['option' => true],
        'shadowrootclonable' => ['template' => true], 'shadowrootdelegatesfocus' => ['template' => true], 'shadowrootserializable' => ['template' => true],
        'compact' => ['dir' => true, 'dl' => true, 'menu' => true, 'ol' => true, 'ul' => true], 'declare' => ['object' => true],
        'nohref' => ['area' => true], 'noresize' => ['frame' => true], 'noshade' => ['hr' => true], 'nowrap' => ['td' => true, 'th' => true],
        'typemustmatch' => ['object' => true],
    ];

    /** Attributes whose empty value means the same as no attribute. alt="", value="", title="" and lang="" do not. */
    public const EMPTY_REMOVABLE = ['class' => true, 'id' => true, 'style' => true];

    // ---- optional tags (WHATWG HTML, 13.1.2.4) ----

    /** End tags that may be omitted when the next tag is one of these start tags. */
    public const OPTIONAL_END_FOLLOWERS = [
        'li' => ['li' => true],
        'dt' => ['dt' => true, 'dd' => true],
        'dd' => ['dd' => true, 'dt' => true],
        'p' => [
            'address' => true, 'article' => true, 'aside' => true, 'blockquote' => true, 'details' => true, 'dialog' => true,
            'div' => true, 'dl' => true, 'fieldset' => true, 'figcaption' => true, 'figure' => true, 'footer' => true,
            'form' => true, 'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true,
            'header' => true, 'hgroup' => true, 'hr' => true, 'main' => true, 'menu' => true, 'nav' => true, 'ol' => true,
            'p' => true, 'pre' => true, 'search' => true, 'section' => true, 'table' => true, 'ul' => true,
        ],
        'rt' => ['rt' => true, 'rp' => true],
        'rp' => ['rt' => true, 'rp' => true],
        'optgroup' => ['optgroup' => true, 'hr' => true],
        'option' => ['option' => true, 'optgroup' => true, 'hr' => true],
        'thead' => ['tbody' => true, 'tfoot' => true],
        'tbody' => ['tbody' => true, 'tfoot' => true],
        'tfoot' => [],
        'tr' => ['tr' => true],
        'td' => ['td' => true, 'th' => true],
        'th' => ['td' => true, 'th' => true],
    ];

    /** End tags that may also be omitted when the parent element ends. */
    public const OPTIONAL_END_AT_PARENT_END = [
        'li' => true, 'dd' => true, 'p' => true, 'rt' => true, 'rp' => true, 'optgroup' => true, 'option' => true,
        'tbody' => true, 'tfoot' => true, 'tr' => true, 'td' => true, 'th' => true,
    ];

    /** A </p> must stay when its parent is one of these (or an autonomous custom element). */
    public const P_END_REQUIRED_IN = [
        'a' => true, 'audio' => true, 'del' => true, 'ins' => true, 'map' => true, 'noscript' => true, 'video' => true,
    ];

    /** End tags the "in body" rules close only if an element with that name is in scope. */
    public const SCOPED_END_TAGS = [
        'address' => true, 'article' => true, 'aside' => true, 'blockquote' => true, 'button' => true, 'center' => true,
        'details' => true, 'dialog' => true, 'dir' => true, 'div' => true, 'dl' => true, 'fieldset' => true,
        'figcaption' => true, 'figure' => true, 'footer' => true, 'header' => true, 'hgroup' => true, 'listing' => true,
        'main' => true, 'menu' => true, 'nav' => true, 'ol' => true, 'pre' => true, 'search' => true, 'section' => true,
        'summary' => true, 'ul' => true, 'form' => true, 'dd' => true, 'dt' => true, 'applet' => true, 'marquee' => true,
        'object' => true,
        // formatting elements (the adoption agency algorithm is approximated by "in scope")
        'a' => true, 'b' => true, 'big' => true, 'code' => true, 'em' => true, 'font' => true, 'i' => true, 'nobr' => true,
        's' => true, 'small' => true, 'strike' => true, 'strong' => true, 'tt' => true, 'u' => true,
    ];

    /** Formatting elements: their end tags run the adoption agency algorithm when a block is open inside. */
    public const FORMATTING = [
        'a' => true, 'b' => true, 'big' => true, 'code' => true, 'em' => true, 'font' => true, 'i' => true, 'nobr' => true,
        's' => true, 'small' => true, 'strike' => true, 'strong' => true, 'tt' => true, 'u' => true,
    ];

    /** The "special" category: "any other end tag" is ignored when one of these is in the way. */
    public const SPECIAL = [
        'address' => true, 'applet' => true, 'area' => true, 'article' => true, 'aside' => true, 'base' => true,
        'basefont' => true, 'bgsound' => true, 'blockquote' => true, 'body' => true, 'br' => true, 'button' => true,
        'caption' => true, 'center' => true, 'col' => true, 'colgroup' => true, 'dd' => true, 'details' => true,
        'dir' => true, 'div' => true, 'dl' => true, 'dt' => true, 'embed' => true, 'fieldset' => true,
        'figcaption' => true, 'figure' => true, 'footer' => true, 'form' => true, 'frame' => true, 'frameset' => true,
        'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true, 'head' => true,
        'header' => true, 'hgroup' => true, 'hr' => true, 'html' => true, 'iframe' => true, 'img' => true,
        'input' => true, 'keygen' => true, 'li' => true, 'link' => true, 'listing' => true, 'main' => true,
        'marquee' => true, 'menu' => true, 'meta' => true, 'nav' => true, 'noembed' => true, 'noframes' => true,
        'noscript' => true, 'object' => true, 'ol' => true, 'p' => true, 'param' => true, 'plaintext' => true,
        'pre' => true, 'script' => true, 'search' => true, 'section' => true, 'select' => true, 'source' => true,
        'style' => true, 'summary' => true, 'table' => true, 'tbody' => true, 'td' => true, 'template' => true,
        'textarea' => true, 'tfoot' => true, 'th' => true, 'thead' => true, 'title' => true, 'tr' => true,
        'track' => true, 'ul' => true, 'wbr' => true, 'xmp' => true, 'foreignobject' => true, 'desc' => true,
    ];

    /** <body> must stay when the first thing inside is one of these. */
    public const BODY_START_REQUIRED_BEFORE = [
        'meta' => true, 'noscript' => true, 'link' => true, 'script' => true, 'style' => true, 'template' => true,
    ];
}
