import "../../../environment/dom";
import assert from "node:assert/strict";
import { beforeEach, describe, test } from "node:test";
import type { EditorView } from "prosemirror-view";
import { app } from "../../../../src/ts/services/app";
import { setTranslation } from "../../../helpers/panel";
import { makeTableEditor, markdown } from "../../../helpers/prosemirror";

beforeEach(() => {
    app.config.siteUri = "/site/";
    setTranslation();
    // The menu binds the link modal of the panel
    Object.assign(app, { modals: { linkModal: { element: document.createElement("div") } } });
});

const handle = () => document.querySelector(".code-handle") as HTMLElement;

const label = () => handle().querySelector(".code-handle-button span")?.textContent;

/**
 * Get an item of the menu of the handle by its text
 */
const item = (text: string) => Array.from(handle().querySelectorAll<HTMLButtonElement>(".dropdown-item")).find((element) => element.textContent === text) as HTMLButtonElement;

const activeItems = () => Array.from(handle().querySelectorAll(".dropdown-item.is-active"), (element) => element.textContent);

/**
 * Make an editor with the cursor at `^`, laying out the editor and its code blocks, as happy-dom
 * does not lay out the document
 *
 * The editor is updated once it loads the languages to highlight the code blocks, which must
 * happen before the test ends
 */
async function makeEditor(content: string) {
    const editor = makeTableEditor(content);
    for (let i = 0; i < 10; i++) {
        await new Promise((resolve) => setTimeout(resolve));
    }
    const { view } = editor;
    Object.defineProperty(view.dom, "getBoundingClientRect", { value: () => new DOMRect(0, 0, 400, 300) });
    for (const pre of view.dom.querySelectorAll("pre")) {
        Object.defineProperty(pre, "getBoundingClientRect", { value: () => new DOMRect(0, 20, 400, 60) });
    }
    update(view);
    return view;
}

/**
 * Update the handles of an editor
 */
const update = (view: EditorView) => view.dispatch(view.state.tr);

describe("Markdown Code Handle", () => {
    test("shows the language of the code block of the cursor", async () => {
        await makeEditor("```php\nfo^o\n```");
        assert.equal(handle().hidden, false);
        assert.equal(label(), "PHP");
    });

    test("shows none for a code block without a language", async () => {
        await makeEditor("```\nfo^o\n```");
        assert.equal(label(), "None");
        assert.deepEqual(activeItems(), ["None"]);
    });

    test("shows an unknown language as it is written", async () => {
        await makeEditor("```foo\nba^r\n```");
        assert.equal(label(), "foo");
        assert.deepEqual(activeItems(), []);
    });

    test("is hidden outside code blocks", async () => {
        await makeEditor("fo^o\n\n```php\nbar\n```");
        assert.equal(handle().hidden, true);
    });

    test("is placed at the top right corner of the code block", async () => {
        await makeEditor("```php\nfo^o\n```");
        assert.equal(handle().style.left, "394px");
        assert.equal(handle().style.top, "26px");
    });

    test("lists none and the languages, marking the current one", async () => {
        await makeEditor("```yml\nfo^o\n```");
        const items = Array.from(handle().querySelectorAll(".dropdown-item"), (element) => element.textContent);
        assert.equal(items[0], "None");
        assert.ok(items.includes("JavaScript"));
        assert.deepEqual(activeItems(), ["YAML"]);
    });

    test("sets the language of the code block chosen in the menu", async () => {
        const view = await makeEditor("```\nfo^o\n```");
        item("JavaScript").click();
        assert.equal(markdown(view), "```javascript\nfoo\n```");
        assert.equal(label(), "JavaScript");
    });

    test("removes the language choosing none", async () => {
        const view = await makeEditor("```php\nfo^o\n```");
        item("None").click();
        assert.equal(markdown(view), "```\nfoo\n```");
    });
});
