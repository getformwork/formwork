import "../../../environment/dom";
import assert from "node:assert/strict";
import { beforeEach, describe, mock, test } from "node:test";
import { NodeSelection, TextSelection } from "prosemirror-state";
import { MarkdownView } from "../../../../src/ts/components/editor/markdown-view";
import { Toolbar } from "../../../../src/ts/components/editor/toolbar";
import { app } from "../../../../src/ts/services/app";
import { setTranslation } from "../../../helpers/panel";
import { toolbarButton as button, deferSelectionChange, makeTableEditor, markdown, placeCursor, type } from "../../../helpers/prosemirror";

beforeEach(() => {
    app.config.siteUri = "/site/";
    setTranslation();
    // The menu binds the link modal of the panel
    Object.assign(app, { modals: { linkModal: { element: document.createElement("div") } } });
});

/**
 * Make a Markdown editor with its toolbar, as the editor input does, placing the cursor at `|`
 * and focusing it
 */
function makeEditor(content: string, editable = true) {
    // The selection set by the editor is not read back from the document before it knows it set it
    deferSelectionChange();
    document.body.innerHTML = '<div class="editor-toolbar"></div><div class="editor-wrap"></div><input>';
    const toolbar = new Toolbar(document.querySelector(".editor-toolbar") as HTMLElement);
    const editor = new MarkdownView("content", document.querySelector(".editor-wrap") as HTMLElement, content, mock.fn(), { editable, toolbar });
    editor.view.focus();
    placeCursor(editor.view);
    return editor;
}

/**
 * Move the focus out of the editor and its toolbar
 */
const focusOutside = () => (document.querySelector("input") as HTMLInputElement).focus();

/**
 * Get an item of the menu of the block types by its text
 */
const blockItem = (text: string) => Array.from(document.querySelectorAll<HTMLButtonElement>(".editor-toolbar .dropdown-item")).find((item) => item.textContent === text) as HTMLButtonElement;

const blockMenuButton = () => document.querySelector(".editor-toolbar .dropdown-button") as HTMLButtonElement;

const activeBlockItems = () => Array.from(document.querySelectorAll(".editor-toolbar .dropdown-item.is-active"), (item) => item.textContent);

const isActive = (element: HTMLElement) => element.classList.contains("is-active");

