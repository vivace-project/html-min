    // Self-checking script: prints "ok" only if trimming and comment removal kept its meaning.
    'use strict';

    const results = [];
    function check(name, actual, expected) {
        if (actual !== expected) {
            throw new Error(name + ': ' + JSON.stringify(actual) + ' !== ' + JSON.stringify(expected));
        }
        results.push(name);
    }

    /* block comment
       over several lines */
    const indent = `
        indented line
    last`;
    check('template literal', indent, '\n        indented line\n    last');

    const nested = `a${ [1, 2].map(n => `<b>${n}</b>`).join('') }z`;
    check('nested template', nested, 'a<b>1</b><b>2</b>z');

    const continued = 'one \
        two';
    check('line continuation', continued, 'one         two');

    const re = /\/\*[^*]*\*\//g;   // a regex that looks like a comment
    check('regex', '/* x */ y'.replace(re, ''), ' y');

    const quoteRe = /["'`]/g;
    check('regex with quotes', 'a"b\'c`d'.replace(quoteRe, ''), 'abcd');

    let ratio = 10 / 2 / 5;   // divisions, not a regex
    check('division', ratio, 1);

    const strings = ['// not a comment', "/* not a comment */", `// nor this`];
    check('comment-like strings', strings.join('|'), '// not a comment|/* not a comment */|// nor this');

    function asi() {
        return /*
        */ 42;
    }
    check('ASI after multi-line comment', asi(), undefined);

    let a = 1, b = 2;
    const sum = a/**/+/**/b;
    check('comments between tokens', sum, 3);

    const obj = {
        open: false, // state
        toggle() { this.open = !this.open; },
    };
    obj.toggle();
    check('object', obj.open, true);

    if (results.length === 10) {
        console.log('ok');
    }
