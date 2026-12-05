import "../../../environment/dom";
import assert from "node:assert/strict";
import { beforeEach, describe, mock, test } from "node:test";
import { NodeSelection, TextSelection } from "prosemirror-state";
import { MarkdownView } from "../../../../src/ts/components/editor/markdown-view";
import { app } from "../../../../src/ts/services/app";
import { setTranslation } from "../../../helpers/panel";
import { deferSelectionChange, markdown, placeCursor, press, type } from "../../../helpers/prosemirror";

beforeEach(() => {
    app.config.siteUri = "/site/";
    setTranslation();
});

/**
 * Make a Markdown editor in the document, placing the cursor at `|`
 */
function makeEditor(content: string) {
    deferSelectionChange();
    const target = document.createElement("div");
    document.body.append(target);
    const editor = new MarkdownView("editor", target, content, mock.fn());
    placeCursor(editor.view);
    return editor.view;
}

/**
 * Get the classes of the wrappers of the images of an editor
 */
const images = (view: MarkdownView["view"]) => Array.from(view.dom.querySelectorAll(".editor-image"), (image) => image.className);

describe("Markdown image cursor", () => {
    test("moves over the image with the arrows without selecting it", () => {
        const view = makeEditor("foo |![bar](bar.png) baz");
        assert.equal(press(view, "ArrowRight"), true);
        assert.ok(view.state.selection instanceof TextSelection);
        type(view, "1");
        assert.equal(press(view, "ArrowLeft"), false);
        view.dispatch(view.state.tr.setSelection(TextSelection.create(view.state.doc, view.state.selection.head - 1)));
        assert.equal(press(view, "ArrowLeft"), true);
        type(view, "2");
        assert.equal(markdown(view), "foo 2![bar](bar.png)1 baz");
    });

    test("leaves the arrows away from the images and with modifiers to the browser", () => {
        const view = makeEditor("f|oo ![bar](bar.png)");
        assert.equal(press(view, "ArrowRight"), false);
        const image = makeEditor("foo |![bar](bar.png)");
        assert.equal(press(image, "ArrowRight", { shiftKey: true }), false);
    });

    test("draws the cursor next to the image, hiding the one of the browser", () => {
        const view = makeEditor("foo |![bar](bar.png)");
        assert.deepEqual(images(view), ["editor-image editor-gap-before"]);
        assert.equal(view.dom.classList.contains("editor-own-cursor"), true);
        press(view, "ArrowRight");
        assert.deepEqual(images(view), ["editor-image editor-gap-after"]);
    });

    test("draws the cursor before the second of two images next to each other", () => {
        const view = makeEditor("![foo](foo.png)|![bar](bar.png)");
        assert.deepEqual(images(view), ["editor-image", "editor-image editor-gap-before"]);
    });

    test("draws no cursor away from the images or with the image selected", () => {
        const view = makeEditor("f|oo ![bar](bar.png)");
        assert.deepEqual(images(view), ["editor-image"]);
        assert.equal(view.dom.classList.contains("editor-own-cursor"), false);
        view.dispatch(view.state.tr.setSelection(NodeSelection.create(view.state.doc, 5)));
        assert.deepEqual(images(view), ["editor-image ProseMirror-selectednode"]);
    });

    describe("next to inline code", () => {
        /**
         * Get the cursors drawn in an editor, by the inline code and by the images
         */
        const cursors = (view: MarkdownView["view"]) => ({
            code: Array.from(view.dom.querySelectorAll(".editor-cursor"), (cursor) => cursor.closest("code") !== null),
            images: images(view).filter((image) => image.includes("editor-gap")).length,
        });

        test("draws a single cursor out of the code, by the image", () => {
            for (const content of ["`foo`|![bar](bar.png)", "![bar](bar.png)|`foo`"]) {
                const view = makeEditor(content);
                assert.deepEqual(cursors(view), { code: [], images: 1 }, content);
            }
        });

        test("draws a single cursor in the code, by the code", () => {
            const view = makeEditor("`foo`|![bar](bar.png)");
            press(view, "ArrowLeft");
            assert.deepEqual(cursors(view), { code: [true], images: 0 });
            type(view, "1");
            assert.equal(markdown(view), "`foo1`![bar](bar.png)");
        });

        test("moves out of the code, then over the image", () => {
            const view = makeEditor("`fo|o`![bar](bar.png)");
            press(view, "ArrowRight");
            press(view, "ArrowRight");
            assert.deepEqual(cursors(view), { code: [], images: 1 });
            press(view, "ArrowRight");
            type(view, "1");
            assert.equal(markdown(view), "`foo`![bar](bar.png)1");
        });
    });
});
