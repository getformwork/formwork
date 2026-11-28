import assert from "node:assert/strict";
import { describe, test } from "node:test";
import { formatShortcut, getNextIndex } from "../../../src/ts/utils/keyboard";

describe("Keyboard Utils", () => {
    test("moves to the next and previous items with the arrows", () => {
        assert.equal(getNextIndex("ArrowRight", 1, 3), 2);
        assert.equal(getNextIndex("ArrowLeft", 1, 3), 0);
    });

    test("wraps around at the ends with the arrows", () => {
        assert.equal(getNextIndex("ArrowRight", 3, 3), 0);
        assert.equal(getNextIndex("ArrowLeft", 0, 3), 3);
    });

    test("moves to the first and last items with Home and End", () => {
        assert.equal(getNextIndex("Home", 2, 3), 0);
        assert.equal(getNextIndex("End", 0, 3), 3);
    });

    test("stays on the only item", () => {
        assert.equal(getNextIndex("ArrowRight", 0, 0), 0);
        assert.equal(getNextIndex("ArrowLeft", 0, 0), 0);
    });

    test("returns undefined for keys that do not move the focus", () => {
        assert.equal(getNextIndex("Enter", 1, 3), undefined);
        assert.equal(getNextIndex("ArrowDown", 1, 3), undefined);
    });

    describe("formatShortcut", () => {
        test("formats the shortcuts with the names of the keys outside Mac", () => {
            assert.deepEqual(formatShortcut("Mod-b", false), { label: "Ctrl+B", aria: "Control+B" });
            assert.deepEqual(formatShortcut("Shift-Ctrl-8", false), { label: "Ctrl+Shift+8", aria: "Control+Shift+8" });
        });

        test("formats the shortcuts with the symbols of the keys on Mac", () => {
            assert.deepEqual(formatShortcut("Mod-b", true), { label: "⌘B", aria: "Meta+B" });
            assert.deepEqual(formatShortcut("Shift-Mod-z", true), { label: "⇧⌘Z", aria: "Shift+Meta+Z" });
            assert.deepEqual(formatShortcut("Shift-Ctrl-8", true), { label: "⌃⇧8", aria: "Control+Shift+8" });
        });

        test("formats the keys that are not letters as they are", () => {
            assert.equal(formatShortcut("Mod-[", false).label, "Ctrl+[");
            assert.equal(formatShortcut("Ctrl->", false).label, "Ctrl+>");
        });
    });
});
