import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import { baseKeymap } from "prosemirror-commands";
import { history } from "prosemirror-history";
import { keymap } from "prosemirror-keymap";
import type { EditorView } from "prosemirror-view";
import { inlineCodeCursor } from "../../../../src/ts/components/editor/markdown-inline-code";
import { buildInputRules } from "../../../../src/ts/components/editor/markdown-input-rules";
import { buildKeymap } from "../../../../src/ts/components/editor/markdown-keymap";
import { schema } from "../../../../src/ts/components/editor/markdown-schema";
import { makeView, markdown, press, type } from "../../../helpers/prosemirror";

/**
 * Make an editor moving the cursor in and out of inline code
 */
const makeCodeView = (content: string) => makeView(content, [history(), buildInputRules(schema), inlineCodeCursor(), keymap(buildKeymap(schema)), keymap(baseKeymap)]);

/**
 * Get the cursor drawn by the plugin, if any
 */
const getCursor = (view: EditorView) => view.dom.querySelector(".editor-cursor");

describe("Markdown inline code", () => {
    describe("typing", () => {
        test("leaves the code made by the input rule", () => {
            const view = makeCodeView("foo |");
            type(view, "`bar`baz");
            assert.equal(markdown(view), "foo `bar`baz");
        });

        test("stays in the code typing at its end", () => {
            const view = makeCodeView("`foo`|");
            press(view, "ArrowLeft");
            type(view, "bar");
            assert.equal(markdown(view), "`foobar`");
            const { head } = view.state.selection;
            view.dispatch(view.state.tr.delete(head - 1, head));
            type(view, "z");
            assert.equal(markdown(view), "`foobaz`");
        });

        test("stays out of the code typing after it", () => {
            const view = makeCodeView("`foo`|");
            type(view, "bar");
            assert.equal(markdown(view), "`foo`bar");
        });

        test("continues the code typed in it", () => {
            const view = makeCodeView("`fo|o`");
            type(view, "bar");
            assert.equal(markdown(view), "`fobaro`");
        });
    });

    describe("arrows", () => {
        test("enters the code at its end with the left arrow, without moving", () => {
            const view = makeCodeView("`foo`|");
            const { head } = view.state.selection;
            assert.equal(press(view, "ArrowLeft"), true);
            assert.equal(view.state.selection.head, head);
            type(view, "bar");
            assert.equal(markdown(view), "`foobar`");
        });

        test("leaves the code at its end with the right arrow, without moving", () => {
            const view = makeCodeView("`foo`|");
            press(view, "ArrowLeft");
            const { head } = view.state.selection;
            assert.equal(press(view, "ArrowRight"), true);
            assert.equal(view.state.selection.head, head);
            type(view, "bar");
            assert.equal(markdown(view), "`foo`bar");
        });

        test("stays in the code reaching its end from it", () => {
            const view = makeCodeView("`fo|o`bar");
            assert.equal(press(view, "ArrowRight"), true);
            type(view, "x");
            assert.equal(markdown(view), "`foox`bar");
            press(view, "ArrowRight");
            type(view, "y");
            assert.equal(markdown(view), "`foox`ybar");
        });

        test("stays out of the code reaching its start from before it", () => {
            const view = makeCodeView("fo|o`bar`");
            assert.equal(press(view, "ArrowRight"), true);
            type(view, "x");
            assert.equal(markdown(view), "foox`bar`");
            press(view, "ArrowRight");
            type(view, "y");
            assert.equal(markdown(view), "foox`ybar`");
        });

        test("stays in the code reaching its start from it", () => {
            const view = makeCodeView("`b|ar`");
            assert.equal(press(view, "ArrowLeft"), true);
            type(view, "x");
            assert.equal(markdown(view), "`xbar`");
            press(view, "ArrowLeft");
            press(view, "ArrowLeft");
            type(view, "y");
            assert.equal(markdown(view), "y`xbar`");
        });

        test("leaves the arrows away from the boundaries to the browser", () => {
            const view = makeCodeView("f|oo `bar`");
            assert.equal(press(view, "ArrowRight"), false);
        });

        test("leaves the arrows with modifiers to the browser", () => {
            const view = makeCodeView("`foo`|");
            assert.equal(press(view, "ArrowLeft", { shiftKey: true }), false);
            assert.equal(press(view, "ArrowLeft", { altKey: true }), false);
        });

        test("moves over the characters out of the Basic Multilingual Plane", () => {
            const view = makeCodeView("|😀`foo`");
            assert.equal(press(view, "ArrowRight"), true);
            type(view, "x");
            assert.equal(markdown(view), "😀x`foo`");
        });
    });

    describe("cursor", () => {
        test("draws the cursor out of the code at its end", () => {
            const view = makeCodeView("`foo`|");
            assert.equal(view.dom.classList.contains("editor-own-cursor"), true);
            assert.equal(getCursor(view)?.closest("code"), null);
        });

        test("draws the cursor in the code at its end once entered", () => {
            const view = makeCodeView("`foo`|");
            press(view, "ArrowLeft");
            assert.notEqual(getCursor(view)?.closest("code"), null);
        });

        test("draws the cursor in the code at its start", () => {
            const view = makeCodeView("`b|ar`");
            press(view, "ArrowLeft");
            assert.notEqual(getCursor(view)?.closest("code"), null);
            press(view, "ArrowLeft");
            assert.equal(getCursor(view)?.closest("code"), null);
        });

        test("draws no cursor away from the boundaries", () => {
            const view = makeCodeView("f|oo `bar`");
            assert.equal(view.dom.classList.contains("editor-own-cursor"), false);
            assert.equal(getCursor(view), null);
        });
    });
});
