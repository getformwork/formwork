import "../../../environment/dom";
import assert from "node:assert/strict";
import { beforeEach, describe, mock, test } from "node:test";
import { undo as undoCode } from "@codemirror/commands";
import type { EditorView as CodeMirrorView } from "@codemirror/view";
import { undo as undoMarkdown } from "prosemirror-history";
import { TextSelection } from "prosemirror-state";
import type { EditorView as ProseMirrorView } from "prosemirror-view";
import { EditorInput } from "../../../../src/ts/components/inputs/editor-input";
import { app } from "../../../../src/ts/services/app";
import { setTranslation } from "../../../helpers/panel";
import { deferSelectionChange, placeCursor, type } from "../../../helpers/prosemirror";

beforeEach(() => {
    app.config.siteUri = "/site/";
    setTranslation();
    // The menu of the Markdown editor binds the link modal of the panel
    Object.assign(app, { modals: { linkModal: { element: document.createElement("div") } } });
});

/**
 * Get the private state of an input
 */
const internals = (input: EditorInput) => input as unknown as { editorPromise: Promise<void>; editor?: { view: ProseMirrorView | CodeMirrorView }; switchToCode(): Promise<void> };

/**
 * Make an editor input in the document as the panel renders it, waiting for its editor
 */
async function makeEditor(content = "foo", attributes = "") {
    document.body.innerHTML = `<form data-form="page-editor-form"><label for="content" id="content-label">Content</label><textarea class="form-textarea editor-textarea is-loading" id="content" name="content" ${attributes}>${content}</textarea></form>`;
    const textarea = document.getElementById("content") as HTMLTextAreaElement;
    const input = new EditorInput(textarea);
    const change = mock.fn();
    textarea.addEventListener("change", change);
    await internals(input).editorPromise;
    return { input, textarea, change };
}

const toggle = () => document.querySelector("[data-command=toggle-markdown]") as HTMLButtonElement;

/**
 * Switch the mode of an input with its button, waiting for the new editor
 */
async function switchMode(input: EditorInput) {
    toggle().click();
    await internals(input).editorPromise;
}

const proseMirror = (input: EditorInput) => internals(input).editor?.view as ProseMirrorView;

const codeMirror = (input: EditorInput) => internals(input).editor?.view as CodeMirrorView;

