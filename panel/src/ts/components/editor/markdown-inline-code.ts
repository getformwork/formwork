import type { Mark, ResolvedPos } from "prosemirror-model";
import type { EditorState } from "prosemirror-state";
import { Plugin, TextSelection } from "prosemirror-state";
import { Decoration, DecorationSet, type EditorView } from "prosemirror-view";
import { schema } from "./markdown-schema";

/**
 * Boundary of inline code: before its first character, or after its last one
 */
type Boundary = "start" | "end";

/**
 * Return whether some marks have the one of inline code
 */
const hasCode = (marks: readonly Mark[]) => schema.marks.code.isInSet(marks) !== undefined;

/**
 * Get the boundary of inline code at a position, or `null` if the position is not at one
 */
function getBoundary($pos: ResolvedPos): Boundary | null {
    if (!$pos.parent.inlineContent) {
        return null;
    }

    const before = $pos.nodeBefore ? hasCode($pos.nodeBefore.marks) : false;
    const after = $pos.nodeAfter ? hasCode($pos.nodeAfter.marks) : false;

    if (before === after) {
        return null;
    }

    return after ? "start" : "end";
}

/**
 * Get the marks of the text typed at a boundary of inline code, inside or outside of it
 */
function getBoundaryMarks($pos: ResolvedPos, boundary: Boundary, inside: boolean) {
    const code = boundary === "start" ? $pos.nodeAfter : $pos.nodeBefore;
    return inside ? (code?.marks ?? []) : schema.marks.code.removeFromSet($pos.marks());
}

/**
 * Return whether the text typed at the cursor goes in inline code, by the marks the cursor has
 */
const isInside = (state: EditorState, $pos: ResolvedPos) => hasCode(state.storedMarks ?? $pos.marks());

/**
 * Place the cursor at a boundary of inline code, inside or outside of it
 */
function placeCursor(view: EditorView, pos: number, boundary: Boundary, inside: boolean) {
    const tr = view.state.tr.setSelection(TextSelection.create(view.state.doc, pos));
    tr.setStoredMarks(getBoundaryMarks(tr.doc.resolve(pos), boundary, inside));
    view.dispatch(tr.scrollIntoView());
}

/**
 * Get the length of the character after or before a position in its textblock, or `null` if
 * there is none
 */
function getCharacterLength($pos: ResolvedPos, forward: boolean) {
    const node = forward ? $pos.nodeAfter : $pos.nodeBefore;

    if (!node) {
        return null;
    }

    if (!node.isText || !node.text) {
        return node.nodeSize;
    }

    // Characters out of the Basic Multilingual Plane, like most emoji, take two positions
    const text = node.text;
    const character = forward ? String.fromCodePoint(text.codePointAt(0) ?? 0) : Array.from(text.slice(-2)).pop();
    return character?.length ?? 1;
}

/**
 * Get the direction of the left (`-1`) or the right (`1`) arrow pressed without modifiers, or `null`
 * for the other keys
 */
export function getArrowDirection(event: KeyboardEvent) {
    if (event.shiftKey || event.altKey || event.ctrlKey || event.metaKey) {
        return null;
    }
    return event.key === "ArrowLeft" ? -1 : event.key === "ArrowRight" ? 1 : null;
}

/**
 * Move the cursor with the left and right arrows at the boundaries of inline code, where each one
 * has two places: the first press of an arrow toward the code enters it, and away from the code
 * leaves it, and the cursor coming from the code to a boundary stays inside
 */
function handleArrow(view: EditorView, event: KeyboardEvent) {
    const direction = getArrowDirection(event);

    if (direction === null) {
        return false;
    }

    const { state } = view;
    const { selection } = state;

    if (!(selection instanceof TextSelection) || !selection.empty) {
        return false;
    }

    const forward = direction > 0;
    const $pos = selection.$head;
    const boundary = getBoundary($pos);

    if (boundary) {
        const towardCode = (boundary === "start") === forward;
        const inside = isInside(state, $pos);

        // The cursor enters the code or leaves it in place
        if (towardCode !== inside) {
            placeCursor(view, $pos.pos, boundary, towardCode);
            return true;
        }
    }

    const length = getCharacterLength($pos, forward);

    if (length === null) {
        return false;
    }

    const target = $pos.pos + (forward ? length : -length);
    const targetBoundary = getBoundary(state.doc.resolve(target));

    if (!targetBoundary) {
        return false;
    }

    // The cursor reaching a boundary stays on the side of the character it passed
    const passed = forward ? $pos.nodeAfter : $pos.nodeBefore;
    placeCursor(view, target, targetBoundary, passed !== null && hasCode(passed.marks));
    return true;
}

/**
 * Get the plugin moving the cursor in and out of inline code with the arrows, and showing it
 * inside or outside of the code at its boundaries, where the browser would always show it inside
 */
export function inlineCodeCursor() {
    return new Plugin({
        // The code being typed or deleted at its end goes on in it, where the mark, which is not
        // inclusive, would end
        appendTransaction(transactions, oldState, newState) {
            const { selection } = newState;

            if (!transactions.some((tr) => tr.docChanged) || newState.storedMarks || !(selection instanceof TextSelection) || !selection.empty) {
                return null;
            }

            const $pos = selection.$head;

            if (getBoundary($pos) !== "end" || isInside(newState, $pos) || !isInside(oldState, oldState.selection.$head)) {
                return null;
            }

            return newState.tr.setStoredMarks(getBoundaryMarks($pos, "end", true));
        },

        props: {
            handleKeyDown: handleArrow,

            decorations(state) {
                const { selection } = state;

                if (!(selection instanceof TextSelection) || !selection.empty) {
                    return null;
                }

                const $pos = selection.$head;
                const boundary = getBoundary($pos);

                if (!boundary) {
                    return null;
                }

                const inside = isInside(state, $pos);

                // Out of the code next to an image, the cursor is drawn by the image
                const outer = boundary === "end" ? $pos.nodeAfter : $pos.nodeBefore;
                if (!inside && outer?.type === schema.nodes.image) {
                    return null;
                }

                const cursor = document.createElement("span");
                cursor.className = "editor-cursor";

                // The cursor is drawn next to the code, in it or out of it
                const side = (boundary === "end") === inside ? -1 : 1;
                const marks = getBoundaryMarks($pos, boundary, inside);

                return DecorationSet.create(state.doc, [Decoration.widget($pos.pos, cursor, { side, marks, key: `cursor-${inside}`, ignoreSelection: true })]);
            },

            // The cursor of the browser is hidden while the one of the plugin is shown
            attributes(state): Record<string, string> {
                const { selection } = state;
                const atBoundary = selection instanceof TextSelection && selection.empty && getBoundary(selection.$head) !== null;
                return atBoundary ? { class: "editor-own-cursor" } : {};
            },
        },
    });
}
