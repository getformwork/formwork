import "../../../environment/dom";
import assert from "node:assert/strict";
import { beforeEach, describe, mock, test } from "node:test";
import { NodeSelection, TextSelection } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";
import { app } from "../../../../src/ts/services/app";
import { setTranslation } from "../../../helpers/panel";
import { makeTableEditor, markdown } from "../../../helpers/prosemirror";

/**
 * Modal to pick an image, which opens when an image is replaced
 */
const imagesModal = { element: { id: "imagesModal" }, open: mock.fn(), onBeforeOpen: mock.fn(), onCommand: mock.fn() };

beforeEach(() => {
    app.config.siteUri = "/site/";
    setTranslation();
    imagesModal.open.mock.resetCalls();
    // The menu binds the link modal of the panel
    Object.assign(app, { modals: { linkModal: { element: document.createElement("div") }, imagesModal } });
});

const handle = () => document.querySelector(".image-handle") as HTMLElement;

/**
 * Get an item of the menu of the handle by its text
 */
const item = (text: string) => Array.from(handle().querySelectorAll<HTMLButtonElement>(".dropdown-item")).find((element) => element.textContent?.trim() === text) as HTMLButtonElement;

/**
 * Make an editor laying out the editor and its images, as happy-dom does not lay out the document
 */
function makeEditor(content: string) {
    const { view } = makeTableEditor(content);
    Object.defineProperty(view.dom, "getBoundingClientRect", { value: () => new DOMRect(0, 0, 400, 300) });
    for (const image of view.dom.querySelectorAll(".editor-image")) {
        Object.defineProperty(image, "getBoundingClientRect", { value: () => new DOMRect(20, 40, 100, 60) });
    }
    return view;
}

/**
 * Select the first image of an editor
 */
function selectImage(view: EditorView) {
    let position = -1;
    view.state.doc.descendants((node, pos) => {
        if (node.type.name === "image" && position < 0) {
            position = pos;
        }
    });
    view.dispatch(view.state.tr.setSelection(NodeSelection.create(view.state.doc, position)));
}

describe("Markdown Image Handle", () => {
    test("shows the handle at the top of the left side of the selected image", () => {
        const view = makeEditor("foo ![bar](baz.png)^");
        selectImage(view);
        assert.equal(handle().hidden, false);
        assert.equal(handle().style.left, "20px");
        assert.equal(handle().style.top, "59px");
    });

    test("hides the handle when no image is selected", () => {
        const view = makeEditor("foo ![bar](baz.png)^");
        assert.equal(handle().hidden, true);
        selectImage(view);
        view.dispatch(view.state.tr.setSelection(TextSelection.create(view.state.doc, 1)));
        assert.equal(handle().hidden, true);
    });

    test("lists replacing and deleting the image, apart", () => {
        makeEditor("![bar](baz.png)^");
        const children = Array.from(handle().querySelector(".dropdown-menu")?.children ?? [], (child) => child.textContent?.trim() || child.className);
        assert.deepEqual(children, ["Replace image", "dropdown-separator", "Delete image"]);
    });

    test("deletes the image", () => {
        const view = makeEditor("foo ![bar](baz.png)^");
        selectImage(view);
        item("Delete image").click();
        assert.ok(view.dom.querySelector("img") === null);
        assert.equal(markdown(view).trim(), "foo");
    });

    test("opens the modal of the images to replace the image", () => {
        const view = makeEditor("foo ![bar](baz.png)^");
        selectImage(view);
        item("Replace image").click();
        assert.equal(imagesModal.open.mock.callCount(), 1);
    });
});
