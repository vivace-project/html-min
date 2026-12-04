Safety and Limitations
======================

HtmlMin follows the rules the browser uses to parse HTML, so that the minified
document gives the same DOM and the same rendered text as the original. Its
test suite checks this with the HTML5 parser of PHP 8.4, on real-world pages
and on generated documents.

What Is Never Changed
---------------------

* The content of ``<pre>``, ``<listing>`` and ``<textarea>``, the content of
  ``<script>`` and ``<style>`` except the documented trimming, and the
  structure of ``<template>``.
* Attribute values, except whitespace in ``class`` and ``style`` and the
  indentation of multi-line script attributes.
* Non-ASCII whitespace: a non-breaking space, the narrow non-breaking space
  that ``NumberFormatter`` writes and other Unicode spaces are content. Only
  ASCII whitespace is collapsed.
* Bytes of invalid UTF-8 or of other encodings: the input is processed as
  bytes.
* Whitespace the browser renders: around inline elements, images, form
  controls and other inline boxes.
* Whitespace next to the tag of an inline element, also an empty one: CSS can
  render content there that the markup does not show, such as the icon of an
  icon font in ``<i class="fa-..."></i>`` or a marker in ``::before`` and
  ``::after``.

Limitations
-----------

CSS That Changes the Display of Elements
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

HtmlMin removes whitespace next to block-level elements as the default
browser stylesheet defines them. If your CSS turns block elements into inline
ones (``li { display: inline }``), the removed whitespace was visible. Use the
conservative mode in that case, which only ever collapses whitespace to one
space::

    $minifier = (new HtmlMin())->removeWhitespaceAroundBlocks(false);

Inline JavaScript
~~~~~~~~~~~~~~~~~

Inline JavaScript is not minified beyond removing indentation and blank lines,
and comments if you turn on ``removeScriptComments()``. Use a JavaScript
minifier in your asset build for more.

Server-Side Rendered Output of Hydrating Frameworks
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

HtmlMin keeps the hydration markers of React, Vue, Svelte, Lit, Qwik,
Livewire and Knockout. Collapsing whitespace inside text nodes can still cause
hydration mismatches when the client renders the same text with the original
whitespace. Do not minify such output.

.. note::

    No option turns the handling of whitespace off completely: even in the
    conservative mode (``removeWhitespaceAroundBlocks(false)``), runs of
    whitespace are collapsed to one space.

Misnested Markup
~~~~~~~~~~~~~~~~

Misnested markup such as ``<b><p>...</b>`` makes the browser rearrange the
tree. HtmlMin detects it, and from there on it switches to the conservative
whitespace handling and keeps all optional tags.
