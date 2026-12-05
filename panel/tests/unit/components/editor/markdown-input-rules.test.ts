import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import { history } from "prosemirror-history";
import type { Attrs } from "prosemirror-model";
import type { EditorView } from "prosemirror-view";
import { BlockGap, blockGap } from "../../../../src/ts/components/editor/markdown-block-gap";
import { buildInputRules } from "../../../../src/ts/components/editor/markdown-input-rules";
import { schema } from "../../../../src/ts/components/editor/markdown-schema";
import { makeView, markdown, press, type } from "../../../helpers/prosemirror";

describe("Markdown Input Rules", () => {
    describe("blocks", () => {
        test("converts > to a quote", () => {
            const view = makeView("|");
            type(view, "> foo");
            assert.equal(markdown(view), "> foo");
        });

        test("converts -, + and * to a bullet list", () => {
            for (const bullet of ["-", "+", "*"]) {
                const view = makeView("|");
                type(view, `${bullet} foo`);
                assert.equal(view.state.doc.firstChild?.type.name, "bullet_list", bullet);
            }
        });

        test("converts a number to a numbered list starting from it", () => {
            const view = makeView("|");
            type(view, "3. foo");
            assert.equal(view.state.doc.firstChild?.type.name, "ordered_list");
            assert.equal(view.state.doc.firstChild?.attrs.order, 3);
        });

        test("continues the numbered list before with the next number", () => {
            const view = makeView("1. foo\n\n|");
            type(view, "2. bar");
            assert.equal(view.state.doc.childCount, 1);
            assert.equal(markdown(view), "1. foo\n2. bar");
        });

        test("starts a new numbered list with another number", () => {
            const view = makeView("1. foo\n\n|");
            type(view, "5. bar");
            assert.equal(view.state.doc.childCount, 2);
            assert.equal(view.state.doc.lastChild?.attrs.order, 5);
        });

        test("converts a number followed by a parenthesis to a numbered list", () => {
            const view = makeView("|");
            type(view, "2) foo");
            assert.equal(view.state.doc.firstChild?.type.name, "ordered_list");
            assert.equal(view.state.doc.firstChild?.attrs.order, 2);
        });

        test("converts the shortcuts of all the lists after spaces", () => {
            for (const shortcut of [" 1. ", "  - ", " > "]) {
                const view = makeView("|");
                type(view, `${shortcut}foo`);
                assert.notEqual(view.state.doc.firstChild?.type.name, "paragraph", shortcut);
            }
        });

        test("converts three backticks to a code block with a space", () => {
            const view = makeView("|");
            type(view, "```");
            assert.equal(view.state.doc.firstChild?.type.name, "paragraph");
            type(view, " foo");
            assert.equal(markdown(view), "```\nfoo\n```");
        });

        test("converts three backticks and a language to a code block with a space", () => {
            const view = makeView("|");
            type(view, "```js foo");
            assert.equal(markdown(view), "```js\nfoo\n```");
        });

        test("converts three backticks and a language to a code block with Enter", () => {
            const view = makeView("|");
            type(view, "```js");
            assert.equal(press(view, "Enter"), true);
            type(view, "foo");
            assert.equal(markdown(view), "```js\nfoo\n```");
        });

        test("does not convert three backticks with Enter before other text", () => {
            const view = makeView("\\`\\`\\`|js");
            press(view, "Enter");
            assert.equal(view.state.doc.firstChild?.type.name, "paragraph");
        });

        test("converts ---, *** and ___ to a horizontal rule", () => {
            for (const rule of ["---", "***", "___"]) {
                const view = makeView("|");
                type(view, `${rule}foo`);
                assert.equal(view.state.doc.child(0).type.name, "horizontal_rule", rule);
                assert.equal(view.state.doc.child(1).textContent, "foo", rule);
            }
        });

        test("converts a horizontal rule in place of the paragraph, with the cursor after it", () => {
            const view = makeView("foo\n\n|\n\nbar", [history(), buildInputRules(schema), blockGap()]);
            type(view, "---");
            assert.equal(view.state.doc.childCount, 3);
            assert.ok(view.state.selection instanceof BlockGap);
            assert.equal(view.state.selection.side, "after");
            type(view, "baz");
            assert.equal(markdown(view), "foo\n\n---\n\nbaz\n\nbar");
        });

        test("converts a horizontal rule ending the document without adding a paragraph", () => {
            const view = makeView("foo\n\n|");
            type(view, "---");
            assert.equal(view.state.doc.childCount, 2);
            assert.equal(markdown(view), "foo\n\n---");
        });

        test("does not convert a horizontal rule before other text", () => {
            const view = makeView("|foo");
            type(view, "---");
            assert.equal(view.state.doc.firstChild?.type.name, "paragraph");
        });

        test("does not convert a horizontal rule where it cannot be", () => {
            const view = makeView("| foo |\n| --- |\n| ^ |", undefined, "^");
            type(view, "---");
            assert.equal(markdown(view), "| foo  |\n| ---- |\n| \\--- |");
        });

        test("converts # to headings up to the sixth level", () => {
            for (let level = 1; level <= 6; level++) {
                const view = makeView("|");
                type(view, `${"#".repeat(level)} foo`);
                assert.equal(markdown(view), `${"#".repeat(level)} foo`);
            }
        });

        test("does not convert more than six #", () => {
            const view = makeView("|");
            type(view, "####### foo");
            assert.equal(view.state.doc.firstChild?.type.name, "paragraph");
        });

        test("converts the shortcuts only at the beginning of the paragraph", () => {
            const view = makeView("|");
            type(view, "foo - bar # baz > qux");
            assert.equal(view.state.doc.firstChild?.type.name, "paragraph");
            assert.equal(view.state.doc.textContent, "foo - bar # baz > qux");
        });

        test("undoes the conversion leaving the text as typed", () => {
            const view = makeView("|");
            type(view, "# ");
            assert.equal(press(view, "z", { ctrlKey: true }), true);
            assert.equal(view.state.doc.firstChild?.type.name, "paragraph");
            assert.equal(view.state.doc.textContent, "# ");
        });

        test("undoes the conversion with Backspace", () => {
            const view = makeView("|");
            type(view, "# ");
            assert.equal(press(view, "Backspace"), true);
            assert.equal(view.state.doc.firstChild?.type.name, "paragraph");
            assert.equal(view.state.doc.textContent, "# ");
        });
    });

    describe("marks", () => {
        test("converts the delimiters after inline code and raw HTML", () => {
            const view = makeView("|");
            type(view, "`foo`**bar** <kbd>**baz**");
            assert.equal(markdown(view), "`foo`**bar** <kbd>**baz**");
            let bold = 0;
            view.state.doc.descendants((node) => {
                bold += node.marks.some((mark) => mark.type.name === "strong") ? 1 : 0;
            });
            assert.equal(bold, 2);
        });

        test("converts ** and __ to bold", () => {
            for (const delimiter of ["**", "__"]) {
                const view = makeView("|");
                type(view, `foo ${delimiter}bar baz${delimiter} qux`);
                assert.equal(markdown(view), "foo **bar baz** qux", delimiter);
            }
        });

        test("converts * and _ to italic", () => {
            for (const delimiter of ["*", "_"]) {
                const view = makeView("|");
                type(view, `foo ${delimiter}bar${delimiter} baz`);
                assert.equal(markdown(view), "foo *bar* baz", delimiter);
            }
        });

        test("converts backticks to inline code", () => {
            const view = makeView("|");
            type(view, "foo `bar` baz");
            assert.equal(markdown(view), "foo `bar` baz");
        });

        test("keeps the other marks of the text", () => {
            const view = makeView("|");
            type(view, "**foo *bar* baz**");
            assert.equal(markdown(view), "**foo *bar* baz**");
        });

        test("does not mark text next to spaces", () => {
            const view = makeView("|");
            type(view, "2 * 3 * 4");
            assert.equal(view.state.doc.textContent, "2 * 3 * 4");
        });

        test("does not convert underscores inside words", () => {
            const view = makeView("|");
            type(view, "snake_case_name");
            assert.equal(view.state.doc.textContent, "snake_case_name");
        });

        test("does not mark inline code", () => {
            const view = makeView("`fo|o`");
            type(view, " **bar**");
            assert.equal(markdown(view), "`fo **bar**o`");
        });

        test("undoes the mark leaving the text as typed", () => {
            const view = makeView("|");
            type(view, "_foo_");
            assert.equal(press(view, "z", { ctrlKey: true }), true);
            assert.equal(view.state.doc.textContent, "_foo_");
            assert.equal(markdown(view), "\\_foo\\_");
        });

        test("undoes the text typed before the mark after it", () => {
            const view = makeView("|");
            type(view, "_foo_");
            press(view, "z", { ctrlKey: true });
            press(view, "z", { ctrlKey: true });
            assert.equal(view.state.doc.textContent, "");
        });
    });

    describe("typography", () => {
        test("converts quotes to typographic ones", () => {
            const view = makeView("|");
            type(view, `"foo" 'bar'`);
            assert.equal(view.state.doc.textContent, "“foo” ‘bar’");
        });

        test("converts three dots to an ellipsis and two hyphens to a dash", () => {
            const view = makeView("|");
            type(view, "foo... bar -- baz");
            assert.equal(view.state.doc.textContent, "foo… bar — baz");
        });

        test("does not convert quotes inside HTML tags", () => {
            const view = makeView("|");
            type(view, `<span class="foo" title='bar'>baz "qux"`);
            assert.equal(markdown(view), `<span class="foo" title='bar'>baz “qux”`);
        });

        test("does not convert two hyphens at the beginning of a paragraph", () => {
            const view = makeView("|");
            type(view, "-- foo");
            assert.equal(view.state.doc.textContent, "-- foo");
        });

        test("does not convert the text of code blocks", () => {
            const view = makeView("```\n|\n```");
            type(view, `"foo" -- ...`);
            assert.equal(view.state.doc.textContent, `"foo" -- ...`);
        });

        test("does not convert inline code", () => {
            const view = makeView("`fo|o`");
            type(view, `"bar" --`);
            assert.equal(view.state.doc.textContent, `fo"bar" --o`);
        });
    });

    describe("links", () => {
        /**
         * Get the link of the first text with one in an editor
         */
        function firstLink(view: EditorView) {
            const links: Attrs[] = [];
            view.state.doc.descendants((node) => {
                const link = node.marks.find((mark) => mark.type.name === "link");
                if (link) {
                    links.push(link.attrs);
                }
            });
            return links[0] ?? null;
        }

        test("converts the Markdown of a link", () => {
            const view = makeView("|");
            type(view, "foo [bar](https://example.test) baz");
            assert.equal(firstLink(view)?.href, "https://example.test");
            assert.equal(markdown(view), "foo [bar](https://example.test) baz");
        });

        test("converts the Markdown of a link with a title, keeping its quotes", () => {
            const view = makeView("|");
            type(view, `[foo](https://example.test "Hello world")`);
            assert.equal(firstLink(view)?.title, "Hello world");
            assert.equal(markdown(view), `[foo](https://example.test "Hello world")`);
        });

        test("converts the Markdown of an image", () => {
            const view = makeView("|");
            type(view, "foo ![bar](image.jpg)");
            const image = view.state.doc.child(0).lastChild;
            assert.equal(image?.type.name, "image");
            assert.equal(image?.attrs.src, "image.jpg");
            assert.equal(image?.attrs.alt, "bar");
        });

        test("does not convert text that is not read as a link", () => {
            const view = makeView("|");
            type(view, "[foo] (bar) [baz](qux quux)");
            assert.equal(firstLink(view), null);
        });
    });
});
