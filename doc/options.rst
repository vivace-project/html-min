Options
=======

Every option is a fluent setter of ``Vivace\HtmlMin\HtmlMin`` that returns the
minifier. The setters that switch something take one argument,
``bool $enable = true``: call them without an argument to turn the option on,
with ``false`` to turn it off::

    use Vivace\HtmlMin\HtmlMin;

    $minifier = (new HtmlMin())
        ->removeOptionalTags()               // turn an opt-in optimization on
        ->removeWhitespaceAroundBlocks(false); // turn a default off

The defaults only contain transformations that cannot change the rendered
page. The opt-in optimizations save more bytes, but some of them can matter for
CSS selectors or for code that reads the markup, and ``removeScriptComments()``
relies on a heuristic, as described below.

Default Transformations
-----------------------

These options are on by default. :doc:`Minifying HTML </minifying>` describes
what they do in detail.

``removeComments()``
    **default**: on

    Removes HTML comments and CSS comments in ``<style>`` elements and
    ``style`` attributes. Conditional comments, hydration markers, the
    :ref:`kept prefixes <html-min-kept-comments>` and CSS comments starting
    with ``/*!`` stay.

``removeWhitespaceAroundBlocks()``
    **default**: on

    Removes whitespace next to block-level elements, where browsers do not
    render it; elsewhere whitespace is collapsed to one space. With ``false``,
    the minifier works in conservative mode and only ever collapses whitespace
    to one space. Use it if your CSS turns block elements into inline ones
    (``li { display: inline }``):

    .. code-block:: html

        <!-- before -->
        <ul>
            <li>One</li>
            <li>Two</li>
        </ul>

        <!-- default -->
        <ul><li>One</li><li>Two</li></ul>

        <!-- removeWhitespaceAroundBlocks(false) -->
        <ul> <li>One</li> <li>Two</li> </ul>

``trimScripts()``
    **default**: on

    Removes indentation, trailing whitespace and blank lines inside inline
    JavaScript and JSON ``<script>`` elements. Line breaks stay.

``collapseStyles()``
    **default**: on

    Collapses whitespace inside ``<style>`` elements, outside of strings and
    comments.

``normalizeAttributes()``
    **default**: on

    Normalizes whitespace in ``class`` and ``style`` attributes and removes the
    indentation of multi-line script attributes (``on*``, ``x-*``, ``v-*``,
    ``@*``, ``:*``). No other attribute value is touched.

``failSafe()``
    **default**: on

    Returns the input unchanged instead of throwing an exception when the
    minification fails.

Opt-in Optimizations
--------------------

These options are off by default.

``preserveLineBreaks()``
    Collapses whitespace that contains a line break to one line break instead
    of a space or nothing. The result has one element per line and no
    indentation:

    .. code-block:: html

        <ul class="nav nav--main">
        <li><a href="/">Start</a></li>
        <li><a href="/shop">Shop</a></li>
        </ul>

``removeOptionalTags()``
    Omits the tags that the HTML standard declares optional: ``</li>``,
    ``</p>``, ``</td>``, ``</tr>``, ``</option>``, ``<html>``, ``<head>``,
    ``<body>``, ``</body>``, ``</html>``, ``<tbody>`` and others. The parsed
    DOM stays identical. Tags with attributes are kept (``<html lang="en">``):

    .. code-block:: html

        <!-- before -->
        <!DOCTYPE html><html><head><title>Shop</title></head><body><ul><li>a</li><li>b</li></ul></body></html>

        <!-- after -->
        <!DOCTYPE html><title>Shop</title><ul><li>a<li>b</ul>

``removeAttributeQuotes()``
    Writes attribute values without quotes where the standard allows it:
    ``class="nav"`` becomes ``class=nav``, ``data-x=""`` becomes ``data-x``.
    Values with spaces or special characters keep their quotes.

``collapseBooleanAttributes()``
    Writes boolean attributes without value: ``disabled="disabled"`` becomes
    ``disabled``. Only on the elements of the HTML standard the attribute is
    boolean for, so custom elements and framework components are never
    touched; ``hidden`` is not treated as boolean (``hidden="until-found"``).

    .. caution::

        CSS selectors such as ``[disabled="disabled"]`` no longer match
        afterwards.

``removeTypeAttributes()``
    Removes default type attributes: ``type="text/javascript"`` on
    ``<script>``, ``type="text/css"`` on ``<style>`` and on stylesheet
    ``<link>`` elements. ``type="module"``, JSON scripts and other links such as
    icons keep theirs.

``removeEmptyAttributes()``
    Removes ``class=""``, ``id=""`` and ``style=""``. Empty ``alt``, ``value``,
    ``title`` and ``lang`` attributes carry meaning and stay.

``removeScriptComments()``
    Removes comments from inline JavaScript, except ``/*! ... */`` and
    ``//# sourceMappingURL``.

    .. caution::

        This option is opt-in because it is not provably safe: telling a
        regular expression literal from a division needs a heuristic (the
        script is left untouched when the lexer is unsure), and code can read
        its own source through ``Function.prototype.toString()``.

