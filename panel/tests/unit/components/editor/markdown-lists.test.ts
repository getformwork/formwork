import "../../../environment/dom";
import assert from "node:assert/strict";
import { describe, test } from "node:test";
import { undo } from "prosemirror-history";
import { sinkListItem } from "prosemirror-schema-list";
import type { Command } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";
import { decreaseIndent, isInList, toggleList } from "../../../../src/ts/components/editor/markdown-lists";
import { schema } from "../../../../src/ts/components/editor/markdown-schema";
import { makeView, markdown, press, type } from "../../../helpers/prosemirror";

const { bullet_list, ordered_list } = schema.nodes;

/**
 * Run a command on an editor
 */
const run = (view: EditorView, command: Command) => command(view.state, view.dispatch, view);

describe("Markdown Lists", () => {
    describe("toggleList", () => {
        test("wraps the selection in a list, and removes the list when toggled again", () => {
            const view = makeView("foo|");
            run(view, toggleList(bullet_list));
            assert.equal(markdown(view), "* foo");
            run(view, toggleList(bullet_list));
            assert.equal(markdown(view), "foo");
        });

        test("changes the type of the whole list", () => {
            const view = makeView("* foo\n* b|ar");
            run(view, toggleList(ordered_list));
            assert.equal(markdown(view), "1. foo\n2. bar");
            run(view, toggleList(bullet_list));
            assert.equal(markdown(view), "* foo\n* bar");
        });

        test("changes only the nearest list", () => {
            const view = makeView("* foo\n  * b|ar");
            run(view, toggleList(ordered_list));
            assert.equal(markdown(view), "* foo\n  1. bar");
        });

        test("removes the list of an item at any level, in a single change", () => {
            const view = makeView("* foo\n  * b|ar");
            run(view, toggleList(bullet_list));
            assert.equal(markdown(view), "* foo\n\nbar");
            undo(view.state, view.dispatch);
            assert.equal(markdown(view), "* foo\n  * bar");
        });
    });

    describe("toggleList with selections partly in lists", () => {
        test("turns the blocks into a single list of the type", () => {
            const view = makeView("* foo\n* b|ar\n\nba|z");
            run(view, toggleList(bullet_list));
            assert.equal(markdown(view), "* foo\n* bar\n* baz");
        });

        test("turns the items of a list of another type into items of the type", () => {
            const view = makeView("1. f|oo\n\nba|r");
            run(view, toggleList(bullet_list));
            assert.equal(markdown(view), "* foo\n* bar");
        });

        test("keeps the nested lists of the items", () => {
            const view = makeView("* foo\n  * b|ar\n\nba|z");
            run(view, toggleList(bullet_list));
            assert.equal(markdown(view), "* foo\n  * bar\n* baz");
        });

        test("turns the blocks into a list in a single change", () => {
            const view = makeView("* foo\n* b|ar\n\nba|z");
            run(view, toggleList(bullet_list));
            undo(view.state, view.dispatch);
            assert.equal(markdown(view), "* foo\n* bar\n\nbaz");
        });
    });

    describe("tightness", () => {
        test("makes the lists created in the editor tight", () => {
            const view = makeView("foo|");
            run(view, toggleList(bullet_list));
            press(view, "Enter");
            type(view, "bar");
            run(view, sinkListItem(schema.nodes.list_item));
            press(view, "Enter");
            type(view, "baz");
            assert.equal(markdown(view), "* foo\n  * bar\n  * baz");
        });

        test("makes the loose lists of the Markdown tight", () => {
            const view = makeView("* foo\n\n* bar|\n\n1. baz\n\n2. qux");
            press(view, "Enter");
            type(view, "1");
            assert.equal(markdown(view), "* foo\n* bar\n* 1\n\n1. baz\n2. qux");
        });
    });

    describe("isInList", () => {
        test("tells whether the whole selection is in a list of the type", () => {
            assert.equal(isInList(makeView("* f|oo\n* b|ar").state, bullet_list), true);
            assert.equal(isInList(makeView("* foo\n* b|ar\n\nba|z").state, bullet_list), false);
            assert.equal(isInList(makeView("fo|o\n\n* b|ar").state, bullet_list), false);
        });

        test("tells the type of the nearest list", () => {
            const view = makeView("1. foo\n   * b|ar");
            assert.equal(isInList(view.state, bullet_list), true);
            assert.equal(isInList(view.state, ordered_list), false);
            assert.equal(isInList(makeView("foo|").state, bullet_list), false);
        });
    });

    describe("decreaseIndent", () => {
        test("makes an item of a nested list an item of the parent list", () => {
            const view = makeView("* foo\n  * b|ar");
            run(view, decreaseIndent);
            assert.equal(markdown(view), "* foo\n* bar");
        });

        test("makes an item of a list a paragraph out of the list", () => {
            const view = makeView("* fo|o\n* bar");
            run(view, decreaseIndent);
            assert.equal(markdown(view), "foo\n\n* bar");
        });

        test("lifts the other blocks out of their parent", () => {
            const view = makeView("> fo|o");
            run(view, decreaseIndent);
            assert.equal(markdown(view), "foo");
        });
    });
});