describe("EditorInput", () => {
    describe("autofocus", () => {
        test("focuses the Markdown editor once loaded", async () => {
            const { input, textarea } = await makeEditor("foo", "autofocus");
            assert.ok(document.activeElement === proseMirror(input).dom);
            assert.equal(proseMirror(input).dom.hasAttribute("autofocus"), true);
            assert.equal(textarea.hasAttribute("autofocus"), false);
        });

        test("focuses the code editor once loaded", async () => {
            localStorage.setItem("formwork.editorMode[page-editor-form.content]", "code");
            const { input } = await makeEditor("foo", "autofocus");
            assert.ok(document.activeElement === codeMirror(input).contentDOM);
            assert.equal(codeMirror(input).contentDOM.hasAttribute("autofocus"), true);
        });

        test("focuses the editor if the browser focused the textarea while loading", async () => {
            const editor = makeEditor("foo", "autofocus");
            document.getElementById("content")?.focus();
            const { input } = await editor;
            assert.ok(document.activeElement === proseMirror(input).dom);
        });

        test("does not focus the editor without the attribute", async () => {
            await makeEditor("foo");
            assert.ok(document.activeElement === document.body);
        });
    });

    describe("Markdown editor", () => {
        test("replaces the textarea with the Markdown editor and its toolbar", async () => {
            const { textarea } = await makeEditor("**foo**");
            assert.equal(textarea.style.display, "none");
            assert.equal(textarea.classList.contains("is-loading"), false);
            assert.equal(document.querySelector(".editor-wrap .ProseMirror strong")?.textContent, "foo");
            assert.equal(document.querySelector(".editor-toolbar")?.getAttribute("role"), "toolbar");
            assert.equal(document.querySelector(".editor-toolbar")?.getAttribute("aria-labelledby"), "content-label");
        });

        test("describes the editor to assistive technologies", async () => {
            await makeEditor("foo", 'required aria-describedby="content-description"');
            const editor = document.querySelector(".ProseMirror") as HTMLElement;
            assert.equal(editor.getAttribute("role"), "textbox");
            assert.equal(editor.getAttribute("aria-multiline"), "true");
            assert.equal(editor.getAttribute("aria-labelledby"), "content-label");
            assert.equal(editor.getAttribute("aria-describedby"), "content-description");
            assert.equal(editor.getAttribute("aria-required"), "true");
        });

        test("updates the textarea with the content", async () => {
            const { input, textarea } = await makeEditor("foo|");
            placeCursor(proseMirror(input));
            type(proseMirror(input), "bar");
            assert.equal(textarea.value, "foobar");
            assert.equal(input.value, "foobar");
        });

        test("notifies the changes when the user stops typing", async (t) => {
            const { input, change } = await makeEditor("foo");
            t.mock.timers.enable({ apis: ["setTimeout"] });
            type(proseMirror(input), "bar");
            assert.equal(change.mock.callCount(), 0);
            t.mock.timers.tick(500);
            assert.equal(change.mock.callCount(), 1);
            type(proseMirror(input), "baz");
            t.mock.timers.tick(500);
            assert.equal(change.mock.callCount(), 2);
        });

        test("sets the content", async () => {
            const { input, textarea } = await makeEditor("foo");
            input.value = "# bar";
            await internals(input).editorPromise;
            assert.equal(textarea.value, "# bar");
            assert.equal(document.querySelector(".ProseMirror h1")?.textContent, "bar");
        });

        test("makes a read-only editor for a disabled textarea", async () => {
            const { input } = await makeEditor("foo", "disabled");
            assert.equal(input.disabled, true);
            assert.equal(document.querySelector(".ProseMirror")?.getAttribute("contenteditable"), "false");
            assert.equal(toggle().disabled, true);
        });

        test("makes the editor read-only and editable", async () => {
            const { input } = await makeEditor("foo");
            input.disabled = true;
            await internals(input).editorPromise;
            assert.equal(input.disabled, true);
            assert.equal(toggle().disabled, true);
            input.disabled = false;
            await internals(input).editorPromise;
            assert.equal(input.disabled, false);
            assert.equal(document.querySelector(".ProseMirror")?.getAttribute("contenteditable"), "true");
        });

        test("focuses the editor when the label is clicked", async () => {
            const { input } = await makeEditor("foo");
            (document.querySelector("label") as HTMLElement).click();
            await internals(input).editorPromise;
            assert.ok(document.activeElement === proseMirror(input).dom);
        });
    });

    describe("modes", () => {
        test("switches to the code editor and back, keeping the content", async () => {
            const { input } = await makeEditor("* foo");
            await switchMode(input);
            assert.equal(document.querySelector(".ProseMirror"), null);
            assert.equal(codeMirror(input).state.doc.toString(), "* foo");
            assert.equal(toggle().classList.contains("is-active"), true);
            await switchMode(input);
            assert.equal(document.querySelector(".cm-editor"), null);
            assert.equal(document.querySelector(".ProseMirror li")?.textContent, "foo");
            assert.equal(toggle().classList.contains("is-active"), false);
        });

        test("keeps the cursor at the same point of the Markdown in both editors", async () => {
            // The selection of the code editor is changed while it is updated
            deferSelectionChange();
            const { input } = await makeEditor("# Title\n\nfoo **bar** baz");
            const { state } = proseMirror(input);
            // Inside the paragraph, after "foo ba"
            const head = state.doc.child(0).nodeSize + 1 + "foo ba".length;
            proseMirror(input).dispatch(state.tr.setSelection(TextSelection.create(state.doc, head)));

            await switchMode(input);
            assert.equal(codeMirror(input).state.selection.main.head, "# Title\n\nfoo **ba".length);

            codeMirror(input).dispatch({ selection: { anchor: "# Ti".length } });
            await switchMode(input);
            const { $head } = proseMirror(input).state.selection;
            assert.equal($head.parent.textBetween(0, $head.parentOffset), "Ti");
        });

        test("places the cursor of the focused editor where it was when the page is reloaded, focusing it", async () => {
            const { input } = await makeEditor("# Title\n\nfoo **bar** baz");
            const { state } = proseMirror(input);
            const head = state.doc.child(0).nodeSize + 1 + "foo ba".length;
            proseMirror(input).dispatch(state.tr.setSelection(TextSelection.create(state.doc, head)));
            proseMirror(input).focus();
            window.dispatchEvent(new Event("pagehide"));

            const { input: reloaded } = await makeEditor("# Title\n\nfoo **bar** baz");
            assert.equal(proseMirror(reloaded).state.selection.head, head);
            assert.equal(proseMirror(reloaded).hasFocus(), true);
        });

        test("does not remember the cursor of an editor without the focus", async () => {
            const { input } = await makeEditor("foo bar");
            const { state } = proseMirror(input);
            proseMirror(input).dispatch(state.tr.setSelection(TextSelection.create(state.doc, 5)));
            window.dispatchEvent(new Event("pagehide"));

            const { input: reloaded } = await makeEditor("foo bar");
            assert.equal(proseMirror(reloaded).state.selection.head, 1);
            assert.equal(proseMirror(reloaded).hasFocus(), false);
        });

        test("does not place the cursor again when the content changed", async () => {
            const { input } = await makeEditor("foo bar");
            const { state } = proseMirror(input);
            proseMirror(input).dispatch(state.tr.setSelection(TextSelection.create(state.doc, 5)));
            proseMirror(input).focus();
            window.dispatchEvent(new Event("pagehide"));

            const { input: reloaded } = await makeEditor("foo baz");
            assert.equal(proseMirror(reloaded).state.selection.head, 1);
        });

        test("does not place the cursor again in another page", async () => {
            const { input } = await makeEditor("foo bar");
            const { state } = proseMirror(input);
            proseMirror(input).dispatch(state.tr.setSelection(TextSelection.create(state.doc, 5)));
            proseMirror(input).focus();
            window.dispatchEvent(new Event("pagehide"));
            history.replaceState(null, "", "/other/");

            const { input: other } = await makeEditor("foo bar");
            assert.equal(proseMirror(other).state.selection.head, 1);
        });

        test("keeps the history of the Markdown editor while the code editor is shown", async () => {
            const { input, textarea } = await makeEditor("foo|");
            placeCursor(proseMirror(input));
            type(proseMirror(input), "bar");
            await switchMode(input);
            await switchMode(input);
            undoMarkdown(proseMirror(input).state, proseMirror(input).dispatch);
            assert.equal(textarea.value, "foo");
        });

        test("keeps the history of the code editor while the Markdown editor is shown", async () => {
            const { input, textarea } = await makeEditor("foo");
            await switchMode(input);
            codeMirror(input).dispatch({ changes: { from: 3, insert: "bar" } });
            await switchMode(input);
            await switchMode(input);
            undoCode(codeMirror(input));
            assert.equal(textarea.value, "foo");
        });

        test("brings the changes made in the code editor into the Markdown editor as a single change to undo", async () => {
            // The selection of the code editor is changed while it is updated
            deferSelectionChange();
            const { input, textarea } = await makeEditor("foo|");
            placeCursor(proseMirror(input));
            type(proseMirror(input), "bar");
            await switchMode(input);
            codeMirror(input).dispatch({ changes: { from: 0, insert: "## " } });
            codeMirror(input).dispatch({ changes: { from: codeMirror(input).state.doc.length, insert: "\n\nbaz" } });
            await switchMode(input);
            assert.equal(textarea.value, "## foobar\n\nbaz");
            assert.equal(document.querySelector(".ProseMirror h2")?.textContent, "foobar");
            undoMarkdown(proseMirror(input).state, proseMirror(input).dispatch);
            assert.equal(textarea.value, "foobar");
            undoMarkdown(proseMirror(input).state, proseMirror(input).dispatch);
            assert.equal(textarea.value, "foo");
        });

        test("brings the changes made in the Markdown editor into the code editor as a single change to undo", async () => {
            // The selection of the code editor is changed while it is updated
            deferSelectionChange();
            const { input, textarea } = await makeEditor("foo");
            await switchMode(input);
            codeMirror(input).dispatch({ changes: { from: 3, insert: " bar" } });
            await switchMode(input);
            const view = proseMirror(input);
            view.dispatch(view.state.tr.insertText(" baz", view.state.doc.content.size - 1));
            view.dispatch(view.state.tr.insertText("qux ", 1));
            await switchMode(input);
            assert.equal(codeMirror(input).state.doc.toString(), "qux foo bar baz");
            undoCode(codeMirror(input));
            assert.equal(textarea.value, "foo bar");
            undoCode(codeMirror(input));
            assert.equal(textarea.value, "foo");
        });

        test("keeps the Markdown written in the code editor when the Markdown editor is shown without changes", async () => {
            const { input, textarea, change } = await makeEditor("- foo");
            await switchMode(input);
            codeMirror(input).dispatch({ changes: { from: 5, insert: "\n- bar" } });
            await switchMode(input);
            assert.equal(document.querySelectorAll(".ProseMirror li").length, 2);
            await switchMode(input);
            assert.equal(textarea.value, "- foo\n- bar");
            assert.equal(codeMirror(input).state.doc.toString(), "- foo\n- bar");
            undoCode(codeMirror(input));
            assert.equal(textarea.value, "- foo");
            assert.equal(change.mock.callCount(), 0);
        });

        test("makes the editor shown again read-only when the input was disabled meanwhile", async () => {
            const { input } = await makeEditor("foo");
            await switchMode(input);
            await switchMode(input);
            input.disabled = true;
            await internals(input).editorPromise;
            await internals(input).switchToCode();
            assert.equal(input.disabled, true);
            assert.equal(document.querySelector(".cm-content")?.getAttribute("contenteditable"), "false");
        });

        test("replaces the toolbar of the editor", async () => {
            const { input } = await makeEditor("foo");
            await switchMode(input);
            assert.equal(document.querySelector(".editor-toolbar .dropdown"), null);
            assert.equal(document.querySelectorAll(".editor-toolbar [data-command=toggle-markdown]").length, 1);
        });

        test("disables the button while switching", async () => {
            const { input } = await makeEditor("foo");
            toggle().click();
            assert.equal(toggle().disabled, true);
            await internals(input).editorPromise;
            await Promise.resolve();
            assert.equal(toggle().disabled, false);
        });

        test("remembers the mode for the field of the form", async () => {
            const { input } = await makeEditor("foo");
            await switchMode(input);
            assert.equal(window.localStorage.getItem("formwork.editorMode[page-editor-form.content]"), "code");
            const { input: restored } = await makeEditor("foo");
            assert.equal(typeof codeMirror(restored).state.doc.toString, "function");
            assert.equal(document.querySelector(".cm-editor") !== null, true);
        });

        test("works without access to the local storage", async (t) => {
            t.mock.method(Storage.prototype, "getItem", () => {
                throw new DOMException("The operation is insecure.", "SecurityError");
            });
            t.mock.method(Storage.prototype, "setItem", () => {
                throw new DOMException("The operation is insecure.", "SecurityError");
            });
            const { input } = await makeEditor("foo");
            await switchMode(input);
            assert.equal(document.querySelector(".cm-editor") !== null, true);
        });

        test("makes a read-only code editor for a disabled textarea", async () => {
            window.localStorage.setItem("formwork.editorMode[page-editor-form.content]", "code");
            const { input } = await makeEditor("foo", "disabled");
            assert.equal(input.disabled, true);
        });

        test("removes the tooltip of the links when switching to the code editor", async (t) => {
            const { input } = await makeEditor("[fo|o](https://example.test/)");
            // The tooltip is removed after a delay and the resizes of the window are throttled
            t.mock.timers.enable({ apis: ["setTimeout", "Date"] });
            placeCursor(proseMirror(input));
            t.mock.timers.tick(0);
            await switchMode(input);
            // Errors are compared by message, printing the events would walk the document
            const errors: string[] = [];
            t.mock.method(console, "error", (...args: unknown[]) => errors.push(String(args[0])));
            window.addEventListener("error", (event) => errors.push(event.message));
            t.mock.timers.tick(100);
            window.dispatchEvent(new Event("resize"));
            t.mock.timers.tick(100);
            assert.deepEqual(errors, []);
            assert.equal(document.querySelector(".editor-link-tooltip"), null);
        });
    });
});
