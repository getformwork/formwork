import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import type { EditorView } from "prosemirror-view";
import { type CodeLanguage, codeLanguages, findCodeBlock, findCodeLanguage, setCodeLanguage } from "../../../../src/ts/components/editor/markdown-code-blocks";
import { makeView, markdown } from "../../../helpers/prosemirror";

/**
 * Get a language of the code blocks by its name
 */
const language = (name: string) => codeLanguages.find((codeLanguage) => codeLanguage.name === name) as CodeLanguage;

/**
 * Set the language of the code block of the cursor, returning whether it was set
 */
const setLanguage = (view: EditorView, codeLanguage: CodeLanguage | null) => setCodeLanguage(codeLanguage)(view.state, view.dispatch);

describe("Markdown Code Blocks", () => {
    describe("findCodeLanguage", () => {
        test("finds a language by its name or alias, in any case", () => {
            assert.equal(findCodeLanguage("javascript"), language("javascript"));
            assert.equal(findCodeLanguage("JS"), language("javascript"));
            assert.equal(findCodeLanguage("yml"), language("yaml"));
        });

        test("reads only the first word of the info string", () => {
            assert.equal(findCodeLanguage(" php title=foo"), language("php"));
        });

        test("finds no language for an empty or unknown name", () => {
            assert.equal(findCodeLanguage(""), null);
            assert.equal(findCodeLanguage("foo"), null);
        });
    });

    describe("findCodeBlock", () => {
        test("finds the code block of the selection", () => {
            const view = makeView("foo\n\n```\nb|ar\n```");
            assert.equal(findCodeBlock(view.state)?.pos, 5);
        });

        test("finds nothing outside code blocks or across blocks", () => {
            assert.equal(findCodeBlock(makeView("fo|o").state), null);
            assert.equal(findCodeBlock(makeView("f|oo\n\n```\nb|ar\n```").state), null);
        });
    });

    describe("setCodeLanguage", () => {
        test("sets the language of the code block", () => {
            const view = makeView("```\nfo|o\n```");
            assert.equal(setLanguage(view, language("javascript")), true);
            assert.equal(markdown(view), "```javascript\nfoo\n```");
        });

        test("replaces the language keeping the rest of the info string", () => {
            const view = makeView("```js title=bar\nfo|o\n```");
            setLanguage(view, language("php"));
            assert.equal(markdown(view), "```php title=bar\nfoo\n```");
        });

        test("removes the info string with no language", () => {
            const view = makeView("```js title=bar\nfo|o\n```");
            setLanguage(view, null);
            assert.equal(markdown(view), "```\nfoo\n```");
        });

        test("keeps the content and the selection", () => {
            const view = makeView("```\nfo|o\n```");
            const { from } = view.state.selection;
            setLanguage(view, language("css"));
            assert.equal(view.state.doc.textContent, "foo");
            assert.equal(view.state.selection.from, from);
        });

        test("does nothing outside code blocks", () => {
            const view = makeView("fo|o");
            assert.equal(setLanguage(view, language("css")), false);
            assert.equal(markdown(view), "foo");
        });
    });
});
