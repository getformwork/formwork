import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import type { EditorView } from "prosemirror-view";
import { codeHighlight } from "../../../../src/ts/components/editor/markdown-code-highlight";
import { buildInputRules } from "../../../../src/ts/components/editor/markdown-input-rules";
import { schema } from "../../../../src/ts/components/editor/markdown-schema";
import { makeView, type } from "../../../helpers/prosemirror";

/**
 * Get the text of the tokens of a class highlighted in an editor
 */
const tokens = (view: EditorView, name: string) => Array.from(view.dom.querySelectorAll(`.token-${name}`), (token) => token.textContent);

/**
 * Make an editor highlighting the code blocks, waiting for the languages to be loaded
 */
async function makeHighlightedView(markdown: string) {
    const view = makeView(markdown, [codeHighlight()]);
    for (let i = 0; i < 10; i++) {
        await new Promise((resolve) => setTimeout(resolve));
    }
    return view;
}

describe("Markdown Code Highlight", () => {
    describe("codeHighlight", () => {
        // The first test with a language, as the languages stay loaded
        test("loads the languages, then highlights the code blocks", async () => {
            const view = makeView("```js\nconst foo = 'bar'\n```", [codeHighlight()]);
            assert.deepEqual(tokens(view, "keyword"), []);

            const highlighted = await makeHighlightedView("```js\nconst foo = 'bar'\n```");
            assert.deepEqual(tokens(highlighted, "keyword"), ["const"]);
            assert.deepEqual(tokens(highlighted, "string"), ["'bar'"]);
            assert.deepEqual(tokens(view, "keyword"), ["const"]);
        });

        test("highlights a code block again when it changes", async () => {
            const view = await makeHighlightedView("```js\nfoo\n```");
            view.dispatch(view.state.tr.insertText("let ", 1));
            assert.deepEqual(tokens(view, "keyword"), ["let"]);
        });

        test("highlights PHP with or without the opening tag", async () => {
            for (const code of ["<?php echo 'foo';", "echo 'foo';"]) {
                const view = await makeHighlightedView(`\`\`\`php\n${code}\n\`\`\``);
                assert.deepEqual(tokens(view, "keyword"), ["echo"], code);
            }
        });

        test("highlights the blocks of raw HTML as HTML", async () => {
            const view = await makeHighlightedView('<div class="foo">\nbar\n</div>');
            assert.deepEqual(tokens(view, "number"), ["div", "div"]);
            assert.deepEqual(tokens(view, "name"), ["class"]);
        });

        test("highlights the HTML tags in the text, in a monospaced font", async () => {
            const view = await makeHighlightedView('foo <span class="bar">baz</span>');
            assert.deepEqual(tokens(view, "number"), ["span", "span"]);
            assert.deepEqual(tokens(view, "name"), ["class"]);
            // The class is given to each highlighted token of the tags
            assert.equal(Array.from(view.dom.querySelectorAll(".editor-html"), (element) => element.textContent).join(""), '<span class="bar"></span>');
        });

        test("highlights the HTML tags as they are typed", async () => {
            await makeHighlightedView("<kbd>");
            const view = makeView("foo|", [buildInputRules(schema), codeHighlight()]);
            type(view, " <kbd>");
            assert.deepEqual(tokens(view, "number"), ["kbd"]);
        });

        test("does not highlight escaped HTML tags", async () => {
            const view = await makeHighlightedView("foo \\<kbd>bar");
            assert.equal(view.dom.querySelector(".editor-html, [class^=token-]"), null);
        });

        test("does not highlight HTML tags in inline code", async () => {
            const view = await makeHighlightedView("`<kbd>`");
            assert.equal(view.dom.querySelector(".editor-html, [class^=token-]"), null);
        });

        test("does not highlight code blocks without a known language", async () => {
            for (const markdown of ["```\nconst foo\n```", "```foo\nconst foo\n```"]) {
                const view = await makeHighlightedView(markdown);
                assert.equal(view.dom.querySelector("[class^=token-]"), null, markdown);
            }
        });

        test("does not change the content", async () => {
            const view = await makeHighlightedView("```js\nconst foo = 'bar'\n```");
            assert.equal(view.state.doc.textContent, "const foo = 'bar'");
            assert.equal(view.state.doc.firstChild?.attrs.params, "js");
        });
    });
});
