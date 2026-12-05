import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import { NodeSelection } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";
import { getMarkdownOffset, getSelectionAtOffset } from "../../../../src/ts/components/editor/markdown-cursor";
import { makeView, markdown } from "../../../helpers/prosemirror";

/**
 * Get the text of the textblock of the cursor before it
 */
const textBefore = (view: EditorView, pos: number) => {
    const $pos = view.state.doc.resolve(pos);
    return $pos.parent.textBetween(0, $pos.parentOffset);
};

/**
 * Get the text of the Markdown before the offset of the cursor of an editor
 */
const markdownBefore = (view: EditorView, text: string) => text.slice(0, getMarkdownOffset(view.state, text));

describe("Markdown Cursor", () => {
    describe("getMarkdownOffset", () => {
        test("finds the cursor in the Markdown, after the syntax before it", () => {
            const view = makeView("# Title\n\nfoo **ba|r** baz");
            assert.equal(markdownBefore(view, markdown(view)), "# Title\n\nfoo **ba");
        });

        test("finds the cursor in lists, quotes and code blocks", () => {
            for (const [content, before] of [
                ["* foo\n* ba|r", "* foo\n* ba"],
                ["> fo|o", "> fo"],
                ["```js\nconst fo|o\n```", "```js\nconst fo"],
            ]) {
                const view = makeView(content);
                assert.equal(markdownBefore(view, markdown(view)), before, content);
            }
        });

        test("finds the cursor in the cells of the tables", () => {
            const view = makeView("| foo | bar |\n| --- | --- |\n| baz | qu^x |", undefined, "^");
            assert.equal(markdownBefore(view, markdown(view)), "| foo | bar |\n| --- | --- |\n| baz | qu");
        });

        test("finds the cursor in Markdown written differently, after the same text", () => {
            const view = makeView("- foo\n- ba|r");
            assert.equal(markdownBefore(view, "- foo\n- bar"), "- foo\n- ba");
        });

        test("finds a text position for a selected node", () => {
            const view = makeView("foo |![bar](bar.png)");
            const { state } = view;
            view.dispatch(state.tr.setSelection(NodeSelection.create(state.doc, state.selection.head)));
            assert.equal(markdownBefore(view, markdown(view)), "foo ![bar](bar.png)");
        });
    });

    describe("getSelectionAtOffset", () => {
        test("places the cursor at the offset of the Markdown", () => {
            const view = makeView("foo **bar** baz");
            const selection = getSelectionAtOffset(view.state.doc, "foo **bar** baz", "foo **ba".length);
            assert.equal(textBefore(view, selection.head), "foo ba");
        });

        test("places the cursor at the end of the line when the offset is in the syntax", () => {
            const view = makeView("foo **bar** baz");
            const selection = getSelectionAtOffset(view.state.doc, "foo **bar** baz", "foo *".length);
            assert.equal(textBefore(view, selection.head), "foo bar baz");
        });

        test("places the cursor at the end of the line before an empty line", () => {
            const text = "foo\n\nbar";
            const view = makeView(text);
            const selection = getSelectionAtOffset(view.state.doc, text, "foo\n".length);
            assert.equal(textBefore(view, selection.head), "foo");
        });

        test("keeps the cursor where it was, going to the Markdown and back", () => {
            for (const content of ["# Title\n\nfoo **ba|r** baz", "* foo\n  * ba|r", "> quote\n\n```js\nconst fo|o\n```", "1. foo\n2. `ba|r`"]) {
                const view = makeView(content);
                const text = markdown(view);
                const { head } = view.state.selection;
                const selection = getSelectionAtOffset(view.state.doc, text, getMarkdownOffset(view.state, text));
                assert.equal(selection.head, head, content);
            }
        });
    });
});
