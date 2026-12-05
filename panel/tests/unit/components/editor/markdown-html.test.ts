import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import { baseKeymap } from "prosemirror-commands";
import { history } from "prosemirror-history";
import { keymap } from "prosemirror-keymap";
import type { EditorView } from "prosemirror-view";
import { htmlBlocks } from "../../../../src/ts/components/editor/markdown-html";
import { buildInputRules } from "../../../../src/ts/components/editor/markdown-input-rules";
import { buildKeymap } from "../../../../src/ts/components/editor/markdown-keymap";
import { schema } from "../../../../src/ts/components/editor/markdown-schema";
import { makeView, markdown, press, type } from "../../../helpers/prosemirror";

/**
 * Make an editor keeping the blocks of raw HTML as the Markdown is read
 */
const makeHtmlView = (content: string, cursor = "|") => makeView(content, [history(), buildInputRules(schema), keymap(buildKeymap(schema)), keymap(baseKeymap), htmlBlocks()], cursor);

/**
 * Get the types of the blocks of an editor
 */
const blocks = (view: EditorView) => view.state.doc.content.content.map((node) => node.type.name);

/**
 * Return whether the text of an editor has a mark of a type
 */
function hasMark(view: EditorView, name: string) {
    let found = false;
    view.state.doc.descendants((node) => {
        found ||= node.marks.some((mark) => mark.type.name === name);
    });
    return found;
}

describe("Markdown HTML", () => {
    describe("htmlBlocks", () => {
        test("makes a paragraph read as raw HTML a block, without Markdown in it", () => {
            const view = makeHtmlView("|");
            type(view, "<div>foo**bar**</div>");
            assert.deepEqual(blocks(view), ["html_block"]);
            assert.equal(hasMark(view, "strong"), false);
            assert.equal(markdown(view), "<div>foo**bar**</div>");
        });

        test("keeps the Markdown of the paragraph in the block, with the cursor in its place", () => {
            const view = makeHtmlView("|foo **bar**");
            type(view, "<div>");
            assert.deepEqual(blocks(view), ["html_block"]);
            assert.equal(view.state.doc.textContent, "<div>foo **bar**");
            type(view, "baz");
            assert.equal(markdown(view), "<div>bazfoo **bar**");
        });

        test("leaves the inline HTML in the paragraphs not read as raw HTML", () => {
            const view = makeHtmlView("|");
            type(view, "foo <div>**bar**</div>");
            assert.deepEqual(blocks(view), ["paragraph"]);
            assert.equal(hasMark(view, "strong"), true);
            assert.equal(markdown(view), "foo <div>**bar**</div>");
        });

        test("leaves the inline HTML in the cells of the tables", () => {
            const view = makeHtmlView("| foo |\n| --- |\n| bar |", "^");
            let pos = -1;
            view.state.doc.descendants((node, nodePos) => {
                pos = node.isText && node.text === "bar" ? nodePos : pos;
            });
            view.dispatch(view.state.tr.insert(pos, schema.text("<div>", [schema.marks.html.create()])));
            assert.equal(view.state.doc.textContent.includes("<div>bar"), true);
            assert.equal(markdown(view).includes("| <div>bar |"), true);
            let html = false;
            view.state.doc.descendants((node) => {
                html ||= node.type.name === "html_block";
            });
            assert.equal(html, false);
        });

        test("makes a block no longer read as raw HTML a paragraph", () => {
            const view = makeHtmlView("<div>foo</div>");
            view.dispatch(view.state.tr.delete(1, 2));
            assert.deepEqual(blocks(view), ["paragraph"]);
            assert.equal(markdown(view), "div>foo</div>");
        });

        test("makes a single tag a paragraph again when text follows it", () => {
            const view = makeHtmlView("|");
            type(view, "<span>");
            assert.deepEqual(blocks(view), ["html_block"]);
            type(view, "foo</span>");
            assert.deepEqual(blocks(view), ["paragraph"]);
            assert.equal(markdown(view), "<span>foo</span>");
        });

        test("splits a block of raw HTML at a blank line ending it", () => {
            const view = makeHtmlView("<div>");
            view.dispatch(view.state.tr.insertText("\n\nfoo", view.state.doc.child(0).nodeSize - 1));
            assert.deepEqual(blocks(view), ["html_block", "paragraph"]);
            assert.equal(markdown(view), "<div>\n\nfoo");
        });
    });

    describe("undo", () => {
        test("leaves a tag as escaped text, then removes it", () => {
            const view = makeHtmlView("foo|");
            type(view, " <span>");
            assert.equal(hasMark(view, "html"), true);
            press(view, "z", { ctrlKey: true });
            assert.equal(hasMark(view, "html"), false);
            assert.equal(markdown(view), "foo \\<span>");
            press(view, "z", { ctrlKey: true });
            assert.equal(markdown(view), "foo");
        });

        test("leaves a paragraph made a block of raw HTML as escaped text, then removes it", () => {
            const view = makeHtmlView("|");
            type(view, "<div>");
            assert.deepEqual(blocks(view), ["html_block"]);
            press(view, "z", { ctrlKey: true });
            assert.deepEqual(blocks(view), ["paragraph"]);
            assert.equal(markdown(view), "\\<div>");
            type(view, " foo");
            assert.deepEqual(blocks(view), ["paragraph"]);
            assert.equal(markdown(view), "\\<div> foo");
        });
    });

    describe("exitHtmlBlock", () => {
        test("leaves a block of raw HTML ending at a blank line with Enter on an empty line", () => {
            const view = makeHtmlView("|");
            type(view, "<div>");
            press(view, "Enter");
            press(view, "Enter");
            type(view, "**foo**");
            press(view, "Enter");
            type(view, "</div>");
            assert.deepEqual(blocks(view), ["html_block", "paragraph", "html_block"]);
            assert.equal(hasMark(view, "strong"), true);
            assert.equal(markdown(view), "<div>\n\n**foo**\n\n</div>");
        });

        test("keeps the blank lines in the blocks of raw HTML not ending at them", () => {
            const view = makeHtmlView("|");
            type(view, "<pre>");
            press(view, "Enter");
            press(view, "Enter");
            type(view, "foo");
            assert.deepEqual(blocks(view), ["html_block"]);
            assert.equal(view.state.doc.textContent, "<pre>\n\nfoo");
        });
    });
});
