import "../../../environment/dom";
import assert from "node:assert/strict";
import { beforeEach, describe, mock, test } from "node:test";
import { CodeView } from "../../../../src/ts/components/editor/code-view";
import { Toolbar } from "../../../../src/ts/components/editor/toolbar";
import { setTranslation } from "../../../helpers/panel";
import { toolbarButton as button } from "../../../helpers/prosemirror";

beforeEach(() => {
    setTranslation();
});

/**
 * Make a code editor with its toolbar, as the editor input does
 */
function makeEditor(content = "foo", options = {}) {
    document.body.innerHTML = '<div class="editor-toolbar"><button type="button" data-command="toggle-markdown"></button></div><div class="editor-wrap"></div>';
    const toolbar = new Toolbar(document.querySelector(".editor-toolbar") as HTMLElement);
    const handler = mock.fn();
    const editor = new CodeView(document.querySelector(".editor-wrap") as HTMLElement, content, handler, { toolbar, ...options });
    return { editor, handler };
}

/**
 * Insert a text at the end of the content of an editor
 */
const append = (editor: CodeView, text: string) => editor.view.dispatch({ changes: { from: editor.view.state.doc.length, insert: text } });

describe("CodeView", () => {
    describe("content", () => {
        test("shows the content", () => {
            const { editor } = makeEditor("# foo\n\nbar");
            assert.equal(editor.content, "# foo\n\nbar");
            assert.equal(document.querySelectorAll(".cm-line").length, 3);
        });

        test("calls the handler with the content when it changes", () => {
            const { editor, handler } = makeEditor("foo");
            append(editor, "bar");
            assert.deepEqual(
                handler.mock.calls.map((call) => call.arguments[0]),
                ["foobar"],
            );
        });

        test("sets the content", () => {
            const { editor } = makeEditor("foo");
            editor.content = "bar\nbaz";
            assert.equal(editor.content, "bar\nbaz");
        });

        test("calls the handler only when the content changes", () => {
            const { editor, handler } = makeEditor("foo");
            editor.view.contentDOM.dispatchEvent(new Event("input", { bubbles: true }));
            assert.equal(handler.mock.callCount(), 0);
        });

        test("shows the placeholder of an empty editor", () => {
            makeEditor("", { placeholder: "Write here" });
            assert.equal(document.querySelector(".cm-placeholder")?.textContent, "Write here");
        });

        test("marks the editor while focused", () => {
            const { editor } = makeEditor();
            const wrap = document.querySelector(".editor-wrap") as HTMLElement;
            editor.view.contentDOM.dispatchEvent(new FocusEvent("focus"));
            assert.equal(wrap.classList.contains("focused"), true);
            editor.view.contentDOM.dispatchEvent(new FocusEvent("blur"));
            assert.equal(wrap.classList.contains("focused"), false);
        });
    });

    describe("editable", () => {
        test("makes the editor read-only and editable", () => {
            const { editor } = makeEditor();
            assert.equal(editor.editable, true);
            editor.editable = false;
            assert.equal(editor.editable, false);
            assert.equal(editor.view.contentDOM.getAttribute("contenteditable"), "false");
            editor.editable = true;
            assert.equal(editor.view.contentDOM.getAttribute("contenteditable"), "true");
        });

        test("makes a read-only editor", () => {
            const { editor } = makeEditor("foo", { editable: false });
            assert.equal(editor.editable, false);
        });
    });

    describe("toolbar", () => {
        test("adds undo and redo before the other buttons of the toolbar", () => {
            makeEditor();
            const buttons = Array.from(document.querySelectorAll<HTMLElement>(".editor-toolbar button"), (element) => element.ariaLabel ?? element.dataset.command);
            assert.deepEqual(buttons, ["Undo", "Redo", "toggle-markdown"]);
        });

        test("removes its buttons from the toolbar when destroyed", () => {
            const { editor } = makeEditor();
            editor.destroy();
            const buttons = Array.from(document.querySelectorAll<HTMLElement>(".editor-toolbar button"), (element) => element.dataset.command);
            assert.deepEqual(buttons, ["toggle-markdown"]);
        });

        test("adds no buttons without a toolbar", () => {
            document.body.innerHTML = '<div class="editor-wrap"></div>';
            new CodeView(document.querySelector(".editor-wrap") as HTMLElement, "foo", mock.fn());
            assert.equal(document.querySelector("button"), null);
        });

        test("enables undo and redo when there are changes", () => {
            const { editor } = makeEditor("foo");
            assert.equal(button("Undo").disabled, true);
            assert.equal(button("Redo").disabled, true);
            append(editor, "bar");
            assert.equal(button("Undo").disabled, false);
        });

        test("undoes and redoes the changes with the buttons, keeping the focus in the editor", () => {
            const { editor } = makeEditor("foo");
            append(editor, "bar");
            const mousedown = new MouseEvent("mousedown", { bubbles: true, cancelable: true });
            button("Undo").dispatchEvent(mousedown);
            assert.equal(mousedown.defaultPrevented, true);
            button("Undo").click();
            assert.equal(editor.content, "foo");
            assert.equal(button("Redo").disabled, false);
            button("Redo").click();
            assert.equal(editor.content, "foobar");
        });

        test("removes the buttons with the editor", () => {
            const { editor } = makeEditor();
            editor.destroy();
            assert.equal(button("Undo"), undefined);
        });

        test("undoes the changes with the button activated with the keyboard", () => {
            const { editor } = makeEditor("foo");
            append(editor, "bar");
            button("Undo").dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true, detail: 0 }));
            assert.equal(editor.content, "foo");
        });

        test("disables undo and redo in a read-only editor", () => {
            const { editor } = makeEditor("foo");
            append(editor, "bar");
            editor.editable = false;
            assert.equal(button("Undo").disabled, true);
            button("Undo").dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }));
            assert.equal(editor.content, "foobar");
        });
    });

    describe("drop", () => {
        /**
         * Drop some data in an editor with the pointer over an offset of its content
         */
        function drop(editor: CodeView, data: Record<string, string>, offset: number) {
            // happy-dom has no layout to find the offset under the pointer
            editor.view.posAtCoords = (() => offset) as typeof editor.view.posAtCoords;
            const dataTransfer = new DataTransfer();
            for (const [format, value] of Object.entries(data)) {
                dataTransfer.setData(format, value);
            }
            // happy-dom leaves out the data given to the event
            const event = new DragEvent("drop", { bubbles: true, cancelable: true });
            Object.defineProperty(event, "dataTransfer", { value: dataTransfer });
            editor.view.contentDOM.dispatchEvent(event);
            return event;
        }

        test("drops the Markdown in place of the text, with the cursor after it", () => {
            const { editor } = makeEditor("foo bar");
            const event = drop(editor, { "text/plain": "image.jpg", "text/markdown": "![](image.jpg)" }, 4);
            assert.ok(event.defaultPrevented);
            assert.equal(editor.content, "foo ![](image.jpg)bar");
            assert.equal(editor.view.state.selection.main.head, 18);
        });
    });
});
