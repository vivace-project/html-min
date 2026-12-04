Minifying HTML
==============

``Vivace\HtmlMin\HtmlMin`` has one method that does the work,
``minify(string $html): string``, and a fluent setter for each
:doc:`option </options>`::

    use Vivace\HtmlMin\HtmlMin;

    $minifier = (new HtmlMin())
        ->removeOptionalTags()
        ->keepCommentsStartingWith('google_ad_section');

    $html = $minifier->minify($html);

The defaults only contain transformations that cannot change the rendered
page. This page describes them; the opt-in optimizations are on the
:doc:`options page </options>`.

A minifier keeps no state between calls: configure it once and use it for as
many documents as you like, also as a shared service.

Whitespace
----------

HtmlMin removes whitespace where the browser does not render it and collapses
it where it does:

* Whitespace next to block-level elements (as the default browser stylesheet
  defines them: ``div``, ``p``, ``li``, ``table``, headings and the like),
  next to ``<br>`` and between the elements of the document structure is
  removed. So is whitespace at the start and end of a block.
* Everywhere else, a run of whitespace becomes one space.
* Whitespace next to the tag of an inline element stays (as one space), also
  next to an empty one: CSS can render content there that the markup does not
  show, such as the icon of an icon font in ``<i class="fa-..."></i>`` or a
  marker in ``::before`` and ``::after``.
* Whitespace around images, form controls and other inline boxes stays.
* Only ASCII whitespace counts: space, tab, line feed, carriage return and form
  feed. A non-breaking space (including the narrow one that ``NumberFormatter``
  writes) is content.

For example:

.. code-block:: html

    <!-- before -->
    <div>
        <a class="btn">
            <i class="fa fa-list"></i>
            List
        </a>
        <p>Line 1 <br>
           Line 2</p>
    </div>

    <!-- after -->
    <div><a class="btn"> <i class="fa fa-list"></i> List </a><p>Line 1<br>Line 2</p></div>

Tags are normalized as well: whitespace and line breaks between attributes
become one space, the space before ``>`` and ``/>`` goes, and
``<!DOCTYPE   html>`` becomes ``<!DOCTYPE html>``. ``<title>`` is trimmed the
way the browser trims ``document.title``.

The content of ``<pre>``, ``<listing>`` and ``<textarea>`` is never changed.

Comments
--------

HTML comments are removed, and so are CSS comments in ``<style>`` elements and
``style`` attributes. These comments are kept:

* conditional comments (``<!--[if mso]> ... <![endif]-->``), which email
  clients still read;
* comments of up to two characters, the hydration markers of React, Vue and
  Svelte (``<!-- -->``, ``<!--$-->``, ``<!--[-->``);
* comments whose trimmed content starts with one of the prefixes in
  ``HtmlMin::DEFAULT_KEPT_COMMENT_PREFIXES``: "important" comments
  (``<!--! ... -->``), SSI and ESI directives (``<!--#include ... -->``,
  ``<!--esi ... -->``) and the markers of Knockout, Livewire, Vue teleports,
  Lit and Qwik;
* CSS comments that start with ``/*!``, which usually hold a license.

To keep further comments, add their prefixes with
:ref:`keepCommentsStartingWith() <html-min-kept-comments>`. To keep all
comments, use ``removeComments(false)``.

Text inside ``<script>`` and ``<textarea>`` that looks like a comment is not an
HTML comment and stays as it is.

Scripts and Styles
------------------

In inline JavaScript and JSON (``<script>`` without a type, with
``type="module"``, a JavaScript type, ``application/json``,
``application/ld+json``, ``importmap`` or ``speculationrules``), HtmlMin
removes indentation, trailing whitespace and blank lines. Line breaks stay, so
automatic semicolon insertion and ``//`` comments keep working. The content of
template literals stays as it is, and code that the minifier cannot lex with
confidence is left untouched.

.. code-block:: html

    <!-- before -->
    <script>
        if (cart.isEmpty()) {
            hideCheckout(); // nothing to pay
        }
    </script>

    <!-- after -->
    <script>if (cart.isEmpty()) {
    hideCheckout(); // nothing to pay
    }</script>

Scripts of other types, such as ``type="text/template"``, are not touched.
Comments in scripts stay unless you turn on
:doc:`removeScriptComments() </options>`. To minify JavaScript
further, use a JavaScript minifier in your asset build.

In ``<style>`` elements, whitespace is collapsed outside of strings and
comments are removed (except ``/*! ... */``).

Attributes
----------

Attribute values are never changed, with three exceptions where whitespace is
provably insignificant:

* ``class``, a list of tokens: whitespace becomes one space and is trimmed;
* ``style``, which is CSS: whitespace is collapsed and comments are removed;
* the indentation of multi-line script attributes (``on*``, ``x-*``, ``v-*``,
  ``@*``, ``:*``), as used by Alpine.js and Vue.

.. code-block:: html

    <!-- before -->
    <div class="
        card
        card--wide" x-data="{
            open: false,
            toggle() { this.open = !this.open }
        }">

    <!-- after -->
    <div class="card card--wide" x-data="{
    open: false,
    toggle() { this.open = !this.open }
    }">

Fail-Safe Operation
-------------------

``minify()`` never returns less than it got. If anything goes wrong during the
minification, it returns the input unchanged. Invalid UTF-8 and other
encodings are no error: the input is processed as bytes, and bytes that are
not valid UTF-8 stay as they are.

To see the exception instead, for example in a test, turn the fail-safe
operation off::

    $minifier = (new HtmlMin())->failSafe(false);

Input That May Not Be HTML
--------------------------

If the input may be something other than an HTML document, let HtmlMin
minify only input that starts with a ``<!DOCTYPE>`` (after an optional byte
order mark, whitespace and comments)::

    $minifier = (new HtmlMin())->onlyIfDoctype();

    $minifier->minify('{"status": "ok"}');      // returned unchanged
    $minifier->minify("<!DOCTYPE html>\n...");  // minified
