import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import { buildKeymap } from "../../../../src/ts/components/editor/markdown-keymap";
import { schema } from "../../../../src/ts/components/editor/markdown-schema";
import { makeView, markdown, press, type } from "../../../helpers/prosemirror";

// happy-dom is not a Mac, so Mod is Ctrl
const mod = { ctrlKey: true };

describe("Markdown Keymap", () => {
    describe("keys", () => {
        test("renames keys", () => {
            const keys = buildKeymap(schema, { "Mod-b": "Mod-g" });
            assert.equal("Mod-b" in keys, false);
            assert.equal(typeof keys["Mod-g"], "function");
        });

        test("disables keys", () => {
            const keys = buildKeymap(schema, { "Mod-b": false });
            assert.equal("Mod-b" in keys, false);
            assert.equal(typeof keys["Mod-i"], "function");
        });

        // They need other modifiers on some keyboards, e.g. the Italian one
        test("binds only Mod with letters, besides the keys editing the text", () => {
            const keys = Object.keys(buildKeymap(schema)).sort();
            assert.deepEqual(keys, ["Backspace", "Enter", "Mod-Enter", "Mod-b", "Mod-e", "Mod-i", "Mod-k", "Mod-y", "Mod-z", "Shift-Enter", "Shift-Mod-z"]);
        });

        test("does not bind the keys of lists, quotes, indentation and horizontal rules", () => {
            const keys = buildKeymap(schema);
            for (const key of ["Shift-Ctrl-8", "Shift-Ctrl-9", "Ctrl->", "Mod-[", "Mod-]", "Mod-_"]) {
                assert.equal(key in keys, false, key);
            }
        });

        test("binds the link to Mod-k", () => {
            assert.equal(typeof buildKeymap(schema)["Mod-k"], "function");
        });

        test("binds redo also to Mod-y outside Mac", () => {
            assert.equal(typeof buildKeymap(schema)["Mod-y"], "function");
        });
    });

    describe("marks", () => {
        test("toggles bold, italic and code", () => {
            const view = makeView("|foo|");
            press(view, "b", mod);
            assert.equal(markdown(view), "**foo**");
            press(view, "i", mod);
            assert.equal(markdown(view), "***foo***");
            press(view, "b", mod);
            press(view, "i", mod);
            press(view, "e", mod);
            assert.equal(markdown(view), "`foo`");
        });
    });

    describe("blocks", () => {
        test("inserts a line break with Shift+Enter", () => {
            const view = makeView("foo|bar");
            press(view, "Enter", { shiftKey: true });
            assert.equal(markdown(view), "foo\\\nbar");
        });

        test("leaves a code block with Mod+Enter", () => {
            const view = makeView("```\nfoo|\n```");
            press(view, "Enter", mod);
            type(view, "bar");
            assert.equal(markdown(view), "```\nfoo\n```\n\nbar");
        });
    });

    describe("lists", () => {
        test("splits a list item with Enter", () => {
            const view = makeView("* foo|");
            press(view, "Enter");
            type(view, "bar");
            assert.equal(markdown(view), "* foo\n* bar");
        });
    });

    describe("history", () => {
        test("undoes and redoes changes", () => {
            const view = makeView("foo|");
            type(view, "bar");
            press(view, "z", mod);
            assert.equal(markdown(view), "foo");
            press(view, "z", { ctrlKey: true, shiftKey: true });
            assert.equal(markdown(view), "foobar");
            press(view, "z", mod);
            press(view, "y", mod);
            assert.equal(markdown(view), "foobar");
        });
    });
});