describe("Markdown Menu", () => {
    describe("toolbar", () => {
        test("adds the buttons to the toolbar in groups, each followed by a separator", () => {
            makeEditor("foo|");
            const toolbar = document.querySelector(".editor-toolbar > div") as HTMLElement;
            const children = Array.from(toolbar.children, (child) => (child.className === "toolbar-group" ? Array.from(child.children, (button) => (button as HTMLElement).ariaLabel ?? button.className) : child.className));
            assert.deepEqual(children, [
                ["dropdown", "Bold", "Italic", "Code", "separator"],
                ["Bullet list", "Numbered list", "Quote", "Decrease indent", "Increase indent", "separator"],
                ["Image", "Link", "Code block", "Table", "Horizontal line", "separator"],
                ["Undo", "Redo"],
            ]);
        });

        test("shows the shortcuts of the buttons in their tooltips", () => {
            makeEditor("foo|");
            // happy-dom is not a Mac, so Mod is Ctrl
            assert.equal(button("Bold").dataset.tooltip, "Bold (Ctrl+B)");
            assert.equal(button("Bold").getAttribute("aria-keyshortcuts"), "Control+B");
            assert.equal(button("Increase indent").dataset.tooltip, "Increase indent");
            assert.equal(button("Link").dataset.tooltip, "Link (Ctrl+K)");
            assert.equal(button("Code").dataset.tooltip, "Code (Ctrl+E)");
            assert.equal(button("Redo").dataset.tooltip, "Redo (Ctrl+Shift+Z)");
            assert.equal(button("Bullet list").dataset.tooltip, "Bullet list");
        });

        test("removes its buttons from the toolbar when the editor is destroyed", () => {
            makeEditor("foo|").destroy();
            assert.equal((document.querySelector(".editor-toolbar") as HTMLElement).children.length, 0);
        });

        test("lists the types of the blocks in a menu", () => {
            makeEditor("foo|");
            const items = Array.from(document.querySelectorAll(".editor-toolbar .dropdown-item"), (item) => item.textContent);
            assert.deepEqual(items, ["Paragraph", "Heading 1", "Heading 2", "Heading 3", "Heading 4", "Heading 5", "Heading 6"]);
            assert.equal(blockMenuButton().dataset.dropdown, "dropdown-content-editor-level");
            assert.equal(document.getElementById("dropdown-content-editor-level")?.classList.contains("dropdown-menu"), true);
        });

        test("translates the labels", () => {
            setTranslation({ "panel.editor.bold": "Grassetto" }, "it");
            makeEditor("foo|");
            assert.notEqual(button("Grassetto"), null);
        });
    });

    describe("state", () => {
        test("shows the button of the list around the cursor as active, keeping both enabled", () => {
            makeEditor("* foo|");
            assert.equal(isActive(button("Bullet list")), true);
            assert.equal(isActive(button("Numbered list")), false);
            assert.equal(button("Bullet list").disabled, false);
            assert.equal(button("Numbered list").disabled, false);
        });

        test("shows the type of the block at the cursor", () => {
            const editor = makeEditor("## foo|\n\nbar");
            assert.equal(blockMenuButton().textContent, "Heading 2");
            assert.deepEqual(activeBlockItems(), ["Heading 2"]);
            editor.view.dispatch(editor.view.state.tr.setSelection(TextSelection.atEnd(editor.view.state.doc)));
            assert.equal(blockMenuButton().textContent, "Paragraph");
            assert.deepEqual(activeBlockItems(), ["Paragraph"]);
        });

        test("disables the types of the blocks in a code block, as in tables", () => {
            makeEditor("```\nfoo|\n```");
            assert.equal(blockMenuButton().textContent, "Paragraph");
            assert.equal(blockItem("Paragraph").disabled, true);
            assert.equal(blockItem("Heading 1").disabled, true);
        });

        test("marks the formatting at the cursor", () => {
            makeEditor("**foo|** bar");
            assert.equal(isActive(button("Bold")), true);
            assert.equal(isActive(button("Italic")), false);
        });

        test("enables the link in inline code", () => {
            makeEditor("`fo|o`");
            assert.equal(button("Link").disabled, false);
        });

        test("does not mark the formatting of a selection only partly formatted, adding it to all", () => {
            const editor = makeEditor("f|oo **b|ar**");
            assert.equal(isActive(button("Bold")), false);
            button("Bold").click();
            assert.equal(markdown(editor.view), "f**oo bar**");
            assert.equal(isActive(button("Bold")), true);
            // Only the text selected loses the formatting
            button("Bold").click();
            assert.equal(markdown(editor.view), "foo b**ar**");
        });

        test("does not mark the list of a selection only partly in it", () => {
            makeEditor("* foo\n* b|ar\n\nba|z");
            assert.equal(isActive(button("Bullet list")), false);
        });

        test("marks nothing while the focus is outside the editor and its toolbar", () => {
            makeEditor("* **foo|**");
            focusOutside();
            assert.equal(isActive(button("Bold")), false);
            assert.equal(isActive(button("Bullet list")), false);
            assert.deepEqual(activeBlockItems(), []);
            // The type of the block is still shown by the menu
            assert.equal(blockMenuButton().textContent, "Paragraph");
        });

        test("marks the formatting again when the editor gets the focus back", () => {
            const editor = makeEditor("**foo|**");
            focusOutside();
            editor.focus();
            assert.equal(isActive(button("Bold")), true);
        });

        test("keeps the formatting marked while the focus is in the toolbar", () => {
            makeEditor("**foo|**");
            button("Italic").focus();
            assert.equal(isActive(button("Bold")), true);
        });

        test("marks the link at the cursor", () => {
            makeEditor("[fo|o](https://example.test/)");
            assert.equal(isActive(button("Link")), true);
        });

        test("disables the buttons that cannot be used at the cursor, which do nothing when clicked", () => {
            const editor = makeEditor("```\nfoo|\n```");
            for (const label of ["Bold", "Link", "Image", "Increase indent", "Code block", "Table", "Horizontal line"]) {
                assert.equal(button(label).disabled, true, label);
            }
            button("Table").click();
            assert.equal(markdown(editor.view), "```\nfoo\n```");
        });

        test("inserts a code block below the paragraph, with the cursor in it", () => {
            const editor = makeEditor("foo|");
            button("Code block").click();
            type(editor.view, "bar");
            assert.equal(markdown(editor.view), "foo\n\n```\nbar\n```");
        });

        test("inserts a code block in place of an empty paragraph", () => {
            const editor = makeEditor("foo\n\n|");
            button("Code block").click();
            type(editor.view, "bar");
            assert.equal(markdown(editor.view), "foo\n\n```\nbar\n```");
        });

        test("inserts a horizontal rule below the paragraph, with the cursor after it", () => {
            const editor = makeEditor("foo|");
            button("Horizontal line").click();
            assert.equal(editor.view.state.doc.childCount, 2);
            assert.equal(editor.view.state.doc.child(1).type.name, "horizontal_rule");
            assert.equal(editor.view.dom.querySelector("hr")?.parentElement?.className, "editor-gap-after");
            type(editor.view, "bar");
            assert.equal(markdown(editor.view), "foo\n\n---\n\nbar");
        });

        test("inserts a horizontal rule in place of an empty paragraph, with the cursor after it", () => {
            const editor = makeEditor("foo\n\n|\n\nbar");
            button("Horizontal line").click();
            type(editor.view, "baz");
            assert.equal(markdown(editor.view), "foo\n\n---\n\nbaz\n\nbar");
        });

        test("inserts a horizontal rule splitting the paragraph, with the cursor after it", () => {
            const editor = makeEditor("foo|bar");
            button("Horizontal line").click();
            type(editor.view, "baz");
            assert.equal(markdown(editor.view), "foo\n\n---\n\nbaz\n\nbar");
        });

        test("disables the blocks in a table, leaving the images", () => {
            makeTableEditor("| foo |\n| --- |\n| bar^ |");
            assert.equal(button("Image").disabled, false);
            for (const label of ["Code block", "Table", "Horizontal line"]) {
                assert.equal(button(label).disabled, true, label);
            }
        });

        test("enables the blocks with the cursor beside a horizontal rule, in place of selecting it", () => {
            const editor = makeEditor("foo|\n\n---");
            const { state } = editor.view;
            editor.view.dispatch(state.tr.setSelection(NodeSelection.create(state.doc, state.doc.child(0).nodeSize)));
            for (const label of ["Code block", "Table", "Horizontal line"]) {
                assert.equal(button(label).disabled, false, label);
            }
        });

        test("disables the other blocks when an image is selected, leaving the image to replace it", () => {
            const editor = makeEditor("![foo](bar.png)|");
            const { state } = editor.view;
            editor.view.dispatch(state.tr.setSelection(NodeSelection.create(state.doc, 1)));
            assert.equal(button("Image").disabled, false);
            for (const label of ["Code block", "Table", "Horizontal line"]) {
                assert.equal(button(label).disabled, true, label);
            }
        });

        test("enables the indentation in lists", () => {
            makeEditor("* foo\n* bar|");
            assert.equal(button("Increase indent").disabled, false);
            assert.equal(button("Decrease indent").disabled, false);
        });

        test("enables undo and redo when there are changes", () => {
            const editor = makeEditor("foo|");
            assert.equal(button("Undo").disabled, true);
            type(editor.view, "bar");
            assert.equal(button("Undo").disabled, false);
            assert.equal(button("Redo").disabled, true);
            button("Undo").click();
            assert.equal(button("Redo").disabled, false);
        });

        test("disables the toolbar of a read-only editor", () => {
            makeEditor("foo|", false);
            assert.equal(button("Bold").disabled, true);
            assert.equal(button("Undo").disabled, true);
            assert.equal(blockMenuButton().disabled, true);
        });

        test("updates the toolbar when the editor becomes read-only", () => {
            const editor = makeEditor("foo|");
            editor.editable = false;
            assert.equal(button("Bold").disabled, true);
            editor.editable = true;
            assert.equal(button("Bold").disabled, false);
        });

        test("shows the type of the block of a read-only editor, which cannot have the focus, marking nothing", () => {
            makeEditor("**foo|**", false);
            assert.equal(blockMenuButton().textContent, "Paragraph");
            assert.deepEqual(activeBlockItems(), []);
            assert.equal(isActive(button("Bold")), false);
        });

        test("shows the type of the block in a list", () => {
            makeEditor("* foo|");
            assert.equal(blockMenuButton().textContent, "Paragraph");
            assert.deepEqual(activeBlockItems(), ["Paragraph"]);
        });
    });

    describe("commands", () => {
        test("runs the command of a button, giving the focus back to the editor", () => {
            const editor = makeEditor("|foo|");
            button("Bold").click();
            assert.equal(markdown(editor.view), "**foo**");
            assert.ok(document.activeElement === editor.view.dom);
            assert.equal(isActive(button("Bold")), true);
        });

        test("sets the type of the block with the menu", () => {
            const editor = makeEditor("foo|");
            blockItem("Heading 3").click();
            assert.equal(markdown(editor.view), "### foo");
            assert.equal(blockMenuButton().textContent, "Heading 3");
            blockItem("Paragraph").click();
            assert.equal(markdown(editor.view), "foo");
        });

        test("wraps in lists and quotes", () => {
            const editor = makeEditor("foo|");
            button("Quote").click();
            assert.equal(markdown(editor.view), "> foo");
            button("Decrease indent").click();
            button("Numbered list").click();
            assert.equal(markdown(editor.view), "1. foo");
        });

        test("does not run commands when the button of the menu is clicked", () => {
            const editor = makeEditor("foo|");
            blockMenuButton().click();
            assert.equal(markdown(editor.view), "foo");
        });
    });
});