``removeTrailingSlashes()``
    Writes HTML void elements as ``<br>`` instead of ``<br />``. Elements in
    SVG and MathML are never touched.

``onlyIfDoctype()``
    Minifies only input that starts with a ``<!DOCTYPE>``, after an optional
    byte order mark, whitespace and comments. Useful when the input may be
    something other than HTML.

.. _html-min-kept-comments:

Keeping Comments
----------------

``keepCommentsStartingWith(string ...$prefixes)`` keeps the comments whose
trimmed content starts with one of the given prefixes, in addition to those
the minifier always keeps (``HtmlMin::DEFAULT_KEPT_COMMENT_PREFIXES``)::

    $minifier = (new HtmlMin())->keepCommentsStartingWith('google_ad_section');

    // <!-- google_ad_section_start --><p>x</p><!-- note -->
    // becomes
    // <!-- google_ad_section_start --><p>x</p>

All Options Together
--------------------

With every opt-in optimization turned on, a small document shrinks like this::

    $minifier = (new HtmlMin())
        ->removeOptionalTags()
        ->removeAttributeQuotes()
        ->collapseBooleanAttributes()
        ->removeTypeAttributes();

.. code-block:: html

    <!-- before -->
    <!DOCTYPE html>
    <html lang="en">
        <head>
            <meta charset="utf-8">
            <title>Shop</title>
            <link rel="stylesheet" type="text/css" href="/app.css">
        </head>
        <body>
            <form>
                <input type="checkbox" name="news" checked="checked">
                <button type="submit" disabled="disabled">Send</button>
            </form>
        </body>
    </html>

    <!-- after -->
    <!DOCTYPE html><html lang=en><meta charset=utf-8><title>Shop</title><link rel=stylesheet href=/app.css><form><input type=checkbox name=news checked> <button type=submit disabled>Send</button></form>

The space between the checkbox and the button stays: both are inline boxes,
and the browser renders the space between them.

Options Reference
-----------------

==========================================  =======  =====================================================
Setter                                      Default  Effect
==========================================  =======  =====================================================
``removeComments()``                        on       HTML and CSS comments, except the kept ones
``removeWhitespaceAroundBlocks()``          on       whitespace next to block-level elements
``trimScripts()``                           on       indentation and blank lines in scripts and JSON
``collapseStyles()``                        on       whitespace in ``<style>``
``normalizeAttributes()``                   on       whitespace in ``class``, ``style``, script attributes
``failSafe()``                              on       return the input instead of throwing
``preserveLineBreaks()``                    off      keep one line break instead of a space
``removeOptionalTags()``                    off      optional start and end tags
``removeAttributeQuotes()``                 off      quotes where the standard allows it
``collapseBooleanAttributes()``             off      ``disabled="disabled"`` → ``disabled``
``removeTypeAttributes()``                  off      default ``type`` attributes
``removeEmptyAttributes()``                 off      empty ``class``, ``id`` and ``style``
``removeScriptComments()``                  off      comments in inline JavaScript
``removeTrailingSlashes()``                 off      ``<br />`` → ``<br>``
``onlyIfDoctype()``                         off      minify only documents with a doctype
``keepCommentsStartingWith(...$prefixes)``  none     further comments to keep
==========================================  =======  =====================================================
