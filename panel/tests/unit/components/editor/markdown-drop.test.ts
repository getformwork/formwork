import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import type { EditorView } from "prosemirror-view";
import { markdownDrop } from "../../../../src/ts/components/editor/markdown-drop";
import { makeView, markdown } from "../../../helpers/prosemirror";

/**
 * Make an editor dropping the Markdown dragged in, with the pointer over a position of the document
 */
function makeEditor(content: string, position: number) {
    const view = makeView(content, [markdownDrop()], "^");
    // happy-dom has no layout to find the position under the pointer
    view.posAtCoords = () => ({ pos: position, inside: -1, affinity: 0 });
    return view;
}

/**
 * Dispatch a drag event to an element of an editor with some data
 */
function drag(view: EditorView, type: string, data: Record<string, string>, relatedTarget: EventTarget | null = null) {
    const dataTransfer = new DataTransfer();
    for (const [format, value] of Object.entries(data)) {
        dataTransfer.setData(format, value);
    }
    // happy-dom leaves out the data and the related target given to the event
    const event = new DragEvent(type, { bubbles: true, cancelable: true });
    Object.defineProperties(event, { dataTransfer: { value: dataTransfer }, relatedTarget: { value: relatedTarget } });
    view.dom.dispatchEvent(event);
    return event;
}

const cursor = (view: EditorView) => view.dom.querySelector(".editor-drop-cursor");

describe("Markdown Drop", () => {
    test("shows the cursor where the Markdown dragged over the text would be dropped", () => {
        const view = makeEditor("foo bar", 5);
        drag(view, "dragover", { "text/markdown": "![](image.jpg)" });
        assert.equal(cursor(view)?.previousSibling?.textContent, "foo ");
        assert.equal(markdown(view), "foo bar");
    });

    test("shows no cursor for other data", () => {
        const view = makeEditor("foo", 2);
        drag(view, "dragover", { "text/plain": "image.jpg" });
        assert.ok(!cursor(view));
    });

    test("shows the cursor at the side of the blocks between them", () => {
        const view = makeEditor("---\n\n---", 1);
        drag(view, "dragover", { "text/markdown": "![](image.jpg)" });
        assert.ok(cursor(view) === view.dom.firstChild);
        assert.ok(cursor(view)?.classList.contains("editor-gap-after"));
    });

    test("shows the cursor and drops the Markdown at the side of a code block, not in its code", () => {
        // Over the first half of the code, before the block
        const view = makeEditor("```\nfoo\n```\n\nbar", 2);
        drag(view, "dragover", { "text/markdown": "![](image.jpg)" });
        assert.ok(cursor(view) === view.dom.firstChild);
        assert.ok(cursor(view)?.classList.contains("editor-gap-before"));
        drag(view, "drop", { "text/markdown": "![](image.jpg)" });
        assert.equal(markdown(view), "![](image.jpg)\n\n```\nfoo\n```\n\nbar");

        // Between the code block and a table, after the block
        const table = makeEditor("```\nfoo\n```\n\n| bar |\n| --- |\n| baz |", 5);
        drag(table, "dragover", { "text/markdown": "![](image.jpg)" });
        assert.ok(cursor(table) === table.dom.firstChild);
        assert.ok(cursor(table)?.classList.contains("editor-gap-after"));
        drag(table, "drop", { "text/markdown": "![](image.jpg)" });
        assert.deepEqual(
            table.state.doc.content.content.map((node) => node.type.name),
            ["code_block", "paragraph", "table"],
        );
        assert.equal(table.state.doc.child(1).firstChild?.type.name, "image");
    });

    test("hides the cursor when the drag leaves the editor, not its elements", () => {
        const view = makeEditor("foo", 2);
        drag(view, "dragover", { "text/markdown": "![](image.jpg)" });
        drag(view, "dragleave", {}, view.dom.firstChild);
        assert.ok(cursor(view));
        drag(view, "dragleave", {}, document.body);
        assert.ok(!cursor(view));
    });

    test("drops the Markdown in the text, with the cursor after it", () => {
        const view = makeEditor("foo bar", 5);
        drag(view, "dragover", { "text/markdown": "![](image.jpg)" });
        const event = drag(view, "drop", { "text/plain": "image.jpg", "text/markdown": "![](image.jpg)" });
        assert.ok(event.defaultPrevented);
        assert.ok(!cursor(view));
        assert.equal(markdown(view), "foo ![](image.jpg)bar");
        assert.equal(view.state.selection.from, 6);
    });

    test("shows the cursor and drops the Markdown in the empty paragraph of an empty editor", () => {
        for (const position of [0, 2]) {
            const view = makeEditor("^", position);
            drag(view, "dragover", { "text/markdown": "![](image.jpg)" });
            assert.ok(cursor(view), `${position}`);
            drag(view, "drop", { "text/markdown": "![](image.jpg)" });
            assert.equal(view.state.doc.childCount, 1, `${position}`);
            assert.equal(markdown(view), "![](image.jpg)", `${position}`);
        }
    });

    test("drops the Markdown between blocks in a new paragraph", () => {
        const view = makeEditor("foo\n\n---", 6);
        drag(view, "drop", { "text/markdown": "[first.txt](first.txt)" });
        assert.equal(markdown(view), "foo\n\n---\n\n[first.txt](first.txt)");
    });

    test("leaves the other data to the editor", () => {
        const view = makeEditor("foo bar", 5);
        drag(view, "drop", { "text/plain": "image.jpg" });
        assert.equal(markdown(view), "foo image.jpgbar");
    });
});
